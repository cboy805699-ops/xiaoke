<?php
/**
 * P11h 运营报表回归（2026-12-16 运营总监评估 Top3）：
 *   P0-1 经营日报 daily()/lastDays()、P0-2 续费预警 RenewAlertService、P0-3 预收负债 prepaidLiability()。
 *
 * 运行（先起测试服务器 8910）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/p11h_ops_test.php
 *
 * 口径说明：
 *   - 服务层直连 Db::boot + activateTenant('demo')（同 p11b/p11c/p11f/p11g 惯例）；
 *   - 测试数据前缀 pt_ops_，shutdown 统一清理；日指标用「种子前后差值」断言，
 *     隔离 demo 库同日既有数据，不动真实数据；
 *   - 余额/负债全部走 course_records 重放（充2加/消1减/退3减）。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\system\OpsReportService as O;
use Plugin\student\RenewAlertService as RA;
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
$GLOBALS['__PT_COURSE_IDS'] = [];
$GLOBALS['__PT_RECORD_IDS'] = [];
$GLOBALS['__PT_LEAD_SOURCE_IDS'] = [];
$GLOBALS['__PT_TEACHER_COST_IDS'] = [];

// HTTP 冒烟专用管理员（demo 租户，shutdown 清理）
$ptAdminId = (int)Db::insert('users', [
    'username' => 'pt_h_admin_' . getmypid(), 'password' => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
    'real_name' => 'PT运营管理员', 'role' => 3, 'status' => 1, 'tenant_id' => PT_TENANT,
    'total_lessons' => 0, 'used_lessons' => 0,
]);
$GLOBALS['__PT_USER_IDS'][] = $ptAdminId;
$GLOBALS['__PT_ADMIN_USER'] = 'pt_h_admin_' . getmypid();

register_shutdown_function(function (): void {
    $uids = implode(',', array_map('intval', $GLOBALS['__PT_USER_IDS']) ?: [0]);
    $cids = implode(',', array_map('intval', $GLOBALS['__PT_COURSE_IDS']) ?: [0]);
    $lsids = implode(',', array_map('intval', $GLOBALS['__PT_LEAD_SOURCE_IDS']) ?: [0]);
    $tcids = implode(',', array_map('intval', $GLOBALS['__PT_TEACHER_COST_IDS']) ?: [0]);
    Db::execute("DELETE FROM course_records WHERE student_id IN ({$uids}) OR course_id IN ({$cids})");
    Db::execute("DELETE FROM student_courses WHERE student_id IN ({$uids}) OR course_id IN ({$cids})");
    Db::execute("DELETE FROM teacher_costs WHERE id IN ({$tcids}) OR teacher_id IN ({$uids})");
    Db::execute("DELETE FROM lead_sources WHERE id IN ({$lsids})");
    Db::execute("DELETE FROM system_settings WHERE setting_key IN ('renew_alert_balance', 'renew_alert_weeks', 'teacher_cost_cycle_day') AND tenant_id = " . PT_TENANT);
    Db::execute("DELETE FROM courses WHERE id IN ({$cids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
});

function ptStudentRow(array $extra = []): array
{
    static $seq = 0;
    $seq++;
    $row = array_merge([
        'username'      => 'pt_ops_s' . $seq . '_' . getmypid(),
        'password'      => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
        'real_name'     => 'PT运营学员' . $seq,
        'role'          => 1,
        'status'        => 1,
        'tenant_id'     => PT_TENANT,
        'total_lessons' => 0,
        'used_lessons'  => 0,
        'created_at'    => date('Y-m-d H:i:s'),
    ], $extra);
    $id = (int)Db::insert('users', $row);
    $GLOBALS['__PT_USER_IDS'][] = $id;
    $row['id'] = $id;
    return $row;
}

function ptCourseRow(array $extra = []): array
{
    static $seq = 0;
    $seq++;
    $row = array_merge([
        'name'      => 'PT运营课' . $seq . '_' . getmypid(),
        'price'     => 100.00,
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

/** 消课/充值/退费记录种子（record_type: 2充 1消 3退） */
function ptRecord(int $type, int $studentId, int $courseId, float $hours, float $amount, array $extra = []): int
{
    $row = array_merge([
        'record_type' => $type,
        'student_id'  => $studentId,
        'course_id'   => $courseId,
        'teacher_id'  => 0,
        'hours'       => $hours,
        'amount'      => $amount,
        'material_fee' => 0,
        'remark'      => '',
        'tenant_id'   => PT_TENANT,
        'created_at'  => date('Y-m-d 12:00:00'),
    ], $extra);
    return (int)Db::insert('course_records', $row);
}

