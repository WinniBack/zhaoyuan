<?php
/**
 * 兆远物流调度系统 - 调度工作台
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$user = current_user();

// 在途运单与待发车/滞留运单
$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM waybills WHERE status = :s");
$stmt->execute([':s' => '运输中']);
$onRoad = (int)($stmt->fetch()['c'] ?? 0);

$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM waybills WHERE status = :s");
$stmt->execute([':s' => '待发车']);
$pendingCount = (int)($stmt->fetch()['c'] ?? 0);

$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM waybills WHERE status = :s");
$stmt->execute([':s' => '异常滞留']);
$strandedCount = (int)($stmt->fetch()['c'] ?? 0);

$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM vehicles WHERE status = :s");
$stmt->execute([':s' => '空闲']);
$idleVehicles = (int)($stmt->fetch()['c'] ?? 0);

// 空闲车辆中已排待发车任务的，不再计为可立即配载
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS c FROM vehicles v
     WHERE v.status = :s AND NOT EXISTS (
         SELECT 1 FROM waybills w
         WHERE w.plate_no = v.plate_no AND w.status IN (:a, :b, :c)
     )"
);
$stmt->execute([':s' => '空闲', ':a' => '待发车', ':b' => '运输中', ':c' => '异常滞留']);
$idleAvailable = (int)($stmt->fetch()['c'] ?? 0);

// 业务数据截止日：以最晚发车时间为准，避免把历史快照标成“今天”
$stmt = $pdo->prepare('SELECT MAX(depart_time) FROM waybills');
$stmt->execute();
$dataThrough = (string)($stmt->fetchColumn() ?: '');

$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM exceptions WHERE progress <> :s");
$stmt->execute([':s' => '已闭环']);
$openExceptions = (int)($stmt->fetch()['c'] ?? 0);

// 本期应付（最新结算期，口径与“结算待办”一致：运费 + 油补 - 扣款）
$stmt = $pdo->prepare('SELECT MAX(period) FROM settlements');
$stmt->execute();
$latestPeriod = (string)($stmt->fetchColumn() ?: date('Y-m'));
$stmt = $pdo->prepare(
    'SELECT COALESCE(SUM(freight), 0) AS f,
            COALESCE(SUM(fuel_subsidy), 0) AS fuel,
            COALESCE(SUM(deduction), 0) AS ded,
            COALESCE(SUM(freight + fuel_subsidy - deduction), 0) AS payable
     FROM settlements WHERE period = :p'
);
$stmt->execute([':p' => $latestPeriod]);
$periodStat = $stmt->fetch() ?: ['f' => 0, 'fuel' => 0, 'ded' => 0, 'payable' => 0];

// 在途运单
$stmt = $pdo->prepare("SELECT * FROM waybills WHERE status IN (:a, :b) ORDER BY depart_time DESC LIMIT 7");
$stmt->execute([':a' => '运输中', ':b' => '异常滞留']);
$onRoadRows = $stmt->fetchAll();

// 各承运商运单量（近六个月，用于配载结构）
$stmt = $pdo->prepare(
    "SELECT carrier_name, COUNT(*) AS cnt, COALESCE(SUM(weight), 0) AS tonnage
     FROM waybills WHERE depart_time >= :from GROUP BY carrier_name ORDER BY cnt DESC LIMIT 6"
);
$stmt->execute([':from' => '2026-04-01']);
$carrierStat = $stmt->fetchAll();
$maxCarrier = 0;
foreach ($carrierStat as $item) {
    $maxCarrier = max($maxCarrier, (int)$item['cnt']);
}

// 结算待办
$stmt = $pdo->prepare("SELECT * FROM settlements WHERE status IN (:a, :b) ORDER BY settle_date ASC LIMIT 5");
$stmt->execute([':a' => '待审核', ':b' => '争议中']);
$pendingSettle = $stmt->fetchAll();

// 异常件
$stmt = $pdo->prepare("SELECT * FROM exceptions WHERE progress <> :s ORDER BY reported_at DESC LIMIT 5");
$stmt->execute([':s' => '已闭环']);
$openExceptionRows = $stmt->fetchAll();

$hour = (int)date('G');
$greeting = $hour < 6 ? '凌晨值守' : ($hour < 12 ? '上午好' : ($hour < 18 ? '下午好' : '晚上好'));

render_header('调度工作台', 'dashboard');
?>
<div class="section-title">
    <h2>调度概览</h2>
    <span>数据截至 <?= e($dataThrough !== '' ? cn_date(substr($dataThrough, 0, 10)) : date('Y年m月d日')) ?>（最近一票发车），结算期 <?= e($latestPeriod) ?></span>
</div>
<div class="grid grid-4" style="margin-bottom:20px;">
    <div class="stat">
        <p class="stat-label">在途运单</p>
        <p class="stat-value"><?= (int)$onRoad ?><span class="unit">票</span></p>
        <div class="stat-foot">另有异常滞留 <?= (int)$strandedCount ?> 票待处理</div>
    </div>
    <div class="stat is-amber">
        <p class="stat-label">空闲车辆</p>
        <p class="stat-value"><?= (int)$idleVehicles ?><span class="unit">台</span></p>
        <div class="stat-foot">可立即配载 <?= (int)$idleAvailable ?> 台 · 已排待发车 <?= (int)($idleVehicles - $idleAvailable) ?> 台</div>
    </div>
    <div class="stat">
        <p class="stat-label">本期应付运费</p>
        <p class="stat-value"><?= e(money($periodStat['payable'])) ?><span class="unit">元</span></p>
        <div class="stat-foot">运费 <?= e(money($periodStat['f'])) ?> + 油补 <?= e(money($periodStat['fuel'])) ?> − 扣款 <?= e(money($periodStat['ded'])) ?></div>
    </div>
    <div class="stat is-danger">
        <p class="stat-label">未闭环异常</p>
        <p class="stat-value"><?= (int)$openExceptions ?><span class="unit">单</span></p>
        <div class="stat-foot">按调度值班表跟进</div>
    </div>
</div>

<div class="two-col">
    <div>
        <div class="card" style="margin-bottom:16px;">
            <div class="card-head">
                <h2>在途运单跟踪</h2>
                <a href="/waybills.php" class="muted">运单管理 →</a>
            </div>
            <div class="card-body tight">
                <div class="table-wrap" style="border:none;box-shadow:none;border-radius:0;">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>运单号</th>
                                <th>线路</th>
                                <th>承运商</th>
                                <th class="num">重量(吨)</th>
                                <th>发车时间</th>
                                <th>状态</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$onRoadRows): ?>
                            <tr><td colspan="6"><div class="empty"><strong>当前没有在途运单</strong>可在运单管理中查看历史记录</div></td></tr>
                            <?php endif; ?>
                            <?php foreach ($onRoadRows as $row): ?>
                            <tr>
                                <td class="mono"><a href="/waybill_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['waybill_no']) ?></a></td>
                                <td>
                                    <div class="route">
                                        <span class="node"><?= e($row['origin']) ?></span>
                                        <span class="link"></span>
                                        <span class="node"><?= e($row['destination']) ?></span>
                                    </div>
                                </td>
                                <td class="sub"><?= e($row['carrier_name']) ?></td>
                                <td class="num"><?= e(ton($row['weight'])) ?></td>
                                <td class="mono sub"><?= e($row['depart_time']) ?></td>
                                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:16px;">
            <div class="card-head">
                <h2>承运商运单结构</h2>
                <span class="muted">2026-04 起累计</span>
            </div>
            <div class="card-body">
                <table class="mini-table">
                    <thead>
                        <tr>
                            <th>承运商</th>
                            <th class="num">运单数</th>
                            <th class="num">累计吨位</th>
                            <th style="width:32%;">占比</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($carrierStat as $item): ?>
                        <tr>
                            <td><?= e($item['carrier_name']) ?></td>
                            <td class="num"><?= (int)$item['cnt'] ?></td>
                            <td class="num"><?= e(ton($item['tonnage'])) ?></td>
                            <td>
                                <div class="progress"><i style="width:<?= e(number_format($maxCarrier > 0 ? (int)$item['cnt'] / $maxCarrier * 100 : 0, 1, '.', '')) ?>%"></i></div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2>待处理异常</h2>
                <a href="/exceptions.php" class="muted">异常件处理 →</a>
            </div>
            <div class="card-body tight">
                <div class="table-wrap" style="border:none;box-shadow:none;border-radius:0;">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>异常单号</th>
                                <th>运单号</th>
                                <th>类型</th>
                                <th>异常说明</th>
                                <th>上报时间</th>
                                <th>处理进度</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$openExceptionRows): ?>
                            <tr><td colspan="6"><div class="empty"><strong>暂无未闭环异常</strong>未闭环异常均已处理完毕</div></td></tr>
                            <?php endif; ?>
                            <?php foreach ($openExceptionRows as $row): ?>
                            <tr>
                                <td class="mono"><?= e($row['exception_no']) ?></td>
                                <td class="mono sub"><?= e($row['waybill_no']) ?></td>
                                <td><?= e($row['type']) ?></td>
                                <td class="sub" style="max-width:260px;white-space:normal;line-height:1.6;"><?= e($row['remark'] !== '' ? $row['remark'] : '—') ?></td>
                                <td class="mono sub"><?= e(short_time($row['reported_at'])) ?></td>
                                <td><span class="badge <?= e(status_class((string)$row['progress'])) ?>"><?= e($row['progress']) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div>
        <div class="card" style="margin-bottom:16px;">
            <div class="card-head">
                <h2><?= e($greeting) ?>，<?= e($user['display_name']) ?></h2>
                <span class="muted"><?= e($user['role']) ?></span>
            </div>
            <div class="card-body">
                <div class="note">
                    当前在途 <strong><?= (int)$onRoad ?></strong> 票、待发车 <strong><?= (int)$pendingCount ?></strong> 票、异常滞留 <strong><?= (int)$strandedCount ?></strong> 票，
                    空闲车辆 <strong><?= (int)$idleAvailable ?></strong> 台可立即配载；
                    另有 <strong><?= (int)$openExceptions ?></strong> 单异常待闭环。
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:16px;">
            <div class="card-head">
                <h2>结算待办</h2>
                <a href="/settlements.php" class="muted">对账列表 →</a>
            </div>
            <div class="card-body tight">
                <ul class="list-plain">
                    <?php if (!$pendingSettle): ?>
                    <li><div class="li-main"><strong>本期对账已完成</strong><span>暂无待审核或争议中的对账单</span></div></li>
                    <?php endif; ?>
                    <?php foreach ($pendingSettle as $row): ?>
                    <li>
                        <span class="dot"></span>
                        <div class="li-main">
                            <strong><?= e($row['carrier_name']) ?></strong>
                            <span><?= e($row['settle_no']) ?> · 结算期 <?= e($row['period']) ?> · 应付 <?= e(money((float)$row['freight'] + (float)$row['fuel_subsidy'] - (float)$row['deduction'])) ?> 元</span>
                        </div>
                        <div class="li-side">
                            <span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2>调度值班提示</h2>
                <span class="muted">内部制度</span>
            </div>
            <div class="card-body">
                <div class="notice" style="margin-bottom:12px;">
                    运单发车前须完成车辆复磅与司机资质核对，超载车辆一律不得出场。
                </div>
                <div class="help">
                    1. 异常件 30 分钟内响应，2 小时内首次反馈客户；<br>
                    2. 承运商对账差异超过 500 元须走争议流程；<br>
                    3. 夜间 20:00 后发车指令需调度主管复核。
                </div>
            </div>
        </div>
    </div>
</div>
<?php
render_footer();
