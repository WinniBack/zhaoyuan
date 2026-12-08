<?php
/**
 * 兆远物流调度系统 - 运单快捷检索接口
 *
 * 供调度台顶栏的运单号检索使用，返回运单号与承运商。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$code = isset($_GET['code']) ? (string)$_GET['code'] : '';

$sql = "SELECT waybill_no, carrier_name FROM waybills WHERE waybill_no LIKE '%" . $code . "%' ORDER BY id DESC";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'waybill_no' => $row['waybill_no'],
            'carrier_name' => $row['carrier_name'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'zylog.sqli.waybill_search',
    'code' => $code,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
