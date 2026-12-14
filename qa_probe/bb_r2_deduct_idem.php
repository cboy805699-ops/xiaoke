<?php
/**
 * bb_r2_deduct_idem：黑B（PM 批次2）消课幂等实测——同一学生同课程同日连续两次 deduct，
 * 第二次应被服务端拦截（该生当日已消课），不产生第二条记录、不重复扣课时。bb_r2_ 前缀自清。
 */
declare(strict_types=1);
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();
use App\Core\Db;
use Plugin\course\CourseRecordService;
foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
App\Tenant\TenantResolver::activateTenant('demo');

$fails = 0;
function idem_check(bool $c, string $m): void { global $fails; echo ($c ? '  ✓ ' : '  ✗ ') . $m . "\n"; if (!$c) { $fails++; } }

$suffix = substr((string)microtime(true), -7);
$stu = (int)Db::insert('users', ['username' => 'bb_r2_idem_' . $suffix, 'password' => password_hash('x', PASSWORD_DEFAULT), 'real_name' => 'bb_r2幂等学员', 'role' => 1, 'tenant_id' => 1, 'status' => 1, 'total_lessons' => 10, 'used_lessons' => 0, 'created_at' => date('Y-m-d H:i:s')]);
$course = (int)Db::insert('courses', ['name' => 'bb_r2幂等课', 'tenant_id' => 1, 'status' => 1, 'price' => 0, 'duration' => 45, 'total_lessons' => 0, 'course_type' => 1, 'package_price' => 0, 'commission_per_lesson' => 0]);
Db::insert('student_courses', ['student_id' => $stu, 'course_id' => $course, 'tenant_id' => 1, 'created_at' => date('Y-m-d H:i:s')]);
// 充值 10 节（remainingHours 按 course_records 充值汇总，参照 qa_backfill 前置）
Db::insert('course_records', ['student_id' => $stu, 'course_id' => $course, 'teacher_id' => 0, 'hours' => 10, 'amount' => 0, 'material_fee' => 0, 'record_type' => 2, 'remark' => 'bb_r2 充值', 'created_at' => date('Y-m-d H:i:s', strtotime('-10 days')), 'class_time_id' => 0, 'tenant_id' => 1, 'campus_id' => 0]);
register_shutdown_function(function () use ($stu, $course): void {
    try {
        Db::execute('DELETE FROM course_records WHERE student_id = ?', [$stu]);
        Db::execute('DELETE FROM student_points WHERE student_id = ?', [$stu]);
        Db::execute('DELETE FROM messages WHERE receiver_id = ?', [$stu]);
        Db::execute('DELETE FROM student_courses WHERE student_id = ?', [$stu]);
        Db::execute('DELETE FROM courses WHERE id = ?', [$course]);
        Db::execute('DELETE FROM users WHERE id = ?', [$stu]);
    } catch (\Throwable $e) { }
});

$r1 = CourseRecordService::deduct($stu, 1.0, $course, 0, 'bb_r2第一次');
idem_check(!empty($r1['success']) && ($r1['record_id'] ?? 0) > 0, '第一次消课成功（record=' . ($r1['record_id'] ?? 0) . '）');
$r2 = CourseRecordService::deduct($stu, 1.0, $course, 0, 'bb_r2第二次');
idem_check(empty($r2['success']) && str_contains((string)($r2['message'] ?? ''), '已消课'), '第二次同日消课被幂等拦截（' . ($r2['message'] ?? '-') . '）');
$cnt = (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE student_id=? AND course_id=? AND record_type=1', [$stu, $course]);
idem_check($cnt === 1, "消课记录仍 1 条（实际 {$cnt}）");
$used = (float)Db::scalar('SELECT used_lessons FROM users WHERE id=?', [$stu]);
idem_check($used === 1.0, "used_lessons 仍 1.0（实际 {$used}）");
// 补录幂等：昨日补录第一次后，同参第二次也应拦截
$y = date('Y-m-d', strtotime('-1 day'));
$r3 = CourseRecordService::deduct($stu, 1.0, $course, 0, '', null, $y);
idem_check(!empty($r3['success']) && ($r3['record_id'] ?? 0) > 0, "昨日补录成功（record=" . ($r3['record_id'] ?? 0) . "）");
$r4 = CourseRecordService::deduct($stu, 1.0, $course, 0, '', null, $y);
idem_check(empty($r4['success']) && str_contains((string)($r4['message'] ?? ''), '已消课'), '昨日补录第二次被幂等拦截');
$cnt2 = (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE student_id=? AND course_id=? AND record_type=1', [$stu, $course]);
idem_check($cnt2 === 2, "两条记录（今天+昨日补录，实际 {$cnt2}）");

echo $fails === 0 ? "\n[deduct-idem] ALL PASS\n" : "\n[deduct-idem] FAILS: {$fails}\n";
exit($fails === 0 ? 0 : 1);
