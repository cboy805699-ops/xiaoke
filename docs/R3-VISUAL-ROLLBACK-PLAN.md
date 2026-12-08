# R3-VISUAL-ROLLBACK-PLAN — 管理端视觉回退审计与实施计划

> 维护人：pm（新实例）。产出日期：2026-12-08。性质：**只读审计 + 规范/计划**，未改任何代码/现有台账、未 commit。
> 用户硬决策：**全部管理端页面按旧版视觉还原，覆盖原「统一设计系统」方案**（`docs/CHANGES-P11.md` §8 第二批、`docs/UI-DESIGN-SYSTEM.md` 为回退对象）。
> 基线：旧站 `D:/xiaoke`（只读，仅作视觉基准，不复制业务代码）；新框架 `D:/xiaoke1`。
> 上游盘点：`docs/PARITY-R2-PLAN.md`（a/b/c 三类视图清单，下文以其中章节号与视图路径为页 ID 引用）。
> 当前工作区未提交改动：E0（登录页 + 学员简版 6 页）、E0-b（`footer-nav.css` 改蓝），正在 qa 验证——见 §4。

## 0. 审计口径与回退范围

| 项 | 结论 |
| --- | --- |
| 旧版视觉源 | `D:/xiaoke/css/ui-kit.css`（蓝紫 token）、`css/style.css`（全局组件）、`css/admin-ui.css`（`body.admin-backend` 管理端覆盖）、`templates/admin_header.php`（顶栏）、`pages/*.php`（标题/按钮/结构） |
| 新版回退对象 | `assets/portal/css/admin.css`（绿 token 设计系统）+ `plugins/portal/views/_admin_layout.php`（深色身份条顶栏） |
| 管理端回退范围（去重 78 页） | a 类管理端 21 页（PARITY-R2 §1）+ §2.1 b 类管理端 37 页 + §2.4 学员布局链管理视角 13 页 + §3 c 类管理端 7 页（`hour_backup_preview` 打印页豁免） |
| 不在范围 | 学员端简版 6 页（E0）、门户 lp 页 20 页、积分/推广学员端 7 页、H5 3 页、公开页 2 页、登录页（E0 已按旧版还原）、平台官网/后台、全部 `mp_*` 接口 |
| 关键现状 | `assets/portal/css/ui-kit.css` / `style.css` 已是新框架内旧版 CSS 副本（蓝 token），`admin_layout` 目前**未加载**它们；`footer-nav.css` 已由 E0-b 改为蓝色激活 `#1e6bff`，与旧版一致，**R3 不得回退** |

## 1. 视觉回退规范（token 与组件映射表）

### 1.1 全局 Token 对照（`admin.css :root` → 旧版）

