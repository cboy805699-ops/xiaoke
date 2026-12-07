# CHANGES-P11 — 遗留域收口总览

## 一、背景

P11 承接 P10（学生门户 + H5/小程序切流收口），目标是把旧站 tenant 业务页面全部迁入新框架，旧站仅保留 mp_* 兼容接口与安全兜底。本总览汇总六批进度、决策落地与下线清单（详细逐批文档见 `archive/CHANGES-P11a.md` ~ `archive/CHANGES-P11f.md`，开工前 diff 见 `archive/DIFF-P11b/c/e/f.md`）。

## 二、批次进度

| 批 | 范围 | 状态 | 详档 | 测试 |
| --- | --- | --- | --- | --- |
| P11a | 支付域：PaymentService/WechatPay/Alipay + checkout + 双回调 + 平台剩余 5 页 + expiry_notify | ✅ | `archive/CHANGES-P11a.md` | 14 |
| P11b | 学员管理扩展 B 域 14 action + StudentHourService | ✅ | `archive/CHANGES-P11b.md` | 15 |
| P11c | 课程课时 C 域 7 action + CourseRecordService + 双路由 | ✅ | `archive/CHANGES-P11c.md` | 22 |
| P11d | 签到核销 + 作业教务 D+E 域 9 action（PLAN 12 含勘误）+ mc 插件 | ✅ | `archive/CHANGES-P11d.md` | 14 |
| P11e | 内容运营 F 域 8 action（`home_design` 未注册、`banner_list`/`copybook_edit` 已覆盖）+ F2 上传补齐 | ✅ | `archive/CHANGES-P11e.md` | 19 |
| P11f | 系统设置与收尾 G 域 14 action + 统一上传端点 + admin 布局翻新 + ACTION_MAP 清理 | ✅ | `archive/CHANGES-P11f.md` | 20 |

**当前测试基线**：162 用例全过（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11f 20 / r_tenant 8 / p11e 19 / ui_sample 22；payment 新增并发抢占用例，ui_sample 为 UI 重设计样板专项）；路由 299 条（P10 末 163 → P11a 后 201 → P11b 224 → P11c 239 → P11f 263 → P11d 279 → P11e 299）。六批全部完成；D1 已定路径 B（留空走默认、不写死），对账脚本就位、协议探测已对齐旧站，待 P11a 验收后切换。

## 三、决策落地汇总

| 决策 | 批次 | 结论 |
| --- | --- | --- |
| D1 支付切流 | P11a | 代码双端并存，回调地址切换待验收后单独操作（对账优先） |
| D2 admin 布局 | P11b→P11f | P11b 建骨架、P11b/c 新页接入；P11f 新建 portal 统一骨架，旧页兼容别名 + 23 页导航注入 |
| D3 守卫基线 | 全批 | `Auth::requireRole` + FeatureGate（按旧功能码） |
| D4 批次顺序 | 全批 | 支付先行 → 域推进 → 收尾；用户点名调整 P11e/P11f 的 diff 顺序，代码未动 |
| C1–C8 | P11c | 学生视角双路由、事务外校验、LIKE 占用口径等逐条落地 |
| F1–F6 | P11e | F2 已拍板「两批都补」并全部落地：P11e 补 news/banner/video 自带上传 + KindEditor 资源改指 P11f 端点；F3 前端只读复用；F4 旧功能码门控；F5 写操作等价；F6 八项入口切新路由 |
| G1–G7 | P11f | 实迁 14 + 不迁 1；功能码按旧码挂 Gate；布局翻新 + ACTION_MAP 清理 + 下线清单固化 |
| D1–D7 | P11d | 纳入对账页、schema 增量加 mc 三表、保持 status=0、补多图补卡、homework_grade 只登记入口、mc 前端逐字移植、mc 仅角色守卫无功能码 |

## 四、旧站 tenant 业务链下线清单（G7 固化）

**原则**：只固化清单，不删除任何旧站文件；双端并存期旧 action 始终可用；待 P11d/P11e 完成 + 真机验收后再归档。

