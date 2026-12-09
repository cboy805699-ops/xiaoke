<?php
/**
 * R3-2 其余 a 类批 UI 探针（10 页 GET 200 + 关键 markup 断言）。
 * 测试数据一律 ui_r32_ 前缀，结束自动清理；不动其他前缀数据。
 * 运行（先起 php -S 127.0.0.1:8910 -t D:/xiaoke1）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/r32/r32_probe.php
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/tests/lib.php';
require dirname(__DIR__, 2) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__, 2)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\http_ready;
use function MiniT\run;
use function MiniT\test;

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

$GLOBALS['__R32_USER_IDS'] = [];
$GLOBALS['__R32_PROMOTER_IDS'] = [];
$GLOBALS['__R32_COOKIES'] = [];
register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__R32_USER_IDS'] ?: [0]);
    Db::execute("DELETE FROM messages WHERE receiver_id IN ({$uids}) OR sender_id IN ({$uids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    $pids = implode(',', $GLOBALS['__R32_PROMOTER_IDS'] ?: [0]);
    Db::execute("DELETE FROM promoter_commissions WHERE promoter_id IN ({$pids})");
    Db::execute("DELETE FROM referrals WHERE promoter_id IN ({$pids})");
    Db::execute("DELETE FROM promoters WHERE id IN ({$pids})");
    foreach ($GLOBALS['__R32_COOKIES'] as $file) {
        @unlink($file);
    }
});

function r32Http(string $jar, string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

/** 取开通了指定 feature 的第一个租户，并在其中建 ui_r32_ 管理员并登录，返回 [jar, tenantId, slug] */
function r32AdminFor(string $feature): array
{
    $slug = (string)Db::scalar(
        'SELECT t.slug FROM tenants t JOIN plan_features pf ON pf.plan_id = t.plan_id '
        . 'JOIN features f ON f.id = pf.feature_id WHERE f.code = ? ORDER BY t.id LIMIT 1',
        [$feature]
    );
    if ($slug === '') {
        fwrite(STDERR, "无开通 {$feature} 的租户，相关页跳过\n");
        return ['', 0, ''];
    }
    $tenantId = (int)Db::scalar('SELECT id FROM tenants WHERE slug = ?', [$slug]);
    $username = 'ui_r32_admin_' . substr((string)microtime(true), -6) . '_' . substr(md5($feature), 0, 4);
    Db::execute(
        'INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES (?, ?, ?, 3, ?, 1, NOW())',
        [$username, password_hash('ui_r32_pass', PASSWORD_DEFAULT), 'R32管理员', $tenantId]
    );
    $GLOBALS['__R32_USER_IDS'][] = (int)Db::scalar('SELECT id FROM users WHERE username = ?', [$username]);
    $jar = tempnam(sys_get_temp_dir(), 'r32');
    $GLOBALS['__R32_COOKIES'][] = $jar;
    [, $html] = r32Http($jar, BASE . '/v2.php?_r=auth/login&tenant=' . $slug);
    assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '登录页应含 csrf');
    $ch = curl_init(BASE . '/v2.php?_r=auth/login&tenant=' . $slug);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['_csrf' => $m[1], 'username' => $username, 'password' => 'ui_r32_pass']),
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    assert_same(302, $code, '登录应 302');
    return [$jar, $tenantId, $slug];
}

if (!http_ready(BASE . '/v2.php?_r=portal/home')) {
    fwrite(STDERR, "测试服务器未就绪（8910），终止\n");
    exit(1);
}

// ---------- 管理首页（demo 租户管理员，宫格不做 feature 门控） ----------
$username = 'ui_r32_home_' . substr((string)microtime(true), -6);
Db::execute(
    'INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES (?, ?, ?, 3, ?, 1, NOW())',
    [$username, password_hash('ui_r32_pass', PASSWORD_DEFAULT), 'R32首页管理员', 1]
);
$GLOBALS['__R32_USER_IDS'][] = (int)Db::scalar('SELECT id FROM users WHERE username = ?', [$username]);
$homeJar = tempnam(sys_get_temp_dir(), 'r32');
$GLOBALS['__R32_COOKIES'][] = $homeJar;
[, $loginHtml] = r32Http($homeJar, BASE . '/v2.php?_r=auth/login&tenant=demo');
assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $loginHtml, $lm) === 1, '登录页应含 csrf');
$ch = curl_init(BASE . '/v2.php?_r=auth/login&tenant=demo');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
    CURLOPT_COOKIEFILE => $homeJar, CURLOPT_COOKIEJAR => $homeJar,
    CURLOPT_FOLLOWLOCATION => false, CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query(['_csrf' => $lm[1], 'username' => $username, 'password' => 'ui_r32_pass']),
]);
curl_exec($ch);
$loginCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
assert_same(302, $loginCode, '首页管理员登录应 302');
// 首页 GET 放 setup 段（登录后立即取，避免后续登录会话互扰），测试内只做断言
$ch = curl_init(BASE . '/v2.php?_r=portal/admin-home&tenant=demo');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $homeJar, CURLOPT_COOKIEJAR => $homeJar, CURLOPT_FOLLOWLOCATION => false]);
$homeHtml = (string)curl_exec($ch);
$homeCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

