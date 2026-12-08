<?php
/**
 * 兆远物流调度系统 - 司机档案（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$license = query_param('license');
$fleet = query_param('fleet');
$status = query_param('status');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(emp_no LIKE :kw OR name LIKE :kw OR phone LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($license !== '') {
    $where[] = 'license_type = :license';
    $params[':license'] = $license;
}
if ($fleet !== '') {
    $where[] = 'fleet = :fleet';
    $params[':fleet'] = $fleet;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}

$sql = 'SELECT * FROM drivers';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY emp_no ASC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT DISTINCT fleet FROM drivers ORDER BY fleet');
$stmt->execute();
$fleets = $stmt->fetchAll(PDO::FETCH_COLUMN);
$stmt = $pdo->prepare('SELECT DISTINCT license_type FROM drivers ORDER BY license_type');
$stmt->execute();
$licenses = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 各司机当前配车
$stmt = $pdo->prepare('SELECT driver_name, plate_no, status FROM vehicles');
$stmt->execute();
$vehicleMap = [];
foreach ($stmt->fetchAll() as $item) {
    $vehicleMap[(string)$item['driver_name']] = $item;
}

render_header('司机档案', 'drivers');
?>
<div class="grid grid-4" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">档案人数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">人</span></p>
    </div>
    <div class="stat is-amber">
        <p class="stat-label">A2 驾照</p>
        <p class="stat-value"><?= count(array_filter($rows, static fn($r) => $r['license_type'] === 'A2')) ?><span class="unit">人</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">所属车队</p>
        <p class="stat-value"><?= count($fleets) ?><span class="unit">个</span></p>
    </div>
    <div class="stat is-danger">
        <p class="stat-label">休假 / 停用</p>
        <p class="stat-value"><?= count(array_filter($rows, static fn($r) => $r['status'] !== '在职')) ?><span class="unit">人</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/drivers.php">
    <div class="field grow">
        <label for="keyword">工号 / 姓名 / 手机</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 ZY-D001 或 张建国">
    </div>
    <div class="field">
        <label for="license">驾照类型</label>
        <select id="license" name="license">
            <option value="">全部驾照</option>
            <?php foreach ($licenses as $item): ?>
            <option value="<?= e($item) ?>"<?= $license === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="fleet">所属车队</label>
        <select id="fleet" name="fleet">
            <option value="">全部车队</option>
            <?php foreach ($fleets as $item): ?>
            <option value="<?= e($item) ?>"<?= $fleet === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">在岗状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach (['在职', '休假', '离职'] as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/drivers.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>工号</th>
                <th>姓名</th>
                <th>驾照类型</th>
                <th>所属车队</th>
                <th>联系电话</th>
                <th>入职日期</th>
                <th>当前配车</th>
                <th>状态</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="8">
                    <div class="empty">
                        <strong>没有符合条件的司机</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <?php $vehicle = $vehicleMap[(string)$row['name']] ?? null; ?>
            <tr>
                <td class="mono"><?= e($row['emp_no']) ?></td>
                <td><?= e($row['name']) ?></td>
                <td><span class="badge info"><?= e($row['license_type']) ?></span></td>
                <td><?= e($row['fleet']) ?></td>
                <td class="mono sub"><?= e($row['phone']) ?></td>
                <td class="mono sub"><?= e($row['hire_date']) ?></td>
                <td class="mono sub">
                    <?php if ($vehicle): ?>
                    <?= e($vehicle['plate_no']) ?>
                    <?php else: ?>
                    —
                    <?php endif; ?>
                </td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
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