### 已具备新框架替代、可优先下线观察的 tenant action

- 支付域（P11a）：`saas_checkout`、`saas_pay_notify_wechat`、`saas_pay_notify_alipay`（**回调地址切换前不得下线**，见 D1）。
- 学员管理（P11b）：`student_detail` / `wx_bind` / `wx_guests` / `student_trash` / `student_restore` / `student_destroy` / `student_select_course` / `student_edit_schedule` / `student_set_validity` / `student_send_reminder` / `student_gift_hours` / `student_refund` / `assign_teachers` / `student_course_time`。
- 课程课时（P11c）：`course_record` / `course_record_add` / `course_recharge` / `renewal_package_edit` / `renewal_package_delete` / `class_time_list` / `hour_backup`。
- 系统设置（P11f）：`system_settings` / `tenant_qr` / `menu_list` / `teacher_list` / `teacher_edit` / `income_stats` / `subscribe_manage` / `subscribe_manage_batch_ajax` / `kindeditor_upload` / `upload_file` / `upload_ticket` / `campus_list` / `campus_edit` / `campus_switch`。
- 内容运营（P11e）：`poster_bg_list` / `poster_bg_edit` / `campus_poster` / `news_comment_ajax` / `public_video_list` / `public_video_edit` / `notice_list` / `page_content_manage`（8 项入口已切新路由）。
- 学生门户（P10 全程）：ACTION_MAP 已登记的 89 项（含 P11f 补登的 35 项、P11e 补登的 8 项），门户底栏/宫格/消息均已走新路由。

### 必须保留（暂不下线）

- `index.php` 的 `mp_record_upload` / `mp_copybook_upload` / `mp_subscribe_report` / `mp_record_ticket` / `mp_copybook_ticket` / `mp_subscribe_ticket` / `mp_filesave_ticket`（历史小程序版本兼容，票据互通零成本）。
- 平台超管全部 action（platform 层独立）。
- 支付回调双端并存（D1）。
- `ACTION_MAP` 未登记项经 `TenantResolver::legacyUrl()` 回落旧站的通道（P11 六批已覆盖全部已登记业务入口；剩余未登记项多为 mp_* 兼容接口）。
- `upload_settings`（tenant）告知页（无真实配置，平台侧已替代；可随平台后台一起归档）。

### 下线操作前置条件

1. ~~P11e 完成并登记 ACTION_MAP~~ ✅（八项入口已切新路由，P11d 十项同）；
2. 小程序发版真机检查 7 项通过；
3. D1 支付回调地址切换并完成对账；
4. 观察期无旧站租户页面流量（按租户 slug 维度统计）。

## 五、遗留影响

- **旧函数只读复用**：`uploadFile` / `buildQiniuUploadToken` / `getUploadSettings` / `decryptString` / `SubscribeService` / `CampusService` / `PlanLimits` / `syncClassTimesMaxStudentsFromCampus` 仍由旧站 `modules/functions.php` 提供（`MpPlugin::bootLegacyServices()` 加载）。旧站彻底归档前需先迁出这些函数，或固化一份只读副本到新框架。
- **F2 跨批衔接已闭环**：P11e 自带 news/banner/video multipart 上传（form 直传 URL 优先），KindEditor 与 upload-helper 静态资源改指 P11f 统一端点；详见 `archive/CHANGES-P11e.md` 第五节。
- **布局渐进统一**：23 页保留原内联样式（仅统一导航），后续可收敛到骨架 CSS。
- **功能码权限**：`stats.income` 等旧功能码 demo 基础版未开通时返回「功能未开通」（与旧站等价）；如需展示统计页需调整套餐功能码配置。
- **数据**：全程无 schema 变更；测试数据 pt_ 前缀自清 + 设置值快照恢复。

## 六、回滚与后续

- 每批独立提交、独立可回退；P11f 建议按「业务迁移 / 收尾」两提交回退；旧站 action 双端并存，回退不中断业务。
- 后续：P11 六批（a–f）全部完成 → 下线清单按第四节前置条件执行；D1 支付回调切换与小程序发版真机检查 7 项为 P11 外独立操作。