test('admin_home：宫格四卡 tone/图标 + 无内联冲突色', function () use ($homeCode, $homeHtml) {
    $code = $homeCode;
    $html = $homeHtml;
    assert_same(200, $code);
    assert_true(str_contains($html, 'admin-card-header blue') && str_contains($html, 'fa-cog'), '基础功能蓝卡');
    assert_true(str_contains($html, 'admin-card-header green') && str_contains($html, 'fa-chalkboard-teacher'), '辅助教学绿卡');
    assert_true(str_contains($html, 'admin-card-header purple') && str_contains($html, 'fa-school'), '学校风采紫卡');
    assert_true(str_contains($html, 'admin-card-header red') && str_contains($html, 'fa-bullhorn'), '运营推广红卡');
    assert_true(!str_contains($html, '#2563eb') && !str_contains($html, '#10b981') && !str_contains($html, '#ecfdf5'), '无硬编码冲突色');
});

// ---------- referral 推广人三页 ----------
[$rfJar, $rfTid, $rfSlug] = r32AdminFor('referral.system');
if ($rfSlug !== '') {
    Db::execute(
        'INSERT INTO promoters (name, phone, username, password, code, commission_type, commission_value, commission_lessons, status, tenant_id, total_commission) '
        . 'VALUES (?, ?, ?, ?, ?, 1, 10.00, 0, 1, ?, 30.00)',
        ['R32推广人', '13800000001', 'ui_r32_pm_' . substr((string)microtime(true), -6), password_hash('ui_r32_pass', PASSWORD_DEFAULT), 'R32' . strtoupper(substr(md5((string)microtime(true)), 0, 4)), $rfTid]
    );
    $pid = (int)Db::scalar('SELECT LAST_INSERT_ID()');
    $GLOBALS['__R32_PROMOTER_IDS'][] = $pid;

    test('promoter_list：页头白卡 + 圆形新增 + 详情绿实心 + 核销黄描边', function () use ($rfJar, $rfSlug) {
        [$code, $html] = r32Http($rfJar, BASE . '/v2.php?_r=referral/promoters&tenant=' . $rfSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '<h1><i class="fa-solid fa-user-plus"></i>推广人管理</h1>'), '页头标题');
        assert_true(str_contains($html, 'class="xk-btn-add"'), '圆形绿色新增按钮');
        assert_true(str_contains($html, 'xk-link-btn is-main" href="' ), '详情绿实心');
        assert_true(str_contains($html, 'xk-link-btn is-settle"'), '核销黄描边');
        assert_true(!str_contains($html, 'is-main" href="' . '') || !preg_match('/is-main"[^>]*settle/', $html), '核销不再用 is-main');
        assert_true(!str_contains($html, '#2563eb'), '无冲突蓝');
    });

    test('promoter_detail：页头 + 编辑实心蓝 + 返回', function () use ($rfJar, $rfSlug, $pid) {
        [$code, $html] = r32Http($rfJar, BASE . '/v2.php?_r=referral/promoters/detail/' . $pid . '&tenant=' . $rfSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '<h1><i class="fa-solid fa-user"></i>推广人详情</h1>'), '页头标题');
        assert_true(preg_match('/xk-btn xk-btn-primary" href="[^"]*edit%2F' . $pid . '["&]/', $html) === 1, '页头编辑实心蓝');
        assert_true(str_contains($html, '← 返回'), '返回入口保留');
        assert_true(str_contains($html, '推荐记录') && str_contains($html, '佣金记录'), '两张记录卡');
    });

    test('promoter_edit：页头 + 详情描边 + 保存绿实心', function () use ($rfJar, $rfSlug, $pid) {
        [$code, $html] = r32Http($rfJar, BASE . '/v2.php?_r=referral/promoters/edit/' . $pid . '&tenant=' . $rfSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '编辑推广人'), '页头标题');
        assert_true(preg_match('/xk-btn xk-btn-ghost" href="[^"]*detail%2F' . $pid . '["&]/', $html) === 1, '页头详情描边');
        assert_true(str_contains($html, 'xk-btn xk-btn-success" type="submit">保存</button>'), '保存绿实心');
        assert_true(str_contains($html, 'name="commission_type"'), '佣金表单字段保留');
    });

    test('promoter_add：页头「添加推广人」', function () use ($rfJar, $rfSlug) {
        [$code, $html] = r32Http($rfJar, BASE . '/v2.php?_r=referral/promoters/add&tenant=' . $rfSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '添加推广人'), '页头标题');
        assert_true(!str_contains($html, 'xk-btn-ghost" href="[^"]*detail'), '新增页无详情按钮');
    });
}

