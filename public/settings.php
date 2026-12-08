<?php
/**
 * 兆远物流调度系统 - 系统设置 / 调度账号
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$user = current_user();
$errors = [];
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action');

    if ($action === 'profile') {
        $displayName = post_param('display_name');
        if ($displayName === '' || mb_strlen($displayName) > 20) {
            $errors[] = '姓名不能为空且不得超过 20 个字符。';
        }
        if (!$errors) {
            $stmt = $pdo->prepare('UPDATE users SET display_name = :n WHERE id = :id');
            $stmt->execute([':n' => $displayName, ':id' => (int)$user['id']]);
            $_SESSION['display_name'] = $displayName;
            $notice = '账号信息已更新。';
            $user = current_user();
        }
    } elseif ($action === 'password') {
        $oldPassword = (string)($_POST['old_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int)$user['id']]);
        $hash = (string)($stmt->fetchColumn() ?: '');

        if (!password_verify($oldPassword, $hash)) {
            $errors[] = '原口令不正确。';
        }
        if (strlen($newPassword) < 8) {
            $errors[] = '新口令长度不得少于 8 位。';
        }
        if ($newPassword !== $confirm) {
            $errors[] = '两次输入的新口令不一致。';
        }
        if (!$errors) {
            $stmt = $pdo->prepare('UPDATE users SET password = :p WHERE id = :id');
            $stmt->execute([':p' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => (int)$user['id']]);
            $notice = '登录口令已更新，下次登录请使用新口令。';
        }
    }
}

// 调度账号列表
$stmt = $pdo->prepare('SELECT id, username, display_name, role, created_at FROM users ORDER BY id ASC');
$stmt->execute();
$accounts = $stmt->fetchAll();

// 承运商与调度参数概览
$stmt = $pdo->prepare('SELECT COUNT(*) FROM carriers');
$stmt->execute();
$carrierCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM customers');
$stmt->execute();
$customerCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM waybills');
$stmt->execute();
$waybillCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM exceptions');
$stmt->execute();
$exceptionCount = (int)$stmt->fetchColumn();

render_header('系统设置', 'settings');
?>
<?php if ($notice !== ''): ?>
<div class="alert ok"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($errors): ?>
<div class="alert">
    <?php foreach ($errors as $item): ?>
    <div><?= e($item) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="two-col">
    <div>
        <div class="card" style="margin-bottom:16px;">
            <div class="card-head">
                <h2>我的账号</h2>
                <span class="muted"><?= e($user['role']) ?></span>
            </div>
            <div class="card-body">
                <form method="post" action="/settings.php" autocomplete="off">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="profile">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="display_name">显示姓名</label>
                            <input type="text" id="display_name" name="display_name" value="<?= e($user['display_name']) ?>" maxlength="20" required>
                        </div>
                        <div class="form-field">
                            <label for="username_view">调度账号</label>
                            <input type="text" id="username_view" value="<?= e($user['username']) ?>" disabled>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn">保存信息</button>
                        <span class="help">调度账号由管理员分配，不可自行修改</span>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2>修改登录口令</h2>
                <span class="muted">至少 8 位</span>
            </div>
            <div class="card-body">
                <form method="post" action="/settings.php" autocomplete="off">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="password">
                    <div class="form-grid" style="grid-template-columns:1fr;">
                        <div class="form-field">
                            <label for="old_password">原口令</label>
                            <input type="password" id="old_password" name="old_password" required>
                        </div>
                        <div class="form-field">
                            <label for="new_password">新口令</label>
                            <input type="password" id="new_password" name="new_password" minlength="8" required>
                        </div>
                        <div class="form-field">
                            <label for="confirm_password">确认新口令</label>
                            <input type="password" id="confirm_password" name="confirm_password" minlength="8" required>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-amber">更新口令</button>
                        <span class="help">修改后当前会话保持有效</span>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div>
        <div class="card" style="margin-bottom:16px;">
            <div class="card-head">
                <h2>调度账号</h2>
                <span class="muted">共 <?= count($accounts) ?> 个</span>
            </div>
            <div class="card-body">
                <?php foreach ($accounts as $item): ?>
                <div class="account-row">
                    <div class="account-avatar"><?= e(mb_substr((string)$item['display_name'], 0, 1)) ?></div>
                    <div class="account-main">
                        <strong><?= e($item['display_name']) ?><?= (int)$item['id'] === (int)$user['id'] ? '（当前登录）' : '' ?></strong>
                        <span><?= e($item['username']) ?></span>
                    </div>
                    <div class="li-side">
                        <span class="badge info"><?= e($item['role']) ?></span>
                        <div class="mono" style="margin-top:4px;font-size:10px;"><?= e(substr((string)$item['created_at'], 0, 10)) ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card" style="margin-bottom:16px;">
            <div class="card-head">
                <h2>业务数据规模</h2>
                <span class="muted">当前库</span>
            </div>
            <div class="card-body">
                <table class="mini-table">
                    <tbody>
                        <tr>
                            <td>合作承运商</td>
                            <td class="num"><?= (int)$carrierCount ?> 家</td>
                        </tr>
                        <tr>
                            <td>在册客户</td>
                            <td class="num"><?= (int)$customerCount ?> 家</td>
                        </tr>
                        <tr>
                            <td>历史运单</td>
                            <td class="num"><?= (int)$waybillCount ?> 票</td>
                        </tr>
                        <tr>
                            <td>异常件记录</td>
                            <td class="num"><?= (int)$exceptionCount ?> 单</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2>调度参数</h2>
                <span class="muted">制度约定</span>
            </div>
            <div class="card-body">
                <div class="help" style="line-height:2;">
                    发车前复磅容差：±0.3 吨<br>
                    异常件首次响应：30 分钟<br>
                    对账差异升级阈值：500 元<br>
                    夜间发车复核：20:00 以后<br>
                    单据归档保留：36 个月
                </div>
            </div>
        </div>
    </div>
</div>
<?php
render_footer();
