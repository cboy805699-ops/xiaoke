# 变更日志（CHANGELOG）

> 汇总 v2 重构各阶段的变更要点；单次变更的详细说明（改动清单 / 业务规则 / 验证记录 / 回滚方式）见对应 `docs/CHANGES-Px.md`。
> 提交均在 `D:/xiaoke1` 独立 git 仓库；旧项目 `D:/xiaoke` 自 P0 基线后零改动。

## UI 重设计 — 设计系统 + 学员列表样板（详档 `UI-DESIGN-SYSTEM.md`）

- 新增 `assets/portal/css/admin.css` 设计系统：统一 token / 导航 / 卡片 / 按钮 / 表单 / 表格 / 标签 / flash / 列表行 / 下拉 / 空态 / 分页 / 响应式 / 打印；旧 class 同名保留，历史视图零改动换肤
- `_admin_layout.php` 统一导航与图标字体接入；`admin_layout_header()` 增 `$showHead` 参数，避免新版自带操作区页头时双重渲染
- 学员列表按旧版功能重写：排序/搜索/分页、会员管理下拉、批量软删、新生标、课时预警、提醒与更多菜单；老师仅见关联学员，`wx_` 访客过滤，用户名回补到副行
- 新增 `POST /student/batch-delete`（adminOnly + CSRF，软删 `status=-1` + `deleted_at`）
- 测试治理：`MiniT\http_ready()` 3 次 × 5 秒探测替换四处单次 3 秒探测，消除 HTTP 段静默跳过假绿；p11f 导航断言改认结构锚点
- 同批铺开管理端高频三页：课程管理去内联样式并保留续费包/全部字段；老师管理改卡片式行并补分页链接；系统设置改 xk-card 结构，旧版文案与信息结构保留
- **导航改为旧版形态**：移除头部导航链接，顶部只保留身份条；新增固定底部 5 宫格（首页/学生/课程/消息/我的），菜单取自 `menus.role_type=2` 并做功能码过滤，与旧 `templates/admin_footer.php` 同源；新增 `PortalService::adminFooterMenus()` 与 `PortalPlugin::adminFooterActive()`
- 修复隐藏缺陷：`SystemController::view()` 与 `View::render()` 的参数名 `$data` 与模板键 `data` 撞名，`EXTR_SKIP` 使订阅/校区页的 `$data` 为外层数组并在输出中途致命中断；参数改名 `$__vars` 后恢复完整渲染（底栏放页尾使该问题暴露）
- **底栏风格统一**：新增 `assets/portal/css/footer-nav.css` 作为两端唯一视觉源，管理端与学员端共用 class 与激活态；修正学员端「我的作业/作业提交/我的打卡/打卡任务/打卡表单/编辑打卡记录」误用管理端底栏的问题（`admin_layout_nav($group, true)` 走学员菜单），新增 `PortalService::footerMenuAction()` 统一高亮判定
- **底栏项数统一 5 项**：`PortalService::fitFooterSlots()` 固定 5 槽（租户菜单优先、不足用标准项补齐、超出截断、重名/重链去重），`buildFooterItems()` 统一两端的 URL 映射与功能码过滤；少菜单租户（如 u13785082027 学员端 4 项）自动补「打卡任务」到 5 项
- **积分域接入第三批**：学员端「积分商城 / 我的积分」接入门户布局，新增 `points-pages.css` 渐变余额卡、双列商品卡、流水列表；管理端积分列表/明细/商品/表单接入 `admin_layout` 设计系统，保留兑换、核销/退回与全部字段；商品上下架/删除改用已登记的 GET 路由
- **推广学员端接入第四批**：分销中心/奖励明细/推荐记录/提现申请/提现记录 5 页接入门户布局，新增 `referral-pages.css`；收益卡、推荐码与二维码、记录行与提现表单全保留，去掉旧内联样式
- **推广管理端接入第五批**：推广明细/佣金设置/提现审核/推广人管理/详情/表单 6 页接入 `admin_layout`，保留审核操作与佣金类型联动，表单 JS 改用稳定锚点
- 回归：`tests/ui_sample_test.php` 扩至 22 例（新增积分域 5 例、推广学员端 3 例、推广管理端 2 例）；全量 10 套件 **162 用例全绿**，无 `[skip]`

