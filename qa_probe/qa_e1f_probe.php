<?php
/**
 * QA-E1F 探针：底栏当前页高亮 / 消息红点 / profile-user_center 互认（E1 缺口单回归）。
 *
 * 修复对照（逐行旧版依据）：
 *  - 旧 templates/admin_footer.php:18-47      → 新 _admin_layout.php admin_layout_footer_nav()
 *  - 旧 modules/functions.php:3160-3240       → 新 PortalPlugin::adminFooterActive()
 *  - 旧 modules/functions.php:2240-2247       → 消息红点判定（key 或 action=message_list）
 *  - 旧 templates/student_footer.php:14-18    → 新 _layout.php portal_layout_footer /
 *                                                _admin_layout.php admin_layout_student_footer_nav
 *  - 旧 pages/index.php:1193-1194             → 管理宫格页（portal/admin-home）显式不高亮
 *
 * 数据约束：自建数据一律 ui_e1f_ 前缀，shutdown 自清；不触碰其他探针数据。
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/qa_e1f_probe.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;

const E1F_BASE = 'http://127.0.0.1:8910';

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

$fails = 0;
$cases = 0;
function e1f_check(bool $cond, string $msg): void
{
    global $fails, $cases;
    $cases++;
    if ($cond) {
        echo "  ✓ {$msg}\n";
    } else {
        $fails++;
        echo "  ✗ {$msg}\n";
    }
}

$GLOBALS['__E1F_USER_IDS'] = [];
$GLOBALS['__E1F_COURSE_LINK'] = 0;
register_shutdown_function(function (): void {
    $ids = implode(',', $GLOBALS['__E1F_USER_IDS'] ?: [0]);
    try {
        Db::execute("DELETE FROM messages WHERE receiver_id IN ({$ids}) OR sender_id IN ({$ids})");
        Db::execute("DELETE FROM student_courses WHERE student_id IN ({$ids}) OR teacher_id IN ({$ids})");
        Db::execute("DELETE FROM users WHERE id IN ({$ids})");
    } catch (\Throwable $e) {
        // 清理失败不影响结论输出
    }
});

function e1f_http(string $jar, string $url, array $post = []): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($post) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

/** 取 302 的 Location（不跟随），用于验证管理端旧路由已回规范路由。 */
function e1f_redirect_location(string $jar, string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $location = '';
    if (preg_match('~^Location:\s*(.+)$~mi', $raw, $m)) {
        $location = trim($m[1]);
    }
    return [$code, $location];
}

function e1f_login(string $jar, string $username): void
{
    [, $html] = e1f_http($jar, E1F_BASE . '/v2.php?_r=auth/login&tenant=demo');
    if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
        fwrite(STDERR, "登录页无 csrf\n");
        exit(1);
    }
    [$code] = e1f_http($jar, E1F_BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1], 'username' => $username, 'password' => 'ui_e1f_pass',
    ]);
    if ($code !== 302) {
        fwrite(STDERR, "登录 {$username} 应 302，实际 {$code}\n");
        exit(1);
    }
}

/** 解析统一底栏：返回 [ ['class'=>..., 'name'=>..., 'html'=>...] ]（按出现序） */
function e1f_footer_items(string $html): array
{
    $out = [];
    if (preg_match_all('~<a href="[^"]*" class="xk-footer-item footer-item([^"]*)">(.*?)</a>~s', $html, $ms, PREG_SET_ORDER)) {
        foreach ($ms as $m) {
            $name = '';
            if (preg_match('~<span>([^<]*)</span>~', $m[2], $n)) {
                $name = $n[1];
            }
            $out[] = ['class' => $m[1], 'name' => $name, 'html' => $m[0]];
        }
    }
    return $out;
}

function e1f_active_names(array $items): array
{
    $names = [];
    foreach ($items as $it) {
        if (str_contains($it['class'], 'is-active') || preg_match('~(^|\s)active(\s|$)~', $it['class'])) {
            $names[] = $it['name'];
        }
    }
    return $names;
}

// ---- 自建账号（ui_e1f_ 前缀，shutdown 自清） ----
$uniq = substr((string)microtime(true), -6);
Db::execute(
    'INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES (?, ?, ?, 3, 1, 1, NOW())',
    ['ui_e1f_admin_' . $uniq, password_hash('ui_e1f_pass', PASSWORD_DEFAULT), 'E1F管理员']
);
$adminId = (int)Db::scalar('SELECT id FROM users WHERE username = ?', ['ui_e1f_admin_' . $uniq]);
Db::execute(
    'INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES (?, ?, ?, 1, 1, 1, NOW())',
    ['ui_e1f_student_' . $uniq, password_hash('ui_e1f_pass', PASSWORD_DEFAULT), 'E1F学员']
);
$studentId = (int)Db::scalar('SELECT id FROM users WHERE username = ?', ['ui_e1f_student_' . $uniq]);
$GLOBALS['__E1F_USER_IDS'] = [$adminId, $studentId];
// 取 demo 租户一个真实在售课程（旧库无 id=1 课程）
$courseId = (int)Db::scalar('SELECT id FROM courses WHERE tenant_id = 1 AND status = 1 ORDER BY id LIMIT 1');
Db::execute('INSERT INTO student_courses (student_id, course_id, teacher_id, tenant_id) VALUES (?, ?, ?, 1)', [$studentId, $courseId, $adminId]);

