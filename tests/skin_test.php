<?php
/**
 * skin 插件回归：预设完整性 / 持久化读写 / 白名单回退 / 注入 / CSRF / 管理页与设置页卡片。
 *
 * 运行（复用 8910 测试服务器，未启动则 HTTP 段自动跳过）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/skin_test.php
 *
 * 测试数据：system_settings 键 ui_skin（tenant 1），快照恢复自清；无其他前缀数据。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\course\CourseRecordService;
use Plugin\skin\Skins;
use function MiniT\assert_false;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\run;
use function MiniT\test;

const QA_TENANT = 1;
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

// ---- ui_skin 快照（qa_skin_ 自建自清：结束恢复原值/删除本测试写入） ----
$row = Db::first('SELECT setting_value FROM system_settings WHERE setting_key = ? AND tenant_id = ?', [Skins::SETTING_KEY, QA_TENANT]);
$GLOBALS['__QA_SKIN_SNAPSHOT'] = $row ? (string)$row['setting_value'] : null;
register_shutdown_function(function (): void {
    $snap = $GLOBALS['__QA_SKIN_SNAPSHOT'];
    if ($snap === null) {
        Db::execute('DELETE FROM system_settings WHERE setting_key = ? AND tenant_id = ?', [Skins::SETTING_KEY, QA_TENANT]);
    } else {
        CourseRecordService::setSetting(Skins::SETTING_KEY, $snap);
    }
});

// ================= 服务层 =================

test('预设完整性：7 套齐全，A~F 覆盖全部 55 个 token，default 不注入', function (): void {
    $all = Skins::all();
    assert_same(['default', 'a', 'b', 'c', 'd', 'e', 'f'], array_keys($all), '预设 key 应为 default+a~f 七套');
    assert_same([], $all['default']['tokens'], 'default 应为空数组（不注入）');
    // admin.css :root 全部 --xk-* 变量（28 基础 + 27 品牌衍生/分类色）
    preg_match_all('/^\s*(--xk-[a-z0-9-]+):/m', (string)file_get_contents(dirname(__DIR__) . '/assets/portal/css/admin.css'), $m);
    $rootTokens = array_values(array_unique($m[1]));
    assert_true(count($rootTokens) >= 55, 'admin.css :root 应含 ≥55 个 token，实际 ' . count($rootTokens));
    foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $key) {
        $missing = array_diff($rootTokens, array_keys($all[$key]['tokens']));
        assert_same([], $missing, "皮肤 {$key} 应完整覆盖 :root 全部 token，缺：" . implode(',', $missing));
        assert_same(count($rootTokens), count(array_keys($all[$key]['tokens'])), "皮肤 {$key} 不应含 :root 之外的 token");
        assert_same('', Skins::css('default'), 'default css 应为空');
        assert_true(Skins::css($key) !== '', "皮肤 {$key} 应产出非空 CSS");
    }
    assert_true(str_contains(Skins::css('f'), '--xk-primary:#0891b2'), 'F 湖光青主色应为 #0891b2');
    assert_true(str_contains(Skins::css('f'), '--xk-tone-blue:#4e73df'), '分类色 tone-blue 各套保持固定值');
});

test('持久化与白名单：非法值回退 default，styleTag 不注入', function (): void {
    assert_same('default', Skins::currentKey(), '初始（无配置）应为 default');
    assert_same('', Skins::styleTag(), 'default 不应注入样式');
    CourseRecordService::setSetting(Skins::SETTING_KEY, 'f');
    assert_same('f', Skins::currentKey(), '落库 f 后应读到 f');
    assert_true(str_starts_with(Skins::styleTag(), '<style id="xk-skin">'), '非 default 应输出 <style id="xk-skin">');
    assert_true(str_contains(Skins::styleTag(), ':root{--xk-primary:#0891b2'), '注入内容应为所选套 token');
    CourseRecordService::setSetting(Skins::SETTING_KEY, 'qa_skin_invalid');
    assert_same('default', Skins::currentKey(), '白名单外值应回退 default');
    assert_same('', Skins::styleTag(), '非法值不应注入样式');
    CourseRecordService::setSetting(Skins::SETTING_KEY, 'default');
    assert_same('', Skins::styleTag(), '显式 default 不应注入');
});

// ================= HTTP 段（服务器未启动自动跳过） =================

if (!\MiniT\http_ready(BASE . '/v2.php?_r=auth/login&tenant=demo')) {
    exit(run());
}

$cookieFile = null;
function qaHttp(string $method, string $url, array $post = []): array
{
    global $cookieFile;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $cookieFile ?: tempnam(sys_get_temp_dir(), 'qa_skin'),
        CURLOPT_COOKIEJAR => $cookieFile ?: tempnam(sys_get_temp_dir(), 'qa_skin'),
        CURLOPT_FOLLOWLOCATION => false,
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

$GLOBALS['__QA_SKIN_USER_IDS'] = [];
register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__QA_SKIN_USER_IDS'] ?: [0]);
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
});

test('HTTP：qa 管理员登录 + 设置页含「界面皮肤」卡片（7 张预览卡）', function (): void {
    global $cookieFile;
    $username = 'qa_skin_admin_' . bin2hex(random_bytes(4));
    $id = Db::insert('users', [
        'username' => $username, 'password' => password_hash('qa_skin_pass', PASSWORD_DEFAULT),
        'real_name' => 'QA皮肤管理员', 'role' => 3, 'status' => 1, 'tenant_id' => QA_TENANT,
    ]);
    $GLOBALS['__QA_SKIN_USER_IDS'][] = $id;
    $cookieFile = tempnam(sys_get_temp_dir(), 'qa_skin');
    [, $html] = qaHttp('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    assert_true(isset($m[1]), '登录页应有 CSRF');
    qaHttp('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1], 'username' => $username, 'password' => 'qa_skin_pass',
    ]);
    [$code, $html] = qaHttp('GET', BASE . '/v2.php?_r=system/settings&tenant=demo');
    assert_same(200, $code, '系统设置页应 200');
    assert_true(str_contains($html, '界面皮肤'), '设置页应含「界面皮肤」卡片');
    assert_same(7, substr_count($html, 'name="skin"'), '设置页应含 7 张皮肤预览单选');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m2);
    $GLOBALS['__QA_SKIN_CSRF'] = $m2[1] ?? '';
});

test('HTTP：skin/manage 切换页 200 + 未登录 302', function (): void {
    global $cookieFile;
    [$code, $html] = qaHttp('GET', BASE . '/v2.php?_r=skin/manage&tenant=demo');
    assert_same(200, $code, 'skin/manage 应 200');
    assert_true(str_contains($html, '选择皮肤') && str_contains($html, 'name="skin"'), '切换页应含预览卡表单');
    $saved = $cookieFile;
    $cookieFile = tempnam(sys_get_temp_dir(), 'qa_skin_guest');
    [$code2, ] = qaHttp('GET', BASE . '/v2.php?_r=skin/manage&tenant=demo');
    assert_true(in_array($code2, [302, 403], true), '未登录应被 ADMIN_ONLY 守卫拦截');
    $cookieFile = $saved;
});

test('HTTP：CSRF 缺失的 skin/save 应被拒且不落库', function (): void {
    CourseRecordService::setSetting(Skins::SETTING_KEY, 'default');
    [$code, ] = qaHttp('POST', BASE . '/v2.php?_r=skin/save&tenant=demo', ['skin' => 'f']);
    assert_true(in_array($code, [400, 403], true), '缺 CSRF 应 400/403，实际 ' . $code);
    assert_same('default', Skins::currentKey(), '被拒请求不应改值');
});

test('HTTP：保存 F 湖光青 → 注入 <style id="xk-skin"> 且值为该套', function (): void {
    [, $html] = qaHttp('GET', BASE . '/v2.php?_r=skin/manage&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    assert_true(isset($m[1]), '切换页应有 CSRF');
    [$code, ] = qaHttp('POST', BASE . '/v2.php?_r=skin/save&tenant=demo', ['_csrf' => $m[1], 'skin' => 'f']);
    assert_true(in_array($code, [302, 200], true), '保存应受理');
    assert_same('f', Skins::currentKey(), '保存后应读到 f');
    [$code, $html] = qaHttp('GET', BASE . '/v2.php?_r=system/settings&tenant=demo');
    assert_same(200, $code, '设置页应 200');
    assert_true(str_contains($html, '<style id="xk-skin">'), '非 default 皮肤应注入样式');
    assert_true(str_contains($html, '--xk-primary:#0891b2'), '注入值应与 F 湖光青一致');
    assert_true(str_contains($html, '--xk-tone-blue:#4e73df'), '分类色条四色保持固定');
});

test('HTTP：非法值保存 → 回退 default 且不注入', function (): void {
    [, $html] = qaHttp('GET', BASE . '/v2.php?_r=skin/manage&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    qaHttp('POST', BASE . '/v2.php?_r=skin/save&tenant=demo', ['_csrf' => $m[1] ?? '', 'skin' => 'qa_skin_bad']);
    assert_same('default', Skins::currentKey(), '非法皮肤应回退 default');
    [$code, $html] = qaHttp('GET', BASE . '/v2.php?_r=system/settings&tenant=demo');
    assert_same(200, $code);
    assert_false(str_contains($html, '<style id="xk-skin">'), 'default 不应注入样式');
});

test('HTTP：切回 default（显式保存）不注入', function (): void {
    CourseRecordService::setSetting(Skins::SETTING_KEY, 'f');
    [, $html] = qaHttp('GET', BASE . '/v2.php?_r=skin/manage&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    qaHttp('POST', BASE . '/v2.php?_r=skin/save&tenant=demo', ['_csrf' => $m[1] ?? '', 'skin' => 'default']);
    assert_same('default', Skins::currentKey());
    [$code, $html] = qaHttp('GET', BASE . '/v2.php?_r=system/settings&tenant=demo');
    assert_same(200, $code);
    assert_false(str_contains($html, '<style id="xk-skin">'), '显式 default 不应注入');
});

exit(run());
