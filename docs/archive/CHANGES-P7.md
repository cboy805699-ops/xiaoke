# CHANGES-P7：mp 小程序接口（两批）+ referral 佣金插件（P7c，共三批）

> 提交：见 git log（P7a / P7b）
> 前置：P0~P6 完成（见 `CHANGELOG.md`）；迁移总策略见 `MIGRATION.md`

## 一、基本信息

| 项目 | 内容 |
| --- | --- |
| 阶段 | P7 第一批（P7a）：统一入口框架 + 公开接口 + 票据服务接入；第二批（P7b）：上传类 3 接口 + 字帖/录音完整业务链 |
| 范围 | 仅新增 `plugins/mp/`（plugin.json + MpPlugin + MpController），零表结构变更；P7b 起只读引用旧 `modules/functions.php` |
| 路由 | 10 条（P7a 6 条 + P7b 4 条，路由总数 77 → 83 → 87） |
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

### 本批已迁移（P7b，4 条）
| 旧 action | 新路由 | 鉴权 | 说明 |
| --- | --- | --- | --- |
| mp_record_upload | POST /mp/homework/record-upload | 一次性录音票据（record 1800s） | 录音上传 → homework_reviews（message_type=4）+ 作业置已点评 + 站内信 + 订阅通知；写库成功才销毁票据（可重试） |
| mp_copybook_ticket | POST /mp/copybook/ticket | web-view H5 管理员会话 | 签发字帖票据 1800s；仅 ROLE_ADMIN，title ≤100 字 |
| mp_copybook_upload | POST /mp/copybook/upload | 一次性字帖票据 | 字帖 PDF/图片上传（仅 creator 为管理员），落 copybooks；成功才销毁票据（可重试） |
| mp_filesave_ticket | GET /mp/copybook/filesave-ticket | web-view H5 会话 | 字帖下载票据：type=2 文件类按 ext 白名单（pdf/jpg/png，jpeg→jpg）以标题命名，田字格导出 PDF；返回旧入口绝对下载 URL（copybook_download） |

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
7. **（P7b）旧 `functions.php` 整体加载决策**：上传域依赖 `uploadFile/createCopybookFromUpload/tenantAppUrl` 等 140 个旧全局函数，经审计采纳"整体 require_once"而非逐个复制：①新旧全局函数零冲突（旧 140 个 vs 新 `src/helpers.php` 仅 2 个且不同名）；②顶层 require 链无副作用（auth.php 会话逻辑带 `PHP_SESSION_NONE` 防御）；③连带加载的 `saas/bootstrap.php` 定义 `getTenantId/sqlTenantAnd`，故插件中防御式定义**必须放在 functions.php 之后**（加载顺序约束，MpPlugin 已注释固化）。副作用红利：`fetchBinaryUrl()` 随之可用，机构二维码不再走外链回退（解决 P7a 已知问题 3）。
8. **（P7b）messages.tenant_id 行为保持一致**：旧上传接口写站内信不带 tenant_id（落默认值 0），复刻时同样不带——租户过滤依赖 `sqlTenantAnd()` 的条件拼接而非该列，与旧版行为逐字段一致。

## 五、兼容性

- **数据库零变更**：票据为文件存储，无表操作；`install()` no-op。
- **旧系统零改动**：旧 `pages/mp_*.php` 与 `index.php` 分发原样保留；小程序已发版继续调旧 URL 完全不受影响。
- **上线切流方式**：nginx 增加 `rewrite ^/api/mp/(.*)$ /v2.php?_r=mp/$1` 后，小程序新版本即可走新入口；也可按 action 粒度逐条 rewrite 灰度。
- **服务层引用**：`MpPlugin::bootLegacyServices()` 幂等加载旧 `modules/functions.php`（P7b 起，必须最先加载，连带 saas/bootstrap.php）+ `modules/saas/` 三文件（旧类名 \TenantResolver/\MiniProgramService/\SubscribeService 与新框架 App\Tenant\ 无冲突）；`sqlTenantAnd()/getTenantId()` 由插件 function_exists 防御式提供等价实现（与旧 saas/bootstrap.php 逐字节一致），避免连带加载 CampusService 等无关旧类——注意防御式定义在 functions.php 之后（顺序约束见行为说明第 7 条）。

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

### P7b 端到端验证（HTTP 冒烟，127.0.0.1:8910，夹具 `tools/p7_fixture.php`，测试数据已归零）

