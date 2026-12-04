# P2 变更说明：鉴权守卫与租户逻辑迁移

| 项目 | 内容 |
|---|---|
| 阶段 | P2（重构总计划的第二个阶段） |
| 提交 | `3b24bfe`（2026-12-01） |
| 父提交 | `20b3bae`（团队版文档 + 干净库结构） |
| 变更规模 | 10 个文件，+692 / -3 行 |
| 影响范围 | 仅 `D:/xiaoke1`；`D:/xiaoke` 与数据库表结构**零改动** |
| 对应需求 | 把旧项目的登录鉴权、租户解析、套餐功能开关迁入新框架，让插件开发时可以直接声明"谁能访问" |

---

## 一、为什么要做这次变更

P1 已经把插件化内核跑通，但当时所有路由都是公开的——任何插件都无法限制访问。旧系统里这些能力散落在 `modules/auth.php`、`modules/saas/TenantResolver.php`、`modules/saas/FeatureGate.php` 等多个文件里，每个页面都要自己判断一遍。

P2 把这些判断收进框架，变成**路由中间件**。插件作者只需在注册路由时挂一个守卫，不必关心 Session 键名、租户解析顺序、套餐表结构等细节。

---

## 二、变更清单

### 2.1 新增文件（4 个，均为框架能力）

| 文件 | 行数 | 职责 |
|---|---|---|
| `src/Auth/Session.php` | 69 | 会话启动与读写。复用旧项目的 `modules/security.php` Cookie 配置、Session 名称和 `data/sessions` 保存路径，保证旧系统已登录用户切到新框架不掉线 |
| `src/Auth/Auth.php` | 172 | 三类身份识别（机构用户 / 推广人 / 平台超管）、四个守卫中间件、密码登录。登录兼容 `password_hash` 与旧 MD5，验证成功后自动升级哈希 |
| `src/Tenant/TenantResolver.php` | 240 | 租户解析（解析顺序与旧版一致）、租户状态校验、新旧链接生成 |
| `src/Tenant/FeatureGate.php` | 169 | 套餐功能开关校验：租户套餐 ∩ 用户组 / 角色默认子集，支持请求级缓存与升级套餐提示 |

### 2.2 修改文件（6 个）

| 文件 | 改动内容 |
|---|---|
| `src/Core/App.php` | `boot()` 中在数据库连接之后增加：启动 Session → 解析租户 → 注册全局中间件 `TenantResolver::requireActive()`（机构不存在/停用/过期统一拦截） |
| `plugins/demo/DemoPlugin.php` | 新增两条受保护示例路由：`/demo/protected`（需登录）、`/demo/admin`（需教务角色） |
| `plugins/demo/controllers/DemoController.php` | 新增 `protected()` / `admin()` 两个示例动作，返回当前用户与租户信息 |
| `README.md` | 当前状态中勾掉 P2 待办，补上守卫示例路由说明 |
| `docs/PLUGIN-DEVELOPMENT.md` | 「能力速查表」增加守卫中间件与当前用户/租户的取法 |
| `docs/REFACTOR-PLAN.md` | 目录结构补充 `src/Auth/`、`src/Tenant/`；进度表 P2 标记为已完成；FAQ 补充新旧站跳转配置 |

---

## 三、改动后的关键行为

### 3.1 会话共用

新旧系统使用**同一个 Session**（名称取旧项目 `SESSION_NAME`，默认 `school_system_session`；实际部署以 `.env` 配置为准，如 `school_system_dev6`），Session 文件也放在旧项目的 `data/sessions/`。因此：

- 用户在旧系统登录后，访问 `v2.php` 不需要重新登录；
- 新框架写回的登录状态，旧系统同样能读到；
- 迁移期间两套入口可以逐模块切换，不会出现"登录两次"。

### 3.2 可用守卫（插件直接引用）

| 守卫 | 作用 | 不通过时 |
|---|---|---|
| `Auth::requireUser` | 机构用户已登录，且 Session 租户与当前租户一致 | 302 跳旧站登录页；租户不一致则清会话再跳 |
| `Auth::requireRole(...$roles)` | 在上面基础上校验角色，如 `Auth::requireRole(ROLE_ADMIN)` | 403「无权访问」 |
| `Auth::requirePlatformAdmin` | 仅平台超管 | 302 跳平台登录页 |
| `Auth::requireAny` | 机构用户或推广人任一 | 302 跳旧站登录页 |
| `FeatureGate::middleware('xxx.manage')` | 当前用户具备指定功能码 | 未登录 302；已登录但套餐不含 → 返回 200 的「功能未开通」页并列出可升级套餐 |

注册示例：

