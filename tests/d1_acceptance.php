<?php
/**
 * D1 支付回调切换——验收总清单自动自检（只读，不写任何业务数据）。
 *
 * 对应 docs/D1-ONE-PAGER.md 第五节「验收总清单」15 项：
 *   - 可机器判定的（D-3/D-4 库侧、C-1/C-3/C-5/C-9）在这里给出 PASS/FAIL；
 *   - 必须人工核对的（D-1/D-2/D-5/D-6 生产环境侧、C-2/C-4/C-6/C-7/C-8 商户/真实支付）
 *     输出 MANUAL 并附检查要点，避免"脚本全过就误以为可切换"。
 *
 * 运行：
 *   php tests/d1_acceptance.php
 *   php tests/d1_acceptance.php --host=xiaoke.hdbjwl.cn          # 指定域名（协议按 CLI 缺省 http）
 *   php tests/d1_acceptance.php --host=https://xiaoke.hdbjwl.cn  # 域名+协议一并指定，可完整校验 D-4
 *
 * 退出码：0=无自动项失败（仍可能含 MANUAL 项）；1=存在自动项 FAIL；2=环境/DB 不可用。
 * 注意：本脚本只做只读判定，绝不修改 platform_settings / orders 等任何数据。
 */
declare(strict_types=1);

require __DIR__ . '/../src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}

use App\Core\Db;
use App\Payment\PaymentUrl;
use App\Platform\PlatformSettings;

// ---- CLI 参数：--host=xxx（显式生产域名）-----------------------------------
$cliHost = '';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--host=')) {
        $cliHost = trim(substr($arg, strlen('--host=')));
    }
}
// --host 支持带协议前缀：https://host 时同时置 REQUEST_SCHEME，使 D-4 能校验同协议回调。
if ($cliHost !== '') {
    if (preg_match('#^(https?)://(.+)$#i', $cliHost, $m)) {
        $_SERVER['REQUEST_SCHEME'] = strtolower($m[1]);
        $_SERVER['HTTPS'] = strtolower($m[1]) === 'https' ? 'on' : 'off';
        $_SERVER['HTTP_HOST'] = $m[2];
    } else {
        $_SERVER['HTTP_HOST'] = $cliHost;
    }
}

