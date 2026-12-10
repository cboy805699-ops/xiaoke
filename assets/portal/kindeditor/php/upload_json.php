<?php
/**
 * KindEditor 图片上传（已加固：登录 + 网站归属 + 仅图片 + 内容校验）
 */
require_once 'auth.php';
require_once 'JSON.php';

$ext_arr = kindeditorAllowedImageExt();
$max_size = 2 * 1024 * 1024;

$save_path = kindeditorSaveRoot($website_id) . 'image/';
$save_url = kindeditorSaveUrlRoot($website_id) . 'image/';

if (!is_dir($save_path)) {
    mkdir($save_path, 0755, true);
}

function kindeditorAlert($msg) {
    header('Content-Type: application/json; charset=UTF-8');
    $json = new Services_JSON();
    echo $json->encode(['error' => 1, 'message' => $msg]);
    exit;
}

if (!empty($_FILES['imgFile']['error'])) {
    kindeditorAlert('上传失败，请重试');
}

if (empty($_FILES) || empty($_FILES['imgFile'])) {
    kindeditorAlert('请选择图片');
}

$file_name = $_FILES['imgFile']['name'];
$tmp_name = $_FILES['imgFile']['tmp_name'];
$file_size = (int) $_FILES['imgFile']['size'];

if (!$file_name || !is_uploaded_file($tmp_name)) {
    kindeditorAlert('上传失败');
}

if ($file_size <= 0 || $file_size > $max_size) {
    kindeditorAlert('图片大小不能超过 2MB');
}

$temp_arr = explode('.', $file_name);
$file_ext = strtolower(trim(array_pop($temp_arr)));

if (!in_array($file_ext, $ext_arr, true)) {
    kindeditorAlert('仅允许上传 JPG、PNG、GIF、WebP 图片');
}

if (!kindeditorIsRealImage($tmp_name)) {
    kindeditorAlert('文件不是有效的图片');
}

$ymd = date('Ymd');
$save_path .= $ymd . '/';
$save_url .= $ymd . '/';
if (!is_dir($save_path)) {
    mkdir($save_path, 0755, true);
}

$new_file_name = date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $file_ext;
$file_path = $save_path . $new_file_name;

if (!move_uploaded_file($tmp_name, $file_path)) {
    kindeditorAlert('保存文件失败');
}

@chmod($file_path, 0644);

header('Content-Type: application/json; charset=UTF-8');
$json = new Services_JSON();
echo $json->encode(['error' => 0, 'url' => $save_url . $new_file_name]);
