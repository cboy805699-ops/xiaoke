<?php
/**
 * 框架回归：_r 风格 URL 的租户会话恢复（TenantResolver::shouldRestoreFromSession 修复）。
 *
 * 背景：修复前 shouldRestoreFromSession 只认旧式 action / app=tenant 参数，_r 请求
 * 一律拒绝会话恢复，导致本地开发/无域名解析环境下 _r 页面租户上下文丢失（id=0）。
 * 修复后：_r 非空即允许恢复，仅排除 platform/ 前缀（官网 + 平台后台保持公共上下文）。
 *
 * 运行：
 *   CLI 段（无需服务器）：php tests/r_tenant_test.php
 *   HTTP 段（8910 服务器在线时自动执行）：登录后不带 tenant 参数访问学员列表，
 *   修复前该请求 tenant_id=0 列表为空，修复后应含自建 pt_ 学员。
 *
 * 场景（子进程模式：php tests/r_tenant_test.php --scene <sN>）：
 *   s1  session有slug + _r=student/list        期望 TENANT / demo租户id（修复生效）
 *   s2  session有slug + _r=platform/site/home  期望 WEBSITE / 0（platform 排除）
 *   s3  session无slug + _r=student/list        期望 WEBSITE / 0（无会话可恢复，行为不变）
 *   s4  session有slug + _r=student/list&tenant 期望 TENANT（显式参数优先，回归锚点）
 *   s5  session有slug + _r=portal/home         期望 TENANT / demo租户id（portal 直依赖 id()）
 */
declare(strict_types=1);

// ---- 子进程模式：输出单场景 JSON 后立即退出 ----
if (($argv[1] ?? '') === '--scene') {
    $scene = $argv[2] ?? '';
    $root = dirname(__DIR__);
    require $root . '/src/Core/Autoloader.php';
    (new App\Core\Autoloader($root))->register();
    require $root . '/src/helpers.php';
    $legacyRoot = getenv('XIAOKE_LEGACY_ROOT') ?: 'D:/xiaoke';
    require $legacyRoot . '/modules/config.php';
    require $legacyRoot . '/modules/db.php';
    App\Core\Db::boot(\Database::getInstance()->getConnection());

    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HOST'] = '127.0.0.1:8910';
    $_SERVER['REQUEST_URI'] = '/v2.php';
    $_GET = [];
    switch ($scene) {
        case 's1':
        case 's3':
            $_GET['_r'] = 'student/list';
            break;
        case 's2':
            $_GET['_r'] = 'platform/site/home';
            break;
        case 's4':
            $_GET['_r'] = 'student/list';
            $_GET['tenant'] = 'demo';
            break;
        case 's5':
            $_GET['_r'] = 'portal/home';
            break;
        default:
            fwrite(STDERR, "unknown scene {$scene}\n");
            exit(2);
    }

    App\Auth\Session::start($legacyRoot);
    if ($scene !== 's3') {
        $_SESSION['tenant_slug'] = 'demo';
        $_SESSION['tenant_id'] = (int)App\Core\Db::scalar("SELECT id FROM tenants WHERE slug = 'demo'");
    }

    $ctx = App\Tenant\TenantResolver::resolve(App\Core\Request::capture());
    echo json_encode([
        'scene'     => $scene,
        'context'   => $ctx,
        'tenant_id' => App\Tenant\TenantResolver::id(),
    ]);
    exit(0);
}

// ---- 父进程模式：MiniT 断言 ----
require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\run;
use function MiniT\test;

const PT_TENANT = 1;
const BASE = 'http://127.0.0.1:8910';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
Db::boot($pdo);
$demoId = (int)Db::scalar("SELECT id FROM tenants WHERE slug = 'demo'");
if ($demoId <= 0) {
    fwrite(STDERR, "demo 租户不存在，终止\n");
    exit(1);
}

$php = PHP_BINARY;
$self = __FILE__;

/** 运行单场景子进程并返回解码后的结果数组 */
function probe(string $scene): array
{
    global $php, $self;
    $out = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($self) . ' --scene ' . escapeshellarg($scene) . ' 2>&1');
    $data = json_decode((string)$out, true);
    if (!is_array($data)) {
        return ['scene' => $scene, 'context' => 'error', 'tenant_id' => -1, 'raw' => $out];
    }
    return $data;
}

test('s1：session 有租户 + _r=student/list 应恢复租户上下文', function () use ($demoId) {
    $r = probe('s1');
    assert_same('tenant', $r['context'], 's1 context 应为 tenant');
    assert_same($demoId, $r['tenant_id'], 's1 应恢复 demo 租户');
});

