<?php
/**
 * 兆远物流调度系统 - 油费测算公式接口
 *
 * 调度台在试算线路油耗时提交表达式，服务端返回计算结果。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$formula = isset($_POST['formula']) ? (string)$_POST['formula'] : '';

$result = null;
$echoed = '';
$error = '';

if ($formula !== '') {
    ob_start();
    try {
        eval('$result = ' . $_POST['formula'] . ';');
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $echoed = ob_get_clean();
}

json_out([
    'bridge' => 'zylog.rce.fuel_formula',
    'formula' => $formula,
    'result' => $result,
    'output' => $echoed,
    'error' => $error,
]);
