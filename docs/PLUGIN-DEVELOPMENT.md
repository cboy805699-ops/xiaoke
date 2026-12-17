# 插件开发手册

> 适用对象：给系统加新功能的开发人员。照本文做，不需要改框架内核。

## 一、5 分钟做出一个新插件

以新增一个“美术科目”插件为例：

### 第 1 步：复制样板

```bash
cd D:/xiaoke1
cp -r plugins/demo plugins/art
```

### 第 2 步：改清单 `plugins/art/plugin.json`

```json
{
  "name": "art",
  "title": "美术科目",
  "version": "1.0.0",
  "description": "美术课程与作品管理",
  "requires": [],
  "feature": null,
  "menu": [
    {"path": "", "title": "美术首页", "group": "教务", "icon": "◆"}
  ]
}
```

- `name` **必须**与目录名一致，否则框架拒绝装载。
- `requires` 填依赖的插件名数组，没依赖就留 `[]`。
- `feature` 对接旧库 `features` 表的功能开关；暂时不用就填 `null`。
- `menu` 里的 `group` 决定它出现在后台侧边栏哪个分组。

### 第 3 步：改入口类 `plugins/art/ArtPlugin.php`

```php
<?php
declare(strict_types=1);

namespace Plugin\art;          // 必须与插件目录名一致（小写）

use App\Core\PluginInterface;
use App\Core\Router;
use App\Core\Db;

class ArtPlugin implements PluginInterface
{
    public function name(): string { return 'art'; }

    public function register(Router $router): void
    {
        // 注册 /art、/art/add、/art/delete/{id}
        // 框架自动加插件名前缀，不用自己写
        $router->get('/', [controllers\ArtController::class, 'index']);
        $router->post('/add', [controllers\ArtController::class, 'add']);
        $router->get('/delete/{id}', [controllers\ArtController::class, 'delete']);
    }

    public function menu(): array { return []; } // 菜单已在 plugin.json 声明

    public function install(): void
    {
        // 幂等建表：重复执行不报错
        Db::execute('CREATE TABLE IF NOT EXISTS `plugin_art_works` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `title` VARCHAR(100) NOT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
}
```

命名规则：目录 `art` → 命名空间 `Plugin\art` → 入口类 `ArtPlugin` → 文件 `ArtPlugin.php`。

### 第 4 步：写控制器 `plugins/art/controllers/ArtController.php`

```php
<?php
declare(strict_types=1);

namespace Plugin\art\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;

class ArtController
{
    public function index(Request $req): never
    {
        $works = Db::select('SELECT * FROM `plugin_art_works` ORDER BY `id` DESC LIMIT 50');
        Response::view(view('art::index', ['works' => $works]));
    }

    public function add(Request $req): never
    {
        $title = trim((string)$req->input('title', ''));
        if ($title !== '') {
            Db::insert('plugin_art_works', ['title' => $title]);
        }
        Response::redirect('/art');
    }

    public function delete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM `plugin_art_works` WHERE `id` = ?', [(int)$id]);
        Response::redirect('/art');
    }
}
```

要点：
- 控制器方法第一个参数是 `Request`，路径参数 `{id}` 按顺序跟在后面。
- 输出统一用 `Response::view()` / `Response::json()` / `Response::redirect()`，不要 `echo` 完不退出。
- 查库用 `Db::select/first/insert/update/execute/transaction`，全部是 PDO 预处理。

### 第 5 步：写视图 `plugins/art/views/index.php`

