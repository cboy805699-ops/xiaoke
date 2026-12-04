# CHANGES-P8：SaaS 官网 / 套餐 / 平台后台迁移（平台侧插件，共四批）

> 提交：见 git log（P8 单次提交）
> 前置：P0~P7 完成（见 `CHANGELOG.md`）；迁移总策略见 `MIGRATION.md`

## 一、基本信息

| 项目 | 内容 |
| --- | --- |
| 阶段 | P8：平台侧整体迁移。批次1 平台插件内核（超管登录/CSRF/布局/仪表盘）；批次2 租户/订单管理；批次3 套餐/功能定义/用户组权限/公告；批次4 SaaS 官网与机构注册 |
| 范围 | 新增 `plugins/platform/`（plugin.json + PlatformPlugin + 7 控制器 + 17 视图）+ `src/Core/Csrf.php`（新框架级 CSRF 组件）；`src/Auth/Auth.php` 增加平台超管三个方法；**零表结构变更**（平台表已在 `sql/schema-clean.sql`） |
| 路由 | 25 条（auth 3 + 仪表盘 2 + 租户/订单 4 + 套餐/功能/用户组/公告 8 + 官网 8，路由总数 110 → 135） |
| 上下文 | 平台路由经 `/v2.php?_r=platform/...`，无 tenant 参数 → TenantResolver 落 website 上下文（TENANT_ID=0）；平台页不依赖租户、不挂 FeatureGate（与旧版一致） |

## 二、改动原因

旧系统的平台侧（SaaS 官网 `platform/pages/website/*` + 平台后台 `platform/pages/admin_*`）与业务侧混在同一套入口脚本里，鉴权/布局/CSRF 各自实现。P8 将其统一为 `platform` 插件：超管鉴权收敛到 `Auth::requirePlatformAdmin`，CSRF 收敛到 `Csrf` 类，平台表操作收敛到控制器，为后续支付域迁移提供与租户侧一致的插件形态。

## 三、旧页面与新路由对照（全部逐一核对旧源码）

### 批次1：内核 + 仪表盘
| 旧页面 | 新路由 | 鉴权 | 说明 |
| --- | --- | --- | --- |
| platform/pages/admin_login.php | GET+POST /platform/login | 公开（POST 挂 CSRF） | session 键 platform_admin_id/name；登录后 Session::regenerate + Csrf::rotate |
| admin_logout | GET /platform/logout | — | 清会话 + rotate |
| admin_index.php | GET /platform/index（含空 path） | requirePlatformAdmin | 5 统计：租户/生效/套餐/功能/平台用户 |

### 批次2：租户 / 订单
| 旧页面 | 新路由 | 鉴权 | 说明 |
| --- | --- | --- | --- |
| admin_tenants.php | GET /platform/tenants | requirePlatformAdmin | 状态统计 + status/q 筛选 + 分页 20 + 管理员聚合（增强：旧版无搜索无分页） |
| admin_tenant_edit.php | GET+POST /platform/tenants/edit/{id} | 同上 + POST CSRF | save_tenant（换套餐同步限额，同旧 PlanLimits::syncTenantFromPlan）+ reset_password（≥6 位两次一致，同步 platform_users） |
| admin_orders.php | GET /platform/orders | requirePlatformAdmin | 只读，5 统计卡 + status/q 筛选 + 分页 30；表不存在时空态不报错 |

### 批次3：套餐 / 功能 / 用户组 / 公告
| 旧页面 | 新路由 | 鉴权 | 说明 |
| --- | --- | --- | --- |
| admin_plans.php + admin_plan_edit.php | GET /platform/plans、GET+POST /platform/plans/edit/{id} | 同上 + POST CSRF | 限额更新 + plan_features 全删重插（与旧版一致） |
| admin_features.php | GET /platform/features | requirePlatformAdmin | 功能定义只读表 |
| admin_tenant_groups.php | GET+POST /platform/tenant-groups | 同上 + POST CSRF | 租户+用户组双下拉，tenant_group_features 全删重插 |
| admin_notices.php | GET+POST /platform/notices | 同上 + POST CSRF | 发布 target_type='all' 公告 + 最近 20 条 |

### 批次4：SaaS 官网（website 上下文，无需登录）
| 旧页面 | 新路由 | 鉴权 | 说明 |
| --- | --- | --- | --- |
| website/home.php | GET /platform/site/home | 公开 | 入驻机构墙（status 1/2 最多 48 家）+ 学员总数 |
| website/pricing.php | GET /platform/site/pricing | 公开 | plans 渲染价格卡（月付/年付双价，约合月价） |
| website/features.php | GET /platform/site/features | 公开 | 静态功能展示 |
| website/help.php | GET /platform/site/help | 公开 | 自助指引 |
| website/faq.php | GET /platform/site/faq | 公开 | 静态问答 |
| website/register.php | GET+POST /platform/site/register | 公开（POST 挂 CSRF） | 机构注册七表事务流（见行为说明 7） |
| —（旧 SmsService 内嵌） | POST /platform/site/sms-send | CSRF（JSON） | 短信未配置时返回 `短信服务未配置`（与旧 SmsService::isEnabled 语义一致） |

### 不迁移（评估结论）
- **checkout / 支付确认 / 续费支付**（website/checkout.php、pay 相关）：依赖微信/支付宝网关与支付回调，属**支付域**，随支付域统一迁移（决策记录于此）。官网价格卡"开通"按钮暂指向注册页。
- **平台设置页（sms_config 等 platform_settings 编辑）**：平台后台设置属运维低频操作，随平台设置域另行迁移；本期短信能力按只读配置判断。