// ================= P0-1 经营日报 =================

test('经营日报：种子前后差值口径（新增/消课/实收/退款/续费）', function (): void {
    $today = date('Y-m-d');
    $before = O::daily($today);

    $stu = ptStudentRow(); // 今日新增学生
    $stu2 = ptStudentRow(['created_at' => date('Y-m-d H:i:s', strtotime('-100 day'))]); // 老生（报课100天前）
    $course = ptCourseRow();
    // 老生 100 天前的报课（构成续费口径）
    Db::insert('student_courses', [
        'student_id' => $stu2['id'], 'course_id' => $course['id'], 'teacher_id' => 0,
        'class_time' => '', 'tenant_id' => PT_TENANT,
        'created_at' => date('Y-m-d H:i:s', strtotime('-100 day')),
    ]);
    // 今日：老生充值 800（续费）、新生充值 200（非续费）、消课 3 节、退款 50
    ptRecord(2, $stu2['id'], $course['id'], 8, 800);
    ptRecord(2, $stu['id'], $course['id'], 2, 200);
    ptRecord(1, $stu2['id'], $course['id'], 3, 0);
    ptRecord(3, $stu['id'], $course['id'], 1, 50);
    // 同日一条「取消赠课」消课：不计入消课口径
    ptRecord(1, $stu2['id'], $course['id'], 5, 0, ['remark' => '取消赠课 #999']);

    $after = O::daily($today);
    assert_same(1, $after['new_students'] - $before['new_students'], '新增学生差值=1（wx_访客/老生不计）');
    assert_same(3.0, $after['lessons'] - $before['lessons'], '消课节数差值=3（取消赠课排除）');
    assert_same(1000.0, $after['recharge'] - $before['recharge'], '实收差值=1000');
    assert_same(50.0, $after['refund'] - $before['refund'], '退款差值=50');
    assert_same(950.0, $after['net_cash'] - $before['net_cash'], '净现金流差值=1000−50−0佣金');
    assert_same(1, $after['renew_count'] - $before['renew_count'], '续费笔数差值=1（仅90天前已报课的老生）');
    assert_true($after['lesson_count'] - $before['lesson_count'] >= 1, '消课笔数非零');
});

test('经营日报：环比结构与近7日序列', function (): void {
    $t = O::dailyWithTrend(date('Y-m-d'));
    assert_true(isset($t['cur'], $t['prev'], $t['trend']), 'dailyWithTrend 三段结构');
    foreach (['new_students', 'lessons', 'recharge', 'refund', 'net_cash'] as $k) {
        assert_true(isset($t['trend'][$k]['prev'], $t['trend'][$k]['diff']), "环比含 {$k}");
        assert_same(
            round((float)$t['cur'][$k] - (float)$t['trend'][$k]['prev'], 2),
            round((float)$t['trend'][$k]['diff'], 2),
            "环比差值 = 今日 − 昨日（{$k}）"
        );
    }
    $week = O::lastDays(date('Y-m-d'), 7);
    assert_same(7, count($week), '近7日序列 7 行');
    assert_same(date('Y-m-d'), $week[6]['date'], '最后一行为今天');
    foreach ($week as $d) {
        assert_same(
            round((float)$d['recharge'] - (float)$d['refund'] - (float)$d['commission'], 2),
            round((float)$d['net_cash'], 2),
            '逐日净现金流口径一致'
        );
    }
});

// ================= P0-2 续费预警 =================

