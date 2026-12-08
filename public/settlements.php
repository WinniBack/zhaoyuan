<?php
/**
 * 兆远物流调度系统 - 结算对账（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = query_param('msg');

// 对账流转：审核挂账 / 确认结算 / 标记争议 / 解除争议（POST + CSRF）
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $result = settlement_flow($pdo, (int)post_param('id'), post_param('action'));

    header('Location: /settlements.php?msg=' . urlencode($result['message']) . ($result['ok'] ? '' : '&err=1'));
    exit;
}

$period = query_param('period');
$carrier = query_param('carrier');
$status = query_param('status');
$keyword = query_param('keyword');

$where = [];
$params = [];

if ($period !== '') {
    $where[] = 'period = :period';
    $params[':period'] = $period;
}
if ($carrier !== '') {
    $where[] = 'carrier_id = :carrier';
    $params[':carrier'] = $carrier;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($keyword !== '') {
    $where[] = '(settle_no LIKE :kw OR carrier_name LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}

$sql = 'SELECT * FROM settlements';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY period DESC, settle_no DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sumFreight = 0.0;
$sumFuel = 0.0;
$sumDeduction = 0.0;
foreach ($rows as $row) {
    $sumFreight += (float)$row['freight'];
    $sumFuel += (float)$row['fuel_subsidy'];
    $sumDeduction += (float)$row['deduction'];
}

$stmt = $pdo->prepare('SELECT DISTINCT period FROM settlements ORDER BY period DESC');
$stmt->execute();
$periods = $stmt->fetchAll(PDO::FETCH_COLUMN);
$stmt = $pdo->prepare('SELECT carrier_id, carrier_name FROM carriers ORDER BY carrier_id');
$stmt->execute();
$carriers = $stmt->fetchAll();

render_header('结算对账', 'settlements');
?>
<?php if ($notice !== ''): ?>
<div class="alert<?= query_param('err') === '1' ? '' : ' ok' ?>"><?= e($notice) ?></div>
<?php endif; ?>
<div class="grid grid-4" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">对账单数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">份</span></p>
    </div>
    <div class="stat is-amber">
        <p class="stat-label">运费合计</p>
        <p class="stat-value"><?= e(money($sumFreight)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">油补合计</p>
        <p class="stat-value"><?= e(money($sumFuel)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat is-danger">
        <p class="stat-label">扣款合计</p>
        <p class="stat-value"><?= e(money($sumDeduction)) ?><span class="unit">元</span></p>
        <div class="stat-foot">应付 <?= e(money($sumFreight + $sumFuel - $sumDeduction)) ?> 元</div>
    </div>
</div>

<form class="toolbar" method="get" action="/settlements.php">
    <div class="field grow">
        <label for="keyword">对账单号 / 承运商</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 JS-2026-09">
    </div>
    <div class="field">
        <label for="period">结算期</label>
        <select id="period" name="period">
            <option value="">全部结算期</option>
            <?php foreach ($periods as $item): ?>
            <option value="<?= e($item) ?>"<?= $period === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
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
        <label for="status">结算状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach (['待审核', '已挂账', '已结算', '争议中'] as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/settlements.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>对账单号</th>
                <th>结算期</th>
                <th>承运商</th>
                <th class="num">运费(元)</th>
                <th class="num">油补(元)</th>
                <th class="num">扣款(元)</th>
                <th class="num">应付(元)</th>
                <th>结算日期</th>
                <th>状态</th>
                <th style="text-align:center;">操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="10">
                    <div class="empty">
                        <strong>没有符合条件的对账单</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <?php $payable = (float)$row['freight'] + (float)$row['fuel_subsidy'] - (float)$row['deduction']; ?>
            <tr>
                <td class="mono"><a href="/settlement_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['settle_no']) ?></a></td>
                <td class="mono"><?= e($row['period']) ?></td>
                <td><?= e($row['carrier_name']) ?></td>
                <td class="num"><?= e(money($row['freight'])) ?></td>
                <td class="num"><?= e(money($row['fuel_subsidy'])) ?></td>
                <td class="num"><?= e(money($row['deduction'])) ?></td>
                <td class="num"><strong><?= e(money($payable)) ?></strong></td>
                <td class="mono sub"><?= e($row['settle_date']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td style="text-align:center;">
                    <div class="row-actions">
                        <a href="/settlement_detail.php?id=<?= (int)$row['id'] ?>">查看</a>
                        <?php if ($row['status'] === '待审核'): ?>
                        <form method="post" action="/settlements.php" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <input type="hidden" name="action" value="approve">
                            <button type="submit" class="btn btn-amber btn-xs">审核通过</button>
                        </form>
                        <?php elseif ($row['status'] === '已挂账'): ?>
                        <form method="post" action="/settlements.php" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <input type="hidden" name="action" value="settle">
                            <button type="submit" class="btn btn-xs">确认结算</button>
                        </form>
                        <?php elseif ($row['status'] === '争议中'): ?>
                        <form method="post" action="/settlements.php" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <input type="hidden" name="action" value="withdraw">
                            <button type="submit" class="btn btn-ghost btn-xs">解除争议</button>
                        </form>
                        <?php else: ?>
                        <span class="muted" style="font-size:11px;">已结算</span>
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
