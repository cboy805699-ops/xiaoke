# 管理端 UI 设计系统（旧版 → 新版）

> 目标：**功能实现不变，视觉体系统一**。旧站 `D:/xiaoke/pages/*.php` 是功能基线；新版只重构视觉与信息层级，不改业务规则、SQL 口径与权限守卫。
> 样式入口：`assets/portal/css/admin.css`；布局入口：`plugins/portal/views/_admin_layout.php`。

## 1. 设计原则

1. **功能等价优先**：任何视觉改动不得删字段、删入口、改状态机；发现旧版信息在新版缺失，补回而不是简化。
2. **单一色源**：颜色只从 `:root` token 取，禁止在业务视图里散写色值；换肤只改 token。
3. **兼容存量**：历史视图用到的 `.panel/.flash/.tag/.row/.grid/.stat/.bar/.empty/.pager/.muted/.num` 全部保留同名规则，旧页零改动即可换肤。
4. **新组件加前缀**：新版组件统一 `.xk-`，避免与业务 class 冲突。
5. **服务端守卫不因视觉调整而放宽**：管理员专属操作仍由路由 `adminOnly` + CSRF 双守卫。

## 2. 设计 Token

| 类别 | 变量 | 取值 | 用途 |
| --- | --- | --- | --- |
| 品牌 | `--xk-primary` / `-hover` / `-active` / `-soft` | `#10b981` / `#059669` / `#047857` / `#ecfdf5` | 主按钮、激活态、新生标记 |
| 中性 | `--xk-bg` / `-surface` / `-border` / `-border-strong` | `#f4f6fa` / `#fff` / `#e5e9f0` / `#d4dae3` | 页面底、卡片、描边 |
| 文字 | `--xk-text` / `-2` / `-3` | `#1e293b` / `#64748b` / `#94a3b8` | 主文 / 辅文 / 弱文 |
| 语义 | `--xk-success` / `-warning` / `-danger` / `-info` | `#10b981` / `#f59e0b` / `#ef4444` / `#3b82f6` | 成功、预警、危险、链接 |
| 导航 | `--xk-nav-bg` / `-hover` / `-text` | `#0f172a` / `#1e293b` / `#cbd5e1` | 顶部身份条（无导航链接） |
| 几何 | `--xk-radius` / `-sm` / `--xk-shadow` / `-pop` | `10px` / `6px` / 微阴影 / 弹出阴影 | 圆角与层级 |

字体：`-apple-system, "Segoe UI", "Microsoft YaHei", sans-serif`，14px / 1.6，开启抗锯齿。

## 3. 组件规范

| 组件 | class | 规则 |
| --- | --- | --- |
| 顶部身份条 | `.xk-topbar` | 深底、品牌 + 当前用户；**不放任何导航链接**，对齐旧 `admin_header` |
| 底部导航 | `.xk-footer-nav` / `.xk-footer-item`，兼容别名 `.footer-nav` / `.footer-item` | 两端共用 `assets/portal/css/footer-nav.css`：固定底部 60px、**等宽均分 5 项**、20px 图标 + 11px 文案、激活态绿、消息未读红点。管理端菜单来自 `menus.role_type=2`（与旧 `admin_footer.php` 同源），学员端来自 `menus.role_type=1`（与旧 `student_footer.php` 同源）；`fitFooterSlots()` 固定 5 槽：租户菜单优先、不足用标准项补齐、超出截断、重名/重链去重，任何租户下都恰好 5 格；仅菜单数据不同，视觉完全一致 |
| 页头 | `.xk-page-head` | 标题 + 状态标签 + 右侧操作区 `.xk-page-actions`；**每页只渲染一次** |
| 卡片 | `.xk-card` / `.xk-card-flush` / `.xk-card-head` | 白底 1px 描边 + 微阴影；表格类页面用 flush 去内边距 |
| 按钮 | `.xk-btn` / `-primary` / `-danger` / `-ghost` / `-sm` | 主操作唯一绿色；危险操作红色；小按钮用于行内 |
| 表单 | `.xk-form-row` / `.xk-input` / `.xk-select` | 横排可换行；focus 用 3px 绿色 ring |
| 表格 | `.xk-table` | 表头浅底、行 hover、末行无下边框 |
| 标签 | `.xk-tag` / `-success` / `-danger` / `-warning` / `-muted` | 胶囊形，语义色低饱和背景 |
| 提示 | `.xk-flash.success` / `.error` | 与旧 `setFlashMessage` 同 session 键 |
| 列表行 | `.xk-list-row` / `.xk-avatar` / `.xk-list-main` / `.xk-list-sub` / `.xk-list-side` / `.xk-list-actions` | 卡片式行；主信息、副信息、数值、操作四段式 |
| 下拉 | `.xk-dd` / `.xk-dd-menu` / `.is-open` | 点击外部自动收起，无需额外 JS 库 |
| 空态 / 分页 | `.xk-empty` / `.xk-pager` | 空态居中弱色；分页按钮化 |
| 学员积分页 | `.pts-page` / `.pts-hero` / `.pts-card` / `.pts-summary` / `.pts-record` | `assets/portal/css/points-pages.css` 复用 ui-kit token：渐变余额卡、双列商品卡、流水行；底栏走统一 5 槽 |
| 学员推广页 | `.rf-page` / `.rf-hero` / `.rf-card` / `.rf-row` / `.rf-withdraw` | `assets/portal/css/referral-pages.css` 复用 ui-kit token：收益卡、推荐码卡、五列记录行、提现表单/记录 |

