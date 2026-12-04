# CHANGES-P9：登录界面重写（auth 插件）——执行"去掉微信登录"既定决策

> 提交：见 git log（P9 单次提交）
> 前置：P0~P8 完成（见 `CHANGELOG.md`）；决策原文见 `REFACTOR-PLAN.md` 第七章

## 一、基本信息

| 项目 | 内容 |
| --- | --- |
| 阶段 | P9：编写 `auth` 登录插件并上线新登录页，同步执行 2026-12-01 既定决策——**登录界面去掉微信登录，只保留账号密码方式** |
| 范围 | 新增 `plugins/auth/`（plugin.json + AuthPlugin + LoginController + login 视图）；`src/Auth/Auth.php` 增补 campus_id 会话初始化、`promoterLogin()`、守卫跳转改指新登录页；官网页脚"机构登录"与平台后台"机构后台"快捷入口改指新登录页；**零表结构变更** |
| 路由 | 3 条（GET/POST /auth/login、GET /auth/logout，路由总数 135 → 138） |
| 决策验收 | 新登录页无任何微信登录入口 ✅；新框架内不出现微信登录/绑定功能 ✅（mp_wx_*、绑定审核等从未迁移） |

## 二、改动原因

旧登录页 `pages/login.php` 混在旧入口体系内，未登录守卫跳旧站；按重构决策，登录界面重写时去掉微信登录（含小程序票据登录入口），统一为 `auth` 插件的账号密码登录页，为旧站退役与登录域收口做准备。

## 三、旧实现与新路由对照

| 旧实现 | 新实现 | 说明 |
| --- | --- | --- |
| pages/login.php（表单 username/password/_csrf） | GET+POST /auth/login | 字段名、错误文案逐字一致 |
| modules/auth.php `login()`（users + MD5 兼容自动升级） | `Auth::login()`（P2 已迁，本轮补 campus_id 初始化） | 逻辑一致 |
| pages/login.php L31-45 推广员回落 | LoginController 回落分支 | users 查无此人才查 promoters；仅 password_verify，无 MD5 兼容；失败统一"用户名或密码错误" |
| modules/auth.php `promoterLogin()` | `Auth::promoterLogin()` | 清用户身份 → regenerate + rotate → 写 promoter_id/username/name/avatar 四键 |
| pages/login.php 成功跳 home | 成功跳 `index.php?app=tenant&tenant=<slug>&action=home`（旧站门户，home 未迁移前） | 会话互通，旧站直接识别登录态 |
| 推广员登录成功跳 promoter_home（旧站） | 跳新框架 `/referral/promoter/home`（P7c 已建推广人中心） | 有意差异：推广人中心已迁移，无需回旧站 |
| pages/logout.php | GET /auth/logout | 仅清普通用户身份（保留推广员登录态，多身份共存与旧版一致）；旧版的 ajax JSON 与小程序 web-view 桥接分支不再保留（web-view 桥接随 /mp/bridge/login 体系另行处理） |
| security.php 登录类 CSRF 失败 302 ?csrf_err=1 | LoginController 内同语义（不挂 403 中间件，与 platform 登录的 403 不同，按旧版 UX） | 登录页显示"安全校验失败，请刷新后重试" |

## 四、行为说明（与旧版逐条对照）

1. **租户上下文**：旧版登录 URL 恒带 `tenant=<slug>`（ensureCanonicalTenantUrl 强制）；新版控制器按「URL tenant 参数 → session tenant_slug → SAAS_DEFAULT_TENANT_SLUG」激活租户后再登录，users/promoters 查询按 TENANT_ID 过滤（与旧 `sqlTenantAnd` 语义一致）；slug 无效时回落无租户过滤（同旧单租户兼容模式）。
2. **session 写入清单**（机构用户，与旧版逐键一致）：`user_id / username / real_name / role / avatar / tenant_id / tenant_slug / campus_id`；登录前 `clearPromoter()` + `Session::regenerate()` + `Csrf::rotate()`（同旧 regenerateSessionAfterLogin）。
3. **campus_id 初始化**（旧 CampusService::initSessionForUser 等价）：管理员（role=3）未选过校区时写入绑定校区（未绑定则 0=查看全部）；非管理员仅在绑定校区 >0 时写入；同会话已存在的 campus_id 不覆盖（与旧 isset 判断一致）。
4. **MD5 兼容升级**：旧密码为 32 位 hex 且 `md5($password)` 相等即通过，登录成功后升级为 password_hash（升级失败静默不影响登录）；该兼容仅存在于 users 路径，promoters 无此逻辑（与旧版一致）。
5. **多身份共存**：users 与 promoters 可同会话分别登录；`/auth/logout` 只清 user_* + campus_id，不动 promoter_*；推广员登出仍走 `/referral/promoter/logout`（P7c）。
6. **注册入口**：登录页"立即注册"指向 `/platform/site/register`（P8 官网注册，七表事务流）。