$adminJar = tempnam(sys_get_temp_dir(), 'e1fadmin');
$studentJar = tempnam(sys_get_temp_dir(), 'e1fstudent');
e1f_login($adminJar, 'ui_e1f_admin_' . $uniq);
e1f_login($studentJar, 'ui_e1f_student_' . $uniq);

// ================= 单元层：footerMenuAction / adminFooterActive =================
echo "— 单元：footerMenuAction（E1 病灶 2：编码斜杠截断）\n";
e1f_check(\Plugin\portal\PortalService::footerMenuAction('/v2.php?_r=portal%2Fhome') === 'home', '_r=portal%2Fhome → home（修复前恒 ""）');
e1f_check(\Plugin\portal\PortalService::footerMenuAction('/v2.php?_r=portal%2Fmessage%2Flist') === 'message_list', '_r=portal%2Fmessage%2Flist → message_list');
e1f_check(\Plugin\portal\PortalService::footerMenuAction('/v2.php?_r=student') === 'student_list', '_r=student → student_list');
e1f_check(\Plugin\portal\PortalService::footerMenuAction('/v2.php?_r=course%2Flist') === 'course_list', '_r=course%2Flist → course_list');
e1f_check(\Plugin\portal\PortalService::footerMenuAction('/v2.php?_r=portal%2Fadmin-home') === 'index', '_r=portal%2Fadmin-home → index（宫格归并，portal/home 才是首页）');
e1f_check(\Plugin\portal\PortalService::footerMenuAction('index.php?action=course_record_add') === 'course_record_add', '旧式 URL 直提 action 不回归');
e1f_check(\Plugin\portal\PortalService::footerMenuAction('/v2.php?_r=course') === 'course_list', '_r=course → course_list（管理端规范路由高亮同源）');