响应式：`max-width:720px` 时列表行换行、操作区占满一行；内容区预留 84px 底部空间避免被底栏遮挡；打印时隐藏身份条、底栏与 `.no-print`。

## 4. 布局接入方式

- 新页面：`require_once _admin_layout.php` → `admin_layout_header($title, $group, $backUrl, false)` 自行渲染带操作的页头 → `admin_layout_flash(...)` → 内容 → `admin_layout_footer()`。
- 历史页面：`admin_layout_header($title, $group)` 保持第 4 参数默认 `true`，布局继续输出旧式标题；`admin_layout_nav()` 在 body 内注入样式、身份条与底栏。
- 底栏只在 `admin_layout_nav()`（旧简版页）或 `admin_layout_footer()`（新页）之一渲染；现有视图不会同时调用两者。
- 学员端简版页（我的作业 / 作业提交 / 我的打卡 / 打卡任务 / 打卡表单 / 编辑打卡记录）调用 `admin_layout_nav($group, true)`，渲染 `menus.role_type=1` 的学员菜单，与管理端底栏共用同一套 class 与样式。
- 学员端积分页（积分商城 / 我的积分）通过 `require ../../portal/views/_layout.php` → `portal_layout_header($title, 'page-points', points-pages.css)` → `portal_layout_footer('points_shop' | 'points_record')` 接入门户布局；管理端积分页（列表 / 明细 / 商品 / 商品表单）走 `admin_layout_header()` / `admin_layout_footer()`，不再输出裸表格。
- 图标字体：`admin_layout_icon_css()` 在两个入口都加载（管理宫格与新版列表均使用 `fa-solid`）。

## 5. 样板页：学员列表

`plugins/student/views/list.php` 为第一个按本系统重写的页面，功能对齐旧 `student_list.php`：

- 排序（入学 / 课时↑ / 课时↓）、搜索（姓名/手机/用户名）、分页，参数跨页保持；
- 管理员：新增学员、会员管理下拉（微信访客 / 绑定审核 / 回收站）、批量软删、赠课/退费/删除更多菜单；
- 老师：仅见自己关联学员，操作收敛为「详情」；
- `wx_` 微信访客不混入正式学员列表；用户名保留在副行（登录账号核对不丢）；
- 新生标（7 天内且未查看）、禁用标、课时预警（≤10 黄、≤3 红）、提醒入口。

新增路由：`POST /student/batch-delete`（`adminOnly` + CSRF），软删写 `status=-1` 与 `deleted_at`。

## 6. 验收门禁

- 专项用例 `tests/ui_sample_test.php`：22 例，覆盖页头唯一、图标库、用户名、排序回显、访客过滤、老师视角、批量软删与 403 守卫，课程/老师/系统设置三页旧版字段与入口保留，以及**两端底栏共用样式/结构、学员端不误显管理菜单、菜单不足的租户自动补齐到 5 项**；并断言**无头部导航链接**、底栏恰好 5 项且含旧版菜单名。第三批新增积分域 5 例：学员端商城/我的积分接入 `portal_layout` 与 `points-pages.css`，管理端积分列表/商品管理接入 `admin_layout` 设计系统，保留余额、流水、兑换与管理入口。第四批新增推广学员端 3 例：分销中心、奖励明细/推荐记录、提现申请/记录统一接入门户布局与 `referral-pages.css`。第五批新增推广管理端 2 例：推广明细/佣金设置/提现审核/推广人管理/详情/表单接入 `admin_layout`，保留审核与核销操作。
- 全量回归：10 套件 **162 用例**（原 140 + 新增 22）；任一 FAIL 或 `[skip]` 均不算通过。
- 服务器探测统一走 `MiniT\http_ready()`（3 次 × 5 秒，仅 2xx/3xx），避免繁忙时静默跳过 HTTP 段造成假绿。

## 7. 铺开顺序

1. 管理端高频：课程管理、消课记录、老师管理、系统设置；
2. 学员端高频：我的课程、消息、作业、个人中心；
3. 长尾：内容运营、报表、平台后台。

每批遵循「写 → 验 → 报」：单次只改一页或一组同类页，跑对应套件 + 全量门禁，再提交。
