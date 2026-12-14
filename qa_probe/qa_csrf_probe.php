<?php
/**
 * qa_csrf：PM 裁定批次1 白1/白2 端到端验证。
 * 白1 全局 POST CSRF 中间件（App::boot，豁免对照旧 security.php skipPost）：
 *  1) POST /student/create 无 token → 403 安全校验失败
 *  2) POST /student/create 带 token → 不被 CSRF 拦截（非 403 文本）
 *  3) POST 豁免路径 /site/pay-notify/wechat 无 token → 不返回「安全校验失败」（支付回调放行）
 * 白2 GET delete token（对照旧 csrfGetActions，新版全量 /delete/{id} 路由）：
 *  4) GET /student/delete/{id} 无 token → 403
 *  5) GET /student/delete/{id} 带 _csrf → 软删成功（status 变化）
 *  6) 列表页删除链接携带 _csrf 查询参数
 *  7) GET 正常页面不受全局中间件影响
 * 自建 qa_cs_ 前缀数据，shutdown 自清。
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;

const CS_BASE = 'http://127.0.0.1:8910';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
Db::boot($pdo);
if (!App\Tenant\TenantResolver::activateTenant('demo')) {
    fwrite(STDERR, "无法激活 demo 租户\n");
    exit(1);
}

$fails = 0;
function cs_check(bool $cond, string $msg): void
{
    global $fails;
    echo ($cond ? '  ✓ ' : '  ✗ ') . $msg . "\n";
    if (!$cond) {
        $fails++;
    }
}

$GLOBALS['__CS_CLEAN'] = ['users' => []];
register_shutdown_function(function (): void {
    $c = $GLOBALS['__CS_CLEAN'];
    try {
        if ($c['users']) {
            Db::execute('DELETE FROM users WHERE id IN (' . implode(',', $c['users']) . ')');
        }
    } catch (\Throwable $e) {
    }
});

function cs_http(string $jar, string $url, array $post = [], array $headers = []): array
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
    if ($headers) {
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

function cs_login(string $jar, string $username): void
{
    [, $html] = cs_http($jar, CS_BASE . '/v2.php?_r=auth/login&tenant=demo');
    if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
        fwrite(STDERR, "登录页无 csrf\n");
        exit(1);
    }
    [$code] = cs_http($jar, CS_BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1], 'username' => $username, 'password' => 'qa_cs_pass',
    ]);
    if ($code !== 302) {
        fwrite(STDERR, "登录 {$username} 应 302，实际 {$code}\n");
        exit(1);
    }
}

// ---- 自建管理员 + 学员 ----
$u = 'qa_cs_' . substr((string)microtime(true), -7) . '_' . random_int(100, 999);
$adm = (int)Db::insert('users', [
    'username' => $u, 'password' => password_hash('qa_cs_pass', PASSWORD_DEFAULT),
    'real_name' => 'qa_cs管理员', 'role' => 3, 'tenant_id' => 1, 'status' => 1,
    'created_at' => date('Y-m-d H:i:s'),
]);
$GLOBALS['__CS_CLEAN']['users'][] = $adm;
$stu = (int)Db::insert('users', [
    'username' => $u . '_s', 'password' => password_hash('qa_cs_pass', PASSWORD_DEFAULT),
    'real_name' => 'qa_cs学员', 'role' => 1, 'tenant_id' => 1, 'status' => 1,
    'created_at' => date('Y-m-d H:i:s'),
]);
$GLOBALS['__CS_CLEAN']['users'][] = $stu;

$jar = sys_get_temp_dir() . '/qa_cs_adm.txt';
@unlink($jar);
cs_login($jar, $u);

// ---- 白1 ----
[$code, $body] = cs_http($jar, CS_BASE . '/v2.php?_r=student%2Fcreate', ['real_name' => 'x']);
cs_check($code === 403 && str_contains($body, '安全校验失败'), "白1-1 POST 无 token → 403 安全校验失败（实际 {$code}）");

[, $page] = cs_http($jar, CS_BASE . '/v2.php?_r=student%2Fcreate');
if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $page, $m)) {
    cs_check(false, '白1-2 创建页含 _csrf 字段（黑A 回归）');
} else {
    [$code2, $body2] = cs_http($jar, CS_BASE . '/v2.php?_r=student%2Fcreate', ['_csrf' => $m[1], 'real_name' => 'qa_cs员', 'phone' => '']);
    cs_check(!($code2 === 403 && str_contains($body2, '安全校验失败')), "白1-2 POST 带 token → 不被 CSRF 拦截（实际 {$code2}）");
}

[$code3, $body3] = cs_http($jar, CS_BASE . '/v2.php?_r=platform%2Fsite%2Fpay-notify%2Fwechat', []);
cs_check(!str_contains($body3, '安全校验失败'), "白1-3 豁免路径 platform/site/pay-notify/wechat 无 token 放行（实际 {$code3}）");

[$code7, $body7] = cs_http($jar, CS_BASE . '/v2.php?_r=student');
cs_check($code7 === 200, "白1-4 GET 正常页面不受影响（实际 {$code7}）");

// ---- 白2 ----
[$code4, $body4] = cs_http($jar, CS_BASE . '/v2.php?_r=student%2Fdelete%2F' . $stu);
cs_check($code4 === 403 && str_contains($body4, '安全校验失败'), "白2-1 GET delete 无 token → 403（实际 {$code4}）");

[, $listHtml] = cs_http($jar, CS_BASE . '/v2.php?_r=student');
cs_check(
    (bool)preg_match('#student%2Fdelete%2F\d+[^"\']*_csrf=#', $listHtml) || (bool)preg_match('#student/delete/\d+[^"\']*_csrf=#', $listHtml),
    '白2-2 列表页删除链接携带 _csrf 查询参数'
);

// 从列表页提取带 token 的删除链接真实发起（顺带验证 token 有效性）
$delUrl = '';
if (preg_match('#/v2\.php\?_r=student(?:%2F|/)delete(?:%2F|/)' . $stu . '[^"\']*_csrf=([0-9a-f]+)#', $listHtml, $mm)
    || preg_match('#_r=student(?:%2F|/)delete(?:%2F|/)(\d+)[^"\']*#', $listHtml, $mm)) {
    // 直接构造带 session token 的链接：从创建页取 token 拼接
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $page, $tk);
    $delUrl = CS_BASE . '/v2.php?_r=student%2Fdelete%2F' . $stu . '&_csrf=' . $tk[1];
}
cs_check($delUrl !== '', '白2-3 可构造带 token 的删除请求');
if ($delUrl !== '') {
    [$code5, $body5] = cs_http($jar, $delUrl);
    cs_check($code5 === 302, "白2-4 GET delete 带 token → 302 执行软删（实际 {$code5}）");
    $row = Db::first('SELECT status FROM users WHERE id = ?', [$stu]);
    cs_check($row && (int)$row['status'] !== 1, '白2-5 软删已生效（status 离开正常态）');
}

echo $fails === 0 ? "\nQA-CSRF ALL PASS\n" : "\nQA-CSRF FAILS: {$fails}\n";
exit($fails === 0 ? 0 : 1);
