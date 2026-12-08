# R3-0-EXEC — 全局视觉打底（R3-0A）+ 管理首页宫格还原（R3-0B）执行方案

> 性质：**纯只读规划**。本文不改代码、不 commit、不复制旧站业务代码。
> 依据：`docs/R3-VISUAL-ROLLBACK-PLAN.md` §1/§2/§4/§5；用户硬决策——旧版 `action=index` 宫格对应新版 `portal/admin-home`，按旧版还原；R3-0 提前到 F1 之后第一批执行。
> 基准：`D:/xiaoke/pages/index.php:951-1188`、`D:/xiaoke/css/admin-ui.css:5-210`、`D:/xiaoke/css/ui-kit.css:5-35,210-362`、`D:/xiaoke/templates/admin_header.php:29-409`。
> 新实现：`assets/portal/css/admin.css`、`plugins/portal/views/_admin_layout.php`、`plugins/portal/views/admin_home.php`、`plugins/portal/controllers/AdminHomeController.php`。

## 0. 执行边界与前提

| 项 | 结论 |
| --- | --- |
| 执行顺序 | **F1 先提交** → R3-0A（全局打底）→ R3-0B（宫格页）→ R3-1~5 逐页。每小批写→验→报。 |
| 改动文件上限 | R3-0 只许改 3 个文件：`assets/portal/css/admin.css`、`plugins/portal/views/_admin_layout.php`、`plugins/portal/views/admin_home.php`。**不改控制器**（`AdminHomeController.php` 的 GROUPS/ADMIN_ONLY/角标计数保持原样）。 |
| 数据口径 | 顶栏数据一律走新框架 `PortalService` / `MessageService` / `PortalPlugin::ACTION_MAP`，**禁止 include 旧模板或调用 `CampusService` / `renderUserAvatar` / `getUnreadMessageCount`**。 |
| 视觉还原方式 | 用旧值改 `admin.css` token；把 `admin_header.php:153-362` 的 `<style>` 与 `admin-ui.css:101-210` 的宫格规则**按数值原样移植**到 `admin.css` 的 `body.admin-backend` 作用域。不在管理链全量加载 `ui-kit.css`/`style.css`（其大量 `!important` 会误伤第三方组件；此为计划 §1.2 允许的 `admin-legacy.css` 等价方案的内联版）。 |
| 口径差异待确认 | ① 上游文档写「宫格 24 项」，现码 `GROUPS` 实为 **30 项（9+9+7+5）**，管理员全开 30、role=2 可见 10；验收按 30 全集 + 角色过滤逐项核。② 用户截图「打卡任务 1条红字」，旧源码基准是 `N待评`（`pages/index.php:1033`），>99 显示 `99+`；按旧源码还原，若坚持「条」字需单独确认文案，**计数口径不变**。 |

## 1. R3-0A 全局打底

### 1.1 `admin.css` token 逐项对照（旧值 → 新目标值）

落点均为 `assets/portal/css/admin.css :root`（:12-44），改后按钮/链接/激活/tag/focus 全线联动。