模板里用 `view('art::index', ['works' => $works])` 调用；`$works` 直接是变量。
输出用户内容时用 `e($v)` 转义（框架全局函数）。可参考 `plugins/demo/views/list.php`；真实业务样板见 `plugins/student/`（学员管理）和 `plugins/course/`（课程管理）。需要"教务端 + 学生端"双视角的插件，参考 `plugins/checkin/`（签到）与 `plugins/homework/`（作业）——它们在同一个入口类里用两组守卫分别注册管理路由和学生路由。**不受套餐控制的基础功能插件**（features 表无对应功能码）参考 `plugins/news/` 与 `plugins/banner/`——只挂角色守卫、不挂 `FeatureGate`，`plugin.json` 的 `feature` 字段仅作声明。删除时需要级联清理关联数据的，参考 `plugins/news/` 的 `delete()`（事务 + 子查询清理评论点赞）。需要**事务保证多表一致**（扣库存/写流水/发通知同生共死）的，参考 `plugins/points/` 的 `doExchange()`；需要**公开页面（无中间件）与管理页共存**的，参考 `plugins/booking/`（提交页不挂守卫，管理页挂 requireRole+FeatureGate）。

### 第 6 步：安装并访问

```bash
D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe v2.php install
```

浏览器打开 `http://127.0.0.1:8099/v2.php?_r=art`。

## 二、框架提供的能力速查

| 你要做的事 | 框架方法 |
|---|---|
| 注册 GET/POST 路由 | `$router->get('/list', ...)` / `$router->post(...)` / `$router->any(...)` |
| 路径参数 | 注册 `/edit/{id}`，控制器方法签名 `(Request $req, string $id)` |
| 拿请求参数 | `$req->input('name')`（POST 优先，兼容 JSON）、`$req->query('page')` |
| 返回页面 | `Response::view(view('插件::模板', $data))` |
| 返回 JSON | `Response::jsonOk($data)` / `Response::jsonError('原因')` |
| 跳转 | `Response::redirect('/art')` |
| 查库 | `Db::select($sql, $params)` / `first()` / `insert()` / `update()` / `execute()` / `transaction()` |
| 限制访问 | 路由中间件 `[\App\Auth\Auth::class,'requireUser']`、`\App\Auth\Auth::requireRole(ROLE_ADMIN)`、`\App\Tenant\FeatureGate::middleware('copybook.system')` |
| 拿当前登录用户 | `Auth::user()`；租户 `TenantResolver::id()/slug()` |
| 转义输出 | `e($value)` |
| 声明菜单 | `plugin.json` 的 `menu` 或入口类 `menu()`，两者会合并 |

## 三、注意事项

1. **不要改 `src/`**：框架内核对所有插件共用，改了影响全局。
2. **不要跨插件改文件**：插件之间只通过 `requires` 声明依赖。
3. **SQL 一律预处理**：`Db::select($sql, $params)` 里用 `?` 占位，不要拼用户输入。
4. **迁移要幂等**：`install()` 里只用 `CREATE TABLE IF NOT EXISTS`、先查再 `ALTER`，重复执行不能报错。
5. **路由自动带前缀**：插件里写 `/list`，实际路径是 `/插件名/list`，别自己再加前缀。
6. **数据库连接不用管**：框架启动时自动加载 `D:/xiaoke/modules/config.php` + `db.php`。
7. **提交信息前缀规范**（2026-12-17 二期C 起约定）：功能改造用 `feat(<域>):`、缺陷修复用 `fix(<域>):`、文档用 `docs:`、测试用 `test:`，`<域>` 取模块/主题名（如 `feat(campus): 阶段5 长尾模块读写隔离`）；一次提交只做一件事，禁用「杂项」「更新」类无信息标题。
8. **测试口令不硬编码**（二期C 起约定）：`tests/` 内新增用例一律经 `\MiniT\test_pass('<key>', '<缺省值>')` 取口令（环境变量 `XK_TEST_PASS_<KEY>` 可覆写），不得直接写字面量口令；存量字面量已全部收口（pt/p12/rt/ui 四组 42 处）。

## 四、自检清单

- [ ] `php -l` 检查所有新增 PHP 文件
- [ ] `php v2.php install` 连续执行两次都不报错
- [ ] 列表 / 新增 / 编辑 / 删除逐项点过
- [ ] 访问不存在的路径返回 404 而不是 500
- [ ] 没有修改 `src/` 和 `D:/xiaoke`
