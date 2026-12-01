<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 菜单注册表：收集所有已启用插件的菜单项，按分组归并，
 * 供后台侧边栏统一渲染。新增功能自动出现在菜单里，无需改模板。
 */
class MenuRegistry
{
    /** @var array<string, list<array>> group => items */
    private array $groups = [];

    public function add(string $pluginName, array $items): void
    {
        foreach ($items as $item) {
            $group = (string)($item['group'] ?? $pluginName);
            $this->groups[$group][] = [
                'plugin' => $pluginName,
                'path'   => '/' . $pluginName . '/' . ltrim((string)($item['path'] ?? ''), '/'),
                'title'  => (string)($item['title'] ?? $pluginName),
                'icon'   => (string)($item['icon'] ?? '▪'),
            ];
        }
    }

    /** @return array<string, list<array>> */
    public function all(): array
    {
        return $this->groups;
    }
}