| 变量 | 现值（绿设计系统） | 目标值（旧版基准） | 来源 |
| --- | --- | --- | --- |
| `--xk-primary` | `#10b981` | `#1e6bff` | ui-kit.css:6 |
| `--xk-primary-hover` | `#059669` | `#4e73df` | ui-kit.css:7 |
| `--xk-primary-active` | `#047857` | `#1554d1` | ui-kit.css:8 |
| `--xk-primary-soft` | `#ecfdf5` | `#eef4ff` | admin-ui.css:11 |
| `--xk-grad`（新增） | 无 | `linear-gradient(90deg,#1e6bff 0%,#6a5cff 52%,#8b5cf6 100%)` | ui-kit.css:9 |
| `--xk-grad-soft`（新增） | 无 | `linear-gradient(135deg,#e8f0ff 0%,#f3eeff 100%)` | ui-kit.css:10 |
| `--xk-grad-hero`（新增） | 无 | `linear-gradient(135deg,#1e6bff 0%,#5b6cff 48%,#8b5cf6 100%)` | ui-kit.css:11 |
| `--xk-bg` | `#f4f6fa` | `#f3f5f9`（管理端） | admin-ui.css:6 |
| `--xk-surface` | `#ffffff` | `#ffffff` | 不变 |
| `--xk-border` | `#e5e9f0` | `rgba(15,23,42,.06)`（卡片描边）/ 控件仍 `#e2e8f0` | ui-kit.css:34 |
| `--xk-border-strong` | `#d4dae3` | `#e2e8f0` | admin-ui.css:75/170 |
| `--xk-text` | `#1e293b` | `#1a1f36` | admin-ui.css:8 |
| `--xk-text-2` / `-3` | `#64748b` / `#94a3b8` | `#8b93a7` / `#9aa3b5` | ui-kit.css:16 / 计划 §1.1 |
| `--xk-success` | `#10b981` | `#1cc88a` | style.css `.btn-success` |
| `--xk-warning` | `#f59e0b` | `#f6c23e`（预警 `#d97706`） | 计划 §1.1 |
| `--xk-danger` | `#ef4444` | `#e74a3b` | 计划 §1.1 |
| `--xk-info` | `#3b82f6` | `#4e73df` | ui-kit.css:7 |
| `--xk-nav-bg/-hover/-text` | `#0f172a`/`#1e293b`/`#cbd5e1` | 删除 + 删除 `.xk-topbar` 深色规则；顶栏改用 `--xk-grad` | 计划 §1.1 |
| `--xk-radius` / `-sm` | `10px` / `6px` | `14px` / `10px`，另加 `--xk-title-radius:10px` | ui-kit.css:17/18/28 |
| `--xk-shadow` | `0 1px 2px …` | `0 4px 16px rgba(26,31,54,.06)` | ui-kit.css:20 |
| `--xk-shadow-pop` | `0 8px 24px …` | `0 18px 48px rgba(11,31,58,.18)` | admin_header.php:267 |
| `--xk-header-h` / `--xk-footer-h`（新增） | 无 / 60px | `56px` / `62px`（底栏高由 `footer-nav.css` 实际决定） | ui-kit.css:22/23 |
| 字体栈 | `-apple-system, "Segoe UI", "Microsoft YaHei", sans-serif` | `"Microsoft YaHei", sans-serif` | pages/index.php:113 |
| `.xk-page-head h1` | `20px` | `17px`（`--xk-title-font`）；图标 18px | ui-kit.css:29/30 |

**硬编码清理（token 改完仍残留的绿/靛紫，逐行替换）**

| 位置 | 现值 | 目标值 |
| --- | --- | --- |
| admin.css:232 focus ring | `rgba(16,185,129,.15)` | `rgba(30,107,255,.12)` |
| admin.css:267-268 `.xk-tag` | `#eef2ff` / `#4338ca` | `#eef4ff` / `#1e6bff`（橙/灰/黄态按计划 §1.3 另配） |
| admin.css:251 `th` 背景 | `#f8fafc` | 透明（旧版表头不以统一浅底覆盖） |
| admin.css:60-91 `.xk-topbar*` | 深色身份条 | 整段替换为 §1.2 旧顶栏样式（选择器带 `body.admin-backend` 限定） |
| admin.css:94-108 `.xk-footer-nav` | `height:60px` | 与 `footer-nav.css` 的 `--xk-footer-h:62px` 对齐；保留 `footer-nav.css` 后加载，激活色蓝不改 |
| admin.css:163-170 `.xk-card` | `16px/16px` padding | 标题卡 `14px 16px`、`margin:15px`（`ui-kit.css:47-65`） |
| admin.css:198-216 按钮 | 绿实心 / 6px | 实心 `#4e73df`、`hover #3a5fc8`、页头按钮圆角 20px/普通 8px；新增按钮 36–40px 绿色渐变 |
| admin.css:412-422 `.xk-link-btn` | 文字链接 | 详情 `#0f766e` 实心、编辑/提醒/更多描边按钮（计划 §1.3） |

### 1.2 `_admin_layout.php` 顶栏改造点

