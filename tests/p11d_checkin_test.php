<?php
/**
 * P11d 签到核销与作业教务批回归：服务层闭环 + HTTP 冒烟。
 *
 * 运行（先起测试服务器 8910）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/p11d_checkin_test.php
 *
 * 说明：服务层直连 Db::boot + activateTenant('demo')；测试数据 pt_ 前缀 + shutdown 自清；
 * 服务器未启动时 HTTP 段自动跳过。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\checkin\CheckinService as C;
use Plugin\mc\McService as M;
use Plugin\homework\HomeworkService as H;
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

$GLOBALS['__PT_USER_IDS'] = [];
$GLOBALS['__PT_TASK_IDS'] = [];
$GLOBALS['__PT_RECORD_IDS'] = [];
$GLOBALS['__PT_MC_IDS'] = [];

register_shutdown_function(function () use ($pdo): void {
    $uids = implode(',', $GLOBALS['__PT_USER_IDS'] ?: [0]);
    $tids = implode(',', $GLOBALS['__PT_TASK_IDS'] ?: [0]);
    $rids = implode(',', $GLOBALS['__PT_RECORD_IDS'] ?: [0]);
    $mids = implode(',', $GLOBALS['__PT_MC_IDS'] ?: [0]);
    if ($mids !== '0') {
        $pdo->exec("DELETE FROM mc_records WHERE task_id IN ({$mids})");
        $pdo->exec("DELETE FROM mc_members WHERE task_id IN ({$mids})");
        $pdo->exec("DELETE FROM mc_tasks WHERE id IN ({$mids})");
    }
    if ($rids !== '0') {
        $pdo->exec("DELETE FROM student_points WHERE reference_id IN ({$rids}) AND type IN ('checkin','manual_checkin')");
        $pdo->exec("DELETE FROM messages WHERE extra_data LIKE '%\"record_id\":{$rids}%'" );
        $pdo->exec("DELETE FROM checkin_records WHERE id IN ({$rids})");
    }
    if ($tids !== '0') {
        $pdo->exec("DELETE FROM checkin_tasks WHERE id IN ({$tids})");
    }
    if ($uids !== '0') {
        $pdo->exec("DELETE FROM student_points WHERE student_id IN ({$uids}) AND type IN ('checkin','manual_checkin')");
        $pdo->exec("DELETE FROM messages WHERE receiver_id IN ({$uids})");
        $pdo->exec("DELETE FROM users WHERE id IN ({$uids})");
    }
});

/** pt 用户工厂 */
function ptUser(int $role, string $name): array
{
    $username = 'pt_' . bin2hex(random_bytes(5));
    $phone = '139' . str_pad((string)mt_rand(10000000, 99999999), 8, '0');
    $id = Db::insert('users', [
        'username' => $username, 'password' => password_hash('pt_pass', PASSWORD_DEFAULT),
        'real_name' => $name, 'phone' => $phone, 'email' => 'pt_' . bin2hex(random_bytes(3)) . '@example.com',
        'role' => $role, 'status' => 1, 'tenant_id' => PT_TENANT,
        'total_lessons' => 0, 'used_lessons' => 0,
    ]);
    $GLOBALS['__PT_USER_IDS'][] = $id;
    return ['id' => $id, 'username' => $username, 'real_name' => $name];
}

/** pt 签到任务工厂 */
function ptTask(array $studentIds, string $start, string $end, array $rest = [], int $status = 1): array
{
    $id = Db::insert('checkin_tasks', [
        'title' => 'PT打卡任务', 'description' => 'PT', 'days' => 7,
        'start_date' => $start, 'end_date' => $end, 'creator_id' => 999,
        'status' => $status, 'tenant_id' => PT_TENANT, 'campus_id' => 0,
        'participant_students' => json_encode($studentIds), 'rest_dates' => json_encode($rest),
        'allow_makeup' => 1,
    ]);
    $GLOBALS['__PT_TASK_IDS'][] = $id;
    return ['id' => $id, 'start_date' => $start, 'end_date' => $end, 'status' => $status, 'rest_dates' => json_encode($rest), 'participant_students' => json_encode($studentIds)];
}

