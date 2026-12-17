<?php
/**
 * UI 重设计样板页回归（学员列表）。
 *
 * 覆盖：页头唯一 / 图标库接入 / 姓名上屏（username 不再上屏，对齐旧版）/ 排序选中 / wx_ 访客过滤 /
 *       老师仅见关联学员 / 管理员批量软删 / 老师批量删除 403。
 *
 * 运行（先起 8910 与 MySQL）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/ui_sample_test.php
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\http_ready;
use function MiniT\run;
use function MiniT\test;

const UI_TENANT = 1;
const UI_BASE = 'http://127.0.0.1:8910';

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

$GLOBALS['__UI_USER_IDS'] = [];
$GLOBALS['__UI_COOKIES'] = [];
$GLOBALS['__UI_PRODUCT_IDS'] = [];
$GLOBALS['__UI_PROMOTER_IDS'] = [];
register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__UI_USER_IDS'] ?: [0]);
    Db::execute("DELETE FROM student_courses WHERE student_id IN ({$uids}) OR teacher_id IN ({$uids})");
    Db::execute("DELETE FROM course_records WHERE student_id IN ({$uids}) OR teacher_id IN ({$uids})");
    Db::execute("DELETE FROM messages WHERE receiver_id IN ({$uids}) OR sender_id IN ({$uids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    $pids = implode(',', $GLOBALS['__UI_PRODUCT_IDS'] ?: [0]);
    Db::execute("DELETE FROM point_products WHERE id IN ({$pids})");
    $promoterIds = implode(',', $GLOBALS['__UI_PROMOTER_IDS'] ?: [0]);
    Db::execute("DELETE FROM promoters WHERE id IN ({$promoterIds})");
    foreach ($GLOBALS['__UI_COOKIES'] as $file) {
        @unlink($file);
    }
});

function uiUser(int $role, string $username, string $realName, int $tenantId = UI_TENANT): array
{
    Db::execute(
        'INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())',
        [$username, password_hash(\MiniT\test_pass('ui', 'ui_pass123'), PASSWORD_DEFAULT), $realName, $role, $tenantId]
    );
    $id = (int)Db::scalar('SELECT id FROM users WHERE username = ?', [$username]);
    $GLOBALS['__UI_USER_IDS'][] = $id;
    return ['id' => $id, 'username' => $username];
}

function uiHttp(string $jar, string $method, string $url, array $post = []): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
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

function uiLogin(string $jar, string $username, string $tenantSlug = 'demo'): void
{
    [, $html] = uiHttp($jar, 'GET', UI_BASE . '/v2.php?_r=auth/login&tenant=' . $tenantSlug);
    assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '登录页应含 csrf');
    [$code] = uiHttp($jar, 'POST', UI_BASE . '/v2.php?_r=auth/login&tenant=' . $tenantSlug, [
        '_csrf' => $m[1], 'username' => $username, 'password' => \MiniT\test_pass('ui', 'ui_pass123'),
    ]);
    assert_same(302, $code, '登录应 302');
}

if (!http_ready(UI_BASE . '/v2.php?_r=portal/home')) {
    fwrite(STDERR, "测试服务器未就绪（8910），本套件需要 HTTP，终止\n");
    exit(1);
}

$uniq = substr((string)microtime(true), -6);
$admin = uiUser(3, 'ui_admin_' . $uniq, 'UI管理员');
$teacher = uiUser(2, 'ui_teacher_' . $uniq, 'UI老师');
$linked = uiUser(1, 'ui_linked_' . $uniq, 'UI关联学员');
$other = uiUser(1, 'ui_other_' . $uniq, 'UI其他学员');
$guest = uiUser(1, 'wx_ui_guest_' . $uniq, 'UI访客');
Db::execute(
    'INSERT INTO student_courses (student_id, course_id, teacher_id, tenant_id) VALUES (?, 1, ?, ?)',
    [$linked['id'], $teacher['id'], UI_TENANT]
);

$adminJar = tempnam(sys_get_temp_dir(), 'uiadmin');
$teacherJar = tempnam(sys_get_temp_dir(), 'uiteacher');
$studentJar = tempnam(sys_get_temp_dir(), 'uistudent');
$GLOBALS['__UI_COOKIES'] = [$adminJar, $teacherJar, $studentJar];
uiLogin($adminJar, $admin['username']);
uiLogin($teacherJar, $teacher['username']);
uiLogin($studentJar, $linked['username']);

// 积分功能在 demo 套餐（plan 1）未开通，改用已开通 points.shop 的租户
$pointsSlug = (string)Db::scalar(
    'SELECT t.slug FROM tenants t JOIN plan_features pf ON pf.plan_id = t.plan_id '
    . 'JOIN features f ON f.id = pf.feature_id WHERE f.code = ? ORDER BY t.id LIMIT 1',
    ['points.shop']
);
$pointsTenantId = (int)Db::scalar('SELECT id FROM tenants WHERE slug = ?', [$pointsSlug]);
$pointsAdmin = uiUser(3, 'ui_padmin_' . $uniq, 'UI积分管理员', $pointsTenantId);
$pointsStudent = uiUser(1, 'ui_pstudent_' . $uniq, 'UI积分学员', $pointsTenantId);
$pointsAdminJar = tempnam(sys_get_temp_dir(), 'uipadmin');
$pointsStudentJar = tempnam(sys_get_temp_dir(), 'uipstudent');
$GLOBALS['__UI_COOKIES'][] = $pointsAdminJar;
$GLOBALS['__UI_COOKIES'][] = $pointsStudentJar;
uiLogin($pointsAdminJar, $pointsAdmin['username'], $pointsSlug);
uiLogin($pointsStudentJar, $pointsStudent['username'], $pointsSlug);
Db::execute(
    'INSERT INTO point_products (name, image_path, points, stock, status, tenant_id) VALUES (?, ?, 10, 5, 1, ?)',
    ['UI测试商品' . $uniq, '', $pointsTenantId]
);
$GLOBALS['__UI_PRODUCT_IDS'][] = (int)Db::scalar('SELECT LAST_INSERT_ID()');
Db::execute(
    'INSERT INTO promoters (name, phone, username, password, code, commission_type, commission_value, status, tenant_id) '
    . 'VALUES (?, ?, ?, ?, ?, 1, 10.00, 1, ?)',
    ['UI推广人' . $uniq, '13800000000', 'ui_promoter_' . $uniq, password_hash(\MiniT\test_pass('ui', 'ui_pass123'), PASSWORD_DEFAULT), 'UIP' . strtoupper(substr($uniq, -5)), $pointsTenantId]
);
$GLOBALS['__UI_PROMOTER_IDS'][] = (int)Db::scalar('SELECT LAST_INSERT_ID()');

test('样板页：单一页头 + 图标库 + 用户名可见', function () use ($adminJar, $linked) {
    [$code, $html] = uiHttp($adminJar, 'GET', UI_BASE . '/v2.php?_r=student&tenant=demo');
    assert_same(200, $code, '学员列表应 200');
    // R3-1（qa 阻断修复复核）：学员列表页头已对齐旧版 page-title-box 形态，断言目标串同步
    assert_same(1, substr_count($html, 'class="page-title-box'), '页头只能渲染一次（旧版 page-title-box 形态）');
    assert_true(str_contains($html, '/assets/portal/css/fontawesome/css/all.min.css'), '应加载图标字体');
    // R3-1（qa 阻断修复复核）：旧版列表行仅显示 real_name+手机副行，username 不再上屏——改为断言正确行为
    assert_true(str_contains($html, 'UI关联学员'), '学员姓名应保留在列表行');
    assert_false_ui(str_contains($html, $linked['username']), 'username 不再上屏（对齐旧版，列表行仅姓名+手机副行）');
    assert_true(str_contains($html, 'class="xk-footer-nav footer-nav'), '应含统一形态的底部导航');
    assert_false_ui(str_contains($html, 'class="xk-nav-link"'), '不应再有头部导航链接');
    // R3-0A（qa §3.4）：顶栏还原后旧 header 仍无导航链接（上断言保留），新增顶栏正断言
    assert_true(str_contains($html, 'class="header admin-header'), '应含旧版形态的蓝色顶栏');
    assert_true(str_contains($html, 'class="school-name'), '顶栏应含机构/校区名');
    assert_true(str_contains($html, 'fa-bell'), '顶栏应含消息铃铛图标');
    assert_true(str_contains($html, 'fa-sliders'), '顶栏应含管理设置图标');
    // 菜单来自 menus.role_type=2（与旧版同源）；固定 5 槽，任何租户都恰好 5 项
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '底栏应恰好 5 项');
    foreach (['学生管理', '课程管理', '消息'] as $label) {
        assert_true(str_contains($html, '>' . $label . '</span>'), "底栏应含菜单「{$label}」");
    }
});

test('样板页：排序与搜索参数回显', function () use ($adminJar) {
    [$code, $html] = uiHttp($adminJar, 'GET', UI_BASE . '/v2.php?_r=student&tenant=demo&sort=remaining_asc&search=UI');
    assert_same(200, $code, '排序列表应 200');
    assert_true(str_contains($html, 'value="remaining_asc" selected'), '课时升序应选中');
    assert_true(str_contains($html, 'value="UI"'), '搜索词应回显');
});

test('样板页：管理员可见全部正式学员，排除 wx_ 访客', function () use ($adminJar, $other, $guest) {
    [, $html] = uiHttp($adminJar, 'GET', UI_BASE . '/v2.php?_r=student&tenant=demo&search=ui_');
    // R3-1（qa 阻断修复复核）：页面不再渲染 username，以 real_name 作为可见性目标串（语义不变）
    assert_true(str_contains($html, 'UI其他学员'), '管理员应见其他学员');
    assert_false_ui(str_contains($html, 'UI访客'), 'wx_ 访客不应出现在正式学员列表');
});

test('样板页：老师仅见自己关联学员且无批量操作', function () use ($teacherJar, $linked, $other) {
    [, $html] = uiHttp($teacherJar, 'GET', UI_BASE . '/v2.php?_r=student&tenant=demo&search=ui_');
    assert_true(str_contains($html, 'UI关联学员'), '老师应见关联学员');
    assert_false_ui(str_contains($html, 'UI其他学员'), '老师不应见非关联学员');
    assert_false_ui(str_contains($html, 'id="batchForm"'), '老师不应看到批量删除表单');
});

test('样板页：管理员批量软删（进入回收站）', function () use ($adminJar, $other) {
    [, $html] = uiHttp($adminJar, 'GET', UI_BASE . '/v2.php?_r=student&tenant=demo');
    assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '列表应含 csrf');
    [$code] = uiHttp($adminJar, 'POST', UI_BASE . '/v2.php?_r=student/batch-delete&tenant=demo', [
        '_csrf' => $m[1], 'student_ids' => [$other['id']],
    ]);
    assert_same(302, $code, '批量删除应 302');
    assert_same(-1, (int)Db::scalar('SELECT status FROM users WHERE id = ?', [$other['id']]), '应软删为 status=-1');
    assert_true((string)Db::scalar('SELECT deleted_at FROM users WHERE id = ?', [$other['id']]) !== '', '应写 deleted_at');
});

test('样板页：老师批量删除返回 403', function () use ($teacherJar, $linked) {
    // 老师列表不渲染批量表单（本身即权限收敛），直接从 Teacher 角色 POST 验证服务端守卫
    [$code] = uiHttp($teacherJar, 'POST', UI_BASE . '/v2.php?_r=student/batch-delete&tenant=demo', [
        'student_ids' => [$linked['id']],
    ]);
    assert_same(403, $code, '老师批量删除应由 adminOnly 守卫拒绝');
    assert_same(1, (int)Db::scalar('SELECT status FROM users WHERE id = ?', [$linked['id']]), '学员状态不应改变');
});

test('课程页：单一页头 + 旧版字段与入口保留', function () use ($adminJar) {
    [$code, $html] = uiHttp($adminJar, 'GET', UI_BASE . '/v2.php?_r=course&tenant=demo');
    assert_same(200, $code, '课程页应 200');
    assert_same(1, substr_count($html, 'class="xk-page-head"'), '课程页页头应唯一');
    foreach (['新增课程', '新增续费包', '消课记录', '消课录入', '学生充值', '上课时间', '课时备份', '课程名称', '老师', '学员数'] as $needle) {
        assert_true(str_contains($html, $needle), "课程页应保留「{$needle}」");
    }
});

test('老师页：单一页头 + 旧版字段与分页链接保留', function () use ($adminJar) {
    [$code, $html] = uiHttp($adminJar, 'GET', UI_BASE . '/v2.php?_r=system/teachers&tenant=demo');
    assert_same(200, $code, '老师页应 200');
    assert_same(1, substr_count($html, 'class="xk-page-head"'), '老师页页头应唯一');
    foreach (['添加老师', '姓名', '用户名', '手机号', '邮箱', '入职时间'] as $needle) {
        assert_true(str_contains($html, $needle), "老师页应保留「{$needle}」");
    }
    assert_true(str_contains($html, 'class="tl-search-field'), '老师页应为旧版 tl-* 白卡搜索形态（R3-5）');
    assert_true(str_contains($html, 'class="tl-card'), '老师页应为旧版 tl-* 白卡列表形态（R3-5）');
    // R3-1（qa 阻断修复复核）：分页对齐旧版 renderPagination（functions.php:3799，totalPages<=1 不渲染，
    // 多页为首页/尾页+页码下拉形态，旧版本就无「共N条」文案）。demo 仅 2 名老师（单页），
    // 故断言：单页无「共N条」残留 + 若渲染分页必为旧版形态（多页形态另由 qa 探针实测）。
    assert_false_ui(str_contains($html, '共 ') && str_contains($html, '条'), '单页不应渲染「共N条」分页文案（对齐旧版）');
    if (str_contains($html, 'class="pagination"')) {
        assert_true(str_contains($html, 'pagination-jump-select'), '多页时应为旧版页码下拉形态');
    }
});

test('系统设置页：单一页头 + 旧版信息结构保留', function () use ($adminJar) {
    [$code, $html] = uiHttp($adminJar, 'GET', UI_BASE . '/v2.php?_r=system/settings&tenant=demo');
    assert_same(200, $code, '系统设置页应 200');
    assert_same(1, substr_count($html, 'class="xk-page-head"'), '设置页页头应唯一');
    foreach (['基础设置', '网站名称', '机构 LOGO', '页尾版权信息', '机构登录地址', '快捷入口', '小程序机构入口', '界面皮肤'] as $needle) {
        assert_true(str_contains($html, $needle), "设置页应保留「{$needle}」");
    }
    assert_true(str_contains($html, 'class="setting-card'), '设置页应为旧版 setting-card 形态（R3-5）');
    assert_true(str_contains($html, 'skin%2Fsave') || str_contains($html, 'skin/save'), '设置页应保留皮肤卡表单（R3-5 勿破坏）');
});

test('底栏统一：管理端与学员端共用同一份样式和结构', function () use ($adminJar, $studentJar) {
    [, $adminHtml] = uiHttp($adminJar, 'GET', UI_BASE . '/v2.php?_r=student&tenant=demo');
    [, $studentHtml] = uiHttp($studentJar, 'GET', UI_BASE . '/v2.php?_r=portal/message/list&tenant=demo');
    foreach (['管理端' => $adminHtml, '学员端' => $studentHtml] as $side => $html) {
        assert_true(str_contains($html, '/assets/portal/css/footer-nav.css'), "{$side}应加载统一底栏样式");
        assert_true(str_contains($html, 'class="xk-footer-nav footer-nav'), "{$side}底栏应使用统一 class");
        assert_true(str_contains($html, 'class="xk-footer-item footer-item'), "{$side}底栏项应使用统一 class");
        assert_same(5, substr_count($html, 'class="xk-footer-item'), "{$side}底栏应恰好 5 项");
    }
    assert_true(str_contains($studentHtml, '>作业提交</span>'), '学员端底栏应显示学员菜单');
    assert_false_ui(str_contains($studentHtml, '>学生管理</span>'), '学员端不应显示管理端菜单');
});

test('底栏统一：学员端我的作业页不再误用管理端底栏', function () use ($studentJar) {
    [$code, $html] = uiHttp($studentJar, 'GET', UI_BASE . '/v2.php?_r=homework/mine&tenant=demo');
    assert_same(200, $code, '我的作业页应 200');
    assert_true(str_contains($html, '/assets/portal/css/footer-nav.css'), '应加载统一底栏样式');
    assert_true(str_contains($html, '>作业提交</span>'), '应显示学员端「作业提交」');
    assert_false_ui(str_contains($html, '>学生管理</span>'), '不应显示管理端「学生管理」');
});

test('底栏固定 5 槽：菜单不足的租户自动补齐', function () {
    $slug = (string)Db::scalar(
        'SELECT slug FROM tenants WHERE id <> ? AND slug <> ? ORDER BY id LIMIT 1',
        [UI_TENANT, 'demo']
    );
    if ($slug === '') {
        return;
    }
    assert_true(TenantResolver::activateTenant($slug), '应能激活备用租户 ' . $slug);
    try {
        assert_same(5, count(\Plugin\portal\PortalService::footerMenus()), '学员端应补齐到 5 项');
        assert_same(5, count(\Plugin\portal\PortalService::adminFooterMenus()), '管理端应 5 项');
    } finally {
        TenantResolver::activateTenant('demo');
    }
});

test('积分商城：学员端布局、5 项底栏与兑换入口保留', function () use ($pointsStudentJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsStudentJar, 'GET', UI_BASE . '/v2.php?_r=points/shop&tenant=' . $pointsSlug);
    assert_same(200, $code, '积分商城应 200');
    assert_true(str_contains($html, '/assets/portal/css/footer-nav.css'), '应加载统一底栏样式');
    assert_true(str_contains($html, '/assets/portal/css/points-pages.css'), '应加载积分页样式');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '学员端底栏应恰好 5 项');
    foreach (['我的积分', '查看积分明细', '可兑换商品'] as $needle) {
        assert_true(str_contains($html, $needle), "积分商城应保留「{$needle}」");
    }
    assert_false_ui(str_contains($html, 'border="1"'), '不应保留旧版裸表格');
});

test('我的积分：学员端布局与流水字段保留', function () use ($pointsStudentJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsStudentJar, 'GET', UI_BASE . '/v2.php?_r=points/mine&tenant=' . $pointsSlug);
    assert_same(200, $code, '我的积分应 200');
    assert_true(str_contains($html, 'class="pts-hero-balance"'), '应展示新版余额卡');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '学员端底栏应恰好 5 项');
    foreach (['当前余额', '去商城兑换', '积分来源汇总', '积分流水（最近 100 条）'] as $needle) {
        assert_true(str_contains($html, $needle), "我的积分应保留「{$needle}」");
    }
});

test('积分管理：管理端布局与字段保留', function () use ($pointsAdminJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=points&tenant=' . $pointsSlug);
    assert_same(200, $code, '积分管理应 200');
    assert_true(str_contains($html, 'class="xk-card'), '应接入管理端设计系统');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '管理端底栏应恰好 5 项');
    foreach (['商品管理', '姓名', '用户名', '手机号', '当前积分', '积分明细 / 调整'] as $needle) {
        assert_true(str_contains($html, $needle), "积分管理应保留「{$needle}」");
    }
});

test('积分商品：管理端布局与增删改入口保留', function () use ($pointsAdminJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=points/products&tenant=' . $pointsSlug);
    assert_same(200, $code, '商品管理应 200');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '管理端底栏应恰好 5 项');
    foreach (['新增商品', '商品图', '所需积分', '库存', '上架', '下架', '删除'] as $needle) {
        assert_true(str_contains($html, $needle), "商品管理应保留「{$needle}」");
    }
});

test('积分商品：上下架与删除入口走已登记路由', function () use ($pointsAdminJar, $pointsSlug) {
    $pid = (int)Db::scalar('SELECT id FROM point_products WHERE name LIKE ? ORDER BY id DESC LIMIT 1', ['UI测试商品%']);
    assert_true($pid > 0, '应找到测试商品');
    [$code] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=points/products/toggle/' . $pid . '&tenant=' . $pointsSlug);
    assert_same(302, $code, '下架请求应 302');
    assert_same(0, (int)Db::scalar('SELECT status FROM point_products WHERE id = ?', [$pid]), '商品应下架');
    // 2026-12-14 白2：GET delete 现要求 _csrf；页面表单 token 由 _layout JS 动态补，
    // 静态源码以删除链接携带 token（与真实点击行为一致），直接从链接提取
    [, $plist] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=points/products&tenant=' . $pointsSlug);
    assert_true((bool)preg_match('#products(?:%2F|/)delete(?:%2F|/)' . $pid . '[^"\']*?_csrf=([0-9a-f]+)#', $plist, $ptk), '商品删除链接应携带 _csrf');
    [$code] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=points/products/delete/' . $pid . '&tenant=' . $pointsSlug . '&_csrf=' . $ptk[1]);
    assert_same(302, $code, '删除请求应 302');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM point_products WHERE id = ?', [$pid]), '商品应删除');
});

test('推广学员端：分销中心接入门户布局与统一底栏', function () use ($pointsStudentJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsStudentJar, 'GET', UI_BASE . '/v2.php?_r=referral/code&tenant=' . $pointsSlug);
    assert_same(200, $code, '分销中心应 200');
    assert_true(str_contains($html, '/assets/portal/css/referral-pages.css'), '应加载推广页样式');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '底栏应恰好 5 项');
    foreach (['分销中心', '我的推荐码', '复制推荐码', '推荐记录'] as $needle) {
        assert_true(str_contains($html, $needle), "分销中心应保留「{$needle}」");
    }
    assert_false_ui(str_contains($html, 'style="border:1px solid #ddd'), '不应保留旧版内联边框');
});

test('推广学员端：奖励明细与推荐列表保留字段', function () use ($pointsStudentJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsStudentJar, 'GET', UI_BASE . '/v2.php?_r=referral/commissions&tenant=' . $pointsSlug);
    assert_same(200, $code, '奖励明细应 200');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '底栏应恰好 5 项');
    foreach (['奖励明细', '佣金余额', '奖励记录'] as $needle) {
        assert_true(str_contains($html, $needle), "奖励明细应保留「{$needle}」");
    }
    [$code, $html] = uiHttp($pointsStudentJar, 'GET', UI_BASE . '/v2.php?_r=referral/list&tenant=' . $pointsSlug);
    assert_same(200, $code, '推荐列表应 200');
    foreach (['推荐记录', '返回分销中心'] as $needle) {
        assert_true(str_contains($html, $needle), "推荐列表应保留「{$needle}」");
    }
});

test('推广学员端：提现申请与提现记录保留字段', function () use ($pointsStudentJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsStudentJar, 'GET', UI_BASE . '/v2.php?_r=referral/withdraw&tenant=' . $pointsSlug);
    assert_same(200, $code, '提现申请应 200');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '底栏应恰好 5 项');
    foreach (['申请提现', '可提现余额', '我的提现', '奖励明细'] as $needle) {
        assert_true(str_contains($html, $needle), "提现申请应保留「{$needle}」");
    }
    [$code, $html] = uiHttp($pointsStudentJar, 'GET', UI_BASE . '/v2.php?_r=referral/withdraw-list&tenant=' . $pointsSlug);
    assert_same(200, $code, '提现记录应 200');
    assert_true(str_contains($html, '我的提现'), '提现记录标题应保留');
    assert_true(str_contains($html, '申请提现'), '提现记录入口应保留');
});

test('推广管理端：推广明细与佣金设置接入设计系统', function () use ($pointsAdminJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=referral/details&tenant=' . $pointsSlug);
    assert_same(200, $code, '推广明细应 200');
    assert_true(str_contains($html, 'class="xk-card'), '应接入管理端设计系统');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '底栏应恰好 5 项');
    foreach (['推荐关系', '用户佣金', '推广人佣金', '推荐记录'] as $needle) {
        assert_true(str_contains($html, $needle), "推广明细应保留「{$needle}」");
    }
    [$code, $html] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=referral/settings&tenant=' . $pointsSlug);
    assert_same(200, $code, '佣金设置应 200');
    foreach (['学生推荐奖励', '老师推荐佣金', '保存设置', '佣金规则说明'] as $needle) {
        assert_true(str_contains($html, $needle), "佣金设置应保留「{$needle}」");
    }
});

test('推广管理端：提现审核与推广人管理保留操作入口', function () use ($pointsAdminJar, $pointsSlug) {
    [$code, $html] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=referral/withdraw-review&tenant=' . $pointsSlug);
    assert_same(200, $code, '提现审核应 200');
    foreach (['待审核', '待打款', '已处理', '返回'] as $needle) {
        assert_true(str_contains($html, $needle), "提现审核应保留「{$needle}」");
    }
    assert_true(str_contains($html, '_r=referral%2Fsettings') || str_contains($html, '_r=referral/settings'), '提现审核应保留佣金设置入口');
    [$code, $html] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=referral/promoters&tenant=' . $pointsSlug);
    assert_same(200, $code, '推广人管理应 200');
    assert_same(5, substr_count($html, 'class="xk-footer-item'), '底栏应恰好 5 项');
    foreach (['添加推广人', '推荐码', '推荐人数', '待核销佣金', '核销', '删除'] as $needle) {
        assert_true(str_contains($html, $needle), "推广人管理应保留「{$needle}」");
    }
    [$code, $html] = uiHttp($pointsAdminJar, 'GET', UI_BASE . '/v2.php?_r=referral/promoters/add&tenant=' . $pointsSlug);
    assert_same(200, $code, '添加推广人应 200');
    foreach (['账号信息', '佣金类型', '课时奖励', '保存'] as $needle) {
        assert_true(str_contains($html, $needle), "推广人表单应保留「{$needle}」");
    }
});

function assert_false_ui(bool $cond, string $msg): void
{
    \MiniT\assert_true(!$cond, $msg);
}

exit(run());