| 类别 | 变量 | 新版当前值 | 旧版基准值 | 回退做法 |
| --- | --- | --- | --- | --- |
| 品牌 | `--xk-primary` | `#10b981` | `#1e6bff` | 改 token（按钮/链接/激活/tag/focus 全线联动） |
| 品牌 | `--xk-primary-hover` | `#059669` | `#4e73df`（ui-kit `--xk-primary-2`） | 改 token |
| 品牌 | `--xk-primary-active` | `#047857` | `#1554d1`（ui-kit `--xk-primary-deep`） | 改 token |
| 品牌 | `--xk-primary-soft` | `#ecfdf5` | `#eef4ff`（admin-ui.css:11） | 改 token |
| 新增 | `--xk-grad` | 无 | `linear-gradient(90deg,#1e6bff 0%,#6a5cff 52%,#8b5cf6 100%)` | 顶栏、分区标题竖条、主按钮渐变 |
| 新增 | `--xk-grad-hero` | 无 | `linear-gradient(135deg,#1e6bff 0%,#5b6cff 48%,#8b5cf6 100%)` | 宫格头像/余额卡等渐变场景 |
| 背景 | `--xk-bg` | `#f4f6fa` | `#f2f5f9`（ui-kit）/ `#f3f5f9`（admin-ui `body.admin-backend`） | 管理端取 `#f3f5f9` |
| 中性 | `--xk-surface` | `#ffffff` | `#ffffff` | 不变 |
| 中性 | `--xk-border` | `#e5e9f0` | `rgba(15,23,42,.06)`（卡片描边）/ `#e2e8f0`（控件） | 卡片用前者，控件用后者 |
| 中性 | `--xk-border-strong` | `#d4dae3` | `#e2e8f0` | 改 token |
| 文字 | `--xk-text` | `#1e293b` | `#1a1f36` | 改 token |
| 文字 | `--xk-text-2` / `-3` | `#64748b` / `#94a3b8` | `#8b93a7` / `#9aa3b5` | 改 token |
| 语义 | `--xk-success` | `#10b981` | `#1cc88a`（style.css `.btn-success`） | 改 token |
| 语义 | `--xk-warning` | `#f59e0b` | `#f6c23e` / `#d97706`（课时预警） | 改 token |
| 语义 | `--xk-danger` | `#ef4444` | `#e74a3b` | 改 token |
| 语义 | `--xk-info` | `#3b82f6` | `#4e73df`（链接/主按钮） | 改 token |
| 导航 | `--xk-nav-bg/-hover/-text` | `#0f172a`/`#1e293b`/`#cbd5e1` | 废弃，顶栏改用 `--xk-grad` | 删除深色身份条规则 |
| 几何 | `--xk-radius` / `-sm` | `10px` / `6px` | `14px` / `10px`（标题卡另用 `--xk-title-radius:10px`） | 改 token |
| 几何 | `--xk-shadow` | `0 1px 2px …` | `0 4px 16px rgba(26,31,54,.06)` | 改 token |
| 几何 | `--xk-shadow-pop` | `0 8px 24px …` | `0 18px 48px rgba(11,31,58,.18)`（管理弹窗） | 改 token |
| 几何 | `--xk-header-h` / `--xk-footer-h` | 无 / 60px | `56px` / `62px` | 顶栏 56px；底栏跟 `footer-nav.css` 62px |
| 字体 | `-apple-system, "Segoe UI", "Microsoft YaHei", sans-serif` | `"Microsoft YaHei", sans-serif`（旧 `pages/index.php:113`） | 管理端统一旧字体栈 |
| 字号 | h1 `20px`，正文 `14px/1.6` | 标题 `17px`、图标 `18px`（admin-ui.css:33/46） | `.xk-page-head h1` 回退 17px |

> 注意：`admin.css` 中硬编码的 focus ring `rgba(16,185,129,.15)`（:232）必须改 `rgba(30,107,255,.12)`；`.xk-tag` 基础色 `#eef2ff/#4338ca`（:267-268）是靛紫，旧版 tag 多为 `.sl-tag`（橙 `#fff7ed/#ea580c`、禁用灰 `#f1f5f9`）或 ui-kit 蓝色系，需按组件表逐项改。

### 1.2 顶栏（差异最大项）

| 项 | 新版（`_admin_layout.php:36-46` `admin_layout_topbar()`） | 旧版（`D:/xiaoke/templates/admin_header.php:29-152`） | 回退做法 |
| --- | --- | --- | --- |
| 容器 | `<header class="xk-topbar">`，高 44px，深色 `#0f172a` | `<div class="header admin-header student-header">`，高 56px，蓝紫渐变 + `box-shadow:0 4px 18px rgba(30,107,255,.28)` | 模板改渲染旧结构并加 `body class="admin-backend"`（旧 `admin-ui.css`/`ui-kit.css` 选择器依赖） |
| 左侧 | 仅 `销` logo + 文字「销课云」 | 36px 圆形用户头像（`renderUserAvatar`）+ `school-name` 机构名 + `campus-name-sub` 校区名（可点击切换，含校区下拉：全部校区/各校区/校区管理） | 用新框架 `PortalService::campusDisplay()` / `siteName()` / `siteLogo()` 提供数据，**不得 include 旧模板或调用旧 `CampusService`** |
| 右侧 | 仅 `fa-circle-user` + 用户名 | 铃铛 `admin-msg-btn`（`fa-bell` + 未读红点 + 最近 5 条消息弹窗 + 查看全部）、设置 `admin-menu-btn`（`fa-sliders` + 白卡片用户下拉：管理设置/消息中心/个人中心/修改密码/退出） | 用 `PortalService::unreadMessageCount()` + 新消息查询/路由映射（经 `ACTION_MAP`）重建；弹窗 JS 一并迁移 |
| 底栏 | `.xk-footer-nav`，已蓝色激活（E0-b） | `.footer-nav.admin-footer-nav`，5 槽蓝色激活 | **保留现状**，仅确认 `admin_layout` 继续加载 `footer-nav.css` |