## 四、行为说明（与旧版逐条对照）

1. **平台超管鉴权**：session 键 `platform_admin_id`/`platform_admin_name` 与旧版同键；`Auth::platformAdminLogin()` 查 `platform_admins`（username + status=1 + password_verify），成功后 `Session::regenerate()` + `Csrf::rotate()`（防会话固定，同旧 regenerateSessionAfterLogin）。未登录访问受守卫路由 302 → `/v2.php?_r=platform/login`。
2. **CSRF 组件**：新增 `src/Core/Csrf.php`，token 存 `$_SESSION['_csrf']`（与旧 security.php 同键，新旧互通），`hash_equals` 比对；POST 校验失败 403。`Session::start()` 仍只读加载旧 security.php，全局 csrf* 函数可用，新类为框架内等价实现。
3. **路由参数注入**：`/tenants/edit/{id}`、`/plans/edit/{id}` 的 `{id}` 由 Router 作为额外方法参数传入（`edit(Request $req, string $id)`）。
4. **租户编辑换套餐同步限额**：max_students/max_teachers/allow_branches/max_branches 取自所选套餐（同旧 PlanLimits::syncTenantFromPlan）；`expires_at` 支持清空为永久有效。
5. **套餐功能保存 = 全删重插**：plan_features / tenant_group_features 均与旧版一致采用全删重插，不做增量 diff。
6. **slug 生成**：`u + 手机号后 6 位`，冲突加 `-N` 后缀（同旧 generateUniqueTenantSlug）；手机号不足 6 位数字或格式不合法时回退随机串。
7. **注册七表事务流**（同旧 register.php）：platform_users → tenants（status=2 试用，trial_ends_at/expires_at=+14 天，限额取套餐）→ tenant_members（owner）→ tenant_role_groups（教务组 base_role=3 默认）+ 按 plan_features 复制 tenant_group_features → 默认总校（tenant_campuses is_head=1 code=headquarters，已有总校则复用）→ users 教务账号（手机号即登录名，role=3，挂总校）。任一步失败整体回滚。
8. **重复注册拦截**：platform_users.phone 已存在 → 页面回显"该手机号已在平台注册"；并发场景由唯一键 1062 兜底转友好文案。
9. **短信验证码**：`smsEnabled()` 读 platform_settings.sms_config（provider=aliyun 且 key 非空，同旧 SmsService::isEnabled）；测试库未配置 → 注册页无验证码字段、sms-send 返回未配置。verifySmsCode 查 sms_logs（purpose=register，10 分钟内未用），用后置 used_at。真实短信网关随支付域迁移。
10. **官网导航收口**：平台后台布局（_layout.php）侧边"官网首页"与顶栏"官网 ↗"改指新 `/platform/site/home`；"机构后台"仍指旧登录页（登录界面属后续重写范围）。

## 五、兼容性

- **数据库零变更**：平台表早已在 schema-clean.sql，本期 install() no-op。
- **旧系统零改动**：旧 platform/ 页面原样保留，切流期双入口并存。
- **切流方式**：nginx 按 path 逐条 rewrite（`/site/*`、`/admin_*` → `/v2.php?_r=platform/...`）或整域切换；官网页为公开只读 + 注册事务，可先行切流，支付相关仍走旧站。
- **会话互通**：平台超管 session 与租户侧同 PHP session 存储，旧站登录的超管在新后台无需重复登录（session 键相同）。

## 六、验证记录（全部通过）

| # | 验证项 | 结果 |
| --- | --- | --- |
| 1 | 全部 25 条路由注册 + 语法检查（php -l 全部通过） | ✅ |
| 2 | 未登录访问 /platform/index → 302 登录页；登录页 200 | ✅ |
| 3 | 正确登录 → 302 index；错误密码/不存在账号回显"账号或密码错误"；无 CSRF POST → 403 | ✅ |
| 4 | 登录后旧 token POST → 403（rotate 生效）；登出链 302 | ✅ |
| 5 | 仪表盘 4 统计卡数据正确 | ✅ |
| 6 | tenants 列表/编辑 200；save_tenant 落库 + reset_password（不一致拒绝/成功/VERIFY_OK） | ✅ |
| 7 | orders/plans/plans 编辑保存（88/9/1/3 + plan_features 重插）/features/tenant-groups 保存（features 1,2）/notices 发布 + 空 title 拒绝，全部 200 无 PHP 错误，测试数据全部还原 | ✅ |
| 8 | 官网 6 页 200 无 PHP 错误（home/pricing/features/help/faq/register） | ✅ |
| 9 | 注册事务冒烟：13800001234 注册成功 slug=u001234，七表逐一核对（platform_users/tenants(status=2, +14 天)/tenant_members(owner)/tenant_role_groups(教务组)/tenant_group_features(21=plan_features of plan 2)/tenant_campuses(总校)/users(username=手机号, role=3, campus_id=总校)，password_verify OK） | ✅ |
| 10 | 重复手机号注册 → "该手机号已在平台注册"；无 CSRF POST register → 403；sms-send → `短信服务未配置` JSON | ✅ |
| 11 | 冒烟数据 SQL 清理后零残留（tenants/platform_users/users 全 0） | ✅ |
| 12 | 临时超管 p8admin 删除（恢复原 1 个管理员）、cookie 临时文件删除、未登录守卫复验 302 | ✅ |

## 七、回滚方案

- 单提交回滚：`git revert <P8 提交>` 即可整体摘除 platform 插件、Csrf 组件与 Auth 增量（无表结构、无数据变更）。
- 页面级回退：删除 nginx 对应 rewrite 规则即回到旧站承接，数据库与会话不受影响。
