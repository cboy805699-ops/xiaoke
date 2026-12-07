<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 模板渲染：优先插件自己的 views/ 目录，也可渲染内核级模板。
 * 模板中可用 $data 的键作为变量，$this->e() 转义输出。
 */
class View
{
    public function __construct(private string $rootDir) {}

    public function render(string $template, array $__vars = []): string
    {
        // 约定：模板名 "demo::list" -> plugins/demo/views/list.php；"error/404" -> src/views/error/404.php
        if (str_contains($template, '::')) {
            [$plugin, $name] = explode('::', $template, 2);
            $file = $this->rootDir . "/plugins/" . strtolower($plugin) . "/views/{$name}.php";
        } else {
            $file = $this->rootDir . "/src/views/{$template}.php";
        }
        if (!is_file($file)) {
            throw new \RuntimeException("视图不存在: {$template} ({$file})");
        }
        // 参数不可叫 $data：模板键 'data' 会被 EXTR_SKIP 跳过
        extract($__vars, EXTR_SKIP);
        ob_start();
        include $file;
        return (string)ob_get_clean();
    }

    /** HTML 转义输出的语法糖 */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
