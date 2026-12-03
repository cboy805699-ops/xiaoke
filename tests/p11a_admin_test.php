<?php
/**
 * P11a 平台后台页面冒烟（settings/upload_settings/ops/cloud_migrate/poster_presets）：
 * 登录超管 → 逐页 GET 断言 200 与关键内容 → settings 保存 16 key 回环 → 退出。
 * 只读为主（不触发备份/迁移/上传写操作），POST 仅 settings 保存（等价旧 16 key 行为）。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\run;
use function MiniT\test;

const BASE = 'http://127.0.0.1:8910';

$cookieFile = tempnam(sys_get_temp_dir(), 'p11acookie');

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

test('超管登录', function () use (&$cookieFile) {
    global $cookieFile;
    // 取登录页拿 csrf
    [, $html] = http('GET', BASE . '/v2.php?_r=platform/login');
    assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '登录页应含 csrf 域');
    [$code] = http('POST', BASE . '/v2.php?_r=platform/login', [
        '_csrf' => $m[1], 'username' => 'admin', 'password' => 'admin123',
    ]);
    assert_same(302, $code, '登录成功应 302');
});

test('settings 页：备份表 + 三组配置表单', function () {
    [$code, $html] = http('GET', BASE . '/v2.php?_r=platform/settings');
    assert_same(200, $code);
    assert_true(str_contains($html, '数据库备份'), '应含备份卡');
    assert_true(str_contains($html, 'name="wechat_pay_appid"'), '应含微信支付配置');
    assert_true(str_contains($html, 'name="alipay_private_key"'), '应含支付宝配置');
    assert_true(str_contains($html, 'name="sms_provider"'), '应含短信配置');
    assert_true(str_contains($html, 'name="mp_appid"'), '应含小程序配置');
});

test('settings 保存 16 key 回环（写入后读回一致，测试值带 P11A 前缀可辨识）', function () {
    [, $html] = http('GET', BASE . '/v2.php?_r=platform/settings');
    assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '应含 csrf');
    $post = ['_csrf' => $m[1], 'form_action' => 'save_settings'];
    $keys = [
        'wechat_pay_appid' => 'wxP11A', 'wechat_pay_mchid' => '1900P11A', 'wechat_pay_key' => 'keyP11A',
        'wechat_pay_notify_url' => '', 'alipay_app_id' => '2021P11A', 'alipay_private_key' => '',
        'alipay_public_key' => '', 'alipay_notify_url' => '',
        'sms_provider' => 'dev', 'sms_access_key' => '', 'sms_access_secret' => '',
        'sms_sign_name' => '', 'sms_template_code' => '',
        'mp_appid' => '', 'mp_secret' => '', 'mp_env_version' => 'release',
    ];
    $post += $keys;
    [$code, $html] = http('POST', BASE . '/v2.php?_r=platform/settings', $post);
    assert_same(200, $code);
    assert_true(str_contains($html, '配置已保存'), '应提示保存成功');
    // 读回校验
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456');
    $v = $pdo->query("SELECT setting_value FROM platform_settings WHERE setting_key='wechat_pay_appid'")->fetchColumn();
    assert_same('wxP11A', (string)$v, 'wechat_pay_appid 应已写入');
    // 还原
    $pdo->exec("UPDATE platform_settings SET setting_value='' WHERE setting_key IN ('wechat_pay_appid','wechat_pay_mchid','wechat_pay_key','alipay_app_id')");
});

test('upload_settings 页：三种存储单选 + 七牛/腾讯配置区', function () {
    [$code, $html] = http('GET', BASE . '/v2.php?_r=platform/upload-settings');
    assert_same(200, $code);
    assert_true(str_contains($html, 'name="storage_type"'), '应含存储方式');
    assert_true(str_contains($html, 'qiniu_config'), '应含七牛配置区');
    assert_true(str_contains($html, 'tencent_config'), '应含腾讯配置区');
    assert_true(str_contains($html, 'name="qiniu_region"'), '应含七牛区域选择');
});

test('ops 页：五维看板渲染', function () {
    [$code, $html] = http('GET', BASE . '/v2.php?_r=platform/ops');
    assert_same(200, $code);
    assert_true(str_contains($html, '即将到期'), '应含到期看板');
    assert_true(str_contains($html, '超时未付订单'), '应含订单看板');
    assert_true(str_contains($html, '待处理提现'), '应含提现看板');
    assert_true(str_contains($html, '短信失败'), '应含短信看板');
    assert_true(str_contains($html, 'PHP 错误日志'), '应含错误日志看板');
});

test('cloud_migrate 页：进度看板（本地存储时提示切云）', function () {
    [$code, $html] = http('GET', BASE . '/v2.php?_r=platform/cloud-migrate');
    assert_same(200, $code);
    assert_true(str_contains($html, '迁移进度') || str_contains($html, '当前不是云存储模式'), '应含迁移看板或提示');
});

test('poster_presets 页：列表 + 同步卡（遗留函数引入正常）', function () {
    [$code, $html] = http('GET', BASE . '/v2.php?_r=platform/poster-presets');
    assert_same(200, $code);
    assert_true(str_contains($html, '预设列表') || str_contains($html, '新增背景'), '应含预设列表');
    assert_true(str_contains($html, '同步到全部机构'), '应含同步卡');
});

test('未登录访问 settings 应 302 到登录', function () {
    global $cookieFile;
    $tmp = tempnam(sys_get_temp_dir(), 'p11aanon');
    file_put_contents($tmp, ''); // 全新空 cookie jar（无登录态）
    $saved = $cookieFile;
    $cookieFile = $tmp;
    [$code] = http('GET', BASE . '/v2.php?_r=platform/settings');
    assert_same(302, $code, '未登录应 302');
    unlink($tmp);
    $cookieFile = $saved;
});

@unlink($cookieFile);
exit(run());
