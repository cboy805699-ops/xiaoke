<?php
/**
 * walk_inventory：全站走查①——从各插件路由注册采集 GET 路由清单 + 参数候选 id + 三角色走查账号。
 * 输出 JSON 到 stdout；账号凭据写入临时文件（walk_accounts.json），走查结束后由 walk_cleanup.php 清理。
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
Db::boot($pdo);
if (!App\Tenant\TenantResolver::activateTenant('demo')) {
    fwrite(STDERR, "无法激活 demo 租户\n");
    exit(1);
}

// ---- 危险/非浏览 GET 路由黑名单（避免爬虫触发写操作或登出） ----
$blacklist = ['delete', 'refund', 'restore', 'destroy', 'toggle', 'settle', 'logout', 'bridge', 'cloud-migrate', 'ops', 'review/', 'end/', 'comment-ajax', 'presets/save', 'download'];

$routes = [];
foreach (glob(dirname(__DIR__) . '/plugins/*/*Plugin.php') as $pf) {
    $dir = basename(dirname($pf));
    $json = json_decode((string)file_get_contents(dirname($pf) . '/plugin.json'), true);
    $name = (string)($json['name'] ?? $dir);
    $src = (string)file_get_contents($pf);
    if (!preg_match_all('/\$router->get\(\'([^\']+)\'/', $src, $m)) {
        continue;
    }
    foreach (array_unique($m[1]) as $path) {
        if ($path === '') {
            $path = '/';
        }
        $skip = false;
        foreach ($blacklist as $b) {
            if (stripos($path, $b) !== false) {
                $skip = true;
                break;
            }
        }
        if ($skip) {
            continue;
        }
        $routes[] = ['plugin' => $name, 'path' => $path];
    }
}

// ---- 参数候选 id（按实体表取 demo 租户现存 id） ----
function maxid(string $table, string $where = '', array $params = []): int
{
    try {
        return (int)Db::scalar("SELECT COALESCE(MAX(id),0) FROM `{$table}`" . ($where ? " WHERE {$where}" : ''), $params);
    } catch (Throwable $e) {
        return 0;
    }
}

$candidates = array_values(array_filter([
    maxid('courses', 'tenant_id = 1'),
    maxid('users', 'tenant_id = 1 AND role = 1'),
    maxid('users', 'tenant_id = 1 AND role = 2'),
    maxid('messages', 'tenant_id = 1'),
    maxid('student_courses', 'tenant_id = 1'),
]));

// ---- 三角色账号（qa_walk_ 前缀，幂等：先清同名） ----
$old = Db::select("SELECT id FROM users WHERE username LIKE 'qa_walk_%'");
foreach ($old as $o) {
    Db::execute('DELETE FROM messages WHERE receiver_id = ?', [(int)$o['id']]);
    Db::execute('DELETE FROM users WHERE id = ?', [(int)$o['id']]);
}
$pass = 'qa_walk_pass_123';
$accounts = [];
foreach ([[3, 'adm'], [2, 'tea'], [1, 'stu']] as [$role, $tag]) {
    $u = 'qa_walk_' . $tag . '_' . substr((string)microtime(true), -6);
    $id = (int)Db::insert('users', [
        'username' => $u,
        'password' => password_hash($pass, PASSWORD_DEFAULT),
        'real_name' => '走查' . strtoupper($tag),
        'role' => $role,
        'tenant_id' => 1,
        'status' => 1,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $accounts[$tag] = ['id' => $id, 'username' => $u, 'password' => $pass];
}

$out = [
    'base' => 'http://127.0.0.1:8910',
    'accounts' => $accounts,
    'candidates' => $candidates,
    'routes' => $routes,
];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