/** pt 打卡记录工厂 */
function ptRecord(int $taskId, int $studentId, string $date, int $rating = 0, int $score = 0, string $comment = ''): array
{
    $id = Db::insert('checkin_records', [
        'task_id' => $taskId, 'student_id' => $studentId, 'checkin_date' => $date,
        'content' => 'PT打卡', 'image_path' => '/pt/a.jpg', 'is_makeup' => 0,
        'rating' => $rating, 'score' => $score, 'comment' => $comment,
        'comment_by' => 999, 'comment_at' => null, 'tenant_id' => PT_TENANT, 'campus_id' => 0,
    ]);
    $GLOBALS['__PT_RECORD_IDS'][] = $id;
    return ['id' => $id, 'task_id' => $taskId, 'student_id' => $studentId, 'checkin_date' => $date];
}

/** pt mc 任务工厂 */
function ptMcTask(string $start, string $end, array $rest = []): array
{
    M::ensureTables();
    $id = Db::insert('mc_tasks', [
        'tenant_id' => PT_TENANT, 'campus_id' => 0, 'name' => 'PT人工核销',
        'start_date' => $start, 'end_date' => $end, 'rest_dates' => json_encode($rest),
        'day_score' => 1.0, 'remark' => 'PT', 'status' => 1, 'created_by' => 999,
        'notify_student' => 1,
    ]);
    $GLOBALS['__PT_MC_IDS'][] = $id;
    return ['id' => $id, 'start_date' => $start, 'end_date' => $end];
}

// ================= 服务层 =================

test('学生维度记录 + 缺卡矩阵 + 日期区间', function (): void {
    $stu = ptUser(1, 'PT签到甲');
    $task = ptTask([(int)$stu['id']], '2026-12-01', '2026-12-05', ['2026-12-03']);
    ptRecord((int)$task['id'], (int)$stu['id'], '2026-12-01', 3, 90, '好');
    ptRecord((int)$task['id'], (int)$stu['id'], '2026-12-05', 2, 80, '');
    $data = C::studentRecords((int)$task['id'], (int)$stu['id']);
    assert_same(2, count($data['rows']), '两条记录');
    assert_same(170, $data['total_score'], '评分累加 170');
    $dates = C::allDates($task, $data['rows']);
    assert_false(in_array('2026-12-03', $dates, true), '休息日不入矩阵');
    assert_true(in_array('2026-12-01', $dates, true), '有记录日期入矩阵');
    $missed = C::missedDates($task, $data['rows']);
    assert_true(in_array('2026-12-02', $missed, true), '区间内无记录日算缺卡');
});

test('点评副作用链：评级 clamp + 积分重插 + 站内信 + 已读', function (): void {
    $stu = ptUser(1, 'PT点评乙');
    $task = ptTask([(int)$stu['id']], '2026-12-01', '2026-12-05');
    $rec = ptRecord((int)$task['id'], (int)$stu['id'], '2026-12-01');
    // 预置一条学生打卡提醒消息
    Db::insert('messages', [
        'sender_id' => (int)$stu['id'], 'receiver_id' => (int)$stu['id'], 'title' => '学生打卡提醒',
        'content' => '提交', 'msg_type' => C::MSG_TYPE_CHECKIN, 'is_read' => 0,
        'created_at' => date('Y-m-d H:i:s'),
        'extra_data' => json_encode(['type' => 'checkin_submit', 'task_id' => (int)$task['id']], JSON_UNESCAPED_UNICODE),
        'tenant_id' => PT_TENANT,
    ]);
    assert_true(C::review((int)$rec['id'], 9, 999, '  很好 ', 999), '点评应成功');
    $after = C::findRecord((int)$rec['id']);
    assert_same(3, (int)$after['rating'], 'rating clamp 到 3');
    assert_same(100, (int)$after['score'], 'score clamp 到 100');
    assert_same('很好', $after['comment'], 'comment trim');
    $pts = (int)Db::scalar(
        'SELECT COUNT(*) FROM student_points WHERE student_id = ? AND type = ? AND reference_id = ? AND tenant_id = ?',
        [(int)$stu['id'], C::POINTS_TYPE, (int)$rec['id'], PT_TENANT]
    );
    assert_same(1, $pts, '积分重插一条');
    $msg = Db::first(
        'SELECT * FROM messages WHERE receiver_id = ? AND title = ? AND tenant_id = ? ORDER BY id DESC LIMIT 1',
        [(int)$stu['id'], '打卡点评', PT_TENANT]
    );
    $extra = json_decode((string)($msg['extra_data'] ?? ''), true);
    assert_same('checkin_review', $extra['type'] ?? '', '点评消息 extra.type');
    assert_same((int)$rec['id'], (int)($extra['record_id'] ?? 0), '点评消息 extra.record_id');
    $read = (int)Db::scalar(
        'SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND title = ? AND is_read = 1 AND tenant_id = ?',
        [(int)$stu['id'], '学生打卡提醒', PT_TENANT]
    );
    assert_true($read >= 1, '打卡提醒应置已读');
});