## D1 — 支付回调切换准备（详档 `D1-PAY-NOTIFY-CUTOVER.md`）

- 路径 B 已定：两键 `wechat_pay_notify_url`/`alipay_notify_url` 留空走默认、不写死（配置零变更，现状即目标态）；新增只读对账门禁 `tests/pay_reconcile.php`（状态分布/已付字段完整性/状态机/重复/金额口径/订阅一致性，支持 `--snapshot` 基线对比，异常退出码 1）
- 默认回调地址协议探测对齐旧站 `buildSiteUrl()`：新增 `src/Payment/PaymentUrl.php`，识别 `HTTPS` 非 off / `SERVER_PORT=443` / `REQUEST_SCHEME=https` / `X-Forwarded-Proto` 含 https 四路信号；`WechatPay::defaultNotifyUrl` 与 `Alipay::siteBaseUrl`（含 return_url）改走该 helper，仍按请求域名动态拼、不读 SITE_URL
- payment 用例 14→15（新增协议探测用例覆盖四路 https + http 保持 + HTTPS=off 不强升 + CLI 回退）；全量 **139 用例全绿**，对账通过
- PM 代码把关：`PaymentService::markPaid` 并发幂等加固——SELECT 移进事务、`UPDATE` 带 `pay_status=0` 条件并按影响行数原子抢占，消除两个并发回调各自续期的竞态；新增两子进程真并发用例（旧逻辑下该用例失败，具备鉴别力）。payment 15→16、全量 **140 用例全绿**
- 验收落地：新增只读自检 `tests/d1_acceptance.php`，对 15 项总清单自动判定 6 项（D-3/D-4、C-1/C-3/C-5/C-9）、其余 9 项输出 MANUAL；`--host` 支持 https 前缀，`docs/D1-ONE-PAGER.md` 第五节为唯一验收口径
- PM 把关修正验收脚本：消除 D-4 假阳性（localhost/http 基址降级 MANUAL）、`exec` 禁用时 C-9 降级 MANUAL、去除硬编码 demo 租户

## P11e — 内容运营（详档 `archive/CHANGES-P11e.md` / 总览 `CHANGES-P11.md`）

- 实迁 8 action：海报背景列表/编辑、招生海报设计器、新闻评论 AJAX（list/post/article_react 三契约）、公开视频列表/编辑、班级通知、单页富文本；`home_design` 未注册、`banner_list`/`copybook_edit` 已覆盖
- 新增 `ContentAdminService`（海报背景/设计/通知/单页/视频/上传通道全防御式复用旧函数）、`CommentService`（登录/访客身份、评论四拦截逐字、互动去重与计数回更）、`ContentAdminController` 7 action + `NewsController::commentAjax`
- F2「两批都补」落地：news/banner/video 自带 multipart 上传（直传 URL 优先于 `$_FILES`）、KindEditor 整目录复制并改指 P11f 上传端点 `/system/upload/{kindeditor,ticket}`；F3 招生海报前端只读复用（poster_editor.js/css + canvas）；F4 旧功能码门控（cms.banner/cms.video/notice.system/cms.page）；F5 写操作等价；F6 ACTION_MAP 8 项切新路由 + dock 登记
- 7 页统一 admin 布局「内容」分组；`Request::all()` 框架增量；无 schema 变更；`cms.video` demo 基础版未开通显示「功能未开通」与旧站等价
- 回归 `tests/p11e_content_test.php` 19 用例（服务层 10 + HTTP 9，含 multipart 上传/CSRF/302/403/三契约 JSON）；全量 138 用例全过；路由 299 条（+20）

## P11d — 签到核销与作业教务（详档 `archive/CHANGES-P11d.md`）

- 实迁 9 action：checkin 学生记录/任务学生视图/打卡三分支/对账页 + mc 四页（人工核销）+ homework 管理补缺；`homework_grade` 自述废弃纯跳转，只登记入口不迁（D5）
- 新建 `CheckinService`（点评副作用链/对账十字段/催打卡）、`McService`（三表 CRUD/积分同步/ajax 四契约）、`HomeworkService`（状态别名/统计卡/级联删除）；新增 `mc` 插件 8 路由
- 首次 schema 增量：`checkin_tasks` 补 `allow_makeup`/`ended_at`，新增 `mc_tasks/mc_members/mc_records` 三表 + 启动兜底（D2）
- 决策：D1 纳入对账页、D4 补多图补卡、D6 前端逐字移植；D3 保持 checkin status=0（mc 独立用 2）、D7 mc 仅角色守卫无功能码
- ACTION_MAP 补登 10 项，dock 加「打卡辅助」；checkin POST 全补 CSRF
- 回归 `tests/p11d_checkin_test.php` 14 用例；全量 119 用例全过；路由 279 条（+16）