// ---- DB 启动（只读检查依赖）------------------------------------------------
try {
    $pdo = new PDO(
        'mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4',
        'root',
        '123456',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    Db::boot($pdo);
    // 不激活任何租户：本脚本只查平台级配置/订单，生产库无 demo 租户时也不应中断。
} catch (Throwable $e) {
    fwrite(STDERR, "DB 连接/启动失败：{$e->getMessage()}\n");
    exit(2);
}

/** @return array{code:string,label:string,detail:string} */
function result(string $code, string $label, string $detail): array
{
    return ['code' => $code, 'label' => $label, 'detail' => $detail];
}

/**
 * 输出一行判定。
 *
 * @param array<string,array{code:string,label:string,detail:string}> $results
 */
function emit(string $id, string $title, array $results): void
{
    $r = $results[$id] ?? result('MANUAL', '未实现', '');
    $tag = match ($r['code']) {
        'PASS'   => "\033[32mPASS\033[0m",
        'FAIL'   => "\033[31mFAIL\033[0m",
        default  => "\033[33m" . $r['code'] . "\033[0m",
    };
    printf("[%-7s] %-4s %-22s %s\n", $tag, $id, $title, $r['detail']);
}

/** @param array<string,array{code:string,label:string,detail:string}> $r */
function countCode(array $r, string $code): int
{
    return count(array_filter($r, static fn($v) => $v['code'] === $code));
}

$results = [];

// ========== D 组：生产域名 / 协议 / 端点 =====================================
// D-1 对外域名确定：需人工确认浏览器可访问 + 旧内网地址失效（库侧只能给线索）
$results['D-1'] = result('MANUAL', '需人工', '确认 xiaoke.hdbjwl.cn 为生产入口且 192.168.1.4 不再对外（浏览器访问）');

// D-2 HTTPS 对外：需人工 curl -I 与证书校验
$results['D-2'] = result('MANUAL', '需人工', '执行 curl -I https://xiaoke.hdbjwl.cn/... 确认 200/301/302 且证书有效');

// D-3 反代协议透传：可机器判定——PaymentUrl::scheme() 四路信号
$probeCases = [
    'REQUEST_SCHEME=https'      => ['REQUEST_SCHEME' => 'https', 'HTTPS' => 'off'],
    'HTTPS=on'                  => ['REQUEST_SCHEME' => 'http', 'HTTPS' => 'on'],
    'SERVER_PORT=443'           => ['REQUEST_SCHEME' => 'http', 'HTTPS' => 'off', 'SERVER_PORT' => '443'],
    'X-Forwarded-Proto=https'   => ['REQUEST_SCHEME' => 'http', 'HTTPS' => 'off', 'HTTP_X_FORWARDED_PROTO' => 'https,http'],
];
$saved = [];
foreach (['REQUEST_SCHEME', 'HTTPS', 'SERVER_PORT', 'HTTP_X_FORWARDED_PROTO'] as $k) {
    $saved[$k] = $_SERVER[$k] ?? null;
}
$bad = [];
foreach ($probeCases as $label => $srv) {
    foreach (array_keys($saved) as $k) {
        unset($_SERVER[$k]);
    }
    foreach ($srv as $k => $v) {
        $_SERVER[$k] = $v;
    }
    if (PaymentUrl::scheme() !== 'https') {
        $bad[] = $label;
    }
}
foreach ($saved as $k => $v) {
    if ($v === null) {
        unset($_SERVER[$k]);
    } else {
        $_SERVER[$k] = $v;
    }
}
$results['D-3'] = $bad === []
    ? result('PASS', '自动', '四路 https 信号均被 PaymentUrl::scheme() 识别')
    : result('FAIL', '自动', '未识别：' . implode('、', $bad));

// D-4 回调端口径一致：可机器判定——默认地址 host/协议 + 两条回调路由已注册
$pluginSrc = (string)@file_get_contents(dirname(__DIR__) . '/plugins/platform/PlatformPlugin.php');
$hasWechat = str_contains($pluginSrc, "'/site/pay-notify/wechat'");
$hasAlipay = str_contains($pluginSrc, "'/site/pay-notify/alipay'");
$base = PaymentUrl::baseUrl();
$host = PaymentUrl::host();
// 把关：CLI 无 HTTP_HOST 时 baseUrl() 回退 localhost，此时判 PASS 是假阳性——
// 路由注册虽在，但生产域名/协议并未验证。必须降级 MANUAL，强制用 --host 重跑。
$isFallbackHost = !$cliHost && trim((string)($_SERVER['HTTP_HOST'] ?? '')) === '';
if (!$hasWechat || !$hasAlipay || $base === '') {
    $results['D-4'] = result('FAIL', '自动', '路由缺失或默认基址为空（wechat=' . ($hasWechat ? 'ok' : 'missing') . ' alipay=' . ($hasAlipay ? 'ok' : 'missing') . '）');
} elseif ($isFallbackHost || $host === 'localhost') {
    $results['D-4'] = result('MANUAL', '未验证', "CLI 域名回退为 localhost，未验证生产域名；请用 --host=<生产域名> 重跑（当前基址 {$base}）");
} elseif (!str_starts_with($base, 'https://')) {
    // D1 要求 HTTPS 回调：http 基址不给 PASS，避免"路由在就判绿"的假阳性。
    $results['D-4'] = result('MANUAL', '未验证', "当前基址 {$base} 为 http，未验证 HTTPS 回调；请用 --host=https://<生产域名> 重跑");
} else {
    $results['D-4'] = result('PASS', '自动', "默认基址 {$base}；两条 pay-notify 路由已注册，域名与协议均符合要求");
}

// D-5 回调端点公网可达：需人工从外网 POST（脚本在 CLI 无法代表公网入口）
$results['D-5'] = result('MANUAL', '需人工', '从外网 POST 两端点：微信应 FAIL/签名错误、支付宝应 fail，HTTP 200');

// D-6 无多域名分裂：需人工确认 CDN 回源未改写 Host
$results['D-6'] = result('MANUAL', '需人工', '确认无第二对外域名 / CDN 未改写 Host，HTTP_HOST 唯一');

// ========== C 组：商户凭证 / 落账 ============================================
$cfg = PlatformSettings::getPaymentConfig();

// C-1 微信凭证齐全
$wxMissing = [];
foreach (['wechat_appid', 'wechat_mchid', 'wechat_key'] as $k) {
    if (($cfg[$k] ?? '') === '') {
        $wxMissing[] = $k;
    }
}
$results['C-1'] = $wxMissing === []
    ? result('PASS', '自动', '三键非空，WechatPay::isConfigured()=true')
    : result('FAIL', '自动', '缺失/为空：' . implode('、', $wxMissing) . '（当前库为 demo 模式）');

// C-3 支付宝凭证齐全（public_key 不参与 isConfigured()，单列提示）
$aliMissing = [];
foreach (['alipay_app_id', 'alipay_private_key'] as $k) {
    if (($cfg[$k] ?? '') === '') {
        $aliMissing[] = $k;
    }
}
$aliPubEmpty = ($cfg['alipay_public_key'] ?? '') === '';
$aliDetail = $aliMissing === []
    ? 'isConfigured()=true'
    : '缺失/为空：' . implode('、', $aliMissing) . '（当前库为 demo 模式）';
if ($aliPubEmpty) {
    $aliDetail .= '；alipay_public_key 为空（不参与 isConfigured 但回调验签必需）';
}
$results['C-3'] = ($aliMissing === [] && !$aliPubEmpty)
    ? result('PASS', '自动', $aliDetail)
    : result('FAIL', '自动', $aliDetail);

// C-5 回调 URL 字段留空（路径 B 核心约束）
$notEmpty = [];
foreach (['wechat_notify_url', 'alipay_notify_url'] as $k) {
    if (($cfg[$k] ?? '') !== '') {
        $notEmpty[] = $k . '=' . $cfg[$k];
    }
}
$results['C-5'] = $notEmpty === []
    ? result('PASS', '自动', '两 notify_url 均为空串，符合路径 B（走默认地址）')
    : result('FAIL', '自动', '路径 B 要求留空，但发现：' . implode('；', $notEmpty));

// C-9 对账门禁：调用同目录的只读对账脚本，取退出码
$recon = dirname(__DIR__) . '/tests/pay_reconcile.php';
if (!function_exists('exec') || !is_file($recon)) {
    // 把关：exec 被 disable_functions 禁用或脚本缺失时不可判 FAIL，须转人工，避免致命错误/误拦。
    $results['C-9'] = result('MANUAL', '未验证', '无法自动调用对账脚本（exec 不可用或文件缺失），请手动运行 php tests/pay_reconcile.php');
} else {
    $reconOut = [];
    $reconCode = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($recon) . ' 2>&1', $reconOut, $reconCode);
    $results['C-9'] = $reconCode === 0
        ? result('PASS', '自动', 'pay_reconcile.php 退出码 0，无结构性异常')
        : result('FAIL', '自动', 'pay_reconcile.php 退出码 ' . $reconCode . '：' . mb_substr(implode(' ', $reconOut), 0, 120));
}

