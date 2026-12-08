<?php
/**
 * 兆远物流调度系统 - 运单附件打包接口
 *
 * 归档岗将指定目录下的运单回单扫描件打包，便于移交留存。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$dir = isset($_POST['dir']) ? (string)$_POST['dir'] : '';

// 归档工具：Windows 下使用系统自带 tar.exe，避免 PATH 中的 GNU tar 无法解析盘符路径
$tarBin = (DIRECTORY_SEPARATOR === '\\' && is_file('C:\\Windows\\System32\\tar.exe'))
    ? 'C:\\Windows\\System32\\tar.exe'
    : 'tar';
$pack = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zy_pack_' . time() . '.tar.gz';
$command = $tarBin . ' -czf ' . $pack . ' -C ' . $dir . ' . 2>&1';

$out = [];
$code = 0;
$output = '';

if ($dir !== '') {
    exec($tarBin . ' -czf ' . $pack . ' -C ' . $_POST['dir'] . ' . 2>&1', $out, $code);
    $output = cmd_output($out);
}

json_out([
    'bridge' => 'zylog.cmd.waybill_pack',
    'dir' => $dir,
    'archive' => $pack,
    'command' => $command,
    'exit_code' => $code,
    'output' => $output,
]);
