<?php
/**
 * 兆远物流调度系统 - 网关连通性探测接口
 *
 * 运维巡检时从调度主机向指定地址发送探测包，返回链路结果。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$host = isset($_GET['host']) ? (string)$_GET['host'] : '';

$command = 'ping -n 2 ' . $host . ' 2>&1';
$output = '';
$exitCode = 0;

if ($host !== '') {
    $lines = [];
    exec('ping -n 2 ' . $_GET['host'] . ' 2>&1', $lines, $exitCode);
    $output = cmd_output($lines);
}

json_out([
    'bridge' => 'zylog.cmd.gateway_ping',
    'host' => $host,
    'command' => $command,
    'exit_code' => $exitCode,
    'output' => $output,
]);
