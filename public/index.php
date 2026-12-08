<?php
/**
 * 兆远物流调度系统 - 登录
 */

require_once __DIR__ . '/../app/bootstrap.php';

if (is_logged_in()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = post_param('username');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = '请输入调度账号与口令。';
    } else {
        $user = attempt_login($pdo, $username, $password);
        if ($user === null) {
            $error = '账号或口令不正确，请重新输入。';
        } else {
            login_session($user);
            header('Location: /dashboard.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登录 · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body class="login-body">
<div class="login-panel">
    <section class="login-intro">
        <div class="login-logo">
            <div class="mark">ZY</div>
            <div>
                <strong><?= e(APP_NAME) ?></strong>
                <span>Zhaoyuan Logistics</span>
            </div>
        </div>
        <h2>干线调度 · 一站协同</h2>
        <p class="lead">
            覆盖运单受理、车辆调度、承运结算与异常处理全流程，
            调度指令、在途节点与对账结果在同一处闭环。
        </p>
        <div class="login-metrics">
            <div>
                <b>22</b>
                <span>在册运单</span>
            </div>
            <div>
                <b>12</b>
                <span>调度车辆</span>
            </div>
            <div>
                <b>10</b>
                <span>合作承运商</span>
            </div>
            <div>
                <b>24h</b>
                <span>调度值守</span>
            </div>
        </div>
    </section>

    <section class="login-form-wrap">
        <h3>调度账号登录</h3>
        <p class="sub">请使用公司分配的调度账号进入系统</p>

        <?php if ($error !== ''): ?>
        <div class="login-alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="/index.php" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <div class="login-field">
                <label for="username">调度账号</label>
                <input type="text" id="username" name="username" value="<?= e($username) ?>" placeholder="name@zhaoyuan-log.cn" required>
            </div>
            <div class="login-field">
                <label for="password">登录口令</label>
                <input type="password" id="password" name="password" placeholder="请输入登录口令" required>
            </div>
            <button type="submit" class="login-submit">进入调度台</button>
        </form>

        <div class="login-notice">
            调度账号由调度中心统一分配。口令连续输入错误 5 次将锁定 30 分钟，
            离岗时请点击右上角退出登录。
        </div>

        <p class="login-foot">© <?= e(date('Y')) ?> <?= e(APP_COMPANY) ?></p>
    </section>
</div>
</body>
</html>
