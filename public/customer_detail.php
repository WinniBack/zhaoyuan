<?php
/**
 * 兆远物流调度系统 - 客户详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');
$stmt = $pdo->prepare('SELECT * FROM customers WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$customer = $stmt->fetch();

if (!$customer) {
    http_response_code(404);
    render_header('客户详情', 'customers');
    echo '<div class="empty"><strong>客户不存在</strong>该客户可能已归档或编号有误</div>';
    render_footer();
    exit;
}

// 客户运单
$stmt = $pdo->prepare(
    'SELECT waybill_no, origin, destination, weight, freight, status, depart_time
     FROM waybills WHERE customer_no = :c ORDER BY depart_time DESC LIMIT 10'
);
$stmt->execute([':c' => $customer['customer_no']]);
$waybillRows = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COUNT(*) AS c, COALESCE(SUM(freight), 0) AS f, COALESCE(SUM(weight), 0) AS w FROM waybills WHERE customer_no = :c');
$stmt->execute([':c' => $customer['customer_no']]);
$customerStat = $stmt->fetch() ?: ['c' => 0, 'f' => 0, 'w' => 0];

// 收货点
$stmt = $pdo->prepare('SELECT * FROM receivers WHERE customer_no = :c ORDER BY id ASC');
$stmt->execute([':c' => $customer['customer_no']]);
$receiverRows = $stmt->fetchAll();

render_header('客户详情 · ' . $customer['name'], 'customers');
?>
<div class="tabs">
    <a href="/customers.php">客户列表</a>
    <a class="is-active" href="/customer_detail.php?id=<?= (int)$customer['id'] ?>">客户详情</a>
</div>

<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">累计运单</p>
        <p class="stat-value"><?= (int)$customerStat['c'] ?><span class="unit">票</span></p>
    </div>
    <div class="stat is-amber">
        <p class="stat-label">累计运费</p>
        <p class="stat-value"><?= e(money($customerStat['f'])) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">累计吨位</p>
        <p class="stat-value"><?= e(ton($customerStat['w'])) ?><span class="unit">吨</span></p>
    </div>
</div>

<div class="two-col">
    <div class="card">
        <div class="card-head">
            <h2>客户档案</h2>
            <span class="badge <?= e(status_class((string)$customer['status'])) ?>"><?= e($customer['status']) ?></span>
        </div>
        <div class="card-body">
            <div class="detail-grid">
                <div class="row">
                    <div class="k">客户编号</div>
                    <div class="v mono"><?= e($customer['customer_no']) ?></div>
                </div>
                <div class="row">
                    <div class="k">客户名称</div>
                    <div class="v"><?= e($customer['name']) ?></div>
                </div>
                <div class="row">
                    <div class="k">联系人</div>
                    <div class="v"><?= e($customer['contact']) ?></div>
                </div>
                <div class="row">
                    <div class="k">联系电话</div>
                    <div class="v mono"><?= e($customer['phone']) ?></div>
                </div>
                <div class="row">
                    <div class="k">月结额度</div>
                    <div class="v"><?= e(money($customer['monthly_quota'])) ?> 元</div>
                </div>
                <div class="row">
                    <div class="k">合作年限</div>
                    <div class="v"><?= (int)$customer['coop_years'] ?> 年</div>
                </div>
                <div class="row">
                    <div class="k">所属区域</div>
                    <div class="v"><?= e($customer['region']) ?></div>
                </div>
                <div class="row">
                    <div class="k">建档时间</div>
                    <div class="v mono"><?= e($customer['created_at']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>收货点登记</h2>
            <span class="muted"><?= count($receiverRows) ?> 处</span>
        </div>
        <div class="card-body tight">
            <ul class="list-plain">
                <?php if (!$receiverRows): ?>
                <li><div class="li-main"><strong>尚未登记收货点</strong><span>请在受理运单时补录</span></div></li>
                <?php endif; ?>
                <?php foreach ($receiverRows as $row): ?>
                <li>
                    <span class="dot"></span>
                    <div class="li-main">
                        <strong><?= e($row['receiver_name']) ?></strong>
                        <span><?= e($row['address']) ?></span>
                    </div>
                    <div class="li-side mono"><?= e($row['phone']) ?></div>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-head">
        <h2>近期运单</h2>
        <span class="muted">最近 10 票</span>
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
                    <tr><td colspan="6"><div class="empty"><strong>暂无运单记录</strong>该客户尚未产生业务</div></td></tr>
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
            </table>
        </div>
    </div>
</div>
<?php
render_footer();
