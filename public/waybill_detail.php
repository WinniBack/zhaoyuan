<?php
/**
 * 兆远物流调度系统 - 运单详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');
$stmt = $pdo->prepare('SELECT * FROM waybills WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$waybill = $stmt->fetch();

if (!$waybill) {
    http_response_code(404);
    render_header('运单详情', 'waybills');
    echo '<div class="empty"><strong>运单不存在</strong>该运单可能已被归档或编号有误</div>';
    render_footer();
    exit;
}

// 同一客户的近期运单
$stmt = $pdo->prepare(
    'SELECT waybill_no, origin, destination, status, depart_time
     FROM waybills WHERE customer_no = :c AND id <> :id ORDER BY depart_time DESC LIMIT 6'
);
$stmt->execute([':c' => $waybill['customer_no'], ':id' => (int)$waybill['id']]);
$related = $stmt->fetchAll();

// 关联异常件
$stmt = $pdo->prepare('SELECT * FROM exceptions WHERE waybill_no = :no ORDER BY reported_at DESC');
$stmt->execute([':no' => $waybill['waybill_no']]);
$exceptionRows = $stmt->fetchAll();

// 车辆核定载重（用于复磅对比）
$stmt = $pdo->prepare('SELECT load_capacity, vehicle_type, status FROM vehicles WHERE plate_no = :p LIMIT 1');
$stmt->execute([':p' => $waybill['plate_no']]);
$vehicle = $stmt->fetch();
$overLoad = $vehicle && (float)$waybill['weight'] > (float)$vehicle['load_capacity'] + 0.3;

// 承运商联系方式
$stmt = $pdo->prepare('SELECT * FROM carriers WHERE carrier_id = :id LIMIT 1');
$stmt->execute([':id' => $waybill['carrier_id']]);
$carrier = $stmt->fetch();

// 收货点
$stmt = $pdo->prepare('SELECT * FROM receivers WHERE customer_no = :c LIMIT 1');
$stmt->execute([':c' => $waybill['customer_no']]);
$receiver = $stmt->fetch();

render_header('运单详情 · ' . $waybill['waybill_no'], 'waybills');
?>
<div class="tabs">
    <a href="/waybills.php">运单列表</a>
    <a class="is-active" href="/waybill_detail.php?id=<?= (int)$waybill['id'] ?>">运单详情</a>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-head">
        <h2>运单 <?= e($waybill['waybill_no']) ?></h2>
        <span class="badge <?= e(status_class((string)$waybill['status'])) ?>"><?= e($waybill['status']) ?></span>
    </div>
    <div class="card-body">
        <div class="detail-grid">
            <div class="row">
                <div class="k">运单号</div>
                <div class="v mono"><?= e($waybill['waybill_no']) ?></div>
            </div>
            <div class="row">
                <div class="k">发车时间</div>
                <div class="v mono"><?= e($waybill['depart_time']) ?></div>
            </div>
            <div class="row">
                <div class="k">始发地</div>
                <div class="v"><?= e($waybill['origin']) ?></div>
            </div>
            <div class="row">
                <div class="k">目的地</div>
                <div class="v"><?= e($waybill['destination']) ?></div>
            </div>
            <div class="row">
                <div class="k">客户</div>
                <div class="v"><?= e($waybill['customer_name']) ?></div>
            </div>
            <div class="row">
                <div class="k">客户编号</div>
                <div class="v mono"><?= e($waybill['customer_no']) ?></div>
            </div>
            <div class="row">
                <div class="k">承运商</div>
                <div class="v"><?= e($waybill['carrier_name']) ?>（<?= e($waybill['carrier_id']) ?>）</div>
            </div>
            <div class="row">
                <div class="k">承运联系方式</div>
                <div class="v">
                    <?php if ($carrier): ?>
                    <?= e($carrier['contact']) ?> · <?= e($carrier['phone']) ?> · <?= e($carrier['settle_cycle']) ?>
                    <?php else: ?>
                    —
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="k">货物名称</div>
                <div class="v"><?= e($waybill['cargo']) ?></div>
            </div>
            <div class="row">
                <div class="k">计费重量</div>
                <div class="v">
                    <?= e(ton($waybill['weight'])) ?> 吨
                    <?php if ($vehicle): ?>
                    <span class="muted" style="font-size:11px;">
                        · 车辆核定 <?= e(ton($vehicle['load_capacity'])) ?> 吨
                        <?php if ($overLoad): ?><span class="badge danger" style="margin-left:4px;">超载</span><?php endif; ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="k">承运运费</div>
                <div class="v"><?= e(money($waybill['freight'])) ?> 元</div>
            </div>
            <div class="row">
                <div class="k">车牌 / 司机</div>
                <div class="v mono"><?= $waybill['plate_no'] !== '' ? e($waybill['plate_no']) . ' · ' . e($waybill['driver_name']) : '待配车' ?></div>
            </div>
            <div class="row span-2">
                <div class="k">收货信息</div>
                <div class="v">
                    <?php if ($receiver): ?>
                    <?= e($receiver['receiver_name']) ?> · <?= e($receiver['phone']) ?> · <?= e($receiver['address']) ?>
                    <?php else: ?>
                    尚未登记收货点，请联系客户确认
                    <?php endif; ?>
                </div>
            </div>
            <div class="row span-2">
                <div class="k">受理时间</div>
                <div class="v mono"><?= e($waybill['created_at']) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="two-col">
    <div class="card">
        <div class="card-head">
            <h2>关联异常件</h2>
            <span class="muted"><?= count($exceptionRows) ?> 单</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrap" style="border:none;box-shadow:none;border-radius:0;">
                <table class="data">
                    <thead>
                        <tr>
                            <th>异常单号</th>
                            <th>类型</th>
                            <th>上报时间</th>
                            <th>处理进度</th>
                            <th>异常说明</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$exceptionRows): ?>
                        <tr><td colspan="5"><div class="empty"><strong>无异常记录</strong>该运单全程正常</div></td></tr>
                        <?php endif; ?>
                        <?php foreach ($exceptionRows as $row): ?>
                        <tr>
                            <td class="mono"><?= e($row['exception_no']) ?></td>
                            <td><?= e($row['type']) ?></td>
                            <td class="mono sub"><?= e($row['reported_at']) ?></td>
                            <td><span class="badge <?= e(status_class((string)$row['progress'])) ?>"><?= e($row['progress']) ?></span></td>
                            <td class="sub" style="max-width:320px;white-space:normal;line-height:1.6;"><?= e($row['remark'] !== '' ? $row['remark'] : '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>该客户近期运单</h2>
            <span class="muted">最近 6 票</span>
        </div>
        <div class="card-body tight">
            <ul class="list-plain">
                <?php if (!$related): ?>
                <li><div class="li-main"><strong>暂无其他运单</strong><span>该客户仅有当前这一票运单</span></div></li>
                <?php endif; ?>
                <?php foreach ($related as $row): ?>
                <li>
                    <span class="dot"></span>
                    <div class="li-main">
                        <strong class="mono"><?= e($row['waybill_no']) ?></strong>
                        <span><?= e($row['origin']) ?> → <?= e($row['destination']) ?> · <?= e($row['depart_time']) ?></span>
                    </div>
                    <div class="li-side">
                        <span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<?php
render_footer();
