<?php
/**
 * 兆远物流调度系统 - 业务流转（运单 / 对账 / 异常）
 */

declare(strict_types=1);

/**
 * 受理新运单：生成当日编号，初始状态待发车。
 *
 * @param array<string,mixed> $input
 * @return array{ok:bool,message:string,id:int}
 */
function waybill_create(PDO $pdo, array $input): array
{
    $origin = trim((string)($input['origin'] ?? ''));
    $destination = trim((string)($input['destination'] ?? ''));
    $carrierId = trim((string)($input['carrier_id'] ?? ''));
    $customerNo = trim((string)($input['customer_no'] ?? ''));
    $cargo = trim((string)($input['cargo'] ?? ''));
    $weight = (float)($input['weight'] ?? 0);
    $freight = (float)($input['freight'] ?? 0);

    if ($origin === '' || $destination === '') {
        return ['ok' => false, 'message' => '请填写始发地与目的地。', 'id' => 0];
    }
    if ($cargo === '') {
        return ['ok' => false, 'message' => '请填写货物名称。', 'id' => 0];
    }
    if ($weight <= 0 || $weight > 40) {
        return ['ok' => false, 'message' => '计费重量须大于 0 且不超过 40 吨。', 'id' => 0];
    }
    if ($freight < 0) {
        return ['ok' => false, 'message' => '承运运费不能为负数。', 'id' => 0];
    }

    $stmt = $pdo->prepare('SELECT carrier_name FROM carriers WHERE carrier_id = :c LIMIT 1');
    $stmt->execute([':c' => $carrierId]);
    $carrierName = (string)($stmt->fetchColumn() ?: '');
    if ($carrierName === '') {
        return ['ok' => false, 'message' => '所选承运商不存在。', 'id' => 0];
    }

    $stmt = $pdo->prepare('SELECT name FROM customers WHERE customer_no = :c LIMIT 1');
    $stmt->execute([':c' => $customerNo]);
    $customerName = (string)($stmt->fetchColumn() ?: '');
    if ($customerName === '') {
        return ['ok' => false, 'message' => '所选客户不存在。', 'id' => 0];
    }

    $dayPrefix = 'ZY' . date('Ymd');
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM waybills WHERE waybill_no LIKE :p');
    $stmt->execute([':p' => $dayPrefix . '%']);
    $seq = (int)$stmt->fetchColumn() + 1;

    do {
        $waybillNo = $dayPrefix . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM waybills WHERE waybill_no = :no');
        $stmt->execute([':no' => $waybillNo]);
        $exists = (int)$stmt->fetchColumn() > 0;
        $seq++;
    } while ($exists);

    $now = date('Y-m-d H:i');
    $stmt = $pdo->prepare(
        'INSERT INTO waybills (waybill_no, origin, destination, carrier_id, carrier_name, weight, status, depart_time,
                               customer_no, customer_name, cargo, plate_no, driver_name, freight, created_at)
         VALUES (:no, :origin, :destination, :carrier_id, :carrier_name, :weight, :status, :depart,
                 :customer_no, :customer_name, :cargo, :plate, :driver, :freight, :created)'
    );
    $stmt->execute([
        ':no' => $waybillNo,
        ':origin' => $origin,
        ':destination' => $destination,
        ':carrier_id' => $carrierId,
        ':carrier_name' => $carrierName,
        ':weight' => $weight,
        ':status' => '待发车',
        ':depart' => $now,
        ':customer_no' => $customerNo,
        ':customer_name' => $customerName,
        ':cargo' => $cargo,
        ':plate' => '',
        ':driver' => '',
        ':freight' => $freight,
        ':created' => date('Y-m-d H:i:s'),
    ]);

    return ['ok' => true, 'message' => '运单 ' . $waybillNo . ' 已受理，请配车后发车。', 'id' => (int)$pdo->lastInsertId()];
}

/**
 * 运单流转：派车、发车、签收。
 *
 * @param array<string,mixed> $input
 * @return array{ok:bool,message:string}
 */
