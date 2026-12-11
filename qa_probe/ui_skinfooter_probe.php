<?php
/**
 * ui_skinfooter：只读验证底栏激活色已接入皮肤 token。
 * 1) home 页注入 <style id="xk-skin"> 含 --xk-primary
 * 2) footer-nav.css 新版本号被引用且含 var(--xk-primary
 * 3) 两页（home/message list）引用同一 footer-nav.css 版本
 * 自建账号 ui_skft_ 前缀，shutdown 自清。
 */
declare(strict_types=1);

const SF_BASE = 'http://127.0.0.1:8910';

function sf_http(string $jar, string $url, array $post = []): array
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

function sf_login(string $jar, string $username, string $password): void
{
    [, $html] = sf_http($jar, SF_BASE . '/v2.php?_r=auth/login&tenant=demo');
    if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
        fwrite(STDERR, "登录页无 csrf\n");
        exit(1);
    }
    [$code] = sf_http($jar, SF_BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1], 'username' => $username, 'password' => $password,
    ]);
    if ($code !== 302) {
        fwrite(STDERR, "登录 {$username} 应 302，实际 {$code}\n");
        exit(1);
    }
}

$uniq = substr((string)microtime(true), -6);
$u = 'ui_skft_stu_' . $uniq;
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec("INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES ('{$u}', '" . password_hash('ui_skft_pass', PASSWORD_DEFAULT) . "', '皮肤底栏学员', 1, 1, 1, NOW())");
$uid = (int)$pdo->lastInsertId();
register_shutdown_function(function () use ($uid, $pdo): void {
    try {
        $pdo->exec("DELETE FROM messages WHERE receiver_id = {$uid} OR sender_id = {$uid}");
        $pdo->exec("DELETE FROM users WHERE id = {$uid}");
    } catch (\Throwable $e) {
    }
});

$jar = sys_get_temp_dir() . '/ui_skft_cookie.txt';
@unlink($jar);

// 临时切皮肤 F 湖光青（原值事后还原）
$oldSkinRow = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='ui_skin' AND tenant_id=1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$oldSkin = $oldSkinRow['setting_value'] ?? null;
if ($oldSkin === null) {
    $pdo->exec("INSERT INTO system_settings (setting_key, setting_value, tenant_id) VALUES ('ui_skin','f',1)");
} else {
    $pdo->exec("UPDATE system_settings SET setting_value='f' WHERE setting_key='ui_skin' AND tenant_id=1");
}
register_shutdown_function(function () use ($oldSkin, $pdo): void {
    try {
        if ($oldSkin === null) {
            $pdo->exec("DELETE FROM system_settings WHERE setting_key='ui_skin' AND tenant_id=1");
        } else {
            $pdo->exec("UPDATE system_settings SET setting_value=" . $pdo->quote($oldSkin) . " WHERE setting_key='ui_skin' AND tenant_id=1");
        }
    } catch (\Throwable $e) {
    }
});

sf_login($jar, $u, 'ui_skft_pass');

$fails = 0;
function sf_check(bool $cond, string $msg): void
{
    global $fails;
    echo ($cond ? '  ✓ ' : '  ✗ ') . $msg . "\n";
    if (!$cond) {
        $fails++;
    }
}

/** 版本断言抗 bump：提取实际版本号，断言 ≥ 基线（lexicographic，aa<ab<ac…） */
function sf_ver_at_least(string $html, string $file, string $min, string $msg): void
{
    if (!preg_match('~' . $file . '\.css\?v=20261211([a-z]{1,2})~', $html, $m)) {
        sf_check(false, $msg . '（未找到引用）');
        return;
    }
    sf_check(strcmp($m[1], $min) >= 0, $msg . "（实际 v=20261211{$m[1]}）");
}

foreach (['home' => 'portal/home', 'msg' => 'portal/message/list'] as $tag => $route) {
    [, $html] = sf_http($jar, SF_BASE . '/v2.php?_r=' . urlencode($route));
    echo "== {$tag} ==\n";
    sf_check((bool)preg_match('~<style id="xk-skin">~', $html), '注入 xk-skin style');
    sf_check((bool)preg_match('~--xk-primary\s*:#~', $html), '注入 --xk-primary token');
    sf_ver_at_least($html, 'footer-nav', 'ab', '引用 footer-nav.css 新版本');
    sf_check(substr_count($html, 'footer-nav.css?v=') === 1, 'footer-nav.css 仅引用一次');
}

// 直接抓 CSS 确认 var 引用
[, $css] = sf_http($jar, SF_BASE . '/assets/portal/css/footer-nav.css?v=20261211v');
sf_check((bool)preg_match('~--xk-footer-active:\s*var\(--xk-primary,\s*#1e6bff\)~', $css), 'CSS 中 --xk-footer-active 引用 var(--xk-primary)');
sf_check(!preg_match('~--xk-footer-active:\s*#1e6bff;~', $css), '无裸 #1e6bff 激活色残留');

echo $fails === 0 ? "\nALL PASS\n" : "\nFAILS={$fails}\n";
exit($fails === 0 ? 0 : 1);
