<?php
/**
 * 兆远物流调度系统 - 对账单详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');
$stmt = $pdo->prepare('SELECT * FROM settlements WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$settle = $stmt->fetch();

if (!$settle) {
    http_response_code(404);
    render_header('对账详情', 'settlements');
    echo '<div class="empty"><strong>对账单不存在</strong>该对账单可能已被归档或编号有误</div>';
    render_footer();
    exit;
}

// 该承运商当期已签收运单明细（未签收运单不计入核销）
$stmt = $pdo->prepare(
    "SELECT waybill_no, origin, destination, weight, freight, depart_time, status
     FROM waybills
     WHERE carrier_id = :c AND substr(depart_time, 1, 7) = :p AND status = :s
     ORDER BY depart_time ASC"
);
$stmt->execute([':c' => $settle['carrier_id'], ':p' => $settle['period'], ':s' => '已签收']);
$waybillRows = $stmt->fetchAll();

// 当期已发车但尚未签收的运单（仅提示，不计入核销）
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM waybills
     WHERE carrier_id = :c AND substr(depart_time, 1, 7) = :p AND status <> :s"
);
$stmt->execute([':c' => $settle['carrier_id'], ':p' => $settle['period'], ':s' => '已签收']);
$pendingCount = (int)$stmt->fetchColumn();

$waybillFreight = 0.0;
$waybillWeight = 0.0;
foreach ($waybillRows as $row) {
    $waybillFreight += (float)$row['freight'];
    $waybillWeight += (float)$row['weight'];
}

// 承运商档案
$stmt = $pdo->prepare('SELECT * FROM carriers WHERE carrier_id = :id LIMIT 1');
$stmt->execute([':id' => $settle['carrier_id']]);
$carrier = $stmt->fetch();

$payable = (float)$settle['freight'] + (float)$settle['fuel_subsidy'] - (float)$settle['deduction'];

render_header('对账详情 · ' . $settle['settle_no'], 'settlements');
?>
<div class="tabs">
    <a href="/settlements.php">对账列表</a>
    <a class="is-active" href="/settlement_detail.php?id=<?= (int)$settle['id'] ?>">对账详情</a>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-head">
        <h2>对账单 <?= e($settle['settle_no']) ?></h2>
        <span class="badge <?= e(status_class((string)$settle['status'])) ?>"><?= e($settle['status']) ?></span>
    </div>
    <div class="card-body">
        <div class="detail-grid">
            <div class="row">
                <div class="k">对账单号</div>
                <div class="v mono"><?= e($settle['settle_no']) ?></div>
            </div>
            <div class="row">
                <div class="k">结算期</div>
                <div class="v mono"><?= e($settle['period']) ?></div>
            </div>
            <div class="row">
                <div class="k">承运商</div>
                <div class="v"><?= e($settle['carrier_name']) ?>（<?= e($settle['carrier_id']) ?>）</div>
            </div>
            <div class="row">
                <div class="k">结算周期</div>
                <div class="v"><?= e($carrier['settle_cycle'] ?? '—') ?></div>
            </div>
            <div class="row">
                <div class="k">运费金额</div>
                <div class="v"><?= e(money($settle['freight'])) ?> 元</div>
            </div>
            <div class="row">
                <div class="k">油补金额</div>
                <div class="v"><?= e(money($settle['fuel_subsidy'])) ?> 元</div>
            </div>
            <div class="row">
                <div class="k">扣款金额</div>
                <div class="v"><?= e(money($settle['deduction'])) ?> 元</div>
            </div>
            <div class="row">
                <div class="k">应付金额</div>
                <div class="v"><strong style="color:#0d4c5c;"><?= e(money($payable)) ?> 元</strong></div>
            </div>
            <div class="row">
                <div class="k">约定结算日</div>
                <div class="v mono"><?= e($settle['settle_date']) ?></div>
            </div>
            <div class="row">
                <div class="k">制单时间</div>
                <div class="v mono"><?= e($settle['created_at']) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2>当期运单核销明细</h2>
        <span class="muted">
            <?= count($waybillRows) ?> 票 · 合计 <?= e(money($waybillFreight)) ?> 元
            <?php if ($pendingCount > 0): ?>
            · 另有 <?= $pendingCount ?> 票在途/待发车未计入
            <?php endif; ?>
        </span>
    </div>
    <div class="card-body tight">
        <div class="table-wrap" style="border:none;box-shadow:none;border-radius:0;">
            <table class="data">
                <thead>
                    <tr>
                        <th>运单号</th>
                        <th>线路</th>
                        <th class="num">重量(吨)</th>
                        <th class="num">运费(元)</th>
                        <th>发车时间</th>
                        <th>状态</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$waybillRows): ?>
                    <tr><td colspan="6"><div class="empty"><strong>当期无已签收运单</strong>该结算期没有可核销的签收运单</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($waybillRows as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['waybill_no']) ?></td>
                        <td>
                            <div class="route">
                                <span class="node"><?= e($row['origin']) ?></span>
                                <span class="link"></span>
                                <span class="node"><?= e($row['destination']) ?></span>
                            </div>
                        </td>
                        <td class="num"><?= e(ton($row['weight'])) ?></td>
                        <td class="num"><?= e(money($row['freight'])) ?></td>
                        <td class="mono sub"><?= e($row['depart_time']) ?></td>
                        <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2" style="text-align:right;color:#7a8d91;">合计</td>
                        <td class="num" style="font-weight:600;"><?= e(ton($waybillWeight)) ?></td>
                        <td class="num" style="font-weight:600;"><?= e(money($waybillFreight)) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
<?php
render_footer();
