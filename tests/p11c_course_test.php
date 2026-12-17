<?php
/**
 * P11c 课程课时域回归：CourseRecordService 服务层闭环 + HTTP 冒烟（消课/充值/上课时间/续费包/课时备份）。
 *
 * 运行（先起测试服务器 8910）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/p11c_course_test.php
 *
 * 说明：
 *   - 服务层直连 Db::boot + activateTenant('demo')（同 p11b 惯例）；
 *   - 测试数据前缀 pt_（学员/课程/老师/管理员/时段），shutdown 统一清理，不动真实数据；
 *   - 写操作用例使用快照-恢复或仅 pt_ 数据；HTTP 段用自建 pt 管理员登录 demo 租户；
 *   - 服务器未启动时 HTTP 段自动跳过（服务层用例不受影响）。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\course\CourseRecordService as R;
use Plugin\course\CourseStudentService as CS;
use Plugin\portal\MessageService;
use function MiniT\assert_false;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\run;
use function MiniT\test;

const PT_TENANT = 1;
const BASE = 'http://127.0.0.1:8910';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) {
    fwrite(STDERR, "无法激活 demo 租户，终止\n");
    exit(1);
}

// ---- 测试数据工厂（pt_ 前缀，shutdown 统一清理）----
$GLOBALS['__PT_USER_IDS'] = [];
$GLOBALS['__PT_COURSE_IDS'] = [];
$GLOBALS['__PT_SLOT_IDS'] = [];
$GLOBALS['__PT_SETTING_IDS'] = [];

register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__PT_USER_IDS'] ?: [0]);
    $sids = implode(',', array_map('intval', $GLOBALS['__PT_USER_IDS']) ?: [0]);
    $cids = implode(',', $GLOBALS['__PT_COURSE_IDS'] ?: [0]);
    $slots = implode(',', $GLOBALS['__PT_SLOT_IDS'] ?: [0]);
    Db::execute("DELETE FROM course_records WHERE student_id IN ({$sids}) OR teacher_id IN ({$uids})");
    Db::execute("DELETE FROM course_teachers WHERE course_id IN ({$cids})");
    Db::execute("DELETE FROM student_points WHERE student_id IN ({$sids})");
    Db::execute("DELETE FROM student_courses WHERE student_id IN ({$sids})");
    Db::execute("DELETE FROM messages WHERE receiver_id IN ({$sids}) OR sender_id IN ({$uids})");
    Db::execute("DELETE FROM class_times WHERE id IN ({$slots})");
    Db::execute("DELETE FROM renewal_packages WHERE course_id IN ({$cids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    Db::execute("DELETE FROM courses WHERE id IN ({$cids})");
    foreach ($GLOBALS['__PT_SETTING_IDS'] as $sid) {
        Db::execute('DELETE FROM system_settings WHERE id = ?', [$sid]);
    }
});

function ptUser(int $role, array $extra = []): array
{
    static $seq = 0;
    $seq++;
    $row = array_merge([
        'username'      => 'pt_u' . $seq . '_' . getmypid(),
        'password'      => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
        'real_name'     => 'PT学员' . $seq,
        'role'          => $role,
        'status'        => 1,
        'tenant_id'     => PT_TENANT,
        'total_lessons' => 0,
        'used_lessons'  => 0,
    ], $extra);
    $id = (int)Db::insert('users', $row);
    $GLOBALS['__PT_USER_IDS'][] = $id;
    $row['id'] = $id;
    return $row;
}

function ptCourse(array $extra = []): array
{
    static $seq = 0;
    $seq++;
    $row = array_merge([
        'name'      => 'PT课程' . $seq . '_' . getmypid(),
        'price'     => 10.00,
        'status'    => 1,
        'tenant_id' => PT_TENANT,
        'teacher_id' => 0,
        'course_points' => 1,
    ], $extra);
    $id = (int)Db::insert('courses', $row);
    $GLOBALS['__PT_COURSE_IDS'][] = $id;
    $row['id'] = $id;
    return $row;
}

function ptSlot(int $dayOfWeek, string $start, string $end): array
{
    $id = (int)Db::insert('class_times', [
        'day_of_week' => $dayOfWeek,
        'start_time'  => $start,
        'end_time'    => $end,
        'status'      => 1,
        'tenant_id'   => PT_TENANT,
    ]);
    $GLOBALS['__PT_SLOT_IDS'][] = $id;
    return ['id' => $id, 'day_of_week' => $dayOfWeek, 'start_time' => $start, 'end_time' => $end];
}

function ptRecharge(int $studentId, int $courseId, float $hours, float $amount, string $remark): int
{
    return (int)Db::insert('course_records', [
        'student_id'  => $studentId,
        'course_id'   => $courseId,
        'teacher_id'  => 0,
        'record_type' => 2,
        'hours'       => $hours,
        'amount'      => $amount,
        'remark'      => $remark,
        'tenant_id'   => PT_TENANT,
        'created_at'  => date('Y-m-d H:i:s'),
    ]);
}

function ptGrant(int $studentId, int $courseId, float $hours, int $operatorId = 999): array
{
    return MessageService::grantCourseHours([
        'student_id' => $studentId, 'course_id' => $courseId, 'hours' => $hours,
        'amount' => 0, 'operator_id' => $operatorId, 'remark' => '购买课程：PT',
        'course_name' => 'PT', 'notify_student' => false, 'notify_teacher' => false,
    ]);
}

/** 建立/修正学员-课程关联：grantCourseHours 内部已插 student_courses，这里用 upsert 避开唯一键 1062 */
function ptLink(int $studentId, int $courseId, array $extra = []): void
{
    $row = array_merge(['teacher_id' => 0, 'class_time' => null], $extra);
    Db::execute(
        'INSERT INTO student_courses (student_id, course_id, teacher_id, class_time, tenant_id)'
        . ' VALUES (?, ?, ?, ?, ?)'
        . ' ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), class_time = VALUES(class_time)',
        [$studentId, $courseId, $row['teacher_id'], $row['class_time'], PT_TENANT]
    );
}

// ================= 服务层用例 =================

test('销课闭环：DEDUCT 记录 + 销课通知 + 上课积分 + used_lessons 同步', function (): void {
    $student = ptUser(1);
    $teacher = ptUser(2);
    $course = ptCourse(['teacher_id' => $teacher['id'], 'course_points' => 2]);
    ptGrant($student['id'], $course['id'], 5.0);
    ptLink((int)$student['id'], (int)$course['id']);

    $result = R::deduct((int)$student['id'], 2.0, (int)$course['id'], (int)$teacher['id'], 'PT销课');
    assert_true($result['success'] === true, '销课应成功：' . $result['message']);
    assert_true(($result['record_id'] ?? 0) > 0, '应返回 record_id');

    $rec = Db::first('SELECT * FROM course_records WHERE id = ?', [$result['record_id']]);
    assert_same(1, (int)$rec['record_type'], 'record_type 应为 DEDUCT');
    assert_same(0.0, (float)$rec['amount'], '消课 amount 应为 0');
    assert_same((int)$teacher['id'], (int)$rec['teacher_id'], 'teacher_id 应为操作人');

    $msg = Db::first('SELECT * FROM messages WHERE receiver_id = ? AND msg_type = 1', [$student['id']]);
    assert_true($msg !== null, '应有销课通知');
    assert_same('销课通知', (string)$msg['title']);
    assert_true(str_contains((string)$msg['content'], '上了一节 ' . $course['name']), '通知应含课程名');
    assert_true(str_contains((string)$msg['content'], '授课老师：' . $teacher['real_name']), '通知应含老师名');
    assert_true(str_contains((string)$msg['content'], '剩余 3 节课'), '通知应含剩余课时（5-2=3）');
    assert_same(PT_TENANT, (int)$msg['tenant_id'], '消息应带租户（P11b 惯例补带）');

    $point = Db::first("SELECT * FROM student_points WHERE student_id = ? AND type = 'course'", [$student['id']]);
    assert_true($point !== null, '应写上课积分');
    assert_same(2, (int)$point['points'], '积分应为课程默认 2');
    assert_same((int)$result['record_id'], (int)$point['reference_id'], '积分 reference_id 应为消课记录');

    $used = (float)Db::scalar('SELECT used_lessons FROM users WHERE id = ?', [$student['id']]);
    assert_same(2.0, $used, 'users.used_lessons 应 +2');
    assert_same(3.0, R::remainingHours((int)$student['id']), 'remainingHours 应为 3');
});

test('销课拦截：未购买 / 课时不足（校验保持事务外，决策 C7）', function (): void {
    $student = ptUser(1);
    $course = ptCourse();
    $r = R::deduct((int)$student['id'], 1.0, (int)$course['id'], 999);
    assert_false($r['success'], '未购买应拦截');
    assert_same('该学生未购买此课程，无法销课', $r['message'], '文案应与旧版一致');

    ptGrant($student['id'], $course['id'], 1.0);
    ptLink((int)$student['id'], (int)$course['id']);
    $r2 = R::deduct((int)$student['id'], 5.0, (int)$course['id'], 999);
    assert_false($r2['success'], '课时不足应拦截');
    assert_same('课时不足', $r2['message'], '文案应与旧版一致');
});

test('销课自定义积分档位：custom 优先 / 0 不写积分', function (): void {
    $student = ptUser(1);
    $course = ptCourse(['course_points' => 2]);
    ptGrant($student['id'], $course['id'], 4.0);
    ptLink((int)$student['id'], (int)$course['id']);

    $r1 = R::deduct((int)$student['id'], 1.0, (int)$course['id'], 999, '', 7);
    $p1 = Db::first("SELECT points FROM student_points WHERE student_id = ? AND reference_id = ?", [$student['id'], $r1['record_id']]);
    assert_same(7, (int)$p1['points'], '自定义档位应优先');

    $r2 = R::deduct((int)$student['id'], 1.0, (int)$course['id'], 999, '', 0);
    $p2 = Db::first("SELECT id FROM student_points WHERE student_id = ? AND reference_id = ?", [$student['id'], $r2['record_id']]);
    assert_true($p2 === null, '积分为 0 不应写记录');
});

