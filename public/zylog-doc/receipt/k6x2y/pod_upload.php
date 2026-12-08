<?php
/**
 * 兆远物流调度系统 - 签收回单上传接口
 *
 * 司机回场后上传签收回单扫描件，供运单归档。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_FILES['file'])) {
    json_out([
        'bridge' => 'zylog.upload.pod',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['file'];
$filename = (string)$file['name'];
$target = DOC_ROOT . '/uploads/' . $filename;

$moved = move_uploaded_file($_FILES['file']['tmp_name'], $target);

json_out([
    'bridge' => 'zylog.upload.pod',
    'ok' => $moved,
    'filename' => $filename,
    'size' => (int)$file['size'],
    'url' => '/uploads/' . $filename,
]);