test('续费预警：低余额（重放口径）与快耗尽（周均）双口径', function (): void {
    $course = ptCourseRow();
    // A：余额 2 ≤5 → 低余额；无近28天消课 → weeks_left=null、est_date 空
    $a = ptStudentRow();
    ptRecord(2, $a['id'], $course['id'], 2, 200);
    // B：充 18 消 12（近28天）→ 余额 6（>5 不触发低余额）、周均 3 → 剩 2 周 ≤2 → 纯快耗尽
    $b = ptStudentRow();
    ptRecord(2, $b['id'], $course['id'], 18, 1800);
    ptRecord(1, $b['id'], $course['id'], 12, 0, ['created_at' => date('Y-m-d 10:00:00', strtotime('-7 day'))]);
    // C：充 50 消 5 → 余额 45 且周均 1.25 → 剩 36 周 → 不预警
    $c = ptStudentRow();
    ptRecord(2, $c['id'], $course['id'], 50, 5000);
    ptRecord(1, $c['id'], $course['id'], 5, 0, ['created_at' => date('Y-m-d 10:00:00', strtotime('-7 day'))]);
    // D：充 6 退 6 → 余额 0 → 已耗尽
    $d = ptStudentRow();
    ptRecord(2, $d['id'], $course['id'], 6, 600);
    ptRecord(3, $d['id'], $course['id'], 6, 600);

    $rows = RA::alerts(5.0, 2.0)['rows'];
    $byStu = [];
    foreach ($rows as $r) {
        $byStu[(int)$r['student_id']] = $r;
    }
    assert_true(isset($byStu[$a['id']]), '低余额学员应预警');
    assert_same('低余额', $byStu[$a['id']]['reason'], '无消课时仅低余额口径');
    assert_true($byStu[$a['id']]['weeks_left'] === null, '周均为 0 时 weeks_left 置 null');
    assert_true(isset($byStu[$b['id']]), '快耗尽学员应预警');
    assert_same('快耗尽', $byStu[$b['id']]['reason'], '余额6/周均3 → 纯快耗尽');
    assert_same(6.0, (float)$byStu[$b['id']]['balance'], '余额重放=充18−消12');
    assert_true($byStu[$b['id']]['est_date'] !== '', '快耗尽应有预计耗尽日');
    assert_false(isset($byStu[$c['id']]), '余额充足且耗尽慢的学员不应预警');
    assert_true(isset($byStu[$d['id']]), '余额 0 应进名单');
    assert_same('已耗尽', $byStu[$d['id']]['reason'], '余额 0 标记已耗尽');
    // 排序：已耗尽在最前
    assert_true($rows[0]['depleted'] === true, '已耗尽排最前');
});

// ================= P0-3 预收负债 =================

test('预收负债：加权单价法与本月消耗（前后差值）', function (): void {
    $before = O::prepaidLiability();
    $course = ptCourseRow(['price' => 999.0]); // 无充值回退价，但本例有充值不会用到
    $stu = ptStudentRow();
    // 充 10 节 1000 元 → 加权单价 100；本月消 3 节 → 剩 7 节，负债 700，本月消耗 300
    ptRecord(2, $stu['id'], $course['id'], 10, 1000);
    ptRecord(1, $stu['id'], $course['id'], 3, 0, ['created_at' => date('Y-m-d 09:00:00')]);

    $after = O::prepaidLiability();
    $dHours = round($after['total_hours'] - $before['total_hours'], 2);
    $dAmount = round($after['total_amount'] - $before['total_amount'], 2);
    $dMonth = round($after['month_consume'] - $before['month_consume'], 2);
    assert_same(7.0, $dHours, '剩余课时差值=充10−消3');
    assert_same(700.0, $dAmount, '负债金额差值=7×加权单价100');
    assert_same(300.0, $dMonth, '本月负债消耗差值=3×100');
    // 明细行存在且课程归位
    $hit = null;
    foreach ($after['items'] as $it) {
        if ((int)$it['course_id'] === (int)$course['id']) {
            $hit = $it;
        }
    }
    assert_true($hit !== null, '负债明细含种子课程');
    assert_same(100.0, (float)$hit['unit_price'], '加权单价=Σ充值额÷Σ充值课时');
    assert_same('PT运营课', mb_substr((string)$hit['course_name'], 0, 5), '明细课程名正确');
});

// ================= P1 学员活跃分层 =================

