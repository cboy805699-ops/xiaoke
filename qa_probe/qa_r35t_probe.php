<?php
/**
 * QA 独立探针：R3-5 长尾页视觉还原批（海报系列 + 系统设置/教师管理）。
 * 前缀 ui_（自建自清，不动其他探针前缀）。
 * 覆盖：portal/campus-poster、portal/poster-bg（列表）、portal/poster-bg/edit（新建+编辑）、
 *       system/settings、system/teachers、system/teachers/edit（新建+编辑）——
 *       逐页 200 + 页级 CSS 已挂载（link 标签）+ 结构锚点（poster-editor/setting-card/
 *       tl-/te- 前缀类）+ xk-page-head 唯一 + 底栏 5 项 + 无旧站 action 链接；
 *       settings 另断言皮肤卡（skin/save POST 端点）与 settings-form 保留。
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/qa_r35t_probe.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;

const BASE = 'http://127.0.0.1:8910';
const TENANT_ID = 1;
const PASS = 'ui_r35t_pass';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) { fwrite(STDERR, "无法激活 demo 租户\n"); exit(1); }

$pass = 0; $fail = 0;
function ok(bool $c, string $msg, int &$pass, int &$fail): void { if ($c) { $pass++; echo "PASS  $msg\n"; } else { $fail++; echo "FAIL  $msg\n"; } }

function http(string $method, string $url, array $post = [], ?string &$jar = null): array {
    $jar = $jar ?: tempnam(sys_get_temp_dir(), 'ui_r35t');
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
function login(string $user, ?string &$jar, string $tenant = 'demo'): void {
    [, $html] = http('GET', BASE.'/v2.php?_r=auth%2Flogin&tenant='.$tenant, [], $jar);
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    http('POST', BASE.'/v2.php?_r=auth%2Flogin&tenant='.$tenant, ['_csrf'=>$m[1]??'', 'username'=>$user, 'password'=>PASS], $jar);
}

// ---------- ui_ 自建数据（shutdown 自清） ----------
$GLOBALS['__UI_R35T_USER_IDS'] = [];
$GLOBALS['__UI_R35T_BG_IDS'] = [];
function uiUser(int $role, string $name): array {
    $username = 'ui_r35t_' . bin2hex(random_bytes(5));
    $id = (int)Db::insert('users', ['username'=>$username,'password'=>password_hash(PASS,PASSWORD_DEFAULT),'real_name'=>$name,'role'=>$role,'status'=>1,'tenant_id'=>TENANT_ID]);
    $GLOBALS['__UI_R35T_USER_IDS'][] = $id;
    return ['id'=>$id,'username'=>$username,'real_name'=>$name];
}
register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__UI_R35T_USER_IDS'] ?: [0]);
    $bids = implode(',', $GLOBALS['__UI_R35T_BG_IDS'] ?: [0]);
    Db::execute("DELETE FROM referral_poster_backgrounds WHERE id IN ({$bids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    echo "cleanup done（ui_r35t_ 自建数据已清）\n";
});

try {
    $admin = uiUser(3, 'UI R35T 管理员');
    $teacher = uiUser(2, 'UI R35T 老师');
    $bgId = (int)Db::insert('referral_poster_backgrounds', [
        'title'=>'ui_r35t_测试背景', 'image_path'=>'uploads/poster_bg/ui_r35t.png',
        'sort_order'=>0, 'status'=>1, 'tenant_id'=>TENANT_ID,
    ]);
    $GLOBALS['__UI_R35T_BG_IDS'][] = $bgId;

    $jarA = null;
    login($admin['username'], $jarA);

    // [路由, 附加 query（不含 tenant）, [CSS 标记], [结构锚点]]
    $cases = [
        ['portal/campus-poster', '',
            ['css/poster_editor.css'],
            ['xk-page-head', 'poster-editor-page', 'poster-editor-card', 'poster-field',
             'poster-preset-grid', 'poster-preset-item', 'poster-courses-edit', 'poster-course-row',
             'poster-add-course', 'poster-actions', 'poster-preview-wrap', 'posterExportStage',
             'posterDesignForm']],
        ['portal/poster-bg', '',
            ['css/pages/poster_bg_list.css'],
            ['xk-page-head', 'poster-bg-list', 'poster-bg-card', 'poster-bg-thumb',
             'poster-bg-info', 'poster-bg-title', 'poster-bg-meta', 'poster-bg-actions']],
        ['portal/poster-bg/edit', '',
            ['css/pages/poster_bg_edit.css'],
            ['xk-page-head', 'form-card', 'form-title', 'form-tip', 'form-item',
             'upload-area', 'posterBgForm']],
        ['portal/poster-bg/edit/' . $bgId, '',
            ['css/pages/poster_bg_edit.css'],
            ['xk-page-head', 'form-card', 'current-image', 'preview-image', 'posterBgForm']],
        ['system/settings', '',
            ['css/pages/system_settings.css'],
            ['xk-page-head', 'settings-form', 'setting-card', 'setting-title', 'setting-item',
             'setting-input', 'site-logo', 'share-layout', 'share-url-row', 'share-url-input',
             'share-copy-btn', 'share-qr-box', 'share-qr-img', 'share-tips', 'mpEntryPath']],
        ['system/teachers', '',
            ['css/pages/teacher_list.css'],
            ['xk-page-head', 'tl-page', 'tl-search-form', 'tl-search-field', 'tl-search-btn',
             'tl-list', 'tl-card', 'tl-card-contact', 'tl-contact-btn', 'tl-avatar',
             'tl-name', 'tl-status', 'tl-actions', 'tl-action-btn', 'tlContactModal']],
        ['system/teachers/edit', '',
            ['css/pages/teacher_edit.css'],
            ['xk-page-head', 'te-page', 'te-card', 'te-card-title', 'te-badge', 'te-field',
             'te-label', 'te-input', 'te-footer', 'te-btn-save', 'teacherForm']],
        ['system/teachers/edit/' . $teacher['id'], '',
            ['css/pages/teacher_edit.css'],
            ['xk-page-head', 'te-page', 'te-card', 'te-readonly', 'te-hint']],
    ];

    echo "== R3-5 长尾批 " . count($cases) . " 页：200 + CSS + 结构锚点 + 页头/底栏 + 无旧站链接 ==\n";
    foreach ($cases as [$r, $q, $cssNeedles, $anchors]) {
        [$code, $html] = http('GET', BASE.'/v2.php?_r='.str_replace('/', '%2F', $r).$q.'&tenant=demo', [], $jarA);
        ok($code === 200, "GET {$r}{$q} → 200（实际 {$code}）", $pass, $fail);
        if ($code !== 200) { continue; }
        ok(substr_count($html, 'class="xk-page-head"') === 1, "{$r}{$q} xk-page-head 唯一", $pass, $fail);
        foreach ((array)$cssNeedles as $n) {
            ok(str_contains($html, $n), "{$r}{$q} 页级 CSS 已挂载「{$n}」", $pass, $fail);
        }
        foreach ($anchors as $a) {
            ok(str_contains($html, $a), "{$r}{$q} 结构锚点「{$a}」", $pass, $fail);
        }
        ok(substr_count($html, 'class="xk-footer-item') === 5, "{$r}{$q} 底栏恰好 5 项", $pass, $fail);
        ok(!str_contains($html, 'index.php?action='), "{$r}{$q} 无旧站 action 链接", $pass, $fail);
    }

    // settings 专断：皮肤卡与基础设置表单未被破坏（R3-5 勿破坏项）
    [, $html] = http('GET', BASE.'/v2.php?_r=system%2Fsettings&tenant=demo', [], $jarA);
    ok(str_contains($html, 'skin%2Fsave') || str_contains($html, 'skin/save'), 'settings 皮肤卡 POST 端点保留', $pass, $fail);
    ok(substr_count($html, 'name="skin"') >= 1, 'settings 皮肤单选组保留', $pass, $fail);
    ok(str_contains($html, 'id="settings-form"'), 'settings 基础设置表单保留', $pass, $fail);
    ok(str_contains($html, 'name="site_logo"'), 'settings LOGO 上传项保留', $pass, $fail);

    // teachers 专断：联系方式弹层 JS 与删除表单（CSRF）保留
    ok(str_contains($html = (http('GET', BASE.'/v2.php?_r=system%2Fteachers&tenant=demo', [], $jarA))[1], 'showTeacherContact'), 'teachers 联系方式弹层 JS 保留', $pass, $fail);
    ok(str_contains($html, 'name="delete_id"') && str_contains($html, 'name="_csrf"'), 'teachers 删除表单 CSRF 保留', $pass, $fail);
} finally {
    echo "----\nPASS={$pass} FAIL={$fail}\n";
}
exit($fail === 0 ? 0 : 1);
