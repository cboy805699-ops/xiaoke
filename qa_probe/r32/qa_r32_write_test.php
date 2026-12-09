<?php
/**
 * QA R3-2 独立写操作实测（qa 前缀：qa_r32_）。
 * 覆盖：推广人 POST 新增 → 详情 GET → 核销 GET（按钮原 href 语义）→ 数据归零；
 *       booking 字段 POST 保存；copybook 表单打开 + 「从字库填入」JS 入口存在。
 * 结束自动清理 qa_r32_ 数据，不动其他前缀。
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/r32/qa_r32_write_test.php
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/tests/lib.php';
require dirname(__DIR__, 2) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__, 2)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\http_ready;
use function MiniT\run;
use function MiniT\test;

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
if (!TenantResolver::activateTenant('demo')) {
    fwrite(STDERR, "无法激活 demo 租户，终止\n");
    exit(1);
}

$GLOBALS['__QA_R32_USER_IDS'] = [];
$GLOBALS['__QA_R32_PROMOTER_IDS'] = [];
$GLOBALS['__QA_R32_FIELD_IDS'] = [];
$GLOBALS['__QA_R32_COOKIES'] = [];
register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__QA_R32_USER_IDS'] ?: [0]);
    Db::execute("DELETE FROM messages WHERE receiver_id IN ({$uids}) OR sender_id IN ({$uids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids}) OR username LIKE 'qa\\_r32%'");
    $pids = implode(',', $GLOBALS['__QA_R32_PROMOTER_IDS'] ?: [0]);
    Db::execute("DELETE FROM promoter_commissions WHERE promoter_id IN ({$pids})");
    Db::execute("DELETE FROM referrals WHERE promoter_id IN ({$pids})");
    Db::execute("DELETE FROM promoters WHERE id IN ({$pids}) OR name LIKE 'qa\\_r32%' OR code LIKE 'QR32%' OR username LIKE 'qa\\_r32%'");
    $fids = implode(',', $GLOBALS['__QA_R32_FIELD_IDS'] ?: [0]);
    Db::execute("DELETE FROM booking_form_fields WHERE id IN ({$fids}) OR field_name LIKE 'qa\\_r32\\_%'");
    foreach ($GLOBALS['__QA_R32_COOKIES'] as $file) {
        @unlink($file);
    }
    echo "[cleanup] qa_r32_ 数据已清理归零\n";
});

function qaHttp(string $jar, string $url, ?array $post = null): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($post !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

/** 取开通指定 feature 的租户，建 qa_r32_ 管理员并登录 */
function qaAdminFor(string $feature): array
{
    $slug = (string)Db::scalar(
        'SELECT t.slug FROM tenants t JOIN plan_features pf ON pf.plan_id = t.plan_id '
        . 'JOIN features f ON f.id = pf.feature_id WHERE f.code = ? ORDER BY t.id LIMIT 1',
        [$feature]
    );
    if ($slug === '') {
        return ['', 0];
    }
    $tenantId = (int)Db::scalar('SELECT id FROM tenants WHERE slug = ?', [$slug]);
    $username = 'qa_r32_admin_' . substr((string)microtime(true), -7);
    Db::execute(
        'INSERT INTO users (username, password, real_name, role, tenant_id, status, created_at) VALUES (?, ?, ?, 3, ?, 1, NOW())',
        [$username, password_hash('qa_r32_pass', PASSWORD_DEFAULT), 'QA-R32管理员', $tenantId]
    );
    $GLOBALS['__QA_R32_USER_IDS'][] = (int)Db::scalar('SELECT id FROM users WHERE username = ?', [$username]);
    $jar = tempnam(sys_get_temp_dir(), 'qa_r32');
    $GLOBALS['__QA_R32_COOKIES'][] = $jar;
    [, $html] = qaHttp($jar, BASE . '/v2.php?_r=auth/login&tenant=' . $slug);
    assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '登录页应含 csrf');
    [$code] = qaHttp($jar, BASE . '/v2.php?_r=auth/login&tenant=' . $slug, [
        '_csrf' => $m[1], 'username' => $username, 'password' => 'qa_r32_pass',
    ]);
    assert_same(302, $code, '登录应 302');
    return [$jar, $slug];
}

