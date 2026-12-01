<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 插件契约：所有业务插件必须实现。
 * 插件 = 一个目录 plugins/{name}/，包含 plugin.json 清单 + 入口类。
 */
interface PluginInterface
{
    /** 插件名（与目录名、plugin.json.name 一致） */
    public function name(): string;

    /** 注册路由。路径自动带插件前缀，如插件 demo 注册 /list -> GET /demo/list */
    public function register(Router $router): void;

    /** 声明菜单项：[['path'=>'demo/list','title'=>'示例','group'=>'教务','icon'=>'book']] */
    public function menu(): array;

    /** 幂等安装：建表、补索引、写种子数据。重复执行不报错。 */
    public function install(): void;
}