## 五、决策执行范围（去微信登录，重要）

| 范围 | 处理 |
| --- | --- |
| 新登录页 | ✅ 已上线，仅账号密码，无微信元素（验证：页面"微信"出现 0 次） |
| mp_wx_login / mp_wx_bind_* / mp_wx_complete_profile / mp_wx_phone（小程序微信快捷登录与绑定） | 不迁移，新框架无对应路由；旧站文件随旧站退役消失 |
| student_wx_bind / student_wx_guests / profile.php 微信区块（旧站管理端） | 不迁移；旧项目只读不改（硬规则），这些入口在对应旧页面迁移时自然消失 |
| MiniProgramService 微信登录/资料补全方法 | 不迁移（新框架只读引用旧服务类，未调用微信登录方法） |
| **/mp/bridge/login（web-view 票据换会话，P7a 已迁移）** | **保留（用户 2026-12-01 确认：bridge/login 先别删，web-view 页面先出完再说）**。属"会话桥接"而非微信登录：已发版小程序的字帖/录音/订阅 web-view 依赖它建立 H5 会话，现在移除会打断线上小程序。待 web-view 相关页面全部迁移完成后，再评估下线时机 |
| 微信支付 | 不受影响（决策明确保留） |

> 注：决策验收标准中"旧站与管理端不再出现微信登录/绑定功能"受"不修改 D:/xiaoke"硬规则约束，落地方式为**不迁移 + 随旧站退役消失**，而非改动旧项目代码。

## 六、验证记录（全部通过）

| # | 验证项 | 结果 |
| --- | --- | --- |
| 1 | 语法检查（php -l 全部通过）；GET /auth/login&tenant=demo 200 无 PHP 错误 | ✅ |
| 2 | 登录页元素：username/password/_csrf/立即注册齐全；"微信"出现 0 次 | ✅ |
| 3 | 错误密码回显"密码错误"；不存在用户回落推广员后统一回显"用户名或密码错误" | ✅ |
| 4 | 正确登录 302 → `index.php?app=tenant&tenant=demo&action=home`；受守卫页（referral/code）200 | ✅ |
| 5 | session 键全量核对：user_id/username/real_name/role/avatar/tenant_id/tenant_slug/campus_id/_csrf 齐全；管理员（绑定校区 2）campus_id|i:2 写入 | ✅ |
| 6 | MD5 旧密码登录成功且库内密码升级为 $2y$ bcrypt | ✅ |
| 7 | 推广员回落登录 302 → /referral/promoter/home；promoter_* 四键写入；推广人中心 200 | ✅ |
| 8 | /auth/logout 302 回登录页；promoter_id 保留、user_id 清除（多身份共存） | ✅ |
| 9 | 无 CSRF POST → 302 `&csrf_err=1`；未登录访问守卫路由 302 → `/v2.php?_r=auth/login&tenant=demo`（带租户参数） | ✅ |
| 10 | 官网页脚"机构登录"与平台后台"机构后台"已指向新登录页 | ✅ |
| 11 | 测试数据清理零残留（rt_ 用户/推广员 0 行、session 文件 0 个） | ✅ |

## 七、回滚方案

- 单提交回滚：`git revert <P9 提交>` 摘除 auth 插件与 Auth 增量；守卫跳转随代码回退自动回到旧站登录页（数据库零变更）。
- 页面级回退：守卫跳转目标改回 `TenantResolver::legacyUrl('login')` 即可单独回退（Auth::loginUrl 一处）。
