<?php
/**
 * P6 冒烟测试夹具（保留为回归测试工具）：
 *   1. 创建/复用测试用户 p6admin(教务 role=3)、p6stu(学生 role=1)
 *   2. 生成两个会话文件（Web 请求带 Cookie 即视为已登录）
 *   3. 预置 booking 表单字段 2 个 + 积分商品 2 个 + 学生初始积分 +500
 *
 * 用法：php tools/p6_fixture.php <tenant_slug>
 * 输出：两行 cookie（P6ADMIN=... / P6STU=...），复制到 curl -H "Cookie: ..." 使用。
 *
 * 已知坑（都踩过）：
 *   - 会话保存路径必须与 src/Auth/Session.php 一致（旧项目 data/sessions）
 *   - 会话名取自旧项目 .env 的 SESSION_NAME（开发环境为 school_system_dev6）
 *   - session 操作前不能有任何输出（headers sent 会导致 session_id() 失效），
 *     因此全部输出先经 ob_start() 缓冲
 *   - 注意：用它登录后，不要再带同一 Cookie 去访问其它 tenant 参数的页面，
 *     否则触发 requireUser 的租户不匹配保护，会话会被清除
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

$slug = $argv[1] ?? '';
if ($slug === '') {
    fwrite(STDERR, "用法: php tools/p6_fixture.php <tenant_slug>\n");
    exit(1);
}

// 会话与框架一致（与 src/Auth/Session.php 相同的保存路径与名称）
// 注意：session 操作前不能有任何输出，全部输出先缓冲
ob_start();
$savePath = 'D:/xiaoke/data/sessions';
if (is_dir($savePath)) {
    session_save_path($savePath);
}
// 会话名与旧系统一致：读旧项目 .env 的 SESSION_NAME，缺省 school_system_session
$sessionName = 'school_system_session';
$envFile = 'D:/xiaoke/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/^\s*SESSION_NAME\s*=\s*(\S+)\s*$/', $line, $m)) {
            $sessionName = $m[1];
            break;
        }
    }
}
session_name($sessionName);
session_start();

$app = App\Core\App::boot(dirname(__DIR__));
$db = App\Core\Db::pdo();

$tenant = App\Core\Db::first('SELECT id FROM tenants WHERE slug = ? LIMIT 1', [$slug]);
if (!$tenant) {
    fwrite(STDERR, "租户不存在: {$slug}\n");
    exit(1);
}
$tenantId = (int)$tenant['id'];
echo "tenant_id={$tenantId}\n";

function upsertUser(PDO $db, int $tenantId, string $username, int $role): int {
    $row = App\Core\Db::first('SELECT id FROM users WHERE username = ? AND tenant_id = ?', [$username, $tenantId]);
    if ($row) {
        return (int)$row['id'];
    }
    return App\Core\Db::insert('users', [
        'username' => $username,
        'password' => password_hash('p6pass', PASSWORD_DEFAULT),
        'real_name' => $username,
        'role' => $role,
        'status' => 1,
        'tenant_id' => $tenantId,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
}
// users 表列名可能与上面不同（如 lacks created_at），失败时降级
try {
    $adminId = upsertUser($db, $tenantId, 'p6admin', 3);
} catch (Throwable $e) {
    $row = App\Core\Db::first('SELECT id FROM users WHERE username = ? AND tenant_id = ?', ['p6admin', $tenantId]);
    $adminId = (int)($row['id'] ?? 0);
    if (!$adminId) {
        App\Core\Db::execute(
            'INSERT INTO users (username, password, real_name, role, status, tenant_id) VALUES (?,?,?,?,?,?)',
            ['p6admin', password_hash('p6pass', PASSWORD_DEFAULT), 'p6admin', 3, 1, $tenantId]
        );
        $adminId = (int)$db->lastInsertId();
    }
}
try {
    $stuId = upsertUser($db, $tenantId, 'p6stu', 1);
} catch (Throwable $e) {
    $row = App\Core\Db::first('SELECT id FROM users WHERE username = ? AND tenant_id = ?', ['p6stu', $tenantId]);
    $stuId = (int)($row['id'] ?? 0);
    if (!$stuId) {
        App\Core\Db::execute(
            'INSERT INTO users (username, password, real_name, role, status, tenant_id) VALUES (?,?,?,?,?,?)',
            ['p6stu', password_hash('p6pass', PASSWORD_DEFAULT), 'p6stu', 1, 1, $tenantId]
        );
        $stuId = (int)$db->lastInsertId();
    }
}
echo "admin_id={$adminId} stu_id={$stuId}\n";

// booking 表单字段（若不存在则建）
foreach ([
    ['field_name' => 'p6_name', 'field_label' => '孩子姓名', 'field_type' => 'text', 'options' => null, 'sort_order' => 1, 'is_required' => 1],
    ['field_name' => 'p6_channel', 'field_label' => '了解渠道', 'field_type' => 'checkbox', 'options' => "百度,朋友介绍,抖音", 'sort_order' => 2, 'is_required' => 0],
] as $f) {
    $exists = App\Core\Db::first('SELECT id FROM booking_form_fields WHERE field_name = ? AND tenant_id = ?', [$f['field_name'], $tenantId]);
    if (!$exists) {
        App\Core\Db::insert('booking_form_fields', $f + ['status' => 1, 'created_at' => date('Y-m-d H:i:s'), 'tenant_id' => $tenantId]);
    }
}

// 积分商品
$exists = App\Core\Db::first('SELECT id FROM point_products WHERE name = ? AND tenant_id = ?', ['P6测试礼物A', $tenantId]);
if (!$exists) {
    App\Core\Db::insert('point_products', [
        'name' => 'P6测试礼物A', 'image_path' => '', 'points' => 100, 'stock' => 3,
        'status' => 1, 'created_at' => date('Y-m-d H:i:s'), 'tenant_id' => $tenantId,
    ]);
}
$exists = App\Core\Db::first('SELECT id FROM point_products WHERE name = ? AND tenant_id = ?', ['P6测试礼物B', $tenantId]);
if (!$exists) {
    App\Core\Db::insert('point_products', [
        'name' => 'P6测试礼物B', 'image_path' => '', 'points' => 900, 'stock' => 1,
        'status' => 1, 'created_at' => date('Y-m-d H:i:s'), 'tenant_id' => $tenantId,
    ]);
}

// 学生初始积分 +500（manual）
$exists = App\Core\Db::first("SELECT id FROM student_points WHERE student_id = ? AND description = 'P6初始积分' AND tenant_id = ?", [$stuId, $tenantId]);
if (!$exists) {
    App\Core\Db::insert('student_points', [
        'student_id' => $stuId, 'points' => 500, 'type' => 'manual', 'reference_id' => 0,
        'description' => 'P6初始积分', 'exchange_status' => 0,
        'created_at' => date('Y-m-d H:i:s'), 'tenant_id' => $tenantId,
    ]);
}

// 生成两个会话文件
function makeSessionCookie(int $userId, string $username, int $role, int $tenantId, string $slug): string {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $_SESSION = [];
    session_id(bin2hex(random_bytes(16)));
    session_start();
    $_SESSION['user_id'] = $userId;
    $_SESSION['username'] = $username;
    $_SESSION['real_name'] = $username;
    $_SESSION['role'] = $role;
    $_SESSION['tenant_id'] = $tenantId;
    $_SESSION['tenant_slug'] = $slug;
    session_write_close();
    return session_name() . '=' . session_id();
}
echo "step: data done\n";
// 在输出缓冲区内完成全部会话生成（session 操作要求零输出）
$cookieAdmin = makeSessionCookie($adminId, 'p6admin', 3, $tenantId, $slug);
$cookieStu = makeSessionCookie($stuId, 'p6stu', 1, $tenantId, $slug);
$_SESSION = [];
session_write_close();
ob_end_clean();
echo "tenant_id={$tenantId} admin_id={$adminId} stu_id={$stuId}\n";
echo 'P6ADMIN=' . $cookieAdmin . "\n";
echo 'P6STU=' . $cookieStu . "\n";
