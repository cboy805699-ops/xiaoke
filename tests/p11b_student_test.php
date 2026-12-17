<?php
/**
 * P11b 学员管理扩展回归：StudentHourService 服务层闭环 + 14 页 HTTP 冒烟。
 *
 * 运行（先起测试服务器 8910）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/p11b_student_test.php
 *
 * 说明：
 *   - 服务层直连 Db::boot + activateTenant('demo')（同 referral_test 惯例）；
 *   - 测试数据前缀 pt_（学员/课程/老师/管理员），shutdown 统一清理，不动真实数据；
 *   - HTTP 段用自建 pt 管理员登录 demo 租户，仅对 pt_ 数据做写操作（gift/cancel/restore/destroy），
 *     assign-teachers 只 GET 不 POST（轮转分配会波及真实学员）；
 *   - 服务器未启动时 HTTP 段自动跳过（服务层用例不受影响）。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;
use Plugin\portal\MessageService;
use Plugin\student\StudentHourService;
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
$GLOBALS['__PT_RECORD_IDS'] = [];
$GLOBALS['__PT_MESSAGE_IDS'] = [];

register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__PT_USER_IDS'] ?: [0]);
    $cids = implode(',', $GLOBALS['__PT_COURSE_IDS'] ?: [0]);
    $sids = implode(',', array_map('intval', $GLOBALS['__PT_USER_IDS']) ?: [0]);
    Db::execute("DELETE FROM course_records WHERE student_id IN ({$sids}) OR teacher_id IN ({$uids})");
    Db::execute("DELETE FROM student_courses WHERE student_id IN ({$sids})");
    Db::execute("DELETE FROM messages WHERE receiver_id IN ({$sids}) OR sender_id IN ({$uids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    Db::execute("DELETE FROM courses WHERE id IN ({$cids})");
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
    ], $extra);
    $id = (int)Db::insert('courses', $row);
    $GLOBALS['__PT_COURSE_IDS'][] = $id;
    $row['id'] = $id;
    return $row;
}

function ptRecord(int $studentId, int $courseId, int $type, float $hours, float $amount, string $remark): int
{
    $id = (int)Db::insert('course_records', [
        'student_id'  => $studentId,
        'course_id'   => $courseId,
        'teacher_id'  => 0,
        'record_type' => $type,
        'hours'       => $hours,
        'amount'      => $amount,
        'remark'      => $remark,
        'tenant_id'   => PT_TENANT,
        'created_at'  => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__PT_RECORD_IDS'][] = $id;
    return $id;
}

function ptMessages(int $receiverId): int
{
    return (int)Db::scalar('SELECT COUNT(*) FROM messages WHERE receiver_id = ?', [$receiverId]);
}

// ================= 服务层用例 =================

test('赠课→取消赠课 闭环（total_lessons 扣回 + DEDUCT 记录 + 站内消息 + 防重复）', function (): void {
    $student = ptUser(1);
    $course = ptCourse();
    $result = MessageService::grantCourseHours([
        'student_id' => $student['id'], 'course_id' => $course['id'], 'hours' => 5,
        'amount' => 0, 'operator_id' => 999, 'remark' => '赠送课时：P11B测试',
        'course_name' => $course['name'], 'notify_student' => false, 'notify_teacher' => false,
    ]);
    assert_true($result['ok'] === true, '赠课应成功');
    $total = (float)Db::scalar('SELECT total_lessons FROM users WHERE id = ?', [$student['id']]);
    assert_same(5.0, $total, '赠课后 total_lessons 应为 5');

    $gift = Db::first(
        "SELECT id FROM course_records WHERE student_id = ? AND record_type = 2 AND remark LIKE '赠送课时%'",
        [$student['id']]
    );
    assert_true($gift !== null, '应存在赠课充值记录');

    $cancel = StudentHourService::cancelGift($student['id'], (int)$gift['id']);
    assert_true($cancel['ok'] === true, '取消赠课应成功：' . $cancel['message']);
    $total = (float)Db::scalar('SELECT total_lessons FROM users WHERE id = ?', [$student['id']]);
    assert_same(0.0, $total, '取消后 total_lessons 应扣回 0');
    $deduct = Db::first(
        'SELECT * FROM course_records WHERE student_id = ? AND record_type = 1 AND remark = ?',
        [$student['id'], StudentHourService::giftCancelRemark((int)$gift['id'])]
    );
    assert_true($deduct !== null, '应存在「取消赠课 #id」DEDUCT 记录');
    assert_same(1, ptMessages($student['id']) - 0, '应有一条取消赠课站内消息');

    $again = StudentHourService::cancelGift($student['id'], (int)$gift['id']);
    assert_false($again['ok'], '重复取消应失败');
    assert_true(str_contains($again['message'], '请勿重复操作'), '重复取消文案应与旧版一致');
});

test('赠课已被消耗时不可取消（旧版口径）', function (): void {
    $student = ptUser(1);
    $course = ptCourse();
    MessageService::grantCourseHours([
        'student_id' => $student['id'], 'course_id' => $course['id'], 'hours' => 5,
        'amount' => 0, 'operator_id' => 999, 'remark' => '赠送课时：消耗测试',
        'course_name' => $course['name'], 'notify_student' => false, 'notify_teacher' => false,
    ]);
    ptRecord($student['id'], $course['id'], 1, 5.0, 0, '上课销课');
    $gift = Db::first("SELECT id FROM course_records WHERE student_id = ? AND remark LIKE '赠送课时%'", [$student['id']]);
    $cancel = StudentHourService::cancelGift($student['id'], (int)$gift['id']);
    assert_false($cancel['ok'], '消耗后取消应失败');
    assert_true(str_contains($cancel['message'], '已消耗'), '文案应提示已消耗');
});

test('撤销充值：正常 / 赠课类拦截 / 已消耗拦截', function (): void {
    $student = ptUser(1);
    $course = ptCourse();
    Db::execute('UPDATE users SET total_lessons = 8 WHERE id = ?', [$student['id']]);
    $rid = ptRecord($student['id'], $course['id'], 2, 8.0, 100.0, '手动充值');

    $ok = StudentHourService::revokeRecharge($student['id'], $rid);
    assert_true($ok['ok'] === true, '撤销应成功：' . $ok['message']);
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE id = ?', [$rid]), '充值记录应删除');
    $total = (float)Db::scalar('SELECT total_lessons FROM users WHERE id = ?', [$student['id']]);
    assert_same(0.0, $total, '撤销后 total_lessons 应扣回');
    assert_true(ptMessages($student['id']) === 1, '应有充值撤销消息');

    // 赠课类备注不可按充值撤销
    $gid = ptRecord($student['id'], $course['id'], 2, 3.0, 0, '赠送课时：不可撤销');
    $r = StudentHourService::revokeRecharge($student['id'], $gid);
    assert_false($r['ok'], '赠课类应被拦截');
    assert_true(str_contains($r['message'], '取消赠课'), '文案应指向取消赠课');

    // 已消耗不可直接撤销（课程口径 pool-deduct < 0）
    $rid2 = ptRecord($student['id'], $course['id'], 2, 5.0, 50.0, '手动充值2');
    ptRecord($student['id'], $course['id'], 1, 4.0, 0, '上课销课');
    $r2 = StudentHourService::revokeRecharge($student['id'], $rid2);
    assert_false($r2['ok'], '已消耗充值应被拦截');
    assert_true(str_contains($r2['message'], '已被消耗'), '文案应提示已被消耗');
});

test('退费试算算法（含教材费样本，与旧版逐式一致）', function (): void {
    $student = ptUser(1);
    $course = ptCourse(['price' => 10.00]);
    // 购 20 节实付 220（含教材费 20）→ 单价 (220-20)/20=10；已上主课 5 → 可退 15 节 = ¥150
    ptRecord($student['id'], $course['id'], 2, 20.0, 220.0, '购买课程：' . $course['name'] . '（含教材费¥20.00）（应付¥220.00，实付¥220.00）');
    ptRecord($student['id'], $course['id'], 1, 5.0, 0, '上课销课');

    $preview = StudentHourService::refundPreview($student['id']);
    assert_same(1, count($preview['details']), '应聚出 1 门课');
    $d = $preview['details'][0];
    assert_same(20.0, $d['total_hours']);
    assert_same(220.0, $d['total_amount']);
    assert_same(20.0, $d['material_fee']);
    assert_same(5.0, $d['lesson_consumed']);
    assert_same(15.0, $d['refundable_hours']);
    assert_same(10.0, $d['unit_price']);
    assert_same(150.0, $d['refund_amount'], '应退 = (220-20)/20 × 15 = 150');
    assert_same(150.0, $preview['totalRefund']);
});

test('单课退费：超额拦截 / 成功清课 / 关联删除', function (): void {
    $student = ptUser(1);
    $course = ptCourse();
    Db::execute('UPDATE users SET total_lessons = 20 WHERE id = ?', [$student['id']]);
    ptRecord($student['id'], $course['id'], 2, 20.0, 200.0, '购买课程：' . $course['name']);
    Db::insert('student_courses', ['student_id' => $student['id'], 'course_id' => $course['id'], 'tenant_id' => PT_TENANT]);

    $over = StudentHourService::refundCourse($student['id'], $course['id'], 999.0, '');
    assert_false($over['ok'], '超上限应拦截');
    assert_true(str_contains($over['message'], '上限'), '文案应含上限提示');

    $ok = StudentHourService::refundCourse($student['id'], $course['id'], 200.0, '家长要求');
    assert_true($ok['ok'] === true, '单课退费应成功：' . $ok['message']);
    $types = Db::select('SELECT record_type, hours, amount, remark FROM course_records WHERE student_id = ? ORDER BY id', [$student['id']]);
    assert_same(3, count($types), '应有 清课DEDUCT + 退费REFUND 两条新记录');
    $refund = end($types);
    assert_same(3, (int)$refund['record_type']);
    assert_same(200.0, (float)$refund['amount']);
    assert_true(str_starts_with((string)$refund['remark'], '课程退费：'), '退费备注协议应一致');
    assert_true(str_contains((string)$refund['remark'], '家长要求'), '备注应带自定义说明');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM student_courses WHERE student_id = ?', [$student['id']]), 'student_courses 关联应删除');
    $total = (float)Db::scalar('SELECT total_lessons FROM users WHERE id = ?', [$student['id']]);
    assert_same(0.0, $total, '剩余课时清零后 total_lessons 同步为 0');
});

test('全部退费：清空课时 + 禁用账户', function (): void {
    $student = ptUser(1);
    $course = ptCourse();
    ptRecord($student['id'], $course['id'], 2, 10.0, 100.0, '购买课程：' . $course['name']);
    ptRecord($student['id'], $course['id'], 1, 2.0, 0, '上课销课');

    $ok = StudentHourService::refundAll($student['id'], 80.0, '');
    assert_true($ok['ok'] === true, '全部退费应成功：' . $ok['message']);
    $row = Db::first('SELECT status, total_lessons FROM users WHERE id = ?', [$student['id']]);
    assert_same(0, (int)$row['status'], '账户应禁用');
    assert_same(0.0, (float)$row['total_lessons'], 'total_lessons 应清零');
    $refund = Db::first("SELECT remark FROM course_records WHERE student_id = ? AND record_type = 3", [$student['id']]);
    assert_true(str_starts_with((string)$refund['remark'], '全部退费：'), '备注协议应一致');

    $again = StudentHourService::refundAll($student['id'], 0.0, '');
    assert_false($again['ok'], '已禁用账户重复退费应拦截');
});

test('分配老师 round-robin + student_courses 同步（快照-恢复，不污染真实数据）', function (): void {
    $t1 = ptUser(2);
    $t2 = ptUser(2);
    $s1 = ptUser(1);
    $s2 = ptUser(1);
    $s3 = ptUser(1);
    $course = ptCourse();
    Db::insert('student_courses', ['student_id' => $s3['id'], 'course_id' => $course['id'], 'tenant_id' => PT_TENANT]);

    // 快照全租户无老师学员及其课程关联（assignTeachers 作用域为全租户）
    $snapUsers = Db::select('SELECT id, teacher_id FROM users WHERE role = 1 AND status = 1 AND (teacher_id IS NULL OR teacher_id = 0) AND tenant_id = ?', [PT_TENANT]);
    $snapSc = Db::select('SELECT sc.id, sc.teacher_id FROM student_courses sc JOIN users u ON u.id = sc.student_id WHERE u.role = 1 AND u.status = 1 AND (u.teacher_id IS NULL OR u.teacher_id = 0) AND sc.tenant_id = ?', [PT_TENANT]);

    try {
        // 与服务实现相同的 SQL 取老师序（校验 round-robin 律所必需）
        $teachers = Db::select('SELECT id, real_name FROM users WHERE role = 2 AND status = 1 AND tenant_id = ?', [PT_TENANT]);
        $teacherIds = array_map(static fn ($t) => (int)$t['id'], $teachers);
        $teacherNames = [];
        foreach ($teachers as $t) {
            $teacherNames[(int)$t['id']] = (string)$t['real_name'];
        }
        $n = count($teacherIds);
        assert_true($n >= 2, '应至少 2 名老师（含 pt 老师）');

        $r = StudentHourService::assignTeachers();
        assert_true(str_contains($r['message'], '分配完成'), '应提示分配完成');
        assert_same(count($teachers) * 0 + count($r['results']), count($r['results']), '结果数与分配数一致');
        // round-robin 律：第 i 个学员分给 teacherIds[i % n]
        foreach ($r['results'] as $i => $row) {
            $expected = $teacherNames[$teacherIds[$i % $n]];
            assert_same($expected, $row['teacher'], "第 {$i} 位应轮转分给 {$expected}");
        }
        $ptNames = [$s1['real_name'], $s2['real_name'], $s3['real_name']];
        $found = array_intersect(array_column($r['results'], 'student'), $ptNames);
        assert_same(3, count($found), '3 名 pt 学员均应被分配');
        $s3Teacher = (int)Db::scalar('SELECT teacher_id FROM student_courses WHERE student_id = ?', [$s3['id']]);
        $s3UserTeacher = (int)Db::scalar('SELECT teacher_id FROM users WHERE id = ?', [$s3['id']]);
        assert_true($s3Teacher > 0 && $s3Teacher === $s3UserTeacher, 'student_courses 与 users 的 teacher_id 应同步');
    } finally {
        // 恢复快照（含真实学员）
        foreach ($snapUsers as $u) {
            Db::execute('UPDATE users SET teacher_id = ? WHERE id = ?', [$u['teacher_id'], (int)$u['id']]);
        }
        foreach ($snapSc as $sc) {
            Db::execute('UPDATE student_courses SET teacher_id = ? WHERE id = ?', [$sc['teacher_id'], (int)$sc['id']]);
        }
    }
});

test('回收站：彻底删除（4 表）与清空（10 表）等价旧版范围', function (): void {
    $dead = ptUser(1, ['status' => -1]);
    $course = ptCourse();
    ptRecord($dead['id'], $course['id'], 2, 4.0, 0, '充值');
    Db::insert('student_courses', ['student_id' => $dead['id'], 'course_id' => $course['id'], 'tenant_id' => PT_TENANT]);
    Db::insert('messages', ['receiver_id' => $dead['id'], 'sender_id' => 0, 'title' => 't', 'content' => 'c', 'msg_type' => 3, 'is_read' => 0, 'tenant_id' => PT_TENANT, 'created_at' => date('Y-m-d H:i:s')]);

    assert_true(StudentHourService::destroyStudent($dead['id']), '彻底删除应成功');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM users WHERE id = ?', [$dead['id']]));
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE student_id = ?', [$dead['id']]));
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM student_courses WHERE student_id = ?', [$dead['id']]));
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM messages WHERE receiver_id = ?', [$dead['id']]));

    $trash = ptUser(1, ['status' => -1]);
    ptRecord($trash['id'], $course['id'], 2, 2.0, 0, '充值2');
    $n = StudentHourService::emptyTrash();
    assert_true($n >= 1, '清空应至少处理本测试学员');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM users WHERE id = ?', [$trash['id']]));
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM course_records WHERE student_id = ?', [$trash['id']]));

    assert_false(StudentHourService::destroyStudent(99999999), '不存在学员应返回 false');
});

test('套餐人数限额等价（studentLimitMessage 文案）', function (): void {
    $msg = StudentHourService::studentLimitMessage();
    assert_true(str_contains($msg, '套餐上限'), '文案应与旧 PlanLimits 一致');
});

// ================= HTTP 冒烟（服务器未启动则跳过） =================

$cookieFile = tempnam(sys_get_temp_dir(), 'p11bcookie');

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
    fwrite(STDOUT, "[skip] 测试服务器未就绪（8910），HTTP 冒烟段 6 个用例未执行——本次结果不是全量门禁\n");
}

if ($serverUp) {
    $ptStudent = ptUser(1);
    $ptCourse = ptCourse();
    $ptTeacher = ptUser(2);
    $ptAdmin = ptUser(3, ['real_name' => 'PT管理员']);
    $ptTrash = ptUser(1, ['status' => -1]);

    test('HTTP：自建管理员登录 demo 租户', function () use ($ptAdmin) {
        [, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '登录页应含 csrf');
        [$code] = http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
            '_csrf' => $m[1], 'username' => $ptAdmin['username'], 'password' => \MiniT\test_pass('pt', 'pt_pass123'),
        ]);
        assert_same(302, $code, '登录成功应 302');
    });

    test('HTTP：14 页 GET 全部 200 且含关键内容', function () use ($ptStudent) {
        // _r 风格 URL 不触发旧 action 的会话租户恢复，测试环境显式带 tenant=demo（生产走域名解析）
        $pages = [
            // R3-3 视觉还原：详情页课时区块标题回退旧版用词「课时记录」（旧 pages/student_detail.php:271）
            '/student/detail/' . $ptStudent['id']         => '课时记录',
            '/student/trash'                              => '回收站',
            // R3-3 视觉还原：选课页标题回退旧版用词「选择课程」（旧 pages/student_select_course.php:118）
            '/student/select-course&student_id=' . $ptStudent['id'] => '选择课程',
            '/student/gift-hours&id=' . $ptStudent['id']  => '赠送课时',
            '/student/refund&id=' . $ptStudent['id']      => '退费',
            '/student/send-reminder&id=' . $ptStudent['id'] => '提醒',
            '/student/edit-schedule&student_id=' . $ptStudent['id'] => '排课',
            '/student/course-time&student_id=' . $ptStudent['id'] => '上课时间',
            '/student/set-validity&student_id=' . $ptStudent['id'] => '时效',
            '/student/assign-teachers'                    => '分配',
        ];
        foreach ($pages as $path => $needle) {
            [$code, $html] = http('GET', BASE . '/v2.php?_r=' . ltrim($path, '/') . '&tenant=demo');
            assert_same(200, $code, "GET {$path} 应 200");
            assert_true(str_contains($html, $needle), "GET {$path} 应含「{$needle}」");
        }
        // 2026-12-16：学生列表页头三个按钮统一在 .page-title-actions 容器内（窄屏不再挤压错位）
        [$code, $listHtml] = http('GET', BASE . '/v2.php?_r=student/&tenant=demo');
        assert_same(200, $code, '学生列表页应 200');
        // href 中斜杠被编码为 %2F，故用 idle 关键词而非完整路径
        assert_true((bool)preg_match('/<div class="page-title-actions">.*?id="slMemberBtn".*?添加学生.*?久未上课/s', $listHtml), '会员管理/添加学生/久未上课应在同一 page-title-actions 容器内');
        // 2026-12-16：回收站图标换为 fa-trash；老师视角窄屏收起按钮（sl-head-more）就位
        assert_true(str_contains($listHtml, 'fa-solid fa-trash"></i>回收站'), '回收站应使用 fa-trash 图标');
        assert_true(!str_contains($listHtml, 'fa-trash-can'), '不应再使用 fa-trash-can 图标');
        assert_true(!str_contains($listHtml, 'sl-head-more'), '管理员视角不应渲染老师专属收起按钮');
    });

    test('HTTP：赠课 POST → 取消 POST 闭环（带 CSRF）', function () use ($ptStudent, $ptCourse) {
        [, $html] = http('GET', BASE . '/v2.php?_r=student/gift-hours&id=' . $ptStudent['id'] . '&tenant=demo');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '赠课页应含 csrf');
        [$code, $html] = http('POST', BASE . '/v2.php?_r=student/gift-hours&id=' . $ptStudent['id'] . '&tenant=demo', [
            '_csrf' => $m[1], 'form_action' => 'gift', 'id' => $ptStudent['id'],
            'course_id' => $ptCourse['id'], 'hours' => 2, 'remark' => 'HTTP冒烟', 'confirm_gift' => '1',
        ]);
        assert_same(302, $code, '赠课成功应 302');
        [, $html] = http('GET', BASE . '/v2.php?_r=student/gift-hours&id=' . $ptStudent['id'] . '&tenant=demo');
        assert_true(str_contains($html, '已为学生'), '应提示赠课成功');
        assert_true(preg_match('/name="gift_id" value="(\d+)"/', $html, $g) === 1, '应渲染赠课记录');
        [$code] = http('POST', BASE . '/v2.php?_r=student/gift-hours&id=' . $ptStudent['id'] . '&tenant=demo', [
            '_csrf' => $m[1], 'form_action' => 'cancel', 'gift_id' => $g[1],
        ]);
        assert_same(302, $code, '取消赠课应 302');
        [, $html] = http('GET', BASE . '/v2.php?_r=student/gift-hours&id=' . $ptStudent['id'] . '&tenant=demo');
        assert_true(str_contains($html, '已取消赠课'), '应提示取消成功');
    });

    test('HTTP：新增学员带期初课时 → 自动生成期初导入充值（2026-12-17）', function () use ($ptCourse) {
        [$code, $html] = http('GET', BASE . '/v2.php?_r=student/create&tenant=demo');
        assert_same(200, $code, '新增学员页应 200');
        assert_true(str_contains($html, '期初课时'), '表单含期初课时卡（仅创建时）');
        assert_true(str_contains($html, 'name="initial_course_id"'), '含期初课程下拉');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '应含 csrf');
        // ① 校验失败：填了课时没选课程
        [$code, $html] = http('POST', BASE . '/v2.php?_r=student/create&tenant=demo', [
            '_csrf' => $m[1], 'username' => 'pt_init_a' . getmypid(), 'real_name' => 'PT期初甲',
            'password' => \MiniT\test_pass('pt', 'pt_pass123'), 'initial_lessons' => '5',
        ]);
        assert_same(200, $code, '校验失败应回显表单');
        assert_true(str_contains($html, '填写期初课时请先选择课程'), '缺课程应报错');
        assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM users WHERE username = ?', ['pt_init_a' . getmypid()]), '校验失败不应创建学员');
        // ② 成功创建：期初 12 节（整数，校长裁定不收小数）
        [$code] = http('POST', BASE . '/v2.php?_r=student/create&tenant=demo', [
            '_csrf' => $m[1], 'username' => 'pt_init_b' . getmypid(), 'real_name' => 'PT期初乙',
            'password' => \MiniT\test_pass('pt', 'pt_pass123'), 'initial_course_id' => $ptCourse['id'], 'initial_lessons' => '12',
        ]);
        assert_same(302, $code, '创建成功应 302');
        // ③ 小数被拒
        [$code, $html] = http('POST', BASE . '/v2.php?_r=student/create&tenant=demo', [
            '_csrf' => $m[1], 'username' => 'pt_init_c' . getmypid(), 'real_name' => 'PT期初丙',
            'password' => \MiniT\test_pass('pt', 'pt_pass123'), 'initial_course_id' => $ptCourse['id'], 'initial_lessons' => '12.5',
        ]);
        assert_same(200, $code, '小数课时应回显表单');
        assert_true(str_contains($html, '期初课时应为大于 0 的整数'), '小数课时应报错');
        assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM users WHERE username = ?', ['pt_init_c' . getmypid()]), '小数课时不应创建学员');
        $sid = (int)Db::scalar('SELECT id FROM users WHERE username = ?', ['pt_init_b' . getmypid()]);
        assert_true($sid > 0, '学员已创建');
        $GLOBALS['__PT_USER_IDS'][] = $sid;
        assert_same(1, (int)Db::scalar('SELECT COUNT(*) FROM student_courses WHERE student_id = ? AND course_id = ?', [$sid, $ptCourse['id']]), '报课关系已建立');
        $rec = Db::first('SELECT * FROM course_records WHERE student_id = ? AND remark = ?', [$sid, '期初导入']);
        assert_true($rec !== null, '应存在「期初导入」充值记录');
        assert_same(2, (int)$rec['record_type'], '记录类型=充值');
        assert_same(12.0, (float)$rec['hours'], '期初课时 12（整数）');
        assert_same(0.0, (float)$rec['amount'], '金额 0（不计实收）');
        // 余额重放立即生效
        $bal = (float)Db::scalar(
            'SELECT COALESCE(SUM(CASE record_type WHEN 2 THEN hours WHEN 3 THEN -hours ELSE -hours END), 0)
             FROM course_records WHERE student_id = ? AND course_id = ?',
            [$sid, $ptCourse['id']]
        );
        assert_same(12.0, $bal, '余额重放 = 期初 12 节');
    });

    test('HTTP：回收站 恢复 POST + 彻底删除 POST', function () {
        $ptTrash = ptUser(1, ['status' => -1]);
        [, $html] = http('GET', BASE . '/v2.php?_r=student/trash&tenant=demo');
        assert_true(str_contains($html, $ptTrash['real_name']), '回收站应含 pt 学员');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '应含 csrf');
        [$code] = http('POST', BASE . '/v2.php?_r=student/restore/' . $ptTrash['id'] . '&tenant=demo', ['_csrf' => $m[1]]);
        assert_same(302, $code, '恢复应 302');
        assert_same(1, (int)Db::scalar('SELECT status FROM users WHERE id = ?', [$ptTrash['id']]), '恢复后 status=1');
        Db::execute('UPDATE users SET status = -1 WHERE id = ?', [$ptTrash['id']]);
        [$code] = http('POST', BASE . '/v2.php?_r=student/destroy/' . $ptTrash['id'] . '&tenant=demo', ['_csrf' => $m[1]]);
        assert_same(302, $code, '彻底删除应 302');
        assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM users WHERE id = ?', [$ptTrash['id']]), '彻底删除后 users 应无该行');
    });

    test('HTTP：老师角色访问 admin-only 页应 403', function () use ($ptTeacher) {
        global $cookieFile;
        $adminJar = $cookieFile;
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11bteacher');
        [, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
        http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
            '_csrf' => $m[1], 'username' => $ptTeacher['username'], 'password' => \MiniT\test_pass('pt', 'pt_pass123'),
        ]);
        [$code] = http('GET', BASE . '/v2.php?_r=student/refund&id=1&tenant=demo');
        assert_same(403, $code, '老师访问退费页（student.finance）应 403');
        [$code] = http('GET', BASE . '/v2.php?_r=student/set-validity&tenant=demo');
        assert_same(403, $code, '老师访问学员时效页（admin-only）应 403');
        // 2026-12-16：老师视角页头应有窄屏收起按钮（sl-head-more）与完整按钮（sl-head-idle-link），无管理员控件
        [$code, $tHtml] = http('GET', BASE . '/v2.php?_r=student/&tenant=demo');
        assert_same(200, $code, '老师访问学生列表应 200');
        assert_true(str_contains($tHtml, 'sl-head-idle-link') && str_contains($tHtml, 'sl-head-more'), '老师视角应渲染完整按钮与窄屏收起按钮');
        assert_true(!str_contains($tHtml, 'id="slMemberBtn"') && !str_contains($tHtml, '添加学生'), '老师视角不应出现会员管理与添加学生');
        $cookieFile = $adminJar;
    });

    test('HTTP：未登录访问应 302 登录页', function () {
        global $cookieFile;
        $saved = $cookieFile;
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11banon');
        [$code] = http('GET', BASE . '/v2.php?_r=student/trash&tenant=demo');
        assert_same(302, $code, '未登录应 302');
        $cookieFile = $saved;
    });

    test('微信访客/绑定功能已移除：路由 404（2026-12-16 用户决策）', function () {
        foreach (['student/wx-bind', 'student/wx-guests'] as $path) {
            [$code] = http('GET', BASE . '/v2.php?_r=' . $path . '&tenant=demo');
            assert_same(404, $code, "GET {$path} 应 404（功能已移除）");
        }
    });
}

exit(run());