### 1.3 组件/按钮/列表映射（`xk-` 类 → 旧形态）

| 新版 class | 旧版对应 | 具体形态（回退目标） |
| --- | --- | --- |
| `.xk-btn.xk-btn-primary` | `.page-title-btn`（style.css）/ `.btn-primary` | 实心蓝 `#4e73df`、圆角 20px（页头按钮）/ 8px（普通按钮）、hover `#3a5fc8`/`#224abe` |
| `.xk-btn.xk-btn-ghost` | `.page-title-btn.outline` / `.btn-outline` | 透明底、1px `#4e73df` 描边、蓝字，hover 反白 |
| `.xk-btn.xk-btn-danger` | `.page-title-btn.red` / `.btn-danger` | `#e74a3b`，hover `#c0392b` |
| `.xk-btn-sm` | `.btn-sm` | `padding:6px 12px; font-size:12px` |
| 新增按钮（页头 `+`） | `.page-title-btn-add` | 36–40px 圆形、绿色渐变 `linear-gradient(135deg,#1cc88a,#169b6b)` + 绿色投影 |
| `.xk-link-btn.is-main`（当前蓝绿文字链接） | `.sl-act.is-main`（student_list.css） | **详情类**：实心绿 `#0f766e`、白字、6px 圆角、30px 高，hover `#0d9488` |
| `.xk-link-btn`（普通文字链接） | `.sl-act` / `.btn-action` | **编辑/提醒/更多**：`#f8fafc` 底 + 1px `#eee` 描边 + `#334155` 字、6px 圆角、30px 高，hover `#eef3ff`/`#4e73df` |
| `.xk-link-btn.is-danger` | `.sl-more-menu a.is-danger` | 描边按钮红字 `#dc2626`（非实心红） |
| `.xk-card` / `.xk-card-flush` | `.page-title-box` / `.sl-card` / 各页 `*-card` | 白底、1px `rgba(15,23,42,.06)`、14px 圆角、`0 4px 16px rgba(26,31,54,.06)`；标题卡 padding 14/16、margin 15 |
| `.xk-page-head` | `.page-title-box > .page-title-row` | 页头为白卡而非裸标题；h1 17px + 蓝色 18px 图标 + 右操作区；`showHead=false` 页自带页头同步改造 |
| `.xk-table` | 各页 `.lp-table`/`.ctl-table`/`.mc-table` 等 | 旧版表头/行样式按页 CSS，不以统一 `.xk-table` 覆盖；`th` 不再强制 `#f8fafc` 浅底 |
| `.xk-list-row` / `.xk-avatar` | `.sl-row` / 旧 `renderUserAvatar` | 旧学生列表行：复选框 + 姓名 + 副行（手机/老师）+ 课时数，**无圆形头像**；头像仅顶栏 36px |
| `.xk-tag` | `.sl-tag` / ui-kit `.badge` | 胶囊 999px、11px 字号；新生橙 `#fff7ed/#ea580c`、禁用灰 `#f1f5f9/#64748b`、课时预警黄 `#d97706` 红 `#dc2626` |
| `.xk-pager` | `.pagination`（`functions.php:renderPagination`） | 旧分页为首页/尾页 + 页码下拉 `.pagination-jump-select`，非按钮组；学生列表/老师管理优先回退 |
| `.xk-empty` | `.sl-empty` / 各页空态 | 居中灰字，保留页面专属文案（如「未找到匹配的学生」） |
| `.xk-input/.xk-select` / `.xk-form-row` | `.form-group input/select` / `.campus-form-group` | 控件高 42px、1px `#e2e8f0`、10px 圆角，focus 边框 `#93c5fd` + ring `rgba(30,107,255,.12)`；表单项纵向 `.form-group` 为主 |
| `a` 链接色 | `--xk-info #4e73df` | 链接 hover 保留下划线 |

### 1.4 页面标题文案回退清单（含用户点名 10 项）