## P11f — 系统设置与收尾（详档 `archive/CHANGES-P11f.md` / 总览 `CHANGES-P11.md`）

- G 域 14 action 迁移：系统设置（logo/登录链接/二维码）、菜单六操作、教师 CRUD、收支统计、订阅消息 + 批量补发、校区三页 + 统一上传端点（kindeditor/file/ticket，F2「两批都补」后半）；`upload_settings`（tenant）告知页不迁
- 新增 `SystemService` 收敛设置/菜单/教师/收支/订阅/校区/上传；旧 `uploadFile`/七牛 token/`SubscribeService`/`CampusService`/`PlanLimits` 经 `bootLegacyServices()` 只读复用；新 `Db::insert` 显式补 `tenant_id`
- 决策 G3 按旧功能码挂 FeatureGate（无映射端点仅角色/登录守卫）；G5 新建 portal 统一 admin 骨架，`student_admin_*` 改兼容别名，23 个 P3–P6 简版页注入统一导航；G6 ACTION_MAP 补登 35 项；G7 下线清单固化于 `CHANGES-P11.md`
- 回归 `tests/p11f_system_test.php` 20 用例（服务层 9 + HTTP 11）；全量 105 用例全过；路由 263 条（+24）

## P11c — 课程与课时域（详档 `archive/CHANGES-P11c.md`）

- C 域 7 action 迁移：消课记录（三视角/日历/日明细/撤销/CSV）、消课录入（学生列表+查重双 AJAX）、学生充值、续费包 CRUD、上课时间管理+调课审批、课时备份（页面/A4 预览/HMAC 签名导出）；`edit_class_time` 由 P10b 覆盖不迁
- 新增 `CourseRecordService` 收敛销课/撤销/低课提醒/充值 remark/五段课时聚合/拼音首字母搜索：校验事务外（C7）、写操作事务内，remark 与消息文案逐字对齐旧版
- C1 双路由：`/course/records`（role 2,3 + course.manage）与 `/course/my-records`（学生「我的消课」）；课时备份不挂 FeatureGate（C4）、签名导出不挂路由守卫（控制器内校验 403）、续费包删除改 POST+CSRF（C2）、时段占用沿用 LIKE 模糊口径（C3）
- 回归 `tests/p11c_course_test.php` 22 用例（服务层 14 + HTTP 8）；全量 85 用例全过；路由 239 条（+15）

## 框架修复 — `_r` URL 租户会话恢复（详档 `archive/CHANGES-R-TENANT.md`）

- `TenantResolver::shouldRestoreFromSession()`：`_r` 非空即允许从会话恢复租户，仅排除 `platform/` 前缀（官网+平台后台保持公共上下文）；解析优先级（域名/显式参数→会话）不变，生产主路径无行为变化
- 新增 `tests/r_tenant_test.php`（8 用例：CLI 5 场景 + HTTP 强区分）；全量回归 63 用例全过（r_tenant 8 + payment 14 + referral 18 + p11a 8 + p11b 15）

## P11b — 学员管理扩展（详档 `archive/CHANGES-P11b.md`）

- B 域 14 action 迁移：详情/微信绑定审核/微信访客/回收站三件套/选课开课/双排课页/学程时效/到期提醒/赠课/退费/分配老师（`select_course_time` 学生端 P10b 已覆盖，移出）
- 新增 `StudentHourService` 收敛课时域写操作：赠课/取消赠课/撤销充值/退费（remark 协议逐字保留，供 P11c/P11d 复用）；退费算法与旧版逐式一致（教材费 remark 正则、赠课清零不退钱）
- 功能码落位：gift_hours/refund 挂 `student.finance`，其余 `student.manage`；restore/destroy 旧 GET 写改 POST + CSRF；分配老师加事务（round-robin 顺序不变）
- 微信绑定/访客走只读引用旧 `MiniProgramService`；转正入口显式补挂（P10c 服务未含该参数）
- 回归 `tests/p11b_student_test.php` 15 用例（服务层 9 + HTTP 6）；四套测试 55 用例全过；路由 224 条