test('学员活跃分层：分层计数差值与从未上课口径（2026-12-17）', function (): void {
    $before = O::churnLayers();
    $course = ptCourseRow();
    // 五名学员：分别落活跃/轻度沉睡/沉睡/已流失/从未上课
    $sActive = ptStudentRow();
    $sSoft   = ptStudentRow();
    $sSleep  = ptStudentRow();
    $sLost   = ptStudentRow();
    $sNever  = ptStudentRow();
    foreach ([
        [$sActive['id'], '-3 day'],
        [$sSoft['id'],   '-20 day'],
        [$sSleep['id'],  '-50 day'],
        [$sLost['id'],   '-120 day'],
    ] as [$sid, $off]) {
        Db::insert('student_courses', [
            'student_id' => $sid, 'course_id' => $course['id'], 'teacher_id' => 0,
            'class_time' => '', 'tenant_id' => PT_TENANT,
            'created_at' => date('Y-m-d H:i:s', strtotime($off . ' -10 day')),
        ]);
        ptRecord(1, $sid, $course['id'], 1, 0, ['created_at' => date('Y-m-d 10:00:00', strtotime($off))]);
    }
    // 从未上课：只有 45 天前的报名，无任何消课记录
    Db::insert('student_courses', [
        'student_id' => $sNever['id'], 'course_id' => $course['id'], 'teacher_id' => 0,
        'class_time' => '', 'tenant_id' => PT_TENANT,
        'created_at' => date('Y-m-d H:i:s', strtotime('-45 day')),
    ]);

    $after = O::churnLayers();
    $byKey = [];
    foreach ($after['layers'] as $l) {
        $byKey[$l['key']] = $l;
    }
    $beforeByKey = [];
    foreach ($before['layers'] as $l) {
        $beforeByKey[$l['key']] = $l;
    }
    assert_same(1, $byKey['active']['count'] - $beforeByKey['active']['count'], '活跃层 +1（3 天前消课）');
    assert_same(1, $byKey['soft']['count'] - $beforeByKey['soft']['count'], '轻度沉睡 +1（20 天）');
    assert_same(1, $byKey['sleep']['count'] - $beforeByKey['sleep']['count'], '沉睡 +1（50 天）');
    assert_same(0, $byKey['risk']['count'] - $beforeByKey['risk']['count'], '高危层不变（未种 61~90 天样本）');
    assert_same(1, $byKey['lost']['count'] - $beforeByKey['lost']['count'], '已流失 +1（120 天）');
    assert_same(1, $after['never'] - $before['never'], '从未上课 +1（仅报名无消课）');
    assert_same(5, $after['total'] - $before['total'], '总学员 +5');
    // 结构契约：五层齐全、idle_days 映射正确（点击跳转用）
    assert_same(5, count($after['layers']), '固定五层');
    $daysMap = [];
    foreach ($after['layers'] as $l) {
        $daysMap[$l['key']] = $l['idle_days'];
    }
    assert_same(['active' => null, 'soft' => 8, 'sleep' => 31, 'risk' => 61, 'lost' => 91], $daysMap, 'idle_days 映射（跳久未上课名单）');
});

// ================= P1 老师课耗人效 =================

test('老师课耗人效：月度报表差值、成本登记 upsert 与人效率（2026-12-17）', function (): void {
    $T = \Plugin\system\TeacherEfficiencyService::class;
    $m = date('Y-m');
    $before = $T::report($m);

    // 种子：老师（role=2）+ 课程（价 100，挂该老师）+ 学员报课 + 当月消课 4 节
    $teacherId = (int)Db::insert('users', [
        'username' => 'pt_ops_t' . getmypid(), 'password' => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
        'real_name' => 'PT人效老师', 'role' => 2, 'status' => 1, 'tenant_id' => PT_TENANT,
    ]);
    $GLOBALS['__PT_USER_IDS'][] = $teacherId;
    $course = ptCourseRow(['teacher_id' => $teacherId, 'price' => 100.0]);
    $stu = ptStudentRow();
    Db::insert('student_courses', [
        'student_id' => $stu['id'], 'course_id' => $course['id'], 'teacher_id' => $teacherId,
        'class_time' => '', 'tenant_id' => PT_TENANT,
    ]);
    ptRecord(1, $stu['id'], $course['id'], 4, 0, ['teacher_id' => $teacherId]);

    $after = $T::report($m);
    $row = null;
    foreach ($after['rows'] as $r) {
        if ((int)$r['teacher_id'] === $teacherId) {
            $row = $r;
        }
    }
    $beforeRow = null;
    foreach ($before['rows'] as $r) {
        if ((int)$r['teacher_id'] === $teacherId) {
            $beforeRow = $r;
        }
    }
    assert_true($row !== null, '启用老师应出现在报表（未登记成本也列出）');
    $dL = round((float)$row['lessons'] - (float)($beforeRow['lessons'] ?? 0), 2);
    $dA = round((float)$row['amount'] - (float)($beforeRow['amount'] ?? 0), 2);
    assert_same(4.0, $dL, '消课节数差值=4');
    assert_same(400.0, $dA, '课耗金额差值=4×价目价100');
    assert_true($row['ratio'] === null, '成本未登记时人效为 null');

    // 成本登记：400 ÷ 500 = 0.8
    assert_same('', $T::saveCost($teacherId, $m, 500.0, 'pt测试成本'));
    $GLOBALS['__PT_TEACHER_COST_IDS'][] = (int)Db::scalar(
        'SELECT id FROM teacher_costs WHERE tenant_id = ? AND teacher_id = ? AND month = ?',
        [PT_TENANT, $teacherId, $m]
    );
    $after2 = $T::report($m);
    foreach ($after2['rows'] as $r) {
        if ((int)$r['teacher_id'] === $teacherId) {
            $row2 = $r;
        }
    }
    assert_same(500.0, round((float)$row2['cost'], 2), '成本登记 500');
    assert_same(0.8, (float)$row2['ratio'], '人效 = 400÷500 = 0.8');

    // upsert 覆盖：400 ÷ 200 = 2.0；无效参数报错
    assert_same('', $T::saveCost($teacherId, $m, 200.0));
    $after3 = $T::report($m);
    foreach ($after3['rows'] as $r) {
        if ((int)$r['teacher_id'] === $teacherId) {
            $row3 = $r;
        }
    }
    assert_same(2.0, (float)$row3['ratio'], '成本覆盖后 400÷200=2.0');
    assert_true($T::saveCost(0, $m, 100.0) !== '', '未选老师应报错');
    assert_true($T::saveCost($teacherId, 'bad', 100.0) !== '', '月份非法应报错');
    assert_true($T::saveCost($teacherId, $m, -1.0) !== '', '成本为负应报错');

    // 撤销成本（2026-12-17 校长问「操作失误怎么回退」）：删行 → 报表回未登记口径
    assert_true($T::deleteCost($teacherId, $m), '已登记成本应可撤销');
    $after4 = $T::report($m);
    $row4 = null;
    foreach ($after4['rows'] as $r) {
        if ((int)$r['teacher_id'] === $teacherId) {
            $row4 = $r;
        }
    }
    assert_same(0.0, round((float)$row4['cost'], 2), '撤销后成本归 0');
    assert_true($row4['ratio'] === null, '撤销后人效回 null（未登记口径）');
    assert_false($T::deleteCost($teacherId, $m), '重复撤销应返回 false');
    assert_true($T::deleteCost(0, $m) === false && $T::deleteCost($teacherId, 'bad') === false, '非法参数撤销直接 false');
});

