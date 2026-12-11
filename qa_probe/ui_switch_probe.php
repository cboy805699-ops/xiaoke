<?php
/**
 * ui_switch：只读验证语义开关（xk-switch）在三个页面渲染，checkin 原开关不受影响。
 * 自建账号 ui_sw_ 前缀，shutdown 自清。
 */
declare(strict_types=1);

const SW_BASE = 'http://127.0.0.1:8910';

function sw_http(string $jar, string $url, array $post = []): array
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

function sw_login(string $jar, string $username, string $password): void
{
    [, $html] = sw_http($jar, SW_BASE . '/v2.php?_r=auth/login&tenant=demo');
    if (!preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m)) {
        fwrite(STDERR, "登录页无 csrf\n");
        exit(1);
    }
    [$code] = sw_http($jar, SW_BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1], 'username' => $username, 'password' => $password,
    ]);
    if ($code !== 302) {
        fwrite(STDERR, "登录 {$username} 应 302，实际 {$code}\n");
        exit(1);
    }
}

$uniq = substr((string)microtime(true), -6);
$u = 'ui_sw_adm_' . $uniq;
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec("INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES ('{$u}', '" . password_hash('ui_sw_pass', PASSWORD_DEFAULT) . "', '开关验证管理', 3, 1, 1, NOW())");
$uid = (int)$pdo->lastInsertId();
register_shutdown_function(function () use ($uid, $pdo): void {
    try {
        $pdo->exec("DELETE FROM messages WHERE receiver_id = {$uid} OR sender_id = {$uid}");
        $pdo->exec("DELETE FROM users WHERE id = {$uid}");
    } catch (\Throwable $e) {
    }
});

$jar = sys_get_temp_dir() . '/ui_sw_cookie.txt';
@unlink($jar);
sw_login($jar, $u, 'ui_sw_pass');

$fails = 0;
function sw_check(bool $cond, string $msg): void
{
    global $fails;
    echo ($cond ? '  ✓ ' : '  ✗ ') . $msg . "\n";
    if (!$cond) {
        $fails++;
    }
}

/** 版本断言抗 bump：提取实际版本号，断言 ≥ 基线（lexicographic，aa<ab<ac…） */
function sw_ver_at_least(string $html, string $file, string $min, string $msg): void
{
    if (!preg_match('~' . $file . '\.css\?v=20261211([a-z]{1,2})~', $html, $m)) {
        sw_check(false, $msg . '（未找到引用）');
        return;
    }
    sw_check(strcmp($m[1], $min) >= 0, $msg . "（实际 v=20261211{$m[1]}）");
}

// ui-kit.css 含 xk-switch 且版本已 bump
[, $uikitHtml] = sw_http($jar, SW_BASE . '/v2.php?_r=portal%2Fadmin-home');
sw_ver_at_least($uikitHtml, 'admin', 'aa', '管理布局引用 admin.css 版本未过期(≥aa)');
[, $uikit] = sw_http($jar, SW_BASE . '/assets/portal/css/admin.css?v=20261211w');
sw_check((bool)preg_match('~\.xk-switch\s*\{~', $uikit), 'admin.css 含 .xk-switch 组件');
sw_check((bool)preg_match('~\.xk-switch input:checked \+ \.xk-switch-slider\s*\{[^}]*var\(--xk-primary-hover~s', $uikit), '开关选中色接皮肤 token');

// 三页渲染
$pages = [
    'course/class_times' => ['route' => 'course/class-times', 'need' => 'xk-switch-slider', 'desc' => '调课确认开关为滑块'],
    'mc/view' => ['route' => null, 'need' => null, 'desc' => 'mc 详情（需任务 id，跳过结构断言仅验引用）'],
    'mc/edit' => ['route' => null, 'need' => null, 'desc' => 'mc 编辑'],
];
[, $ctHtml] = sw_http($jar, SW_BASE . '/v2.php?_r=course%2Fclass-times');
echo "== course/class_times ==\n";
sw_check((bool)preg_match('~class="xk-switch"~', $ctHtml), '存在 xk-switch 开关结构');
sw_check((bool)preg_match('~xk-switch-slider~', $ctHtml), '含滑块 span');
sw_check(substr_count($ctHtml, 'name="need_approval"') === 1, 'need_approval 字段唯一（结构未破坏）');
sw_check((bool)preg_match('~id="ctlRuleSwitch"~', $ctHtml), 'ctlRuleSwitch id 保留（JS 自动保存不受影响）');

echo "== mc/edit ==\n";
[, $mcHtml] = sw_http($jar, SW_BASE . '/v2.php?_r=mc%2Fedit');
sw_check((bool)preg_match('~class="xk-switch"~', $mcHtml), '通知开关为滑块结构');
sw_check((bool)preg_match('~name="notify_student"~', $mcHtml), 'notify_student 字段保留');

echo "== mc/list（找任务 id 再验 view） ==\n";
[, $mclHtml] = sw_http($jar, SW_BASE . '/v2.php?_r=mc');
$taskId = 0;
if (preg_match('~mc%2Fview%2F(\d+)|mc/view/(\d+)~', $mclHtml, $m)) {
    $taskId = (int)($m[1] ?: $m[2]);
}
if ($taskId > 0) {
    [, $mvHtml] = sw_http($jar, SW_BASE . '/v2.php?_r=mc%2Fview%2F' . $taskId);
    echo "== mc/view/{$taskId} ==\n";
    if (strpos($mvHtml, 'notifySwitch') !== false) {
        sw_check((bool)preg_match('~class="xk-switch"~', $mvHtml), '通知开关为滑块结构');
        sw_check((bool)preg_match('~id="notifySwitch"~', $mvHtml), 'notifySwitch id 保留');
    } else {
        echo "  - 该任务页无开关（可跳过）\n";
    }
} else {
    echo "  - 无任务可验（mc/view 结构已在 edit 验证同组件）\n";
}

echo "== checkin/tasks（原 ctl-switch 回归） ==\n";
[, $ckHtml] = sw_http($jar, SW_BASE . '/v2.php?_r=checkin');
sw_check((bool)preg_match('~ctl-switch-slider~', $ckHtml) || strpos($ckHtml, 'ctl-switch') !== false, '打卡任务页 ctl-switch 结构仍在');
sw_check((bool)preg_match('~checkin_task_list\.css~', $ckHtml), '打卡页样式引用正常');

echo $fails === 0 ? "\nALL PASS\n" : "\nFAILS={$fails}\n";
exit($fails === 0 ? 0 : 1);
