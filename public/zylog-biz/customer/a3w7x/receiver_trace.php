<?php
/**
 * 兆远物流调度系统 - 收件人轨迹查询接口
 *
 * 客服按收件人手机号查询收货点登记信息，用于轨迹核对。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$phone = isset($_GET['phone']) ? (string)$_GET['phone'] : '';

$sql = "SELECT receiver_name, city FROM receivers WHERE phone = '" . $phone . "' ORDER BY id DESC";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'receiver_name' => $row['receiver_name'],
            'city' => $row['city'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'zylog.sqli.receiver_trace',
    'phone' => $phone,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