// ================= P1 招生漏斗 =================

test('招生漏斗：来源字典管理与三段漏斗差值（2026-12-17）', function (): void {
    $L = \Plugin\system\LeadService::class;
    // 来源管理：新增/重名/改名/删除
    assert_same('', $L::saveSource('PT来源漏斗'));
    $sid = (int)Db::scalar("SELECT id FROM lead_sources WHERE tenant_id = ? AND name = 'PT来源漏斗'", [PT_TENANT]);
    assert_true($sid > 0, '来源新增成功');
    $GLOBALS['__PT_LEAD_SOURCE_IDS'][] = $sid;
    assert_same('来源名称已存在', $L::saveSource('PT来源漏斗'));
    assert_true($L::saveSource('', $sid) !== '', '空名应报错');
    assert_same('', $L::saveSource('PT来源漏斗B', $sid), '改名成功');
    // 预置种子存在（首次访问触发 seedIfEmpty）
    $names = array_column($L::sources(), 'name');
    assert_true(in_array('地推', $names, true) && in_array('转介绍', $names, true), '预置来源已种子化');

    $course = ptCourseRow(['price' => 100.0]);
    // 基线快照：必须在种学员之前取，否则差值恒 0
    $before = $L::funnel('');
    // 来源学员：登记 + 报课 + 消课（全链路）
    $s1 = ptStudentRow(['source_id' => $sid]);
    Db::insert('student_courses', [
        'student_id' => $s1['id'], 'course_id' => $course['id'], 'teacher_id' => 0,
        'class_time' => '', 'tenant_id' => PT_TENANT,
    ]);
    ptRecord(1, $s1['id'], $course['id'], 1, 0);
    // 来源学员：仅登记
    $s2 = ptStudentRow(['source_id' => $sid]);
    // 未登记来源学员：登记 + 报课（source_id=0 走 id=0 行）
    $s0 = ptStudentRow();
    Db::insert('student_courses', [
        'student_id' => $s0['id'], 'course_id' => $course['id'], 'teacher_id' => 0,
        'class_time' => '', 'tenant_id' => PT_TENANT,
    ]);

    $after = $L::funnel('');
    $row = null;
    $row0 = null;
    $beforeRow = null;
    $beforeRow0 = null;
    foreach ($after['rows'] as $r) {
        if ((int)$r['id'] === $sid) {
            $row = $r;
        }
        if ((int)$r['id'] === 0) {
            $row0 = $r;
        }
    }
    foreach ($before['rows'] as $r) {
        if ((int)$r['id'] === $sid) {
            $beforeRow = $r;
        }
        if ((int)$r['id'] === 0) {
            $beforeRow0 = $r;
        }
    }
    assert_true($row !== null, '来源行存在（停用/无数据来源不丢行）');
    assert_same(2, (int)$row['leads'] - (int)($beforeRow['leads'] ?? 0), '登记差值 +2（两来源学员）');
    assert_same(1, (int)$row['enrolled'] - (int)($beforeRow['enrolled'] ?? 0), '报课差值 +1');
    assert_same(1, (int)$row['attended'] - (int)($beforeRow['attended'] ?? 0), '消课差值 +1');
    assert_same(50.0, (float)$row['enroll_rate'], '报课转化 = 1/2 = 50%');
    assert_same(50.0, (float)$row['attend_rate'], '消课转化 = 1/2 = 50%');
    assert_same(1, (int)($row0['leads'] ?? 0) - (int)($beforeRow0['leads'] ?? 0), '未登记来源行 +1');
    assert_same(1, (int)($row0['enrolled'] ?? 0) - (int)($beforeRow0['enrolled'] ?? 0), '未登记来源行报课 +1');
    // 引用保护：删除被引用来源被拒；改回原名便于清理断言
    assert_true($L::deleteSource($sid) !== '', '有学员引用时删除被拒');
    assert_same('__all__', $L::funnel('__all__')['month'], '累计模式月份标记 __all__');
    // 当月视图同样含来源行（created_at 落月）
    $mRows = array_column($L::funnel(date('Y-m'))['rows'], 'id');
    assert_true(in_array($sid, $mRows, true), '当月视图含来源行');
});