## P1.5 — 迁移独立项目 + 干净库 + 团队文档（`b2d7016` / `20b3bae`）

- 框架内核、插件样板、重构文档迁至 `D:/xiaoke1`，独立 git 仓库
- 数据库连接改为依赖旧项目 `modules/config.php` + `db.php`（`XIAOKE_LEGACY_ROOT` 可覆盖）
- `sql/schema-clean.sql`：70 张业务表、零历史数据，剔除 30 张遗留表（原因见 `sql/schema-excluded.md`）
- 新增 README 上手指南与《插件开发手册》

## P2 — 鉴权与租户逻辑迁移（`3b24bfe`，详档 `archive/CHANGES-P2.md`）

- `src/Auth/`：Session 与旧系统共用（登录状态互通）；三类身份守卫（机构用户 / 推广人 / 平台超管），登录兼容旧 MD5 自动升级哈希
- `src/Tenant/`：TenantResolver（域名/URL/session 解析、状态校验）、FeatureGate（套餐功能开关，角色默认子集）
- 新增环境变量 `XIAOKE_LEGACY_BASE`（新旧独立部署时的登录跳转）

## P3 — 学员管理 + 课程管理插件（`9ed993f`，详档 `archive/CHANGES-P3.md`）

- 首批真实业务插件，验证插件化路径；学员软删除、课程有关联时下架不删
- 修复干净库脚本：补齐旧 dump 中独立 `ALTER TABLE` 里的主键 / 唯一键 / 索引 / 自增，70 表全部有主键
- CLI 新增 `php v2.php routes`

## 决策记录 — 登录界面（`fcbecaa`）

- 将来重写登录界面时**去掉微信登录**（含管理端相关功能），微信支付保留；执行时机为做 `auth` 插件时

## P4 — 签到 + 作业 + 字帖插件（`c0f3a91`，详档 `archive/CHANGES-P4.md`）

- 三教务端+学生端双视角插件（32 条路由）：打卡任务/点评/同日去重；作业按已购课程每日提交、点评事务写积分；字帖字库去重、启停
- 点评积分用 `Db::transaction` 保证点评 / 积分 / 状态三表一致

## 干净库验证 — 外键顺序修复（`df1086c`，详档 `archive/SCHEMA-VERIFY.md`）

- 真实空库导入发现 ERROR 1822：外键语句排在被引用表建主键之前；修复生成脚本，外键统一放最后
- 验证结果：202 条语句全成功，70 表 / 70 主键 / 2 外键 / 0 历史数据；自增、必填、外键拒绝、级联删除实测通过

## P5 — 新闻 + 轮播插件（`c395b1c`，详档 `archive/CHANGES-P5.md`）

- 新闻：教务发布/置顶 + 学生浏览（浏览量+1、评论只读）；删除事务级联清理评论与点赞
- 轮播：排序 / 显隐管理；链接仅允许 http(s) 或站内路径
- 两插件为全套餐基础功能，与旧版一致**不挂 FeatureGate**（features 表无对应功能码）
- 冒烟测试暴露并修复：`news_comment_reactions` 无 `news_id` 列（`comment_id` 关联）导致删除 500

## P6 — 预约试听 + 积分商城插件（`8ee4fe8`，详档 `archive/CHANGES-P6.md`）

- 预约 booking（8 条路由）：动态表单字段 CRUD、公开提交页（无需登录，checkbox 中文逗号拼接）、记录跟进（打开即已读、状态备注）
- 积分商城 points（11 条路由）：学员积分列表/明细（加减分/代兑换/核销/退回）、商品 CRUD+上下架、学生端商城与我的积分
- 兑换事务：余额+库存校验、原子扣减防超卖、负流水待核销、学生兑换自动通知全部教务（msg_type=8）；退回按商品名恢复库存（沿用旧版约定）
- 修复：PointsController 缺 `use App\Auth\Auth;`（学生端会 fatal）
- 新增长期回归测试夹具 `tools/p6_fixture.php`（含会话路径/会话名/输出缓冲三个踩坑点注释）

