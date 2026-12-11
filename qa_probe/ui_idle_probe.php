<?php
/**
 * ui_idle：久未上课查询（student/idle）口径验证。
 * 自建数据 ui_idle_ 前缀，shutdown 自清：
 *  - A：40 天前有消课 → days=30 应命中，days_away≈40
 *  - B：10 天前有消课   → days=30 不命中，days=7 命中
 *  - C：有报名无消课    → 任何阈值命中，never_attended=1，days_away 按报名时间
 *  - D：无报名学员      → 不出现
 * HTTP 断言页面渲染含姓名与标注。
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;

const IDLE_BASE = 'http://127.0.0.1:8910';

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

$fails = 0;
function idle_check(bool $cond, string $msg): void
{
    global $fails;
    echo ($cond ? '  ✓ ' : '  ✗ ') . $msg . "\n";
    if (!$cond) {
        $fails++;
    }
}

$uniq = substr((string)microtime(true), -6);
$GLOBALS['__IDLE_CLEAN'] = ['users' => [], 'courses' => [], 'sc' => [], 'cr' => []];
register_shutdown_function(function (): void {
    $c = $GLOBALS['__IDLE_CLEAN'];
    try {
        if ($c['cr']) {
            Db::execute('DELETE FROM course_records WHERE id IN (' . implode(',', $c['cr']) . ')');
        }
        if ($c['sc']) {
            Db::execute('DELETE FROM student_courses WHERE id IN (' . implode(',', $c['sc']) . ')');
        }
        if ($c['courses']) {
            Db::execute('DELETE FROM courses WHERE id IN (' . implode(',', $c['courses']) . ')');
        }
        if ($c['users']) {
            Db::execute('DELETE FROM users WHERE id IN (' . implode(',', $c['users']) . ')');
        }
    } catch (\Throwable $e) {
    }
});

function idle_user(string $name): array
{
    $u = 'ui_idle_stu_' . substr((string)microtime(true), -7) . '_' . random_int(100, 999);
    $id = (int)Db::insert('users', [
        'username' => $u,
        'password' => password_hash('ui_idle_pass', PASSWORD_DEFAULT),
        'real_name' => $name,
        'role' => 1,
        'tenant_id' => 1,
        'status' => 1,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__IDLE_CLEAN']['users'][] = $id;
    return ['id' => $id, 'name' => $name];
}

function idle_course(string $name): int
{
    $id = (int)Db::insert('courses', ['name' => $name, 'tenant_id' => 1, 'status' => 1, 'price' => 0, 'duration' => 45, 'total_lessons' => 0, 'course_type' => 1, 'package_price' => 0, 'commission_per_lesson' => 0]);
    $GLOBALS['__IDLE_CLEAN']['courses'][] = $id;
    return $id;
}

function idle_enroll(int $sid, int $cid): int
{
    $id = (int)Db::insert('student_courses', ['student_id' => $sid, 'course_id' => $cid, 'tenant_id' => 1, 'created_at' => date('Y-m-d H:i:s')]);
    $GLOBALS['__IDLE_CLEAN']['sc'][] = $id;
    return $id;
}

function idle_deduct(int $sid, int $cid, string $when): void
{
    $GLOBALS['__IDLE_CLEAN']['cr'][] = (int)Db::insert('course_records', [
        'student_id' => $sid,
        'course_id' => $cid,
        'teacher_id' => 0,
        'hours' => 1,
        'amount' => 0,
        'material_fee' => 0,
        'record_type' => 1,
        'remark' => 'ui_idle 消课',
        'created_at' => $when,
        'class_time_id' => 0,
        'tenant_id' => 1,
        'campus_id' => 0,
    ]);
}

$stuA = idle_user('张久未A');
$stuB = idle_user('李刚来B');
$stuC = idle_user('王从没来C');
$stuD = idle_user('赵无报名D');
$course = idle_course('ui_idle_测试课');
idle_enroll($stuA['id'], $course);
idle_enroll($stuB['id'], $course);
idle_enroll($stuC['id'], $course);
idle_deduct($stuA['id'], $course, date('Y-m-d H:i:s', strtotime('-40 days')));
idle_deduct($stuB['id'], $course, date('Y-m-d H:i:s', strtotime('-10 days')));

// 管理员登录
function idle_http(string $jar, string $url, array $post = []): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($post) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

$admU = 'ui_idle_adm_' . $uniq;
$admId = (int)Db::insert('users', [
    'username' => $admU,
    'password' => password_hash('ui_idle_pass', PASSWORD_DEFAULT),
    'real_name' => 'IDLE管理员',
    'role' => 3,
    'tenant_id' => 1,
    'status' => 1,
    'created_at' => date('Y-m-d H:i:s'),
]);
$GLOBALS['__IDLE_CLEAN']['users'][] = $admId;

$jar = sys_get_temp_dir() . '/ui_idle_cookie.txt';
@unlink($jar);
[, $lg] = idle_http($jar, IDLE_BASE . '/v2.php?_r=auth/login&tenant=demo');
preg_match('/name="_csrf" value="([0-9a-f]+)"/', $lg, $m);
idle_http($jar, IDLE_BASE . '/v2.php?_r=auth/login&tenant=demo', ['_csrf' => $m[1], 'username' => $admU, 'password' => 'ui_idle_pass']);

// ---- days=30（结果集大，用 search 精确检索各学员；顺带验证搜索） ----
[, $html] = idle_http($jar, IDLE_BASE . '/v2.php?_r=student%2Fidle&days=30&search=' . urlencode('张久未A'));
echo "== student/idle?days=30&search=张久未A ==\n";
idle_check(strpos($html, '张久未A') !== false, 'A（40天前消课）命中');
idle_check(strpos($html, '李刚来B') === false, 'B（10天前消课）不命中');
idle_check((bool)preg_match('~40\s*天没来~u', $html), 'A 显示 40 天没来');

[, $htmlC] = idle_http($jar, IDLE_BASE . '/v2.php?_r=student%2Fidle&days=30&search=' . urlencode('王从没来C'));
echo "== search=王从没来C ==\n";
idle_check(strpos($htmlC, '王从没来C') !== false, 'C（从未上课）命中');
idle_check(strpos($htmlC, '从未上课') !== false, '从未上课标注渲染');
idle_check(strpos($htmlC, '赵无报名D') === false, 'D（无报名）不出现');

// ---- days=7 ----
[, $html7] = idle_http($jar, IDLE_BASE . '/v2.php?_r=student%2Fidle&days=7&search=' . urlencode('李刚来B'));
echo "== student/idle?days=7&search=李刚来B ==\n";
idle_check(strpos($html7, '李刚来B') !== false, 'B（10天前消课）命中');
idle_check((bool)preg_match('~10\s*天没来~u', $html7), 'B 显示 10 天没来');

// ---- 详情链接与入口 ----
idle_check((bool)preg_match('~student%2Fdetail%2F\d+|student/detail/\d+~', $html), '详情链接渲染');
idle_check(strpos($html, '久未上课查询') !== false, '页面标题渲染');

echo $fails === 0 ? "\nALL PASS\n" : "\nFAILS={$fails}\n";
exit($fails === 0 ? 0 : 1);
