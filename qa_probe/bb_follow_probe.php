<?php
/** bb_follow_probe：跟进 403/500/重复提交证据（自建 bb_ 数据，自清）。 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();
use App\Core\Db;
foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) define($k, $v);
}
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
App\Tenant\TenantResolver::activateTenant('demo');
require __DIR__ . '/bb_perm_lib.php';

$CLEAN = ['users' => [], 'courses' => [], 'sc' => [], 'cr' => [], 'stu' => []];
register_shutdown_function(function () use (&$CLEAN): void {
    try {
        if ($CLEAN['cr']) Db::execute('DELETE FROM course_records WHERE id IN (' . implode(',', $CLEAN['cr']) . ')');
        if ($CLEAN['sc']) Db::execute('DELETE FROM student_courses WHERE id IN (' . implode(',', $CLEAN['sc']) . ')');
        if ($CLEAN['stu']) Db::execute('DELETE FROM users WHERE id IN (' . implode(',', $CLEAN['stu']) . ')');
        if ($CLEAN['courses']) Db::execute('DELETE FROM courses WHERE id IN (' . implode(',', $CLEAN['courses']) . ')');
        if ($CLEAN['users']) Db::execute('DELETE FROM users WHERE id IN (' . implode(',', $CLEAN['users']) . ')');
    } catch (\Throwable $e) {
    }
});

$suffix = substr((string)microtime(true), -7);
$admId = (int)Db::insert('users', ['username' => 'bb_fw_a' . $suffix, 'password' => password_hash('bb_fw_pass', PASSWORD_DEFAULT), 'real_name' => 'bb_fw管理员', 'role' => 3, 'tenant_id' => 1, 'status' => 1, 'created_at' => date('Y-m-d H:i:s')]);
$stuUserId = (int)Db::insert('users', ['username' => 'bb_fw_s' . $suffix, 'password' => password_hash('bb_fw_pass', PASSWORD_DEFAULT), 'real_name' => 'bb_fw学员', 'role' => 1, 'tenant_id' => 1, 'status' => 1, 'created_at' => date('Y-m-d H:i:s')]);
$CLEAN['users'] = [$admId, $stuUserId];
$admName = Db::first('SELECT username FROM users WHERE id=?', [$admId])['username'];

$jar = sys_get_temp_dir() . '/bb_fw_adm.txt';
@unlink($jar);
[, $html] = bb_http($jar, BB_BASE . '/v2.php?_r=' . rawurlencode('auth/login') . '&tenant=demo');
preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
bb_http($jar, BB_BASE . '/v2.php?_r=' . rawurlencode('auth/login') . '&tenant=demo', ['_csrf' => $m[1], 'username' => $admName, 'password' => 'bb_fw_pass']);

$GET = fn(string $r, array $q = []) => bb_http($jar, BB_BASE . '/v2.php?' . http_build_query(array_merge(['_r' => $r], $q)));
$POST = fn(string $r, array $d) => bb_http($jar, BB_BASE . '/v2.php?' . http_build_query(['_r' => $r]), $d);

// ---- A. student/create 403 响应体 ----
[, $formHtml] = $GET('student/create');
preg_match('/name="_csrf" value="([0-9a-f]+)"/', $formHtml, $m2);
echo "student/create 表单csrf=" . ($m2[1] ?? '(无)') . "\n";
preg_match_all('/<form[^>]*>|<input[^>]*>|<select[^>]*>/i', $formHtml, $fi);
echo "form/input 标签前20个:\n" . implode("\n", array_slice($fi[0], 0, 20)) . "\n";
[$code, $body] = $POST('student/create', ['_csrf' => $m2[1] ?? '', 'username' => 'bb_fw_u' . $suffix, 'real_name' => 'bb_fw正常姓名', 'phone' => '13800009999', 'password' => 'bb_fw_pass', 'campus_id' => 0]);
$t = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
echo "student/create 正常提交 => code=$code body=" . mb_substr($t, 0, 200) . "\n";
if ($code === 302) {
    $row = Db::first('SELECT id, real_name FROM users WHERE role=1 AND username=?', ['bb_fw_u' . $suffix]);
    if ($row) $CLEAN['stu'][] = (int)$row['id'];
    echo "入库: " . var_export($row, true) . "\n";
}

// ---- B. 500 页码溢出：更多列表路由 ----
foreach (['student/', 'student/trash', 'course/records', 'course/', 'system/income', 'news/'] as $r) {
    foreach (['page' => '99999999999999999999', 'page' => '-1', 'page' => '0', 'page' => 'abc'] as $k => $v) {
        [$c, $b] = $GET($r, [$k => $v]);
        if ($c >= 400 || strlen($b) === 0) {
            echo "!! $r?$k=$v => $c len=" . strlen($b) . " " . mb_substr(trim(strip_tags($b)), 0, 100) . "\n";
        }
    }
}
echo "溢出扫描完成(仅列异常)\n";

// ---- C. 重复提交再验证 + 课时扣减证据 ----
$courseId = (int)Db::insert('courses', ['name' => 'bb_fw_重复课', 'tenant_id' => 1, 'status' => 1, 'price' => 0, 'duration' => 45, 'total_lessons' => 0, 'course_type' => 1, 'package_price' => 0, 'commission_per_lesson' => 0]);
$CLEAN['courses'][] = $courseId;
$CLEAN['sc'][] = (int)Db::insert('student_courses', ['student_id' => $stuUserId, 'course_id' => $courseId, 'tenant_id' => 1, 'created_at' => date('Y-m-d H:i:s')]);
$CLEAN['cr'][] = (int)Db::insert('course_records', ['student_id' => $stuUserId, 'course_id' => $courseId, 'teacher_id' => 0, 'hours' => 10, 'amount' => 0, 'material_fee' => 0, 'record_type' => 2, 'remark' => 'bb_fw充值10', 'created_at' => date('Y-m-d H:i:s'), 'class_time_id' => 0, 'tenant_id' => 1, 'campus_id' => 0]);
[, $formHtml] = $GET('course/record-add');
preg_match('/name="_csrf" value="([0-9a-f]+)"/', $formHtml, $m3);
$payload = ['_csrf' => $m3[1], 'student_ids[]' => $stuUserId, 'course_id' => $courseId, 'hours' => '1', 'remark' => 'bb_fw连点', 'selected_teacher_id' => $admId, 'class_date' => ''];
$codes = [];
for ($i = 0; $i < 3; $i++) {
    [$c] = $POST('course/record-add', $payload);
    $codes[] = $c;
}
$recs = Db::select('SELECT id, hours, remark FROM course_records WHERE student_id=? AND course_id=? AND record_type=1 ORDER BY id', [$stuUserId, $courseId]);
foreach ($recs as $r) $CLEAN['cr'][] = (int)$r['id'];
$remain = (float)Db::scalar('SELECT COALESCE(SUM(CASE WHEN record_type=2 THEN hours ELSE -hours END),0) FROM course_records WHERE student_id=? AND course_id=?', [$stuUserId, $courseId]);
echo "连发3次 code=" . implode(',', $codes) . " 消课记录数=" . count($recs) . " 剩余课时=$remain (应为7)\n";

// ---- D. recharge 负数/0 课时 ----
[$code, $body] = $POST('course/recharge', ['_csrf' => $m3[1], 'student_id' => $stuUserId, 'course_id' => $courseId, 'hours' => '-5', 'amount' => '0', 'remark' => 'bb_fw负充值']);
$t = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
echo "recharge hours=-5 => code=$code " . mb_substr($t, 0, 120) . "\n";
$neg = Db::select('SELECT id, hours, record_type FROM course_records WHERE student_id=? AND course_id=? AND remark LIKE "bb_fw负充值%"', [$stuUserId, $courseId]);
foreach ($neg as $r) $CLEAN['cr'][] = (int)$r['id'];
echo "负充值入库: " . json_encode($neg, JSON_UNESCAPED_UNICODE) . "\n";
echo "DONE\n";
