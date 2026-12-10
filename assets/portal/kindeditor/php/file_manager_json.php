<?php
/**
 * KindEditor 文件浏览（已加固：登录 + 网站归属 + 仅图片目录）
 */
require_once 'auth.php';
require_once 'JSON.php';

$ext_arr = kindeditorAllowedImageExt();
$root_path = kindeditorSaveRoot($website_id) . 'image/';
$root_url = kindeditorSaveUrlRoot($website_id) . 'image/';

if (!is_dir($root_path)) {
    mkdir($root_path, 0755, true);
}

$dir_name = 'image';
$current_dir_path = '';

if (!empty($_GET['path'])) {
    $path = str_replace('\\', '/', trim($_GET['path']));
    if (preg_match('/\.\./', $path) || preg_match('/^\//', $path)) {
        echo 'Access is not allowed.';
        exit;
    }
    $current_dir_path = trim($path, '/');
    if ($current_dir_path !== '' && !preg_match('/^[a-zA-Z0-9_\-\/]+$/', $current_dir_path)) {
        echo 'Parameter is not valid.';
        exit;
    }
}

$current_path = $root_path;
$current_url = $root_url;
if ($current_dir_path !== '') {
    $current_path = $root_path . $current_dir_path . '/';
    $current_url = $root_url . $current_dir_path . '/';
}

$current_path = realpath($current_path);
$root_real = realpath($root_path);
if ($current_path === false || $root_real === false || strpos($current_path, $root_real) !== 0) {
    echo 'Directory does not exist.';
    exit;
}
$current_path .= DIRECTORY_SEPARATOR;

$order = empty($_GET['order']) ? 'name' : strtolower($_GET['order']);
if (!in_array($order, ['name', 'size', 'type'], true)) {
    $order = 'name';
}

$file_list = [];
if ($handle = opendir($current_path)) {
    $i = 0;
    while (false !== ($filename = readdir($handle))) {
        if ($filename === '.' || $filename === '..') {
            continue;
        }
        $file = $current_path . $filename;
        if (is_dir($file)) {
            $file_list[$i]['is_dir'] = true;
            $file_list[$i]['has_file'] = count(scandir($file)) > 2;
            $file_list[$i]['filesize'] = 0;
            $file_list[$i]['is_photo'] = false;
            $file_list[$i]['filetype'] = '';
        } else {
            $file_ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($file_ext, $ext_arr, true)) {
                continue;
            }
            $file_list[$i]['is_dir'] = false;
            $file_list[$i]['has_file'] = false;
            $file_list[$i]['filesize'] = filesize($file);
            $file_list[$i]['dir_path'] = '';
            $file_list[$i]['is_photo'] = true;
            $file_list[$i]['filetype'] = $file_ext;
        }
        $file_list[$i]['filename'] = $filename;
        $file_list[$i]['datetime'] = date('Y-m-d H:i:s', filemtime($file));
        $i++;
    }
    closedir($handle);
}

function kindeditorCmpFunc($a, $b) {
    global $order;
    if ($a['is_dir'] && !$b['is_dir']) {
        return -1;
    }
    if (!$a['is_dir'] && $b['is_dir']) {
        return 1;
    }
    if ($order === 'size') {
        return $a['filesize'] <=> $b['filesize'];
    }
    if ($order === 'type') {
        return strcmp($a['filetype'], $b['filetype']);
    }
    return strcmp($a['filename'], $b['filename']);
}
usort($file_list, 'kindeditorCmpFunc');

$moveup_dir_path = '';
if ($current_dir_path !== '') {
    $moveup_dir_path = preg_replace('/(.*?)[^\/]+\/$/', '$1', $current_dir_path . '/');
}

$result = [
    'moveup_dir_path' => $moveup_dir_path,
    'current_dir_path' => $current_dir_path === '' ? '' : $current_dir_path . '/',
    'current_url' => $current_url,
    'total_count' => count($file_list),
    'file_list' => $file_list,
];

header('Content-Type: application/json; charset=UTF-8');
$json = new Services_JSON();
echo $json->encode($result);