```php
$router->get('/list',  [ListController::class, 'index'], [\App\Auth\Auth::class, 'requireUser']);
$router->get('/admin', [AdminController::class, 'index'], \App\Auth\Auth::requireRole(ROLE_ADMIN));
$router->get('/export', [ExportController::class, 'export'], \App\Tenant\FeatureGate::middleware('student.manage'));
```

### 3.3 租户解析顺序

与旧版保持一致：`平台/官网域名 → 自定义域名或子域名 → URL 的 tenant 参数 → Session 恢复 → 单租户兼容`。解析结果缓存到请求级静态变量，并定义 `TENANT_ID` 常量兼容旧代码。

状态校验集中在 `TenantResolver::requireActive()`：租户不存在 → 404；`status=0` → 403 已停用；`expires_at` 过期 → 403 已过期。该校验已挂为全局中间件，新框架所有路由自动生效。

### 3.4 套餐功能判定逻辑

`FeatureGate` 的判定与旧版一致：

1. 平台层或 SaaS 表不存在时**不拦截**；
2. 取租户套餐开通的功能码（`tenants → plans → plan_features → features`）；
3. 教务角色默认拥有套餐全部功能；
4. 其他角色取用户组功能 ∩ 套餐功能；无自定义组时按角色默认子集（老师/学生两张白名单与旧版一致）；
5. 兼容旧数据：有多校区数据或套餐允许分校时，自动补上 `campus.manage`；
6. 结果按租户和用户做请求级缓存，同一请求不重复查库。

> 注：功能未开通时**故意返回 HTTP 200**，因为微信小程序 `web-view` 遇到 403 会显示「网页无法打开」。

---

## 四、兼容性影响

| 项目 | 说明 |
|---|---|
| 旧项目 `D:/xiaoke` | 完全未改，旧入口照常运行 |
| 数据库 | 只读取 `tenants`、`plans`、`plan_features`、`features`、`tenant_user_groups`、`tenant_group_features`、`tenant_campuses`，不建表、不改表、不写业务数据 |
| 密码 | 旧 MD5 用户登录时自动升级为 `password_hash`，升级失败不影响本次登录 |
| 未登录跳转 | 默认跳 `/index.php?...`；若新旧站独立部署，需设置 `XIAOKE_LEGACY_BASE=https://旧站域名` |
| 干净库 | 新库按 `sql/schema-clean.sql` 建表后，`FeatureGate` 相关表均在 70 张业务表内，无需额外补表 |

---

## 五、验证记录

| 场景 | 期望 | 实测 |
|---|---|---|
| 未登录访问 `/demo/protected` | 302 → 登录页 | ✅ |
| 未登录访问 `/demo/admin` | 302 → 登录页 | ✅ |
| 模拟旧系统 Session 登录后访问两条路由 | 200 + 正确用户信息 | ✅ |
| 学生角色访问 `/demo/admin` | 403「无权访问」 | ✅ |
| 公开页 `/demo`、未知路由 | 200 / 404 | ✅ |
| 旧系统 `index.php` | 200，不受影响 | ✅ |
| PHP 语法检查、`php v2.php install` | 全通过 | ✅ |

验证用的临时 Session 夹具和测试服务器均已清理，仓库工作区干净。

---

## 六、配置与回滚

**新增可选环境变量**

| 变量 | 默认值 | 用途 |
|---|---|---|
| `XIAOKE_LEGACY_BASE` | `/`（同域） | 新旧站独立部署时，指定旧站域名，用于未登录/功能跳转 |

已有的 `XIAOKE_LEGACY_ROOT`（默认 `D:/xiaoke`）仍用于定位旧项目的数据库连接配置，本次未变。

**回滚方式**

```bash
git -C D:/xiaoke1 revert 3b24bfe
```

回滚后 P1 插件内核与 demo 插件保持可用，只是不再有鉴权与租户守卫。若只是想关闭守卫、保留代码，删除 `src/Core/App.php` 中新增的三行 Session/租户初始化和全局中间件即可。

---

## 七、已知限制与下一步

- 小程序票据登录（`mp_*.php`）尚未迁入框架，目前仍走旧入口；P2 的守卫面向机构用户与平台超管。
- `Auth::login()` 已实现但尚无插件调用，登录页仍在旧系统；P3 的业务插件已上线，但登录页尚未重写。
- **已决定（2026-12-01）**：重写登录界面时不实现微信登录，旧程序及管理端中的微信登录相关功能一并去掉；详见 `docs/REFACTOR-PLAN.md` 第七章「登录界面实施约定」。微信支付不在删减范围内。
- 下一步 P3（已完成）：把学员管理或课程管理做成第一个真实业务插件，用本次的守卫和租户能力完成端到端验证。
