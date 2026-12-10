<?php
/**
 * KindEditor 上传鉴权：须登录且拥有对应网站
 */
require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';

initSession();

function kindeditorJsonError($message) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['error' => 1, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isLoggedIn()) {
    kindeditorJsonError('请先登录');
}

$website_id = isset($_GET['website_id']) ? (int) $_GET['website_id'] : 0;
if ($website_id <= 0) {
    kindeditorJsonError('无效的网站 ID');
}

$user_id = (int) $_SESSION['user_id'];
$website = $db->fetchOne(
    'SELECT id FROM user_websites WHERE id = ? AND user_id = ? AND deleted_at IS NULL',
    [$website_id, $user_id]
);
if (!$website) {
    kindeditorJsonError('无权限操作此网站');
}

function kindeditorSaveRoot($website_id) {
    $root = dirname(__DIR__) . '/attached/' . (int) $website_id . '/';
    if (!is_dir($root)) {
        mkdir($root, 0755, true);
    }
    return realpath($root) . DIRECTORY_SEPARATOR;
}

function kindeditorSaveUrlRoot($website_id) {
    $php_url = dirname($_SERVER['PHP_SELF']) . '/';
    return $php_url . '../attached/' . (int) $website_id . '/';
}

function kindeditorAllowedImageExt() {
    return ['gif', 'jpg', 'jpeg', 'png', 'webp'];
}

function kindeditorIsRealImage($filePath) {
    if (!is_uploaded_file($filePath) && !is_file($filePath)) {
        return false;
    }
    $imageInfo = @getimagesize($filePath);
    return $imageInfo !== false;
}
