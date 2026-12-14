<?php
declare(strict_types=1);

namespace App\Core;

class Response
{
    public static function html(string $content, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo $content;
        exit;
    }

    public static function view(string $content, int $status = 200): never
    {
        self::html($content, $status);
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function jsonOk(mixed $data = null): never
    {
        self::json(['ok' => 1, 'data' => $data]);
    }

    public static function jsonError(string $message, int $code = 1, int $status = 400): never
    {
        self::json(['ok' => 0, 'code' => $code, 'message' => $message], $status);
    }

    public static function redirect(string $url, int $status = 302): never
    {
        header('Location: ' . $url, true, $status);
        exit;
    }

    public static function notFound(string $message = '页面不存在'): never
    {
        self::html('<h1>404</h1><p>' . htmlspecialchars($message, ENT_QUOTES) . '</p>', 404);
    }

    /**
     * 黑E 统一未授权口径：已登录但无权限时输出统一样式 403 页。
     * 主文案固定（口径统一），$detail 仅作可选原因小字；未登录场景不走这里
     * （由 Auth::requireUser/requireAny 统一 302 跳登录页）。
     */
    public static function forbidden(string $detail = ''): never
    {
        $detailHtml = $detail !== ''
            ? '<p class="fd-detail" style="font-size:13px;color:#64748b;margin-bottom:24px;line-height:1.6">'
                . htmlspecialchars($detail, ENT_QUOTES) . '</p>'
            : '';
        $page = <<<'HTML'
<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f1f5f9;font-family:system-ui,-apple-system,'PingFang SC','Microsoft YaHei',sans-serif;margin:0">
  <div style="background:#fff;border-radius:12px;padding:40px 36px;max-width:360px;width:calc(100% - 48px);text-align:center;box-shadow:0 4px 24px rgba(15,23,42,.08)">
    <div style="width:56px;height:56px;margin:0 auto 16px;border-radius:50%;background:#fef2f2;display:flex;align-items:center;justify-content:center;font-size:26px">🔒</div>
    <div style="font-size:17px;font-weight:600;color:#0f172a;margin-bottom:8px">您没有访问该页面的权限</div>
    <!--FD_DETAIL-->
    <button onclick="history.length>1?history.back():location.replace('/')" style="padding:9px 28px;border:none;border-radius:8px;background:#2563eb;color:#fff;font-size:14px;cursor:pointer">返回</button>
  </div>
</div>
HTML;
        self::html(str_replace('<!--FD_DETAIL-->', $detailHtml, $page), 403);
    }
}
