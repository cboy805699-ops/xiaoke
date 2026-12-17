<?php
/**
 * P12 多校区权限隔离 · 阶段1 回归（2026-12-17）。
 *
 * 覆盖：CampusScope 基座（空/非空两分支）+ 可切换校区列表 + 切换越权校验 +
 *       登录 session 校区绑定重置 + 核心入口 guard。
 *
 * 运行（先起测试服务器 8910）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/p12_campus_test.php
 *
 * 说明：服务层直连 Db::boot + activateTenant('demo')（同 p11f 惯例）；
 *       pt_ 数据 shutdown 统一清理；Session 校区在用例内设置后恢复。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();
require dirname(__DIR__) . '/src/helpers.php'; // 全局函数（e() 等），生产入口加载而测试引导此前缺失

use App\Auth\Session;
use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\system\CampusScope as CS;
use Plugin\system\SystemService as S;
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

$GLOBALS['__P12_USER_IDS'] = [];
$GLOBALS['__P12_CAMPUS_IDS'] = [];
$GLOBALS['__P12_TEACHER_IDS'] = [];
$GLOBALS['__P12_SUB_IDS'] = [];
$GLOBALS['__P12_MC_IDS'] = [];
$GLOBALS['__P12_CHECKIN_IDS'] = [];
$GLOBALS['__P12_NOTICE_IDS'] = [];
$GLOBALS['__P12_SESSION_CAMPUS'] = $originalCampus = Session::get('campus_id', null);
$GLOBALS['__P12_SESSION_USER'] = $originalUser = Session::get('user_id', null);
$GLOBALS['__P12_SESSION_ROLE'] = $originalRole = Session::get('role', null);

register_shutdown_function(function () use ($originalCampus, $originalUser, $originalRole): void {
    $uids = implode(',', $GLOBALS['__P12_USER_IDS'] ?: [0]);
    $cids = implode(',', $GLOBALS['__P12_CAMPUS_IDS'] ?: [0]);
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    $tids = implode(',', $GLOBALS['__P12_TEACHER_IDS'] ?? [0]);
    if ($tids !== '0') {
        Db::execute("DELETE FROM teacher_costs WHERE teacher_id IN ({$tids})");
    }
    // 阶段5 长尾清理（先子表后主表，避免孤儿行；空数组 implode 为 ''，需一并排除）
    $subIds = implode(',', $GLOBALS['__P12_SUB_IDS'] ?? [0]);
    if ($subIds !== '0' && $subIds !== '') {
        Db::execute("DELETE FROM homework_submissions WHERE id IN ({$subIds})");
    }
    $mcIds = implode(',', $GLOBALS['__P12_MC_IDS'] ?? [0]);
    if ($mcIds !== '0' && $mcIds !== '') {
        Db::execute("DELETE FROM mc_members WHERE task_id IN ({$mcIds})");
        Db::execute("DELETE FROM mc_records WHERE task_id IN ({$mcIds})");
        Db::execute("DELETE FROM mc_tasks WHERE id IN ({$mcIds})");
    }
    $ckIds = implode(',', $GLOBALS['__P12_CHECKIN_IDS'] ?? [0]);
    if ($ckIds !== '0' && $ckIds !== '') {
        Db::execute("DELETE FROM checkin_records WHERE task_id IN ({$ckIds})");
        Db::execute("DELETE FROM checkin_tasks WHERE id IN ({$ckIds})");
    }
    $sids = implode(',', $GLOBALS['__P12_USER_IDS'] ?: [0]);
    if ($sids !== '0') {
        Db::execute("DELETE FROM student_courses WHERE student_id IN ({$sids})");
        Db::execute("DELETE FROM course_records WHERE student_id IN ({$sids})");
    }
    $kcids = implode(',', $GLOBALS['__P12_COURSE_IDS'] ?? [0]);
    if ($kcids !== '0') {
        Db::execute("DELETE FROM courses WHERE id IN ({$kcids})");
    }
    $nIds = implode(',', $GLOBALS['__P12_NOTICE_IDS'] ?? [0]);
    if ($nIds !== '0' && $nIds !== '') {
        Db::execute("DELETE FROM notice_reads WHERE notice_id IN ({$nIds})");
        Db::execute("DELETE FROM class_notices WHERE id IN ({$nIds})");
    }
    // 二期B 预约表单测试数据（按前缀/标记清理，覆盖服务层与 HTTP 用例）
    Db::execute("DELETE FROM booking_records WHERE form_data LIKE '%__P12BOOKING__%'");
    Db::execute("DELETE FROM booking_form_fields WHERE field_name LIKE 'p12bf%'");
    if ($cids !== '0') {
        Db::execute("DELETE FROM tenant_campuses WHERE id IN ({$cids})");
    }
    // 恢复 Session
    if ($originalCampus === null) {
        Session::forget('campus_id');
    } else {
        Session::set('campus_id', $originalCampus);
    }
    if ($originalUser === null) {
        Session::forget('user_id');
    } else {
        Session::set('user_id', $originalUser);
    }
    if ($originalRole === null) {
        Session::forget('role');
    } else {
        Session::set('role', $originalRole);
    }
    // 临时开通的功能码（阶段4 income 页需要 stats.income）
    if (!empty($GLOBALS['__P12_PF_ADDED'])) {
        [$pf, $ff] = $GLOBALS['__P12_PF_ADDED'];
        Db::execute('DELETE FROM plan_features WHERE plan_id = ? AND feature_id = ?', [$pf, $ff]);
    }
});

/** 建测试校区（返回 id） */
function p12Campus(string $name, int $isHead = 0): int
{
    $id = Db::insert('tenant_campuses', [
        'tenant_id' => PT_TENANT, 'name' => 'P12' . $name . bin2hex(random_bytes(2)),
        'code' => 'p12-' . bin2hex(random_bytes(3)), 'is_head' => $isHead,
        'status' => 1, 'sort_order' => 99, 'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__P12_CAMPUS_IDS'][] = $id;
    return $id;
}

/** 建测试管理员（绑定校区） */
function p12Admin(int $campusId, string $name = 'P12管理员'): array
{
    $username = 'p12_admin_' . bin2hex(random_bytes(4));
    $id = Db::insert('users', [
        'username' => $username, 'password' => password_hash(\MiniT\test_pass('p12', 'p12_pass123'), PASSWORD_DEFAULT),
        'real_name' => $name, 'role' => 3, 'status' => 1, 'tenant_id' => PT_TENANT,
        'campus_id' => $campusId, 'total_lessons' => 0, 'used_lessons' => 0,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__P12_USER_IDS'][] = $id;
    return ['id' => $id, 'username' => $username];
}

// ================= 1. CampusScope 基座 =================

test('CampusScope：campus=0 总校长 → and/whereStudent 返回空串、writeCampus=本租户总校ID', function (): void {
    Session::set('campus_id', 0);
    assert_same('', CS::and(), '总校 and 应为空串');
    assert_same('', CS::and('s'), '总校带别名 and 应为空串');
    assert_same('', CS::whereStudent('cr'), '总校 whereStudent 应为空串');
    // 阶段2 语义：总校视图写入归属本租户总校（is_head=1），与历史数据一致；无总校兜底 0
    $headId = (int)Db::scalar('SELECT id FROM tenant_campuses WHERE tenant_id = ? AND is_head = 1 AND status = 1 LIMIT 1', [PT_TENANT]);
    assert_same($headId, CS::writeCampus(), '总校写入校区应为本租户总校 ID');
    assert_true(CS::isAll(), 'campus=0 应 isAll');
    assert_true(CS::mayViewAll(), 'campus=0 应 mayViewAll');
});

test('CampusScope：campus>0 分校校长 → and/whereStudent 带正确条件', function (): void {
    Session::set('campus_id', 777);
    assert_same(' AND campus_id = 777', CS::and(), '分校 and 条件');
    assert_same(' AND s.campus_id = 777', CS::and('s'), '分校带别名 and 条件');
    assert_same(' AND EXISTS (SELECT 1 FROM users cu WHERE cu.id = cr.user_id AND cu.campus_id = 777)',
        CS::whereStudent('cr'), '分校 whereStudent 经 user_id 关联');
    assert_same(777, CS::writeCampus(), '分校写入校区应为本校');
    assert_false(CS::isAll(), 'campus>0 不应 isAll');
});

// ================= 2. 可切换校区列表 =================

test('switchableCampuses：绑定分校的管理员只看本校，adminMayViewAll=false', function (): void {
    $branch = p12Campus('分校');
    $admin = p12Admin($branch);
    Session::set('user_id', $admin['id']);
    Session::set('campus_id', $branch);

    assert_false(S::adminMayViewAll($admin['id']), '绑定分校校长不应看全部');
    $list = S::switchableCampuses();
    assert_same(1, count($list), '分校校长只应看到 1 个校区');
    assert_same($branch, (int)$list[0]['id'], '分校校长只应看到自己绑定的校区');
});

test('switchableCampuses：绑定总校的管理员看全部，adminMayViewAll=true', function (): void {
    $head = p12Campus('总校', 1);
    $branch = p12Campus('分校');
    $admin = p12Admin($head);
    Session::set('user_id', $admin['id']);
    Session::set('campus_id', 0);

    assert_true(S::adminMayViewAll($admin['id']), '绑定总校校长应看全部');
    $list = S::switchableCampuses();
    assert_true(count($list) >= 2, '总校校长应看到至少 2 个校区');
    $ids = array_column($list, 'id');
    assert_true(in_array($head, $ids, true) && in_array($branch, $ids, true), '总校校长应看到总校和分校');
});

// ================= 3. 切换动作越权校验 =================

test('campusSwitch：分校校长切 0（全部校区）/他校 → 拒绝', function (): void {
    $head = p12Campus('总校', 1);
    $branchA = p12Campus('分校A');
    $branchB = p12Campus('分校B');
    $admin = p12Admin($branchA);
    Session::set('user_id', $admin['id']);
    Session::set('campus_id', $branchA);

    assert_false(S::campusSwitch(0), '分校校长不应能切全部校区');
    assert_false(S::campusSwitch($head), '分校校长不应能切总校');
    assert_false(S::campusSwitch($branchB), '分校校长不应能切他校');
});

// ================= 4. 防越权守卫 =================

test('CampusScope::guard：总校长放行、分校校长跨校区记录拒绝（仅管理员视角拦截）', function (): void {
    $head = p12Campus('总校', 1);
    $branch = p12Campus('分校');
    // 建一门属于总校的课程（campus_id=head）和一门分校课程
    $courseHead = Db::insert('courses', [
        'name' => 'P12总校课', 'tenant_id' => PT_TENANT, 'campus_id' => $head,
        'price' => 100, 'status' => 1, 'created_at' => date('Y-m-d H:i:s'),
    ]);
    $courseBranch = Db::insert('courses', [
        'name' => 'P12分校课', 'tenant_id' => PT_TENANT, 'campus_id' => $branch,
        'price' => 100, 'status' => 1, 'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__P12_COURSE_IDS'] = [$courseHead, $courseBranch];

    // 总校长 campus=0：跨校区也放行
    Session::set('campus_id', 0);
    Session::set('role', 3);
    assert_true(CS::assertVisible('courses', $courseHead), '总校应可见总校课');
    assert_true(CS::assertVisible('courses', $courseBranch), '总校应可见分校课');

    // 分校校长 campus=branch：仅本校课可见
    Session::set('campus_id', $branch);
    assert_true(CS::assertVisible('courses', $courseBranch), '分校应可见本校课');
    assert_false(CS::assertVisible('courses', $courseHead), '分校不应可见总校课');
    assert_false(CS::assertVisible('courses', 99999999), '不存在的记录应拒绝');
});

// ================= 5. 登录 session 校区绑定重置 =================

test('登录：session 残留校区在重新登录后被强制重置', function (): void {
    $head = p12Campus('总校', 1);
    $branch = p12Campus('分校');
    $branchAdmin = p12Admin($branch, 'P12分校校长');
    $headAdmin = p12Admin($head, 'P12总校长');

    // 模拟上次会话残留：session.campus_id 被切到总校
    Session::set('campus_id', 0);
    \App\Auth\Auth::login($branchAdmin['username'], \MiniT\test_pass('p12', 'p12_pass123'));
    assert_same($branch, (int)Session::get('campus_id'), '分校校长重新登录应锁回本校，不残留全部校区');

    // 总校长登录 → session=0 看全部
    Session::set('campus_id', $branch);
    \App\Auth\Auth::login($headAdmin['username'], \MiniT\test_pass('p12', 'p12_pass123'));
    assert_same(0, (int)Session::get('campus_id'), '绑定总校的管理员登录应看全部校区');
});

test('campusDisplay：总校长(campus=0)展示分支正确（单校区=真实名 / 多校区=全部校区）', function (): void {
    $head = p12Campus('总校展示', 1);
    $branch = p12Campus('分校展示');
    $admin = p12Admin($head);
    Session::set('user_id', $admin['id']);
    Session::set('role', 3);
    Session::set('campus_id', 0);

    // demo 租户此时有多校区 → 总校长应显示「全部校区」(id=0)
    $display = \Plugin\portal\PortalService::campusDisplay();
    assert_true($display !== null, 'campusDisplay 不应为 null');
    assert_same(0, (int)$display['id'], '多校区总校长应显示全部校区(id=0)');
    assert_same('全部校区', (string)$display['name'], '多校区总校区名应为全部校区');
});

/** 建测试课程（绑定校区） */
function p12Course(int $campusId): array
{
    $id = Db::insert('courses', [
        'name' => 'P12课程' . bin2hex(random_bytes(3)), 'tenant_id' => PT_TENANT,
        'campus_id' => $campusId, 'price' => 10, 'status' => 1,
        'total_lessons' => 10, 'course_type' => 1, 'course_points' => 1,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__P12_COURSE_IDS'][] = $id;
    return ['id' => $id];
}

// ================= 阶段2：双校区端到端（列表 + 写入） =================

/** 建测试学生（role=1，绑定校区） */
function p12Student(int $campusId, string $name): array
{
    $username = 'p12_stu_' . bin2hex(random_bytes(4));
    $id = Db::insert('users', [
        'username' => $username, 'password' => password_hash(\MiniT\test_pass('p12', 'p12_pass123'), PASSWORD_DEFAULT),
        'real_name' => $name, 'role' => 1, 'status' => 1, 'tenant_id' => PT_TENANT,
        'campus_id' => $campusId, 'total_lessons' => 0, 'used_lessons' => 0,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__P12_USER_IDS'][] = $id;
    return ['id' => $id, 'username' => $username, 'real_name' => $name];
}

$serverUp = \MiniT\http_ready(BASE . '/v2.php?_r=portal/home');
if (!$serverUp) {
    fwrite(STDOUT, "[skip] 测试服务器未就绪（8910），阶段2 HTTP 端到端段未执行——本次结果不是全量门禁\n");
}

test('阶段2 写入隔离：分校学生报课/充值记录落本校 campus_id', function (): void {
    $branch = p12Campus('分校写入');
    $stu = p12Student($branch, 'P12写入学生');
    $course = p12Course($branch);
    Session::set('campus_id', $branch);

    \Plugin\portal\MessageService::grantCourseHours([
        'student_id' => $stu['id'], 'course_id' => $course['id'], 'hours' => 5.0,
        'amount' => 0, 'operator_id' => 999, 'remark' => 'P12写入隔离',
        'course_name' => 'P12课程', 'notify_student' => false, 'notify_teacher' => false,
    ]);

    $scCampus = (int)Db::scalar('SELECT campus_id FROM student_courses WHERE student_id = ?', [$stu['id']]);
    assert_same($branch, $scCampus, 'student_courses 应落学生校区');

    $rcCampus = (int)Db::scalar(
        "SELECT campus_id FROM course_records WHERE student_id = ? AND record_type = 2 AND remark = 'P12写入隔离' LIMIT 1",
        [$stu['id']]
    );
    assert_same($branch, $rcCampus, '充值记录应落学生校区');
});

test('阶段2 消课归属：总校长给分校学生消课，记录仍归学生校区', function (): void {
    $branch = p12Campus('分校消课');
    $stu = p12Student($branch, 'P12消课学生');
    $course = p12Course($branch);
    \Plugin\portal\MessageService::grantCourseHours([
        'student_id' => $stu['id'], 'course_id' => $course['id'], 'hours' => 5.0,
        'amount' => 0, 'operator_id' => 999, 'remark' => 'P12消课准备',
        'course_name' => 'P12消课课程', 'notify_student' => false, 'notify_teacher' => false,
    ]);
    $preCampus = (int)Db::scalar(
        "SELECT campus_id FROM course_records WHERE student_id = ? AND remark = 'P12消课准备' LIMIT 1",
        [$stu['id']]
    );
    assert_same($branch, $preCampus, '准备充值记录应落分校');

    Session::set('campus_id', 0); // 总校长视角
    $r = \Plugin\course\CourseRecordService::deduct((int)$stu['id'], 2.0, (int)$course['id'], 999, 'P12总校代消');
    assert_true($r['success'], '消课应成功：' . ($r['message'] ?? ''));
    $cid = (int)Db::scalar(
        "SELECT campus_id FROM course_records WHERE student_id = ? AND record_type = 1 AND remark = 'P12总校代消' LIMIT 1",
        [$stu['id']]
    );
    assert_same($branch, $cid, '消课记录应归学生校区，而非操作者当前视图');
});

if ($serverUp) {
    $GLOBALS['__P12_E2P'] = (static function (): array {
        $head = p12Campus('总校E2P', 1);
        $branch = p12Campus('分校E2P');
        $sHead = p12Student($head, 'P12E2P总校学生甲');
        $sBranch = p12Student($branch, 'P12E2P分校学生乙');
        $admBranch = p12Admin($branch, 'P12E2P分校校长');
        $admHead = p12Admin($head, 'P12E2P总校长');
        return compact('head', 'branch', 'sHead', 'sBranch', 'admBranch', 'admHead');
    })();

    $cookieBranch = tempnam(sys_get_temp_dir(), 'p12ck_b');
    $cookieHead = tempnam(sys_get_temp_dir(), 'p12ck_h');
    $httpGet = static function (string $url, ?string $cookie): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_COOKIEFILE => $cookie, CURLOPT_COOKIEJAR => $cookie, CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$code, $body];
    };
    $login = static function (array $admin, string $cookie) use ($httpGet): void {
        [, $html] = $httpGet(BASE . '/v2.php?_r=auth/login&tenant=demo', $cookie);
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '登录页应含 csrf');
        [$code] = (static function () use ($httpGet, $cookie, $m, $admin): array {
            $ch = curl_init(BASE . '/v2.php?_r=auth/login&tenant=demo');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => $cookie,
                CURLOPT_COOKIEJAR => $cookie, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_POSTFIELDS => http_build_query(['_csrf' => $m[1], 'username' => $admin['username'], 'password' => \MiniT\test_pass('p12', 'p12_pass123')]),
            ]);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return [$code, ''];
        })();
        assert_same(302, $code, '登录应 302');
    };

    test('阶段2 HTTP：分校校长登录后学员列表只见本校学生', function () use ($login, $httpGet, $cookieBranch): void {
        $e = $GLOBALS['__P12_E2P'];
        $login($e['admBranch'], $cookieBranch);
        [, $html] = $httpGet(BASE . '/v2.php?_r=student&tenant=demo', $cookieBranch);
        assert_true(str_contains($html, 'P12E2P分校学生乙'), '分校列表应含本校学生');
        assert_false(str_contains($html, 'P12E2P总校学生甲'), '分校列表不应含总校学生');
    });

    test('阶段2 HTTP：分校校长跨校区学员详情 → 403', function () use ($httpGet, $cookieBranch): void {
        $e = $GLOBALS['__P12_E2P'];
        [$code] = $httpGet(BASE . '/v2.php?_r=student/detail/' . $e['sHead']['id'] . '&tenant=demo', $cookieBranch);
        assert_same(403, $code, '跨校区详情应 403');
        [$codeOwn] = $httpGet(BASE . '/v2.php?_r=student/detail/' . $e['sBranch']['id'] . '&tenant=demo', $cookieBranch);
        assert_same(200, $codeOwn, '本校详情应 200');
    });

    test('阶段2 HTTP：手改切换 URL 切全部校区被拒，列表仍本校', function () use ($httpGet, $cookieBranch): void {
        $httpGet(BASE . '/v2.php?_r=system/campus/switch?id=0&return=index&tenant=demo', $cookieBranch);
        [, $html] = $httpGet(BASE . '/v2.php?_r=student&tenant=demo', $cookieBranch);
        assert_true(str_contains($html, 'P12E2P分校学生乙'), '切换被拒后仍应看到本校学生');
        assert_false(str_contains($html, 'P12E2P总校学生甲'), '切换被拒后不应看到总校学生');
    });

    test('阶段2 HTTP：总校长登录看全部两校区学生（登录重置+看全部组合）', function () use ($login, $httpGet, $cookieHead): void {
        $e = $GLOBALS['__P12_E2P'];
        $login($e['admHead'], $cookieHead);
        [, $html] = $httpGet(BASE . '/v2.php?_r=student&tenant=demo', $cookieHead);
        assert_true(str_contains($html, 'P12E2P总校学生甲'), '总校列表应含总校学生');
        assert_true(str_contains($html, 'P12E2P分校学生乙'), '总校列表应含分校学生');
    });
}

// ================= 阶段3：财务/统计隔离（B组） =================

/** 建测试老师（role=2，绑定校区） */
function p12Teacher(int $campusId, string $name): array
{
    $username = 'p12_tea_' . bin2hex(random_bytes(4));
    $id = Db::insert('users', [
        'username' => $username, 'password' => password_hash(\MiniT\test_pass('p12', 'p12_pass123'), PASSWORD_DEFAULT),
        'real_name' => $name, 'role' => 2, 'status' => 1, 'tenant_id' => PT_TENANT,
        'campus_id' => $campusId, 'total_lessons' => 0, 'used_lessons' => 0,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__P12_USER_IDS'][] = $id;
    $GLOBALS['__P12_TEACHER_IDS'][] = $id;
    return ['id' => $id, 'real_name' => $name];
}

test('阶段3 统计隔离：收入统计/趋势/日报/负债/流失分层按校区过滤（分校=子集、总校=全额）', function (): void {
    $today = date('Y-m-d');
    $ym = date('Y-m');
    // months 为列表（每行含 ym 字段），按 ym 取当月实收
    $monthRecharge = static function (array $trend, string $ym): float {
        foreach ($trend['months'] as $m) {
            if ((string)$m['ym'] === $ym) {
                return (float)$m['recharge'];
            }
        }
        return 0.0;
    };
    $head = p12Campus('统计总', 1);
    $branch = p12Campus('统计支');
    $cHead = p12Course($head);   // price 10
    $cBranch = p12Course($branch);
    $cnHead = (string)Db::scalar('SELECT name FROM courses WHERE id = ?', [$cHead['id']]);
    $cnBranch = (string)Db::scalar('SELECT name FROM courses WHERE id = ?', [$cBranch['id']]);
    $sHead = p12Student($head, 'P12统计总校生');
    $sBranch = p12Student($branch, 'P12统计分校生');

    // ---- 基线（插入前，两种视角各取一次） ----
    Session::set('campus_id', 0);
    $h0Stats = \Plugin\system\SystemService::incomeStats($today, $today, 0);
    $h0Daily = \Plugin\system\OpsReportService::daily($today);
    $h0Trend = \Plugin\system\SystemService::incomeTrends(0);
    $h0Churn = \Plugin\system\OpsReportService::churnLayers();
    Session::set('campus_id', $branch);
    $b0Stats = \Plugin\system\SystemService::incomeStats($today, $today, 0);
    $b0Daily = \Plugin\system\OpsReportService::daily($today);
    $b0Trend = \Plugin\system\SystemService::incomeTrends(0);
    $b0Churn = \Plugin\system\OpsReportService::churnLayers();

    // ---- 双校区各充值（随学生校区落库） ----
    Session::set('campus_id', $branch);
    \Plugin\portal\MessageService::grantCourseHours([
        'student_id' => $sBranch['id'], 'course_id' => $cBranch['id'], 'hours' => 5.0,
        'amount' => 100, 'operator_id' => 999, 'remark' => 'P12统计分校充值',
        'course_name' => 'P12统计分校课', 'notify_student' => false, 'notify_teacher' => false,
    ]);
    Session::set('campus_id', 0);
    \Plugin\portal\MessageService::grantCourseHours([
        'student_id' => $sHead['id'], 'course_id' => $cHead['id'], 'hours' => 3.0,
        'amount' => 200, 'operator_id' => 999, 'remark' => 'P12统计总校充值',
        'course_name' => 'P12统计总校课', 'notify_student' => false, 'notify_teacher' => false,
    ]);

    // ---- 分校视图：只见本校 ----
    Session::set('campus_id', $branch);
    $bs = \Plugin\system\SystemService::incomeStats($today, $today, 0);
    assert_same((float)$b0Stats['total_amount'] + 100.0, (float)$bs['total_amount'], '分校收入统计应只含本校充值');
    $bNames = array_column($bs['recharges'], 'student_name');
    assert_true(in_array('P12统计分校生', $bNames, true), '分校充值明细应含本校学生');
    assert_false(in_array('P12统计总校生', $bNames, true), '分校充值明细不应含总校学生');
    $bt = \Plugin\system\SystemService::incomeTrends(0);
    assert_same((float)($b0Trend ? $monthRecharge($b0Trend, $ym) : 0) + 100.0,
        $monthRecharge($bt, $ym), '分校趋势当月实收只含本校');
    $bd = \Plugin\system\OpsReportService::daily($today);
    assert_same((float)$b0Daily['recharge'] + 100.0, (float)$bd['recharge'], '分校日报实收只含本校');
    $bch = \Plugin\system\OpsReportService::churnLayers();
    assert_same((int)$b0Churn['total'] + 1, (int)$bch['total'], '分校流失分层只含本校新报课学员');
    $bpl = \Plugin\system\OpsReportService::prepaidLiability();
    $bplNames = array_column($bpl['items'], 'course_name');
    assert_true(in_array($cnBranch, $bplNames, true), '分校预收负债应含本校课程');
    assert_false(in_array($cnHead, $bplNames, true), '分校预收负债不应含总校课程');

    // ---- 分校消课后日报课耗 ----
    $r = \Plugin\course\CourseRecordService::deduct((int)$sBranch['id'], 2.0, (int)$cBranch['id'], 999, 'P12统计分校消课');
    assert_true($r['success'], '分校消课应成功：' . ($r['message'] ?? ''));
    $bd2 = \Plugin\system\OpsReportService::daily($today);
    assert_same((float)$b0Daily['lessons'] + 2.0, (float)$bd2['lessons'], '分校日报课耗只含本校消课');

    // ---- 总校视图：两校区合计 ----
    Session::set('campus_id', 0);
    $hs = \Plugin\system\SystemService::incomeStats($today, $today, 0);
    assert_same((float)$h0Stats['total_amount'] + 300.0, (float)$hs['total_amount'], '总校长收入统计应为两校区合计');
    $ht = \Plugin\system\SystemService::incomeTrends(0);
    assert_same((float)($h0Trend ? $monthRecharge($h0Trend, $ym) : 0) + 300.0,
        $monthRecharge($ht, $ym), '总校长趋势当月实收为两校区合计');
    $hd = \Plugin\system\OpsReportService::daily($today);
    assert_same((float)$h0Daily['recharge'] + 300.0, (float)$hd['recharge'], '总校长日报实收为两校区合计');
    assert_same((float)$h0Daily['lessons'] + 2.0, (float)$hd['lessons'], '总校长日报课耗含分校消课');
    $hch = \Plugin\system\OpsReportService::churnLayers();
    assert_same((int)$h0Churn['total'] + 2, (int)$hch['total'], '总校长流失分层为两校区合计');
    $hpl = \Plugin\system\OpsReportService::prepaidLiability();
    $hplNames = array_column($hpl['items'], 'course_name');
    assert_true(in_array($cnBranch, $hplNames, true) && in_array($cnHead, $hplNames, true), '总校长预收负债应含两校区课程');
});

test('阶段3 人效隔离：老师人效报表按校区过滤老师与课耗归属', function (): void {
    $month = \Plugin\system\TeacherEfficiencyService::normalizeMonth('');
    $head = p12Campus('人效总', 1);
    $branch = p12Campus('人效支');
    $tHead = p12Teacher($head, 'P12人效总校师');
    $tBranch = p12Teacher($branch, 'P12人效分校师');
    $cBranch = p12Course($branch);
    $sBranch = p12Student($branch, 'P12人效生');

    Session::set('campus_id', $branch);
    \Plugin\portal\MessageService::grantCourseHours([
        'student_id' => $sBranch['id'], 'course_id' => $cBranch['id'], 'hours' => 4.0,
        'amount' => 40, 'operator_id' => 999, 'remark' => 'P12人效充值',
        'course_name' => 'P12人效课', 'notify_student' => false, 'notify_teacher' => false,
    ]);
    // 分校老师（作为操作人）给本校学生消课 2 课时 × 价目价 10 = 20 元课耗
    $r = \Plugin\course\CourseRecordService::deduct((int)$sBranch['id'], 2.0, (int)$cBranch['id'], (int)$tBranch['id'], 'P12人效消课');
    assert_true($r['success'], '人效消课应成功：' . ($r['message'] ?? ''));
    assert_same('', \Plugin\system\TeacherEfficiencyService::saveCost((int)$tBranch['id'], $month, 50.0, 'P12'), '分校师成本登记');
    assert_same('', \Plugin\system\TeacherEfficiencyService::saveCost((int)$tHead['id'], $month, 70.0, 'P12'), '总校师成本登记');

    // 分校视图：只见本校老师，课耗只含本校
    $rep = \Plugin\system\TeacherEfficiencyService::report($month);
    $ids = array_column($rep['rows'], 'teacher_id');
    assert_true(in_array($tBranch['id'], $ids, true), '分校人效应含本校老师');
    assert_false(in_array($tHead['id'], $ids, true), '分校人效不应含总校老师');
    $rowB = null;
    foreach ($rep['rows'] as $row) {
        if ((int)$row['teacher_id'] === $tBranch['id']) {
            $rowB = $row;
        }
    }
    assert_true($rowB !== null, '分校老师行应存在');
    assert_same(20.0, (float)$rowB['amount'], '分校老师课耗金额=2课时×10元');
    assert_same(50.0, (float)$rowB['cost'], '分校老师成本=50');
    assert_same(0.4, (float)$rowB['ratio'], '分校老师人效=20/50');
    assert_same(20.0, (float)$rep['totals']['amount'], '分校人效合计只含本校课耗');
    // 阶段4：分校区合计（分校视角只有一组）
    assert_same(1, count($rep['campus_totals']), '分校视角分校区合计只应有 1 组');
    assert_same(20.0, (float)$rep['campus_totals'][0]['amount'], '分校组课耗合计');
    assert_same(50.0, (float)$rep['campus_totals'][0]['cost'], '分校组成本合计');

    // 总校视图：两校区老师都在，合计仍只有分校老师有课耗
    Session::set('campus_id', 0);
    $repH = \Plugin\system\TeacherEfficiencyService::report($month);
    $idsH = array_column($repH['rows'], 'teacher_id');
    assert_true(in_array($tBranch['id'], $idsH, true) && in_array($tHead['id'], $idsH, true), '总校长人效应含两校区老师');
    assert_same(20.0, (float)$repH['totals']['amount'], '总校长人效课耗合计=两校区合计');
    // 阶段4：分校区合计（总校长视角两组，各归各校区）
    $ctMap = [];
    foreach ($repH['campus_totals'] as $ct) {
        $ctMap[(int)$ct['campus_id']] = $ct;
    }
    assert_true(isset($ctMap[$branch], $ctMap[$head]), '总校长分校区合计应含两校区');
    assert_same(20.0, (float)$ctMap[$branch]['amount'], '分校组课耗合计');
    assert_same(50.0, (float)$ctMap[$branch]['cost'], '分校组成本合计');
    assert_same(70.0, (float)$ctMap[$head]['cost'], '总校组成本合计');
    assert_same(1, (int)$ctMap[$branch]['teachers'], '分校组老师数');
    assert_same(1, (int)$ctMap[$head]['teachers'], '总校组老师数');
});

// ================= 阶段4：分校区对比视图（总校长专属） =================

test('阶段4 对比服务：campusBreakdown 仅总校长返回数据且按校区正确分组', function (): void {
    $today = date('Y-m-d');
    $head = p12Campus('对比总', 1);
    $branch = p12Campus('对比支');
    $cHead = p12Course($head);
    $cBranch = p12Course($branch);
    $sHead = p12Student($head, 'P12对比总校生');
    $sBranch = p12Student($branch, 'P12对比分校生');

    // 分校视角：服务层直接返回空
    Session::set('campus_id', $branch);
    $bb = \Plugin\system\OpsReportService::campusBreakdown($today, $today);
    assert_same([], $bb['rows'], '分校视角对比数据应为空数组');

    // 双校区充值 + 分校消课（随学生校区落库）
    Session::set('campus_id', $branch);
    \Plugin\portal\MessageService::grantCourseHours([
        'student_id' => $sBranch['id'], 'course_id' => $cBranch['id'], 'hours' => 5.0,
        'amount' => 100, 'operator_id' => 999, 'remark' => 'P12对比支充',
        'course_name' => 'P12对比支课', 'notify_student' => false, 'notify_teacher' => false,
    ]);
    Session::set('campus_id', 0);
    \Plugin\portal\MessageService::grantCourseHours([
        'student_id' => $sHead['id'], 'course_id' => $cHead['id'], 'hours' => 3.0,
        'amount' => 200, 'operator_id' => 999, 'remark' => 'P12对比总充',
        'course_name' => 'P12对比总课', 'notify_student' => false, 'notify_teacher' => false,
    ]);
    $r = \Plugin\course\CourseRecordService::deduct((int)$sBranch['id'], 2.0, (int)$cBranch['id'], 999, 'P12对比支消');
    assert_true($r['success'], '对比消课应成功：' . ($r['message'] ?? ''));

    // 总校长视角：两校区行各自正确
    Session::set('campus_id', 0);
    $bd = \Plugin\system\OpsReportService::campusBreakdown($today, $today);
    $byId = [];
    foreach ($bd['rows'] as $row) {
        $byId[(int)$row['campus_id']] = $row;
    }
    assert_true(isset($byId[$head], $byId[$branch]), '总校长对比应含两校区行');
    assert_same(200.0, (float)$byId[$head]['recharge'], '总校行实收只含本校');
    assert_same(100.0, (float)$byId[$branch]['recharge'], '分校行实收只含本校');
    assert_same(2.0, (float)$byId[$branch]['consume_hours'], '分校行课耗课时');
    assert_same(20.0, (float)$byId[$branch]['consume_amount'], '分校行课耗金额=2课时×10元');
    assert_same(1, (int)$byId[$branch]['students'], '分校行消课人数');
    assert_same(1, (int)$byId[$head]['new_enroll'], '总校行新增报名');
    assert_same(1, (int)$byId[$branch]['new_enroll'], '分校行新增报名');
    // 合计=各行之和（不与历史数据断绝对值，避免污染）
    $rowSum = 0.0;
    foreach ($bd['rows'] as $row) {
        $rowSum += (float)$row['recharge'];
    }
    assert_same($rowSum, (float)$bd['total']['recharge'], '合计实收应等于各行之和');
    // 排序：headId（归并未分配历史行的目标校区）行若存在必排第一；本测试建的 is_head 校区不一定是租户 writeCampus 首选，不做绝对断言
    foreach ($bd['rows'] as $i => $row) {
        if ((int)$row['campus_id'] === (int)$bd['head_id']) {
            assert_same(0, $i, 'headId 行应排第一');
            break;
        }
    }
});

if ($serverUp) {
    // income 页有 FeatureGate('stats.income') 门槛：demo 套餐未开通时临时开通（shutdown 清理）
    $fid = (int)Db::scalar("SELECT id FROM features WHERE code = 'stats.income' LIMIT 1");
    $pid = (int)Db::scalar('SELECT plan_id FROM tenants WHERE id = ?', [PT_TENANT]);
    if ($fid > 0 && $pid > 0
        && (int)Db::scalar('SELECT COUNT(*) FROM plan_features WHERE plan_id = ? AND feature_id = ?', [$pid, $fid]) === 0) {
        Db::execute('INSERT INTO plan_features (plan_id, feature_id) VALUES (?, ?)', [$pid, $fid]);
        $GLOBALS['__P12_PF_ADDED'] = [$pid, $fid];
    }

    test('阶段4 HTTP：分校校长收入页无对比区块，总校长有且含合计', function () use ($login, $httpGet, $cookieBranch, $cookieHead): void {
        $e = $GLOBALS['__P12_E2P'];
        [, $htmlB] = $httpGet(BASE . '/v2.php?_r=system/income&tenant=demo', $cookieBranch);
        assert_false(str_contains($htmlB, '分校区对比'), '分校页面源码不应含对比区块');
        $login($e['admHead'], $cookieHead);
        [, $htmlH] = $httpGet(BASE . '/v2.php?_r=system/income&tenant=demo', $cookieHead);
        assert_true(str_contains($htmlH, '分校区对比'), '总校长页面源码应含对比区块');
        assert_true(str_contains($htmlH, '合计'), '对比区块应含合计行');
    });

    test('阶段4 HTTP：分校校长人效页无对比区块，总校长多校区时渲染', function () use ($httpGet, $cookieBranch, $cookieHead): void {
        [, $htmlB] = $httpGet(BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo', $cookieBranch);
        assert_false(str_contains($htmlB, '分校区对比'), '分校人效页不应含对比区块');
        [, $htmlH] = $httpGet(BASE . '/v2.php?_r=system/teacher-efficiency&tenant=demo', $cookieHead);
        // demo 租户此时已有多个校区（含历史老师归属），总校长应渲染对比表
        assert_true(str_contains($htmlH, '分校区对比'), '总校长人效页应含对比区块');
    });
}

// ================= 阶段5：P1/P2 长尾（预约/打卡/作业/核销 + 写入归属） =================

/** 建测试作业提交（自带 campus_id） */
function p12Submission(int $campusId, int $studentId): int
{
    $id = Db::insert('homework_submissions', [
        'student_id' => $studentId, 'course_id' => 0, 'content' => 'P12作业',
        'status' => 0, 'submitted_at' => date('Y-m-d H:i:s'), 'tenant_id' => PT_TENANT,
        'campus_id' => $campusId,
    ]);
    $GLOBALS['__P12_SUB_IDS'][] = $id;
    return $id;
}

test('阶段5 写入归属：打卡/核销任务落操作者校区；分校列表只含本校任务', function (): void {
    $head = p12Campus('长尾总', 1);
    $branch = p12Campus('长尾支');
    Session::set('role', 3);

    // 分校管理员建核销任务 → 落本校
    Session::set('campus_id', $branch);
    $r = \Plugin\mc\McService::saveTask(null, [
        'name' => 'P12核销分校任务', 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+6 days')),
        'day_score' => 1, 'remark' => '', 'rest_dates' => [], 'notify_student' => 0,
    ], 999);
    assert_true(!isset($r['errors']), '核销任务应创建成功：' . implode(',', $r['errors'] ?? []));
    $mcBranch = (int)$r['task_id'];
    $GLOBALS['__P12_MC_IDS'][] = $mcBranch;
    assert_same($branch, (int)Db::scalar('SELECT campus_id FROM mc_tasks WHERE id = ?', [$mcBranch]), '核销任务应落分校');

    // 总校视图建核销任务 → 落总校（writeCampus=本租户总校）
    Session::set('campus_id', 0);
    $r2 = \Plugin\mc\McService::saveTask(null, [
        'name' => 'P12核销总校任务', 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+6 days')),
        'day_score' => 1, 'remark' => '', 'rest_dates' => [], 'notify_student' => 0,
    ], 999);
    $mcHead = (int)$r2['task_id'];
    $GLOBALS['__P12_MC_IDS'][] = $mcHead;

    // 分校视角列表：只含本校任务
    Session::set('campus_id', $branch);
    $names = array_column(\Plugin\mc\McService::tasks(), 'name');
    assert_true(in_array('P12核销分校任务', $names, true), '分校核销列表应含本校任务');
    assert_false(in_array('P12核销总校任务', $names, true), '分校核销列表不应含总校任务');

    // 总校视角：两任务都在
    Session::set('campus_id', 0);
    $namesH = array_column(\Plugin\mc\McService::tasks(), 'name');
    assert_true(in_array('P12核销分校任务', $namesH, true) && in_array('P12核销总校任务', $namesH, true), '总校长核销列表应含两校区任务');
});

test('阶段5 作业隔离：分校管理员列表/统计只含本校提交，跨校详情拒绝', function (): void {
    $head = p12Campus('作业总', 1);
    $branch = p12Campus('作业支');
    Session::set('role', 3);
    Session::set('campus_id', 0);
    // 基线：demo 库历史提交数（总校视角含全部校区，取基线做增量断言）
    $baseHead = (int)\Plugin\homework\HomeworkService::stats(0, 0)['total'];
    $sHead = p12Student($head, 'P12作业总校生');
    $sBranch = p12Student($branch, 'P12作业分校生');
    $subHead = p12Submission($head, (int)$sHead['id']);
    $subBranch = p12Submission($branch, (int)$sBranch['id']);

    // 分校视角：统计只含本校
    Session::set('campus_id', $branch);
    $stats = \Plugin\homework\HomeworkService::stats(0, 0);
    assert_same(1, (int)$stats['total'], '分校作业统计只应含本校提交');

    // 跨校详情：拒绝（分校管理员视角下总校学生作业不可见；guard 内部即走 assertVisible+forbidden(never)，
    // CLI 内 forbidden 会渲染 403 并退出脚本，故这里用同语义的 assertVisible 布尔断言）
    assert_false(CS::assertVisible('homework_submissions', $subHead), '分校管理员跨校作业详情应被拒');
    assert_true(CS::assertVisible('homework_submissions', $subBranch), '分校管理员本校作业应可见');

    // 总校视角：统计含两校（基线 + 本用例 2 条）
    Session::set('campus_id', 0);
    $statsH = \Plugin\homework\HomeworkService::stats(0, 0);
    assert_same($baseHead + 2, (int)$statsH['total'], '总校长作业统计应含两校区新增提交');
    // 总校守卫放行（同语义 assertVisible 断言）
    assert_true(CS::assertVisible('homework_submissions', $subHead), '总校长跨校作业应放行');
});

if ($serverUp) {
    test('阶段5 HTTP：分校校长打卡任务列表只含本校，总校长含全部', function () use ($httpGet, $cookieBranch, $cookieHead): void {
        // 直插两校区任务（分属 E2P 总校/分校）
        $e = $GLOBALS['__P12_E2P'];
        $tBranch = Db::insert('checkin_tasks', [
            'title' => 'P12打卡分校任务', 'description' => '', 'days' => 7,
            'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+6 days')),
            'creator_id' => 999, 'status' => 1, 'rest_dates' => '[]', 'allow_makeup' => 1,
            'participant_students' => '[]', 'tenant_id' => PT_TENANT, 'campus_id' => $e['branch'],
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $tHead = Db::insert('checkin_tasks', [
            'title' => 'P12打卡总校任务', 'description' => '', 'days' => 7,
            'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+6 days')),
            'creator_id' => 999, 'status' => 1, 'rest_dates' => '[]', 'allow_makeup' => 1,
            'participant_students' => '[]', 'tenant_id' => PT_TENANT, 'campus_id' => $e['head'],
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $GLOBALS['__P12_CHECKIN_IDS'] = [$tBranch, $tHead];

        [, $htmlB] = $httpGet(BASE . '/v2.php?_r=checkin&tenant=demo', $cookieBranch);
        assert_true(str_contains($htmlB, 'P12打卡分校任务'), '分校打卡列表应含本校任务');
        assert_false(str_contains($htmlB, 'P12打卡总校任务'), '分校打卡列表不应含总校任务');

        [, $htmlH] = $httpGet(BASE . '/v2.php?_r=checkin&tenant=demo', $cookieHead);
        assert_true(str_contains($htmlH, 'P12打卡分校任务') && str_contains($htmlH, 'P12打卡总校任务'), '总校长打卡列表应含两校区任务');
    });

    // 带 CSRF 的 POST（先 GET 页面取 token 再提交；公开页匿名会话传独立 cookie）
    $csrfPost = static function (string $pageUrl, string $postUrl, array $data, ?string $cookie) use ($httpGet): array {
        [, $html] = $httpGet($pageUrl, $cookie);
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '页面应含 csrf');
        $ch = curl_init($postUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => $cookie,
            CURLOPT_COOKIEJAR => $cookie, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_POSTFIELDS => http_build_query($data + ['_csrf' => $m[1]]),
        ]);
        $body = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$code, $body];
    };

    test('二期B HTTP：预约表单分校专属（管理隔离+公开页参数化+提交归属+跨校守卫）', function () use ($login, $httpGet, $csrfPost, $cookieBranch, $cookieHead): void {
        $e = $GLOBALS['__P12_E2P'];
        $branch = $e['branch'];
        $suffix = bin2hex(random_bytes(3));
        $mark = '__P12BOOKING__' . $suffix;

        // 1. 分校校长建字段 → 落分校 campus_id
        $login($e['admBranch'], $cookieBranch);
        $create = BASE . '/v2.php?_r=booking/fields/create&tenant=demo';
        [$code] = $csrfPost($create, $create, [
            'field_name' => 'p12bf' . $suffix, 'field_label' => 'P12B分校字段',
            'field_type' => 'text', 'is_required' => '0', 'sort_order' => '0', 'status' => '1',
        ], $cookieBranch);
        assert_same(302, $code, '建字段应 302 回列表');
        $fB = (int)Db::scalar('SELECT id FROM booking_form_fields WHERE field_name = ?', ['p12bf' . $suffix]);
        assert_true($fB > 0, '分校字段应落库');
        assert_same($branch, (int)Db::scalar('SELECT campus_id FROM booking_form_fields WHERE id = ?', [$fB]), '分校建字段应落分校 campus_id');

        // 1.5 预插通用字段（campus_id=0，模拟总校长建）供后续列表与公开页断言
        Db::insert('booking_form_fields', ['field_name' => 'p12bfz' . $suffix, 'field_label' => 'P12B通用字段',
            'field_type' => 'text', 'options' => null, 'is_required' => 0, 'sort_order' => 0, 'status' => 1,
            'tenant_id' => PT_TENANT, 'campus_id' => 0]);

        // 2. 分校管理列表含本校字段与通用字段（口径修正：通用行可见但只读，归总校长管理）
        [, $htmlB] = $httpGet(BASE . '/v2.php?_r=booking&tenant=demo', $cookieBranch);
        assert_true(str_contains($htmlB, 'P12B分校字段'), '分校管理列表应含本校字段');
        assert_true(str_contains($htmlB, 'P12B通用字段'), '分校管理列表应含通用字段（只读展示）');
        assert_true(str_contains($htmlB, '总校管理'), '分校视图下通用字段应显示只读标记');

        // 3. 公开页口径验证（通用字段已于 1.5 预插）
        [, $pubB] = $httpGet(BASE . '/v2.php?_r=booking/submit&tenant=demo&campus=' . $branch, null);
        assert_true(str_contains($pubB, 'P12B分校字段'), '分校公开页应显示分校专属字段');
        assert_true(str_contains($pubB, 'P12B通用字段'), '分校公开页应显示通用字段');
        assert_true(str_contains($pubB, 'name="campus" value="' . $branch . '"'), '分校公开页应回传 campus 隐藏域');
        [, $pubZ] = $httpGet(BASE . '/v2.php?_r=booking/submit&tenant=demo', null);
        assert_false(str_contains($pubZ, 'P12B分校字段'), '无参公开页不应显示分校专属字段');
        assert_true(str_contains($pubZ, 'P12B通用字段'), '无参公开页应显示通用字段');
        [, $pubBad] = $httpGet(BASE . '/v2.php?_r=booking/submit&tenant=demo&campus=99999999', null);
        assert_false(str_contains($pubBad, 'P12B分校字段'), '非法 campus 公开页应回退仅通用字段');

        // 4. 公开提交（带 campus）→ booking_records 落分校
        // 注：demo 库原始通用字段 name/phone 必填，POST 须一并携带，否则必填校验拦截不落库
        $pubCookie = tempnam(sys_get_temp_dir(), 'p12ck_pub');
        [$codeSub] = $csrfPost(
            BASE . '/v2.php?_r=booking/submit&tenant=demo&campus=' . $branch,
            BASE . '/v2.php?_r=booking/submit&tenant=demo',
            ['campus' => (string)$branch, 'name' => 'P12B测试', 'phone' => '13800000000',
                'p12bf' . $suffix => '分校提交', 'p12bfz' . $suffix => $mark],
            $pubCookie
        );
        assert_same(200, $codeSub, '公开提交应 200 成功页');
        $recCampus = (int)Db::scalar('SELECT campus_id FROM booking_records WHERE form_data LIKE ?', ['%' . $mark . '%']);
        assert_same($branch, $recCampus, '带 campus 提交应落分校 campus_id');

        // 5. 无 campus 提交 → 落本租户总校（writeCampus 兜底）
        $mark2 = '__P12BOOKING__' . bin2hex(random_bytes(3));
        $pubCookie2 = tempnam(sys_get_temp_dir(), 'p12ck_pub');
        [$codeSub2] = $csrfPost(
            BASE . '/v2.php?_r=booking/submit&tenant=demo',
            BASE . '/v2.php?_r=booking/submit&tenant=demo',
            ['name' => 'P12B测试', 'phone' => '13800000000', 'p12bfz' . $suffix => $mark2],
            $pubCookie2
        );
        assert_same(200, $codeSub2, '无参公开提交应 200 成功页');
        $headId = (int)Db::scalar('SELECT id FROM tenant_campuses WHERE tenant_id = ? AND is_head = 1 AND status = 1 LIMIT 1', [PT_TENANT]);
        $recHead = (int)Db::scalar('SELECT campus_id FROM booking_records WHERE form_data LIKE ?', ['%' . $mark2 . '%']);
        assert_same($headId, $recHead, '无参提交应落总校 campus_id');

        // 6. 跨校守卫：分校删除通用字段 → 403 且数据完好
        $fZ = (int)Db::scalar('SELECT id FROM booking_form_fields WHERE field_name = ?', ['p12bfz' . $suffix]);
        $delUrl = BASE . '/v2.php?_r=booking/fields/delete/' . $fZ . '&tenant=demo';
        [$codeDel] = $csrfPost(BASE . '/v2.php?_r=booking&tenant=demo', $delUrl, [], $cookieBranch);
        assert_same(403, $codeDel, '分校删除通用字段应 403');
        assert_same(1, (int)Db::scalar('SELECT COUNT(*) FROM booking_form_fields WHERE id = ?', [$fZ]), '通用字段不应被删除');

        // 7. 总校长管理列表含分校与通用字段
        $login($e['admHead'], $cookieHead);
        [, $htmlH] = $httpGet(BASE . '/v2.php?_r=booking&tenant=demo', $cookieHead);
        assert_true(str_contains($htmlH, 'P12B分校字段') && str_contains($htmlH, 'P12B通用字段'), '总校长管理列表应含分校与通用字段');

        // 8. 口径修正：总校长新建字段落 0（全校通用）而非总校 ID，公开页无参可见
        $suffix2 = bin2hex(random_bytes(3));
        $createH = BASE . '/v2.php?_r=booking/fields/create&tenant=demo';
        [$codeH] = $csrfPost($createH, $createH, [
            'field_name' => 'p12bfh' . $suffix2, 'field_label' => 'P12B总校新建字段',
            'field_type' => 'text', 'is_required' => '0', 'sort_order' => '0', 'status' => '1',
        ], $cookieHead);
        assert_same(302, $codeH, '总校长建字段应 302');
        $fH = (int)Db::scalar('SELECT id FROM booking_form_fields WHERE field_name = ?', ['p12bfh' . $suffix2]);
        assert_true($fH > 0, '总校长新建字段应落库');
        assert_same(0, (int)Db::scalar('SELECT campus_id FROM booking_form_fields WHERE id = ?', [$fH]), '总校长新建字段应落 0（通用）');
        [, $pubH] = $httpGet(BASE . '/v2.php?_r=booking/submit&tenant=demo', null);
        assert_true(str_contains($pubH, 'P12B总校新建字段'), '总校长新建字段应出现在无参公开页');

        // 9. 2026-12-17 增量：radio/checkbox 公开页渲染与多选提交落库
        Db::insert('booking_form_fields', ['field_name' => 'p12bfc' . $suffix2, 'field_label' => 'P12B兴趣',
            'field_type' => 'checkbox', 'options' => '["钢琴","围棋","书法"]', 'is_required' => 0,
            'sort_order' => 0, 'status' => 1, 'tenant_id' => PT_TENANT, 'campus_id' => 0]);
        [, $pubRc] = $httpGet(BASE . '/v2.php?_r=booking/submit&tenant=demo', null);
        assert_true(str_contains($pubRc, 'type="checkbox"') && str_contains($pubRc, 'value="钢琴"'), '复选字段应在公开页渲染');
        $pubCookie3 = tempnam(sys_get_temp_dir(), 'p12ck_pub');
        [$codeRc] = $csrfPost(
            BASE . '/v2.php?_r=booking/submit&tenant=demo',
            BASE . '/v2.php?_r=booking/submit&tenant=demo',
            ['name' => 'P12B勾选', 'phone' => '13800000000', 'p12bfc' . $suffix2 => ['钢琴', '书法']],
            $pubCookie3
        );
        assert_same(200, $codeRc, '复选提交应 200');
        $rcVal = (string)Db::scalar('SELECT form_data FROM booking_records WHERE form_data LIKE ?', ['%P12B勾选%']);
        assert_true(str_contains($rcVal, '钢琴，书法'), '复选多选应落「，」连接值');
    });
}

// ================= 二期A：班级通知分校化（class_notices + campus_id） =================

test('二期A 班级通知：写入落操作者校区，管理列表按校区隔离，跨校管理被拒', function (): void {
    // 总校视图写入走 writeCampus()（租户真实总校 is_head=1 LIMIT 1），故此处取真实总校而非自建
    $head = (int)Db::scalar('SELECT id FROM tenant_campuses WHERE tenant_id = ? AND is_head = 1 AND status = 1 LIMIT 1', [PT_TENANT]);
    assert_true($head > 0, 'demo 租户应存在总校');
    $branch = p12Campus('通知支');
    Session::set('role', 3);
    $CAS = '\Plugin\portal\ContentAdminService';

    // 分校校长发通知 → 落分校
    Session::set('campus_id', $branch);
    $err = $CAS::noticeSave(['title' => 'P12分校通知', 'content' => '分校内容', 'status' => '1']);
    assert_same('', $err, '分校通知应发布成功');
    $nBranch = (int)Db::scalar("SELECT id FROM class_notices WHERE tenant_id = ? AND title = 'P12分校通知'", [PT_TENANT]);
    assert_true($nBranch > 0, '分校通知应落库');
    $GLOBALS['__P12_NOTICE_IDS'][] = $nBranch;
    assert_same($branch, (int)Db::scalar('SELECT campus_id FROM class_notices WHERE id = ?', [$nBranch]), '分校通知应落分校 campus_id');

    // 总校长发通知 → 落总校（广播口径）
    Session::set('campus_id', 0);
    $err = $CAS::noticeSave(['title' => 'P12总校通知', 'content' => '总校广播', 'status' => '1']);
    assert_same('', $err, '总校通知应发布成功');
    $nHead = (int)Db::scalar("SELECT id FROM class_notices WHERE tenant_id = ? AND title = 'P12总校通知'", [PT_TENANT]);
    $GLOBALS['__P12_NOTICE_IDS'][] = $nHead;
    assert_same($head, (int)Db::scalar('SELECT campus_id FROM class_notices WHERE id = ?', [$nHead]), '总校通知应落总校 campus_id');

    // 管理列表：分校只见本校；总校长全见
    Session::set('campus_id', $branch);
    $namesB = array_column($CAS::noticeList(), 'title');
    assert_true(in_array('P12分校通知', $namesB, true), '分校通知列表应含本校通知');
    assert_false(in_array('P12总校通知', $namesB, true), '分校通知列表不应含总校通知');
    Session::set('campus_id', 0);
    $namesH = array_column($CAS::noticeList(), 'title');
    assert_true(in_array('P12分校通知', $namesH, true) && in_array('P12总校通知', $namesH, true), '总校长通知列表应含两校区');

    // 跨校管理守卫（同语义 assertVisible）
    Session::set('campus_id', $branch);
    assert_false(CS::assertVisible('class_notices', $nHead), '分校删除总校通知应被拒');
    assert_true(CS::assertVisible('class_notices', $nBranch), '分校管理本校通知应放行');
    Session::set('campus_id', 0);
    assert_true(CS::assertVisible('class_notices', $nHead), '总校长管理总校通知应放行');
});

test('二期A 班级通知：学生只看本校+总校广播，不见他校定向通知', function (): void {
    // 总校长发布的通知经 writeCampus() 落租户真实总校，此处用真实总校模拟
    $head = (int)Db::scalar('SELECT id FROM tenant_campuses WHERE tenant_id = ? AND is_head = 1 AND status = 1 LIMIT 1', [PT_TENANT]);
    assert_true($head > 0, 'demo 租户应存在总校');
    $branch = p12Campus('通知学生支');
    $sHead = p12Student($head, 'P12通知总校生');
    $sBranch = p12Student($branch, 'P12通知分校生');
    // 报课（hasRecharge 前置：grantCourseHours 要求课程真实存在，course_id=0 会被静默拒绝）
    Session::set('role', 3);
    $courseH = p12Course($head);
    $courseB = p12Course($branch);
    foreach ([[$sHead, $head, $courseH['id']], [$sBranch, $branch, $courseB['id']]] as [$stu, $cid, $cou]) {
        Session::set('campus_id', $cid);
        \Plugin\portal\MessageService::grantCourseHours([
            'student_id' => $stu['id'], 'course_id' => $cou, 'hours' => 5.0, 'amount' => 0,
            'operator_id' => 999, 'remark' => 'P12通知准备', 'course_name' => 'P12通知课程',
            'notify_student' => false, 'notify_teacher' => false,
        ]);
    }
    // 直插三条通知：分校定向(置顶) / 总校定向(置顶) / 历史广播(0)
    // unreadNotices 仅取 is_top=1 且未读，故前两条置顶以覆盖未读口径
    $nB = Db::insert('class_notices', ['title' => 'P12支定向', 'content' => '', 'status' => 1, 'is_top' => 1,
        'created_at' => date('Y-m-d H:i:s'), 'tenant_id' => PT_TENANT, 'campus_id' => $branch]);
    $nH = Db::insert('class_notices', ['title' => 'P12总定向', 'content' => '', 'status' => 1, 'is_top' => 1,
        'created_at' => date('Y-m-d H:i:s'), 'tenant_id' => PT_TENANT, 'campus_id' => $head]);
    $nZ = Db::insert('class_notices', ['title' => 'P12广播0', 'content' => '', 'status' => 1, 'is_top' => 0,
        'created_at' => date('Y-m-d H:i:s'), 'tenant_id' => PT_TENANT, 'campus_id' => 0]);
    $GLOBALS['__P12_NOTICE_IDS'] = array_merge($GLOBALS['__P12_NOTICE_IDS'] ?? [], [$nB, $nH, $nZ]);

    $MS = '\Plugin\portal\MessageService';
    $tB = array_column($MS::notices((int)$sBranch['id']), 'title');
    assert_true(in_array('P12支定向', $tB, true), '分校学生应见本校定向通知');
    assert_true(in_array('P12总定向', $tB, true), '分校学生应见总校广播通知');
    assert_true(in_array('P12广播0', $tB, true), '分校学生应见历史广播通知');
    $tH = array_column($MS::notices((int)$sHead['id']), 'title');
    assert_true(in_array('P12总定向', $tH, true) && in_array('P12广播0', $tH, true), '总校学生应见总校定向与广播');
    assert_false(in_array('P12支定向', $tH, true), '总校学生不应见分校定向通知');
    // 未读接口同口径（仅置顶未读）：分校未读应含本校定向与总校广播
    $uB = array_column($MS::unreadNotices((int)$sBranch['id']), 'title');
    assert_true(in_array('P12支定向', $uB, true), '分校未读应含本校定向');
    assert_true(in_array('P12总定向', $uB, true), '分校未读应含总校广播');
    assert_false(in_array('P12支定向', array_column($MS::unreadNotices((int)$sHead['id']), 'title'), true), '总校未读不应含分校定向');
});

// ================= 二期B：预约表单分校专属（booking_form_fields + campus_id） =================

test('二期B 预约表单（服务层）：同名字段跨校区共存，管理可见性按校区隔离', function (): void {
    $branch = p12Campus('预约支');
    $branch2 = p12Campus('预约支2');
    // 复合唯一键 (field_name, campus_id)：同名「name」字段各校区/通用可共存
    $row = ['field_name' => 'p12bfA_name', 'field_label' => 'P12B姓名', 'field_type' => 'text',
        'options' => null, 'is_required' => 0, 'sort_order' => 0, 'status' => 1, 'tenant_id' => PT_TENANT];
    $fB = Db::insert('booking_form_fields', $row + ['campus_id' => $branch]);
    $fZ = Db::insert('booking_form_fields', $row + ['campus_id' => 0]);
    assert_true($fB > 0 && $fZ > 0, '跨校区同名字段应共存');
    $dup = false;
    try {
        Db::insert('booking_form_fields', $row + ['campus_id' => $branch]);
    } catch (\Throwable) {
        $dup = true;
    }
    assert_true($dup, '同校区同名字段应被唯一键拦截');
    // 管理可见性（严格隔离）：分校只管本校；通用字段归总校长；他校互不可管
    Session::set('role', 3);
    Session::set('campus_id', $branch);
    assert_true(CS::assertVisible('booking_form_fields', $fB), '分校应可管理本校字段');
    assert_false(CS::assertVisible('booking_form_fields', $fZ), '分校不应可管理通用字段（归总校长）');
    Session::set('campus_id', $branch2);
    assert_false(CS::assertVisible('booking_form_fields', $fB), '他校不应可管理他校字段');
    Session::set('campus_id', 0);
    assert_true(CS::assertVisible('booking_form_fields', $fZ), '总校长应可管理通用字段');
});

exit(run());
