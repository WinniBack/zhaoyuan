<?php
/**
 * 兆远物流调度系统 - 退出登录
 */

require_once __DIR__ . '/../app/bootstrap.php';

logout_session();
header('Location: /index.php');
exit;