## P7a — 小程序统一接口第一批（详档 `archive/CHANGES-P7.md`）

- 新增 `plugins/mp/`：机构信息/搜索（公开+频控+CORS）、web-view 票据换会话、录音/订阅票据签发与回传，共 6 条路由（总数 83）
- 服务层只读引用旧 `modules/saas/` 三文件，票据文件共用 `data/mp_tickets`——切流期新旧入口票据互通
- 响应 JSON/状态码/错误文案与旧版逐字段一致（小程序已发版不改）；上传类 3 接口（录音/字帖）留 P7b
- 公众号 H5 微信 OAuth（mp_wx_*）评估为登录域，不属小程序 API 域，随登录界面重写处理

## P7b — 小程序上传类接口（详档 `archive/CHANGES-P7.md`）

- 补齐上传域 4 条路由（总数 87）：录音上传（写 homework_reviews msg_type=4 + 作业置已点评 + 站内信 + 订阅通知）、字帖票据/上传（仅管理员，成功才销毁票据可重试）、字帖下载票据（type=2 按白名单命名 / 田字格导 PDF，返回旧入口 copybook_download 绝对 URL）
- `functions.php` 整体只读引用落地：审计确认新旧全局函数零冲突、顶层 require 无副作用；加载顺序约束（functions.php 先于防御式定义）写入 MpPlugin 注释；`fetchBinaryUrl()` 随之可用，二维码不再走外链回退
- 修复 recordUpload `tenantAnd('hs')` 别名与 SQL 不符导致 500（旧版为空别名）；messages.tenant_id=0 与旧版行为保持一致
- 端到端验证 9 项全过（字帖/录音双链路、票据重放 403、越权/不存在响应一致、上传落 `uploads/{租户}/{域}/`）；测试数据已归零（备份 json 保留），夹具 `tools/p7_fixture.php` 长期保留

## P7c — referral 佣金插件（详档 `archive/CHANGES-P7.md` P7c 章节）

- 新增 `plugins/referral/`：学生端推荐码/明细/佣金流水/提现 5 条 + 教务端审核/设置/推广明细 3 条 + 推广人端 4 条 + 推广人管理 8 条，共 23 条路由（总数 110）
- 双功能码门控：`referral.system`（走角色子集）+ `promoter.system`（推广人端，新增 `promoterGate()` 中间件复刻旧版"套餐开通即可"语义，避免 FeatureGate 死循环）
- 服务层 `ReferralService`/`WithdrawService` 逐行迁移 referral_helper/withdraw_helper；修复旧版 `commission_settings` 漏加 tenant_id 的疏忽（有意行为差异）；结算引擎触发点留课时域挂接
- 修复 `TenantResolver::url()` 内嵌 query 编码 bug（22 处）：`$path` 严禁带 `?`，参数一律走 `$params` 数组
- 端到端验证 44 项全过（引擎四分支+幂等、提现全状态机、凭证 MIME 拒绝、 promoters 增改删结、推广人登出）；测试数据已归零（备份 json 保留），夹具 `tools/p7c_fixture.php` 长期保留

## P8 — SaaS 官网 / 套餐 / 平台后台迁移（详档 `archive/CHANGES-P8.md`）

- 新增 `plugins/platform/`（4 批合并交付）：超管登录/CSRF/布局/仪表盘 → 租户/订单管理 → 套餐/功能定义/用户组权限/公告 → SaaS 官网与机构注册，共 25 条路由（总数 135）
- 新增框架级 `src/Core/Csrf.php`（token 同键 `$_SESSION['_csrf']`，新旧互通；POST 校验 403 + 登录后轮换）；`Auth` 增平台超管登录/登出方法
- 官网注册七表事务流与旧版逐行对照（platform_users → tenants 试用14天 → tenant_members → 教务组+权限复制 → 总校 → users 教务账号）；slug=u+手机号后6位
- 决策：checkout/支付确认留旧站（依赖微信/支付宝网关，随支付域迁移）；平台设置页随平台设置域另行迁移
- 端到端验证 12 项全过（含注册七表逐一核对 + 重复注册拦截 + CSRF 403 + 数据零残留）；测试库 `tests/`（MiniT，18 用例）于 P7c 后补齐

