<?php
/**
 * 兆远物流调度系统 - 客户管理（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$status = query_param('status');
$region = query_param('region');
$quotaMin = query_param('quota_min');
$quotaMax = query_param('quota_max');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(customer_no LIKE :kw OR name LIKE :kw OR contact LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($region !== '') {
    $where[] = 'region LIKE :region';
    $params[':region'] = '%' . $region . '%';
}
if ($quotaMin !== '' && is_numeric($quotaMin)) {
    $where[] = 'monthly_quota >= :qmin';
    $params[':qmin'] = (float)$quotaMin;
}
if ($quotaMax !== '' && is_numeric($quotaMax)) {
    $where[] = 'monthly_quota <= :qmax';
    $params[':qmax'] = (float)$quotaMax;
}

$sql = 'SELECT * FROM customers';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY monthly_quota DESC, id ASC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sumQuota = 0.0;
foreach ($rows as $row) {
    $sumQuota += (float)$row['monthly_quota'];
}

$regions = ['杭州', '宁波', '金华', '绍兴', '嘉兴', '台州', '温州', '湖州', '衢州', '丽水'];

// 各客户运单量（用于列表提示）
$stmt = $pdo->prepare('SELECT customer_no, COUNT(*) AS c FROM waybills GROUP BY customer_no');
$stmt->execute();
$waybillCount = [];
foreach ($stmt->fetchAll() as $item) {
    $waybillCount[(string)$item['customer_no']] = (int)$item['c'];
}

render_header('客户管理', 'customers');
?>
<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 客户数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">家</span></p>
    </div>
    <div class="stat is-amber">
        <p class="stat-label">月结额度合计</p>
        <p class="stat-value"><?= e(money($sumQuota)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">合作年限均值</p>
        <p class="stat-value"><?= count($rows) > 0 ? e(number_format(array_sum(array_map(static fn($r) => (int)$r['coop_years'], $rows)) / count($rows), 1, '.', '')) : '0.0' ?><span class="unit">年</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/customers.php">
    <div class="field grow">
        <label for="keyword">客户编号 / 名称 / 联系人</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 ZY-KH-1001 或 华瑞">
    </div>
    <div class="field">
        <label for="region">所属区域</label>
        <select id="region" name="region">
            <option value="">全部区域</option>
            <?php foreach ($regions as $item): ?>
            <option value="<?= e($item) ?>"<?= $region === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">合作状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach (['正常', '战略客户', '额度预警'] as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="quota_min">额度下限</label>
        <input type="number" id="quota_min" name="quota_min" value="<?= e($quotaMin) ?>" placeholder="元" step="10000" min="0">
    </div>
    <div class="field">
        <label for="quota_max">额度上限</label>
        <input type="number" id="quota_max" name="quota_max" value="<?= e($quotaMax) ?>" placeholder="元" step="10000" min="0">
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/customers.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>客户编号</th>
                <th>客户名称</th>
                <th>联系人</th>
                <th>联系电话</th>
                <th>所属区域</th>
                <th class="num">月结额度(元)</th>
                <th class="num">合作年限</th>
                <th class="num">累计运单</th>
                <th>状态</th>
                <th style="text-align:center;">操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="10">
                    <div class="empty">
                        <strong>没有符合条件的客户</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/customer_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['customer_no']) ?></a></td>
                <td><?= e($row['name']) ?></td>
                <td><?= e($row['contact']) ?></td>
                <td class="mono sub"><?= e($row['phone']) ?></td>
                <td><?= e($row['region']) ?></td>
                <td class="num"><?= e(money($row['monthly_quota'])) ?></td>
                <td class="num"><?= (int)$row['coop_years'] ?> 年</td>
                <td class="num"><?= (int)($waybillCount[(string)$row['customer_no']] ?? 0) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td style="text-align:center;"><a href="/customer_detail.php?id=<?= (int)$row['id'] ?>">查看</a></td>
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
