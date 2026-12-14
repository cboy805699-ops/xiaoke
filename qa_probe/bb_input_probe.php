<?php
/**
 * bb_input_probe：黑盒输入边界 + 重复提交探测。
 * 自建 bb_ 前缀数据（管理员/学员/课程/充值），shutdown 自清。
 * 覆盖：record-add 的 hours 边界/重复提交/特殊字符备注/极端日期；student/create 超长与特殊字段。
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
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
App\Tenant\TenantResolver::activateTenant('demo');

require __DIR__ . '/bb_perm_lib.php';

$CLEAN = ['users' => [], 'courses' => [], 'sc' => [], 'cr' => [], 'msg' => [], 'stu' => []];
register_shutdown_function(function () use (&$CLEAN): void {
    try {
        if ($CLEAN['msg']) {
            Db::execute('DELETE FROM messages WHERE id IN (' . implode(',', $CLEAN['msg']) . ')');
        }
        if ($CLEAN['cr']) {
            Db::execute('DELETE FROM course_records WHERE id IN (' . implode(',', $CLEAN['cr']) . ')');
        }
        if ($CLEAN['sc']) {
            Db::execute('DELETE FROM student_courses WHERE id IN (' . implode(',', $CLEAN['sc']) . ')');
        }
        if ($CLEAN['stu']) {
            Db::execute('DELETE FROM users WHERE id IN (' . implode(',', $CLEAN['stu']) . ')');
        }
        if ($CLEAN['courses']) {
            Db::execute('DELETE FROM courses WHERE id IN (' . implode(',', $CLEAN['courses']) . ')');
        }
        if ($CLEAN['users']) {
            Db::execute('DELETE FROM users WHERE id IN (' . implode(',', $CLEAN['users']) . ')');
        }
    } catch (\Throwable $e) {
    }
});

function bb_mkuser(int $role, string $name): int
{
    $u = 'bb_in_' . substr((string)microtime(true), -7) . random_int(100, 999);
    $id = (int)Db::insert('users', [
        'username' => $u, 'password' => password_hash('bb_in_pass', PASSWORD_DEFAULT),
        'real_name' => $name, 'role' => $role, 'tenant_id' => 1, 'status' => 1,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['CLEAN_REF']['users'][] = $id;
    return $id;
}
$GLOBALS['CLEAN_REF'] = &$CLEAN;

$adm = bb_mkuser(3, 'bb_in管理员');
$stuUser = bb_mkuser(1, 'bb_in学员');
$course = (int)Db::insert('courses', ['name' => 'bb_in_边界测试课', 'tenant_id' => 1, 'status' => 1, 'price' => 0, 'duration' => 45, 'total_lessons' => 0, 'course_type' => 1, 'package_price' => 0, 'commission_per_lesson' => 0]);
$CLEAN['courses'][] = $course;
$CLEAN['sc'][] = (int)Db::insert('student_courses', ['student_id' => $stuUser, 'course_id' => $course, 'tenant_id' => 1, 'created_at' => date('Y-m-d H:i:s')]);
$CLEAN['cr'][] = (int)Db::insert('course_records', [
    'student_id' => $stuUser, 'course_id' => $course, 'teacher_id' => 0, 'hours' => 50, 'amount' => 0,
    'material_fee' => 0, 'record_type' => 2, 'remark' => 'bb_in 充值50', 'created_at' => date('Y-m-d H:i:s'),
    'class_time_id' => 0, 'tenant_id' => 1, 'campus_id' => 0,
]);

// 登录 bb 管理员
$admUsername = Db::first('SELECT username FROM users WHERE id = ?', [$adm])['username'];
$inv = json_decode(file_get_contents(__DIR__ . '/walk_inventory_out.json'), true);
$inv['accounts']['adm'] = ['username' => $admUsername, 'password' => 'bb_in_pass'];
file_put_contents(__DIR__ . '/bb_input_adm.json', json_encode(['username' => $admUsername]));
// 直接往 bb_perm_lib 的 jar 流程里塞账号：手工登录
$jar = sys_get_temp_dir() . '/bb_in_adm.txt';
@unlink($jar);
[, $html] = bb_http($jar, BB_BASE . '/v2.php?_r=' . rawurlencode('auth/login') . '&tenant=demo');
preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
[$code] = bb_http($jar, BB_BASE . '/v2.php?_r=' . rawurlencode('auth/login') . '&tenant=demo', ['_csrf' => $m[1], 'username' => $admUsername, 'password' => 'bb_in_pass']);
if ($code !== 302) {
    fwrite(STDERR, "bb 管理员登录失败 code=$code\n");
    exit(1);
}
$AJAX = function (string $route, array $q = []) use ($jar): array {
    return bb_http($jar, BB_BASE . '/v2.php?' . http_build_query(array_merge(['_r' => $route], $q)));
};
$POST = function (string $route, array $data) use ($jar): array {
    return bb_http($jar, BB_BASE . '/v2.php?' . http_build_query(['_r' => $route]), $data);
};
$GET = function (string $route, array $q = []) use ($jar): array {
    return bb_http($jar, BB_BASE . '/v2.php?' . http_build_query(array_merge(['_r' => $route], $q)));
};

function rec_count(int $stu, int $course): int
{
    return (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE student_id=? AND course_id=? AND record_type=1', [$stu, $course]);
}
function remaining_hours(int $stu, int $course): float
{
    $v = Db::scalar('SELECT COALESCE(SUM(CASE WHEN record_type=2 THEN hours ELSE -hours END),0) FROM course_records WHERE student_id=? AND course_id=?', [$stu, $course]);
    return (float)$v;
}
function last_recs(int $stu, int $course, int $n = 3): array
{
    $rows = Db::select('SELECT id, hours, remark, created_at FROM course_records WHERE student_id=? AND course_id=? AND record_type=1 ORDER BY id DESC LIMIT ' . $n, [$stu, $course]);
    return is_array($rows) ? $rows : [];
}

$cs = bb_csrf_via($jar, 'course/record-add');
function bb_csrf_via(string $jar, string $route): string
{
    [, $html] = bb_http($jar, BB_BASE . '/v2.php?' . http_build_query(['_r' => $route]));
    if (preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
        return $m[1];
    }
    fwrite(STDERR, "无 csrf: $route\n" . mb_substr(strip_tags($html), 0, 200) . "\n");
    exit(1);
}

$out = [];
function out(string $s): void
{
    echo $s . "\n";
    $GLOBALS['out'][] = $s;
}

// ===== 1. hours 边界 =====
$cases = [
    'hours=0' => '0',
    'hours=-5' => '-5',
    'hours=abc' => 'abc',
    'hours=1.5' => '1.5',
    'hours=空' => '',
    'hours=999999999999' => '999999999999',
    "hours=' OR 1=1--" => "' OR 1=1--",
];
foreach ($cases as $label => $hours) {
    $before = rec_count($stuUser, $course);
    [$code, $body] = $POST('course/record-add', [
        '_csrf' => $cs, 'student_ids[]' => $stuUser, 'course_id' => $course, 'hours' => $hours,
        'remark' => 'bb_in_' . $label, 'selected_teacher_id' => $adm, 'class_date' => '',
    ]);
    $after = rec_count($stuUser, $course);
    $newest = last_recs($stuUser, $course, 1)[0] ?? null;
    if ($newest) {
        $CLEAN['cr'][] = (int)$newest['id'];
    }
    $hrs = $newest['hours'] ?? '-';
    out(sprintf('[%s] code=%d 记录数%d→%d 新记录hours=%s 页面含异常=%s',
        $label, $code, $before, $after, var_export($hrs, true),
        (preg_match('/Fatal|Exception|Warning|Undefined|Deprecated|错误|失败/', strip_tags($body)) ? 'Y:' . mb_substr(strip_tags($body), 0, 120) : 'N')));
}

// ===== 2. 重复提交 =====
$before = rec_count($stuUser, $course);
$payload = ['_csrf' => $cs, 'student_ids[]' => $stuUser, 'course_id' => $course, 'hours' => '1',
    'remark' => 'bb_in_重复提交', 'selected_teacher_id' => $adm, 'class_date' => ''];
[$c1] = $POST('course/record-add', $payload);
[$c2] = $POST('course/record-add', $payload);
$after = rec_count($stuUser, $course);
out(sprintf('[重复提交同csrf连发2次] code=%d,%d 记录数%d→%d %s', $c1, $c2, $before, $after,
    $after - $before >= 2 ? '!!重复扣课' : 'OK'));

// ===== 3. 特殊字符备注 =====
$special = "bb_in'\"<>&余课时正常";
[$code, $body] = $POST('course/record-add', [
    '_csrf' => $cs, 'student_ids[]' => $stuUser, 'course_id' => $course, 'hours' => '1',
    'remark' => $special, 'selected_teacher_id' => $adm, 'class_date' => '',
]);
$rec = Db::first('SELECT id, remark FROM course_records WHERE student_id=? AND remark LIKE "bb_in\'%" ORDER BY id DESC LIMIT 1', [$stuUser]);
if ($rec) {
    $CLEAN['cr'][] = (int)$rec['id'];
}
out(sprintf('[备注特殊字符] code=%d 存储=%s 一致=%s', $code, var_export($rec['remark'] ?? null, true), ($rec['remark'] ?? '') === $special ? 'Y' : 'N'));

// ===== 4. 极端补录日期 =====
foreach (['1900-01-01' => '过去极端', '9999-12-31' => '未来极端'] as $d => $label) {
    $before = rec_count($stuUser, $course);
    [$code, $body] = $POST('course/record-add', [
        '_csrf' => $cs, 'student_ids[]' => $stuUser, 'course_id' => $course, 'hours' => '1',
        'remark' => 'bb_in_' . $label, 'selected_teacher_id' => $adm, 'class_date' => $d,
    ]);
    $after = rec_count($stuUser, $course);
    $t = strip_tags($body);
    out(sprintf('[class_date=%s %s] code=%d 记录%d→%d 页面片段=%s', $d, $label, $code, $before, $after, mb_substr(trim($t), 0, 80)));
    foreach (last_recs($stuUser, $course, 1) as $r) {
        if (str_contains((string)$r['remark'], 'bb_in_' . $label)) {
            $CLEAN['cr'][] = (int)$r['id'];
        }
    }
}

// ===== 5. student/create 边界 =====
[, $formHtml] = $GET('student/create');
preg_match('/name="_csrf" value="([0-9a-f]+)"/', $formHtml, $m2);
$scs = $m2[1] ?? '';
// 抓表单字段名（黑盒：从页面读）
preg_match_all('/name="([^"_][^"]*)"/', $formHtml, $names);
out('[student/create 表单字段] ' . implode(',', array_unique($names[1])));

$long = str_repeat('超', 3000);
$stuCases = [
    '姓名3000字' => ['real_name' => $long, 'phone' => '13800000001'],
    "姓名'<>&\"" => ['real_name' => "bb_in'<>&\"", 'phone' => '13800000002'],
    '手机号非数字' => ['real_name' => 'bb_in手机非数字', 'phone' => 'abc-def-!!'],
    '手机号超长' => ['real_name' => 'bb_in手机超长', 'phone' => str_repeat('9', 300)],
    '姓名空' => ['real_name' => '', 'phone' => '13800000003'],
];
foreach ($stuCases as $label => $fields) {
    [$code, $body] = $POST('student/create', array_merge(['_csrf' => $scs], $fields));
    $t = strip_tags($body);
    $is500 = $code >= 500;
    $row = null;
    if ($code === 302 || $code === 200) {
        $key = $fields['real_name'] !== '' ? substr($fields['real_name'], 0, 20) : '';
        if ($key !== '') {
            $row = Db::first('SELECT id, real_name, phone FROM users WHERE role=1 AND real_name LIKE ? ORDER BY id DESC LIMIT 1', [$key . '%']);
            if ($row) {
                $CLEAN['stu'][] = (int)$row['id'];
            }
        }
    }
    out(sprintf('[student/create %s] code=%d 入库=%s real_name_len=%s php错误=%s',
        $label, $code, $row ? 'Y#' . $row['id'] : 'N',
        $row ? strlen((string)$row['real_name']) : '-',
        preg_match('/Fatal|Exception|Warning|Undefined|Deprecated/', $t) ? 'Y:' . mb_substr($t, 0, 150) : 'N'));
}

// ===== 6. 分页/搜索边界（student 列表）=====
foreach (['page=0', 'page=-1', 'page=99999', 'page=99999999999999999999', 'search=单引号\'', 'search=x"<>&y', 'page_size=0', 'page_size=-5'] as $qs) {
    parse_str($qs, $q);
    [$code, $body] = $GET('student/', $q);
    $t = strip_tags($body);
    out(sprintf('[student/?%s] code=%d len=%d php错误=%s 片段=%s', $qs, $code, strlen($body),
        preg_match('/Fatal|Exception|Warning|Undefined|Deprecated|TypeError|ValueError/', $t) ? 'Y:' . mb_substr($t, 0, 160) : 'N',
        mb_substr(trim($t), 0, 60)));
}

echo "\nDONE\n";