## P9 — 登录界面重写，执行"去微信登录"决策（详档 `archive/CHANGES-P9.md`）

- 新增 `plugins/auth/`（3 条路由，总数 138）：机构用户账号密码登录（MD5 兼容自动升级、campus_id 会话初始化）+ 推广员回落登录（跳新框架推广人中心）+ 登出（多身份共存语义）
- 守卫跳转改指新登录页（带 tenant 参数）；官网页脚与平台后台登录入口同步切换
- 决策执行：新登录页零微信元素；mp_wx_*、微信绑定审核等旧站功能不迁移随旧站退役；`/mp/bridge/login` 保留（web-view 会话桥接，已发版小程序依赖；用户确认 web-view 页面先出完再评估下线）；微信支付不受影响
- 端到端验证 11 项全过（session 键逐项核对、MD5 升级实测、csrf_err 回跳、守卫 302、数据零残留）

## P10a — 学生门户第一批：mp 基座 + 门户首页 + 登出桥（详档 `archive/CHANGES-P10a.md`）

- 新增 `plugins/portal/`（3 条路由，总数 141）与 `plugins/mp/MpWebView.php`：mp 环境判定（`_mp` 参数 / UA 正则 + 30 天 cookie `xk_mp`）、门户首页（banner 轮播 / 通知跑马灯+详情与列表双弹窗 / 四宫格登录态三分支+套餐门控 / 精选公开课横滑 / 校园动态头条去重）、登出三分支（ajax `{"ok":true}` / mp web-view 桥接页 reLaunch 回原生 / 302 新登录页）
- 门户布局 `portal_layout_header/footer`：顶栏（机构名+校区 / 消息铃铛 / 头像弹窗 / 汉堡菜单）+ 底栏（menus 表 role_type=1 驱动，无数据回退 5 项）+ CSRF 引导脚本 + MP 内登出拦截脚本；静态资产 `assets/portal/` 自旧站只读拷贝
- 迁移期链接映射：`PortalPlugin::ACTION_MAP` 登记 11 个已迁移 action（`{id}` 占位符自动填充），未迁移 action 经 `TenantResolver::legacyUrl()` 落旧站 URL（会话互通），随批次逐个登记
- 修正 `plugins/news` 学生端两路由为公开访问（对齐旧 news_list_public / news_detail 无登录守卫）
- 冒烟 7 项全过（未登录壳 / 登录态顶栏底栏 / 链接映射 / logout 三分支 / mp cookie / news 公开）

## P10b — 学生门户第二批：我的课程域 5 页（详档 `archive/CHANGES-P10b.md`）

- `plugins/course/` 新增学生端 7 条路由（总数 148）：我的课程 / 课程详情 / 选课列表（含购课申请 POST）/ 选择课程 / 修改上课时间（含调课 POST）；配套 `CourseStudentService` 复刻课时拆分、待审核购课、时段容量与调课通知
- `PortalPlugin::ACTION_MAP` 登记 5 个课程 action：`my_courses`/`my_course_detail`/`course_list`/`select_course_time`/`edit_class_time` → 新路由；未迁移 action 继续落旧站 URL（会话互通）
- 学生端 CSS 自旧站只读拷贝（my_courses / my_course_detail / course_list / select_course_time / edit_class_time + list-pages.css）
- 修复 P10a 遗留：`portal_layout_footer()` 内 `$csrfToken` 未取导致其注入脚本把表单隐藏 `_csrf` 覆盖为空，POST 表单无法提交；本批在 footer 内重新取 `Csrf::token()`
- 全量回归 31/31 PASS + 写操作实测 3 项（购课申请 / 调课直接生效 / 调课需审核），测试数据与系统设置均已还原

## P10c — 学生门户第三批：消息域 4 页与未读班级通知弹窗（详档 `archive/CHANGES-P10c.md`）