test('对账十字段：评级/点评/今日打卡聚合', function (): void {
    $stu = ptUser(1, 'PT对账丙');
    $today = date('Y-m-d');
    $task = ptTask([(int)$stu['id']], $today, $today);
    ptRecord((int)$task['id'], (int)$stu['id'], $today, 3, 90, '优秀');
    ptRecord((int)$task['id'], (int)$stu['id'], '2026-11-01', 2, 80, '');
    ptRecord((int)$task['id'], (int)$stu['id'], '2026-11-02', 0, 0, '');
    $rows = C::reconciliation((int)$task['id'], 0, $today);
    assert_same(1, count($rows), '一个学生一行');
    $row = $rows[0];
    assert_same(3, (int)$row['checkin_count'], '打卡数 3');
    assert_same(1, (int)$row['excellent_count'], '优秀 1');
    assert_same(1, (int)$row['good_count'], '良好 1');
    assert_same(1, (int)$row['replied_count'], '已点评 1');
    assert_same(2, (int)$row['rated_count'], '已评分 2');
    assert_same(1, (int)$row['unrated_count'], '未评分 1');
    assert_same(1, (int)$row['checked_today'], '今日打卡 1');
    assert_same(1, (int)$row['rated_today'], '今日已评 1');
});

test('基准日回溯 + 名单合并', function (): void {
    $today = date('Y-m-d');
    $stu = ptUser(1, 'PT基准丁');
    $task = ptTask([(int)$stu['id']], $today, $today, []);
    assert_same($today, C::statDate($task), '今日为基准日');
    $ended = ptTask([(int)$stu['id']], $today, $today, [], 0);
    assert_same(null, C::statDate($ended), '已结束任务无基准日');
    $roster = C::mergeRoster($task, []);
    assert_true(isset($roster[(int)$stu['id']]), '名单零值初始化应含参与学生');
});

test('打卡三分支：add/edit/delete + 多图 + 补卡', function (): void {
    $stu = ptUser(1, 'PT三分支戊');
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $task = ptTask([(int)$stu['id']], $yesterday, $today);
    $add = C::addRecord((int)$task['id'], (int)$stu['id'], $today, '内容', ['/pt/1.jpg', '/pt/2.jpg'], true);
    assert_true(isset($add['record_id']), 'add 成功');
    $rec = C::findRecord((int)$add['record_id']);
    assert_same('/pt/2.jpg', $rec['image_path2'], '第二张图落库');
    assert_same(0, (int)$rec['is_makeup'], '今日非补卡');
    $edit = C::editRecord((int)$add['record_id'], (int)$stu['id'], '改后', ['/pt/x.jpg']);
    assert_same([], $edit, 'edit 成功');
    assert_same('/pt/x.jpg', C::findRecord((int)$add['record_id'])['image_path'], 'edit 覆盖图片');
    ptRecord((int)$task['id'], (int)$stu['id'], $yesterday, 1, 5, '');
    $makeup = C::addRecord((int)$task['id'], (int)$stu['id'], $yesterday, '补', ['/pt/3.jpg'], true);
    assert_true(isset($makeup['errors']), '重复日期应拦截');
    assert_true(C::deleteRecord((int)$add['record_id'], (int)$stu['id']), 'delete 成功');
    assert_same(null, C::findRecord((int)$add['record_id']), '记录已删');
});