function waybill_flow(PDO $pdo, int $id, string $action, array $input = []): array
{
    $stmt = $pdo->prepare('SELECT * FROM waybills WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $waybill = $stmt->fetch();

    if (!$waybill) {
        return ['ok' => false, 'message' => '运单不存在。'];
    }

    if ($action === 'assign') {
        if ($waybill['status'] !== '待发车') {
            return ['ok' => false, 'message' => '仅待发车运单可以调整配车。'];
        }

        $plate = trim((string)($input['plate_no'] ?? ''));
        if ($plate === '') {
            return ['ok' => false, 'message' => '请选择要配的车辆。'];
        }

        $stmt = $pdo->prepare('SELECT * FROM vehicles WHERE plate_no = :p LIMIT 1');
        $stmt->execute([':p' => $plate]);
        $vehicle = $stmt->fetch();

        if (!$vehicle) {
            return ['ok' => false, 'message' => '所选车辆不存在。'];
        }
        if (in_array((string)$vehicle['status'], ['停用', '维保'], true)) {
            return ['ok' => false, 'message' => '车辆 ' . $plate . ' 当前' . $vehicle['status'] . '，不可派车。'];
        }
        if ($vehicle['status'] === '在途' && $plate !== (string)$waybill['plate_no']) {
            return ['ok' => false, 'message' => '车辆 ' . $plate . ' 正在执行其他运单，暂不可派车。'];
        }

        // 空闲车若已排其他待发车任务，不重复配载
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM waybills WHERE plate_no = :p AND id <> :id AND status IN ('待发车', '运输中', '异常滞留')"
        );
        $stmt->execute([':p' => $plate, ':id' => $id]);
        if ((int)$stmt->fetchColumn() > 0) {
            return ['ok' => false, 'message' => '车辆 ' . $plate . ' 已排其他未完结运单，请选择其他车辆。'];
        }

        $capacity = (float)$vehicle['load_capacity'];
        if ((float)$waybill['weight'] > $capacity + 0.3) {
            return ['ok' => false, 'message' => '计费重量 ' . ton($waybill['weight']) . ' 吨超出车辆核定载重 ' . ton($capacity) . ' 吨（复磅容差 0.3 吨）。'];
        }

        $stmt = $pdo->prepare('UPDATE waybills SET plate_no = :p, driver_name = :d WHERE id = :id');
        $stmt->execute([':p' => $plate, ':d' => $vehicle['driver_name'], ':id' => $id]);

        return ['ok' => true, 'message' => '运单 ' . $waybill['waybill_no'] . ' 已配车 ' . $plate . '（' . $vehicle['driver_name'] . '）。'];
    }

    if ($action === 'depart') {
        if ($waybill['status'] !== '待发车') {
            return ['ok' => false, 'message' => '仅待发车运单可以执行发车。'];
        }
        if ((string)$waybill['plate_no'] === '') {
            return ['ok' => false, 'message' => '运单尚未配车，请先选择车辆。'];
        }

        // 发车前校验车辆仍在可用状态且不超载（复磅容差 0.3 吨）
        $stmt = $pdo->prepare('SELECT load_capacity, status FROM vehicles WHERE plate_no = :p LIMIT 1');
        $stmt->execute([':p' => $waybill['plate_no']]);
        $vehicle = $stmt->fetch();
        if (!$vehicle) {
            return ['ok' => false, 'message' => '所配车辆已不存在，请重新配车。'];
        }
        if (in_array((string)$vehicle['status'], ['停用', '维保'], true)) {
            return ['ok' => false, 'message' => '车辆 ' . $waybill['plate_no'] . ' 当前' . $vehicle['status'] . '，不可发车。'];
        }
        if ((float)$waybill['weight'] > (float)$vehicle['load_capacity'] + 0.3) {
            return ['ok' => false, 'message' => '计费重量 ' . ton($waybill['weight']) . ' 吨超出车辆核定载重 ' . ton($vehicle['load_capacity']) . ' 吨，禁止发车。'];
        }

        $stmt = $pdo->prepare("UPDATE waybills SET status = '运输中' WHERE id = :id");
        $stmt->execute([':id' => $id]);

        // 车辆同步为在途
        $stmt = $pdo->prepare("UPDATE vehicles SET status = '在途' WHERE plate_no = :p AND status = '空闲'");
        $stmt->execute([':p' => $waybill['plate_no']]);

        return ['ok' => true, 'message' => '运单 ' . $waybill['waybill_no'] . ' 已发车，进入在途跟踪。'];
    }

    if ($action === 'sign') {
        if (!in_array((string)$waybill['status'], ['运输中', '异常滞留'], true)) {
            return ['ok' => false, 'message' => '仅运输中或异常滞留运单可以签收。'];
        }

        $stmt = $pdo->prepare("UPDATE waybills SET status = '已签收' WHERE id = :id");
        $stmt->execute([':id' => $id]);

        // 车辆回空：名下无其他在途/待发车任务时置为空闲
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM waybills WHERE plate_no = :p AND id <> :id AND status IN ('待发车', '运输中', '异常滞留')"
        );
        $stmt->execute([':p' => $waybill['plate_no'], ':id' => $id]);
        if ((int)$stmt->fetchColumn() === 0) {
            $stmt = $pdo->prepare("UPDATE vehicles SET status = '空闲' WHERE plate_no = :p AND status = '在途'");
            $stmt->execute([':p' => $waybill['plate_no']]);
        }

        return ['ok' => true, 'message' => '运单 ' . $waybill['waybill_no'] . ' 已签收，进入下期对账。'];
    }

    return ['ok' => false, 'message' => '不支持的运单操作。'];
}

