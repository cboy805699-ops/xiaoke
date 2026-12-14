<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 插件管理器：
 *  1. 扫描 plugins 目录下每个插件目录中的 plugin.json
 *  2. 校验清单字段与依赖（requires 拓扑排序）
 *  3. 实例化入口类，注册路由与菜单
 *  4. 提供 install / 启停信息
 * 插件入口类命名约定：Plugin\{name}\{Name}Plugin，位于 plugins/{name}/{Name}Plugin.php
 */
class PluginManager
{
    /** @var array<string, array{manifest:array, instance:PluginInterface}> */
    private array $plugins = [];

    /** @var list<string> 装载失败的插件与原因 */
    private array $errors = [];

    public function __construct(
        private string $rootDir,
        private Router $router,
        private MenuRegistry $menu,
        /** @var list<string> 启用的插件名，空数组=全部启用 */
        private array $enabled = [],
        /** @var list<string> 禁用的插件名（白8：生产环境经 XIAOKE_DISABLED_PLUGINS 关闭 demo 等），优先于 enabled */
        private array $disabled = [],
    ) {}

    /** 扫描并装载所有插件。返回成功装载数。 */
    public function boot(): int
    {
        $manifests = $this->scan();
        $ordered = $this->sortByDeps($manifests);
        $loaded = 0;
        foreach ($ordered as $name => $manifest) {
            if (in_array($name, $this->disabled, true)) {
                continue;
            }
            if ($this->enabled !== [] && !in_array($name, $this->enabled, true)) {
                continue;
            }
            $instance = $this->instantiate($name, $manifest);
            if ($instance === null) {
                continue;
            }
            // 插件路由统一挂在 /{插件名}/ 前缀下，插件之间互不冲突
            $this->router->scope($name, fn($r) => $instance->register($r));
            $menuItems = array_merge($manifest['menu'] ?? [], $instance->menu());
            $this->menu->add($name, $menuItems);
            $this->plugins[$name] = ['manifest' => $manifest, 'instance' => $instance];
            $loaded++;
        }
        return $loaded;
    }

    private function scan(): array
    {
        $out = [];
        foreach (glob($this->rootDir . '/plugins/*/plugin.json') ?: [] as $file) {
            $name = basename(dirname($file));
            $json = json_decode((string)file_get_contents($file), true);
            if (!is_array($json) || ($json['name'] ?? '') !== $name) {
                $this->errors[] = "{$name}: plugin.json 缺失或 name 与目录名不一致";
                continue;
            }
            $json['requires'] = array_map('strtolower', $json['requires'] ?? []);
            $out[$name] = $json;
        }
        return $out;
    }

    /** 按依赖拓扑排序；缺依赖的插件报错跳过 */
    private function sortByDeps(array $manifests): array
    {
        $ordered = [];
        $resolved = [];
        $remaining = $manifests;
        while ($remaining) {
            $progress = false;
            foreach ($remaining as $name => $m) {
                $missing = array_filter($m['requires'], fn($d) => !isset($resolved[$d]));
                if ($missing === []) {
                    $ordered[$name] = $m;
                    $resolved[$name] = true;
                    unset($remaining[$name]);
                    $progress = true;
                }
            }
            if (!$progress) {
                foreach ($remaining as $name => $m) {
                    $this->errors[] = "{$name}: 依赖缺失 " . implode(',', array_keys(array_flip($m['requires'])) ?: []) ?: '';
                    $this->errors[] = "{$name}: 循环依赖或依赖缺失，未装载";
                }
                break;
            }
        }
        return $ordered;
    }

    private function instantiate(string $name, array $manifest): ?PluginInterface
    {
        $classBasename = ucfirst($name) . 'Plugin';
        $class = 'Plugin\\' . $name . '\\' . $classBasename;
        if (!class_exists($class)) {
            $this->errors[] = "{$name}: 入口类 {$class} 不存在";
            return null;
        }
        $instance = new $class();
        if (!$instance instanceof PluginInterface) {
            $this->errors[] = "{$name}: 入口类未实现 PluginInterface";
            return null;
        }
        return $instance;
    }

    /** 批量执行插件 install()（幂等），用于升级/初始化 */
    public function installAll(): array
    {
        $done = [];
        foreach ($this->plugins as $name => $p) {
            try {
                $p['instance']->install();
                $done[] = $name;
            } catch (\Throwable $e) {
                $this->errors[] = "{$name}: install 失败 " . $e->getMessage();
            }
        }
        return $done;
    }

    /** @return array<string, array> name => manifest（供后台插件管理页展示） */
    public function manifests(): array
    {
        return array_map(fn($p) => $p['manifest'], $this->plugins);
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function get(string $name): ?PluginInterface
    {
        return $this->plugins[$name]['instance'] ?? null;
    }
}