test('DF-007：allow_makeup=0 时学员补卡被拦（CheckinService 口径）', function (): void {
    $stu = ptUser(1, 'PT禁补卡庚');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $task = ptTask([(int)$stu['id']], $yesterday, date('Y-m-d'));
    Db::update('checkin_tasks', ['allow_makeup' => 0], 'id = ?', [(int)$task['id']]);
    $blocked = C::addRecord((int)$task['id'], (int)$stu['id'], $yesterday, '补', ['/pt/m.jpg'], true);
    assert_same(['该任务不允许补卡'], $blocked['errors'] ?? [], '关开关后昨日打卡应拦为补卡错误');
    Db::update('checkin_tasks', ['allow_makeup' => 1], 'id = ?', [(int)$task['id']]);
    $ok = C::addRecord((int)$task['id'], (int)$stu['id'], $yesterday, '补', ['/pt/m.jpg'], true);
    assert_true(isset($ok['record_id']), '开开关后补卡放行');
    assert_same(1, (int)(C::findRecord((int)$ok['record_id'])['is_makeup'] ?? 0), '补卡记录 is_makeup=1');
});

test('任务学生视图：进行中/历史分组 + 已读标记', function (): void {
    $stu = ptUser(1, 'PT学生视图己');
    $today = date('Y-m-d');
    $active = ptTask([(int)$stu['id']], $today, date('Y-m-d', strtotime('+3 days')));
    $old = ptTask([(int)$stu['id']], '2026-11-01', '2026-11-03');
    ptRecord((int)$old['id'], (int)$stu['id'], '2026-11-01');
    Db::insert('messages', [
        'sender_id' => 999, 'receiver_id' => (int)$stu['id'], 'title' => '打卡提醒',
        'content' => 'x', 'msg_type' => C::MSG_TYPE_CHECKIN, 'is_read' => 0,
        'created_at' => date('Y-m-d H:i:s'), 'tenant_id' => PT_TENANT,
    ]);
    $data = C::studentTasks((int)$stu['id']);
    assert_true(count(array_filter($data['active'], static fn($t) => (int)$t['id'] === (int)$active['id'])) === 1, '进行中分组');
    assert_true(count(array_filter($data['history'], static fn($t) => (int)$t['id'] === (int)$old['id'])) === 1, '历史分组');
    $read = (int)Db::scalar('SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND msg_type = ? AND is_read = 1', [(int)$stu['id'], C::MSG_TYPE_CHECKIN]);
    assert_true($read >= 1, '进入页面应置已读');
});

test('mc：任务保存 + 成员 + 统计口径', function (): void {
    M::ensureTables();
    $start = date('Y-m-d', strtotime('-4 days'));
    $end = date('Y-m-d', strtotime('+2 days'));
    $task = ptMcTask($start, $end, [date('Y-m-d', strtotime('-2 days'))]);
    $result = M::saveTask((int)$task['id'], [
        'name' => 'PT人工核销改', 'start_date' => $start, 'end_date' => $end,
        'day_score' => 2, 'remark' => '改', 'rest_dates' => [date('Y-m-d', strtotime('-2 days'))],
        'notify_student' => 1,
    ], 999);
    assert_same((int)$task['id'], (int)$result['task_id'], '保存任务成功');
    $stu = ptUser(1, 'PT核销成员');
    M::saveMembers((int)$task['id'], [(int)$stu['id']]);
    assert_same(1, count(M::members((int)$task['id'])), '成员落库一条');
    $saved = M::task((int)$task['id']);
    assert_same(2.0, (float)$saved['day_score'], 'day_score 2');
    assert_same(6, M::requiredDays($saved), '7 天区间减 1 休息日 = 6');
    $stats = M::memberStats($saved, (int)M::members((int)$task['id'])[0]['id']);
    assert_same(0, $stats['days'], '初始无记录');
    assert_same(4, $stats['miss'], '应打卡 4 天（截至今天，减休息日）');
});