> 口径：旧版「可见标题」取 `.page-title`/`.lp-title` 文本；「文档 title」取 `renderHeader()` 参数（格式 `页名 - 机构名`）。新版 `admin_layout_header()` 当前拼 ` · 销课云 v2`，R3 由布局统一改回 `页名 - {机构名}`（`PortalService::siteName()`），避免逐页改。

| # | 新框架视图（页 ID） | 新版当前标题 | 旧版可见标题（基准） | 旧版文档 title | 处理 |
| --- | --- | --- | --- | --- | --- |
| 1 | `plugins/student/views/list.php` | 「学员管理」 | **「学生列表」**（`pages/student_list.php:131`，另 `共 N 人`） | 「学生管理」(`:119`) | 可见+文档标题均回退 |
| 2 | `plugins/course/views/list.php` | 「课程管理」 | 「课程管理」（`course_list.php:4`） | 课程管理 | 一致，核对图标 `fa-book` |
| 3 | `plugins/system/views/teachers.php` | 「老师管理」 | 「老师管理」（`teacher_list.php`） | 老师管理 | 一致 |
| 4 | `plugins/system/views/settings.php` | 「系统设置」 | 「系统设置」（`system_settings.php`） | 系统设置 | 一致，保留顶部保存按钮 |
| 5 | `plugins/points/views/list.php` / `manage.php` | 「积分管理」 | 「积分管理」（`points_list.php`、`student_points_manage.php`） | 积分管理 | 一致 |
| 6 | `plugins/referral/views/details.php` | 「推广明细」 | 「推广明细」（`promotion_details.php`） | 推广明细 | 一致 |
| 7 | `plugins/copybook/views/list.php` | 「字帖管理」 | **「字帖生成」**（`copybook_list.php`；「字帖列表」是 `copybook_char_library.php` 返回按钮文案） | 字帖生成 | 回退「字帖生成」 |
| 8 | `plugins/booking/views/fields.php` / `field_form.php` | 「预约表单管理」/「编辑预约表单」 | 「预约表单管理」(`booking_form_list.php`)/「编辑预约表单」(`booking_form_edit.php`) | 同名 | 一致 |
| 9 | `plugins/course/views/records.php` | 「消课记录」（控制器 `$pageTitle`） | 「消课记录」（`course_record.php`，学员视角「我的消课」） | 消课记录 | 一致，核对双路由标题 |
| 10 | `plugins/portal/views/message_list.php` | 「消息通知」/可见「消息」 | 可见「消息」(`message_list.php`)，文档 title「消息通知」 | 消息通知 | 已一致，**勿误改为「消息列表」** |
| 11 | `plugins/system/views/income.php` | 「收入统计」 | 「收入统计」(`income_stats.php`) | 收入统计 | 一致 |
| 12 | `plugins/system/views/campus.php` / `campus_edit.php` | 「校区管理」/「编辑校区·新增分校」 | 「校区管理」(`campus_list.php`)/`$id>0?'编辑校区':'新增分校'` | 同名 | 一致 |
| 13 | `plugins/checkin/views/tasks.php` | 「打卡任务」（待核） | 「打卡任务」(`checkin_task_list.php`) | 打卡任务 | 回退并补 `ctl-count` 计数 |
| 14 | `plugins/mc/views/list.php` | 「打卡辅助」 | 「打卡辅助记录」(`mc_list.php`) | 打卡辅助记录 | 回退「打卡辅助记录」 |
| 15 | `plugins/news/views/list.php` / `banner/views/list.php` | 待逐页核 | 「新闻管理」(`news_list.php`)/「轮播图管理」(`banner_list.php`) | 同名 | 按旧版回退 |
| 16 | `plugins/referral/views/promoter_list.php` | 「推广人管理」 | 按旧 `promoter_list.php` 实际文本回退 | 同旧 | 待逐页核 |

## 2. 实施方案选项

