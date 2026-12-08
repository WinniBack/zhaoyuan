<?php
/**
 * 兆远物流调度系统 - 运单管理（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = query_param('msg');

// 运单流转：受理 / 配车 / 发车 / 签收（POST + CSRF）
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action');

    if ($action === 'create') {
        $result = waybill_create($pdo, [
            'origin' => post_param('origin'),
            'destination' => post_param('destination'),
            'carrier_id' => post_param('carrier_id'),
            'customer_no' => post_param('customer_no'),
            'cargo' => post_param('cargo'),
            'weight' => post_param('weight'),
            'freight' => post_param('freight'),
        ]);
    } else {
        $result = waybill_flow(
            $pdo,
            (int)post_param('id'),
            $action,
            ['plate_no' => post_param('plate_no')]
        );
    }

    header('Location: /waybills.php?msg=' . urlencode($result['message']) . ($result['ok'] ? '' : '&err=1'));
    exit;
}

$keyword = query_param('keyword');
$status = query_param('status');
$carrier = query_param('carrier');
$origin = query_param('origin');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(waybill_no LIKE :kw OR customer_name LIKE :kw OR cargo LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($carrier !== '') {
    $where[] = 'carrier_id = :carrier';
    $params[':carrier'] = $carrier;
}
if ($origin !== '') {
    $where[] = 'origin = :origin';
    $params[':origin'] = $origin;
}
if ($dateFrom !== '') {
    $where[] = 'substr(depart_time, 1, 10) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'substr(depart_time, 1, 10) <= :dt';
    $params[':dt'] = $dateTo;
}

$sql = 'SELECT * FROM waybills';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY depart_time DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sumWeight = 0.0;
$sumFreight = 0.0;
foreach ($rows as $row) {
    $sumWeight += (float)$row['weight'];
    $sumFreight += (float)$row['freight'];
}

$stmt = $pdo->prepare('SELECT carrier_id, carrier_name FROM carriers ORDER BY carrier_id');
$stmt->execute();
$carriers = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT DISTINCT origin FROM waybills ORDER BY origin');
$stmt->execute();
$origins = $stmt->fetchAll(PDO::FETCH_COLUMN);
$statusOptions = ['待发车', '运输中', '已签收', '异常滞留'];

// 可调配车辆（仅空闲车，停用/维保/在途不参与派单）
$stmt = $pdo->prepare("SELECT plate_no, driver_name, load_capacity, status FROM vehicles WHERE status = '空闲' ORDER BY load_capacity DESC, plate_no");
$stmt->execute();
$dispatchVehicles = $stmt->fetchAll();

// 受理下拉：正常合作承运商与在册客户
$stmt = $pdo->prepare("SELECT carrier_id, carrier_name FROM carriers WHERE status = '合作中' ORDER BY carrier_id");
$stmt->execute();
$activeCarriers = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT customer_no, name FROM customers ORDER BY customer_no");
$stmt->execute();
$customerOptions = $stmt->fetchAll();

render_header('运单管理', 'waybills');
?>
<?php if ($notice !== ''): ?>
<div class="alert<?= query_param('err') === '1' ? '' : ' ok' ?>"><?= e($notice) ?></div>
<?php endif; ?>

<details class="card" style="margin-bottom:16px;"<?= post_param('action') === 'create' ? ' open' : '' ?>>
    <summary class="card-head" style="cursor:pointer;list-style:none;">
        <h2>受理新运单</h2>
        <span class="muted">登记后进入待发车，配车后即可发车</span>
    </summary>
    <div class="card-body">
        <form method="post" action="/waybills.php" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create">
            <div class="form-grid">
                <div class="form-field">
                    <label for="wb_origin">始发地<em>*</em></label>
                    <input type="text" id="wb_origin" name="origin" value="<?= e(post_param('origin')) ?>" maxlength="20" required>
                </div>
                <div class="form-field">
                    <label for="wb_destination">目的地<em>*</em></label>
                    <input type="text" id="wb_destination" name="destination" value="<?= e(post_param('destination')) ?>" maxlength="20" required>
                </div>
                <div class="form-field">
                    <label for="wb_customer">客户<em>*</em></label>
                    <select id="wb_customer" name="customer_no" required>
                        <option value="">请选择客户</option>
                        <?php foreach ($customerOptions as $item): ?>
                        <option value="<?= e($item['customer_no']) ?>"<?= post_param('customer_no') === $item['customer_no'] ? ' selected' : '' ?>><?= e($item['customer_no']) ?> · <?= e($item['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="wb_carrier">承运商<em>*</em></label>
                    <select id="wb_carrier" name="carrier_id" required>
                        <option value="">请选择承运商</option>
                        <?php foreach ($activeCarriers as $item): ?>
                        <option value="<?= e($item['carrier_id']) ?>"<?= post_param('carrier_id') === $item['carrier_id'] ? ' selected' : '' ?>><?= e($item['carrier_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-field">
                    <label for="wb_cargo">货物名称<em>*</em></label>
                    <input type="text" id="wb_cargo" name="cargo" value="<?= e(post_param('cargo')) ?>" maxlength="40" required>
                </div>
                <div class="form-field">
                    <label for="wb_weight">计费重量（吨）<em>*</em></label>
                    <input type="number" id="wb_weight" name="weight" value="<?= e(post_param('weight')) ?>" min="0.1" max="40" step="0.1" required>
                </div>
                <div class="form-field">
                    <label for="wb_freight">承运运费（元）<em>*</em></label>
                    <input type="number" id="wb_freight" name="freight" value="<?= e(post_param('freight')) ?>" min="0" step="0.01" required>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn">受理运单</button>
                <span class="help">运单号按受理当日生成；发车前须完成配车与复磅核对</span>
            </div>
        </form>
    </div>
</details>
<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 运单票数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">票</span></p>
    </div>
    <div class="stat is-amber">
        <p class="stat-label">合计吨位</p>
        <p class="stat-value"><?= e(ton($sumWeight)) ?><span class="unit">吨</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">合计运费</p>
        <p class="stat-value"><?= e(money($sumFreight)) ?><span class="unit">元</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/waybills.php">
    <div class="field grow">
        <label for="keyword">运单号 / 客户 / 货物</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 ZY2026 或 塑料粒子">
    </div>
    <div class="field">
        <label for="carrier">承运商</label>
        <select id="carrier" name="carrier">
            <option value="">全部承运商</option>
            <?php foreach ($carriers as $item): ?>
            <option value="<?= e($item['carrier_id']) ?>"<?= $carrier === $item['carrier_id'] ? ' selected' : '' ?>><?= e($item['carrier_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="origin">始发地</label>
        <select id="origin" name="origin">
            <option value="">全部始发地</option>
            <?php foreach ($origins as $item): ?>
            <option value="<?= e($item) ?>"<?= $origin === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">运单状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="date_from">发车起始</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div class="field">
        <label for="date_to">发车截止</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/waybills.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>运单号</th>
                <th>线路</th>
                <th>客户</th>
                <th>承运商</th>
                <th>货物</th>
                <th class="num">重量(吨)</th>
                <th class="num">运费(元)</th>
                <th>车牌 / 司机</th>
                <th>发车时间</th>
                <th>状态</th>
                <th style="text-align:center;">操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="11">
                    <div class="empty">
                        <strong>没有符合条件的运单</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/waybill_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['waybill_no']) ?></a></td>
                <td>
                    <div class="route">
                        <span class="node"><?= e($row['origin']) ?></span>
                        <span class="link"></span>
                        <span class="node"><?= e($row['destination']) ?></span>
                    </div>
                </td>
                <td class="sub"><?= e($row['customer_name']) ?></td>
                <td><?= e($row['carrier_name']) ?></td>
                <td><?= e($row['cargo']) ?></td>
                <td class="num"><?= e(ton($row['weight'])) ?></td>
                <td class="num"><?= e(money($row['freight'])) ?></td>
                <td class="mono sub"><?= $row['plate_no'] !== '' ? e($row['plate_no']) . ' · ' . e($row['driver_name']) : '待配车' ?></td>
                <td class="mono sub"><?= e($row['depart_time']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td style="text-align:center;">
                    <div class="row-actions">
                        <a href="/waybill_detail.php?id=<?= (int)$row['id'] ?>">查看</a>
                        <?php if ($row['status'] === '待发车'): ?>
                        <form method="post" action="/waybills.php" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <input type="hidden" name="action" value="assign">
                            <select name="plate_no" title="改配车辆">
                                <?php
                                $plateOptions = $dispatchVehicles;
                                $hasCurrent = false;
                                foreach ($plateOptions as $vehicle) {
                                    if ($vehicle['plate_no'] === $row['plate_no']) {
                                        $hasCurrent = true;
                                    }
                                }
                                if (!$hasCurrent && (string)$row['plate_no'] !== '') {
                                    $plateOptions[] = ['plate_no' => $row['plate_no'], 'driver_name' => $row['driver_name'], 'load_capacity' => 0, 'status' => '当前'];
                                }
                                ?>
                                <?php foreach ($plateOptions as $vehicle): ?>
                                <option value="<?= e($vehicle['plate_no']) ?>"<?= $vehicle['plate_no'] === $row['plate_no'] ? ' selected' : '' ?>>
                                    <?= e($vehicle['plate_no']) ?><?= (float)$vehicle['load_capacity'] > 0 ? ' · ' . e(ton($vehicle['load_capacity'])) . 't' : ' · 当前' ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-ghost btn-xs">配车</button>
                        </form>
                        <form method="post" action="/waybills.php" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <input type="hidden" name="action" value="depart">
                            <button type="submit" class="btn btn-amber btn-xs">发车</button>
                        </form>
                        <?php elseif (in_array($row['status'], ['运输中', '异常滞留'], true)): ?>
                        <form method="post" action="/waybills.php" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <input type="hidden" name="action" value="sign">
                            <button type="submit" class="btn btn-xs">签收</button>
                        </form>
                        <?php else: ?>
                        <span class="muted" style="font-size:11px;">已归档</span>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="pager">
    <span>共 <?= count($rows) ?> 条记录，最多显示 200 条</span>
    <div class="pages">
        <span class="is-current">1</span>
    </div>
</div>
<?php
render_footer();
