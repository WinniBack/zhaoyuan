<?php
/**
 * 兆远物流调度系统 - 承运商运费台账接口
 *
 * 结算岗按承运商查询本期运费台账，返回对账单号与运费金额。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$carrierId = isset($_GET['carrier_id']) ? (string)$_GET['carrier_id'] : '';

$sql = "SELECT settle_no, freight FROM settlements WHERE carrier_id = '" . $carrierId . "' ORDER BY id DESC";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'settle_no' => $row['settle_no'],
            'freight' => $row['freight'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'zylog.sqli.freight_ledger',
    'carrier_id' => $carrierId,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