### 方案 A：全局改造（推荐打底）
1. `assets/portal/css/admin.css`：`:root` token 全量替换为 §1.1 旧值；新增 `--xk-grad*`；按 §1.3 改写按钮/链接/卡片/tag/表格/分页/表单规则；focus ring 改蓝；`html/body` 加 `body.admin-backend` 兼容规则。
2. `plugins/portal/views/_admin_layout.php`：`admin_layout_topbar()` 改渲染 §1.2 旧顶栏结构（含机构名/校区下拉/铃铛弹窗/设置下拉）；`admin_layout_header()` 的 `<body>` 加 `class="admin-backend"`，`<title>` 改 `页名 - 机构名`；样式加载顺序改为 `admin.css` → 旧版 `ui-kit.css`/`style.css`（或直接引入承载旧顶栏样式的 `admin-legacy.css`），`footer-nav.css` 保留。
3. 一次覆盖：a 类 21 页 + §2.1/§2.4 中走 `admin_layout` 的 b 类页，无需逐页改 class。

### 方案 B：逐页修硬编码差异（补刀）
针对 A 覆盖不到的差异：① 页内 `<style>`/`style="color:var(--xk-primary,#2563eb)"`（`booking/{fields,field_form,records}`、`mc/{list,edit,view}`、`portal/admin_home.php` 宫格卡）；② 精简文案/标题/字段（§1.4、PARITY-R2 §2.1 行数差页）；③ b/c 类裸页接 `admin_layout` 骨架；④ 旧版专属组件（课时预警、会员管理下拉、更多菜单、三 Tab 明细、评论/点赞）按旧页复刻。

### 推荐组合与风险
**推荐：A 打底 + B 修差异**，顺序为「R3-0 全局 → R3-1/2 a 类精修 → R3-3~5 b/c 类逐页」，每批写→验→报。

| 风险 | 说明与缓解 |
| --- | --- |
| class 不同名 | `xk-*` 与旧 `sl-/lp-/ctl-/mc-/pts-/rf-` 不等价；token 只解决颜色/几何，形态必须按 §1.3 改规则或逐页改 class |
| 样式层叠冲突 | `ui-kit.css` 大量 `!important`（顶栏渐变 :213/:230），与 `admin.css` 同定义 `:root --xk-primary`；必须保证 admin.css token 也是蓝色，且明确 `admin.css` 在前、旧版样式在后 |
| 第三方样式 | KindEditor/ueditor、海报画布 `poster_editor.css`、fontawesome、上传预览的 z-index/渐变不能被全局 `button`/`a`/`input` 规则误伤；改规则时限定 `.xk-*` 与 `body.admin-backend` 作用域 |
| 两端共用布局 | `footer-nav.css` 被 `admin_layout` 与 `portal/_layout` 共用，E0-b 刚改蓝，**R3 只动 admin 侧，不回退 footer token**；严禁让 `portal_layout` 加载 `admin.css` |
| 顶栏数据来源 | 旧 `admin_header.php` 依赖旧 `CampusService`/`renderUserAvatar`/`getUnreadMessageCount`；新框架须走 `PortalService` + `ACTION_MAP` 路由，不能直接 include |
| 测试断言 | `tests/ui_sample_test.php` 22 例当前断言「无头部导航链接」及深色顶栏相关锚点；顶栏还原后需同步更新断言为旧 header 锚点，否则全量 162 假 FAIL |
| 功能契约 | 所有改动仅视觉/文案；字段、action、CSRF、权限守卫、SQL 口径零改动 |

## 3. 分批计划（按「高频管理端优先」）