- `plugins/portal/` 新增消息域 7 条路由（总数 155）：消息列表/详情（含购买确认、拒绝、调课审核入口）、班级通知与通知回执 JSON 端点；`MessageService` 复刻未读口径、批量操作、购买申请幂等锁与线下加课时（复用 referral 佣金结算）
- `PortalPlugin::ACTION_MAP` 登记 `message_list`/`message_detail`/`notice_student`/`notice_popup` 四项；顶栏铃铛「查看全部」与消息条目改走新框架
- `portal_layout_footer()` 移植旧 `renderFooter()` 的学生未读班级通知弹窗（仅学生渲染，fetch 端点为新路由）
- 静态资产只读拷贝 `css/pages/message_detail.css`、`css/pages/notice_student.css`
- 全量回归 34/34 PASS + 写操作实测 4 项（购买确认 / 拒绝 / 批量已读删除 / 通知回执），测试数据与课时余额均已还原

## P10d — 学生门户第四批：个人中心 / 视频 / 公开页（详档 `archive/CHANGES-P10d.md`）

- `plugins/portal/` 新增 12 条路由（总数 167）：个人中心 / 修改资料（GET+POST）、课程视频列表与播放（GET+POST）、公开页 7 例（公开课程 / 课程展示 / 师资力量 / 单页内容三 key / 公开视频播放）；`ACTION_MAP` 登记 9 项
- 按既定决策移除个人中心 / 修改资料的微信登录绑定与订阅提醒入口；新增 `P10dService` 统一头像预设（`preset:NN` 与新框架头像渲染打通，50 个 SVG 拷入 web 根）、管理端常用入口 dock、单页富文本白名单清洗
- 视频进度 upsert（秒级 + 每 5 秒上报 + ended 完成）挂 CSRF 中间件；公开视频 view_count 改原子自增后重读；课程展示不查不存在的 `cover_image` 列；页面分页统一钳制 `page>=1`
- 静态资产只读拷贝 `css/mine.css` + 8 个页面 CSS；全量回归 69/69 PASS + 交叉 P10c 34/34 PASS；写操作 4 项（进度 / 资料 / dock / view_count）数据已还原

## P10e — 学生门户第五批：作业对话 / 字帖预览（详档 `archive/CHANGES-P10e.md`）

- `plugins/homework/` 新增 4 条路由（对话 GET/POST + 修改 GET/POST），`plugins/copybook/` 学生 4 路由改指向新控制器并新增 view/download 2 条；路由总数 167 → 173（`php v2.php routes` 实测 180 → 186）；`ACTION_MAP` 登记 6 项
- 作业对话迁移消息列表（提交自身作首条）、文字/图片/视频/音频发送、积分点评（同一提交限一次）、长按撤回/删除/改积分/删附件，写操作全包 `Db::transaction()`；微信订阅消息按决策移除；附件路径做白名单校验
- 作业修改仅本人当天未点评 + 已购课程；媒体改直传 URL 输入；「我的作业」列表补对话/修改入口
- 字帖学生 4 页接入门户布局：文件型用 PDF.js 逐页渲染 + 捏合缩放；田字格型保留 A4 打印保真与 `COPYBOOK_EXPORT_CONFIG`；下载支持上传文件（cURL 探测/本地防穿越）、田字格 PNG（GD）+ PDF（纯 PHP），票据免会话；`MpController::filesaveTicket()` 票据 URL 改签新下载路由
- mp 录音 back 联动接通（票据 → `/pages/record/record?...&back=` → pageshow 刷新）；原生页白名单需含 `index.php` 的限制留 P10f 随 H5_BASE 切流调整
- 静态资产只读拷贝 `homework_chat.css` / `homework_edit.css` / `copybook.css` / PDF.js / `copybook-export.js` / `Kaiti.ttf`
- 全量回归 46/46 PASS + 交叉 P10a–P10d 全过；写操作与导出实测数据已清理还原

## P10 总览 — 学生门户 H5 全量迁移五批汇总（详档 `archive/CHANGES-P10.md`）

- 汇总文档：分批总览（提交号/页面数/路由增量/回归数字）、ACTION_MAP 链接映射体系（36 项）、七项贯穿性技术决策、逐批要点摘要、验证汇总（38+31+34+69+46 全过 + 每批交叉回归）、P10f 待办清单
- 学生门户累计 28 个入口迁入新框架，路由 138 → 173（实测 186）；零表结构变更，旧站全程只读

## P10f — 学生门户收口：H5 落点切换 / 小程序切流（详档 `archive/CHANGES-P10f.md`）

