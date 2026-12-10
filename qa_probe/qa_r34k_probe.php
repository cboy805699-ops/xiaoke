<?php
/**
 * QA 独立探针：R3-4k 课程（course）域页级 CSS 还原批。
 * 前缀 ui_（自建自清，不动其他探针前缀）。
 * 覆盖：课程列表 / 消课录入 / 消课记录 / 课程编辑 / 学生充值 / 课时备份 ——
 *       逐页 200 + 新 CSS 已挂载（link 标签）+ 结构锚点（lp-bar、cl、cra、cr、ce、recharge、hbk 前缀类）+
 *       底栏 5 项 + 无旧站 action 链接（index.php?action=）。
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/qa_r34k_probe.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;

const BASE = 'http://127.0.0.1:8910';
const TENANT_ID = 1;
const PASS = 'ui_r34k_pass';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) { fwrite(STDERR, "无法激活 demo 租户\n"); exit(1); }

$pass = 0; $fail = 0;
function ok(bool $c, string $msg, int &$pass, int &$fail): void { if ($c) { $pass++; echo "PASS  $msg\n"; } else { $fail++; echo "FAIL  $msg\n"; } }

function http(string $method, string $url, array $post = [], ?string &$jar = null): array {
    $jar = $jar ?: tempnam(sys_get_temp_dir(), 'ui_r34k');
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
    [, $html] = http('GET', BASE.'/v2.php?_r=auth/login&tenant='.$tenant, [], $jar);
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    http('POST', BASE.'/v2.php?_r=auth/login&tenant='.$tenant, ['_csrf'=>$m[1]??'', 'username'=>$user, 'password'=>PASS], $jar);
}

// ---------- ui_ 自建数据（shutdown 自清） ----------
$GLOBALS['__UI_R34K_USER_IDS'] = [];
$GLOBALS['__UI_R34K_COURSE_IDS'] = [];
$GLOBALS['__UI_R34K_PKG_IDS'] = [];
function uiUser(int $role, string $name): array {
    $username = 'ui_r34k_' . bin2hex(random_bytes(5));
    $id = (int)Db::insert('users', ['username'=>$username,'password'=>password_hash(PASS,PASSWORD_DEFAULT),'real_name'=>$name,'role'=>$role,'status'=>1,'tenant_id'=>TENANT_ID]);
    $GLOBALS['__UI_R34K_USER_IDS'][] = $id;
    return ['id'=>$id,'username'=>$username,'real_name'=>$name];
}
register_shutdown_function(function (): void {
    $pids = implode(',', $GLOBALS['__UI_R34K_PKG_IDS'] ?: [0]);
    $cids = implode(',', $GLOBALS['__UI_R34K_COURSE_IDS'] ?: [0]);
    $uids = implode(',', $GLOBALS['__UI_R34K_USER_IDS'] ?: [0]);
    if ($pids !== '0') { Db::execute("DELETE FROM renewal_packages WHERE id IN ({$pids})"); }
    if ($cids !== '0') { Db::execute("DELETE FROM courses WHERE id IN ({$cids})"); }
    if ($uids !== '0') { Db::execute("DELETE FROM users WHERE id IN ({$uids})"); }
    echo "cleanup done（ui_r34k_ 自建数据已清）\n";
});

try {
    $admin = uiUser(3, 'UI R34K 管理员');
    uiUser(1, 'UI R34K 学员');
    $courseId = (int)Db::insert('courses', [
        'name'=>'ui_r34k_测试课程', 'description'=>'探针', 'price'=>100.00, 'duration'=>45,
        'total_lessons'=>20, 'teacher_id'=>null, 'status'=>1, 'course_type'=>1,
        'package_price'=>0.00, 'commission_per_lesson'=>0.00, 'tenant_id'=>TENANT_ID, 'campus_id'=>0,
    ]);
    $GLOBALS['__UI_R34K_COURSE_IDS'][] = $courseId;
    $pkgId = (int)Db::insert('renewal_packages', [
        'name'=>'ui_r34k_续费包', 'course_id'=>$courseId, 'lessons'=>10, 'price'=>899.00,
        'status'=>1, 'tenant_id'=>TENANT_ID,
    ]);
    $GLOBALS['__UI_R34K_PKG_IDS'][] = $pkgId;

    $jarA = null;
    login($admin['username'], $jarA);

    // [路由, [CSS 标记], [结构锚点]]
    $cases = [
        ['course',
            ['css/pages/course_list.css'],
            ['xk-page-head', 'cl-tabs', 'cl-card', 'cl-price', 'is-renewal', '常用操作']],
        ['course%2Frecord-add',
            ['css/pages/course_record_add.css'],
            ['page-title-box', 'cra-page', 'cra-card', 'cra-section-title', 'cra-submit', 'cra-student-box']],
        ['course%2Frecords',
            ['css/pages/list_pages.css'],
            ['cr-stats', 'cr-cal', 'cr-cal-grid', 'cr-detail-modal', 'cr-sheet', 'cr-day-list-hd']],
        ['course%2Fedit%2F' . $courseId,
            ['css/pages/list_pages.css'],
            ['lp-bar msg-bar', 'ce-form', 'ce-dock', 'ce-btn-save', 'ce-footer']],
        ['course%2Frecharge',
            ['css/pages/course_recharge.css'],
            ['page-title-box', 'search-box-simple', 'result-card', 'recharge-modal', 'course-item-modal']],
        ['course%2Fhour-backup',
            ['css/pages/hour_backup.css'],
            ['hbk-page', 'hbk-summary', 'hbk-table', 'hbk-note']],
    ];

    echo "== R3-4k 课程域 6 页：200 + CSS + 结构锚点 + 无旧站链接 ==\n";
    foreach ($cases as [$r, $cssNeedles, $anchors]) {
        [$code, $html] = http('GET', BASE.'/v2.php?_r='.str_replace('/', '%2F', $r).'&tenant=demo', [], $jarA);
        ok($code === 200, "GET {$r} → 200（实际 {$code}）", $pass, $fail);
        foreach ($cssNeedles as $n) {
            ok(str_contains($html, $n), "{$r} 新 CSS 已挂载「{$n}」", $pass, $fail);
        }
        foreach ($anchors as $a) {
            ok(str_contains($html, $a), "{$r} 结构锚点「{$a}」", $pass, $fail);
        }
        ok(substr_count($html, 'class="xk-footer-item') === 5, "{$r} 底栏恰好 5 项", $pass, $fail);
        ok(!str_contains($html, 'index.php?action='), "{$r} 无旧站 action 链接", $pass, $fail);
    }
} finally {
    echo "----\nPASS={$pass} FAIL={$fail}\n";
}
exit($fail === 0 ? 0 : 1);
