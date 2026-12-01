<?php
declare(strict_types=1);

namespace Plugin\mp;

use App\Core\Request;

/**
 * 小程序 web-view 环境标记（迁移自旧 modules/saas/bootstrap.php L358-405，
 * rememberMiniProgramWebView / isMiniProgramWebViewRequest / clearMiniProgramWebViewFlag）：
 *  - 显式 _mp=1（小程序打开 H5 入口）→ 记忆 30 天 cookie xk_mp；
 *  - 判定 = 显式 _mp 参数 或 UA 匹配 miniProgram（cookie 仅记忆，不参与判定，
 *    避免普通浏览器残留标记误入桥接页——与旧版逐行为一致）。
 */
final class MpWebView
{
    private const COOKIE = 'xk_mp';

    public static function remember(Request $req): void
    {
        if (!$req->query('_mp') && !isset($_REQUEST['_mp'])) {
            return;
        }
        if (!headers_sent()) {
            setcookie(self::COOKIE, '1', [
                'expires'  => time() + 86400 * 30,
                'path'     => '/',
                'secure'   => self::isHttps(),
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE[self::COOKIE] = '1';
    }

    public static function clear(): void
    {
        if (!headers_sent()) {
            setcookie(self::COOKIE, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => self::isHttps(),
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE[self::COOKIE]);
    }

    public static function isMp(?Request $req = null): bool
    {
        $req ??= Request::capture();
        if ($req->query('_mp') || isset($_REQUEST['_mp'])) {
            return true;
        }
        $ua = (string)($req->server['HTTP_USER_AGENT'] ?? '');
        return (bool)preg_match('/miniProgram|MiniProgramEnv|MiniProgram/i', $ua);
    }

    private static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }
}
