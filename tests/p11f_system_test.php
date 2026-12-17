<?php
/**
 * P11f 系统设置与收尾批回归：SystemService 服务层闭环 + HTTP 冒烟（14 action / 上传端点）。
 *
 * 运行（先起测试服务器 8910）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/p11f_system_test.php
 *
 * 说明：
 *   - 服务层直连 Db::boot + activateTenant('demo')（同 p11b/p11c 惯例）；
 *   - 测试数据前缀 pt_，shutdown 统一清理；写操作仅用 pt_ 数据；
 *   - 服务器未启动时 HTTP 段自动跳过。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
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

$GLOBALS['__PT_USER_IDS'] = [];
$GLOBALS['__PT_MENU_IDS'] = [];
$GLOBALS['__PT_CAMPUS_IDS'] = [];
$GLOBALS['__PT_SETTING_KEYS'] = ['site_name', 'footer_copyright', 'site_logo'];

register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__PT_USER_IDS'] ?: [0]);
    $mids = implode(',', $GLOBALS['__PT_MENU_IDS'] ?: [0]);
    $cids = implode(',', $GLOBALS['__PT_CAMPUS_IDS'] ?: [0]);
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    Db::execute("DELETE FROM menus WHERE id IN ({$mids})");
    Db::execute("DELETE FROM mp_subscribe_log WHERE user_id IN ({$uids})");
    if ($cids !== '0') {
        Db::execute("DELETE FROM tenant_campuses WHERE id IN ({$cids})");
    }
    // 设置值快照恢复（保留原始 site_name / footer_copyright / site_logo）
    if (isset($GLOBALS['__PT_SETTING_SNAPSHOT'])) {
        foreach ($GLOBALS['__PT_SETTING_SNAPSHOT'] as $key => $val) {
            if ($val === null) {
                Db::execute('DELETE FROM system_settings WHERE setting_key = ? AND tenant_id = ?', [$key, PT_TENANT]);
            } else {
                Db::execute('UPDATE system_settings SET setting_value = ? WHERE setting_key = ? AND tenant_id = ?', [$val, $key, PT_TENANT]);
            }
        }
    }
});

// ---- 快照：系统设置原值 ----
$GLOBALS['__PT_SETTING_SNAPSHOT'] = [];
foreach ($GLOBALS['__PT_SETTING_KEYS'] as $key) {
    $row = Db::first('SELECT setting_value FROM system_settings WHERE setting_key = ? AND tenant_id = ?', [$key, PT_TENANT]);
    $GLOBALS['__PT_SETTING_SNAPSHOT'][$key] = $row ? (string)$row['setting_value'] : null;
}

/** pt 工厂：教师（role=2） */
function ptTeacher(string $name = 'PT老师'): array
{
    $username = 'pt_teacher_' . bin2hex(random_bytes(4));
    $id = Db::insert('users', [
        'username' => $username, 'password' => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
        'real_name' => $name, 'phone' => '13800000001', 'email' => 'pt@example.com',
        'role' => 2, 'status' => 1, 'tenant_id' => PT_TENANT,
        'total_lessons' => 0, 'used_lessons' => 0,
    ]);
    $GLOBALS['__PT_USER_IDS'][] = $id;
    return ['id' => $id, 'username' => $username, 'real_name' => $name];
}

/** pt 工厂：管理员（role=3） */
function ptAdmin(): array
{
    $username = 'pt_admin_' . bin2hex(random_bytes(4));
    $id = Db::insert('users', [
        'username' => $username, 'password' => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
        'real_name' => 'PT管理员', 'role' => 3, 'status' => 1, 'tenant_id' => PT_TENANT,
        'total_lessons' => 0, 'used_lessons' => 0,
    ]);
    $GLOBALS['__PT_USER_IDS'][] = $id;
    return ['id' => $id, 'username' => $username];
}