test('s2：_r=platform/* 不从租户会话恢复（官网+平台后台保持公共上下文）', function () {
    $r = probe('s2');
    assert_same('website', $r['context'], 's2 context 应为 website');
    assert_same(0, $r['tenant_id'], 's2 tenant_id 应为 0');
});

test('s3：session 无租户 + _r 请求行为不变（落 website 兜底）', function () {
    $r = probe('s3');
    assert_same('website', $r['context'], 's3 context 应为 website');
    assert_same(0, $r['tenant_id'], 's3 tenant_id 应为 0');
});

test('s4：显式 tenant 参数仍优先于会话恢复（回归锚点）', function () use ($demoId) {
    $r = probe('s4');
    assert_same('tenant', $r['context'], 's4 context 应为 tenant');
    assert_same($demoId, $r['tenant_id'], 's4 应激活显式指定的租户');
});

test('s5：_r=portal/home 应恢复租户（portal 无 slug 兜底，直依赖 id()）', function () use ($demoId) {
    $r = probe('s5');
    assert_same('tenant', $r['context'], 's5 context 应为 tenant');
    assert_same($demoId, $r['tenant_id'], 's5 应恢复 demo 租户');
});

// ---- HTTP 强区分用例（服务器未启动则跳过） ----

$cookieFile = tempnam(sys_get_temp_dir(), 'rtenant');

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

$serverUp = false;
try {
    $ch = curl_init(BASE . '/v2.php?_r=portal/home');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3]);
    curl_exec($ch);
    $serverUp = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE) > 0;
    curl_close($ch);
} catch (\Throwable $e) {
}

if (!$serverUp) {
    fwrite(STDOUT, "[skip] 测试服务器未启动（8910），HTTP 段跳过\n");
}

if ($serverUp) {
    // 自建 pt 管理员 + pt 学员（shutdown 清理，不动真实数据）
    $GLOBALS['__RT_USER_IDS'] = [];
    register_shutdown_function(function (): void {
        $uids = implode(',', $GLOBALS['__RT_USER_IDS'] ?: [0]);
        Db::execute("DELETE FROM student_courses WHERE student_id IN ({$uids})");
        Db::execute("DELETE FROM messages WHERE receiver_id IN ({$uids}) OR sender_id IN ({$uids})");
        Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    });

    $uniq = substr((string)microtime(true), -6);
    $adminName = 'rt_admin_' . $uniq;
    $studentName = 'rt_stu_' . $uniq;
    Db::execute(
        'INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES (?, ?, ?, 3, ?, 1, NOW())',
        [$adminName, md5('rt_pass123'), 'RT管理员', PT_TENANT]
    );
    $adminId = (int)Db::scalar('SELECT id FROM users WHERE username = ?', [$adminName]);
    Db::execute(
        'INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES (?, ?, ?, 1, ?, 1, NOW())',
        [$studentName, md5('rt_pass123'), 'RT学员' . $uniq, PT_TENANT]
    );
    $studentId = (int)Db::scalar('SELECT id FROM users WHERE username = ?', [$studentName]);
    $GLOBALS['__RT_USER_IDS'] = [$adminId, $studentId];

    test('HTTP：登录 demo 租户（会话写入 tenant_slug/tenant_id）', function () use ($adminName) {
        [, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
        assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '登录页应含 csrf');
        [$code] = http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
            '_csrf' => $m[1], 'username' => $adminName, 'password' => 'rt_pass123',
        ]);
        assert_same(302, $code, '登录成功应 302');
    });

    test('HTTP：登录后不带 tenant 参数访问 _r=student，应恢复租户并渲染列表（修复强区分）', function () use ($studentName) {
        [$code, $html] = http('GET', BASE . '/v2.php?_r=student');
        assert_same(200, $code, '学员列表应 200（修复前 tenant_id=0 列表为空/被拦）');
        assert_true(str_contains($html, $studentName), '列表应含自建 pt 学员（证明租户上下文已恢复）');
    });

    test('HTTP：登录后不带 tenant 参数访问 _r=platform/site/home，应保持公共上下文不 403', function () {
        [$code, $html] = http('GET', BASE . '/v2.php?_r=platform/site/home');
        assert_same(200, $code, '官网首页应 200（platform 前缀不恢复租户）');
        assert_true(str_contains($html, '<html') || str_contains($html, '<!DOCTYPE'), '应返回正常页面');
    });
}

exit(run());