## 七、本轮客户端修复（同步开发，2026-12-04）

| 提交 | 问题 | 改动 | 验证 |
| --- | --- | --- | --- |
| `48afd04` | 登录页页头写死“销课云”，不显示当前机构名 | `LoginController::siteName()` 按旧版 `loadSiteName()` 取值：`system_settings.site_name`（租户隔离）→ 租户名 → 销课云；登录视图 title 与页头改用机构名 | 真实 HTTP：`tenant=u13785082027` 显示“字慧硬笔书法教学管理系统”、`u15333300772` 显示“百佳计算机”；r_tenant 8 / p11b 15 / payment 16 全绿 |
| `d4d88f6` | 管理员登录后门户顶栏仍显示“登录”按钮（旧版 `isStudent()` 判定沿用） | `PortalService::navData()` 登录态改为所有已登录角色，`user` 从会话填充；剩余课时/消息等学员专属数据仍仅 role=1 查询；头像弹窗“剩余课时”仅学员显示 | 临时管理员账号实测：登录后“登录”按钮消失、头像按钮出现，账号已删；全量 140 用例全绿、对账通过 |
| `c8bc9b3` | 管理员登录后门户页看不到进入教务后台的入口（黑导航顶栏只在后台页渲染） | 门户页头对 role=2/3 增加“管理后台”按钮，直达 `student` 路由；学员角色不显示 | 临时管理员/学员账号实测：管理员显示且后台页 200，学员不显示；全量 140 用例全绿 |
| `b72d579` | 个人中心“常用管理”里字帖生成/积分管理/商品管理点开 404（未登记 ACTION_MAP 回落旧站），“管理设置”跳的是门户首页 | `PortalPlugin::ACTION_MAP` 补 `copybook_list→copybook`、`points_list→points`、`point_product_list→points/products`；管理设置改跳 `system/settings` | 临时管理员账号逐项探测六个入口全部 200、管理设置 200；全量 140 用例全绿、对账通过（回归前清理 104 个历史遗留 pt_ 测试账号以避开人数限额） |

| `0593dc7` | p11e 测试每次遗留 13 个 `pt_` 用户，累积后触发 p11b 学员人数限额导致“回收站恢复”用例失败 | p11e 关闭钩子补 `DELETE FROM users WHERE id IN (...)`；历史残留 104 个已清理 | p11e 连跑 2 次残留 0；全量 140 全绿、对账通过 |

**给开发的注意点**：`auth::login` 视图新增 `$siteName` 变量；`portal::navData()` 新增 `isStudent` 键且 `isLoggedIn` 语义放宽——任何依赖“isLoggedIn 即学生”的旧假设须改用 `isStudent`。历史阶段文档已归档至 `docs/archive/`，活跃文档仅保留本总览、D1 两份、CHANGELOG、MIGRATION、PLUGIN-DEVELOPMENT、REFACTOR-PLAN。

## 八、旧版界面还原（用户决策：全部页面按旧版还原，分批执行）

**第一批 `30061cb`（已完成）**

| 页面 | 旧版问题 | 本批处理 |
| --- | --- | --- |
| 系统设置 `system/settings` | 机构登录地址显示旧站内网 `http://192.168.1.4/index.php?app=tenant`，二维码也编码该地址；页面缺少旧版的机构名说明、字段提示、顶部保存按钮 | 新增公共 `App\Core\SiteUrl`（协议四路探测，与支付回调同源），`PaymentUrl` 收敛为委托；登录地址/学校入口改按当前请求域名拼新框架路由；登录二维码改编码新地址（沿用旧版缓存与 LOGO 叠加）；视图补齐旧版信息结构与文案 |
| 管理后台首页 `portal/admin-home`（新增） | 新框架没有旧 `pages/index.php` 的「基础功能 / 辅助教学 / 学校风采」宫格，管理员登录后没有对应落点 | 新增控制器 + 视图，按旧版顺序/图标/角色门槛复刻 24 个入口，全部经 `ACTION_MAP` 指向新框架；门户页头「管理后台」按钮改指此页 |
| `ACTION_MAP` | `banner_list` / `news_list` 未登记，宫格点击回落旧站 404 | 补 `banner_list→banner`、`news_list→news` 及两条 edit 映射 |

