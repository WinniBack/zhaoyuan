<?php
/**
 * 兆远物流调度系统 - 合作方轨迹接口探测
 *
 * 调度台在对接新合作方前，从本机访问对方轨迹接口确认可达性。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$endpoint = isset($_GET['endpoint']) ? (string)$_GET['endpoint'] : '';

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $endpoint,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => 0,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_CONNECTTIMEOUT => 5,
]);

$body = curl_exec($ch);
$statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$error = curl_error($ch);
curl_close($ch);

if (!is_string($body)) {
    $body = '';
}

json_out([
    'bridge' => 'zylog.ssrf.track_probe',
    'endpoint' => $endpoint,
    'status_code' => $statusCode,
    'content_type' => $contentType,
    'body' => mb_substr($body, 0, 4000),
    'error' => $error,
]);
