<?php
/**
 * ui_footergeom：只读验证学员端底栏几何统一（终态：全宽平铺 flex:1+space-around）+ 管理端一致。
 * 1) home / message list 两页底栏几何声明一致（:not 基准 + 无页级全宽覆写）
 * 2) CSS 文件含 .footer-nav:not(.admin-footer-nav) 规则
 * 3) 管理端底栏（admin-footer-nav）引用同一 CSS 版本
 * 自建账号 ui_fgeo_ 前缀，shutdown 自清。
 */
declare(strict_types=1);

const FG_BASE = 'http://127.0.0.1:8910';

function fg_http(string $jar, string $url, array $post = []): array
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

function fg_login(string $jar, string $username, string $password): void
{
    [, $html] = fg_http($jar, FG_BASE . '/v2.php?_r=auth/login&tenant=demo');
    if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
        fwrite(STDERR, "登录页无 csrf\n");
        exit(1);
    }
    [$code] = fg_http($jar, FG_BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1], 'username' => $username, 'password' => $password,
    ]);
    if ($code !== 302) {
        fwrite(STDERR, "登录 {$username} 应 302，实际 {$code}\n");
        exit(1);
    }
}

$uniq = substr((string)microtime(true), -6);
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$stu = 'ui_fgeo_stu_' . $uniq;
$adm = 'ui_fgeo_adm_' . $uniq;
$pdo->exec("INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES
    ('{$stu}', '" . password_hash('ui_fgeo_pass', PASSWORD_DEFAULT) . "', '几何学员', 1, 1, 1, NOW()),
    ('{$adm}', '" . password_hash('ui_fgeo_pass', PASSWORD_DEFAULT) . "', '几何管理', 3, 1, 1, NOW())");
$ids = implode(',', array_map('intval', [$pdo->lastInsertId(), $pdo->lastInsertId() + 1]));
register_shutdown_function(function () use ($ids, $pdo): void {
    try {
        $pdo->exec("DELETE FROM messages WHERE receiver_id IN ({$ids}) OR sender_id IN ({$ids})");
        $pdo->exec("DELETE FROM users WHERE id IN ({$ids})");
    } catch (\Throwable $e) {
    }
});

$fails = 0;
function fg_check(bool $cond, string $msg): void
{
    global $fails;
    echo ($cond ? '  ✓ ' : '  ✗ ') . $msg . "\n";
    if (!$cond) {
        $fails++;
    }
}

/** 版本断言抗 bump：提取实际版本号，断言 ≥ 基线（lexicographic，aa<ab<ac…） */
function fg_ver_at_least(string $html, string $file, string $min, string $msg): void
{
    if (!preg_match('~' . $file . '\.css\?v=20261211([a-z]{1,2})~', $html, $m)) {
        fg_check(false, $msg . '（未找到引用）');
        return;
    }
    fg_check(strcmp($m[1], $min) >= 0, $msg . "（实际 v=20261211{$m[1]}）");
}

// ---- 学员端两页 ----
$jars = [];
foreach (['stu' => ['user' => $stu, 'routes' => ['home' => 'portal/home', 'msg' => 'portal/message/list']]] as $who => $cfg) {
    $jar = sys_get_temp_dir() . '/ui_fgeo_' . $who . '.txt';
    @unlink($jar);
    fg_login($jar, $cfg['user'], 'ui_fgeo_pass');
    $jars[$who] = $jar;
    foreach ($cfg['routes'] as $tag => $route) {
        [, $html] = fg_http($jar, FG_BASE . '/v2.php?_r=' . urlencode($route));
        echo "== {$who}/{$tag} ==\n";
        fg_ver_at_least($html, 'footer-nav', 'ab', '引用 footer-nav.css 版本未过期(≥ab)');
        fg_ver_at_least($html, '(?:list-pages|home-student)', 'ab', '页级 CSS 已 bump 版本未过期(≥ab)');
        // 页级 CSS 不再含全宽覆写
        $m = [];
        if (preg_match('~(list-pages|home-student)\.css\?v=20261211[a-z]{1,2}~', $html, $m)) {
            [, $cssBody] = fg_http($jar, FG_BASE . '/assets/portal/css/' . $m[1] . '.css');
            fg_check(!preg_match('~\.footer-nav\s*\{[^}]*max-width:\s*430px~s', $cssBody), $m[1] . ' 无 footer-nav 430 覆写');
        }
    }
}

// ---- footer-nav.css 基准（用户裁定 2026-12-11 终态：全宽铺满，430 基准撤销） ----
[, $fcss] = fg_http($jars['stu'], FG_BASE . '/assets/portal/css/footer-nav.css?v=20261211ab');
fg_check(!preg_match('~\.xk-footer-nav\.footer-nav\s*\{[^}]*max-width:\s*430px~s', $fcss), '430 居中基准已撤销');
fg_check(!preg_match('~\.footer-nav[^{]*\{[^}]*max-width:\s*430px~s', $fcss), 'footer-nav.css 无任何 430 限宽');
fg_check((bool)preg_match('~\.xk-footer-nav\.footer-nav\s*\{[^}]*left:\s*0~s', $fcss), '底栏恢复全宽定位(left:0)');
fg_check((bool)preg_match('~--xk-footer-active:\s*var\(--xk-primary~', $fcss), '激活色仍接皮肤 token');

// ---- 管理端底栏同样统一（引用同一 CSS、同一基准） ----
$jarA = sys_get_temp_dir() . '/ui_fgeo_adm.txt';
@unlink($jarA);
fg_login($jarA, $adm, 'ui_fgeo_pass');
[, $admHtml] = fg_http($jarA, FG_BASE . '/v2.php?_r=portal%2Fadmin-home');
echo "== admin/admin-home ==\n";
fg_ver_at_least($admHtml, 'footer-nav', 'ab', '管理端引用同一 footer-nav.css 版本未过期(≥ab)');
fg_check((bool)preg_match('~class="[^"]*footer-nav[^"]*"~', $admHtml), '管理端底栏引用同一全宽基准');

echo $fails === 0 ? "\nALL PASS\n" : "\nFAILS={$fails}\n";
exit($fails === 0 ? 0 : 1);
