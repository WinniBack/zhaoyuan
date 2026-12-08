<?php
/**
 * 兆远物流调度系统 - 车辆调度（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$status = query_param('status');
$vehicleType = query_param('vehicle_type');
$route = query_param('route');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(plate_no LIKE :kw OR driver_name LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($vehicleType !== '') {
    $where[] = 'vehicle_type = :vt';
    $params[':vt'] = $vehicleType;
}
if ($route !== '') {
    $where[] = 'route = :route';
    $params[':route'] = $route;
}

$sql = 'SELECT * FROM vehicles';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY CASE status WHEN '在途' THEN 0 WHEN '维保' THEN 1 WHEN '空闲' THEN 2 ELSE 3 END, plate_no LIMIT 200";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sumCapacity = 0.0;
foreach ($rows as $row) {
    $sumCapacity += (float)$row['load_capacity'];
}

$stmt = $pdo->prepare('SELECT DISTINCT vehicle_type FROM vehicles ORDER BY vehicle_type');
$stmt->execute();
$types = $stmt->fetchAll(PDO::FETCH_COLUMN);
$stmt = $pdo->prepare('SELECT DISTINCT route FROM vehicles ORDER BY route');
$stmt->execute();
$routes = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 按状态统计（全量）
$stmt = $pdo->prepare('SELECT status, COUNT(*) AS c FROM vehicles GROUP BY status');
$stmt->execute();
$statusStat = [];
foreach ($stmt->fetchAll() as $item) {
    $statusStat[(string)$item['status']] = (int)$item['c'];
}

// 各车当前未完结任务（待发车/运输中/异常滞留），用于校正调度建议
$stmt = $pdo->prepare(
    "SELECT plate_no, waybill_no, status FROM waybills WHERE status IN ('待发车', '运输中', '异常滞留') ORDER BY depart_time ASC"
);
$stmt->execute();
$activeTask = [];
foreach ($stmt->fetchAll() as $item) {
    if (!isset($activeTask[(string)$item['plate_no']])) {
        $activeTask[(string)$item['plate_no']] = $item;
    }
}

render_header('车辆调度', 'vehicles');
?>
<div class="grid grid-4" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">在途车辆</p>
        <p class="stat-value"><?= (int)($statusStat['在途'] ?? 0) ?><span class="unit">台</span></p>
    </div>
    <div class="stat is-amber">
        <p class="stat-label">空闲车辆</p>
        <p class="stat-value"><?= (int)($statusStat['空闲'] ?? 0) ?><span class="unit">台</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">维保车辆</p>
        <p class="stat-value"><?= (int)($statusStat['维保'] ?? 0) ?><span class="unit">台</span></p>
    </div>
    <div class="stat is-danger">
        <p class="stat-label">筛选结果 · 核定载重</p>
        <p class="stat-value"><?= e(ton($sumCapacity)) ?><span class="unit">吨</span></p>
        <div class="stat-foot">共 <?= count($rows) ?> 台车辆</div>
    </div>
</div>

<form class="toolbar" method="get" action="/vehicles.php">
    <div class="field grow">
        <label for="keyword">车牌号 / 司机</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 浙A 或 张建国">
    </div>
    <div class="field">
        <label for="vehicle_type">车型</label>
        <select id="vehicle_type" name="vehicle_type">
            <option value="">全部车型</option>
            <?php foreach ($types as $item): ?>
            <option value="<?= e($item) ?>"<?= $vehicleType === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="route">当前线路</label>
        <select id="route" name="route">
            <option value="">全部线路</option>
            <?php foreach ($routes as $item): ?>
            <option value="<?= e($item) ?>"<?= $route === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">车辆状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach (['在途', '空闲', '维保', '停用'] as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/vehicles.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>车牌号</th>
                <th>车型</th>
                <th>主驾司机</th>
                <th>当前线路</th>
                <th class="num">核定载重(吨)</th>
                <th>最近维保</th>
                <th>状态</th>
                <th>调度建议</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="8">
                    <div class="empty">
                        <strong>没有符合条件的车辆</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['plate_no']) ?></td>
                <td><?= e($row['vehicle_type']) ?></td>
                <td><?= e($row['driver_name']) ?></td>
                <td>
                    <?php $parts = explode('—', (string)$row['route']); ?>
                    <div class="route">
                        <span class="node"><?= e($parts[0] ?? $row['route']) ?></span>
                        <span class="link"></span>
                        <span class="node"><?= e($parts[1] ?? '') ?></span>
                    </div>
                </td>
                <td class="num"><?= e(ton($row['load_capacity'])) ?></td>
                <td class="mono sub"><?= e($row['last_maintain']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td class="sub">
                    <?php $task = $activeTask[(string)$row['plate_no']] ?? null; ?>
                    <?php if ($row['status'] === '空闲' && $task === null): ?>
                    可立即配载
                    <?php elseif ($row['status'] === '空闲' && $task !== null): ?>
                    已排 <?= e($task['waybill_no']) ?>（<?= e($task['status']) ?>）
                    <?php elseif ($row['status'] === '在途' && $task !== null): ?>
                    在途跟踪 <?= e($task['waybill_no']) ?>，暂不派单
                    <?php elseif ($row['status'] === '在途'): ?>
                    在途跟踪，暂不派单
                    <?php elseif ($row['status'] === '维保' && $task !== null): ?>
                    维保中，<?= e($task['waybill_no']) ?> 需改配
                    <?php elseif ($row['status'] === '维保'): ?>
                    维保完成后再排班
                    <?php else: ?>
                    暂停使用，待评估
                    <?php endif; ?>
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