// ---------- copybook 三页 ----------
[$cbJar, , $cbSlug] = r32AdminFor('copybook.system');
if ($cbSlug !== '') {
    test('copybook categories：字库管理 + 无内联冲突色', function () use ($cbJar, $cbSlug) {
        [$code, $html] = r32Http($cbJar, BASE . '/v2.php?_r=copybook/categories&tenant=' . $cbSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '<h1><i class="fa-solid fa-book"></i>字库管理</h1>'), '页头标题按旧版');
        assert_true(!str_contains($html, 'var(--xk-primary,#2563eb)'), '无 #2563eb 内联回退');
        assert_true(str_contains($html, '字帖列表'), '返回字帖列表入口保留');
    });

    test('copybook create：创建字帖（旧版文案）', function () use ($cbJar, $cbSlug) {
        [$code, $html] = r32Http($cbJar, BASE . '/v2.php?_r=copybook/create&tenant=' . $cbSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '创建字帖'), '页头标题按旧版');
        assert_true(!str_contains($html, 'var(--xk-primary,#2563eb)'), '无 #2563eb 内联回退');
        assert_true(str_contains($html, '从字库填入'), 'JS 交互入口保留');
    });

    test('copybook upload：上传字帖', function () use ($cbJar, $cbSlug) {
        [$code, $html] = r32Http($cbJar, BASE . '/v2.php?_r=copybook/upload&tenant=' . $cbSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '上传字帖'), '页头标题按旧版');
        assert_true(!str_contains($html, 'var(--xk-primary,#2563eb)'), '无 #2563eb 内联回退');
        assert_true(str_contains($html, 'name="file"') && str_contains($html, 'enctype="multipart/form-data"'), '上传表单保留');
    });
}

// ---------- booking 三页 ----------
[$bkJar, , $bkSlug] = r32AdminFor('booking.system');
if ($bkSlug !== '') {
    test('booking fields：预约表单管理 + 圆形新增', function () use ($bkJar, $bkSlug) {
        [$code, $html] = r32Http($bkJar, BASE . '/v2.php?_r=booking&tenant=' . $bkSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '<h1><i class="fa-solid fa-calendar"></i>预约表单管理</h1>'), '页头标题按旧版');
        assert_true(str_contains($html, 'class="xk-btn-add"'), '圆形绿色新增按钮（旧 page-title-btn-add）');
        assert_true(!str_contains($html, 'var(--xk-primary,#2563eb)'), '无 #2563eb 内联回退');
        assert_true(str_contains($html, '保存排序'), '排序功能保留');
    });

    test('booking field_form：编辑预约表单', function () use ($bkJar, $bkSlug) {
        [$code, $html] = r32Http($bkJar, BASE . '/v2.php?_r=booking/fields/create&tenant=' . $bkSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '<h1><i class="fa-solid fa-pen-to-square"></i>编辑预约表单</h1>'), '页头标题按旧版');
        assert_true(!str_contains($html, 'var(--xk-primary,#2563eb)'), '无 #2563eb 内联回退');
        assert_true(str_contains($html, 'name="field_type"') && str_contains($html, 'toggleOptions()'), '类型下拉与 JS 保留');
    });

    test('booking records：预约记录', function () use ($bkJar, $bkSlug) {
        [$code, $html] = r32Http($bkJar, BASE . '/v2.php?_r=booking/records&tenant=' . $bkSlug);
        assert_same(200, $code);
        assert_true(str_contains($html, '<h1><i class="fa-solid fa-calendar-check"></i>预约记录</h1>'), '页头标题按旧版');
        assert_true(!str_contains($html, 'var(--xk-primary,#2563eb)'), '无 #2563eb 内联回退');
        assert_true(str_contains($html, 'bkr-filter'), '状态筛选条保留');
    });
}

exit(run());