| # | 用例 | 结果 |
| --- | --- | --- |
| 1 | 字帖链全流程：管理员签发 copybook/ticket → copybook/upload 传 PDF → copybooks 新增记录 → 票据销毁、重放返回 403（一次性语义） | ✅ |
| 2 | filesave-ticket：type=2 文件类返回 `name=P7端到端字帖.pdf`，URL 指向旧入口 `copybook_download`（tenantAppUrl 拼接），票据 1800s | ✅ |
| 3 | 录音链（教师点评）：record-ticket（教师会话）→ record-upload 传 MP3 → homework_reviews 新增（message_type=4）→ submission status 置 1 → 学生收到"作业已点评"站内信（msg_type=2）→ 订阅通知触发 | ✅ |
| 4 | 录音链（学生回复）：学生本人 record-upload → reviews 记录归属正确 → 通知教师/管理员 | ✅ |
| 5 | 越权与不存在：非本人/他租户 submission → 与旧版一致的错误响应；不存在的作业 id → 同旧版 | ✅ |
| 6 | 票据可重试：record-upload 首次故意失败（非法 MIME）后票据仍在，修正后重传成功（写库成功才销毁） | ✅ |
| 7 | MIME 白名单：旧版 `uploadFile` 原样生效，audio/mpeg 通过；空 WAV 头被 finfo 判为 `audio/x-wav` 被拒（旧版白名单仅 `audio/wav`，属旧版固有行为，非新引入缺陷；测试用 ID3 头 MP3 通过） | ✅ |
| 8 | 上传落盘：`uploads/1/{homework,copybook}/` 带租户前缀目录，与旧版路径规则一致 | ✅ |
| 9 | `v2.php routes`（10 条全部注册）/ 测试数据归零脚本 5 项检查全 0（备份 `tools/p7-cleanup-backup-20261201.json`） | ✅ |

### P7b 修复记录

- **`tenantAnd('hs')` 别名 bug**：recordUpload 首版对 `FROM homework_submissions`（无别名）误传 `'hs'` 生成 `AND hs.tenant_id = ...` 导致 SQL 报错 500；旧版对应调用是 `sqlTenantAnd('')`（空串）。修复为 `$this->tenantAnd()`（无别名），带 JOIN 的查询保留 `'hs'`。教训：`tenantAnd($alias)` 的别名参数必须与 SQL 中实际表别名一致，空别名场景直接不传。

## 七、回滚

```bash
git revert <P7 提交>
php v2.php install   # 幂等
```
- 无表结构变更、未动旧文件；nginx 若已加 `/api/mp/` rewrite，回滚时移除即可，小程序旧版本走旧 URL 不受影响。

## 八、限制与已知问题

1. **bridge/login 登录后跳旧站主页**：新框架学生端 home 未迁移，属预期过渡态。
2. **频控为文件计数**：沿用旧实现（`data/rate_limit/*.cnt`，每分钟 30/40 次，过期粗略清理），高并发场景精度有限，与旧版行为一致。
3. **functions.php 长期共存**：旧 140 个全局函数进入全局命名空间，新增新框架全局函数时须避免重名（现有零冲突，见行为说明第 7 条审计结论）；后续阶段如重写上传域，可移除该引用。

### P7c：referral 佣金插件（新增，127.0.0.1:8910）

#### 改动原因

旧项目佣金域（推荐返佣 + 推广员体系）仍走 `index.php` 全局加载 140 个函数的旧入口；本期以独立插件 `referral` 迁移，与其他插件一致走 `/v2.php?_r=referral/*`。

#### 旧接口清单与迁移对照（13 个 action 全部核对源码）

| 旧 action（index.php） | 新路由 | 说明 |
| --- | --- | --- |
| referral（学生推荐主页/推荐码） | GET referral/code | 补生成推荐码 + 统计 + 二维码 |
| referral_list | GET referral/list | 分页 15 |
| referral_commissions | GET referral/commissions | 统计 + 最近 10 推荐 + 流水分页 |
| referral_withdraw（GET/POST） | GET/POST referral/withdraw | 申请提现 |
| referral_withdraw_list | GET referral/withdraw-list | 提现记录 |
| referral_withdraw_review（GET/POST） | GET/POST referral/withdraw-review | 教务审核 tab + approve/reject/complete(凭证) |
| referral_settings（GET/POST） | GET/POST referral/settings | 学生金额/课时二选一 + 老师固定/比例 |
| referral_details | GET referral/details | 三 tab 联查（SQL 逐字段一致含 source_label CASE） |
| promoter_home / promoter_referrals / promoter_commissions / promoter_logout | GET referral/promoter/{home,referrals,commissions,logout} | 推广人端 4 条 |
| promoters（index/add/edit/detail/delete/settle） | GET/POST referral/promoters[/add|/edit/{id}|/detail/{id}|/delete/{id}|/settle/{id}] | 管理端 8 条（含 GET+POST add/edit） |

#### 行为说明（关键决策）

