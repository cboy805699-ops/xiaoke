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
$GLOBALS['__P12_SESSION_CAMPUS'] = $originalCampus = Session::get('campus_id', null);
$GLOBALS['__P12_SESSION_USER'] = $originalUser = Session::get('user_id', null);
$GLOBALS['__P12_SESSION_ROLE'] = $originalRole = Session::get('role', null);

register_shutdown_function(function () use ($originalCampus, $originalUser, $originalRole): void {
    $uids = implode(',', $GLOBALS['__P12_USER_IDS'] ?: [0]);
    $cids = implode(',', $GLOBALS['__P12_CAMPUS_IDS'] ?: [0]);
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    $kcids = implode(',', $GLOBALS['__P12_COURSE_IDS'] ?? [0]);
    if ($kcids !== '0') {
        Db::execute("DELETE FROM courses WHERE id IN ({$kcids})");
    }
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
        'username' => $username, 'password' => password_hash('p12_pass123', PASSWORD_DEFAULT),
        'real_name' => $name, 'role' => 3, 'status' => 1, 'tenant_id' => PT_TENANT,
        'campus_id' => $campusId, 'total_lessons' => 0, 'used_lessons' => 0,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__P12_USER_IDS'][] = $id;
    return ['id' => $id, 'username' => $username];
}

// ================= 1. CampusScope 基座 =================

test('CampusScope：campus=0 总校长 → and/whereStudent 返回空串、writeCampus=0', function (): void {
    Session::set('campus_id', 0);
    assert_same('', CS::and(), '总校 and 应为空串');
    assert_same('', CS::and('s'), '总校带别名 and 应为空串');
    assert_same('', CS::whereStudent('cr'), '总校 whereStudent 应为空串');
    assert_same(0, CS::writeCampus(), '总校写入校区应为 0');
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

test('CampusScope::guard：总校长放行、分校校长跨校区记录拒绝', function (): void {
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
    \App\Auth\Auth::login($branchAdmin['username'], 'p12_pass123');
    assert_same($branch, (int)Session::get('campus_id'), '分校校长重新登录应锁回本校，不残留全部校区');

    // 总校长登录 → session=0 看全部
    Session::set('campus_id', $branch);
    \App\Auth\Auth::login($headAdmin['username'], 'p12_pass123');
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

exit(run());
