<?php
/**
 * 兆远物流调度系统 - 页面框架（页头 / 页脚）
 */

declare(strict_types=1);

/**
 * 输出页面头部与左侧导航。
 *
 * @param string $title  页面标题
 * @param string $active 当前导航标识
 */
function render_header(string $title, string $active = ''): void
{
    $user = current_user();
    $nav = [
        'dashboard' => ['/dashboard.php', '调度工作台', '台'],
        'waybills' => ['/waybills.php', '运单管理', '单'],
        'vehicles' => ['/vehicles.php', '车辆调度', '车'],
        'settlements' => ['/settlements.php', '结算对账', '结'],
        'customers' => ['/customers.php', '客户管理', '客'],
        'drivers' => ['/drivers.php', '司机档案', '司'],
        'exceptions' => ['/exceptions.php', '异常件处理', '异'],
        'settings' => ['/settings.php', '系统设置', '设'],
    ];
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark">ZY</div>
            <div class="brand-text">
                <strong><?= e(APP_NAME) ?></strong>
                <span>ZHAOYUAN LOGISTICS</span>
            </div>
        </div>
        <div class="line-mark"><span></span><span></span><span></span></div>
        <nav class="nav">
            <?php foreach ($nav as $key => $item): ?>
            <a class="nav-item<?= $active === $key ? ' is-active' : '' ?>" href="<?= e($item[0]) ?>">
                <span class="nav-glyph"><?= e($item[2]) ?></span>
                <span class="nav-label"><?= e($item[1]) ?></span>
            </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-foot">
            <div class="seal">
                <span class="seal-dot"></span>
                调度中心 · 在岗
            </div>
            <div class="user-card">
                <div class="user-avatar"><?= e(mb_substr((string)($user['display_name'] ?? '调'), 0, 1)) ?></div>
                <div class="user-meta">
                    <strong><?= e($user['display_name'] ?? '') ?></strong>
                    <span><?= e($user['role'] ?? '') ?></span>
                </div>
            </div>
            <a class="logout-link" href="/logout.php">退出登录</a>
        </div>
    </aside>
    <main class="main">
        <header class="page-head">
            <div class="page-head-title">
                <p class="page-eyebrow"><?= e(APP_COMPANY) ?></p>
                <h1><?= e($title) ?></h1>
            </div>
            <div class="page-head-side">
                <span class="clock"><?= e(date('Y年m月d日')) ?></span>
                <span class="shift">白班 08:00—20:00</span>
            </div>
        </header>
        <div class="page-body">
<?php
}

/**
 * 输出页面尾部。
 */
function render_footer(): void
{
    ?>
        </div>
        <footer class="page-foot">
            <span>© <?= e(date('Y')) ?> <?= e(APP_COMPANY) ?> · <?= e(APP_NAME) ?></span>
            <span>调度指令以系统记录为准，纸质单据按档案制度留存</span>
        </footer>
    </main>
</div>
</body>
</html>
<?php
}

/**
 * 状态徽标样式名。
 */
function status_class(string $status): string
{
    $map = [
        '已签收' => 'ok',
        '运输中' => 'info',
        '待发车' => 'warn',
        '异常滞留' => 'danger',
        '在途' => 'info',
        '在岗' => 'ok',
        '空闲' => 'ok',
        '维保' => 'warn',
        '停用' => 'muted',
        '休假' => 'muted',
        '在职' => 'ok',
        '已结算' => 'ok',
        '已挂账' => 'info',
        '待审核' => 'warn',
        '争议中' => 'danger',
        '待处理' => 'warn',
        '处理中' => 'info',
        '已闭环' => 'ok',
        '合作中' => 'ok',
        '暂停合作' => 'muted',
        '正常' => 'ok',
        '战略客户' => 'info',
        '额度预警' => 'danger',
        '高' => 'danger',
        '中' => 'warn',
        '低' => 'info',
    ];

    return $map[$status] ?? 'info';
}