test('mc_ajax：save_record 契约逐字 + 积分/消息', function (): void {
    $task = ptMcTask(date('Y-m-d', strtotime('-2 days')), date('Y-m-d'));
    $stu = ptUser(1, 'PT记分学员');
    M::saveMembers((int)$task['id'], [(int)$stu['id']]);
    $member = M::members((int)$task['id'])[0];
    $today = date('Y-m-d');
    $res = M::ajax('save_record', (int)$task['id'], [
        'member_id' => (int)$member['id'], 'date' => $today, 'score' => 3, 'makeup' => 0,
    ], 999);
    assert_true($res['success'], 'save_record 成功');
    assert_same($today, $res['record']['record_date'], '响应 record_date');
    assert_same(3, $res['record']['score'], '响应 score');
    assert_same(0, $res['record']['is_makeup'], '响应 is_makeup');
    $pts = (int)Db::scalar(
        'SELECT points FROM student_points WHERE student_id = ? AND type = ? AND reference_id IN (SELECT id FROM mc_records WHERE member_id = ? AND record_date = ?)',
        [(int)$stu['id'], M::POINTS_TYPE, (int)$member['id'], $today]
    );
    assert_same(3, $pts, '积分同步 3');
    $msg = Db::first(
        'SELECT title FROM messages WHERE receiver_id = ? AND title = ? AND tenant_id = ? ORDER BY id DESC LIMIT 1',
        [(int)$stu['id'], '打卡辅助记分', PT_TENANT]
    );
    assert_true($msg !== null, '通知消息已发');
    // 拦截文案逐字
    assert_same('分值不正确', M::ajax('save_record', (int)$task['id'], ['member_id' => 1, 'date' => $today, 'score' => 1000], 999)['message'], '超分值拦截');
    assert_same('日期不正确', M::ajax('save_record', (int)$task['id'], ['member_id' => 1, 'date' => 'bad', 'score' => 1], 999)['message'], '日期格式拦截');
    assert_same('不能记录未来日期', M::ajax('save_record', (int)$task['id'], ['member_id' => 1, 'date' => date('Y-m-d', strtotime('+1 day')), 'score' => 1], 999)['message'], '未来日期拦截');
    assert_same('成员不存在', M::ajax('save_record', (int)$task['id'], ['member_id' => 999999, 'date' => $today, 'score' => 1], 999)['message'], '成员不存在拦截');
});

test('mc_ajax：clear_record / toggle_notify / end_task / 未知操作', function (): void {
    $task = ptMcTask(date('Y-m-d'), date('Y-m-d'));
    $stu = ptUser(1, 'PT清分学员');
    M::saveMembers((int)$task['id'], [(int)$stu['id']]);
    $member = M::members((int)$task['id'])[0];
    $today = date('Y-m-d');
    M::ajax('save_record', (int)$task['id'], ['member_id' => (int)$member['id'], 'date' => $today, 'score' => 2], 999);
    $cleared = M::ajax('clear_record', (int)$task['id'], ['member_id' => (int)$member['id'], 'date' => $today], 999);
    assert_true($cleared['success'], 'clear_record 成功');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM mc_records WHERE member_id = ? AND record_date = ?', [(int)$member['id'], $today]), '记录已清');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM student_points WHERE student_id = ? AND type = ?', [(int)$stu['id'], M::POINTS_TYPE]), '积分已清');
    $toggle = M::ajax('toggle_notify', (int)$task['id'], ['notify' => 0], 999);
    assert_same(0, $toggle['notify'], '关闭通知');
    assert_same(0, (int)M::task((int)$task['id'])['notify_student'], 'notify_student 落库');
    $ended = M::ajax('end_task', (int)$task['id'], [], 999);
    assert_true($ended['success'], 'end_task 成功');
    assert_same(2, (int)M::task((int)$task['id'])['status'], 'mc 结束状态 2（D3 保持旧值）');
    assert_same('未知操作', M::ajax('bad_act', (int)$task['id'], [], 999)['message'], '兜底文案');
    assert_same('任务不存在', M::ajax('save_record', 999999, [], 999)['message'], '任务不存在文案');
});

test('homework：状态别名 + 统计卡 + 级联删除', function (): void {
    assert_same(0, H::normalizeStatus('pending'), 'pending → 0');
    assert_same(1, H::normalizeStatus('reviewed'), 'reviewed → 1');
    assert_same(null, H::normalizeStatus('bad'), '未知状态 → null');
    $stu = ptUser(1, 'PT作业学员');
    $courseId = (int)Db::insert('courses', [
        'name' => 'PT作业课', 'teacher_id' => 999, 'status' => 1,
        'tenant_id' => PT_TENANT, 'price' => 0,
    ]);
    $sid = (int)Db::insert('homework_submissions', [
        'student_id' => (int)$stu['id'], 'course_id' => $courseId, 'content' => 'PT作业',
        'status' => 0, 'submitted_at' => date('Y-m-d H:i:s'), 'tenant_id' => PT_TENANT,
    ]);
    Db::insert('homework_reviews', [
        'submission_id' => $sid, 'reviewer_id' => 999, 'message_type' => 1,
        'content' => 'PT点评', 'tenant_id' => PT_TENANT,
    ]);
    Db::insert('student_points', [
        'student_id' => (int)$stu['id'], 'points' => 5, 'type' => 'homework',
        'reference_id' => $sid, 'description' => 'PT', 'tenant_id' => PT_TENANT,
    ]);
    $stats = H::stats($courseId, 0);
    assert_same(1, $stats['total'], '统计总数');
    assert_same(1, $stats['pending'], '待点评 1');
    assert_true(H::deleteSubmission($sid, 0), '管理员级联删除成功');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM homework_reviews WHERE submission_id = ?', [$sid]), '点评已删');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM student_points WHERE reference_id = ? AND type = ?', [$sid, 'homework']), '积分已删');
    Db::execute("DELETE FROM courses WHERE id = ?", [$courseId]);
});