/**
 * 对账单流转：审核挂账、确认结算、争议处理。
 *
 * @return array{ok:bool,message:string}
 */
function settlement_flow(PDO $pdo, int $id, string $action): array
{
    $stmt = $pdo->prepare('SELECT * FROM settlements WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $settle = $stmt->fetch();

    if (!$settle) {
        return ['ok' => false, 'message' => '对账单不存在。'];
    }

    $current = (string)$settle['status'];
    $transitions = [
        'approve' => [
            'from' => ['待审核'],
            'to' => '已挂账',
            'label' => '审核通过，已转挂账',
        ],
        'settle' => [
            'from' => ['已挂账', '争议中'],
            'to' => '已结算',
            'label' => '已确认结算',
        ],
        'dispute' => [
            'from' => ['待审核', '已挂账'],
            'to' => '争议中',
            'label' => '已标记争议',
        ],
        'withdraw' => [
            'from' => ['争议中'],
            'to' => '已挂账',
            'label' => '争议已解除，回到挂账',
        ],
    ];

    if (!isset($transitions[$action])) {
        return ['ok' => false, 'message' => '不支持的对账操作。'];
    }

    $rule = $transitions[$action];
    if (!in_array($current, $rule['from'], true)) {
        return ['ok' => false, 'message' => '当前状态为「' . $current . '」，不能执行该操作。'];
    }

    $stmt = $pdo->prepare('UPDATE settlements SET status = :s WHERE id = :id');
    $stmt->execute([':s' => $rule['to'], ':id' => $id]);

    return ['ok' => true, 'message' => '对账单 ' . $settle['settle_no'] . ' ' . $rule['label'] . '。'];
}

/**
 * 异常单进度流转。
 *
 * @return array{ok:bool,message:string}
 */
function exception_flow(PDO $pdo, int $id, string $target): array
{
    $allowed = ['待处理', '处理中', '已闭环'];
    if (!in_array($target, $allowed, true)) {
        return ['ok' => false, 'message' => '异常进度取值无效。'];
    }

    $stmt = $pdo->prepare('SELECT * FROM exceptions WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $exception = $stmt->fetch();

    if (!$exception) {
        return ['ok' => false, 'message' => '异常单不存在。'];
    }

    $stmt = $pdo->prepare('UPDATE exceptions SET progress = :p WHERE id = :id');
    $stmt->execute([':p' => $target, ':id' => $id]);

    return ['ok' => true, 'message' => '异常单 ' . $exception['exception_no'] . ' 已更新为「' . $target . '」。'];
}
