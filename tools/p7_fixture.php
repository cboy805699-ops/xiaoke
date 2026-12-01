<?php
/**
 * P7b 上传类接口端到端测试夹具（幂等，验证后由清理脚本归零）：
 *   1. 创建/复用 p7admin(教务 role=3)、p7stu(学生 role=1)
 *   2. 预置测试课程 + 作业提交（status=0 待点评）
 *   3. 生成两个会话 Cookie（会话名读旧 .env，输出缓冲防坑，同 tools/p6_fixture.php）
 *   4. 生成测试文件：tools/p7test/voice.wav（合法 RIFF 头）、tools/p7test/sample.pdf（最小 PDF）
 */
declare(strict_types=1);

ob_start();
require_once __DIR__ . '/../src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

// 会话配置与框架一致（保存路径 + 旧 .env 的 SESSION_NAME）
$savePath = 'D:/xiaoke/data/sessions';
if (is_dir($savePath)) {
    session_save_path($savePath);
}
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

App\Core\App::boot(dirname(__DIR__));

$slug = $argv[1] ?? 'demo';
$tenant = App\Core\Db::first('SELECT id FROM tenants WHERE slug = ? LIMIT 1', [$slug]);
if (!$tenant) {
    fwrite(STDERR, "租户不存在: {$slug}\n");
    exit(1);
}
$tenantId = (int)$tenant['id'];

function upsertP7User(int $tenantId, string $username, int $role): int
{
    $row = App\Core\Db::first('SELECT id FROM users WHERE username = ? AND tenant_id = ?', [$username, $tenantId]);
    if ($row) {
        return (int)$row['id'];
    }
    return App\Core\Db::insert('users', [
        'username' => $username,
        'password' => password_hash('p7pass', PASSWORD_DEFAULT),
        'real_name' => $username,
        'role' => $role,
        'status' => 1,
        'tenant_id' => $tenantId,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
}
$adminId = upsertP7User($tenantId, 'p7admin', 3);
$stuId = upsertP7User($tenantId, 'p7stu', 1);

// 测试课程（存在即复用）
$course = App\Core\Db::first("SELECT id FROM courses WHERE name = 'P7测试课程' AND tenant_id = ?", [$tenantId]);
if (!$course) {
    $courseId = App\Core\Db::insert('courses', [
        'name' => 'P7测试课程',
        'description' => 'P7b 端到端测试',
        'price' => 0,
        'duration' => 60,
        'total_lessons' => 10,
        'teacher_id' => $adminId,
        'status' => 1,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
        'course_type' => 1,
        'package_price' => 0,
        'commission_per_lesson' => 0,
        'tenant_id' => $tenantId,
        'campus_id' => 0,
    ]);
} else {
    $courseId = (int)$course['id'];
}

// 测试作业提交（存在即复用，保持 status=0）
$sub = App\Core\Db::first(
    'SELECT id FROM homework_submissions WHERE student_id = ? AND course_id = ? AND tenant_id = ?',
    [$stuId, $courseId, $tenantId]
);
if (!$sub) {
    $submissionId = App\Core\Db::insert('homework_submissions', [
        'student_id' => $stuId,
        'course_id' => $courseId,
        'content' => 'P7b 测试提交',
        'status' => 0,
        'submitted_at' => date('Y-m-d H:i:s'),
        'tenant_id' => $tenantId,
        'campus_id' => 0,
    ]);
} else {
    $submissionId = (int)$sub['id'];
    App\Core\Db::update('homework_submissions', ['status' => 0], 'id = ?', [$submissionId]);
}

// 测试文件
$dir = __DIR__ . '/p7test';
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}
// 合法 WAV（44 字节空音频头）
$wav = 'RIFF' . pack('V', 36) . 'WAVEfmt ' . pack('V', 16) . pack('v', 1) . pack('v', 1)
    . pack('V', 8000) . pack('V', 8000) . pack('v', 1) . pack('v', 8) . 'data' . pack('V', 0);
file_put_contents($dir . '/voice.wav', $wav);
file_put_contents($dir . '/sample.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");

function makeP7Session(int $userId, string $username, int $role, int $tenantId, string $slug, string $sessionName): string
{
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
    return $sessionName . '=' . session_id();
}

$cookieAdmin = makeP7Session($adminId, 'p7admin', 3, $tenantId, $slug, $sessionName);
$cookieStu = makeP7Session($stuId, 'p7stu', 1, $tenantId, $slug, $sessionName);
$_SESSION = [];
session_write_close();
ob_end_clean();

echo "tenant_id={$tenantId} admin={$adminId} stu={$stuId} course={$courseId} submission={$submissionId}\n";
echo 'P7ADMIN=' . $cookieAdmin . "\n";
echo 'P7STU=' . $cookieStu . "\n";