echo "— 单元：course_list 双角色规范路由（管理端 course / 学员 course/list）\n";
$_e1fRoleBak = \App\Auth\Session::get('role');
\App\Auth\Session::set('role', 3);
e1f_check(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=course_list') === \App\Tenant\TenantResolver::url('course'), '管理员：course_list → course（管理端课程管理页）');
\App\Auth\Session::set('role', 2);
e1f_check(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=course_list') === \App\Tenant\TenantResolver::url('course'), '老师：course_list → course（管理端课程管理页）');
\App\Auth\Session::set('role', 1);
e1f_check(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=course_list') === \App\Tenant\TenantResolver::url('course/list'), '学员：course_list → course/list（购买课程页）');
if ($_e1fRoleBak === null) {
    \App\Auth\Session::forget('role');
} else {
    \App\Auth\Session::set('role', $_e1fRoleBak);
}

echo "— 单元：currentAction（E1 病灶 3：admin-home 归并 + 占位符路由精确匹配）\n";
$_GET['_r'] = 'portal/admin-home';
e1f_check(\Plugin\portal\PortalPlugin::currentAction() === 'index', 'portal/admin-home → index（宫格页，portal/home 才是首页）');
$_GET['_r'] = 'portal/home';
e1f_check(\Plugin\portal\PortalPlugin::currentAction() === 'home', 'portal/home → home');
$_GET['_r'] = 'course/mine/5';
e1f_check(\Plugin\portal\PortalPlugin::currentAction() === 'my_course_detail', 'course/mine/5 → my_course_detail（不再被前缀吞并为 my_courses）');
$_GET['_r'] = 'course/mine';
e1f_check(\Plugin\portal\PortalPlugin::currentAction() === 'my_courses', 'course/mine → my_courses');
$_GET['_r'] = 'referral/withdraw-list';
e1f_check(\Plugin\portal\PortalPlugin::currentAction() === 'commission_withdraw_list', 'referral/withdraw-list 不被 withdraw 前缀吞并（既有修复不回退）');
$_GET['_r'] = 'student/detail/5';
e1f_check(\Plugin\portal\PortalPlugin::currentAction() === 'student_detail', 'student/detail/5 → student_detail');

echo "— 单元：adminFooterActive（E1 病灶 3：逐行移植旧 resolveAdminFooterActive）\n";
$_GET['_r'] = 'student';
e1f_check(\Plugin\portal\PortalPlugin::adminFooterActive() === 'students', 'student_list → students');
$_GET['_r'] = 'course/record-add';
e1f_check(\Plugin\portal\PortalPlugin::adminFooterActive() === 'courses', 'course_record_add → courses');
$_GET['_r'] = 'portal/admin-home';
e1f_check(\Plugin\portal\PortalPlugin::adminFooterActive() === '', 'index（管理宫格）→ 空（portal/home 才是首页，宫格页底栏不高亮，旧 pages/index.php:1194 同源）');
$_GET['_r'] = 'system/teachers';
e1f_check(\Plugin\portal\PortalPlugin::adminFooterActive() === 'home', 'teacher_list → home（旧 map teacher_list 归 home 组，修复前误归 settings）');
e1f_check(\Plugin\portal\PortalPlugin::adminFooterActive('user_center') === 'profile', '互认：user_center → profile（旧 admin_footer.php:20-21 别名）');
e1f_check(\Plugin\portal\PortalPlugin::adminFooterActive('profile') === 'profile', '互认：profile → profile');
$_GET['_r'] = 'x';

echo "— HTTP：管理端底栏（真实 DB 菜单源 role_type=2）\n";
[$code, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=student&tenant=demo');
e1f_check($code === 200, '学生列表 200');
$items = e1f_footer_items($html);
e1f_check(count($items) === 5, '底栏 5 项（实际 ' . count($items) . '）');
e1f_check(e1f_active_names($items) === ['学生管理'], '【高亮1】学生列表页 → 仅「学生管理」active（修复前恒无）');

[$code, $location] = e1f_redirect_location($adminJar, E1F_BASE . '/v2.php?_r=course%2Flist&tenant=demo');
e1f_check($code === 302 && preg_match('~[?&]_r=course(?:&|$)~', $location) === 1, '管理端直访 course/list → 302 回规范 course 路由（不再挂学员底栏）');

[$code, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=course&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === ['课程管理'], '【高亮2】管理端课程管理页（_r=course，管理菜单源）→ 「课程管理」active');

[$code, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=course%2Frecord-add&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === ['课程管理'], '【高亮3】销课录入页 → 「课程管理」active（旧 activePage=courses + strpos action=course_list）');

[$code, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=student%2Fdetail%2F' . $studentId . '&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === ['学生管理'], '【高亮4】学员详情页归并 → 「学生管理」active');

[$code, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=system%2Fteachers&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === ['功能管理'], '【高亮5】老师管理页（home 组）→ 「功能管理」active（旧 strpos action=index）');

[$code, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=portal%2Fadmin-home&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === [], '【终裁对齐】管理宫格页底栏不高亮（portal/home 才是首页，旧 pages/index.php:1193-1194 显式置空）');

// 消息红点：无未读 → 无点
[, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=student&tenant=demo');
$items = e1f_footer_items($html);
$dotAny = false;
foreach ($items as $it) {
    $dotAny = $dotAny || str_contains($it['html'], 'footer-msg-dot');
}
e1f_check(!$dotAny, '红点：未读=0 时管理端底栏无 footer-msg-dot');
// 插入未读消息 → 消息项出现红点
Db::execute(
    'INSERT INTO messages (sender_id, receiver_id, title, content, msg_type, is_read, created_at, updated_at, tenant_id) VALUES (NULL, ?, ?, ?, 3, 0, NOW(), NOW(), 1)',
    [$adminId, 'ui_e1f_未读' . $uniq, 'probe']
);
[, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=student&tenant=demo');
$items = e1f_footer_items($html);
$dotOnMsg = false;
foreach ($items as $it) {
    if ($it['name'] === '消息') {
        $dotOnMsg = str_contains($it['html'], 'footer-msg-dot');
    }
}
e1f_check($dotOnMsg, '红点：未读>0 时「消息」项出现 footer-msg-dot（menus 无 key 列，按 action=message_list 判定）');
// 标记已读 → 红点消失（旧 isAdminFooterMessageMenu + unread>0 条件）
Db::execute('UPDATE messages SET is_read = 1 WHERE receiver_id = ? AND title = ?', [$adminId, 'ui_e1f_未读' . $uniq]);
[, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=student&tenant=demo');
$items = e1f_footer_items($html);
$dotOnMsg = false;
foreach ($items as $it) {
    if ($it['name'] === '消息') {
        $dotOnMsg = str_contains($it['html'], 'footer-msg-dot');
    }
}
e1f_check(!$dotOnMsg, '红点：已读后红点消失');
// 红点只挂消息项：未读>0 时其他项不应带点
Db::execute('UPDATE messages SET is_read = 0 WHERE receiver_id = ? AND title = ?', [$adminId, 'ui_e1f_未读' . $uniq]);
[, $html] = e1f_http($adminJar, E1F_BASE . '/v2.php?_r=student&tenant=demo');
$items = e1f_footer_items($html);
$dotWrong = false;
foreach ($items as $it) {
    if ($it['name'] !== '消息' && str_contains($it['html'], 'footer-msg-dot')) {
        $dotWrong = true;
    }
}
e1f_check(!$dotWrong, '红点：未读>0 时红点仅挂「消息」项');

// 底栏文案/图标与旧版同源（menus 表即旧版同表）：名称一致、图标非空且为 fa 系列
$dbAdmin = Db::select("SELECT name, icon FROM menus WHERE is_visible = 1 AND role_type = 2 AND tenant_id = 1 ORDER BY sort_order ASC, id ASC");
$dbNames = array_map(static fn($r) => (string)$r['name'], $dbAdmin);
$renderedNames = array_map(static fn($it) => $it['name'], $items);
sort($dbNames);
sort($renderedNames);
e1f_check($dbNames === $renderedNames, '文案：管理端底栏项名称与 menus 表（旧版同源）完全一致');
$iconOk = true;
foreach ($items as $it) {
    if (!preg_match('~<i class="(fa-solid |fa )[^"]+">~', $it['html'])) {
        $iconOk = false;
    }
}
e1f_check($iconOk, '图标：所有底栏项均渲染 fa 图标（fa4 库存已转 fa-solid 别名）');

echo "— HTTP：学员端底栏（真实 DB 菜单源 role_type=1）\n";
[, $html] = e1f_http($studentJar, E1F_BASE . '/v2.php?_r=portal%2Fhome&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === ['首页'], '【高亮6】学员首页 → 「首页」active');

[, $html] = e1f_http($studentJar, E1F_BASE . '/v2.php?_r=course%2Fmine&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === ['我的课程'], '【高亮7】我的课程页 → 「我的课程」active');

[, $html] = e1f_http($studentJar, E1F_BASE . '/v2.php?_r=homework%2Fmine&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === ['作业提交'], '【高亮8】我的作业页 → 「作业提交」active');

[, $html] = e1f_http($studentJar, E1F_BASE . '/v2.php?_r=portal%2Fuser%2Fcenter&tenant=demo');
e1f_check(e1f_active_names(e1f_footer_items($html)) === ['我的'], '【高亮9】个人中心页 → 「我的」active');

[$code, $html] = e1f_http($studentJar, E1F_BASE . '/v2.php?_r=course%2Fmine%2F' . $courseId . '&tenant=demo');
e1f_check($code === 200 && e1f_active_names(e1f_footer_items($html)) === [], '【对齐负例】课程详情页不高亮（旧 renderFooter(\'my_courses\')+strpos 用 raw action=my_course_detail，菜单 URL 无此串）');

[$code, $html] = e1f_http($studentJar, E1F_BASE . '/v2.php?_r=course%2Flist&tenant=demo');
// 旧 pages/course_list.php:439 显式 renderFooter('courses')：activePage 非空 +
// strpos(menuUrl,'action=course_list') → 「课程列表」高亮（新旧一致）
e1f_check($code === 200 && e1f_active_names(e1f_footer_items($html)) === ['课程列表'], '【高亮10】学员购买课程页 → 「课程列表」active（旧 renderFooter(\'courses\') 显式传入）');

// 学员端底栏无红点机制（旧 student_footer.php:20-23 从不渲染 footer-msg-dot）
Db::execute(
    'INSERT INTO messages (sender_id, receiver_id, title, content, msg_type, is_read, created_at, updated_at, tenant_id) VALUES (NULL, ?, ?, ?, 3, 0, NOW(), NOW(), 1)',
    [$studentId, 'ui_e1f_学员未读' . $uniq, 'probe']
);
[, $html] = e1f_http($studentJar, E1F_BASE . '/v2.php?_r=portal%2Fhome&tenant=demo');
e1f_check(!str_contains($html, 'footer-msg-dot'), '学员端底栏无红点（对齐旧 student_footer 无红点机制，即便未读>0）');

// 学员端文案与 menus.role_type=1 同源
[, $html] = e1f_http($studentJar, E1F_BASE . '/v2.php?_r=portal%2Fhome&tenant=demo');
$dbStudent = Db::select("SELECT name FROM menus WHERE is_visible = 1 AND role_type = 1 AND tenant_id = 1 ORDER BY sort_order ASC, id ASC");
$dbNames = array_map(static fn($r) => (string)$r['name'], $dbStudent);
$renderedNames = array_map(static fn($it) => $it['name'], e1f_footer_items($html));
sort($dbNames);
sort($renderedNames);
e1f_check($dbNames === $renderedNames, '文案：学员端底栏项名称与 menus 表（旧版同源）完全一致');

echo PHP_EOL . "E1F 探针：{$cases} 项断言，失败 {$fails}" . ($fails === 0 ? " —— 全部通过\n" : "\n");
exit($fails === 0 ? 0 : 1);