/** http(cookie jar) helper */
$cookieFile = null;
function http(string $method, string $url, array $post = [], bool $json = false): array
{
    global $cookieFile;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookieFile ?: tempnam(sys_get_temp_dir(), 'p11f'),
        CURLOPT_COOKIEJAR => $cookieFile ?: tempnam(sys_get_temp_dir(), 'p11f'), CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($post) {
        $opts[CURLOPT_POSTFIELDS] = $json ? json_encode($post, JSON_UNESCAPED_UNICODE) : http_build_query($post);
        if ($json) {
            $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json', 'X-CSRF-Token: ' . ($GLOBALS['__PT_CSRF'] ?? '')];
        }
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

// ================= 服务层 =================

test('系统设置：读写与 site_name 校验', function (): void {
    $old = $GLOBALS['__PT_SETTING_SNAPSHOT']['site_name'] ?? '';
    assert_same('网站名称不能为空', S::saveSettings('', '', false, []), '空名称应拦截');
    assert_same('', S::saveSettings('PT测试站', '© PT', false, []), '保存应成功');
    assert_same('PT测试站', \Plugin\course\CourseRecordService::getSetting('site_name'), 'site_name 应回读');
    assert_same('© PT', \Plugin\course\CourseRecordService::getSetting('footer_copyright'), '版权应回读');
    $info = S::siteInfo();
    assert_same('PT测试站', $info['site_name'], 'siteInfo 应读新值');
    assert_true(str_contains(urldecode($info['qr_login_url']), 'system/qr'), '登录码 URL 应指向新路由：' . $info['qr_login_url']);
    \Plugin\course\CourseRecordService::setSetting('site_name', $old);
});

test('系统设置：非 uploads 路径不删文件', function (): void {
    $tmp = tempnam(sys_get_temp_dir(), 'p11f');
    file_put_contents($tmp, 'x');
    S::removeUploadedFile($tmp);
    assert_true(is_file($tmp), '非 uploads/ 路径不得删除');
    unlink($tmp);
});

test('迁移截止日：配置读写 + 实收/趋势排除口径（2026-12-16）', function (): void {
    $R = \Plugin\course\CourseRecordService::class;
    $oldCut = S::migrationCutoff();
    try {
        // 种一笔「迁移」充值（截止日当天）与一笔正常充值（截止日之后），隔离用 pt 学员
        $stu = (int)Db::insert('users', ['username' => 'pt_mig_' . getmypid(), 'password' => 'x', 'real_name' => 'PT迁移学员', 'role' => 1, 'status' => 1, 'tenant_id' => 1, 'total_lessons' => 0, 'used_lessons' => 0, 'teacher_id' => 0]);
        $cid = (int)Db::insert('courses', ['name' => 'PT迁移课程_' . getmypid(), 'price' => 10, 'status' => 1, 'tenant_id' => 1, 'teacher_id' => 0, 'course_points' => 1]);
        Db::insert('course_records', ['student_id' => $stu, 'course_id' => $cid, 'teacher_id' => 0, 'record_type' => 2, 'hours' => 100, 'amount' => 888, 'remark' => '购买课程：PT迁移', 'tenant_id' => 1, 'created_at' => '2026-01-05 10:00:00']);
        Db::insert('course_records', ['student_id' => $stu, 'course_id' => $cid, 'teacher_id' => 0, 'record_type' => 2, 'hours' => 5, 'amount' => 60, 'remark' => '购买课程：PT正常', 'tenant_id' => 1, 'created_at' => date('Y-m-d H:i:s')]);
        // 校验非法格式
        assert_true(S::saveMigrationCutoff('bad-date') !== '', '非法日期应报错');
        // 配置截止日 2026-01-06（含）：888 视为迁移、60 为真实
        assert_same('', S::saveMigrationCutoff('2026-01-06'), '保存应成功');
        assert_same('2026-01-06', S::migrationCutoff(), '截止日应回读');
        $s = S::incomeStats('2026-01-01', '2026-12-31', (int)$cid);
        assert_same(60.0, round((float)$s['total_amount'], 2), '实收应排除迁移充值 888 只剩 60');
        assert_same(888.0, round((float)$s['migration_amount'], 2), 'migration_amount 应为 888');
        assert_same('2026-01-06', $s['migration_cutoff'], '返回应带截止日');
        $t = S::incomeTrends((int)$cid);
        $sumRec = array_sum(array_map(static fn($m) => (float)$m['recharge'], $t['months']));
        assert_same(60.0, round($sumRec, 2), '趋势月度实收合计应排除迁移充值');
        // 清除后恢复全量口径
        assert_same('', S::saveMigrationCutoff(''), '清除应成功');
        assert_same('', S::migrationCutoff(), '清除后应为空');
        $s2 = S::incomeStats('2026-01-01', '2026-12-31', (int)$cid);
        assert_same(948.0, round((float)$s2['total_amount'], 2), '清除后实收应回到 888+60');
        // 清理种子
        Db::execute('DELETE FROM course_records WHERE student_id = ?', [$stu]);
        Db::execute('DELETE FROM users WHERE id = ?', [$stu]);
        Db::execute('DELETE FROM courses WHERE id = ?', [$cid]);
    } finally {
        $R::setSetting('migration_cutoff_date', $oldCut);
    }
});

test('菜单：新增/更新/排序/显隐/删除/白名单', function (): void {
    $error = S::menuAction('add', [
        'name' => 'PT菜单', 'url' => 'index.php?action=home', 'icon' => 'fa-solid fa-home',
        'sort_order' => 99, 'role_type' => 1,
    ]);
    assert_same('', $error, '合法 URL 应可新增');
    $row = Db::first("SELECT * FROM menus WHERE name = 'PT菜单'" . S::tenantAnd());
    assert_true($row !== null, '菜单应落库');
    $id = (int)$row['id'];
    $GLOBALS['__PT_MENU_IDS'][] = $id;
    assert_same('菜单添加成功', S::menuSuccessMessage('add'));
    assert_true(str_contains(S::menuAction('add', ['name' => 'PT坏链', 'url' => 'javascript:alert(1)', 'role_type' => 1]), '链接格式不合法'), '非法 URL 应拦截');
    assert_same('', S::menuAction('update', ['id' => $id, 'name' => 'PT菜单改', 'url' => 'https://example.com', 'role_type' => 2]), '更新应成功');
    assert_same(2, (int)Db::scalar('SELECT role_type FROM menus WHERE id = ?', [$id]), 'role_type 应更新');
    assert_same('', S::menuAction('toggle', ['id' => $id, 'is_visible' => 0]), '显隐应成功');
    assert_same(0, (int)Db::scalar('SELECT is_visible FROM menus WHERE id = ?', [$id]), '应隐藏');
    assert_same('', S::menuAction('sort', ['sort_orders' => [$id => 7]]), '排序应成功');
    assert_same(7, (int)Db::scalar('SELECT sort_order FROM menus WHERE id = ?', [$id]), '排序值应更新');
    assert_same('', S::menuAction('delete', ['id' => $id]), '删除应成功');
    assert_same(null, Db::first('SELECT id FROM menus WHERE id = ?', [$id]), '应删除');
});

test('教师：分页搜索/删除/校验链', function (): void {
    $t = ptTeacher('PT张三');
    $data = S::teachers('PT张三', 1);
    assert_true($data['total'] >= 1, '搜索应命中');
    assert_true(in_array($t['id'], array_column($data['rows'], 'id'), true), '应含 pt 老师');
    assert_same('请输入用户名', S::teacherSave(['real_name' => 'x'], 0, null), '新增缺用户名的错误文案');
    assert_same('请输入真实姓名', S::teacherSave(['username' => 'pt_x'], 0, null), '缺姓名错误文案');
    assert_same('两次输入的密码不一致', S::teacherSave([
        'username' => 'pt_x', 'real_name' => 'x', 'password' => 'a', 'password_confirm' => 'b',
    ], 0, null), '两次密码不一致错误文案');
    assert_same('请输入正确的手机号', S::teacherSave([
        'username' => 'pt_x', 'real_name' => 'x', 'password' => 'a', 'password_confirm' => 'a', 'phone' => '123',
    ], 0, null), '手机号错误文案');
    $err = S::teacherSave([
        'username' => $t['username'] . '_x', 'real_name' => 'PT新老师', 'password' => \MiniT\test_pass('pt', 'pt_pass123'),
        'password_confirm' => \MiniT\test_pass('pt', 'pt_pass123'), 'status' => 0,
    ], 0, null);
    assert_same('', $err, '停用状态新增应成功（不耗名额）');
    $new = Db::first('SELECT id FROM users WHERE real_name = ?' . S::tenantAnd(), ['PT新老师']);
    assert_true($new !== null, '新老师应落库');
    $GLOBALS['__PT_USER_IDS'][] = (int)$new['id'];
    S::teacherDelete((int)$new['id']);
    assert_same(null, Db::first('SELECT id FROM users WHERE id = ?', [$new['id']]), '删除应生效');
});

test('收支统计：日期钳制与净收入口径', function (): void {
    $s = S::incomeStats('bad-date', 'also-bad', 0);
    assert_same(date('Y-m-01'), $s['start'], '非法起始日应回退月初');
    assert_same(date('Y-m-d'), $s['end'], '非法结束日应回退今天');
    $s2 = S::incomeStats('2026-12-31', '2026-12-01', 0);
    assert_same('2026-12-01', $s2['start'], '起止倒置应交换');
    assert_same('2026-12-31', $s2['end'], '起止倒置应交换');
    assert_true(is_float($s['net_income']), '净收入应为浮点');
    assert_true(count($s['courses']) >= 0, '课程下拉应可用');
});

test('收支趋势：月度/年度对比口径（incomeTrends）', function (): void {
    $t = S::incomeTrends(0);
    assert_same(12, count($t['months']), '月度应固定近 12 个月');
    assert_same(date('Y-m'), $t['months'][11]['ym'], '最后一期应为当月');
    assert_same(date('Y-m', strtotime('-11 months')), $t['months'][0]['ym'], '首期应为 11 个月前');
    // 当月实收应与 DB 直查一致
    $dbCur = (float)Db::scalar(
        "SELECT COALESCE(SUM(amount),0) FROM course_records WHERE record_type = 2
         AND DATE_FORMAT(created_at, '%Y-%m') = ?" . S::tenantAnd(),
        [date('Y-m')]
    );
    assert_same($dbCur, (float)$t['months'][11]['recharge'], '当月实收应与直查一致');
    // 当月课耗金额应与直查一致（有效消课×课程价目价，2026-12-16 运营总监调整）
    $dbCon = (float)Db::scalar(
        "SELECT COALESCE(SUM(cr.hours * c.price), 0) FROM course_records cr
         LEFT JOIN courses c ON c.id = cr.course_id AND c.tenant_id = cr.tenant_id
         WHERE cr.record_type = 1 AND cr.course_id > 0
           AND (cr.remark IS NULL OR (cr.remark NOT LIKE '取消赠课 #%' AND cr.remark NOT LIKE '%退费%'))
           AND DATE_FORMAT(cr.created_at, '%Y-%m') = ?" . S::tenantAnd('cr'),
        [date('Y-m')]
    );
    assert_same($dbCon, (float)$t['months'][11]['consume'], '当月课耗金额应与直查一致');
    foreach (array_merge($t['months'], $t['years']) as $row) {
        assert_same(
            round((float)$row['recharge'] - (float)$row['refund'] - (float)$row['commission'], 2),
            round((float)$row['net'], 2),
            '净收入应等于 实收−退费−佣金'
        );
    }
    assert_true(count($t['years']) >= 1, '年度至少含当年');
    assert_same((string)date('Y'), $t['years'][count($t['years']) - 1]['y'], '年度最后一项应为当年');
    // 季度：近 8 个季度（含当前季度），净收入口径一致
    assert_same(8, count($t['quarters']), '季度应固定近 8 期');
    assert_same(date('Y') . 'Q' . (int)ceil((int)date('n') / 3), $t['quarters'][7]['qk'], '最后一期应为当前季度');
    foreach ($t['quarters'] as $q) {
        assert_same(
            round((float)$q['recharge'] - (float)$q['refund'] - (float)$q['commission'], 2),
            round((float)$q['net'], 2),
            '季度净收入口径应一致'
        );
    }
    // 课程筛选口径：指定不存在课程时应全为 0（佣金不筛课程，但实收为 0 → 净收入 = -佣金）
    $t2 = S::incomeTrends(999999);
    $sumRec = array_sum(array_map(static fn($m) => (float)$m['recharge'], $t2['months']));
    assert_same(0.0, $sumRec, '不存在课程筛选下实收应为 0');
});

test('订阅：配置保存与批量端点参数校验', function (): void {
    $data = S::subscribeData(7);
    assert_true(is_array($data['defs']) && $data['defs'] !== [], '模板定义应存在');
    assert_true(is_array($data['config']), '配置应可读');
    assert_same(7, $data['days'], 'days 应默认 7');
    $r = S::subscribeBatch('bad', [1]);
    assert_false($r['success'], '非法 kind 应拦截');
    $r = S::subscribeBatch('lesson', []);
    assert_false($r['success'], '空 ids 应拦截');
    $r = S::subscribeBatch('lesson', array_merge(range(1, 60)));
    assert_true($r['success'], '合法请求应受理');
    assert_true(count($r['results']) <= 50, '单次结果不应超 50 条');
});

test('校区：列表/新增/编辑/标识校验/切换', function (): void {
    $data = S::campusData();
    assert_true(count($data['campuses']) >= 1, '应至少有一个总校');
    assert_true($data['head_id'] > 0, '总校 ID 应可用');
    assert_same('请填写校区名称', S::campusSave(['name' => ''], 0), '空名称应拦截');
    $code = 'pt-' . substr(bin2hex(random_bytes(3)), 0, 6);
    $error = S::campusSave([
        'name' => 'PT分校', 'code' => $code, 'address' => 'PT地址', 'phone' => '13900000002',
        'status' => 1, 'sort_order' => 20, 'class_time_max_students' => 66,
    ], 0);
    // 套餐可能不允许开分校；允许两种结果，但若成功必须校验数据
    if ($error === '') {
        $row = Db::first('SELECT * FROM tenant_campuses WHERE code = ? AND tenant_id = ?', [$code, PT_TENANT]);
        assert_true($row !== null, '分校应落库');
        $GLOBALS['__PT_CAMPUS_IDS'][] = (int)$row['id'];
        assert_same(66, (int)$row['class_time_max_students'], '容纳人数应写入');
        assert_same('校区标识已存在，请换一个', S::campusSave(['name' => 'PT重复', 'code' => $code], 0), '重复标识应拦截');
        assert_same('', S::campusSave(['name' => 'PT分校改', 'code' => $code, 'status' => 1, 'class_time_max_students' => 0], (int)$row['id']), '编辑应成功');
        assert_same('PT分校改', S::campus((int)$row['id'])['name'], '名称应更新');
    } else {
        assert_true(str_contains($error, '分校'), '不可新增时应给套餐提示：' . $error);
    }
});

test('上传票据：目录/扩展名白名单与 direct 回退', function (): void {
    $r = S::uploadTicket('bad-dir', 'jpg');
    assert_false($r['success'], '非法目录应拦截');
    $r2 = S::uploadTicket('homework', 'exe');
    assert_false($r2['success'], '非法扩展名应拦截');
    $r3 = S::uploadTicket('homework', 'jpg');
    assert_true($r3['success'], '合法请求应受理');
    assert_true(isset($r3['direct']) && is_bool($r3['direct']), '应返回 direct 布尔值');
});

test('上传：空文件应报错', function (): void {
    $r = S::uploadFiles([]);
    assert_false($r['success'], '空文件应报错');
    assert_same('没有收到上传文件，请重试', $r['message'], '文案应逐字');
});

// ================= HTTP 段（服务器未启动自动跳过） =================

$alive = \MiniT\http_ready(BASE . '/v2.php?_r=system/settings&tenant=demo');

if ($alive) {
    test('HTTP：建 pt 管理员并登录', function (): void {
        global $cookieFile;
        $admin = ptAdmin();
        $GLOBALS['__PT_HTTP_ADMIN'] = $admin;
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11f');
        [$code, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
        assert_same(200, $code, '登录页应 200');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
        assert_true(isset($m[1]), '登录页应有 CSRF');
        [, $body] = http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
            '_csrf' => $m[1], 'username' => $admin['username'], 'password' => \MiniT\test_pass('pt', 'pt_pass123'),
        ]);
        [$code, $html] = http('GET', BASE . '/v2.php?_r=system/settings&tenant=demo');
        assert_same(200, $code, '登录后系统设置应 200');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m2);
        assert_true(isset($m2[1]), '管理页应有 CSRF');
        $GLOBALS['__PT_CSRF'] = $m2[1];
    });

    test('HTTP：9 个管理页 GET 200 + 统一导航', function (): void {
        foreach (['settings', 'menus', 'teachers', 'teachers/edit', 'income', 'subscribe', 'campus', 'campus/edit'] as $p) {
            [$code, $html] = http('GET', BASE . '/v2.php?_r=system/' . $p . '&tenant=demo');
            assert_same(200, $code, "system/{$p} 应 200");
            if ($p === 'income' && str_contains($html, '功能未开通')) {
                assert_true(str_contains($html, 'stats.income'), '基础版 income 应提示功能未开通（G3 权限等价）');
                continue;
            }
            // 导航改为旧版形态：固定底部 5 宫格，头部只保留身份条、无导航链接
            // R3-0 qa：title 改为「页名 - {siteName}」后页面不再含「销课云」品牌串，统一导航断言改走底栏 class
            assert_true(str_contains($html, 'class="xk-footer-nav footer-nav'), "system/{$p} 应含底部导航");
        }
    });

    test('HTTP：菜单管理链接列显示映射后的新路由', function (): void {
        [$code, $html] = http('GET', BASE . '/v2.php?_r=system/menus&tab=student&tenant=demo');
        assert_same(200, $code, '学生端菜单页应 200');
        assert_true(str_contains($html, '/v2.php?_r=portal%2Fhome'), '学生端首页应显示新路由 portal/home');
        assert_true(str_contains($html, '/v2.php?_r=course%2Fmine'), '学生端我的课程应显示新路由 course/mine');
        assert_true(str_contains($html, '<option value="index.php?action=course_list">/v2.php?_r=course%2Flist'), '学生端下拉课程应显示选课页');
        assert_same(1, substr_count($html, 'id="ml-sort-form"'), '排序表单应独立于菜单表格（修复 form 嵌套致保存排序失效）');
        assert_true(str_contains($html, 'form="ml-sort-form" name="sort_orders['), '排序输入框应经 form 属性关联排序表单');

        [$code, $html] = http('GET', BASE . '/v2.php?_r=system/menus&tab=admin&tenant=demo');
        assert_same(200, $code, '管理端菜单页应 200');
        assert_true(str_contains($html, '/v2.php?_r=course'), '管理端课程应显示新路由 course');
        assert_true(str_contains($html, '<option value="index.php?action=course_list">/v2.php?_r=course · '), '管理端下拉课程应显示课程管理');
        assert_same(0, preg_match('~<td style="word-break:break-all;font-size:12px"[^>]*>\s*index\.php\?action=~', $html), '链接列不应再直接显示旧版地址');
        assert_same(0, preg_match('~title="原始菜单键：index\.php\?action=~', $html), '悬停提示不应再暴露旧版地址');
        assert_true(!str_contains($html, '数据库保留旧版 <code>index.php?action='), '说明文字不应再出现旧版地址');
        assert_true(str_contains($html, '<optgroup label='), '新增菜单下拉应按分组渲染');
        assert_same(0, preg_match('~<option value=""></option>~', $html), '下拉不应再有空选项');
        assert_same(1, substr_count($html, 'name="url"'), '新增表单应只有一个 url 字段（对齐旧版，修复双同名覆盖致新增失败）');
    });

    test('HTTP：二维码端点输出 PNG', function (): void {
        [$code, $body] = http('GET', BASE . '/v2.php?_r=system/qr&type=login&size=120&tenant=demo');
        assert_true(in_array($code, [200, 302], true), '二维码端点应 200 或回退 302');
        if ($code === 200) {
            assert_true(str_starts_with($body, "\x89PNG"), '应输出 PNG 字节');
        }
    });

    test('HTTP：菜单新增 POST 闭环（CSRF）', function (): void {
        [, $html] = http('GET', BASE . '/v2.php?_r=system/menus&tenant=demo');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
        assert_true(isset($m[1]), '菜单页应有 CSRF');
        [, $body] = http('POST', BASE . '/v2.php?_r=system/menus&tenant=demo', [
            '_csrf' => $m[1], 'action' => 'add', 'name' => 'PT_HTTP菜单',
            'url' => 'index.php?action=home', 'icon' => 'fa-solid fa-home',
            'sort_order' => 88, 'role_type' => 1,
        ]);
        $row = Db::first("SELECT id FROM menus WHERE name = 'PT_HTTP菜单'" . S::tenantAnd());
        assert_true($row !== null, 'HTTP 新增应落库');
        $GLOBALS['__PT_MENU_IDS'][] = (int)$row['id'];
    });

    test('HTTP：教师新增 POST 闭环', function (): void {
        [, $html] = http('GET', BASE . '/v2.php?_r=system/teachers/edit&tenant=demo');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
        assert_true(isset($m[1]), '教师表单页应有 CSRF');
        [, $body] = http('POST', BASE . '/v2.php?_r=system/teachers/edit&tenant=demo', [
            '_csrf' => $m[1], 'username' => 'pt_http_' . bin2hex(random_bytes(3)),
            'real_name' => 'PT_HTTP老师', 'password' => \MiniT\test_pass('pt', 'pt_pass123'), 'password_confirm' => \MiniT\test_pass('pt', 'pt_pass123'),
            'status' => 0,
        ]);
        $row = Db::first("SELECT id FROM users WHERE real_name = 'PT_HTTP老师'" . S::tenantAnd());
        assert_true($row !== null, 'HTTP 新增老师应落库');
        $GLOBALS['__PT_USER_IDS'][] = (int)$row['id'];
    });

    test('HTTP：订阅批量端点非法参数 400', function (): void {
        [$code, $body] = http('POST', BASE . '/v2.php?_r=system/subscribe/batch&tenant=demo', [
            'kind' => 'bad', 'sc_ids' => [1],
        ], true);
        assert_same(400, $code, '非法 kind 应 400');
        $data = json_decode($body, true);
        assert_false((bool)($data['success'] ?? true), '应返回 success=false');
    });

    test('HTTP：kindeditor 上传端点契约', function (): void {
        [$code, $body] = http('POST', BASE . '/v2.php?_r=system/upload/kindeditor&tenant=demo', [
            '_csrf' => $GLOBALS['__PT_CSRF'] ?? '',
        ]);
        assert_same(200, $code, '端点应 200');
        $data = json_decode($body, true);
        assert_same(1, (int)($data['error'] ?? -1), '无文件应 error=1');
        assert_true(isset($data['message']), '应有 message');
    });

    test('HTTP：upload_ticket 契约（登录态）', function (): void {
        [$code, $body] = http('POST', BASE . '/v2.php?_r=system/upload/ticket&tenant=demo', [
            '_csrf' => $GLOBALS['__PT_CSRF'] ?? '', 'subdir' => 'bad', 'ext' => 'jpg',
        ]);
        assert_same(200, $code, '端点应 200');
        $data = json_decode($body, true);
        assert_false((bool)($data['success'] ?? true), '非法目录应 success=false');
        assert_same('不支持的上传目录', $data['message'] ?? '', '文案应逐字');
    });

    test('HTTP：upload_file 未登录 401', function (): void {
        $saved = $cookieFile;
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11fguest');
        [$code, $body] = http('POST', BASE . '/v2.php?_r=system/upload/file&tenant=demo', ['_csrf' => 'x']);
        assert_true(in_array($code, [401, 403], true), '未登录应 401（CSRF 先拦截则 403）');
        $cookieFile = $saved;
    });

    test('HTTP：未登录访问管理页应 302', function (): void {
        $saved = $cookieFile;
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11fguest');
        [$code, $body] = http('GET', BASE . '/v2.php?_r=system/settings&tenant=demo');
        assert_true(in_array($code, [302, 200], true), '未登录应 302 或功能未开通提示');
        if ($code === 200) {
            assert_true(str_contains($body, '功能未开通') || str_contains($body, '登录'), '未登录应被守卫拦截');
        }
        $cookieFile = $saved;
    });

    test('HTTP：ACTION_MAP 系统入口不再回落旧站', function (): void {
        require_once dirname(__DIR__) . '/plugins/portal/PortalPlugin.php';
        foreach (['system_settings', 'menu_list', 'teacher_list', 'income_stats', 'subscribe_manage', 'campus_list'] as $action) {
            $url = \Plugin\portal\PortalPlugin::menuUrl('index.php?action=' . $action);
            assert_false(str_contains($url, 'index.php'), "{$action} 不应回落旧站：{$url}");
            assert_true(str_contains(urldecode($url), '_r=system/'), "{$action} 应指向 system 路由：{$url}");
        }
    });
}

exit(run());