function qaCsrf(string $jar, string $url): string
{
    [, $html] = qaHttp($jar, $url);
    assert_true(preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m) === 1, '表单页应含 csrf: ' . $url);
    return $m[1];
}

if (!http_ready(BASE . '/v2.php?_r=portal/home')) {
    fwrite(STDERR, "8910 未就绪，终止\n");
    exit(1);
}

// ---------- 1. 推广人 新增 → 详情 → 核销 ----------
[$rfJar, $rfSlug] = qaAdminFor('referral.system');
if ($rfSlug !== '') {
    $listUrl = BASE . '/v2.php?_r=referral/promoters&tenant=' . $rfSlug;
    $addUrl = BASE . '/v2.php?_r=referral/promoters/add&tenant=' . $rfSlug;
    $code = 'QR32' . strtoupper(substr(md5((string)microtime(true)), 0, 4));

    test('写实测：推广人 POST 新增成功并出现在列表', function () use ($rfJar, $addUrl, $listUrl, $code) {
        // 旧版表单无 CSRF 字段，路由亦未挂 Csrf 中间件 —— 直接 POST
        [$c] = qaHttp($rfJar, $addUrl, [
            'username' => 'qa_r32_u' . substr((string)microtime(true), -6),
            'password' => 'qa_r32_pw123',
            'name' => 'qa_r32_推广人甲',
            'phone' => '13800009999',
            'code' => $code,
            'status' => '1',
            'commission_type' => '1',
            'commission_value' => '12.5',
        ]);
        assert_same(302, $c, '新增保存应 302 回列表');
        [, $html] = qaHttp($rfJar, $listUrl);
        assert_true(str_contains($html, 'qa_r32_推广人甲'), '列表应出现新推广人');
        assert_true(str_contains($html, $code), '推荐码正确');
        $GLOBALS['__QA_R32_PID'] = (int)Db::scalar('SELECT id FROM promoters WHERE code = ? LIMIT 1', [$code]);
        Db::execute('UPDATE promoters SET total_commission = 88.88 WHERE id = ?', [$GLOBALS['__QA_R32_PID']]);
    });

    $GLOBALS['__QA_R32_CODE'] = $code;
    $GLOBALS['__QA_R32_PID'] = 0;
    $GLOBALS['__QA_R32_PROMOTER_IDS'][] = &$GLOBALS['__QA_R32_PID'];

    test('写实测：详情页 GET 200 且页头/编辑入口 href 不变', function () use ($rfJar, $rfSlug) {
        $pid = $GLOBALS['__QA_R32_PID'];
        [$c, $html] = qaHttp($rfJar, BASE . '/v2.php?_r=referral/promoters/detail/' . $pid . '&tenant=' . $rfSlug);
        assert_same(200, $c);
        assert_true(str_contains($html, '<h1><i class="fa-solid fa-user"></i>推广人详情</h1>'), '详情页头');
        assert_true(preg_match('/xk-btn xk-btn-primary" href="[^"]*edit%2F' . $pid . '["&]/', $html) === 1, '页头编辑 href 不变');
    });

    test('写实测：核销走原 GET href，佣金清零', function () use ($rfJar, $rfSlug, $listUrl) {
        $pid = $GLOBALS['__QA_R32_PID'];
        [$c] = qaHttp($rfJar, BASE . '/v2.php?_r=referral/promoters/settle/' . $pid . '&tenant=' . $rfSlug);
        assert_same(302, $c, '核销应 302 回列表');
        [, $html] = qaHttp($rfJar, $listUrl . '&msg=settled');
        assert_true(str_contains($html, '佣金已发放（已核销）'), '核销成功提示');
        assert_same('0.00', (string)Db::scalar('SELECT total_commission FROM promoters WHERE id = ?', [$pid]), '累计佣金应清零');
    });

    test('写实测：核销后列表不再出现核销按钮（total_commission=0）', function () use ($rfJar, $rfSlug) {
        $pid = $GLOBALS['__QA_R32_PID'];
        [, $html] = qaHttp($rfJar, BASE . '/v2.php?_r=referral/promoters&tenant=' . $rfSlug);
        $seg = strstr($html, 'detail/' . $pid) ?: '';
        assert_true(!str_contains($seg, 'is-settle'), '佣金为 0 时该行无核销按钮');
    });
}

