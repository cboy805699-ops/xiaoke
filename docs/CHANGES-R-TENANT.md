# CHANGES — 框架修复：`_r` 风格 URL 的租户会话恢复（TenantResolver）

> 框架级修复（非批次迁移）。起源：P11b 测试中 `_r` 请求不带 `&tenant=demo` 即丢租户上下文，记入 `CHANGES-P11b.md` §五待办；本档为评估结论与实施记录。

## 一、背景与根因

- **现象**：本地开发/测试环境（`127.0.0.1:8910`）访问 `/v2.php?_r=student/...` 时，即使同一浏览器会话曾激活过租户，`TenantResolver::id()` 仍返回 0，页面数据为空或报「学员不存在」；必须手工附加 `&tenant=demo`。
- **根因**（`src/Tenant/TenantResolver.php`）：`shouldRestoreFromSession()` 只认可三种请求可从会话恢复租户——`app=tenant`、旧式 `action` 参数非空（排除 `saas_home`）；`_r` 风格请求三者皆不满足，被拒绝恢复，解析链落到官网兜底（`APP_CONTEXT_WEBSITE`）。
- **自相矛盾点**：`activateTenant()` 每次都会 `Session::set('tenant_slug', ...)`，会话里明明存有租户，`_r` 请求却不读——同一会话中旧式 URL 能恢复、新框架 URL 不能。
- **生产为何未暴露**：生产走域名解析（`resolveByHost`：custom_domain 或 `*.SAAS_BASE_DOMAIN` 子域名），在会话恢复之前命中，`_r` 请求同样能解析到租户。仅域名解析不到的环境（本地开发、无泛域名部署）受影响。

## 二、改动清单

仅 1 个文件，约 +8 行：

**`src/Tenant/TenantResolver.php` — `shouldRestoreFromSession()` 末尾追加：**

```php
// 新框架 _r 路由：允许从会话恢复租户。platform 插件承载官网 + 平台后台，
// 保持公共上下文，不从租户会话恢复（避免平台页被 requireActive 的租户状态连累）。
$r = trim((string)($req->query('_r', '')));
if ($r === '' || str_starts_with($r, 'platform/')) {
    return false;
}
return true;
```

设计要点：

1. **解析优先级不变**——显式 `tenant` 参数（第 3 步）、域名解析（第 2 步）均在会话恢复（第 4 步）之前，生产主路径行为完全不变；
2. **排除 `platform/` 前缀**——platform 插件承载官网 6 页 + 平台后台，必须保持公共上下文；否则本地开发时同会话曾激活租户，平台页/官网页会被带进租户上下文，官网公开页还会被 `requireActive()` 的租户停用/过期校验连累 403；
3. **`mp/` 不排除**——mp 控制器自带 slug 兜底（`TenantResolver::slug() ?: Session::get('tenant_slug')` + `activateTenant`），在其后运行仍可覆盖；
4. `tablesReady()` 条件保留，单租户兼容模式不受影响。

## 三、影响面评估（逐插件核实）

| `_r` 命名空间 | 租户获取方式 | 修复后影响 |
|---|---|---|
| `student/` `referral/` 等管理端 | `TenantResolver::id()` + `requireRole`（内部 `requireUser` 校验会话租户与当前租户一致） | ✅ 正面：一致性校验成立，不再误清会话 |
| `portal/` | 直接 `TenantResolver::id()`，**无 slug 兜底** | ✅ 正面：web-view 内不带 tenant 参数的请求从 tid=0 变为正确租户 |
| `mp/` | 自带兜底 + `activateTenant` | ⚠️ 轻微行为漂移：web-view 分支 `tenantMatched`（MpController:63）在「query 租户 ≠ 会话租户」时由放行变为重定向 portal 首页——更严格（防跨租户会话混淆），且 mp 兜底逻辑仍在其后可覆盖 |
| `platform/`（官网+平台后台） | 刻意保持公共上下文 | ❌ 已排除，不受影响 |
| `auth/` | `loginUrl()` 已带 tenant 参数 | ✅ 中性偏正面：不带参数的登录请求不再落到 id=0 |