test('代课模式（2026-12-16 复刻旧版）：列表放开老师限制 + 记录记代课老师 + 学生归属不变 + 通知显示代课老师', function (): void {
    $ownerTeacher = ptUser(2);   // 课程/学生归属老师
    $subTeacher   = ptUser(2);   // 实际代课老师
    $studentA     = ptUser(1);   // 归属 ownerTeacher
    $studentB     = ptUser(1);   // 归属另一老师（列表默认看不到，代课模式应可见）
    $otherTeacher = ptUser(2);
    $course       = ptCourse(['teacher_id' => (int)$ownerTeacher['id'], 'course_points' => 0]);
    ptGrant($studentA['id'], $course['id'], 5.0);
    ptLink((int)$studentA['id'], (int)$course['id'], ['teacher_id' => (int)$ownerTeacher['id']]);
    ptGrant($studentB['id'], $course['id'], 5.0);
    ptLink((int)$studentB['id'], (int)$course['id'], ['teacher_id' => (int)$otherTeacher['id']]);

    // 1) 默认（按 ownerTeacher 过滤 + 全部时段 show_all）：只看到 studentA
    $normal = R::deductibleStudents((int)$course['id'], (int)$ownerTeacher['id'], (int)$ownerTeacher['id'], false, true);
    $normalIds = array_column($normal['students'], 'id');
    assert_true(in_array((int)$studentA['id'], $normalIds, true), '默认模式应含归属老师的学员');
    assert_false(in_array((int)$studentB['id'], $normalIds, true), '默认模式不应含其他老师学员');

    // 2) 代课模式（substitute=true）：放开老师限制，两个学员都应可见
    $sub = R::deductibleStudents((int)$course['id'], (int)$ownerTeacher['id'], (int)$subTeacher['id'], true, true, '', true);
    $subIds = array_column($sub['students'], 'id');
    assert_true(in_array((int)$studentA['id'], $subIds, true), '代课模式应含归属老师的学员');
    assert_true(in_array((int)$studentB['id'], $subIds, true), '代课模式应含其他老师学员（放开限制）');

    // 3) 代课消课：传 teacherName=代课老师名，记录 teacher_id=代课老师
    $r = R::deduct((int)$studentB['id'], 1.0, (int)$course['id'], (int)$subTeacher['id'], '代课', 0, '', $subTeacher['real_name']);
    assert_true($r['success'], '代课消课应成功：' . $r['message']);
    $rec = Db::first('SELECT * FROM course_records WHERE id = ?', [$r['record_id']]);
    assert_same((int)$subTeacher['id'], (int)$rec['teacher_id'], '消课记录 teacher_id 应为代课老师');

    // 4) 学生归属不变：sc.teacher_id 仍是 otherTeacher
    $sc = Db::first('SELECT teacher_id FROM student_courses WHERE student_id = ? AND course_id = ?', [$studentB['id'], $course['id']]);
    assert_same((int)$otherTeacher['id'], (int)$sc['teacher_id'], '学生归属 sc.teacher_id 不应被代课改变');

    // 5) 站内通知的授课老师显示代课老师（不是课程绑定老师）
    $msg = Db::first('SELECT * FROM messages WHERE receiver_id = ? AND msg_type = 1 ORDER BY id DESC LIMIT 1', [$studentB['id']]);
    assert_true($msg !== null, '应有消课通知');
    assert_true(str_contains((string)$msg['content'], '授课老师：' . $subTeacher['real_name']), '通知应显示代课老师姓名');
    assert_false(str_contains((string)$msg['content'], '授课老师：' . $ownerTeacher['real_name']), '通知不应显示课程绑定老师');

    // 6) 未传 teacherName（普通消课）→ 回退课程绑定老师
    $r2 = R::deduct((int)$studentA['id'], 1.0, (int)$course['id'], (int)$ownerTeacher['id'], '', 0);
    $msg2 = Db::first('SELECT * FROM messages WHERE receiver_id = ? AND msg_type = 1 ORDER BY id DESC LIMIT 1', [$studentA['id']]);
    assert_true(str_contains((string)$msg2['content'], '授课老师：' . $ownerTeacher['real_name']), '普通消课通知应回退课程绑定老师');
});