验证：临时管理员登录实测管理首页 200、24 个入口全部 200；登录地址实测为 `http://127.0.0.1:8910/v2.php?_r=auth%2Flogin&tenant=u13785082027`，二维码回退链接编码同一新地址；全量 9 套件 140 用例全绿、对账通过、临时账号已清理。

**全量差异盘点（供后续分批）**

旧站 `pages/*.php` 共 144 个，其中 100 个 action 已登记 `ACTION_MAP`，42 个未登记；未登记项分三类：

| 类别 | 页面 | 处理建议 |
| --- | --- | --- |
| 小程序 API/票据端点（`mp_*` 共 11 个、`login_ajax`、`mc_ajax`） | 13 个 | 属接口而非界面，不在「页面还原」范围，保持现状 |
| 旧站点已下线/被替代（`home_design`、`_disabled_home_design`、`course_edit/delete`、`student_destroy/restore/header`、`register`、`login`、`promoter_*`、`promotion_details`） | 15 个 | 逐项确认是否仍有业务入口，避免还原已废弃页 |
| 真实界面缺口（`booking_form_*`、`booking_record_list`、`booking_submit`、`commission_settings`、`commission_withdraw_review`、`copybook_edit/export/upload/char_library`、`point_product_edit`、`points_presets_save`、`student_points_manage`、`upload_settings`） | 14 个 | 下一批优先，按旧版页面结构与链接逐个复刻 |

另外「已登记映射」不等于视觉一致：新框架有 145 个视图，多数在迁移时改用了统一骨架和精简文案。下一步按**管理端高频页 → 学员端高频页 → 长尾页**三批推进，每批给出逐页差异表并跑全量回归。

**第二批 · UI 设计系统 + 学员列表样板（已完成，待提交）**

| 项 | 内容 |
| --- | --- |
| 设计系统 | 新增 `assets/portal/css/admin.css`（token、导航、卡片、按钮、表单、表格、标签、flash、列表行、下拉、空态、分页、响应式、打印）；历史 class 保留同名规则，旧页零改动换肤 |
| 布局接入 | `_admin_layout.php` 统一导航数据与样式/图标字体接入；`admin_layout_header()` 增第 4 参数 `$showHead`，新版页面自带操作区页头时传 `false`，避免双重标题 |
| 样板页 | `plugins/student/views/list.php` 按旧 `student_list.php` 功能重写：排序/搜索/分页、会员管理下拉、批量软删、新生标、课时预警、提醒、更多菜单；老师仅见关联学员，`wx_` 访客过滤；用户名保留在副行（回归捕获的缺失） |
| 服务端 | `POST /student/batch-delete`（`adminOnly` + CSRF），软删写 `status=-1` + `deleted_at`；列表查询补齐 `new_viewed` 字段与老师过滤参数 |
| 测试治理 | 新增 `MiniT\http_ready()`（3 次 × 5 秒，仅 2xx/3xx）替换 p11b/p11c/p11f/r_tenant 的单次 3 秒探测，解决繁忙时 HTTP 段静默跳过造成「9/15 也全过」的假绿；p11f 导航断言由旧文案改认结构锚点（后续再改为底栏锚点） |

**同批铺开（管理端高频三页）**：课程管理 `course/list.php` 去掉内联样式、接入设计系统，保留续费包表格与全部字段/入口；老师管理 `system/teachers.php` 改卡片式行并补分页链接，保留姓名/用户名/手机号/邮箱/入职时间；系统设置 `system/settings.php` 改 xk-card/xk-form-row 结构，保留基础设置、机构登录地址、小程序入口与全部文案。

