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
}