test('ACTION_MAP：P11d 十项入口不再回落旧站', function (): void {
    $map = [
        'checkin_student_records', 'checkin_task_list', 'checkin_task_add', 'checkin_task_detail',
        'checkin_record', 'homework_manage', 'homework_grade', 'mc_list', 'mc_edit', 'mc_view',
    ];
    foreach ($map as $action) {
        $url = \Plugin\portal\PortalPlugin::menuUrl('index.php?action=' . $action);
        assert_false(str_contains($url, 'index.php'), "{$action} 不应回落旧站：{$url}");
        assert_true(str_contains(urldecode($url), '_r='), "{$action} 应指向新路由：{$url}");
    }
});

// ================= HTTP 段 =================

$cookieFile = tempnam(sys_get_temp_dir(), 'p11d');
function http(string $method, string $url, array $post = []): array
{
    global $cookieFile;
    $ch = curl_init($url);
    $headers = [];
    $opts = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookieFile, CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($post) {
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $opts);
    // DF-008：需断言 302 Location，捕获响应头
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) use (&$headers): int {
        $headers[] = trim($line);
        return strlen($line);
    });
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body, $headers];
}

function loginAs(string $username): string
{
    [, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1] ?? '', 'username' => $username, 'password' => 'pt_pass',
    ]);
    return $m[1] ?? '';
}

$alive = @fsockopen('127.0.0.1', 8910, $errno, $errstr, 1) !== false;

test('HTTP：P11d 页面 GET 200 + 统一导航', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT网管');
    loginAs($admin['username']);
    $pages = ['checkin', 'checkin/create', 'checkin/mine', 'checkin/task-student', 'homework', 'homework/mine', 'mc', 'mc/edit'];
    foreach ($pages as $p) {
        [$code, $body] = http('GET', BASE . '/v2.php?_r=' . $p . '&tenant=demo');
        assert_same(200, $code, "{$p} 应 200");
        // R3-0 qa：title 改为「页名 - {siteName}」后不再含「销课云」品牌串，统一导航断言改走底栏 class
        assert_true(str_contains($body, 'xk-footer-nav') || str_contains($body, '功能未开通'), "{$p} 应有统一导航或功能提示");
    }
});

test('HTTP：mc 四 act AJAX 闭环', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT网管AJAX');
    $csrf = loginAs($admin['username']);
    $task = ptMcTask(date('Y-m-d'), date('Y-m-d'));
    $stu = ptUser(1, 'PT网管学员');
    M::saveMembers((int)$task['id'], [(int)$stu['id']]);
    $member = M::members((int)$task['id'])[0];
    [$code, $body] = http('POST', BASE . '/v2.php?_r=mc/ajax&tenant=demo', [
        '_csrf' => $csrf, 'act' => 'save_record', 'task_id' => (int)$task['id'],
        'member_id' => (int)$member['id'], 'date' => date('Y-m-d'), 'score' => 4,
    ]);
    assert_same(200, $code, 'ajax 应 200');
    $data = json_decode($body, true);
    assert_true($data['success'] ?? false, 'ajax save_record 成功：' . $body);
    assert_same(4, (int)($data['record']['score'] ?? 0), '响应 score 4');
    [$code, $body] = http('POST', BASE . '/v2.php?_r=mc/ajax&tenant=demo', [
        '_csrf' => $csrf, 'act' => 'clear_record', 'task_id' => (int)$task['id'],
        'member_id' => (int)$member['id'], 'date' => date('Y-m-d'),
    ]);
    assert_true((json_decode($body, true)['success'] ?? false), 'ajax clear_record 成功');
});

