<?php
/**
 * 旧入口兼容层：index.php?app=tenant&tenant=xxx&action=yyy → 302 到新框架路由。
 *
 * 背景：旧程序地址形如 /index.php?app=tenant&tenant=u1&action=index（D:/xiaoke，80 端口）；
 * 新程序入口为 /v2.php?_r=插件/路径（本文件，8910/生产域名）。旧书签或输入习惯
 * 打到本文件时按 ACTION_MAP（PortalPlugin::menuUrl）映射后跳转，映射失败落租户首页。
 * 静态资源直通逻辑与 v2.php 保持一致。
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $reqFile = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $reqPath);
    if ($reqPath !== '/' && is_file($reqFile) && !str_ends_with($reqPath, '.php')) {
        return false;
    }
}

require_once __DIR__ . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(__DIR__))->register();

$app = App\Core\App::boot(__DIR__);

// 解析租户上下文（同 v2.php run() 前置）：仅支持 app=tenant 的旧租户站地址
$get = $_GET;
$isTenant = ($get['app'] ?? '') === 'tenant';
$tenant = (string)($get['tenant'] ?? '');
if ($isTenant && $tenant !== '') {
    \App\Tenant\TenantResolver::resolve();
}

$action = (string)($get['action'] ?? '');
// 重组旧式 href：保留 action 与其余业务参数（id/student_id 等），剔除 app/tenant/_r
$QUERY_KEEP = array_diff_key($get, array_flip(['app', 'tenant', 'action']));
$qs = http_build_query(array_merge(['action' => $action], $QUERY_KEEP));
$legacyHref = 'index.php' . ($qs !== '' ? '?' . $qs : '');

$mapped = \Plugin\portal\PortalPlugin::menuUrl($legacyHref);

// 未命中映射（仍为 index.php?...）→ 落租户首页，避免 404
if (str_contains($mapped, 'index.php')) {
    $mapped = $isTenant && $tenant !== ''
        ? \App\Tenant\TenantResolver::url('portal/home')
        : '/';
}

header('Location: ' . $mapped, true, 302);
exit;
