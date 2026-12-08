<?php
/**
 * 兆远物流调度系统 - 应用引导文件
 *
 * 职责：会话初始化、路径常量、数据库与鉴权模块加载、通用辅助函数。
 */

declare(strict_types=1);

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

define('APP_ROOT', dirname(__DIR__));
define('DOC_ROOT', APP_ROOT . '/public');
define('DB_PATH', APP_ROOT . '/data/zylog.db');
define('APP_NAME', '兆远物流调度系统');
define('APP_COMPANY', '浙江兆远物流供应链有限公司');
define('APP_SHORT', '兆远物流');

require_once APP_ROOT . '/app/db.php';
require_once APP_ROOT . '/app/auth.php';
require_once APP_ROOT . '/app/workflow.php';

// 全局数据库连接
$pdo = db();

/**
 * 输出 JSON 响应并结束请求。
 */
function json_out(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    $json = json_encode($payload, $flags);
    if ($json === false) {
        $json = json_encode(['bridge' => $payload['bridge'] ?? '', 'error' => '响应编码失败'], $flags);
    }
    echo $json;
    exit;
}

/**
 * HTML 输出转义。
 *
 * @param mixed $value
 */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * 金额格式化：千分位 + 两位小数。
 *
 * @param mixed $amount
 */
function money($amount): string
{
    return number_format((float)$amount, 2, '.', ',');
}

/**
 * 吨位格式化：保留一位小数。
 *
 * @param mixed $ton
 */
function ton($ton): string
{
    return number_format((float)$ton, 1, '.', '');
}

/**
 * 日期格式化：2026-09-18 => 2026年09月18日
 */
function cn_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return (string)$date;
    }
    return date('Y年m月d日', $ts);
}

/**
 * 日期时间格式化：2026-09-18 09:30 => 09-18 09:30
 */
function short_time(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return (string)$datetime;
    }
    return date('m-d H:i', $ts);
}

/**
 * 读取 GET 参数并转为去空白字符串。
 */
function query_param(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }
    return trim((string)$value);
}

/**
 * 读取 POST 参数并转为去空白字符串。
 */
function post_param(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }
    return trim((string)$value);
}

/**
 * 统一命令输出编码：Windows 控制台默认 GBK，转为 UTF-8 后再返回 JSON。
 *
 * @param array<int,string> $lines
 */
function cmd_output(array $lines): string
{
    $clean = [];
    foreach ($lines as $line) {
        $line = (string)$line;
        if ($line !== '' && !mb_check_encoding($line, 'UTF-8')) {
            $line = mb_convert_encoding($line, 'UTF-8', 'GBK');
        }
        $clean[] = $line;
    }
    return implode("\n", $clean);
}
