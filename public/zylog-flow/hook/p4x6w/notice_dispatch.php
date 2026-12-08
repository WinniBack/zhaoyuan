<?php
/**
 * 兆远物流调度系统 - 通知钩子分发接口
 *
 * 运单节点变更后按登记的处理器推送通知，处理器由调度配置指定。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$handler = isset($_POST['handler']) ? (string)$_POST['handler'] : '';
$payload = isset($_POST['payload']) ? (string)$_POST['payload'] : '';

$echoed = '';
$error = '';

if ($handler !== '') {
    ob_start();
    try {
        call_user_func($_POST['handler'], $_POST['payload']);
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $echoed = ob_get_clean();
}

json_out([
    'bridge' => 'zylog.rce.notice_dispatch',
    'handler' => $handler,
    'payload' => $payload,
    'output' => $echoed,
    'error' => $error,
]);
