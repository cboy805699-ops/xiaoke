<?php
/**
 * QA 独立探针：DIFF 批次 B（DF-003 学员详情入口补回 + DF-001 课程列表 legacy URL 改新路由）。
 * 前缀 qa_dfb_，自建自清，不动其他前缀。
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/qa_dfb_probe.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;

const BASE = 'http://127.0.0.1:8910';
const TENANT_ID = 1;
const PASS = 'qa_dfb_pass';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) { fwrite(STDERR, "无法激活 demo 租户\n"); exit(1); }

$pass = 0; $fail = 0;
function ok(bool $c, string $msg, int &$pass, int &$fail): void { if ($c) { $pass++; echo "PASS  $msg\n"; } else { $fail++; echo "FAIL  $msg\n"; } }

function mkUser(string $name, int $role): int {
    return Db::insert('users', ['username'=>$name,'password'=>password_hash(PASS,PASSWORD_DEFAULT),'real_name'=>'QA DF-B 探针','role'=>$role,'status'=>1,'tenant_id'=>TENANT_ID]);
}

function http(string $method, string $url, array $post = [], ?string &$jar = null): array {
    $jar = $jar ?: tempnam(sys_get_temp_dir(), 'qa_dfb');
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
function login(string $user, ?string &$jar): void {
    [, $html] = http('GET', BASE.'/v2.php?_r=auth/login&tenant=demo', [], $jar);
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    http('POST', BASE.'/v2.php?_r=auth/login&tenant=demo', ['_csrf'=>$m[1]??'', 'username'=>$user, 'password'=>PASS], $jar);
}
function csrfOf(string $html): string { preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m); return $m[1] ?? ''; }

// ---------- 自建数据 ----------
$suffix = bin2hex(random_bytes(3));
$adminName = 'qa_dfb_admin_' . $suffix;
$stuName = 'qa_dfb_stu_' . $suffix;
$adminId = mkUser($adminName, 3);
$stuId = mkUser($stuName, 1);
$courseId = Db::insert('courses', ['name'=>'qa_dfb_课程_'.$suffix,'price'=>100,'duration'=>45,'status'=>1,'tenant_id'=>TENANT_ID]);
$pkgId = Db::insert('renewal_packages', ['name'=>'qa_dfb_续费包_'.$suffix,'course_id'=>$courseId,'lessons'=>10,'price'=>500,'status'=>1,'tenant_id'=>TENANT_ID]);

try {
    // ---------- DF-003 学员详情三入口 ----------
    $jarA = null;
    login($adminName, $jarA);

    [$code, $html] = http('GET', BASE."/v2.php?_r=student%2Fdetail%2F{$stuId}&tenant=demo", [], $jarA);
    ok($code === 200, "student/detail GET 200（实际 {$code}）", $pass, $fail);
    ok(str_contains($html, 'student%2Fselect-course') && str_contains($html, 'student_id='.$stuId), '详情页含「选择课程」新链（student/select-course）', $pass, $fail);
    ok(str_contains($html, 'course%2Frecord-add') && str_contains($html, 'student_id='.$stuId), '详情页含「销课录入」新链（course/record-add）', $pass, $fail);
    ok(str_contains($html, 'course%2Frecords') && str_contains($html, 'student_id='.$stuId), '详情页含「课时记录」新链（course/records）', $pass, $fail);
    ok(str_contains($html, '选择课程') && str_contains($html, '销课录入') && str_contains($html, '课时记录'), '详情页三入口文案齐', $pass, $fail);

    [$code] = http('GET', BASE."/v2.php?_r=student%2Fselect-course&student_id={$stuId}&tenant=demo", [], $jarA);
    ok($code === 200, "student/select-course GET 200（实际 {$code}）", $pass, $fail);
    [$code] = http('GET', BASE."/v2.php?_r=course%2Frecord-add&student_id={$stuId}&tenant=demo", [], $jarA);
    ok($code === 200, "course/record-add GET 200（实际 {$code}）", $pass, $fail);
    [$code] = http('GET', BASE."/v2.php?_r=course%2Frecords&student_id={$stuId}&tenant=demo", [], $jarA);
    ok($code === 200, "course/records GET 200（实际 {$code}）", $pass, $fail);

    // ---------- DF-001 课程列表按钮新路由 ----------
    [$code, $html] = http('GET', BASE.'/v2.php?_r=course%2Flist&tenant=demo', [], $jarA);
    ok($code === 200, "course/list GET 200（实际 {$code}）", $pass, $fail);
    ok(str_contains($html, '_r=course%2Fcreate'), '课程 tab「添加」指向 /course/create', $pass, $fail);
    ok(str_contains($html, 'course%2Fedit%2F'.$courseId), '行内「编辑」指向 /course/edit/{id}', $pass, $fail);
    ok(str_contains($html, 'course%2Fdelete%2F'.$courseId), '行内「删除」指向 /course/delete/{id}', $pass, $fail);
    ok(str_contains($html, 'course%2Frecord-add') && str_contains($html, 'course_id='.$courseId), '行内「销课」指向 /course/record-add', $pass, $fail);
    ok(!str_contains($html, 'action=course_edit') && !str_contains($html, 'action=course_delete') && !str_contains($html, 'action=course_record_add'), '课程 tab 无 legacy 旧站 action 链接', $pass, $fail);

    [$code, $htmlR] = http('GET', BASE.'/v2.php?_r=course%2Flist&tenant=demo&tab=renewal', [], $jarA);
    ok($code === 200, "course/list tab=renewal GET 200（实际 {$code}）", $pass, $fail);
    ok(str_contains($htmlR, '_r=course%2Frenewal%2Fedit'), '续费包 tab「添加」指向 /course/renewal/edit（无 id=创建）', $pass, $fail);
    ok(str_contains($htmlR, 'course%2Frenewal%2Fedit%2F'.$pkgId), '续费包行内「编辑」指向 /course/renewal/edit/{id}', $pass, $fail);
    ok(str_contains($htmlR, 'course%2Frenewal%2Fdelete%2F'.$pkgId) && str_contains($htmlR, 'name="_csrf"'), '续费包行内「删除」为 POST+CSRF 表单指 /course/renewal/delete/{id}', $pass, $fail);
    ok(!str_contains($htmlR, 'action=renewal_package_edit') && !str_contains($htmlR, 'action=renewal_package_delete'), '续费包 tab 无 legacy 旧站 action 链接', $pass, $fail);

    // 编辑/删除链路实际可达（自建数据）
    [$code, $editHtml] = http('GET', BASE."/v2.php?_r=course%2Fedit%2F{$courseId}&tenant=demo", [], $jarA);
    ok($code === 200 && str_contains($editHtml, 'qa_dfb_课程_'.$suffix), "course/edit/{id} GET 200 且载入自建课程（实际 {$code}）", $pass, $fail);

    [$code, $renEditHtml] = http('GET', BASE."/v2.php?_r=course%2Frenewal%2Fedit%2F{$pkgId}&tenant=demo", [], $jarA);
    ok($code === 200 && str_contains($renEditHtml, 'qa_dfb_续费包_'.$suffix), "course/renewal/edit/{id} GET 200 且载入自建续费包（实际 {$code}）", $pass, $fail);

    // 删除链路（自建数据，走真实端点后自清）
    $csrfRen = csrfOf($renEditHtml);
    [$code] = http('POST', BASE."/v2.php?_r=course%2Frenewal%2Fdelete%2F{$pkgId}&tenant=demo", ['_csrf'=>$csrfRen], $jarA);
    ok($code === 302, "course/renewal/delete/{id} POST 受理 302（实际 {$code}）", $pass, $fail);
    ok((int)Db::scalar('SELECT COUNT(*) FROM renewal_packages WHERE id=?', [$pkgId]) === 0, '续费包已物理删除（自清）', $pass, $fail);

    // 2026-12-14 白2：GET delete 要求 _csrf（与列表页删除链接一致），从列表页链接提取 token
    [, $listHtml] = http('GET', BASE.'/v2.php?_r=course&tenant=demo', [], $jarA);
    $delTok = '';
    if (preg_match('/course%2Fdelete%2F' . $courseId . '[^"\']*?_csrf=([0-9a-f]+)/', $listHtml, $dm)) {
        $delTok = $dm[1];
    }
    [$code] = http('GET', BASE."/v2.php?_r=course%2Fdelete%2F{$courseId}&tenant=demo&_csrf={$delTok}", [], $jarA);
    ok($code === 302 && $delTok !== '', "course/delete/{id} GET 带 token 受理 302（实际 {$code}）", $pass, $fail);
    ok((int)Db::scalar('SELECT COUNT(*) FROM courses WHERE id=?', [$courseId]) === 0, '课程已删除（自清）', $pass, $fail);

    // ---------- DF-002 live 回退：个人中心 commissionUrl（奖励明细块仅 student/teacher 视角渲染） ----------
    $jarS = null;
    login($stuName, $jarS);
    [$code, $profHtml] = http('GET', BASE.'/v2.php?_r=portal%2Fuser%2Fprofile&tenant=demo', [], $jarS);
    ok($code === 200, "portal/user/profile GET 200（实际 {$code}）", $pass, $fail);
    ok(!str_contains($profHtml, 'action=commission_list'), 'profile 页无 commission_list legacy 链接', $pass, $fail);
    if (Plugin\portal\PortalPlugin::canAccessAction('referral_code')) {
        ok(str_contains($profHtml, '_r=referral%2Fcommissions'), 'commissionUrl 主路径走 /referral/commissions', $pass, $fail);
    } else {
        // demo（基础版）未开 referral.system，「推荐奖励」块不渲染——改用源码级断言
        $src = (string)file_get_contents(dirname(__DIR__) . '/plugins/portal/controllers/UserCenterController.php');
        ok(str_contains($src, "TenantResolver::url('referral/commissions')"), 'commissionUrl 源码级：主路径 TenantResolver::url(referral/commissions)（demo 未开 referral.system，块不渲染）', $pass, $fail);
    }
} finally {
    // ---------- 自清（幂等） ----------
    Db::execute('DELETE FROM renewal_packages WHERE tenant_id=? AND name LIKE "qa_dfb_%"', [TENANT_ID]);
    Db::execute('DELETE FROM courses WHERE tenant_id=? AND name LIKE "qa_dfb_%"', [TENANT_ID]);
    Db::execute('DELETE FROM users WHERE tenant_id=? AND username LIKE "qa_dfb_%"', [TENANT_ID]);
    echo "cleanup done\n";
}

echo "----\nPASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