// ================= P1 预警阈值自定义（2026-12-17） =================

test('续费预警阈值：租户级持久化、校验与读取回落（2026-12-17）', function (): void {
    $before = RA::thresholds();
    // 非法值被拒（balance 0 会被读取端回落默认值，故不允许存 0）
    assert_true(RA::saveThresholds(0, 2) !== '', '余额阈值 0 应被拒');
    assert_true(RA::saveThresholds(100, 2) !== '', '余额阈值 100 应被拒');
    assert_true(RA::saveThresholds(6, 0) !== '', '窗口 0 周应被拒');
    assert_true(RA::saveThresholds(6, 13) !== '', '窗口 13 周应被拒');
    // 合法自定义值持久化
    assert_same('', RA::saveThresholds(7, 3), '合法自定义值保存成功');
    assert_same(['balance' => 7, 'weeks' => 3], RA::thresholds(), '自定义阈值读回一致');
    // alerts() 签名兼容（服务层直传不受影响）
    $data = RA::alerts(7.0, 3.0);
    assert_same(7.0, (float)$data['balance_threshold'], 'alerts 返回阈值字段');
    // 恢复默认档（KV 写入 5/2，语义等同缺省）
    assert_same('', RA::saveThresholds(5, 2));
    assert_same(['balance' => 5, 'weeks' => 2], RA::thresholds(), '恢复默认档');
    assert_same($before['balance'] === 5 ? 5 : $before['balance'], RA::thresholds()['balance'], '不破坏原有配置语义');
});

// ================= P1 老师账期自定义（2026-12-17） =================

test('老师人效账期：自定义每月 6 号起止与区间取数（2026-12-17）', function (): void {
    $T = \Plugin\system\TeacherEfficiencyService::class;
    assert_same('', $T::saveCycleDay(1), '基线先设为自然月（不依赖环境残留 KV）');
    assert_same(1, $T::cycleDay(), '默认自然月');
    assert_true($T::saveCycleDay(0) !== '', '起始日 0 应被拒');
    assert_true($T::saveCycleDay(29) !== '', '起始日 29 应被拒（大小月歧义）');
    assert_same('', $T::saveCycleDay(6), '起始日 6 保存成功');
    assert_same(6, $T::cycleDay(), '起始日读回一致');
    assert_same(['2026-08-06 00:00:00', '2026-09-05 23:59:59'], $T::monthRange('2026-08'), '8 月账期 = 8/6~9/5');

    $beforeAug = $T::report('2026-08');
    $beforeJul = $T::report('2026-07');
    $teacherId = (int)Db::insert('users', [
        'username' => 'pt_cycle_t' . getmypid(), 'password' => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
        'real_name' => 'PT账期老师', 'role' => 2, 'status' => 1, 'tenant_id' => PT_TENANT,
    ]);
    $GLOBALS['__PT_USER_IDS'][] = $teacherId;
    $course = ptCourseRow(['teacher_id' => $teacherId, 'price' => 100.0]);
    $stu = ptStudentRow();
    // 8/5 消课 1 节（属 7 月账期）、8/6 消课 3 节（属 8 月账期）
    ptRecord(1, $stu['id'], $course['id'], 1, 0, ['teacher_id' => $teacherId, 'created_at' => '2026-08-05 12:00:00']);
    ptRecord(1, $stu['id'], $course['id'], 3, 0, ['teacher_id' => $teacherId, 'created_at' => '2026-08-06 12:00:00']);
    $pick = static function (array $r, int $id): array {
        foreach ($r['rows'] as $row) {
            if ((int)$row['teacher_id'] === $id) {
                return $row;
            }
        }
        return ['lessons' => 0.0, 'amount' => 0.0];
    };
    $aug = $pick($T::report('2026-08'), $teacherId);
    $jul = $pick($T::report('2026-07'), $teacherId);
    assert_same(3.0, round((float)$aug['lessons'] - (float)$pick($beforeAug, $teacherId)['lessons'], 2), '8 月账期只含 8/6 起的 3 节');
    assert_same(300.0, round((float)$aug['amount'] - (float)$pick($beforeAug, $teacherId)['amount'], 2), '8 月账期金额 = 3×100');
    assert_same(1.0, round((float)$jul['lessons'] - (float)$pick($beforeJul, $teacherId)['lessons'], 2), '7 月账期含 8/5 的 1 节');
    // 恢复自然月（KV 由 shutdown 最终清理）
    assert_same('', $T::saveCycleDay(1));
    assert_same(1, $T::cycleDay(), '恢复默认自然月');
});

