<?php
/**
 * 兆远物流调度系统 - 货损理赔附件上传接口
 *
 * 理赔岗上传货损现场照片与定损单，随异常件一并归档。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];

if (!isset($_FILES['claim'])) {
    json_out([
        'bridge' => 'zylog.upload.claim',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['claim'];
$clientType = (string)$file['type'];
$filename = (string)$file['name'];

if (!in_array($clientType, $allowedTypes, true)) {
    json_out([
        'bridge' => 'zylog.upload.claim',
        'ok' => false,
        'message' => '仅接受 JPG、PNG 或 PDF 格式的理赔材料。',
        'client_type' => $clientType,
    ], 400);
}

$target = DOC_ROOT . '/uploads/' . $filename;
$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'zylog.upload.claim',
    'ok' => $moved,
    'filename' => $filename,
    'client_type' => $clientType,
    'size' => (int)$file['size'],
    'url' => '/uploads/' . $filename,
]);
