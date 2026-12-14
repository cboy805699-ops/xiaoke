<?php
declare(strict_types=1);

namespace App\Core;

class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,          // 归一化后的路径，如 /student/3
        public readonly array $get,
        public readonly array $post,
        public readonly array $files,
        public readonly array $server,
    ) {}

    public static function capture(string $pathOverride = ''): self
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        if ($pathOverride !== '') {
            $path = '/' . ltrim($pathOverride, '/');
        }
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $post = $_POST;
        // JSON 请求体解析进 post 数组，插件无需关心传输格式
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode(file_get_contents('php://input') ?: '', true);
            if (is_array($decoded)) {
                $post = $decoded;
            }
        }
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            rtrim($path, '/') ?: '/',
            $_GET,
            $post,
            $_FILES,
            $_SERVER,
        );
    }

    /** 合并查询与表单参数（POST 同名键优先，与 input() 取值顺序一致） */
    public function all(): array
    {
        return array_merge($this->get, $this->post);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $this->get[$key] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->get[$key] ?? $default;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /** 分页页码（2026-12-14 PM 裁定黑C：钳制 [1,1e9]，防超大 page 使 offset 相乘溢出进 LIMIT 致 500） */
    public function page(int $default = 1): int
    {
        $page = (int)($this->get['page'] ?? $default);
        if ($page < 1) {
            $page = 1;
        }
        return min($page, 1000000000);
    }
}