1. **双功能码门控**：`referral.system`（学生/教务，走角色子集）+ `promoter.system`（推广人端）。旧版推广人会话只有 `promoter_id`，`getUserFeatures` 返回套餐全部功能 → 推广人端门控语义 = 套餐开通 `promoter.system` 即可（不走角色）。现有 `FeatureGate::middleware` 会把非 user 会话重定向登录页造成死循环，故新增私有 `promoterGate()` 中间件复刻旧语义（未开通返回 200 提示页，不跳转）。
2. **结算触发点未迁移**：旧版唯一触发点为 `grantCourseHours('referral'=>true, amount>0)`（线下确认缴费场景），纯充值不触发。该触发点在课时域，本期不动课时域，结算入口 `ReferralService::processReferralCommission($studentId,$amount,$tenantId)` 已就绪，待课时域迁移时挂接（在 CHANGES 对应章节跟踪）。
3. **tenant_settings 租户条件修正**：`processStudentCommission` 取 `commission_settings` 时补了 `tenant_id` 条件——旧版漏掉属疏忽（跨租户会取到他租户规则），新实现修复，属有意行为差异（已记录）。
4. **状态机**：referrals 1(已注册)→2(已缴费) 单向门，每个被推荐人只结算一次；提现 0 待审核 / 1 已通过待打款 / 2 已拒绝(退回余额) / 3 已打款；reject 仅允许 status=0（已 approve 的只能打款完结，与旧版一致）。
5. **不迁移项**：海报（referral_poster_backgrounds，旧版依赖 GD 合成 + UPLOAD_PATH）、注册页推荐码联动（register 在旧入口）、推广人收入统计页 income_stats（旧版未挂菜单，死代码）。二维码沿用 api.qrserver.com 外链（与旧版一致）。
6. **UPLOAD_PATH 防御定义**：常量仅旧 config.php 定义（D:/xiaoke/uploads/），ReferralPlugin 防御定义指向旧项目 uploads，保证切流期凭证文件树互通（与 mp 插件同模式）。
7. **提现凭证上传**：精简版 uploadFile（finfo 真实 MIME + 白名单 jpeg/png/gif/webp/pdf，10MB 上限，落 `uploads/{tenant}/withdraw_vouchers/`）。
8. **服务层**：`ReferralService`（迁移自 modules/referral_helper.php 逐行对照）、`WithdrawService`（迁移自 withdraw_helper.php）；db 层自动租户语义按 P0 约定显式传 tenant_id。

#### 修复记录

- **`TenantResolver::url()` 内嵌 query 编码 bug（核心发现）**：`url('/withdraw-review?tab=done')` 会把 `?tab=done` 编码进 `_r`（`_r=referral%2Fwithdraw-review%3Ftab%3Ddone`）导致 404。修复 22 处：视图 sed 批量改 + 控制器 4 处 redirect 改 params 数组形式 `url('/withdraw-review', ['tab'=>'done'])`。**教训：`url()` 的 `$path` 严禁内嵌 query，参数一律走 `$params`。**

#### 验证记录（HTTP 冒烟 + 引擎单测，夹具 `tools/p7c_fixture.php`，测试数据已归零）

| # | 用例 | 结果 |
| --- | --- | --- |
| 1 | 鉴权矩阵：未登录 302 / 学生 200 / 教务 200 / 推广人会话 200 / 推广人无会话 302 | ✅ |
| 2 | 结算引擎四分支：学生固定 ¥50（commissions+balance 130+消息+referral→2）/ 推广人固定 ¥30 / 比例 10%×200=20 / 课时 10 节（course_records+total_lessons+消息） | ✅ |
| 3 | 引擎幂等：同参数重放 commissions 不翻倍（单向门 status=1 拦截） | ✅ |
| 4 | 提现申请：超余额拒绝 / 低于下限拒绝 / 成功扣减 80→60 / 进行中(0/1)唯一拦截 / 课时模式拒现金（isCashMode） | ✅ |
| 5 | 审核流：approve→status=1 / txt 凭证被 finfo 拒（"文件类型不合法: text/plain"）且 status 不变 / 真 PDF 凭证 complete→status=3 / reject(status=0)→status=2 + 余额退回 50→60 / reject(status=1) 拦截"该申请已处理" | ✅ |
| 6 | settings POST：role_type=1 课时 8 / role_type=2 比例 15 回读正确；老师比例 150% 拒绝（"不能超过100%"） | ✅ |
| 7 | promoters：add 自动生成码 P0732FA / 手机号格式拒绝 / edit 空 code 不覆盖（仍 P0732FA）+ 空密码不动哈希（$2y$10$ len=60）/ detail 200 / settle 预置 30/5→清零 0/0 / delete 生效 | ✅ |
| 8 | promoter logout：302 跳旧登录页，会话清除（再访问 home 仍 302） | ✅ |
| 9 | 语法检查 / `v2.php routes`（referral 23 条全部注册） | ✅ |
| 10 | 测试数据归零脚本 10 项检查全 0（备份 `tools/p7c-cleanup-backup-20261201.json`） | ✅ |

#### 回滚

`git revert <P7c 提交>` + `php v2.php install`（幂等）；无表结构变更，凭证目录 `uploads/{tenant}/withdraw_vouchers/` 为新增写入目录，回滚不影响旧数据。