// 其余人工项
$results['C-2'] = result('MANUAL', '需人工', '在微信商户平台核对 AppID/商户号/API 密钥，并完成一笔真实扫码');
$results['C-4'] = result('MANUAL', '需人工', '用支付宝签名工具验证应用私钥↔支付宝公钥配对（PKCS#1/PKCS#8）');
$results['C-6'] = result('MANUAL', '需人工', '小额真实下单各一笔（微信 NATIVE / 支付宝 page.pay），确认非 demo 模式');
$results['C-7'] = result('MANUAL', '需人工', '完成支付后查 orders.pay_status=1、trade_no/paid_at、租户 expires_at 顺延');
$results['C-8'] = result('MANUAL', '需人工', '重发通知复核幂等：第二次失败响应、expires_at 不再变化');

// ---- 输出：按 D-1..D-6、C-1..C-9 顺序 ---------------------------------------
echo "D1 验收总清单自检（只读） · host={$host}\n";
echo "============================================================\n";
$titles = [
    'D-1' => '对外域名确定', 'D-2' => 'HTTPS 对外', 'D-3' => '反代协议透传',
    'D-4' => '回调端口径一致', 'D-5' => '端点公网可达', 'D-6' => '无多域名分裂',
    'C-1' => '微信凭证齐全', 'C-2' => '微信凭证真实', 'C-3' => '支付宝凭证齐全',
    'C-4' => '支付宝密钥配对', 'C-5' => '回调 URL 留空', 'C-6' => '真实下单通道',
    'C-7' => '真实回调落账', 'C-8' => '幂等复核', 'C-9' => '对账门禁',
];
foreach ($titles as $id => $title) {
    emit($id, $title, $results);
}
echo "============================================================\n";
printf(
    "汇总：自动 %d 项（PASS %d / FAIL %d），需人工 %d 项\n",
    countCode($results, 'PASS') + countCode($results, 'FAIL'),
    countCode($results, 'PASS'),
    countCode($results, 'FAIL'),
    countCode($results, 'MANUAL')
);
if (countCode($results, 'FAIL') > 0) {
    echo "存在自动项 FAIL → 不得切换，先修复后重跑。\n";
    exit(1);
}
echo "自动项已过；仍需人工 15 项中的 MANUAL 项全部通过方可切换。\n";
exit(0);
