<?php
/**
 * MiniT —— 零依赖 CLI 测试框架（销课云 v2 专用）。
 *
 * 用法：
 *   require __DIR__ . '/lib.php';
 *   MiniT\test('用例名', function () { MiniT\assert_same(1, 1); });
 *   exit(MiniT\run());
 *
 * 设计约束：
 *   - 不引第三方依赖（与项目"内核极小"原则一致）；
 *   - 每个 test 独立 try/catch，单个失败不影响后续；
 *   - run() 返回失败数（0=全过），可作 exit code 接 CI。
 */
declare(strict_types=1);

namespace MiniT;

const GREEN = "\033[32m";
const RED = "\033[31m";
const DIM = "\033[2m";
const RESET = "\033[0m";

$GLOBALS['__MINIT_TESTS'] = [];
$GLOBALS['__MINIT_FAILS'] = 0;

function test(string $name, callable $fn): void
{
    $GLOBALS['__MINIT_TESTS'][] = [$name, $fn];
}

/**
 * 测试服务器就绪探测：3 次重试 × 5 秒超时，仅接受 2xx/3xx。
 * 旧版 3 秒单次探测在机器繁忙时会把 HTTP 段静默跳过，造成「9/15 也显示全过」的假绿。
 */
function http_ready(string $url): bool
{
    for ($i = 0; $i < 3; $i++) {
        $ch = @curl_init($url);
        if ($ch === false) {
            continue;
        }
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
        @curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 400) {
            return true;
        }
    }
    return false;
}

/** 前置准备（每个用例执行前调用，失败计为该用例失败） */
function beforeEach(callable $fn): void
{
    $GLOBALS['__MINIT_BEFORE'] = $fn;
}

function assert_same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new \AssertionError(
            ($msg !== '' ? $msg . '：' : '') . '期望 ' . var_export($expected, true) . '，实际 ' . var_export($actual, true)
        );
    }
}

function assert_true(bool $cond, string $msg = ''): void
{
    if (!$cond) {
        throw new \AssertionError($msg !== '' ? $msg : '断言为真失败');
    }
}

function assert_false(bool $cond, string $msg = ''): void
{
    if ($cond) {
        throw new \AssertionError($msg !== '' ? $msg : '断言为假失败');
    }
}

/** 断言闭包抛出异常且消息包含指定片段 */
function assert_throws(string $messageContains, callable $fn, string $msg = ''): void
{
    try {
        $fn();
    } catch (\Throwable $e) {
        if ($messageContains !== '' && !str_contains($e->getMessage(), $messageContains)) {
            throw new \AssertionError(($msg !== '' ? $msg . '：' : '') . '异常消息不含「' . $messageContains . '」，实际：' . $e->getMessage());
        }
        return;
    }
    throw new \AssertionError(($msg !== '' ? $msg . '：' : '') . '预期抛出异常但未抛出');
}

/**
 * Windows CLI 下 PHP 8.2 的 openssl 扩展启动时默认 config 路径常缺失
 * （openssl_pkey_new 报 "configuration file routines::no such file"，运行时
 * putenv OPENSSL_CONF 无效——扩展启动时已读取）。返回存在的 openssl.cnf，
 * 供调用点以 openssl_pkey_new(['config' => ...]) 注入；找不到返回 null（交由默认行为）。
 */
function opensslConf(): ?string
{
    foreach ([
        'D:/phpstudy_pro/Extensions/php/php8.2.9nts/extras/ssl/openssl.cnf',
        'D:/phpstudy_pro/Extensions/Apache2.4.39/conf/openssl.cnf',
    ] as $cnf) {
        if (is_file($cnf)) {
            return $cnf;
        }
    }
    return null;
}

/**
 * 二期C：测试口令统一入口——优先环境变量 XK_TEST_PASS_<KEY>，缺省回退原值。
 * 便于 CI/本地覆写，避免测试口令硬编码散落各用例文件。
 */
function test_pass(string $key, string $fallback): string
{
    $v = getenv('XK_TEST_PASS_' . strtoupper($key));
    return is_string($v) && $v !== '' ? $v : $fallback;
}

function run(): int
{
    $before = $GLOBALS['__MINIT_BEFORE'] ?? null;
    $total = count($GLOBALS['__MINIT_TESTS']);
    echo DIM . "MiniT：{$total} 个用例" . RESET . PHP_EOL;
    foreach ($GLOBALS['__MINIT_TESTS'] as $i => [$name, $fn]) {
        try {
            if ($before) {
                ($before)();
            }
            $fn();
            echo GREEN . '  ✓ ' . RESET . $name . PHP_EOL;
        } catch (\Throwable $e) {
            $GLOBALS['__MINIT_FAILS']++;
            echo RED . '  ✗ ' . RESET . $name . PHP_EOL
                . RED . '      ' . $e->getMessage()
                . ' @ ' . basename((string)($e->getFile() ?? '?')) . ':' . (string)($e->getLine() ?? 0)
                . RESET . PHP_EOL;
        }
    }
    $fails = $GLOBALS['__MINIT_FAILS'];
    if ($fails === 0) {
        echo GREEN . "全部通过（{$total}）" . RESET . PHP_EOL;
    } else {
        echo RED . "失败 {$fails}/{$total}" . RESET . PHP_EOL;
    }
    return $fails;
}
