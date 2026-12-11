<?php
/**
 * ui_footercmp：只读对比 portal/home 与 portal/message/list 底栏渲染差异。
 * 自建账号 ui_fcmp_ 前缀，shutdown 自清；不写任何业务数据。
 */
declare(strict_types=1);

const FCMP_BASE = 'http://127.0.0.1:8910';

function fcmp_http(string $jar, string $url, array $post = []): array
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

function fcmp_login(string $jar, string $username, string $password): void
{
    [, $html] = fcmp_http($jar, FCMP_BASE . '/v2.php?_r=auth/login&tenant=demo');
    if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
        fwrite(STDERR, "登录页无 csrf\n");
        exit(1);
    }
    [$code] = fcmp_http($jar, FCMP_BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1], 'username' => $username, 'password' => $password,
    ]);
    if ($code !== 302) {
        fwrite(STDERR, "登录 {$username} 应 302，实际 {$code}\n");
        exit(1);
    }
}

$uniq = substr((string)microtime(true), -6);
$u = 'ui_fcmp_stu_' . $uniq;
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec("INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES ('{$u}', '" . password_hash('ui_fcmp_pass', PASSWORD_DEFAULT) . "', '底栏对比学员', 1, 1, 1, NOW())");
$uid = (int)$pdo->lastInsertId();
register_shutdown_function(function () use ($uid, $pdo): void {
    try {
        $pdo->exec("DELETE FROM messages WHERE receiver_id = {$uid} OR sender_id = {$uid}");
        $pdo->exec("DELETE FROM users WHERE id = {$uid}");
    } catch (\Throwable $e) {
    }
});

$jar = sys_get_temp_dir() . '/ui_fcmp_cookie.txt';
@unlink($jar);
fcmp_login($jar, $u, 'ui_fcmp_pass');

foreach (['home' => 'portal/home', 'msg' => 'portal/message/list'] as $tag => $route) {
    [$code, $html] = fcmp_http($jar, FCMP_BASE . '/v2.php?_r=' . urlencode($route));
    echo "===== {$tag} ({$route}) HTTP {$code}, len=" . strlen($html) . " =====\n";
    // 底栏容器
    if (preg_match('~<nav[^>]*class="([^"]*footer[^"]*)"[^>]*>(.*?)</nav>~s', $html, $m)) {
        echo "[nav class] {$m[1]}\n";
    } elseif (preg_match('~class="([^"]*footer-nav[^"]*)"~', $html, $m)) {
        echo "[footer-nav class] {$m[1]}\n";
    } else {
        echo "[!] 未找到 footer 容器\n";
    }
    // 全部底栏项
    if (preg_match_all('~<a [^>]*class="[^"]*footer-item[^"]*"[^>]*>.*?</a>~s', $html, $ms)) {
        echo "[items] count=" . count($ms[0]) . "\n";
        foreach ($ms[0] as $i => $a) {
            $a1 = preg_replace('/\s+/', ' ', $a);
            echo "  item#{$i}: " . substr($a1, 0, 300) . "\n";
        }
    } else {
        echo "[!] 未找到 footer-item\n";
    }
    // 底栏相关 CSS link/style 引用
    preg_match_all('~<link[^>]*href="([^"]*\.css[^"]*)"[^>]*>~', $html, $ls);
    echo "[css links]\n";
    foreach ($ls[1] as $l) {
        echo "  " . $l . "\n";
    }
    // 底栏容器前后的内联样式块
    foreach (preg_split('~\n~', $html) as $ln) {
        if (preg_match('~footer~i', $ln) && preg_match('~<(style|div|nav)~i', $ln)) {
            echo "[line] " . trim(substr($ln, 0, 200)) . "\n";
        }
    }
    echo "\n";
}