// ================= HTTP 冒烟（服务器未启动则跳过） =================

$cookieFile = null;
function http(string $method, string $url, array $post = []): array
{
    global $cookieFile;
    if ($cookieFile === null) {
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11h');
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_COOKIEJAR => $cookieFile, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($post) {
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

test('HTTP：经营概览/续费预警/宫格入口可达', function (): void {
    [$c] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
    if ($c !== 200) {
        echo "（跳过：测试服务器未启动）";
        return;
    }
    [$c, $h] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $h, $m);
    [$c] = http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', ['_csrf' => $m[1] ?? '', 'username' => $GLOBALS['__PT_ADMIN_USER'], 'password' => \MiniT\test_pass('pt', 'pt_pass123')]);
    if ($c !== 200 && $c !== 302) {
        echo "（跳过：管理员登录未成功 code={$c}）";
        return;
    }
    [$c1, $b1] = http('GET', BASE . '/v2.php?_r=system/dashboard&tenant=demo');
    assert_same(200, $c1, '经营概览应 200');
    assert_true(str_contains($b1, '净现金流') && str_contains($b1, '近 7 日走势'), '经营概览含核心区块');
    assert_true(str_contains($b1, '学员活跃分层'), '经营概览含学员活跃分层卡（2026-12-17）');
    assert_true(str_contains($b1, '轻度沉睡'), '分层卡含五层标签');
    assert_true(preg_match('/student(%2F|\/)idle/', $b1) === 1, '分层项应链接久未上课名单');
    [$c2, $b2] = http('GET', BASE . '/v2.php?_r=student/renew-alert&tenant=demo');
    assert_same(200, $c2, '续费预警应 200');
    assert_true(str_contains($b2, '预警口径'), '续费预警含口径说明');
    // 阈值自定义（2026-12-17）：POST 保存自定义值 → 回显 → 预设档恢复
    [$c] = http('POST', BASE . '/v2.php?_r=student/renew-alert&tenant=demo',
        ['_csrf' => $m[1] ?? '', 'action' => 'save_thresholds', 'balance' => 6, 'weeks' => 3]);
    assert_true($c === 200 || $c === 302, '阈值保存请求可达');
    [$c, $b2] = http('GET', BASE . '/v2.php?_r=student/renew-alert&tenant=demo');
    assert_same(200, $c, '保存后页面应 200');
    assert_true(str_contains($b2, '预警口径已保存'), '保存成功 flash');
    assert_true(str_contains($b2, '≤ <b>6</b> 次') || preg_match('/≤\s*<b>6<\/b>\s*次/', $b2) === 1, '自定义余额阈值 6 回显');
    assert_true(preg_match('/预计\s*<b>3<\/b>\s*周/', $b2) === 1, '自定义窗口 3 周回显');
    assert_true(str_contains($b2, 'name="balance"'), '自定义输入框存在');
    [$c] = http('POST', BASE . '/v2.php?_r=student/renew-alert&tenant=demo',
        ['_csrf' => $m[1] ?? '', 'action' => 'save_thresholds', 'balance' => 5, 'weeks' => 2]);
    [$c, $b2] = http('GET', BASE . '/v2.php?_r=student/renew-alert&tenant=demo');
    assert_true(preg_match('/≤\s*<b>5<\/b>\s*次/', $b2) === 1, '恢复默认档回显 5 次');
    [$c3, $b3] = http('GET', BASE . '/v2.php?_r=portal/admin-home&tenant=demo');
    assert_same(200, $c3, '管理宫格应 200');
    assert_true(str_contains($b3, '经营概览') && str_contains($b3, '续费预警'), '宫格含两个新入口');
    assert_true(str_contains($b3, '老师人效') && str_contains($b3, '招生漏斗'), '宫格含 P1 运营报表入口（2026-12-17）');
    [$c4, $b4] = http('GET', BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo');
    assert_same(200, $c4, '老师人效应 200');
    assert_true(str_contains($b4, '老师人效') && str_contains($b4, '登记该账期成本'), '老师人效含报表与成本登记');
    assert_true(str_contains($b4, '人效 = 本账期课耗金额'), '老师人效含口径说明');
    // 账期自定义（2026-12-17）：设置每月 6 号起止 → 页面显示账期区间 → 恢复自然月
    assert_true(str_contains($b4, 'name="cycle_day"') && str_contains($b4, '保存账期'), '账期起始日设置表单存在');
    assert_true(preg_match('/<form[^>]*method="post"[^>]*action="[^"]*_r=/', $b4) === 1, '人效页 POST 表单 action 带 _r（否则浏览器提交跳首页）');
    [$c] = http('POST', BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo',
        ['_csrf' => $m[1] ?? '', 'action' => 'save_cycle_day', 'cycle_day' => 6, 'month' => date('Y-m')]);
    assert_true($c === 200 || $c === 302, '账期保存请求可达');
    [$c, $b4] = http('GET', BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo');
    assert_same(200, $c, '账期保存后页面应 200');
    assert_true(str_contains($b4, '账期起始日已保存'), '账期保存 flash');
    assert_true(preg_match('/账期\s*\d{4}-\d{2}-06\s*~\s*\d{4}-\d{2}-05/', $b4) === 1, '页面回显自定义账期区间（6 号起止）');
    assert_true(preg_match('/name="cycle_day"[^>]*value="6"/', $b4) === 1, '起始日输入框回显 6');
    [$c] = http('POST', BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo',
        ['_csrf' => $m[1] ?? '', 'action' => 'save_cycle_day', 'cycle_day' => 1, 'month' => date('Y-m')]);
    // 成本撤销端到端（2026-12-17）：种一笔 → 页面出现撤销按钮 → POST 撤销 → flash + 按钮消失
    $teaId = (int)Db::scalar(
        'SELECT id FROM users WHERE tenant_id = ? AND role = 2 AND status != 0 AND deleted_at IS NULL ORDER BY id LIMIT 1',
        [PT_TENANT]
    );
    assert_true($teaId > 0, 'demo 租户应存在启用老师');
    [$c] = http('POST', BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo',
        ['_csrf' => $m[1] ?? '', 'action' => 'save_cost', 'teacher_id' => $teaId, 'month' => date('Y-m'), 'cost' => 300, 'note' => 'pt撤销链路']);
    assert_true($c === 200 || $c === 302, '种成本请求可达');
    [$c, $bDel] = http('GET', BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo');
    assert_same(200, $c, '种成本后页面 200');
    assert_true(str_contains($bDel, 'delete_cost'), '已登记成本行应出现撤销按钮');
    [$c] = http('POST', BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo',
        ['_csrf' => $m[1] ?? '', 'action' => 'delete_cost', 'teacher_id' => $teaId, 'month' => date('Y-m')]);
    assert_true($c === 200 || $c === 302, '撤销请求可达');
    [$c, $bDel2] = http('GET', BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo');
    assert_same(200, $c, '撤销后页面 200');
    assert_true(str_contains($bDel2, '该账期成本已撤销') || !str_contains($bDel2, 'name="action" value="delete_cost"'), '撤销后 flash 或按钮消失');
    [$c5, $b5] = http('GET', BASE . '/v2.php?_r=system/lead-funnel&tenant=demo');
    assert_same(200, $c5, '招生漏斗应 200');
    assert_true(str_contains($b5, '漏斗明细') && str_contains($b5, '招生来源管理'), '招生漏斗含漏斗与来源管理');
    assert_true(str_contains($b5, '地推') && str_contains($b5, '转介绍'), '预置来源已渲染');
    assert_true(preg_match('/<form[^>]*method="post"[^>]*action="[^"]*_r=/', $b5) === 1, '漏斗页 POST 表单 action 带 _r（否则浏览器提交跳首页）');
    // 学员表单含招生来源下拉（新增页）
    [$c6, $b6] = http('GET', BASE . '/v2.php?_r=student/create&tenant=demo');
    assert_same(200, $c6, '学员新增页应 200');
    assert_true(str_contains($b6, 'name="source_id"'), '学员表单含招生来源下拉');
    assert_true(str_contains($b6, '未登记'), '来源下拉含未登记项');
});

run();
