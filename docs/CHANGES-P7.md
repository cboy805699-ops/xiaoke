# CHANGES-P7：小程序统一接口 `/api/mp/*`（第一批）

> 提交：见 git log（P7a）
> 前置：P0~P6 完成（见 `CHANGELOG.md`）；迁移总策略见 `MIGRATION.md`

## 一、基本信息

| 项目 | 内容 |
| --- | --- |
| 阶段 | P7 第一批（P7a）：统一入口框架 + 公开接口 + 票据服务接入 |
| 范围 | 仅新增 `plugins/mp/`（plugin.json + MpPlugin + MpController，3 文件），零表结构变更 |
| 路由 | 6 条（路由总数 77 → 83） |
| 兼容承诺 | 响应 JSON 结构、HTTP 状态码、错误文案与旧版逐字段一致（小程序已发版不改代码） |

## 二、改动原因

旧系统的小程序接口是散落在 `pages/mp_*.php` 的 12 个独立脚本，由 `index.php` 按 `action=mp_xxx` 分发，各自处理鉴权/CORS/频控，无统一入口。P7 将其统一为 `/api/mp/*`（无 rewrite 环境用 `?_r=mp/*`），后续新增小程序能力只加路由不改入口。

## 三、旧接口清单与迁移对照（全部 13 个已逐一核对源码）

### 本批已迁移（6 条）
| 旧 action | 新路由 | 鉴权 | 说明 |
| --- | --- | --- | --- |
| mp_tenant_search | GET /mp/tenant/search | 公开（频控 40/min，key=mp_search） | 机构搜索，CORS 白名单 |
| mp_tenant_info | GET /mp/tenant/info | 公开（频控 30/min，key=slug） | 机构信息/小程序码，include_qr 可选 |
| mp_ticket_login | GET /mp/bridge/login | 一次性登录票据（90s） | web-view 换会话，HTML 响应；含"票据已消费但会话有效"防白屏放行 |
| mp_record_ticket | POST /mp/homework/record-ticket | web-view H5 会话 | 签发录音票据 1800s；教师侧或学生本人，校验作业归属与租户 |
| mp_subscribe_ticket | POST /mp/subscribe/ticket | web-view H5 会话 | 签发订阅票据 1800s；只含已启用且已配模板ID的类型（返回 keys/ids/missing） |
| mp_subscribe_report | POST /mp/subscribe/report | 一次性订阅票据 | 回传授权结果，只认票据声明过的类型，accept 才加额度 |

### 留待 P7b（依赖旧 functions.php 的 uploadFile 等，需先决策加载方式）
| 旧 action | 说明 |
| --- | --- |
| mp_record_upload | 录音上传 → homework_reviews（message_type=4）+ 状态置已点评 + 站内信 + 订阅通知 |
| mp_copybook_ticket / mp_copybook_upload | 字帖 PDF 上传（仅管理员），票据 1800s、成功后销毁 |
| mp_filesave_ticket | 字帖下载票据（type=2 文件类 / 田字格导出 PDF），返回绝对下载 URL |

### 不迁移（评估结论）
- `mp_login / mp_resume / mp_wx_login / mp_wx_bind_* / mp_wx_complete_profile / mp_wx_phone`：公众号 H5 微信 OAuth 与 session_token（30 天滑动续期）体系，属**网页端登录域**而非小程序 API 域，随登录界面重写统一处理（已定决策：重写时去掉微信登录）。
- `mp_subscriptions`：无对应实现（仅前端常量）。
- 微信支付回调（`saas_pay_notify_wechat`）：与小程序端无关，属支付域，P7 不动。

## 四、行为说明（与旧版逐条对照）