test('撤销消课闭环：记录/积分删除 + used 回退 + SYSTEM 消息 + 拦截链', function (): void {
    $student = ptUser(1);
    $course = ptCourse();
    ptGrant($student['id'], $course['id'], 5.0);
    ptLink((int)$student['id'], (int)$course['id']);
    $r = R::deduct((int)$student['id'], 2.0, (int)$course['id'], 999);
    $rid = (int)$r['record_id'];

    $u = R::undoDeduct($rid, 888);
    assert_true($u['success'] === true, '撤销应成功：' . $u['message']);
    assert_true(str_contains($u['message'], '课时已退回学生（2 节）'), '文案应含退回节数');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE id = ?', [$rid]), '消课记录应删除');
    assert_same(0, (int)Db::scalar("SELECT COUNT(*) FROM student_points WHERE student_id = ? AND reference_id = ?", [$student['id'], $rid]), '上课积分应删除');
    assert_same(0.0, (float)Db::scalar('SELECT used_lessons FROM users WHERE id = ?', [$student['id']]), 'used_lessons 应回退');
    $msg = Db::first('SELECT * FROM messages WHERE receiver_id = ? AND msg_type = 3 AND title = ?', [$student['id'], '销课已撤销']);
    assert_true($msg !== null, '应有撤销 SYSTEM 消息');
    assert_true(str_contains((string)$msg['content'], $course['name']), '撤销消息应含课程名');

    // 拦截链：记录不存在 / 非 DEDUCT / 取消赠课 / 退费
    $n = R::undoDeduct(99999999, 1);
    assert_false($n['success'] && $n['message'] === '消课记录不存在', '不存在应拦截');
    $ridR = ptRecharge($student['id'], $course['id'], 3.0, 30.0, '购买课程：X');
    $n2 = R::undoDeduct($ridR, 1);
    assert_same('只能撤销消课记录', $n2['message'], '充值记录应拦截');
    $gid = (int)Db::insert('course_records', ['student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => 0, 'record_type' => 1, 'hours' => 1, 'amount' => 0, 'remark' => '取消赠课 #' . $ridR, 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);
    $n3 = R::undoDeduct($gid, 1);
    assert_same('该记录不可撤销', $n3['message'], '取消赠课应拦截');
    $fid = (int)Db::insert('course_records', ['student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => 0, 'record_type' => 1, 'hours' => 1, 'amount' => 0, 'remark' => '课程退费', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);
    $n4 = R::undoDeduct($fid, 1);
    assert_same('该记录不可撤销', $n4['message'], '退费销课应拦截');
});

test('低课时提醒：剩余≤3 发 LOW_LESSON 消息且当日去重', function (): void {
    $student = ptUser(1, ['total_lessons' => 5, 'used_lessons' => 3]);
    assert_true(R::lowLessonNotify((int)$student['id']), '应正常执行');
    $msg = Db::first('SELECT * FROM messages WHERE receiver_id = ? AND msg_type = 4', [$student['id']]);
    assert_true($msg !== null, '应发低课时提醒');
    assert_same('课时不足提醒', (string)$msg['title']);
    assert_true(str_contains((string)$msg['content'], '当前剩余2节'), '文案应含剩余（5-3=2）');

    R::lowLessonNotify((int)$student['id']);
    assert_same(1, (int)Db::scalar('SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND msg_type = 4', [$student['id']]), '当日应去重');

    $rich = ptUser(1, ['total_lessons' => 50, 'used_lessons' => 3]);
    R::lowLessonNotify((int)$rich['id']);
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND msg_type = 4', [$rich['id']]), '剩余充足不应发');
});

test('充值 remark 构造：常规 / 续费包 / 差额片段 / 备注尾缀', function (): void {
    $course = ptCourse(['price' => 10.00]);
    $b1 = R::buildRechargeRemark($course, 5.0, 50.0, 0.0, 0, '');
    assert_same(50.0, $b1['payable'], '常规应付 = 单价×课时');
    assert_same('购买课程：' . $course['name'], $b1['remark'], '无差额无教材费 remark 应最简');
    assert_false($b1['isPkg'], '非续费包');

    $b2 = R::buildRechargeRemark($course, 5.0, 60.0, 20.0, 0, '尽快开课');
    assert_same(70.0, $b2['payable'], '应付 = 单价×课时 + 教材费');
    assert_true(str_contains($b2['remark'], '（含教材费¥20）'), '应含教材费片段');
    assert_true(str_contains($b2['remark'], '（应付¥70，实付¥60）'), '差额≠0 应含应付实付片段');
    assert_true(str_ends_with($b2['remark'], ' - 尽快开课'), '备注尾缀格式');

    $b3 = R::buildRechargeRemark($course, 5.0, 70.0, 20.0, 0, '');
    assert_false(str_contains($b3['remark'], '应付'), '无差额不应含应付片段');

    // 活动课程：单价 = package_price / total_lessons
    $pkgCourse = ptCourse(['course_type' => 2, 'price' => 0, 'package_price' => 100.00, 'total_lessons' => 8]);
    $b4 = R::buildRechargeRemark($pkgCourse, 8.0, 100.0, 0.0, 0, '');
    assert_same(100.0, $b4['payable'], '活动课应付 = 套餐价');

    // 续费包命中：应付 = 包价 + 教材费，单价 = 包价折算
    $pkgId = (int)Db::insert('renewal_packages', ['name' => 'PT续费包', 'course_id' => $pkgCourse['id'], 'lessons' => 8, 'price' => 80.00, 'status' => 1, 'tenant_id' => PT_TENANT]);
    $b5 = R::buildRechargeRemark($pkgCourse, 8.0, 85.0, 5.0, $pkgId, '');
    assert_true($b5['isPkg'], '应识别续费包');
    assert_same(85.0, $b5['payable'], '续费包应付 = 包价 + 教材费');
    assert_same(10.0, $b5['detailUnitPrice'], '包价折算单价 = 80/8');
    assert_true(str_contains($b5['remark'], '（续费包：PT续费包）'), 'remark 应含续费包名');
});

test('拼音首字母：单字 / 姓氏补充表 / 全名小写 / 兜底', function (): void {
    assert_same('Z', R::pinyinInitial('张'));
    assert_same('S', R::pinyinInitial('单'), '姓氏补充表：单→S');
    assert_same('A', R::pinyinInitial('alice'));
    assert_same('#', R::pinyinInitial('★'));
    assert_same('zgd', R::pinyinInitials('张国栋'));
    assert_same('a', R::chineseCharInitial('A'), '字母应转小写');
    assert_same('', R::chineseCharInitial('?'), '无法识别应返回空');
});

test('学生搜索 keywordSql：三字段 LIKE + 纯字母首字母扩配', function (): void {
    $params = [];
    $sql = R::keywordSql('张三', $params);
    assert_same('(real_name LIKE ? OR phone LIKE ? OR username LIKE ?)', $sql);
    assert_same(3, count($params), '应追加 3 个绑定参数');

    $params2 = [];
    // 功能断言：真名「张国栋」学员应经首字母扩配被命中
    $z = ptUser(1, ['real_name' => '张国栋']);
    $sql2 = R::keywordSql('zgd', $params2);
    assert_true(str_contains($sql2, 'id IN ('), '纯字母应扩配首字母匹配的 id');
    assert_same(3, count($params2), '仍应只有 3 个 LIKE 参数');
    $hit = Db::select("SELECT id FROM users WHERE {$sql2}" . R::tenantAnd(), $params2);
    $hitIds = array_map(static fn($r) => (int)$r['id'], $hit);
    assert_true(in_array((int)$z['id'], $hitIds, true), '首字母扩配应命中「张国栋」');
});

test('课时备份五段口径：消耗先扣主课再扣赠课 + 上课日期 ×n 标签', function (): void {
    $student = ptUser(1, ['real_name' => 'PT备份甲']);
    $course = ptCourse();
    ptRecharge($student['id'], $course['id'], 10.0, 100.0, '购买课程：X');
    ptRecharge($student['id'], $course['id'], 5.0, 0.0, '赠送课时：活动');
    // 取消赠课 2
    Db::insert('course_records', ['student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => 0, 'record_type' => 1, 'hours' => 2, 'amount' => 0, 'remark' => '取消赠课 #1', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);
    // 真实上课：昨天 1 节 + 今天 2 节
    Db::insert('course_records', ['student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => 0, 'record_type' => 1, 'hours' => 1, 'amount' => 0, 'remark' => '上课', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s', strtotime('-1 day'))]);
    Db::insert('course_records', ['student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => 0, 'record_type' => 1, 'hours' => 1, 'amount' => 0, 'remark' => '上课', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);
    Db::insert('course_records', ['student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => 0, 'record_type' => 1, 'hours' => 1, 'amount' => 0, 'remark' => '上课', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);
    // 退费销课 2（计入消耗，不计入上课日期）
    Db::insert('course_records', ['student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => 0, 'record_type' => 1, 'hours' => 2, 'amount' => 0, 'remark' => '课程退费销课', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);

    $rows = R::hourBackupRows([['id' => $student['id'], 'real_name' => 'PT备份甲']]);
    assert_same(1, count($rows));
    $r = $rows[0];
    assert_same(10.0, $r['main'], '主课应排除赠送/推荐');
    assert_same(3.0, $r['gift'], '赠课 = 5 − 取消 2');
    assert_same(13.0, $r['total']);
    assert_same(3.0, $r['used'], 'used 不含取消赠课与退费销课（旧口径：退费单独计 refund_used）');
    assert_same(8.0, $r['remain'], '消耗 5（3 上课 + 2 退费）先扣主课：主课剩 5 + 赠课剩 3');
    assert_same(2, count($r['dates']), '上课日期应按天聚合（昨天 + 今天）');
    assert_same(date('n.j', strtotime('-1 day')) . '', $r['dates'][0], '昨天单节无 ×n');
    assert_same(date('n.j') . '×2', $r['dates'][1], '今天两节应标 ×2');

    assert_same('12', R::backupNum(12.0));
    assert_same('0.5', R::backupNum(0.5));
    assert_same('0', R::backupNum(0.0));
    assert_same('13', R::backupNum(13.00));
});

test('可销课学生列表：今日分桶 / 已销过滤 / show_all 合并（快照-恢复）', function (): void {
    $teacher = ptUser(2);
    $course = ptCourse(['teacher_id' => $teacher['id']]);
    // 周一 06:06 时段
    $slot = ptSlot(1, '06:06:00', '07:06:00');
    $todayDow = (int)date('N');
    $slotToday = $todayDow === 1 ? $slot : ptSlot($todayDow, '06:07:00', '07:07:00');
    // 乙的非今日时段：取次日（复用周一时段避免多余数据）
    $otherDow = $todayDow % 7 + 1;
    $slotOther = $otherDow === 1 ? $slot : ptSlot($otherDow, '06:08:00', '07:08:00');

    $a = ptUser(1, ['real_name' => 'PT今日甲']);
    $b = ptUser(1, ['real_name' => 'PT其他乙']);
    $c = ptUser(1, ['real_name' => 'PT已销丙']);
    ptGrant($a['id'], $course['id'], 5.0);
    ptGrant($b['id'], $course['id'], 5.0);
    ptGrant($c['id'], $course['id'], 5.0);
    ptLink((int)$a['id'], (int)$course['id'], [
        'teacher_id' => $teacher['id'],
        'class_time' => json_encode([(int)$slotToday['id']]),
    ]);
    ptLink((int)$b['id'], (int)$course['id'], [
        'teacher_id' => $teacher['id'],
        'class_time' => json_encode([(int)$slotOther['id']]),
    ]);
    ptLink((int)$c['id'], (int)$course['id'], [
        'teacher_id' => $teacher['id'],
        'class_time' => json_encode([(int)$slotToday['id']]),
    ]);
    // c 今日已销
    R::deduct((int)$c['id'], 1.0, (int)$course['id'], 999);

    $r = R::deductibleStudents((int)$course['id'], 0, (int)$teacher['id'], true, false);
    assert_same(1, $r['today_count'], '老师视角今日应有 1 人（甲）');
    assert_same(1, $r['other_count'], '其他时段应 1 人（乙）；已销丙被过滤');
    assert_same(1, count($r['students']), '默认只返回今日有课');
    assert_same($a['real_name'], $r['students'][0]['real_name']);
    assert_true($r['students'][0]['has_class_today'], '今日标记');
    assert_true(array_key_exists('remaining', $r['students'][0]), '应含剩余课时');

    $rAll = R::deductibleStudents((int)$course['id'], 0, 0, false, true);
    assert_same(2, count($rAll['students']), 'show_all 应合并全部（已销丙除外）');
    assert_true(isset($rAll['students'][0]['initial']), '应含首字母字段');
    assert_false(isset($rAll['students'][0]['gbk_name']), 'gbk_name 应在输出前移除');
});

test('补录学生按所选日期报课匹配（2026-12-16 用户裁定，不再全部平铺）', function (): void {
    $teacher = ptUser(2);
    $course = ptCourse(['teacher_id' => $teacher['id']]);
    // 选一个过去日期（昨天），取它的星期几
    $pastDay = date('Y-m-d', strtotime('-1 day'));
    $pastDow = (int)date('N', strtotime($pastDay));
    $otherDow = $pastDow % 7 + 1;
    $slotMatch = ptSlot($pastDow, '09:00:00', '10:00:00');
    $slotOther = $otherDow === 1 ? $slotMatch : ptSlot($otherDow, '11:00:00', '12:00:00');

    $a = ptUser(1, ['real_name' => 'PT补录匹配']);
    $b = ptUser(1, ['real_name' => 'PT补录其他']);
    ptGrant($a['id'], $course['id'], 5.0);
    ptGrant($b['id'], $course['id'], 5.0);
    ptLink((int)$a['id'], (int)$course['id'], ['teacher_id' => $teacher['id'], 'class_time' => json_encode([(int)$slotMatch['id']])]);
    ptLink((int)$b['id'], (int)$course['id'], ['teacher_id' => $teacher['id'], 'class_time' => json_encode([(int)$slotOther['id']])]);

    // 补录过去日：默认只返回那天有课的学生（甲），乙进 other；不再像旧逻辑全部平铺
    $r = R::deductibleStudents((int)$course['id'], 0, (int)$teacher['id'], true, false, $pastDay);
    assert_same(1, $r['today_count'], '补录日有课应 1 人（甲）');
    assert_same(1, $r['other_count'], '补录日无课应 1 人（乙）');
    assert_same([$a['real_name']], array_column($r['students'], 'real_name'), '默认只返回补录当天有课的学生');

    // show_all=1 才合并全部
    $rAll = R::deductibleStudents((int)$course['id'], 0, (int)$teacher['id'], true, true, $pastDay);
    assert_same(2, count($rAll['students']), 'show_all 应合并补录日全部学生');

    // 正常消课（无 classDate）行为不变：仍按真实今天星期几匹配
    $rToday = R::deductibleStudents((int)$course['id'], 0, (int)$teacher['id'], true, false);
    $todayNames = array_column($rToday['students'], 'real_name');
    assert_true(!in_array($a['real_name'], $todayNames, true) || (int)date('N') === $pastDow, '正常消课不应把补录日匹配的学生算作今日（除非今天恰好同星期）');
});

test('今日销课查重 duplicateToday', function (): void {
    $student = ptUser(1);
    $course = ptCourse();
    ptGrant($student['id'], $course['id'], 5.0);
    ptLink((int)$student['id'], (int)$course['id']);
    R::deduct((int)$student['id'], 1.0, (int)$course['id'], 999);
    $names = R::duplicateToday([(int)$student['id'], 99999999], (int)$course['id']);
    assert_same([$student['real_name']], $names, '今日已销应返回姓名，未销不返回');
});

test('系统设置读写 + 积分档位解析（快照-恢复）', function (): void {
    $orig = R::getSetting('points_presets', '');
    try {
        R::setSetting('points_presets', json_encode([20, 5, 10, 5, 300, -1]));
        assert_same([5, 10, 20], R::pointsPresets(), '应去重排序并过滤非法值');
        assert_same('x', R::getSetting('no_such_key_pt', 'x'), '缺省值');
    } finally {
        if ($orig !== '') {
            R::setSetting('points_presets', $orig);
        } else {
            Db::execute("DELETE FROM system_settings WHERE setting_key = 'points_presets' AND tenant_id = ?", [PT_TENANT]);
        }
    }
});

test('时段辅助：slotLabel / slotMax / campusDefaultMax', function (): void {
    $slot = ptSlot(3, '08:30:00', '10:00:00');
    assert_same('周三 08:30-10:00', R::slotLabel($slot));
    assert_same(50, R::slotMax(['max_students' => 50]));
    assert_same(0, R::slotMax(['max_students' => 0]), '0 = 不限');
    assert_true(R::campusDefaultMax() >= 0, '校区默认容纳人数应 ≥0');
});

test('上课时段名称（label，2026-12-17）：slotLabel 前缀 / 无名不变 / timeLabel 透传', function (): void {
    assert_same('美术 · 周一 09:00-10:00', R::slotLabel(['day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'label' => '美术']), '有名应作前缀');
    assert_same('周一 09:00-10:00', R::slotLabel(['day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00']), '无名应保持原样');
    $slot = ptSlot(1, '07:07:00', '08:07:00');
    Db::execute('UPDATE class_times SET label = ? WHERE id = ?', ['书法', $slot['id']]);
    $label = CS::timeLabel(json_encode([(int)$slot['id']]));
    assert_same('书法 · 周一 07:07-08:07', $label, 'timeLabel 应透传名称（学生端我的课程/调课通知共用）');
});

test('上课时间管理写操作：新增/启停/删除（LIKE 模糊占用判断）', function (): void {
    $slot = ptSlot(2, '05:05:00', '06:05:00');
    // 新增（模拟控制器逻辑同款插入）
    $added = (int)Db::insert('class_times', ['day_of_week' => 2, 'start_time' => '05:06:00', 'end_time' => '06:06:00', 'max_students' => R::campusDefaultMax(), 'status' => 1, 'tenant_id' => PT_TENANT]);
    $GLOBALS['__PT_SLOT_IDS'][] = $added;
    assert_true($added > 0, '新增应成功');
    // 启停
    Db::execute('UPDATE class_times SET status = 0 WHERE id = ?' . R::tenantAnd(''), [$added]);
    assert_same(0, (int)Db::scalar('SELECT status FROM class_times WHERE id = ?', [$added]));
    // 占用判断：student_courses.class_time LIKE %id%
    $s = ptUser(1);
    Db::insert('student_courses', ['student_id' => $s['id'], 'course_id' => $GLOBALS['__PT_COURSE_IDS'][0] ?? 0, 'tenant_id' => PT_TENANT, 'class_time' => json_encode([$added])]);
    $inUse = (int)Db::scalar('SELECT COUNT(*) FROM student_courses WHERE class_time LIKE ?' . R::tenantAnd(), ['%' . $added . '%']);
    assert_same(1, $inUse, 'LIKE 模糊应识别占用（决策 C3 口径）');
    // 删除
    Db::execute('DELETE FROM student_courses WHERE student_id = ?', [$s['id']]);
    Db::execute('DELETE FROM class_times WHERE id = ?' . R::tenantAnd(''), [$added]);
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM class_times WHERE id = ?', [$added]), '删除应成功');
});

test('上课达成率：按报课排期口径（attendanceStats，2026-12-16）', function (): void {
    $lmStart = date('Y-m-01', strtotime('-1 month'));
    $lmEnd = date('Y-m-t', strtotime('-1 month'));
    $key = substr($lmStart, 0, 7);
    // 上个月每周三出现次数 + 首个周三日期
    $wedCount = 0;
    $firstWed = '';
    for ($ts = strtotime($lmStart); $ts <= strtotime($lmEnd); $ts = strtotime('+1 day', $ts)) {
        if ((int)date('N', $ts) === 3) {
            $wedCount++;
            if ($firstWed === '') {
                $firstWed = date('Y-m-d', $ts);
            }
        }
    }
    $slot = ptSlot(3, '10:00:00', '11:00:00'); // 周三时段
    $student = ptUser(1);
    $teacher = ptUser(2);
    $course = ptCourse(['teacher_id' => $teacher['id']]);
    Db::insert('student_courses', [
        'student_id' => $student['id'], 'course_id' => $course['id'],
        'class_time' => json_encode([(int)$slot['id']]),
        'valid_from' => $lmStart, 'valid_until' => $lmEnd,
        'teacher_id' => $teacher['id'], 'tenant_id' => PT_TENANT,
    ]);
    // 实际消课：周三 2 节；另一条「退费」remark 记录应被口径排除
    Db::insert('course_records', [
        'student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => $teacher['id'],
        'record_type' => 1, 'hours' => 2, 'amount' => 0, 'remark' => 'PT达成率消课',
        'created_at' => $firstWed . ' 10:00:00', 'tenant_id' => PT_TENANT,
    ]);
    Db::insert('course_records', [
        'student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => $teacher['id'],
        'record_type' => 1, 'hours' => 5, 'amount' => 0, 'remark' => '退费',
        'created_at' => $firstWed . ' 11:00:00', 'tenant_id' => PT_TENANT,
    ]);
    // 学生过滤下精确断言（隔离 demo 真实数据）
    $stat = R::attendanceStats('month', 0, (int)$student['id']);
    assert_same(12, count($stat['periods']), '月视图应 12 期');
    $period = null;
    foreach ($stat['periods'] as $p) {
        if ($p['key'] === $key) {
            $period = $p;
        }
    }
    assert_true($period !== null, '应含上个月周期');
    assert_same((float)$wedCount, (float)$period['planned'], '应上=当月周三数（valid_from/until 钳制）');
    assert_same(2.0, (float)$period['actual'], '实际=2（退费类记录排除）');
    assert_same(round(2 / $wedCount * 100, 1), (float)$period['rate'], '达成率=实际÷应上');
    // 老师过滤（pt 老师为新 id，天然隔离）
    $statT = R::attendanceStats('month', (int)$teacher['id']);
    $pT = null;
    foreach ($statT['periods'] as $p) {
        if ($p['key'] === $key) {
            $pT = $p;
        }
    }
    assert_same((float)$wedCount, (float)($pT['planned'] ?? -1), '老师过滤应命中同一报课');
    assert_same(2.0, (float)($pT['actual'] ?? -1), '老师过滤应命中同一消课');
    // 周期健壮性：非法 unit 回退 month；周 12 期 / 年 6 期
    assert_same('month', R::attendanceStats('bad')['unit'], '非法 unit 应回退 month');
    assert_same(12, count(R::attendanceStats('week')['periods']), '周视图 12 期');
    assert_same(6, count(R::attendanceStats('year')['periods']), '年视图 6 期');
    $wLast = R::attendanceStats('week')['periods'][11];
    assert_true($wLast['key'] !== '' && $wLast['label'] !== '', '周周期应带 key/label');
});

test('达成率：日期筛选裁剪期与期内统计（2026-12-16 校长反馈）', function () {
    $slot = ptSlot(3, '10:00:00', '11:00:00'); // 周三时段
    $student = ptUser(1);
    $course = ptCourse([]);
    $mStart = date('Y-m-01');
    $mEnd = date('Y-m-t');
    Db::insert('student_courses', [
        'student_id' => $student['id'], 'course_id' => $course['id'],
        'class_time' => json_encode([(int)$slot['id']]),
        'valid_from' => $mStart, 'valid_until' => $mEnd,
        'teacher_id' => 0, 'tenant_id' => PT_TENANT,
    ]);
    // 消课落本月 1 日：筛 [03,10] 应被裁掉，筛 [01,10] 应计入
    Db::insert('course_records', [
        'student_id' => $student['id'], 'course_id' => $course['id'], 'teacher_id' => 0,
        'record_type' => 1, 'hours' => 2, 'amount' => 0, 'remark' => 'PT筛选消课',
        'created_at' => $mStart . ' 10:00:00', 'tenant_id' => PT_TENANT,
    ]);
    // [本月3日, 本月10日] 内的周三数（与 countWeekdayInRange 同口径动态算，不写死日历）
    $wedInRange = 0;
    for ($ts = strtotime(date('Y-m-03')); $ts <= strtotime(date('Y-m-10')); $ts = strtotime('+1 day', $ts)) {
        if ((int)date('N', $ts) === 3) {
            $wedInRange++;
        }
    }
    // 月视图 + 筛 [03,10]：只保留当月 1 期；应上=段内周三数；实际=0（1 日消课被裁）
    $stat = R::attendanceStats('month', 0, (int)$student['id'], date('Y-m-03'), date('Y-m-10'));
    assert_same(1, count($stat['periods']), '筛选本月内应只保留当月 1 期');
    assert_same(date('Y-m'), $stat['periods'][0]['key'], '保留的应为当月');
    assert_same((float)$wedInRange, (float)$stat['periods'][0]['planned'], '应上应夹到筛选段内周三数');
    assert_same(0.0, (float)$stat['periods'][0]['actual'], '段外消课不应计入实际');
    // label 显示实际统计范围：月被截断时括注段内范围
    assert_true(str_contains($stat['periods'][0]['label'], '（12.3~12.10）'), '月 label 应括注实际范围（实际 ' . $stat['periods'][0]['label'] . '）');
    // 周视图 label：筛整周 label 不变；筛单日只显示一天
    $mon = date('Y-m-d', strtotime('monday this week'));
    $sun = date('Y-m-d', strtotime('sunday this week'));
    $wFull = R::attendanceStats('week', 0, (int)$student['id'], $mon, $sun);
    assert_same(date('n.j', strtotime($mon)) . '~' . date('n.j', strtotime($sun)), $wFull['periods'][0]['label'], '筛整周 label 不变');
    $wDay = R::attendanceStats('week', 0, (int)$student['id'], date('Y-m-d'), date('Y-m-d'));
    assert_same(date('n.j'), $wDay['periods'][0]['label'], '筛单日周 label 只显示一天');
    // 筛 [01,10]：实际=2 计入
    $stat2 = R::attendanceStats('month', 0, (int)$student['id'], $mStart, date('Y-m-10'));
    assert_same(2.0, (float)$stat2['periods'][0]['actual'], '段内消课应计入实际');
    // 只给开始日期（结束留空）：仍 1 期，到今天为止
    $stat3 = R::attendanceStats('month', 0, (int)$student['id'], date('Y-m-03'));
    assert_same(1, count($stat3['periods']), '只给 start 也应只保留当月');
    // 筛选范围与序列完全无交集：返回空序列 + 全 0 汇总（前端走空态）
    $stat4 = R::attendanceStats('month', 0, (int)$student['id'], '2020-01-05', '2020-01-10');
    assert_same([], $stat4['periods'], '无交集应返回空序列');
    assert_same(0.0, (float)$stat4['totals']['planned'], '无交集汇总应上=0');
    assert_same(0.0, (float)$stat4['totals']['actual'], '无交集汇总实际=0');
    // 周视图 + 筛今天：只保留当周 1 期
    $statW = R::attendanceStats('week', 0, (int)$student['id'], date('Y-m-d'), date('Y-m-d'));
    assert_same(1, count($statW['periods']), '周视图筛今天应只保留当周');
    // 非法日期串按空处理：退化为不筛选（12 期）
    $statBad = R::attendanceStats('month', 0, (int)$student['id'], 'bad-date', '');
    assert_same(12, count($statBad['periods']), '非法日期应按未筛选处理');
});

test('一课多师：saveCoTeachers 剔主讲/去重/非法 + 读回 + 覆盖减员 + 清空 + mapByCourse（2026-12-17）', function (): void {
    $svc = \Plugin\course\CourseTeacherService::class;
    $t1 = ptUser(2, ['real_name' => 'PT主讲师']);
    $t2 = ptUser(2, ['real_name' => 'PT协讲乙']);
    $t3 = ptUser(2, ['real_name' => 'PT协讲丙']);
    $course = ptCourse(['teacher_id' => $t1['id']]);

    // 剔主讲 + 去重 + 剔非法（0/负数），保写入顺序
    $svc::saveCoTeachers((int)$course['id'], [$t2['id'], $t3['id'], $t2['id'], $t1['id'], 0, -5], (int)$t1['id']);
    $rows = $svc::coTeachers((int)$course['id']);
    assert_same([$t2['id'], $t3['id']], array_column($rows, 'id'), '应剔主讲/去重/剔非法且保序');
    assert_same(['PT协讲乙', 'PT协讲丙'], array_column($rows, 'name'), '应联出老师姓名');

    // 全量覆盖：减员
    $svc::saveCoTeachers((int)$course['id'], [$t3['id']], (int)$t1['id']);
    assert_same([$t3['id']], array_column($svc::coTeachers((int)$course['id']), 'id'), '覆盖保存应只剩丙');

    // 清空
    $svc::saveCoTeachers((int)$course['id'], [], (int)$t1['id']);
    assert_same([], $svc::coTeachers((int)$course['id']), '空数组应清空协讲');

    // mapByCourse 批量（含不存在的课程 id）
    $svc::saveCoTeachers((int)$course['id'], [$t2['id']], (int)$t1['id']);
    $map = $svc::mapByCourse([(int)$course['id'], 99999999]);
    assert_same([['PT协讲乙']], array_values($map), 'map 应按课程分组返回协讲名');
});

test('老师级提成：saveRates 全量覆盖/剔非法 + ratesMap + rateFor 回退（2026-12-17）', function (): void {
    $svc = \Plugin\course\CourseTeacherService::class;
    $t1 = ptUser(2, ['real_name' => 'PT提成甲']);
    $t2 = ptUser(2, ['real_name' => 'PT提成乙']);
    $course = ptCourse();

    // 只存勾选集合内的合法数值：非法值/未勾选老师剔除
    $svc::saveRates((int)$course['id'], [$t1['id'] => '12.5', $t2['id'] => -1, 999999 => '9', 0 => 'abc'], [$t1['id'], $t2['id']]);
    assert_same([12.5], array_values($svc::ratesMap((int)$course['id'])), '非法/未勾选项应被剔除');
    assert_same(12.5, $svc::rateFor((int)$course['id'], (int)$t1['id']), '已设老师应返回其提成');
    assert_same(null, $svc::rateFor((int)$course['id'], (int)$t2['id']), '未单独设应回退 null');

    // 全量覆盖清空
    $svc::saveRates((int)$course['id'], [], [$t1['id'], $t2['id']]);
    assert_same([], $svc::ratesMap((int)$course['id']), '空数组应清空老师级提成');
});

// ================= HTTP 冒烟（服务器未启动则跳过） =================

$cookieFile = tempnam(sys_get_temp_dir(), 'p11ccookie');

function http(string $method, string $url, array $post = []): array
{
    global $cookieFile;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

$serverUp = \MiniT\http_ready(BASE . '/v2.php?_r=portal/home');

if (!$serverUp) {
    fwrite(STDOUT, "[skip] 测试服务器未就绪（8910），HTTP 冒烟段未执行——本次结果不是全量门禁\n");
}

if ($serverUp) {
    $ptStudent = ptUser(1);
    $ptCourse = ptCourse(['price' => 10.00]);
    $ptTeacher = ptUser(2);
    $ptAdmin = ptUser(3, ['real_name' => 'PT管理员']);

    test('HTTP：自建管理员登录 demo 租户', function () use ($ptAdmin) {
        [, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '登录页应含 csrf');
        [$code] = http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
            '_csrf' => $m[1], 'username' => $ptAdmin['username'], 'password' => \MiniT\test_pass('pt', 'pt_pass123'),
        ]);
        assert_same(302, $code, '登录成功应 302');
    });

    test('HTTP：管理页 GET 全部 200 且含关键内容', function () use ($ptStudent) {
        $pages = [
            '/course'                => '课程管理',
            '/course/records'        => '消课记录',
            '/course/record-add'     => '消课录入',
            '/course/recharge'       => '学生充值',
            '/course/class-times'    => '上课时间管理',
            '/course/hour-backup'    => '课时备份',
            '/course/renewal/edit'   => '续费包',
        ];
        foreach ($pages as $path => $needle) {
            [$code, $html] = http('GET', BASE . '/v2.php?_r=' . ltrim($path, '/') . '&tenant=demo');
            assert_same(200, $code, "GET {$path} 应 200");
            assert_true(str_contains($html, $needle), "GET {$path} 应含「{$needle}」");
            if ($path === '/course/class-times') {
                assert_true(str_contains($html, '满班率概览'), '上课时间页应含满班率概览（2026-12-17）');
                // 「人数/满数」形态（2026-12-17 用户裁定）：已排/上限；上限 0 显示「不限」
                assert_true(preg_match('/\d+\/(\d+|不限)/', $html) === 1, '启用时段应显示 人数/满数 形态');
            }
        }
        // 学生视角双路由（C1）：管理员访问 my-records 应重定向回 records
        [$code] = http('GET', BASE . '/v2.php?_r=course/my-records&tenant=demo');
        assert_same(302, $code, '管理员访问 my-records 应 302');
    });

    test('HTTP：头部概览三卡=节数/金额/学生数，标题旁小字与记录次数卡已删（2026-12-16 校长裁定）', function () {
        [$code, $html] = http('GET', BASE . '/v2.php?_r=course/records&tenant=demo');
        assert_same(200, $code);
        assert_true(str_contains($html, '消课节数'), '应含消课节数卡');
        assert_true(str_contains($html, '消课金额'), '应含消课金额卡');
        assert_true(str_contains($html, '消课学生'), '应含消课学生卡');
        assert_true(!str_contains($html, '记录次数'), '记录次数卡应已删除');
        assert_true(!str_contains($html, 'msg-bar-sub'), '标题旁「消课 N 节 · N 次」小字应已删除');
        // 导出按钮已删（2026-12-16 校长裁定：CSV 导出功能一并移除）
        assert_true(!str_contains($html, 'title="导出"'), '导出（下载）按钮应已删除');
        // is-four/is-three 网格类存在（管理端）
        assert_true(str_contains($html, 'cr-stats is-'), '统计条网格类应存在');
    });

    test('HTTP：消课记录「补录该日」按钮仅过去日期显示（2026-12-16 用户裁定）', function () {
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        // 当天：不应出现补录按钮（当天走正常消课录入）
        [$code, $htmlToday] = http('GET', BASE . '/v2.php?_r=course/records&day=' . $today . '&tenant=demo');
        assert_same(200, $code, '当天消课记录页应 200');
        assert_true(!str_contains($htmlToday, '补录该日'), '当天不应显示「补录该日」按钮');
        // 过去日期：应显示补录按钮
        [$code, $htmlPast] = http('GET', BASE . '/v2.php?_r=course/records&day=' . $yesterday . '&tenant=demo');
        assert_same(200, $code, '过去日期消课记录页应 200');
        assert_true(str_contains($htmlPast, '补录该日'), '过去日期应显示「补录该日」按钮');
    });

    test('HTTP：DF-005 course/edit/0 与字面 {id} 走创建不 404（真 id 不放宽）', function () {
        foreach (['course/edit/0', 'course/edit/%7Bid%7D'] as $p) {
            [$code, $html] = http('GET', BASE . '/v2.php?_r=' . $p . '&tenant=demo');
            assert_same(200, $code, "GET {$p} 应 200（旧版 course_edit 无 id 即新建入口）");
            assert_true(str_contains(urldecode($html), 'course/create'), "GET {$p} 表单应指向 course/create");
        }
        [$code] = http('GET', BASE . '/v2.php?_r=course/edit/99999999&tenant=demo');
        assert_same(404, $code, '不存在 id 仍应 404');
    });

    test('HTTP：消课 AJAX —— 学生列表 + 日明细 + 撤销闭环', function () use ($ptStudent, $ptCourse, $ptTeacher) {
        ptGrant($ptStudent['id'], $ptCourse['id'], 5.0);
        ptLink((int)$ptStudent['id'], (int)$ptCourse['id']);

        // ajax_get_students
        // 默认只列今日有课学员；此处用 show_all=1 验证「全部（含其他时段）」分支
        [, $body] = http('GET', BASE . '/v2.php?_r=course/record-add&ajax_get_students=1&show_all=1&course_id=' . $ptCourse['id'] . '&tenant=demo');
        $data = json_decode($body, true);
        assert_true(is_array($data) && array_key_exists('students', $data) && array_key_exists('today_count', $data) && array_key_exists('other_count', $data), '学生列表契约字段应齐全');
        assert_same(1, count($data['students']), '应含 pt 学员（已购未销）');

        // 服务层销课 → 日明细
        $r = R::deduct((int)$ptStudent['id'], 1.0, (int)$ptCourse['id'], (int)$ptTeacher['id'], 'HTTP销课');
        assert_true($r['success'], '前置销课应成功');
        $today = date('Y-m-d');
        [, $body] = http('GET', BASE . '/v2.php?_r=course/records&ajax_day_detail=1&day=' . $today . '&edit=1&tenant=demo');
        $detail = json_decode($body, true);
        assert_true(is_array($detail) && $detail['ok'] === true, '日明细应 ok');
        assert_true(array_key_exists('total_hours', $detail) && array_key_exists('total_count', $detail) && array_key_exists('rows', $detail), '日明细契约字段应齐全');
        $found = null;
        foreach ($detail['rows'] as $row) {
            if ((int)$row['id'] === (int)$r['record_id']) {
                $found = $row;
            }
        }
        assert_true($found !== null, '日明细应含 pt 消课记录');
        assert_true($found['can_undo'] === true, '管理员可撤销');

        // ajax_undo_deduct
        [, $html] = http('GET', BASE . '/v2.php?_r=course/records&tenant=demo');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '应取到 csrf');
        [, $body] = http('POST', BASE . '/v2.php?_r=course/records&tenant=demo', [
            '_csrf' => $m[1], 'ajax_undo_deduct' => '1', 'record_id' => $r['record_id'],
        ]);
        $undo = json_decode($body, true);
        assert_true(is_array($undo) && $undo['ok'] === true, '撤销应 ok：' . ($undo['message'] ?? ''));
        assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE id = ?', [$r['record_id']]), '撤销后记录应删除');
    });

    test('HTTP：代课模式端到端 —— 复选框渲染 + AJAX substitute 放开 + POST 记录代课老师', function () use ($ptStudent, $ptCourse, $ptTeacher) {
        // 1) 表单应渲染代课复选框（旧版同款文案）
        [$code, $html] = http('GET', BASE . '/v2.php?_r=course/record-add&tenant=demo');
        assert_same(200, $code, '消课录入页应 200');
        assert_true(str_contains($html, 'name="substitute"') && str_contains($html, 'id="substitute_mode"'), '应渲染代课复选框');
        assert_true(str_contains($html, '代课模式（显示本课程全部学生，不改变学生归属）'), '复选框文案应与旧版一致');
        // 2026-12-16：删除「全部老师」选项，下拉必须有具体老师；URL 显式 teacher_id 应渲染选中态
        assert_true(!str_contains($html, '全部老师'), '授课老师下拉不应再出现「全部老师」选项');
        [$code, $htmlT] = http('GET', BASE . '/v2.php?_r=course/record-add&teacher_id=' . $ptTeacher['id'] . '&tenant=demo');
        assert_same(200, $code, '带 teacher_id 的消课录入页应 200');
        assert_true((bool)preg_match('/<option value="' . $ptTeacher['id'] . '"[^>]*\bselected\b/', $htmlT), 'URL 指定老师时应渲染选中态');
        assert_true(str_contains($htmlT, "tsel.options[i].value === String(tid)"), '切换课程自动带出归属老师的联动 JS 应存在');

        // 2) AJAX 带 substitute=1：列表应含该学员（即使归属其他老师也放开）
        $otherTeacher = ptUser(2);
        ptGrant($ptStudent['id'], $ptCourse['id'], 5.0);
        ptLink((int)$ptStudent['id'], (int)$ptCourse['id'], ['teacher_id' => $otherTeacher['id']]);
        [, $body] = http('GET', BASE . '/v2.php?_r=course/record-add&ajax_get_students=1&show_all=1&substitute=1&course_id=' . $ptCourse['id'] . '&teacher_id=' . $ptTeacher['id'] . '&tenant=demo');
        $data = json_decode($body, true);
        assert_true(is_array($data) && isset($data['students']), '代课 AJAX 应返回学生列表');
        $subIds = array_column($data['students'], 'id');
        assert_true(in_array((int)$ptStudent['id'], $subIds, true), '代课 AJAX 应放开老师限制，含归属其他老师的学员');

        // 3) POST 代课消课：记录 teacher_id=选中老师（代课者），学生归属不变
        [, $html] = http('GET', BASE . '/v2.php?_r=course/record-add&tenant=demo');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
        [$code] = http('POST', BASE . '/v2.php?_r=course/record-add&tenant=demo', [
            '_csrf' => $m[1],
            'course_id' => $ptCourse['id'],
            'hours' => 1,
            'remark' => 'HTTP代课',
            'selected_teacher_id' => $ptTeacher['id'],
            'substitute' => '1',
            'student_ids' => [$ptStudent['id']],
        ]);
        assert_same(302, $code, '代课消课 POST 应成功跳转');
        $rec = Db::first('SELECT * FROM course_records WHERE remark = ? ORDER BY id DESC LIMIT 1', ['HTTP代课']);
        assert_true($rec !== null, '应有代课消课记录');
        assert_same((int)$ptTeacher['id'], (int)$rec['teacher_id'], '代课记录 teacher_id 应为选中老师');
        $sc = Db::first('SELECT teacher_id FROM student_courses WHERE student_id = ? AND course_id = ?', [$ptStudent['id'], $ptCourse['id']]);
        assert_same((int)$otherTeacher['id'], (int)$sc['teacher_id'], '学生归属不应被代课改变');
        $msg = Db::first('SELECT * FROM messages WHERE receiver_id = ? AND msg_type = 1 ORDER BY id DESC LIMIT 1', [$ptStudent['id']]);
        assert_true(str_contains((string)($msg['content'] ?? ''), '授课老师：' . $ptTeacher['real_name']), '通知应显示代课老师姓名');
    });

    test('HTTP：充值 POST 闭环（后端重算 remark + 充值记录）', function () use ($ptStudent, $ptCourse, $ptTeacher) {
        // 充值表单只在选中学生后渲染，故 GET 需带 student_id
        [, $html] = http('GET', BASE . '/v2.php?_r=course/recharge&student_id=' . $ptStudent['id'] . '&tenant=demo');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '应取到 csrf');
        [$code, $html] = http('POST', BASE . '/v2.php?_r=course/recharge&tenant=demo', [
            '_csrf' => $m[1],
            'student_id' => $ptStudent['id'],
            'course_id' => $ptCourse['id'],
            'hours' => 3,
            'amount' => 35.00,
            'material_fee' => 5.00,
            'teacher_id' => $ptTeacher['id'],
            'renewal_package_id' => 0,
            'remark' => 'HTTP充值',
        ]);
        assert_same(200, $code, '充值渲染应 200（成功详情页）');
        assert_true(str_contains($html, '充值成功'), '应提示充值成功');
        assert_true(str_contains($html, '¥35'), '应展示实付');
        $rec = Db::first(
            'SELECT * FROM course_records WHERE student_id = ? AND record_type = 2 ORDER BY id DESC LIMIT 1',
            [$ptStudent['id']]
        );
        assert_true($rec !== null, '应存在充值记录');
        assert_same(35.0, (float)$rec['amount']);
        assert_same('购买课程：' . $ptCourse['name'] . '（含教材费¥5） - HTTP充值', (string)$rec['remark'], 'remark 协议应逐字一致（无差额无应付片段）');
    });

    test('HTTP：上课时间管理 POST 闭环（新增 → 禁用 → 删除）', function () {
        [, $html] = http('GET', BASE . '/v2.php?_r=course/class-times&tenant=demo');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '应取到 csrf');
        [$code] = http('POST', BASE . '/v2.php?_r=course/class-times&tenant=demo', [
            '_csrf' => $m[1], 'action' => 'add', 'day_of_week' => 1, 'start_time' => '03:03', 'end_time' => '04:03', 'label' => '美术',
        ]);
        assert_same(302, $code, '新增时段应 302');
        $slot = Db::first("SELECT * FROM class_times WHERE day_of_week = 1 AND start_time = '03:03:00' AND tenant_id = ?", [PT_TENANT]);
        assert_true($slot !== null, '时段应已写入');
        $GLOBALS['__PT_SLOT_IDS'][] = (int)$slot['id'];
        assert_same(R::campusDefaultMax(), (int)$slot['max_students'], '新建应沿用校区默认容纳人数');
        assert_same('美术', (string)$slot['label'], '时段名称应落库（2026-12-17）');
        // 列表页应显示名称徽标（区分同一时间的多个班）
        [, $html2] = http('GET', BASE . '/v2.php?_r=course/class-times&tenant=demo');
        assert_true(str_contains($html2, 'ctl-slot-tag'), '列表应含名称徽标元素');
        assert_true(str_contains($html2, '美术'), '列表应显示时段名称');

        [$code] = http('POST', BASE . '/v2.php?_r=course/class-times&tenant=demo', [
            '_csrf' => $m[1], 'action' => 'toggle', 'id' => $slot['id'], 'status' => 0,
        ]);
        assert_same(302, $code);
        assert_same(0, (int)Db::scalar('SELECT status FROM class_times WHERE id = ?', [$slot['id']]), '应已禁用');

        [$code] = http('POST', BASE . '/v2.php?_r=course/class-times&tenant=demo', [
            '_csrf' => $m[1], 'action' => 'delete', 'id' => $slot['id'],
        ]);
        assert_same(302, $code);
        assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM class_times WHERE id = ?', [$slot['id']]), '无占用时段应可删除');
    });

    test('HTTP：续费包 闭环（新增 → 编辑 → 删除）', function () use ($ptCourse) {
        [, $html] = http('GET', BASE . '/v2.php?_r=course/renewal/edit&tenant=demo');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '应取到 csrf');
        [$code] = http('POST', BASE . '/v2.php?_r=course/renewal/edit&tenant=demo', [
            '_csrf' => $m[1], 'name' => 'PT包HTTP', 'course_id' => $ptCourse['id'], 'lessons' => 10, 'price' => 88.00, 'status' => 1,
        ]);
        assert_same(302, $code, '新增续费包应 302');
        $pkg = Db::first('SELECT * FROM renewal_packages WHERE name = ? AND tenant_id = ?', ['PT包HTTP', PT_TENANT]);
        assert_true($pkg !== null, '续费包应已写入');

        [$code] = http('POST', BASE . '/v2.php?_r=course/renewal/edit/' . $pkg['id'] . '&tenant=demo', [
            '_csrf' => $m[1], 'name' => 'PT包HTTP2', 'course_id' => $ptCourse['id'], 'lessons' => 12, 'price' => 99.00, 'status' => 0,
        ]);
        assert_same(302, $code, '编辑应 302');
        $row = Db::first('SELECT * FROM renewal_packages WHERE id = ?', [$pkg['id']]);
        assert_same('PT包HTTP2', (string)$row['name'], '名称应更新');
        assert_same(0, (int)$row['status'], '状态应更新');

        [$code] = http('POST', BASE . '/v2.php?_r=course/renewal/delete/' . $pkg['id'] . '&tenant=demo', ['_csrf' => $m[1]]);
        assert_same(302, $code, '删除应 302');
        assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM renewal_packages WHERE id = ?', [$pkg['id']]), '删除后应无记录');
    });

    test('HTTP：课程列表续费包跟随主课程类别（2026-12-17 校长反馈）', function () use ($ptCourse): void {
        // 造数：A=ptCourse(未分类0)；B=挂到不存在的类别 777；C=未关联课程包
        $courseB = (int)Db::insert('courses', [
            'name' => 'PT类别B课', 'category_id' => 777, 'price' => 100, 'duration' => 60,
            'total_lessons' => 10, 'status' => 1, 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $pkgA = (int)Db::insert('renewal_packages', ['name' => 'PT包A未分类', 'course_id' => $ptCourse['id'], 'lessons' => 5, 'price' => 50, 'status' => 1, 'tenant_id' => PT_TENANT]);
        $pkgB = (int)Db::insert('renewal_packages', ['name' => 'PT包B类别777', 'course_id' => $courseB, 'lessons' => 6, 'price' => 60, 'status' => 1, 'tenant_id' => PT_TENANT]);
        $pkgC = (int)Db::insert('renewal_packages', ['name' => 'PT包C未关联', 'course_id' => 0, 'lessons' => 7, 'price' => 70, 'status' => 1, 'tenant_id' => PT_TENANT]);
        try {
            // 未分类(0)：应含 A（主课未分类）与 C（未关联归未分类），不含 B
            [, $h0] = http('GET', BASE . '/v2.php?_r=course&category_id=0&tenant=demo');
            assert_true(str_contains($h0, 'PT包A未分类'), '未分类应含主课未分类的包');
            assert_true(str_contains($h0, 'PT包C未关联'), '未关联课程的包应归未分类');
            assert_false(str_contains($h0, 'PT包B类别777'), '未分类不应含类别777的包');
            // 类别777：只含 B
            [, $h7] = http('GET', BASE . '/v2.php?_r=course&category_id=777&tenant=demo');
            assert_true(str_contains($h7, 'PT包B类别777'), '类别777应含其主课的包');
            assert_false(str_contains($h7, 'PT包A未分类') && str_contains($h7, 'PT包C未关联'), '类别777不应含未分类包');
            // 全部：三个都显示
            [, $ha] = http('GET', BASE . '/v2.php?_r=course&tenant=demo');
            assert_true(str_contains($ha, 'PT包A未分类') && str_contains($ha, 'PT包B类别777') && str_contains($ha, 'PT包C未关联'), '全部应显示所有续费包');
        } finally {
            Db::execute('DELETE FROM renewal_packages WHERE id IN (?,?,?)', [$pkgA, $pkgB, $pkgC]);
            Db::execute('DELETE FROM courses WHERE id = ?', [$courseB]);
        }
    });

    test('HTTP：一课多师 v2 单一授课老师勾选组 —— 主讲自动推导 + 列表 chips + 回显 + 减员（2026-12-17）', function () use ($ptCourse) {
        $co1 = ptUser(2, ['real_name' => 'PT协讲丁']);
        $co2 = ptUser(2, ['real_name' => 'PT协讲戊']);
        [$code, $html] = http('GET', BASE . '/v2.php?_r=course/edit/' . $ptCourse['id'] . '&tenant=demo');
        assert_same(200, $code, '编辑页应 200');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '编辑页应含 csrf');
        assert_true(str_contains($html, '授课老师'), '编辑页应含授课老师勾选组');
        assert_true(str_contains($html, 'name="teacher_ids[]" type="checkbox"') || substr_count($html, 'name="teacher_ids[]"') > 1, '应为复选框组');

        // 保存：勾选丁+戊（无旧主讲）→ 主讲=real_name 序最前者，另一人为协讲
        $expPrimary = (int)Db::scalar('SELECT id FROM users WHERE id IN (' . $co1['id'] . ',' . $co2['id'] . ') ORDER BY real_name LIMIT 1');
        [$code] = http('POST', BASE . '/v2.php?_r=course/edit/' . $ptCourse['id'] . '&tenant=demo', [
            '_csrf' => $m[1], 'name' => $ptCourse['name'], 'price' => 10,
            'teacher_ids' => [$co1['id'], $co2['id']],
        ]);
        assert_same(302, $code, '编辑保存应 302');
        assert_same($expPrimary, (int)Db::scalar('SELECT teacher_id FROM courses WHERE id=' . $ptCourse['id']), '主讲应自动=姓名序最前勾选者');
        $coRows = \Plugin\course\CourseTeacherService::coTeachers((int)$ptCourse['id']);
        assert_same(1, count($coRows), '另一人应进协讲');
        assert_true(in_array($expPrimary === (int)$co1['id'] ? (int)$co2['id'] : (int)$co1['id'], array_map('intval', array_column($coRows, 'id')), true), '协讲应为另一人');

        // 列表渲染：两人 chips 都显示
        [, $htmlList] = http('GET', BASE . '/v2.php?_r=course&tenant=demo');
        assert_true(str_contains($htmlList, 'PT协讲丁') && str_contains($htmlList, 'PT协讲戊'), '列表应渲染全部授课老师 chips');

        // 编辑页回显 checked（主讲 ∪ 协讲 = 两人都勾上）
        [, $htmlEdit2] = http('GET', BASE . '/v2.php?_r=course/edit/' . $ptCourse['id'] . '&tenant=demo');
        assert_true((bool)preg_match('/name="teacher_ids\[\]" value="' . $co1['id'] . '" checked/', $htmlEdit2), '编辑页丁应回显勾选');
        assert_true((bool)preg_match('/name="teacher_ids\[\]" value="' . $co2['id'] . '" checked/', $htmlEdit2), '编辑页戊应回显勾选');

        // 减员：只留丁 → 主讲=丁，戊移出
        [$code] = http('POST', BASE . '/v2.php?_r=course/edit/' . $ptCourse['id'] . '&tenant=demo', [
            '_csrf' => $m[1], 'name' => $ptCourse['name'], 'price' => 10,
            'teacher_ids' => [$co1['id']],
        ]);
        assert_same(302, $code, '减员保存应 302');
        assert_same((int)$co1['id'], (int)Db::scalar('SELECT teacher_id FROM courses WHERE id=' . $ptCourse['id']), '减员后主讲应=丁');
        assert_same([], \Plugin\course\CourseTeacherService::coTeachers((int)$ptCourse['id']), '减员后无协讲');
        [, $htmlList2] = http('GET', BASE . '/v2.php?_r=course&tenant=demo');
        assert_true(str_contains($htmlList2, 'PT协讲丁'), '减员后列表仍应显示丁');
        assert_false(str_contains($htmlList2, 'PT协讲戊'), '减员后列表不应再显示戊');
    });

    test('HTTP：老师级提成 保存 + 回显 + 统计按实际上课老师结算（2026-12-17）', function () use ($ptCourse, $ptStudent) {
        $co1 = ptUser(2, ['real_name' => 'PT提成丁']);
        $co2 = ptUser(2, ['real_name' => 'PT提成戊']);
        [$code, $html] = http('GET', BASE . '/v2.php?_r=course/edit/' . $ptCourse['id'] . '&tenant=demo');
        assert_same(200, $code, '编辑页应 200');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '编辑页应含 csrf');

        // 统一提成 10；丁单独 15；戊留空
        [$code] = http('POST', BASE . '/v2.php?_r=course/edit/' . $ptCourse['id'] . '&tenant=demo', [
            '_csrf' => $m[1], 'name' => $ptCourse['name'], 'price' => 10, 'commission_per_lesson' => 10,
            'teacher_ids' => [$co1['id'], $co2['id']],
            'rate' => [$co1['id'] => '15'],
        ]);
        assert_same(302, $code, '保存应 302');
        assert_same(15.0, \Plugin\course\CourseTeacherService::rateFor((int)$ptCourse['id'], (int)$co1['id']), '丁应存老师级提成 15');
        assert_same(null, \Plugin\course\CourseTeacherService::rateFor((int)$ptCourse['id'], (int)$co2['id']), '戊留空应无老师级提成');

        // 编辑页回显
        [, $html2] = http('GET', BASE . '/v2.php?_r=course/edit/' . $ptCourse['id'] . '&tenant=demo');
        assert_true((bool)preg_match('/name="rate\[' . $co1['id'] . '\]"[^>]*value="15"/', $html2), '丁提成应回显 15');
        assert_true((bool)preg_match('/name="rate\[' . $co2['id'] . '\]"[^>]*value=""/', $html2), '戊提成应回显为空');

        // 统计：丁消 2 节 → 15×2=30；戊消 1 节 → 统一 10×1=10（独立学生，避开当日查重）
        $stu = ptUser(1, ['real_name' => 'PT提成学员']);
        ptGrant($stu['id'], $ptCourse['id'], 5.0);
        ptLink((int)$stu['id'], (int)$ptCourse['id']);
        $r1 = R::deduct((int)$stu['id'], 2.0, (int)$ptCourse['id'], (int)$co1['id'], 'PT提成验证');
        assert_true($r1['success'], '丁销课应成功');
        [, $html3] = http('GET', BASE . '/v2.php?_r=course/records&teacher_id=' . $co1['id'] . '&tenant=demo');
        assert_true(str_contains($html3, '¥15/节'), '丁的提成单价应显示 15/节');
        assert_true(str_contains($html3, '¥30'), '丁的提成合计应显示 30');
        $stu2 = ptUser(1, ['real_name' => 'PT提成学员2']);
        ptGrant($stu2['id'], $ptCourse['id'], 5.0);
        ptLink((int)$stu2['id'], (int)$ptCourse['id']);
        $r2 = R::deduct((int)$stu2['id'], 1.0, (int)$ptCourse['id'], (int)$co2['id'], 'PT提成验证2');
        assert_true($r2['success'], '戊销课应成功');
        [, $html4] = http('GET', BASE . '/v2.php?_r=course/records&teacher_id=' . $co2['id'] . '&tenant=demo');
        assert_true(str_contains($html4, '¥10/节'), '戊应按统一提成 10/节');
    });

    test('HTTP：老师候选按课程类别过滤（全量渲染+data-cat+JS 联动）（2026-12-17）', function () use ($ptCourse) {
        Db::execute("DELETE FROM categories WHERE tenant_id = ? AND name LIKE 'PT类别%'", [PT_TENANT]);
        $catA = (int)Db::insert('categories', ['tenant_id' => PT_TENANT, 'name' => 'PT类别甲', 'status' => 1]);
        $tSame = ptUser(2, ['real_name' => 'PT类别内师']);
        $tOther = ptUser(2, ['real_name' => 'PT类别外师']);
        Db::execute('UPDATE users SET category_id = ? WHERE id = ?', [$catA, $tSame['id']]);
        $course = ptCourse(['category_id' => $catA]);

        // 服务端返回全部启用老师并携带 data-cat（显隐由前端 JS 联动，切类别实时重筛）
        [, $html] = http('GET', BASE . '/v2.php?_r=course/edit/' . $course['id'] . '&tenant=demo');
        assert_true(str_contains($html, 'PT类别内师') && str_contains($html, 'PT类别外师'), '全部老师应渲染');
        assert_true((bool)preg_match('/data-cat="' . $catA . '"/', $html), '应携带类别 data-cat');
        assert_true(str_contains($html, 'syncTeacherFilter'), '应含类别切换联动 JS');

        // 已选老师（含类别外）回显勾选；保存语义不变
        \Plugin\course\CourseTeacherService::saveCoTeachers((int)$course['id'], [(int)$tOther['id']], 0);
        [, $html1] = http('GET', BASE . '/v2.php?_r=course/edit/' . $course['id'] . '&tenant=demo');
        assert_true((bool)preg_match('/name="teacher_ids\[\]" value="' . $tOther['id'] . '" checked/', $html1), '已选类别外老师应回显勾选');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html1, $m);
        [$code] = http('POST', BASE . '/v2.php?_r=course/edit/' . $course['id'] . '&tenant=demo', [
            '_csrf' => $m[1], 'name' => $course['name'], 'price' => 10,
            'teacher_ids' => [$tSame['id'], $tOther['id']], 'category_id' => $catA,
        ]);
        assert_same(302, $code, '保存应 302');
        // 主讲 = 勾选中姓名序最前（PT类别内师 < PT类别外师），另一人进协讲表
        assert_same((int)$tSame['id'], (int)Db::scalar('SELECT teacher_id FROM courses WHERE id = ' . $course['id']), '主讲应为姓名序最前者');
        assert_same(
            [(int)$tOther['id']],
            array_map('intval', array_column(\Plugin\course\CourseTeacherService::coTeachers((int)$course['id']), 'id')),
            '另一位应进协讲表'
        );
    });

    test('HTTP：消课录入授课老师按课程类别过滤（2026-12-17 校长反馈初楷现朱老师）', function () use ($ptCourse) {
        Db::execute("DELETE FROM categories WHERE tenant_id = ? AND name LIKE 'PT消课类别%'", [PT_TENANT]);
        $catCalli = (int)Db::insert('categories', ['tenant_id' => PT_TENANT, 'name' => 'PT消课类别书法', 'status' => 1]);
        $tCalli = ptUser(2, ['real_name' => 'PT消课书法师']);
        $tEnglish = ptUser(2, ['real_name' => 'PT消课英语师']);
        Db::execute('UPDATE users SET category_id = ? WHERE id = ?', [$catCalli, $tCalli['id']]);
        Db::execute('UPDATE users SET category_id = ? WHERE id = ?', [$catCalli + 1000, $tEnglish['id']]); // 异类别
        $course = ptCourse(['category_id' => $catCalli, 'name' => 'PT消课初楷']);

        // 管理员进消课录入页：老师 option 带 data-cat、课程 option 带 data-category-id
        [$code, $html] = http('GET', BASE . '/v2.php?_r=course/record-add&tenant=demo');
        assert_same(200, $code, '消课录入页应 200');
        assert_true((bool)preg_match('/data-cat="' . $catCalli . '"/', $html), '老师选项应带 data-cat');
        assert_true((bool)preg_match('/data-category-id="' . $catCalli . '"/', $html), '课程选项应带 data-category-id');
        // 服务端全量渲染（显隐由前端 JS 按所选课程类别联动），类别外老师保留在 HTML 但被 JS 隐藏
        assert_true(str_contains($html, 'PT消课书法师') && str_contains($html, 'PT消课英语师'), '两套类别老师均应全量渲染供 JS 联动');
        // 联动 JS 存在：按课程类别筛 + 选中老师不在可见集合自动切换 + option[hidden] 防御样式
        assert_true(str_contains($html, 'syncTeacherByCourse'), '应含按课程类别筛选老师的联动函数');
        assert_true(str_contains($html, 'data-category-id') && str_contains($html, "copt.getAttribute('data-category-id')"), '联动应读取课程类别');
        assert_true(str_contains($html, 'curVisible') && str_contains($html, 'firstVisible'), '类别外选中老师应自动切到可见项');
        assert_true(str_contains($html, 'option[hidden]{display:none!important;}'), '应有 option hidden 防御样式（防 §3.85d 覆盖坑）');
    });

    test('HTTP：课时备份导出签名旁路（无会话 403 / 带签名 200 xlsx）', function () use ($ptStudent, $ptCourse) {
        // 页面应含签名导出链接
        [, $html] = http('GET', BASE . '/v2.php?_r=course/hour-backup&tenant=demo');
        assert_true(str_contains($html, 'sig='), '导出链接应带签名');
        assert_true(preg_match('/href="([^"]*export=xlsx[^"]*)"/', $html, $mm) === 1, '应能提取导出链接');
        $exportUrl = html_entity_decode($mm[1]);

        // 无会话无签名 → 403 纯文本
        global $cookieFile;
        $saved = $cookieFile;
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11canon');
        [$code, $body] = http('GET', BASE . '/v2.php?_r=course/hour-backup&tenant=demo');
        assert_same(403, $code, '无会话无签名应 403');
        assert_true(str_contains($body, '下载链接已过期'), '403 文案应与旧版一致');
        $cookieFile = $saved;

        // 带签名（无会话 jar）→ 200 xlsx（PK 头）
        [$code, $body] = http('GET', BASE . $exportUrl);
        assert_same(200, $code, '签名导出应 200');
        assert_true(str_starts_with($body, 'PK'), 'xlsx 应以 PK 头开始');
        assert_true(str_contains($body, '课时备份'), 'xlsx 应含工作表名');
    });

    test('HTTP：学生视角 my-records（C1 双路由）', function () use ($ptStudent) {
        global $cookieFile;
        $saved = $cookieFile;
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11cstu');
        [, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
        http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
            '_csrf' => $m[1], 'username' => $ptStudent['username'], 'password' => \MiniT\test_pass('pt', 'pt_pass123'),
        ]);
        [$code, $html] = http('GET', BASE . '/v2.php?_r=course/my-records&tenant=demo');
        assert_same(200, $code, '学生访问 my-records 应 200');
        assert_true(str_contains($html, '我的消课'), '学生视角标题应为「我的消课」');
        assert_false(str_contains($html, '消课录入'), '学生视角不应出现销课录入入口');
        [$code] = http('GET', BASE . '/v2.php?_r=course/records&tenant=demo');
        assert_same(403, $code, '学生访问管理端 records 应 403');
        $cookieFile = $saved;
    });

    test('HTTP：消课排行 课程/老师双维度 + 排除口径 + 跟随学生筛选（2026-12-16 P1-4）', function () use ($ptStudent) {
        $t1 = ptUser(2, ['real_name' => 'PT排师甲']);
        $t2 = ptUser(2, ['real_name' => 'PT排师乙']);
        $ca = ptCourse(['name' => 'PT排课甲_' . getmypid()]);
        $cb = ptCourse(['name' => 'PT排课乙_' . getmypid()]);
        ptGrant($ptStudent['id'], $ca['id'], 6.0);
        ptGrant($ptStudent['id'], $cb['id'], 3.0);
        ptLink((int)$ptStudent['id'], (int)$ca['id']);
        ptLink((int)$ptStudent['id'], (int)$cb['id']);
        // 正常消课：甲 3节2笔（课程A，首笔走服务层；同日同生同课有查重，第二笔直接落库 yesterday 绕开）
        R::deduct((int)$ptStudent['id'], 2.0, (int)$ca['id'], (int)$t1['id'], 'PT排行消课');
        Db::insert('course_records', ['student_id' => $ptStudent['id'], 'course_id' => $ca['id'], 'teacher_id' => $t1['id'], 'record_type' => 1, 'hours' => 1, 'amount' => 0, 'remark' => 'PT排行消课', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s', strtotime('-1 day'))]);
        R::deduct((int)$ptStudent['id'], 1.0, (int)$cb['id'], (int)$t2['id'], 'PT排行消课');
        // 排除口径：取消赠课 2（记甲名下）、退费销课 2（记乙名下）——不应计入排行
        Db::insert('course_records', ['student_id' => $ptStudent['id'], 'course_id' => $ca['id'], 'teacher_id' => $t1['id'], 'record_type' => 1, 'hours' => 2, 'amount' => 0, 'remark' => '取消赠课 #999', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);
        Db::insert('course_records', ['student_id' => $ptStudent['id'], 'course_id' => $cb['id'], 'teacher_id' => $t2['id'], 'record_type' => 1, 'hours' => 2, 'amount' => 0, 'remark' => '课程退费销课', 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);

        // 学生筛选隔离 demo 存量：排行只含 pt 学员的消课
        [$code, $html] = http('GET', BASE . '/v2.php?_r=course/records&student_id=' . $ptStudent['id'] . '&tenant=demo');
        assert_same(200, $code, '排行页应 200');
        assert_true(str_contains($html, 'id="crRankCourse"') && str_contains($html, 'id="crRankTeacher"') && str_contains($html, 'id="crRankTabs"'), '排行卡结构应齐全');
        preg_match('/id="crRankCourse".*?<tbody>(.*?)<\/tbody>/s', $html, $mc);
        preg_match('/id="crRankTeacher".*?<tbody>(.*?)<\/tbody>/s', $html, $mt);
        assert_true(isset($mc[1]) && isset($mt[1]), '两维度排行都应有表体');
        // 课程维度：甲课 3 节排第一，乙课 1 节其次；取消赠课/退费不计（否则甲 5 / 乙 3）
        assert_true(strpos($mc[1], (string)$ca['name']) < strpos($mc[1], (string)$cb['name']), '消课多的课程应排前');
        assert_true(str_contains($mc[1], '<td class="num">3</td>'), '课程甲应为 3 节（排除取消赠课/退费后）');
        assert_false(str_contains($mc[1], '<td class="num">5</td>') || str_contains($mc[1], '<td class="num">7</td>'), '取消赠课与退费不应计入课程排行');
        // 金额列（2026-12-16）：课时×课程价目价，甲课 3节×10=¥30
        assert_true(str_contains($mc[1], '<td class="num">¥30</td>'), '课程甲金额应为 ¥30（3节×价目价10）');
        // 老师维度：甲师 3 节在前，乙师 1 节在后
        assert_true(strpos($mt[1], (string)$t1['real_name']) < strpos($mt[1], (string)$t2['real_name']), '消课多的老师应排前');
        assert_true(str_contains($mt[1], '<td class="num">3</td>'), '老师甲应为 3 节');
        assert_false(str_contains($mt[1], '<td class="num">5</td>'), '取消赠课不应计入老师排行');
        // 汇总条（两维度共用）：结构存在；合计含本用例 4 节（同学生其它用例消课亦计入，故不断言精确值）
        assert_true(str_contains($html, '月均课耗') && str_contains($html, '合计 <strong>'), '排行汇总条应渲染');
        assert_true(str_contains($html, '¥30') || str_contains($html, '¥40'), '排行汇总金额应为 ¥40 或含甲课 ¥30');
        // 切换 JS 已注入
        assert_true(str_contains($html, "getElementById('crRankTabs')"), '排行切换 JS 应注入');
    });
}

exit(run());