| 函数/行 | 现状 | 改造目标 |
| --- | --- | --- |
| `admin_layout_css()` :11-14 | 只输出 `admin.css?v=20261207c` | 版本号递增（如 `v=20261208r3`）；**不在此函数加载 `ui-kit.css`/`style.css`**，旧顶栏与宫格规则已在 admin.css 内 |
| `admin_layout_topbar()` :36-46 | `<header class="xk-topbar">` 44px 深色，仅「销」+用户名 | 改渲染 `admin_header.php:29-152` 结构：`<div class="header admin-header student-header">` → 左 `logo-box` 36px 圆形头像 + `school-title-row` 机构名/校区名（可点击切换）→ 右 `header-right` 铃铛 + 设置下拉；JS 同步移植 `admin_header.php:363-409` |
| `admin_layout_header()` :125-132 | `<title>{title} · 销课云 v2</title>`、`<body>` 无 class | `<title>{title} - {PortalService::siteName()}</title>`；`<body class="admin-backend">`；样式顺序保持 `admin.css` → `fontawesome` → `footer-nav.css` → **F1 的 `$extraCss` 仍在最后**（不覆盖） |
| `admin_layout_nav()` :103-114 | 简版页注入链接 | 也需输出 `body.admin-backend` 等效作用域（简版页 body 已生成时用 `document.body.classList.add('admin-backend')` 内联脚本或让 page 模板加 class），否则简版页宫格/标题卡规则不生效 |
| `admin_layout_footer_nav()` :49-76 | 5 槽蓝色（E0-b） | **完全不动**：菜单数、class、红点、`footer-nav.css` 引用全部保留 |

顶栏数据映射（新框架内取数，零业务改动）：

| 旧来源 | 新来源 | 渲染位置 |
| --- | --- | --- |
| `renderUserAvatar($user,36)` | `PortalService::siteLogo()` 有值则 `<img>`，否则 `admin_layout_user()` 首字 | `.logo.user-identity-avatar` |
| `CampusService::getLoginCampusDisplay()/getSwitchableCampuses()` | `PortalService::campusDisplay()`（`PortalService.php:151-177`，返回 `id/name/is_head`；无 `can_switch`） | `.school-name` / `.campus-name-text`；下拉仅当 `campusDisplay()['id']>0` 时渲染「全部校区 + 当前校区 + 校区管理」，经 `ACTION_MAP['campus_switch'|'campus_list']` |
| `SITE_NAME_DB` 机构名 | `PortalService::siteName()` | 文档 title + `.school-name` 标题 |
| `getUnreadMessageCount()` | `PortalService::unreadMessageCount()`（:99-109） | `.msg-badge.active` 与「消息中心（N）」 |
| 最近 5 条消息 | `MessageService::list($uid,0,1,5)` 或 `Db::select(... LIMIT 5)`（白名单 `ACTION_MAP` 取 `message_detail/{id}`） | `.msg-popup-body` |
| 管理设置等 5 项 | `PortalPlugin::menuUrl()` 映射 `index/message_list/user_center/profile/logout` | `.admin-user-popup` |

### 1.3 风险与兼容

| 风险 | 缓解 |
| --- | --- |
| `ui-kit.css` 大量 `!important`（:213/:230）与新 token 同名冲突 | 管理链**不加载** ui-kit.css/style.css，只把所需数值移植到 `admin.css`；token 本身已是蓝色，双保险 |
| `footer-nav.css` 两端共用、E0-b 刚改蓝 | **R3 不回退该文件**；只确认 `admin_layout` 继续加载它且顺序在 admin.css 之后；`portal/_layout.php:64-69` 不动 |
| 学员端简版 6 页 / 登录页 | 属 E0 与学员链，`_layout.php`、`auth/views/login.php` 全不碰 |
| 第三方样式（KindEditor、海报、fontawesome、上传预览 z-index） | 新增顶栏/宫格规则一律限定 `body.admin-backend` 或 `.xk-*` 作用域，不写裸 `button/a/input` 全局覆盖 |
| `ui_sample_test.php:162` 断言「无头部导航链接」 | 顶栏恢复后旧 header 仍**无导航链接**（只有消息/设置图标），断言保留；需新增的是「有 header/机构名/铃铛/设置」正断言（见 §3.4），避免 22 例假 FAIL |
| R3-1~5 衔接 | R3-0 只做 token + 顶栏 + 宫格；各页标题（§1.4）、按钮形态、分页、字段差异留给 R3-1~5 逐页处理，届时直接复用新 token，不再改 `:root` |
| 顶栏 JS 冒泡 | `toggleMsgPopup`/`closeMsgPopup`/`toggleCampusMenu` 与下拉 `document.click` 监听需成对移植，避免点击铃铛与设置互相打架 |