1. **票据体系原样复用**：`MiniProgramService` 从旧项目只读引用（`require_once`），票据文件共用旧 `data/mp_tickets/`——切流期旧入口签发的票据新入口可消费，反之亦然。四种票据 TTL 不变：login 90s（一次性）、record 1800s（可重试，写库成功后销毁）、subscribe 600s（一次性）、copybook/file 1800s。
2. **鉴权三层**（与旧版一致）：公开接口只做 IP+slug 频控（`allowPublicRequest`，文件计数 `data/rate_limit/`）；web-view 内 H5 接口走会话（票据换来的 session 与网页端共用）；原生页回传走一次性票据 + 票据内 `tenant_slug` 激活租户。
3. **租户激活**：票据消费后 `TenantResolver::activateTenant(slug)`（新框架实现），与旧版 `activateTenant` 写同一 session 字段、define 同一 `TENANT_ID` 常量。
4. **CORS**：仍按环境变量 `MP_CORS_ORIGINS` 白名单逐源放行（不用 `*`），命中时回 `Vary: Origin`。
5. **会话写入**：bridge/login 的 user/promoter 两分支与旧版 `promoterLogin`/登录写会话字段逐一相同（user_id/username/real_name/role/avatar/tenant_id/tenant_slug），登录后跳旧站主页（`index.php?app=tenant&action=home`）——新框架尚无学生端 home，切流后再改指向。
6. **旧 \TenantResolver 与新框架 TenantResolver 并存**：旧服务类内部只用其显式传参静态方法（loadTenantBySlug/tablesReady），不触发旧全局解析；TENANT_ID 常量由新框架先 define，`defineTenantId` 防重复。

## 五、兼容性

- **数据库零变更**：票据为文件存储，无表操作；`install()` no-op。
- **旧系统零改动**：旧 `pages/mp_*.php` 与 `index.php` 分发原样保留；小程序已发版继续调旧 URL 完全不受影响。
- **上线切流方式**：nginx 增加 `rewrite ^/api/mp/(.*)$ /v2.php?_r=mp/$1` 后，小程序新版本即可走新入口；也可按 action 粒度逐条 rewrite 灰度。
- **服务层引用**：`MpPlugin::bootLegacyServices()` 幂等加载旧 `modules/saas/` 三文件（旧类名 \TenantResolver/\MiniProgramService/\SubscribeService 与新框架 App\Tenant\ 无冲突）；`sqlTenantAnd()/getTenantId()` 由插件 function_exists 防御式提供等价实现（与旧 saas/bootstrap.php 逐字节一致），避免连带加载 CampusService 等无关旧类。

## 六、验证记录（HTTP 冒烟，127.0.0.1:8909）

| # | 用例 | 结果 |
| --- | --- | --- |
| 1 | GET /mp/tenant/info?tenant=demo → 200，返回 ok/slug/name/h5LoginUrl/mpPath/mpConfigured | ✅ |
| 2 | GET /mp/tenant/search?q=百 → 200，ok/items 命中"百佳网络" | ✅ |
| 3 | GET /mp/bridge/login（无票据）→ 403 HTML（旧版同款页面） | ✅ |
| 4 | POST /mp/homework/record-ticket（未登录）→ 401 `{"success":false,"message":"登录已过期…"}` | ✅ |
| 5 | POST /mp/subscribe/report（无效票据）→ 200 `{"success":false,"message":"订阅凭证无效…"}`（与旧版同为 200） | ✅ |
| 6 | tenant/info 非法 slug（含 *）→ 400 `{"ok":false,"message":"机构标识无效"}` | ✅ |
| 7 | 频控：连打 35 次 tenant/info → 第 31 次起 429 | ✅ |
| 8 | 语法检查 / `v2.php install`（mp 出现在已安装列表）/ `v2.php routes`（6 条全部注册） | ✅ |

**待 P7b 补验**：record/copybook 票据的完整业务链（含作业归属校验、上传写库、通知）——需会话夹具 + 测试作业数据，与上传接口一起做端到端。

## 七、回滚

```bash
git revert <P7a 提交>
php v2.php install   # 幂等
```
- 无表结构变更、未动旧文件；nginx 若已加 `/api/mp/` rewrite，回滚时移除即可，小程序旧版本走旧 URL 不受影响。

## 八、限制与已知问题

1. **上传类 3 接口未迁移**（见第三节），依赖旧 `functions.php`（140 个全局函数），加载策略待 P7b 决策：已验证新旧全局函数零冲突、`functions.php` 顶层无副作用（其 require 的 auth.php 会话逻辑有 PHP_SESSION_NONE 防御），整体引入技术上可行，风险集中在与 `src/helpers.php` 的长期共存。
2. **bridge/login 登录后跳旧站主页**：新框架学生端 home 未迁移，属预期过渡态。
3. **二维码服务回退**：未加载旧 `fetchBinaryUrl()`（在 functions.php 内），机构二维码走 Service 内置回退（直接返回外链 URL），功能等价、仅多一次外链跳转；P7b 随上传域一并内化。
4. **频控为文件计数**：沿用旧实现（`data/rate_limit/*.cnt`，每分钟 30/40 次，过期粗略清理），高并发场景精度有限，与旧版行为一致。