// ---------- 2. booking 字段 POST 保存 ----------
[$bkJar, $bkSlug] = qaAdminFor('booking.system');
if ($bkSlug !== '') {
    $createUrl = BASE . '/v2.php?_r=booking/fields/create&tenant=' . $bkSlug;
    test('写实测：booking 字段 POST 保存入库并在列表出现', function () use ($bkJar, $bkSlug, $createUrl) {
        $csrf = qaCsrf($bkJar, $createUrl);
        [$c] = qaHttp($bkJar, $createUrl, [
            '_csrf' => $csrf,
            'field_name' => 'qa_r32_field',
            'field_label' => 'qa_r32_测试字段',
            'field_type' => 'text',
            'options' => '',
            'is_required' => '1',
            'sort_order' => '99',
            'status' => '1',
        ]);
        assert_same(302, $c, '字段保存应 302');
        $fid = (int)Db::scalar("SELECT id FROM booking_form_fields WHERE field_name = 'qa_r32_field' AND tenant_id = ?", [TenantResolver::id()]);
        assert_true($fid > 0, '字段应入库');
        $GLOBALS['__QA_R32_FIELD_IDS'][] = $fid;
        [, $html] = qaHttp($bkJar, BASE . '/v2.php?_r=booking&tenant=' . $bkSlug);
        assert_true(str_contains($html, 'qa_r32_测试字段'), '列表应出现新字段');
    });
}

// ---------- 3. copybook 表单打开 + 从字库填入 JS ----------
[$cbJar, $cbSlug] = qaAdminFor('copybook.system');
if ($cbSlug !== '') {
    test('写实测（只读）：copybook 创建字帖页打开 + 从字库填入 JS 入口', function () use ($cbJar, $cbSlug) {
        [$c, $html] = qaHttp($cbJar, BASE . '/v2.php?_r=copybook/create&tenant=' . $cbSlug);
        assert_same(200, $c);
        assert_true(str_contains($html, '<h1><i class="fa-solid fa-pen-fancy"></i>创建字帖</h1>'), '创建字帖页头');
        assert_true(preg_match('/从字库填入|fillFrom|charLibrary|char_library/i', $html) === 1, '从字库填入 JS 入口存在');
        assert_true(str_contains($html, 'name="title"'), '字帖表单字段保留');
    });
    test('写实测（只读）：copybook 编辑态打开', function () use ($cbJar, $cbSlug) {
        $cbTid = (int)Db::scalar('SELECT id FROM tenants WHERE slug = ?', [$cbSlug]);
        $cid = (int)Db::scalar('SELECT id FROM copybooks WHERE tenant_id = ? ORDER BY id LIMIT 1', [$cbTid]);
        if ($cid === 0) {
            echo "  [info] 无既有字帖，编辑态跳过\n";
            return;
        }
        [$c, $html] = qaHttp($cbJar, BASE . '/v2.php?_r=copybook/edit/' . $cid . '&tenant=' . $cbSlug);
        assert_same(200, $c);
        assert_true(str_contains($html, '编辑字帖'), '编辑态页头');
    });
}

exit(run());