## 2. R3-0B 宫格页专项（`admin_home.php`）

### 2.1 视图结构对照（`pages/index.php` → `admin_home.php`）

| 部位 | 旧版（基准） | 新版现状 | 改造目标 |
| --- | --- | --- | --- |
| 外层容器 | `<div class="admin-section">` margin 12px | 无包裹，每张卡独立 | 加 `<div class="admin-section">` 包住 4 张卡 |
| 卡片 | `.admin-card`：14px 圆角、`1px rgba(15,23,42,.06)`、`0 4px 16px rgba(26,31,54,.06)`、margin-bottom 12px（admin-ui.css:106-113） | `.xk-admin-card`：10px 圆角、`#e5e7eb`、padding 12/14、margin-bottom 14px（:14） | 换回旧 class 与旧数值 |
| 卡头 | `.admin-card-header {blue|green|purple|red}`：14px/700、`::before` 4×14px 圆角 2px 竖条，颜色 `#4e73df/#1cc88a/#8b5cf6/#f97316`；图标 `i` 14px `--xk-muted`（admin-ui.css:115-150） | `<h3>` 15px，`::before` 同尺寸但固定 `#4e73df`，绿/紫/红 tone 仅换竖条色（`admin_home.php:15-18`）；卡头无 icon | 卡头补 `<i class="fa-solid …">`（标题前，灰 14px），改用 `.admin-card-header <tone>`，竖条色按卡映射；**去掉 view 内联 tone 配色** |
| 网格 | `.admin-actions`：4 列 `1fr`、gap 10px、padding `4px 12px 14px`；≤360px 3 列（admin-ui.css:152-163） | `.xk-admin-grid`：4 列、gap 10px、≤720px 3 列（:12-13） | 改 4 列 / gap 10 / 内部 padding；断点改 360px |
| 卡片项 | `.admin-action-item`：flex 列居中、padding `10px 4px 12px`、bg `#f8fafc`、border `#e2e8f0`、12px 圆角；hover/active `#eef4ff`+`#c7d2fe`（admin-ui.css:165-183） | `.xk-admin-item`：gap 6px、padding 10/4、12px 圆角、hover `#eef2ff`（:19-20） | 对齐 padding/hover/active，颜色 token 化 |
| 图标 | `.admin-action-item i`：38×38 **圆形**、bg `--xk-primary-soft`(#eef4ff)、**蓝色 `#1e6bff`**、16px、mb 6px、`0 4px 10px rgba(30,107,255,.12)`（admin-ui.css:185-197） | 38×38、**圆角 10px 方形**、bg `#eef2ff`、色 `#4e73df`、17px、无投影（:21） | 改 `border-radius:50%`、色蓝、16px、加投影（旧基准） |
| 文字 | `span` 11px `#334155` line-height 1.25（admin-ui.css:199-203） | `font-size:13px`、色 `#1f2937` | 改 11px / `#334155` |
| 副文案 | 灰色 10px `#64748b`、margin-top 2px（pages/index.php:986） | `<small>` 10px `#64748b` | 一致，保留 `sub` 字段 |
| 角标 | 红字 `#e74a3b` 10px、margin-top 2px；打卡任务可点 `role=link data-goto`（pages/index.php:1009/1033-1041/1054/1178） | 仅「提现审核 (N)」拼进 label（Controller:101-108），其他角标缺失 | 视图保留红字样式与 `data-goto` 支持；**新增角标数据属 E1 功能缺口，不在 R3-0 视觉批次内做计数** |

### 2.2 图标 class / 顺序逐项对照（旧 `fa-solid` → 新 `GROUPS`）

卡序固定：**基础功能（blue）→ 辅助教学（green）→ 学校风采（purple）→ 运营推广（red）**，与 `AdminHomeController.php:36-79` 一致，勿重排。

| 卡（tone/卡头图标） | # | 旧 action / 图标 / 文案（pages/index.php） | 新 `GROUPS` 图标 / 文案 | ADMIN_ONLY |
| --- | --- | --- | --- | --- |
| 基础功能（blue / `fa-cog`） | 1 | student_list `fa-users` 学生列表 | 同 | 否 |
| | 2 | student_wx_guests `fa-user-clock` 微信访客 | 同 | 是 |
| | 3 | student_wx_bind `fa-weixin` 微信绑定 | 同（`fa-brands`→`fa-solid` 归一） | 是 |
| | 4 | course_list `fa-book` 课程管理 | 同 | 否 |
| | 5 | class_time_list `fa-clock` 上课时间 + 副「可选时段管理」 | 同 | 否 |
| | 6 | course_record_add `fa-edit` 消课录入 | 同 | 否 |
| | 7 | course_recharge `fa-coins` 学生充值 | 同 | 否 |
| | 8 | message_list `fa-envelope` 消息中心（N待确认 红字） | 同 | 否 |
| | 9 | course_record `fa-chart-bar` 消课记录 | 同 | 否 |
| 辅助教学（green / `fa-chalkboard-teacher`） | 10 | checkin_task_list `fa-calendar-check` 打卡任务（N待评 红字，可点） | 同（角标数据待补） | 否 |
| | 11 | mc_list `fa-clipboard-list` 打卡辅助 | 同 | 否 |
| | 12 | homework_manage `fa-tasks` 作业管理（N待批 红字） | 同（角标数据待补） | 否 |
| | 13 | copybook_list `fa-pen-fancy` 字帖生成 | 同 | 是 |
| | 14 | points_list `fa-star` 积分管理 | 同 | 是 |
| | 15 | point_product_list `fa-gift` 商品管理 | 同 | 是 |
| | 16 | teacher_list `fa-user-tie` 老师管理 | 同 | 是 |
| | 17 | income_stats `fa-chart-line` 收入统计 | 同 | 是 |
| | 18 | hour_backup `fa-database` 课时备份 | 同 | 是 |
| 学校风采（purple / `fa-school`） | 19 | banner_list `fa-images` 轮播图 | 同 | 是 |
| | 20 | news_list `fa-newspaper` 新闻管理 | 同 | 是 |
| | 21 | public_video_list `fa-video` 公开课程 | 同 | 是 |
| | 22 | page_content_manage `fa-file-lines` 单页管理 | 同 | 是 |
| | 23 | menu_list `fa-list` 菜单管理 | 同 | 是 |
| | 24 | system_settings `fa-gear` 系统设置 | 同 | 是 |
| | 25 | campus_list `fa-location-dot` 校区管理（tablesReady 双包裹） | 同 | 是 |
| 运营推广（red / `fa-bullhorn`） | 26 | notice_list `fa-bell` 班级通知 | 同 | 是 |
| | 27 | promoter_list `fa-user-plus` 推广人管理 | 同 | 是 |
| | 28 | commission_settings `fa-money-bill` 佣金设置 | 同 | 是 |
| | 29 | commission_withdraw_review `fa-clipboard-check` 提现审核 (N) | 同（Controller 已拼 N） | 是 |
| | 30 | campus_poster `fa-scroll` 招生海报 | 同 | 是 |

> 全部 30 项图标 class 与新 `GROUPS` 逐项一致（仅 `fa-weixin` 旧为 `fa-brands`，新统一 `fa-solid` 可接受）。卡片顺序与角色过滤已经在控制器实现，**视图只改视觉，不动 `$groups` 的 foreach 顺序与过滤**。

### 2.3 `admin_home.php` 视图改造清单（可直接执行）

1. 删除 `:11-23` 整段内联 `<style>`；所有宫格样式由 `admin.css` 的 `body.admin-backend` 区块承载（与 R3-0A 同文件一次改完）。
2. `:9` `admin_layout_header('管理后台','教务')` 保留；标题由布局统一改旧格式（R3-0A），视图不传第 5 个 `$extraCss` 参数，避开 F1 新增形参。
3. `:25` 前加 `<div class="admin-section">`，`:39` 后闭合。
4. `:26-28` tone 映射改为卡头 class + 卡头图标：`''→blue/fa-cog`、`green→fa-chalkboard-teacher`、`purple→fa-school`、`red→fa-bullhorn`；输出 `<div class="admin-card-header {tone}"><i class="fa-solid {icon}"></i><?= e($name) ?></div>`。
5. `:29` `<div class="xk-admin-grid">` → `<div class="admin-actions">`。
6. `:31` `<a class="xk-admin-item">` → `<a class="admin-action-item">`；`href` 仍用 `e($item['href'])`，禁止重算路由。
7. `:32` `<i class="fa-solid {icon}">` 保留（新 GROUPS 已归一为 `fa-solid`）；标题 `:33` 改 `<span>` 11px 样式由 CSS 承担。
8. `:34` `<small>` 副文案保留；若控制器后续透传 `badge`，视图追加 `<span class="admin-action-badge" role="link" tabindex="0" data-goto="…">` 红字分支（样式预置，数据缺失时不渲染）。
9. `:40` `admin_layout_footer()` 不动，底栏仍 5 项。
10. 视觉值全部落 `admin.css`：`.admin-section{margin:12px}`、`.admin-card{…}`、`.admin-card-header{…}`、4 色 `::before`、`.admin-actions{4列/gap10}`、`@media(max-width:360px){3列}`、`.admin-action-item i{38px圆形/蓝/16px}`、`.admin-action-item span{11px/#334155}`、`.admin-action-badge{10px/#e74a3b/margin-top:2px}`。

## 3. 验收口径（供 qa 写探针）

### 3.1 R3-0A 锚点（18 项）

A1 任一管理页 GET 200；A2 `<body class="admin-backend">` 恰好一次；A3 `<title>` 为「页名 - {siteName}」，无「· 销课云 v2」；A4 顶栏容器 class 含 `header admin-header student-header`；A5 顶栏 computed `background-image` 含 90deg 蓝紫渐变三段；A6 顶栏 `min-height:56px` 且 `box-shadow` 含 `rgba(30,107,255,.28)`；A7 左区 36px 圆形头像 + 机构名 + 校区名文本非空；A8 可切校区时下拉含「全部校区/校区列表/校区管理」且链接经 ACTION_MAP；A9 铃铛 `.admin-msg-btn` 存在、未读>0 时 `.msg-badge.active`、弹窗最多 5 条 + 「查看全部」；A10 设置 `.admin-menu-btn` 展开后 5 项（管理设置/消息中心/个人中心/修改密码/退出）；A11 `--xk-primary=rgb(30,107,255)`；A12 `--xk-bg=rgb(243,245,249)`、`--xk-radius=14px`、`--xk-shadow=0 4px 16px…`；A13 focus ring `rgba(30,107,255,.12)`；A14 success/warning/danger/info 四色为新值；A15 页面无绿色 token 残留（`#10b981/#059669/#ecfdf5`）；A16 底栏恰好 5 项且激活色 `rgb(30,107,255)`；A17 无 `.xk-nav-link`、无 `.xk-topbar`；A18 `ui_sample_test.php` 22/22 且无双页头。

### 3.2 R3-0B 锚点（16 项）

B1 4 张卡顺序为四大组；B2 卡头 tone class `blue/green/purple/red` 与卡头图标 `fa-cog/fa-chalkboard-teacher/fa-school/fa-bullhorn`；B3 卡头 `::before` 4×14px 圆角 2px、颜色 `#4e73df/#1cc88a/#8b5cf6/#f97316`；B4 卡头 14px/700、图标 14px 灰色；B5 `.admin-actions` 4 列 gap 10px padding `4px 12px 14px`；B6 ≤360px 断点 3 列；B7 卡片 14px 圆角 + `rgba(15,23,42,.06)` 描边 + `0 4px 16px` 阴影；B8 项 bg `#f8fafc`、border `#e2e8f0`、radius 12px、padding `10px 4px 12px`；B9 项图标 38×38 圆形、bg `#eef4ff`、色 `#1e6bff`、16px、mb 6px、蓝色投影；B10 项文字 11px `#334155`；B11 副文案 10px `#64748b`；B12 角标红字 `#e74a3b` 10px、margin-top 2px；B13 `.admin-action-badge[data-goto]` 可点击直达 `checkin/detail/{id}?filter=review`（有数据时）；B14 管理员全开 30 项、role=2 可见 10 项，图标/文案与 §2.2 表逐行一致；B15 `admin_home.php` 无内联 `<style>`、无 `#2563eb/#10b981/#ecfdf5` 硬编码；B16 提现审核 `(N)` 与 `WithdrawService::pendingReviewCount()` 一致。

### 3.3 功能零改动校验点（8 项）

F1 30 项 `href` 全部等于 `PortalPlugin::menuUrl('index.php?action='.$action)`；F2 `ADMIN_ONLY` 20 项对 role=2 隐藏、role=3 可见；F3 `campus_list` 在 `TenantResolver::tablesReady()===false` 时隐藏；F4 `ACTION_FEATURES`/`FeatureGate` 过滤结果不变；F5 角标计数口径不变（提现审核 N；打卡/作业/消息待确认若有数据只按旧口径显示 `99+` 上限）；F6 底栏 5 项与红点不变；F7 `git diff` 仅含 CSS/模板 markup，无控制器/业务 JS/路由/CSRF/SQL 改动；F8 专项 + 全量 10 套件 162/162 全绿、无 `[skip]`。

**合计锚点 18 + 16 + 8 = 42 项。**

### 3.4 `ui_sample_test.php` 断言更新清单（QA 执行）

- 保留 `:162` `assert_false_ui(str_contains($html,'class="xk-nav-link"'))`——旧顶栏本就无导航链接。
- 新增正断言：`str_contains($html,'class="header admin-header')`、`str_contains($html,'class="school-name')`、`str_contains($html,'fa-bell')`、`str_contains($html,'fa-sliders')`。
- `:158/:213/:222/:232` 的 `xk-page-head` 唯一性断言保留；R3-0 不改页头数量。
- E0 的 6 页断言不动。

## 4. 与 F1 未提交改动的关系（当前 `git diff` 实测）

F1 工作区实际改动：`plugins/portal/views/_admin_layout.php`（docblock :120、函数签名 :122 新增第 5 参 `string $extraCss = ''`、:131 新增 `<link>`）、`plugins/homework/{HomeworkPlugin.php,HomeworkController.php,views/mine.php,views/submit.php}`、新文件 `assets/portal/css/pages/homework_submit.css`、`docs/E1-FUNCTION-GAPS.md`。**未改 `admin.css` / `admin_home.php`**（任务描述中的「首页 CSS」若指 `homework_submit.css`，R3-0 不碰；执行前以 `git diff` 复核）。

R3-0 必须避开的 F1 行（提交后仍在 HEAD，勿覆盖）：

| 行 | F1 内容 | R3-0 写法 |
| --- | --- | --- |
| `_admin_layout.php:120` | 新增 `@param string $extraCss` 注释 | 保留，可在其下追加 R3-0 注释，不删原行 |
| `_admin_layout.php:122` | 5 参函数签名 | **原样保留**，不回退成 4 参 |
| `_admin_layout.php:131` | `$extraCss` 的 `<link>` 输出 | 原样保留，且必须仍在所有样式之后（页面专属样式优先） |
| `_admin_layout.php:125-132` | doctype/head/body 拼接 | 只在 `:127` 改 `<title>`、`:132` 给 `<body>` 加 `class="admin-backend"`；不整段重写 echo 串 |
| homework 域 5 文件 + `homework_submit.css` | F1 功能改动 | R3-0 一行不碰；R3-4 处理 homework 视图时再读 F1 基线 |

执行前检查：`git diff --check` 无冲突；F1 提交后再开 R3-0 分支/批次；若 R3-0 先落地，需用 `git stash` 之外的方式隔离（**不 stash、不改他人文件**），仅记录差异。

## 5. 交付与回退

- 交付：三个文件的 diff + 42 项锚点探针结果 + 与旧站同 action 截图对照（顶栏、宫格四卡、底栏）。
- 回退：R3-0A/B 各自独立可回退；A 只回 `admin.css`/`_admin_layout.php`，B 只回 `admin_home.php`；互不依赖（B 在 A 后做，但 A 回退时 B 的内联样式需临时恢复）。
- 纪律：`D:/xiaoke` 只读；不复制旧站业务代码；不改现有台账；不 commit。
