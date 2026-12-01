<?php
/**
 * 全局帮助函数（轻量，只有几个高频调用）。
 */
declare(strict_types=1);

use App\Core\App;
use App\Core\View;

/** 渲染模板：view('demo::list', [...]) */
function view(string $template, array $data = []): string
{
    return App::instance()->view->render($template, $data);
}

/** HTML 转义 */
function e(mixed $value): string
{
    return View::e($value);
}