| 批次 | 范围（页 ID 引用 PARITY-R2） | 页数 | 交付物 | 验收口径 |
| --- | --- | --- | --- | --- |
| **R3-0 全局基座** | admin.css token + `_admin_layout.php` 顶栏/标题；不改视图 | 一次覆盖 a 类 21 页 | 新 token/组件规则 + 旧顶栏结构 + 测试断言更新清单 | 21 页 GET 200、顶栏含机构名/校区/铃铛/设置、底栏仍 5 项蓝色、无双重标题；`ui_sample` 全绿 |
| **R3-1 高频精修** | §1 中 `student/list`、`course/list`、`system/{settings,teachers}`、`points/{list,manage,products,product_form}`、`referral/{details,settings,withdraw_review}` | 11 | 逐页标题/按钮形态/分页/页头回退对照表 | §1.4 标题一致；「详情」绿实心、编辑/提醒/更多描边；全量 162 全绿 |
| **R3-2 其余 a 类** | §1 中 `referral/{promoter_list,promoter_detail,promoter_form}`、`copybook/{categories,form,upload}`、`booking/{fields,field_form,records}`、`portal/admin_home` | 10 | 清除内联 `#2563eb`；宫格按旧 24 入口分区（基础功能/辅助教学/学校风采/运营推广） | 无残留硬编码绿色/蓝色冲突色；宫格分区与图标对齐 `pages/index.php` |
| **R3-3 学员域管理视角** | §2.4 13 页：`student/{detail,course_time,edit_schedule,select_course,set_validity,send_reminder,gift_hours,assign_teachers,refund,trash,wx_bind,wx_guests}` 12 + `course/hour_backup` 1（`hour_backup_preview` 计入 c 类） | 13 | 字段/入口/文案逐页差异表 + 回退 | 旧版字段/入口零缺失；老师视角过滤、403 守卫不变 |
| **R3-4 课程/打卡/作业管理端** | §2.1 前段 18 页：`student/form` 1、`course/{form,class_times,records,record_add,recharge,renewal_edit}` 6、`checkin/{tasks,task_form,detail,records,student_records,review}` 6、`homework/{manage,review}` 2、`mc/{list,edit,view}` 3 | 18 | 课时预警色、表单项、列表行、分页回退 | 行数差页以「字段/入口/文案三清单」复核，不凭行数强判缺失 |
| **R3-5 长尾 + 裸页** | §2.1 后段 19 页（`news/banner/system/copybook/portal-content`）+ §3 c 类管理端 7 页 | 26 | 裸页接骨架、表单校验文案回退 | 全量 162 + 对账通过；`hour_backup_preview` 仅核数据列 |
| 合计 | 管理端去重 | **78** | — | 每批独立可回退；每批跑专项 + 全量门禁 |

> 批次编号沿用 R2 的「写→验→报」纪律；R2 的 E1/E2/E3 是「字段等价」批次，R3 是「视觉回退」批次，二者可交叉执行但同一页不得同时改业务契约。

## 4. 与未提交改动（E0 / E0-b）的关系

- E0 改动文件：`plugins/auth/views/login.php`、`assets/portal/css/pages/login.css`、`homework/{mine,submit}.php`、`checkin/{mine,checkin_form,record_edit,task_student}.php`（另 `PARITY-R2-PLAN.md`、`footer-nav.css`）。其中**学员简版 6 页属学员端，不在管理端回退范围**；登录页已按旧版整页还原，R3 不碰。
- E0-b：`assets/portal/css/footer-nav.css` 激活色已从绿改蓝 `#1e6bff`、高度 62px，与旧版一致。R3 的全局 token 改造**不得回退该文件**；两端底栏继续共用同一份 CSS。
- 共存方式：R3-0 只改 `admin.css` 与 `_admin_layout.php`（ admin 链），E0 文件全在 `portal_layout`/`auth` 链，`assets/portal/css/ui-kit.css`、`style.css` 只读引用不改；两条链仅通过 `footer-nav.css` 相交，而该文件已符合旧版。
- 验证顺序：等 qa 对 E0/E0-b 验收落库后，R3 每批在同一基线跑全量 10 套件 162 用例；若 E0 未落库，R3 自测时用 `git stash` 之外的方式隔离（**不 stash、不改他人文件**），仅记录差异，避免把 E0 的失败算到 R3。
- `ui_sample_test.php` 中「无头部导航链接/深色顶栏」类断言由 R3-0 同步改锚点；E0 的 6 页断言保持不变。

## 5. 放行门禁（每批共用）

1. 视觉：目标页截图与旧站同 action 页逐项对照（顶栏、页头、按钮、表格、分页、空态）；标题按 §1.4。
2. 结构：页头唯一、底栏恰好 5 项、无双标题、无 `<style>` 硬编码冲突色（a 类）。
3. 功能：字段/入口/action/CSRF/权限守卫零改动；老师视角与租户隔离不变。
4. 回归：专项套件 + 全量 10 套件 162/162，无 FAIL、无 `[skip]`；服务器探测走 `MiniT\http_ready()`。
5. 纪律：`D:/xiaoke` 只读；不复制旧站业务代码；不改现有台账；不 commit；每批独立可回退。
