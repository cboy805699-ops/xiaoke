<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 动态路由器：插件在 register() 中向它注册路由。
 * 支持路径参数 {id}，支持路由级中间件（闭包，依次执行）。
 */
class Router
{
    /** @var array<string, list<array{pattern:string, regex:string, handler:mixed, middleware:array}>> */
    private array $routes = ['GET' => [], 'POST' => []];

    /** @var list<callable> 全局中间件（所有路由都过） */
    private array $globalMiddleware = [];

    /** 当前路由分组前缀（scope() 期间生效） */
    private string $prefix = '';

    /**
     * 路由分组：scope('demo', fn($r) => $r->get('/', ...))
     * 组内注册的路由自动加上 /demo 前缀。插件注册统一走此方法。
     */
    public function scope(string $prefix, callable $fn): void
    {
        $old = $this->prefix;
        $this->prefix = '/' . trim($prefix, '/');
        $fn($this);
        $this->prefix = $old;
    }

    public function get(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    /** 同一 pattern 同时注册 GET+POST（表单页面常用） */
    public function any(string $pattern, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
        $this->add('POST', $pattern, $handler, $middleware);
    }

    public function use(callable $middleware): void
    {
        $this->globalMiddleware[] = $middleware;
    }

    private function add(string $method, string $pattern, mixed $handler, array $middleware): void
    {
        $trimmed = trim($pattern, '/');
        $pattern = $this->prefix . ($trimmed === '' ? '' : '/' . $trimmed);
        if ($pattern === '') {
            $pattern = '/';
        }
        // {id} / {slug:path} -> 命名捕获组
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)(?::path)?\}#', '(?P<$1>[^/]+)', $pattern);
        $this->routes[$method][] = [
            'pattern'    => $pattern,
            'regex'      => '#^' . $regex . '$#',
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $req): never
    {
        foreach ($this->routes[$req->method] ?? [] as $route) {
            if (!preg_match($route['regex'], $req->path, $m)) {
                continue;
            }
            $params = [];
            foreach ($m as $k => $v) {
                if (is_string($k)) {
                    $params[$k] = $v;
                }
            }
            foreach ($this->globalMiddleware as $mw) {
                $mw($req);
            }
            foreach ($route['middleware'] as $mw) {
                $mw($req);
            }
            $handler = $route['handler'];
            if (is_array($handler) && is_string($handler[0])) {
                $handler[0] = new $handler[0](); // [Class::class,'method'] -> 实例化
            }
            $handler($req, ...array_values($params));
            // handler 正常返回（未调用 Response 系列方法）时视为空响应
            Response::html('');
        }
        Response::notFound("未找到路由 {$req->method} {$req->path}");
    }

    /** @return list<string> 已注册路由描述（调试用） */
    public function dump(): array
    {
        $out = [];
        foreach ($this->routes as $method => $list) {
            foreach ($list as $r) {
                $out[] = "$method {$r['pattern']}";
            }
        }
        return $out;
    }
}