## 四、验证记录

### 4.1 探针基线（修复前，`tests/probe_r_tenant.php` 临时脚本，已并入正式测试后删除）

CLI 分步 boot（Session 注入 `tenant_slug='demo'` 后调 `TenantResolver::resolve()`），5 场景独立进程：

| 场景 | 请求 | 修复前（实测） | 修复后（实测） |
|---|---|---|---|
| s1 | session 有 slug + `_r=student/list` | website / 0 ← **bug 现象** | tenant / 1 ✅ |
| s2 | session 有 slug + `_r=platform/site/home` | website / 0 | website / 0 ✅（排除生效） |
| s3 | session 无 slug + `_r=student/list` | website / 0 | website / 0 ✅（行为不变） |
| s4 | session 有 slug + `_r=student/list&tenant=demo` | tenant / 1 | tenant / 1 ✅（锚点） |
| s5 | session 有 slug + `_r=portal/home` | website / 0 ← **bug 现象** | tenant / 1 ✅ |

### 4.2 正式回归测试（新增 `tests/r_tenant_test.php`，8 用例全过）

- **CLI 段 5 用例**：子进程模式（`php tests/r_tenant_test.php --scene sN` 输出 JSON，父进程 MiniT 断言），覆盖上表 5 场景；
- **HTTP 段 3 用例**（8910 服务器在线时执行，自建 `rt_` 前缀数据自清）：
  1. 自建管理员登录 demo 租户（会话写入 tenant_slug/tenant_id）；
  2. **修复强区分用例**：登录后**不带 tenant 参数** GET `_r=student` → 应 200 且列表含自建学员（修复前 tenant_id=0 列表为空）；调试注记：列表路由为 `_r=student`（scope 前缀 + 空 pattern），非 `_r=student/list`；
  3. 登录后不带 tenant 参数 GET `_r=platform/site/home` → 应 200（platform 前缀不恢复租户）。

### 4.3 全量回归（修复后）

| 套件 | 结果 |
|---|---|
| `tests/r_tenant_test.php` | 8/8 ✅ |
| `tests/payment_test.php`（需 `export OPENSSL_CONF`） | 14/14 ✅ |
| `tests/referral_test.php` | 18/18 ✅ |
| `tests/p11a_admin_test.php` | 8/8 ✅ |
| `tests/p11b_student_test.php`（需 8910 服务器） | 15/15 ✅ |

## 五、遗留影响说明

1. **mp web-view 跨租户链接行为变化**（见 §三）： query 租户与会话租户不一致时由放行改为重定向 portal 首页，属收紧而非破坏；如后续发现小程序内跨租户跳转场景异常，可再评估是否将 `mp/` 一并排除；
2. 直输 `_r` URL 且会话无租户的场景仍落官网兜底（无可恢复内容，非本修复范围）；
3. 恢复的租户会过 `requireActive()` 状态校验（停用/过期被拦）——属期望行为；
4. P11b 测试中「显式带 `&tenant=demo`」的写法保留未改：作为显式参数优先级的回归锚点，同时不依赖服务器会话状态，测试更稳定。

## 六、回滚方案

`git revert` 本次提交即可；改动仅 `TenantResolver::shouldRestoreFromSession()` 一个函数，无数据库/配置变更。回滚后本地开发需恢复「`_r` URL 手工带 `&tenant=`」的用法。

## 七、后续

- P11c 起的 HTTP 测试可选择不再强制携带 `&tenant=demo`（登录会话即可），但既有用例保留不动；
- 若将来引入「统一 mp 域名 + 多租户 web-view」部署形态，portal 侧的租户解析将更依赖本修复的会话恢复路径，届时补充对应集成测试。