- F1/F2（新框架 `6697c4b`，两文件 5 行）：表单登录成功与 bridge 三分支（免票据放行 / promoter / user 换票）落点由 `legacyUrl('home'|'promoter_home')` 切至 `url('portal/home')` / `url('referral/promoter/home')`
- F3（小程序 `2af1316`，D:/xiaoke 仓库 5 文件）：webview.js src 按 action 分派（mp_ticket_login→bridge、home→portal/home、login→auth/login、未知回落旧站）；三处 `_sanitize*` 白名单放宽 `index.php|v2.php`、黑名单适配 `_r=mp%2Fbridge%2Flogin` / `_r=portal%2Flogout`；record/pdfpick/subscribe 三上传回传端点切 `/v2.php?_r=mp/...`；config.js 仅注释（H5_BASE 同根共存不改）
- F4 下线清单固化：学生 web-view 全链旧站页与 `mp_ticket_login` 切流后无新流量；旧站 `mp_*_upload/report/ticket` 接口保留兼容未升级客户端（票据互通零成本）
- 验证：P10f 14/14 + 六批回归 38+31+34+69+46 全过；三端点路由命中；真实 mp3 旧格式票据端到端上传 success=true；真机检查单随发版执行

## P11 规划 — 遗留域批次划分（`5540fc4`，详档 `archive/PLAN-P11.md`）

- 以「旧 142 action × 新框架路由」精确对照收敛剩余范围：教务扩展约 55–65 action + 支付域 3 页
- 六批划分（P11a 支付域 → P11b 学员扩展 → P11c 课时 → P11d 签到核销 → P11e 内容运营 → P11f 收尾）+ D1–D4 决策点（回调双端并存 / 统一 admin 布局 / 守卫沿用 / 支付先行，均已确认）

## P11a — 支付域收口：订阅支付 / checkout / 双回调 / 平台剩余 5 页 / 到期提醒（详档 `archive/CHANGES-P11a.md`）

- 服务层：`src/Payment/`（PaymentService 落账事务+订阅续期、WechatPay NATIVE+MD5、Alipay page.pay+RSA2 且重写修复旧版损坏的 `sign()`）、`src/Platform/PlatformSettings`、`src/Sms/SmsService`（register/renew 双 purpose，收口 P8 过渡期双轨）、`src/Support/DatabaseBackup`（落 `xiaoke1/data/backups`）
- 路由 +11：`site/checkout`、`site/pay-notify/{wechat,alipay}`（无守卫无 CSRF，XML/纯文本应答）、`settings`、`upload-settings`、`ops`、`cloud-migrate`、`poster-presets`；NAV 追加系统设置/运维监控/海报预设
- 官网 checkout 迁入（POST 挂 CSRF、短信 renew 验证、simulate_pay 仅开发环境）；`tools/expiry_notify.php` CLI 化；云上传/加密/海报函数沿用 `MpPlugin::bootLegacyServices()` 只读引入
- D1 双端并存：商户后台 notify_url 不动，切换留验收后单独操作
- 验证：`payment_test` 14/14（含微信/支付宝 HTTP 回调验签、幂等、篡改拒绝）+ `p11a_admin_test` 8/8（登录/16 key 回环/五维看板/守卫）+ expiry_notify CLI 冒烟

## 当前状态

- 插件：demo / student / course / checkin / homework / copybook / news / banner / booking / points / mp / referral / platform / auth / portal，路由 186 条（实测 224）
- 测试：`php tests/referral_test.php`（18 用例）、`php tests/payment_test.php`（14 用例，需先 export OPENSSL_CONF）、`php tests/p11a_admin_test.php`（8 用例）、`php tests/p11b_student_test.php`（15 用例，需 8910 服务器）、`php tests/r_tenant_test.php`（8 用例，HTTP 段需 8910 服务器）
- 登录界面：✅ 已重写（auth 插件，仅账号密码；守卫已切新登录页）；旧站页面未动（只读），随切流退役
- 待办：P11c 课程课时 → P11d 签到核销+作业教务 → P11e 内容运营（先精确 diff）→ P11f 系统设置+收尾（详见 `docs/archive/PLAN-P11.md`）；支付回调地址切换待 P11a 验收后单独执行（D1）；小程序发版时执行真机检查单 7 项（~~`_r` URL 租户上下文恢复~~ ✅ 已框架级修复，见 `archive/CHANGES-R-TENANT.md`）
