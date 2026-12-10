<?php
/**
 * QA 独立探针：DF-004（KindEditor 富文本）+ DF-006（上传设置租户存根页）。
 * 前缀 ui_（自建自清，不动其他探针前缀）。
 * 覆盖：
 *   DF-004 — news/edit/{id} 200 + KindEditor 资源/初始化/上传端点锚点（ke-container、
 *            kindeditor-all-min.js、K.create、system/upload/kindeditor、csrf-token meta）；
 *            静态资源 4 项 200；上传端点 POST+CSRF 200 且 JSON 含 URL；缺 CSRF 403。
 *   DF-006 — system/upload-settings 200 + 存根文案 + ACTION_MAP 指向租户存根；
 *            老师/未登录守卫（403 / 302）。
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/qa_df46_probe.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\portal\PortalPlugin;

const BASE = 'http://127.0.0.1:8910';
const TENANT_ID = 1;
const PASS = 'ui_df46_pass';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
if (!defined('UPLOAD_PATH')) { define('UPLOAD_PATH', 'D:/xiaoke/uploads/'); }

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) { fwrite(STDERR, "无法激活 demo 租户\n"); exit(1); }

$pass = 0; $fail = 0;
function ok(bool $c, string $msg, int &$pass, int &$fail): void { if ($c) { $pass++; echo "PASS  $msg\n"; } else { $fail++; echo "FAIL  $msg\n"; } }

function http(string $method, string $url, array $post = [], ?string &$jar = null): array {
    $jar = $jar ?: tempnam(sys_get_temp_dir(), 'ui_df46');
    $ch = curl_init($url);
    $opts = [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEFILE=>$jar,
             CURLOPT_COOKIEJAR=>$jar, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CUSTOMREQUEST=>$method];
    if ($post) { $opts[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}
function upload(string $url, array $post, string $jar): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEFILE=>$jar,
        CURLOPT_COOKIEJAR=>$jar, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>$post]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}
function login(string $user, ?string &$jar): void {
    [, $html] = http('GET', BASE.'/v2.php?_r=auth%2Flogin&tenant=demo', [], $jar);
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    http('POST', BASE.'/v2.php?_r=auth%2Flogin&tenant=demo', ['_csrf'=>$m[1]??'', 'username'=>$user, 'password'=>PASS], $jar);
}

// ---------- ui_ 自建数据（shutdown 自清） ----------
$GLOBALS['__UI_DF46_USER_IDS'] = [];
$GLOBALS['__UI_DF46_NEWS_IDS'] = [];
$GLOBALS['__UI_DF46_FILES'] = [];
function uiUser(int $role): array {
    $username = 'ui_df46_' . bin2hex(random_bytes(5));
    $id = (int)Db::insert('users', ['username'=>$username,'password'=>password_hash(PASS,PASSWORD_DEFAULT),'real_name'=>'UI DF46 '.$role,'role'=>$role,'status'=>1,'tenant_id'=>TENANT_ID]);
    $GLOBALS['__UI_DF46_USER_IDS'][] = $id;
    return ['id'=>$id,'username'=>$username];
}
register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__UI_DF46_USER_IDS'] ?: [0]);
    $nids = implode(',', $GLOBALS['__UI_DF46_NEWS_IDS'] ?: [0]);
    Db::execute("DELETE FROM news WHERE id IN ({$nids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    foreach ($GLOBALS['__UI_DF46_FILES'] as $f) { if (is_file($f)) { @unlink($f); } }
    echo "cleanup done（ui_df46_ 自建数据已清）\n";
});

try {
    $admin = uiUser(3);
    $teacher = uiUser(2);
    $newsId = (int)Db::insert('news', [
        'title'=>'ui_df46_测试新闻', 'content'=>'<p>ui_df46_body</p>', 'cover_image'=>'',
        'author'=>'ui_df46', 'status'=>1, 'tenant_id'=>TENANT_ID, 'published_at'=>date('Y-m-d H:i:s'),
    ]);
    $GLOBALS['__UI_DF46_NEWS_IDS'][] = $newsId;

    $jarA = null; login($admin['username'], $jarA);
    $jarT = null; login($teacher['username'], $jarT);
    $jarN = null; // 未登录 jar

    // ============ DF-004 ============
    echo "== DF-004 KindEditor 富文本 ==\n";
    [$code, $html] = http('GET', BASE.'/v2.php?_r='.rawurlencode('news/edit/'.$newsId).'&tenant=demo', [], $jarA);
    ok($code === 200, "news/edit/{$newsId} 管理员 GET 200（实际 {$code}）", $pass, $fail);
    foreach ([
        'assets/portal/kindeditor/kindeditor-all-min.js' => 'KindEditor 主脚本',
        'assets/portal/kindeditor/lang/zh-CN.js' => '中文语言包',
        'KindEditor.ready' => '初始化 ready',
        "K.create('#' + fieldId" => '正文 textarea 挂载（K.create）',
        'id="content"' => '正文 textarea id',
        'ke-container' => 'ke-container 工具栏样式锚点',
        'system%2Fupload%2Fkindeditor' => '上传端点经 TenantResolver 解析',
        'name="csrf-token"' => 'CSRF meta 输出',
        'id="news-form"' => '表单 id（提交前 sync）',
    ] as $needle => $label) {
        ok(str_contains($html, (string)$needle), "news/edit 含 {$label}", $pass, $fail);
    }
    preg_match('/name="csrf-token" content="([0-9a-f]+)"/', $html, $m);
    $csrf = $m[1] ?? '';
    ok($csrf !== '', 'csrf-token 可供上传 JS 读取', $pass, $fail);

    foreach ([
        '/assets/portal/kindeditor/kindeditor-all-min.js',
        '/assets/portal/kindeditor/lang/zh-CN.js',
        '/assets/portal/kindeditor/themes/default/default.css',
        '/assets/portal/js/upload-helper.js',
    ] as $asset) {
        [$ac] = http('GET', BASE.$asset);
        ok($ac === 200, "静态资源 {$asset} 200（实际 {$ac}）", $pass, $fail);
    }

    // 真实图片上传：PNG 1x1，POST + CSRF
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==');
    $tmp = tempnam(sys_get_temp_dir(), 'ui_df46_') . '.png';
    file_put_contents($tmp, $png);
    $GLOBALS['__UI_DF46_FILES'][] = $tmp;
    [$uc, $ub] = upload(BASE.'/v2.php?_r='.rawurlencode('system/upload/kindeditor').'&tenant=demo',
        ['_csrf'=>$csrf, 'imgFile'=>new CURLFile($tmp, 'image/png', 'ui_df46.png')], $jarA);
    $ud = json_decode($ub, true);
    ok($uc === 200, "插图上传端点 200（实际 {$uc}）", $pass, $fail);
    ok((int)($ud['error'] ?? -1) === 0 && (string)($ud['url'] ?? '') !== '',
        '上传 JSON error=0 且含 url（'.substr($ub, 0, 120).'）', $pass, $fail);
    $rel = (string)($ud['url'] ?? '');
    if (str_starts_with($rel, 'uploads/')) {
        $GLOBALS['__UI_DF46_FILES'][] = rtrim(UPLOAD_PATH, '/\\') . '/' . substr($rel, strlen('uploads/'));
    }
    [$nc, $nb] = upload(BASE.'/v2.php?_r='.rawurlencode('system/upload/kindeditor').'&tenant=demo',
        ['imgFile'=>new CURLFile($tmp, 'image/png', 'ui_df46.png')], $jarA);
    ok($nc === 403, "插图上传缺 CSRF 被拒 403（实际 {$nc}）", $pass, $fail);

    // ============ DF-006 ============
    echo "== DF-006 上传设置指路存根 ==\n";
    [$gc, $gb] = http('GET', BASE.'/v2.php?_r='.rawurlencode('system/upload-settings').'&tenant=demo', [], $jarA);
    ok($gc === 200, "system/upload-settings 管理员 GET 200（实际 {$gc}）", $pass, $fail);
    foreach (['上传设置', '平台统一设置', '平台管理员账号', '返回管理首页'] as $needle) {
        ok(str_contains($gb, $needle), "存根页含文案「{$needle}」", $pass, $fail);
    }
    [$tc] = http('GET', BASE.'/v2.php?_r='.rawurlencode('system/upload-settings').'&tenant=demo', [], $jarT);
    ok($tc === 403, "老师访问上传设置 403（实际 {$tc}）", $pass, $fail);
    [$tc2] = http('GET', BASE.'/v2.php?_r='.rawurlencode('news/edit/'.$newsId).'&tenant=demo', [], $jarT);
    ok($tc2 === 403, "老师访问 news/edit 403（实际 {$tc2}）", $pass, $fail);
    [$uc2] = http('GET', BASE.'/v2.php?_r='.rawurlencode('system/upload-settings').'&tenant=demo', [], $jarN);
    ok($uc2 === 302, "未登录访问上传设置 302 跳登录（实际 {$uc2}）", $pass, $fail);

    $mapped = PortalPlugin::menuUrl('index.php?action=upload_settings');
    ok(str_contains(urldecode($mapped), '_r=system/upload-settings'), "ACTION_MAP upload_settings → 租户存根（{$mapped}）", $pass, $fail);
    $km = PortalPlugin::menuUrl('index.php?action=kindeditor_upload');
    ok(str_contains(urldecode($km), '_r=system/upload/kindeditor'), "ACTION_MAP kindeditor_upload → 新端点（{$km}）", $pass, $fail);

} catch (Throwable $ex) {
    $fail++; echo "FAIL  探针异常：{$ex->getMessage()}\n";
}

echo "\n结果：PASS={$pass} FAIL={$fail}\n";
exit($fail === 0 ? 0 : 1);
