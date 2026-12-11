<?php
/**
 * qa_backfill：消课补录链路端到端验证（record-add class_date，旧 course_record_add.php 口径）。
 * 自建数据 qa_bf_ 前缀，shutdown 自清。断言：
 *  1) 补录昨天：course_records.created_at=昨天23:59:00、备注自动【补录MM-DD】前缀
 *  2) 站内信 content 以昨天开头
 *  3) ajax_check_duplicate 按所选日期命中
 *  4) ajax_get_students 补录日期下该生被排除（已销课）
 *  5) 未来日期 POST 落页报「补录日期不能晚于今天」且不产生记录
 *  6) 不带 class_date 正常消课 created_at=今天（原逻辑不回归）
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;

const BF_BASE = 'http://127.0.0.1:8910';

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
function bf_check(bool $cond, string $msg): void
{
    global $fails;
    echo ($cond ? '  ✓ ' : '  ✗ ') . $msg . "\n";
    if (!$cond) {
        $fails++;
    }
}

$GLOBALS['__BF_CLEAN'] = ['users' => [], 'courses' => [], 'sc' => [], 'cr' => [], 'msg' => [], 'pts' => []];
register_shutdown_function(function (): void {
    $c = $GLOBALS['__BF_CLEAN'];
    try {
        if ($c['pts']) {
            Db::execute('DELETE FROM student_points WHERE reference_id IN (' . implode(',', $c['pts']) . ") AND type='course'");
        }
        if ($c['msg']) {
            Db::execute('DELETE FROM messages WHERE id IN (' . implode(',', $c['msg']) . ')');
        }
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

function bf_user(string $name, int $role): int
{
    $u = 'qa_bf_' . substr((string)microtime(true), -7) . '_' . random_int(100, 999);
    $id = (int)Db::insert('users', [
        'username' => $u,
        'password' => password_hash('qa_bf_pass', PASSWORD_DEFAULT),
        'real_name' => $name,
        'role' => $role,
        'tenant_id' => 1,
        'status' => 1,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__BF_CLEAN']['users'][] = $id;
    return $id;
}

function bf_http(string $jar, string $url, array $post = []): array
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

function bf_login(string $jar, string $username): void
{
    [, $html] = bf_http($jar, BF_BASE . '/v2.php?_r=auth/login&tenant=demo');
    if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
        fwrite(STDERR, "登录页无 csrf\n");
        exit(1);
    }
    [$code] = bf_http($jar, BF_BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1], 'username' => $username, 'password' => 'qa_bf_pass',
    ]);
    if ($code !== 302) {
        fwrite(STDERR, "登录 {$username} 应 302，实际 {$code}\n");
        exit(1);
    }
}

// ---- 数据 ----
$adm = bf_user('qa_bf管理员', 3);
$stu = bf_user('qa_bf学员', 1);
$course = (int)Db::insert('courses', ['name' => 'qa_bf_补录测试课', 'tenant_id' => 1, 'status' => 1, 'price' => 0, 'duration' => 45, 'total_lessons' => 0, 'course_type' => 1, 'package_price' => 0, 'commission_per_lesson' => 0]);
$GLOBALS['__BF_CLEAN']['courses'][] = $course;
$GLOBALS['__BF_CLEAN']['sc'][] = (int)Db::insert('student_courses', ['student_id' => $stu, 'course_id' => $course, 'tenant_id' => 1, 'created_at' => date('Y-m-d H:i:s')]);
// 充值 10 节（record_type=2），保证可销课
$GLOBALS['__BF_CLEAN']['cr'][] = (int)Db::insert('course_records', [
    'student_id' => $stu, 'course_id' => $course, 'teacher_id' => 0, 'hours' => 10, 'amount' => 0,
    'material_fee' => 0, 'record_type' => 2, 'remark' => 'qa_bf 充值', 'created_at' => date('Y-m-d H:i:s', strtotime('-10 days')),
    'class_time_id' => 0, 'tenant_id' => 1, 'campus_id' => 0,
]);

$yesterday = date('Y-m-d', strtotime('-1 day'));
$tomorrow = date('Y-m-d', strtotime('+1 day'));

// ---- 管理员登录并打开录入页 ----
$jar = sys_get_temp_dir() . '/qa_bf_adm.txt';
@unlink($jar);
bf_login($jar, Db::first('SELECT username FROM users WHERE id = ?', [$adm])['username']);
[, $html] = bf_http($jar, BF_BASE . '/v2.php?_r=course%2Frecord-add');
bf_check((bool)preg_match('/name="class_date"/', $html), '录入页渲染上课日期字段（管理员）');
if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
    fwrite(STDERR, "录入页无 csrf\n");
    exit(1);
}
$csrf = $m[1];

// ---- 1+2：补录昨天 ----
[$code] = bf_http($jar, BF_BASE . '/v2.php?_r=course%2Frecord-add', [
    '_csrf' => $csrf, 'student_ids[]' => $stu, 'course_id' => $course, 'hours' => '1',
    'remark' => 'probe备注', 'selected_teacher_id' => $adm, 'class_date' => $yesterday,
]);
bf_check($code === 302, '补录昨天 POST 302');
$rec = Db::first(
    'SELECT id, created_at, remark FROM course_records WHERE student_id = ? AND course_id = ? AND record_type = 1 ORDER BY id DESC LIMIT 1',
    [$stu, $course]
);
$GLOBALS['__BF_CLEAN']['cr'][] = (int)$rec['id'];
bf_check(substr((string)$rec['created_at'], 0, 10) === $yesterday && substr((string)$rec['created_at'], 11) === '23:59:00', '记录 created_at 挂到昨天 23:59:00（实际 ' . $rec['created_at'] . '）');
bf_check(str_starts_with((string)$rec['remark'], '【补录' . substr($yesterday, 5) . '】'), '备注自动加【补录MM-DD】前缀（实际 ' . $rec['remark'] . '）');
$msg = Db::first('SELECT id, content FROM messages WHERE receiver_id = ? ORDER BY id DESC LIMIT 1', [$stu]);
$GLOBALS['__BF_CLEAN']['msg'][] = (int)$msg['id'];
bf_check(str_starts_with((string)$msg['content'], $yesterday . ' 上了一节'), '站内信 content 以补录日期开头');

// ---- 3：查重按所选日期 ----
[, $body] = bf_http($jar, BF_BASE . '/v2.php?_r=course%2Frecord-add&ajax_check_duplicate=1&course_id=' . $course . '&student_ids=' . $stu . '&class_date=' . $yesterday);
$dup = json_decode($body, true);
bf_check(($dup['has_duplicate'] ?? false) === true, 'ajax_check_duplicate 补录日期命中已销课');

// ---- 4：可销课列表按所选日期排除 ----
[, $body] = bf_http($jar, BF_BASE . '/v2.php?_r=course%2Frecord-add&ajax_get_students=1&course_id=' . $course . '&class_date=' . $yesterday);
$list = json_decode($body, true);
$ids = array_map(static fn ($s) => (int)$s['id'], $list['students'] ?? []);
bf_check(!in_array($stu, $ids, true), 'ajax_get_students 补录日期下该生已销课被排除');

// ---- 5：未来日期报错且不产生记录 ----
$before = (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE student_id = ? AND record_type = 1', [$stu]);
[, $html] = bf_http($jar, BF_BASE . '/v2.php?_r=course%2Frecord-add', [
    '_csrf' => $csrf, 'student_ids[]' => $stu, 'course_id' => $course, 'hours' => '1',
    'remark' => '', 'selected_teacher_id' => $adm, 'class_date' => $tomorrow,
]);
bf_check(strpos($html, '补录日期不能晚于今天') !== false, '未来日期 POST 落页报错');
$after = (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE student_id = ? AND record_type = 1', [$stu]);
bf_check($after === $before, '未来日期未产生消课记录');

// ---- 6：不带 class_date 正常消课不受影响 ----
$GLOBALS['__BF_CLEAN']['msg'][] = 0; // 占位无效果，messages 由上文清理
[$code] = bf_http($jar, BF_BASE . '/v2.php?_r=course%2Frecord-add', [
    '_csrf' => $csrf, 'student_ids[]' => $stu, 'course_id' => $course, 'hours' => '1',
    'remark' => '正常消课', 'selected_teacher_id' => $adm, 'class_date' => '',
]);
bf_check($code === 302, '正常消课 POST 302');
$rec2 = Db::first(
    'SELECT id, created_at, remark FROM course_records WHERE student_id = ? AND record_type = 1 AND remark = ? ORDER BY id DESC LIMIT 1',
    [$stu, '正常消课']
);
if ($rec2) {
    $GLOBALS['__BF_CLEAN']['cr'][] = (int)$rec2['id'];
}
bf_check($rec2 && substr((string)$rec2['created_at'], 0, 10) === date('Y-m-d'), '无 class_date 消课 created_at=今天（原逻辑）');

echo $fails === 0 ? "\nALL PASS\n" : "\nFAILS={$fails}\n";
exit($fails === 0 ? 0 : 1);