**导航形态回退（按用户要求与旧版一致）**：删除头部导航链接，顶部仅保留身份条；新增固定底部宫格，数据来自 `menus.role_type=2`（demo 库当前为功能管理/销课录入/课程管理/学生管理/消息），按 `action` 映射新路由并保留功能码过滤，当前页高亮与消息未读红点对齐旧版。旧简版页通过 `admin_layout_nav()`、新页通过 `admin_layout_footer()` 注入，二者不会重复渲染。

**底栏风格统一**：管理端与学员端改用同一份 `assets/portal/css/footer-nav.css` 与同一组 class（`.xk-footer-nav` / `.xk-footer-item`，兼容 `.footer-nav` / `.footer-item`），高度、图标字号、文案字号、激活绿与红点完全一致；仅菜单数据按角色取自 `menus.role_type=2` / `role_type=1`。修正学员端「我的作业 / 作业提交 / 我的打卡 / 打卡任务 / 打卡表单 / 编辑打卡记录」误用管理端宫格的问题：`admin_layout_nav($group, true)` 现渲染学员菜单，与消息页一致；新增 `PortalService::footerMenuAction()` 作为两端高亮判定单一来源。

同时修复被页尾渲染暴露的隐藏缺陷：`SystemController::view()` 与内核 `View::render()` 的形参 `$data` 与模板键 `data` 撞名，`EXTR_SKIP` 导致订阅消息/校区管理页的 `$data` 是外层数组，输出中途 `count(null)` 致命中断；形参改名 `$__vars` 后两页恢复完整渲染。

**菜单项数统一为 5**：新增 `PortalService::fitFooterSlots()` 固定 5 槽——租户自定义菜单优先，不足按标准项补齐，超出截断，重名/重链去重；`buildFooterItems()` 作为两端 URL 映射、功能码过滤、旧 fa4 图标转换的单一实现。实测 demo 租户学员端 5 项（首页/我的课程/课程列表/作业提交/我的）、管理端 5 项（功能管理/销课录入/课程管理/学生管理/消息）；`u13785082027` 租户学员端由 4 项自动补「打卡任务」到 5 项，管理端回退标准 5 项。

**积分域接入（第三批）**：学员端「积分商城 / 我的积分」接入门户布局与 `assets/portal/css/points-pages.css`，渐变余额卡 + 双列商品卡 + 来源汇总 + 流水列表，保留余额、库存、兑换、核销状态与全部字段；管理端「积分管理 / 积分明细 / 商品管理 / 商品表单」接入 `admin_layout` 设计系统，去裸表格与内联样式，保留搜索、调整、代兑换、核销/退回、上下架与删除入口。商品上下架/删除入口由 POST 改为与已登记 GET 路由一致的链接，避免按钮无效。

**推广学员端接入（第四批）**：分销中心、奖励明细、推荐记录、提现申请、提现记录 5 页接入门户布局与 `assets/portal/css/referral-pages.css`，渐变收益卡 + 推荐码/二维码卡 + 记录行 + 提现表单与记录；移除旧版内联边框/颜色，推荐码复制、提现申请与凭证入口全部保留。

**推广管理端接入（第五批）**：推广明细、佣金设置、提现审核、推广人管理/详情/表单 6 页接入 `admin_layout` 设计系统；去掉裸表格与内联样式，保留三 Tab 明细、佣金规则、审核通过/拒绝/上传凭证、推广人核销与佣金类型联动，推广人表单 JS 改用稳定的 `.js-commission-*` 锚点。

验证：`tests/ui_sample_test.php` 22/22（页头唯一、图标库、用户名、排序回显、访客过滤、老师视角、批量软删、403 守卫，课程/老师/设置三页字段与入口保留，无头部导航链接、底栏恰好 5 项与旧版菜单名，两端底栏共用样式与结构、学员页不误显管理菜单、菜单不足租户自动补齐，积分域六页、推广学员端五页与推广管理端六页接入新布局与 5 项底栏）；全量 10 套件 162 用例全绿且无 `[skip]`。详见 [docs/UI-DESIGN-SYSTEM.md](UI-DESIGN-SYSTEM.md)。