test('HTTP：CSRF 拦截无 token 的 POST', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT网管CSRF');
    loginAs($admin['username']);
    [$code, $body] = http('POST', BASE . '/v2.php?_r=mc/ajax&tenant=demo', ['act' => 'toggle_notify', 'task_id' => 1]);
    assert_true($code === 403 || str_contains($body, '安全校验'), '无 CSRF 应 403');
});

test('HTTP：DF-007 补卡开关 toggle-makeup 闭环 + 列表开关列', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT补卡网管');
    $csrf = loginAs($admin['username']);
    $stu = ptUser(1, 'PT补卡学员');
    $task = ptTask([(int)$stu['id']], date('Y-m-d'), date('Y-m-d', strtotime('+2 days')));
    // 列表页应含「允许学员补卡」开关列（旧 checkin_task_list.php:152-165 对齐）
    [$code, $body] = http('GET', BASE . '/v2.php?_r=checkin&tenant=demo');
    assert_same(200, $code, 'checkin 列表应 200');
    assert_true(str_contains($body, '允许学员补卡'), '列表应含补卡开关');
    assert_true(str_contains(urldecode($body), 'toggle-makeup/' . $task['id']), '开关表单应指向 toggle-makeup 端点');
    // 关闭（POST+CSRF，旧 :14-23 守卫：管理员或创建者）
    [$code] = http('POST', BASE . '/v2.php?_r=checkin/toggle-makeup/' . $task['id'] . '&tenant=demo', [
        '_csrf' => $csrf, 'allow_makeup' => 0,
    ]);
    assert_same(302, $code, 'toggle 应 302 回列表');
    assert_same(0, (int)Db::scalar('SELECT allow_makeup FROM checkin_tasks WHERE id = ?', [(int)$task['id']]), 'allow_makeup 落库 0');
    // flash 提示与开关状态回显（旧 :20 文案）
    [, $body] = http('GET', BASE . '/v2.php?_r=checkin&tenant=demo');
    assert_true(str_contains($body, '已禁止学员补卡，学员端不再显示补卡入口'), '关闭后应提示禁止补卡');
    // 重新打开
    [$code] = http('POST', BASE . '/v2.php?_r=checkin/toggle-makeup/' . $task['id'] . '&tenant=demo', [
        '_csrf' => $csrf, 'allow_makeup' => 1,
    ]);
    assert_same(302, $code, 'toggle 回开应 302');
    assert_same(1, (int)Db::scalar('SELECT allow_makeup FROM checkin_tasks WHERE id = ?', [(int)$task['id']]), 'allow_makeup 落库 1');
    [, $body] = http('GET', BASE . '/v2.php?_r=checkin&tenant=demo');
    assert_true(str_contains($body, '已允许学员补卡'), '回开后应提示允许补卡');
});

test('HTTP：DF-008 student-records 无匹配任务/学生 302 回列表/详情', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT记录网管');
    loginAs($admin['username']);
    // 无匹配任务：302 回 checkin 列表（旧 checkin_student_records.php:20-23）
    [$code, $body, $headers] = http('GET', BASE . '/v2.php?_r=checkin/student-records/99999999&task_id=99999999&tenant=demo');
    assert_same(302, $code, '无匹配任务应 302 而非 404');
    $loc = '';
    foreach ($headers as $h) {
        if (stripos($h, 'Location:') === 0) {
            $loc = trim(substr($h, 9));
        }
    }
    assert_true(str_contains(urldecode($loc), '_r=checkin&') || preg_match('#_r=checkin$#', urldecode($loc)), "应回 checkin 列表：{$loc}");
    assert_false(str_contains(urldecode($loc), 'student-records'), '不应停留 student-records');
    // 任务存在但学生不存在：302 回任务详情（旧 :30-33）
    $stu = ptUser(1, 'PT记录学员');
    $task = ptTask([(int)$stu['id']], date('Y-m-d'), date('Y-m-d', strtotime('+1 day')));
    [$code, $body, $headers] = http('GET', BASE . '/v2.php?_r=checkin/student-records/99999999&task_id=' . $task['id'] . '&tenant=demo');
    assert_same(302, $code, '学生不存在应 302');
    $loc = '';
    foreach ($headers as $h) {
        if (stripos($h, 'Location:') === 0) {
            $loc = trim(substr($h, 9));
        }
    }
    assert_true(str_contains(urldecode($loc), '_r=checkin/detail/' . $task['id']), "应回任务详情：{$loc}");
});

run();
