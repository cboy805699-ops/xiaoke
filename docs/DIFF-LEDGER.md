# DIFF-LEDGER — 旧站（D:/xiaoke）vs 新框架（D:/xiaoke1）快照对比工单台账

> 维护人：diff-scout（快照对比官）。产出日期：2026-12-09。
> 基线：旧站 `D:/xiaoke`（**只读**，租户 u13785082027=字慧硬笔书法，plan=旗舰版，功能全开）；新框架 `D:/xiaoke1`（本地 8910）。
> 方法：①路由层——旧 `index.php:99-236` 路由表 + 特殊分发 vs 新 17 插件全部 `$router->get/post` 注册 + `PortalPlugin::ACTION_MAP/ACTION_FEATURES`；②页面行为层——临时账号（ui_diff_admin role=3 / ui_diff_stu role=1，md5，用后已删）对两端同 action 页面做 **GET-only 快照**（旧站 76 个管理页 + 17 个学员页；新站对应路由 74 + 18），提取 title/css/form/inputs/buttons/表头/链接逐项比对；③CSS 层——两端页面 CSS 清单与逐页 `<link>` 加载比对。
> 快照与提取产物：`WorkBuddy/2026-12-07-10-26-10/snap/{old,new,meta}/`（`summary1.txt` 为管理页摘要）。
> **在途不去重项**（已核对，不重复立单）：R3-0（8d050c9 token/顶栏/宫格）、R3-1（ba6e112 学生/老师/设置/积分/推广/字帖分页）、F3（ee1013e 学员顶栏）、F1/E1（b5e25b6 作业提交直传链路）；工作区未提交的 R3-2~R3-5 视图改造（booking/checkin/copybook/course form·recharge·records/homework manage·review/mc/points manage/portal-content/promoter 系/student form/system settings/_admin_layout/_layout/login）。
> 判定口径：**缺失**＝新版没有；**简化**＝入口在但口径/文案/字段缩水；**增量**＝新版多出（默认保留，仅备案）；**等价**＝无差异。

## 统计

| 类别 | P1 | P2 | P3 | 合计 |
| --- | --- | --- | --- | --- |
| 功能（→pm） | 4 | 4 | 4 | 12 |
| 界面/CSS（→ui） | 0 | 5 | 2 | 7 |
| 合计 | 4 | 9 | 6 | 19 |

覆盖：旧租户端 index.php 路由表 128 个 action 全部过账（其中 GET 快照 93 个；其余为 POST/AJAX/写类 action 按旧代码核对）；新框架 17 插件路由全量对照；两端各 90+ 页快照。

---

## A. 功能差异（指派 pm）

### DF-001｜course/list 页「添加/编辑/删除」仍指旧站 legacy URL｜P1｜open
- 页面：`course_list` ↔ `course/list`
- 旧版行为：按钮/行内图标指 `course_edit`、`course_delete`（本站内渲染）。
- 新版行为：新页面三类链接仍输出 `/index.php?...action=course_edit[&id=N]`、`course_delete&id=N`（快照 `snap/new/course/list.html:88,126,151` 可证），因为 `course_edit/course_delete` 未登记 `PortalPlugin::ACTION_MAP`（`plugins/portal/PortalPlugin.php:25-150`，仅 ACTION_FEATURES:231-234 有守卫码）。
- 证据：新路由其实已存在——`plugins/course/CoursePlugin.php:24-30`（`/create`、`/edit/{id}`、`/delete/{id}`）。
- 修复建议：在 ACTION_MAP 补 `'course_edit' => 'course/create'`（旧无 id 创建语义）+ 覆盖式处理编辑：因 map 值不支持双路径，建议把旧链接生成处改为 `TenantResolver::url('course/edit/'.$id)` / `url('course/create')`（`plugins/course/views/list.php`），并登记 `course_edit/course_delete` 以免 menuUrl 回退旧站。删除按钮注意旧版为 GET 确认页、新版 `CourseController::delete`，保持新守卫。
- **pm 裁定（2026-12-09）**：核实属实（快照 legacy URL 与 ACTION_MAP 缺失均复核成立），但**修复定位修正**：`/course/list` 实际由 `CoursePortalController::courseList` 渲染 `plugins/course/views/student_course_list.php`（:31,105,108-109,170-171 经 `menuUrl` 回退，控制器 :300 `$this->legacy('course_edit')`），ledger 所指 `plugins/course/views/list.php` 由 `CourseController::index` 于 `/course/` 渲染、已是新路由，非本单病灶。定性：真缺口（补）。批次：B（页面入口补回批）——`student_course_list.php` 三处链接改直连 `TenantResolver::url('course/edit/'.$id)`/`course/delete/'.$id`/`course/create` + 批次 A 补登 `course_edit/course_delete` 兜底；注意 `student_course_list.php` 属在途 R3-2 未提交文件，须与该批串行。状态：assigned(pm)。

### DF-002｜ACTION_MAP 登记缺口总单（路由已存在但映射缺失）｜P1｜open
- 新框架已有对应路由、但未登记 ACTION_MAP 的旧 action（全部经 `PortalPlugin::menuUrl()` 回退旧站 URL，`PortalPlugin.php:372-375`）：`student_restore`、`student_destroy`、`course_edit`、`course_delete`、`referral_list`（`ReferralPlugin.php:51`）、`commission_list`（:52 `/commissions`）、`commission_withdraw`（:53）、`commission_withdraw_list`（:55）、`promotion_details`（:68 `/details`）、`promoter_home/referrals/commissions/logout`（:73-76）、`upload_settings`（见 DF-006）、`mc_ajax`（`McPlugin /ajax`，POST+CSRF，与旧 `mc_view.php:192` POST 一致，登记时注意方法）、`register`（平台域，登录页已直链 `/v2.php?_r=platform/site/register`，可择机登记）。
- 影响：迁移期点击这些入口会整页跳回旧站（顶栏/底栏风格突变，即用户感知的“差异太大”）；切流后旧站下线即断链。
- 修复建议：逐个登记（`student_restore/destroy` 旧版为 GET、新版为 POST+CSRF（`StudentPlugin.php:41-42`），登记映射的同时确认没有旧 GET 直链依赖）；promoter 四项映射到 `referral/promoter/*`。
- **pm 裁定（2026-12-09）**：逐项核实全部属实（新路由均在：StudentPlugin.php:41-42、ReferralPlugin.php:51-55,68,73-76、McPlugin.php:36、PlatformPlugin.php:78-79；旧路由 index.php:113-114,125,128,156-159,207,212-216,154,162）。两点修正：①旧登出 action 实名 `promoter_logout`（index.php:216），登记用旧名映射 `referral/promoter/logout`；②live 回退依赖仅 2 处（`UserCenterController.php:225` commissionUrl、`CoursePortalController.php:300` course_edit，经 grep 全量 `legacy(` 确认），其余为 menuUrl 兜底；`mc_ajax` 新视图已直连新端点（McController:99）、`student_restore/destroy` 新 trash 已直连 POST 表单（trash.php:42,46），登记仅防兜底。定性：真缺口（补），分层处置。批次：A（ACTION_MAP 补登微批，单文件 PortalPlugin.php，与在途 45 个未提交文件零冲突）——先行项：referral 系 6 项 + course_edit/delete + promoter 四项；降级项：mc_ajax/register（P3 择机）；upload_settings 移 DF-006 处置。验收：上述 action 的 menuUrl 输出 `/v2.php` 新链、admin-home 宫格无回退旧站项。状态：assigned(pm)。

### DF-003｜student_detail 缺「选择课程」入口｜P1｜open
- 页面：`student_detail` ↔ `student/detail/{id}`
- 旧版行为：详情页操作区有 `student_select_course&student_id={id}` 按钮（快照 `snap/old/student_detail.html` 可见该链接）。
- 新版行为：`plugins/student/views/detail.php` 全文无 select-course/选课字样（grep 0 命中）；新 detail 仅剩 编辑/改课表/课时有效性/发提醒/上课时间。
- 修复建议：在 `detail.php` 操作区按旧版补「选择课程」按钮 → `TenantResolver::url('student/select-course', ['student_id'=>$id])`（路由与 ACTION_MAP 均已在：`StudentPlugin` `/select-course`、`PortalPlugin.php:86`）。
- **pm 裁定（2026-12-09）**：核实属实且**范围扩大**：旧 `student_detail.php` 快捷操作区（:172-189）共 4 入口，新 `plugins/student/views/detail.php` 除缺「选择课程」（旧 :177）外，还缺「销课录入」（旧 :173 `course_record_add&student_id=`）与「课时记录」（旧 :185 `course_record&student_id=`）；新页仅剩顶部 发送提醒/编辑资料 + 行内 调课/按课设置/有效期。三 action 的路由与 ACTION_MAP 均已在（StudentPlugin:46、PortalPlugin:97-98），纯视图补按钮。定性：真缺口（补）。批次：B（页面入口补回批）；`detail.php` 不在在途 45 文件内，可立即开工。验收：detail 页出现 选择课程/销课录入/课时记录 三按钮且指向 `/v2.php` 新链。状态：assigned(pm)。

### DF-004｜news_edit 富文本编辑器（KindEditor）缺失｜P1｜open
- 页面：`news_edit` ↔ `news/edit/{id}`
- 旧版行为：`pages/news_edit.php` 挂 KindEditor（快照含 `kindeditor/kindeditor-all-min.js`、`ke-container`），支持图文混排与 `kindeditor_upload` 图片上传（`index.php:38` 上传白名单）。
- 新版行为：`plugins/news/views/edit.php` 只有裸 `<textarea name="content" rows=10>` 与 `summary` textarea，无任何编辑器 JS。
- 修复建议：把旧 kindeditor 资源拷入 `assets/portal/kindeditor/`，编辑页引入并初始化，上传端点接已迁移的 `system/upload/kindeditor`（`PortalPlugin.php:112` 已登记 `kindeditor_upload` 映射，`NewsController` 已有直传+`$_FILES` 回退样板 `plugins/news/controllers/NewsController.php:185-198`）。
- **pm 裁定（2026-12-09）**：核实属实（旧 `news_edit.php:250-256` include `templates/kindeditor_assets.php` 全套图文混排+图片中转；新 `plugins/news/views/form.php:8-9` 裸 textarea；正文图片上传端点 `SystemPlugin.php:65` `/upload/kindeditor` POST+CSRF 已就绪；封面图直传/回退 NewsController:185-198 已迁）。定性：真缺口（补），功能影响面大（新闻/公告内容生产力）。批次：C（KindEditor 等组件批）：①拷贝旧 `kindeditor/` 目录 + `templates/kindeditor_assets.php` 适配（appUrl→TenantResolver::url、csrf 取 meta 标签）为共享模板；②`form.php` 挂载；③后续 `page_content_manage`/`campus_poster` 等富文本页可复用同模板。与在途批次无文件冲突（news/views 未在途）。验收：news/edit 页出现 ke-container 工具栏，编辑器内插图走 `/upload/kindeditor` 返回 URL 并入文。状态：assigned(pm)。

### DF-005｜旧「无 id 创建入口」在新框架 404｜P3｜open
- 旧版 `banner_edit`（无 id）、`news_edit`（无 id）、`point_product_edit`（无 id）均为“新建”入口（快照 old/banner_list.html、old/news_list.html、old/point_product_list.html 可证）。新版 ACTION_MAP 映射到 `/banner/edit/{id}`、`/news/edit/{id}`、`/points/products/edit/{id}`，id 空或 0 时实测 404（`snap/new/points/products/edit/0.html`=404）。
- 新页面自身已用 `banner/create`、`news/create`、`points/products/create` 自洽；仅旧链接/menuUrl 兜底受影响。
- 修复建议：照 `copybook_edit`、`booking_form_edit` 的先例（`PortalPlugin.php:77,148` 注释：id 缺省按创建处理）给三个控制器补 id=0/空 兼容，或在映射处改指 create 路由。
- **pm 裁定（2026-12-09）**：核实属实（`BannerController::edit` find null→404；News/Points 同构；快照 `edit/0`=404）。定性：真缺口（低风险微批）。批次：C 首项（与 DF-006 同车、先于 KindEditor）：三控制器 `edit/{id}` 对 id=0/空 走 create 分支（沿用 copybook_edit 先例），改 3 个控制器各 ~3 行。验收：`/v2.php?_r=banner/edit/0` 等渲染新建表单且提交落 create。状态：assigned(pm)。
- **批次 A 终验补记（2026-12-09 · pm）**：批次 A 登记 `'course_edit' => 'course/edit/{id}'` 后，旧「无 id 创建」链接（`course_edit` 不带 id）经 menuUrl 会落字面 `{id}`（或空 id）至 `/course/edit/{id}`，`CourseController::edit` find 失败 404——与 DF-005 banner/news/points 同构。**CourseController::edit id=0/空/字面 {id} 兼容创建并入本单批次 C 首项**（先例：copybook_edit，`PortalPlugin.php:75-77` 注释），控制器由 3 个扩为 4 个；批次 A 的 ACTION_MAP 登记本身不动。

### DF-006｜上传设置页错放 platform 域，租户管理员不可达｜P2｜open
- 旧版：`upload_settings` 是租户端页面（`modules/saas/routes.php:93` 挂 `system.settings` 功能码）。
- 新版：实现在 `plugins/platform/PlatformPlugin.php:92-93`（`platform/upload-settings`，platform 管理员守卫），租户管理员会话无法访问（实测 404），且未登记 ACTION_MAP。
- 修复建议：在租户侧 system 插件补等价页（或把 platform 版逻辑下沉共享 service），并登记 `upload_settings => system/upload-settings`；参照旧 `pages/upload_settings.php` 表单字段。
- **pm 裁定（2026-12-09）**：**改判（与 diff-scout 结论不同）**：旧租户 `pages/upload_settings.php` 全文仅 30 行，是「机构端已取消上传设置，改为平台统一设置，请用平台管理员账号到平台后台配置」的**指路存根页**，真实配置页是旧 `platform/pages/admin/upload_settings.php`（223 行），后者已完整迁至 `PlatformPlugin.php:92-93`。「错放 platform 域」实为**符合旧版有意设计**，非回归；saas/routes.php:93 的 system.settings 只是该存根页的权限码。定性：有意增量 + 迁移期等价（租户管理员点旧入口回退旧站存根页，行为等价）；剩余真缺口仅两点且极小：租户侧无指路存根 + ACTION_MAP 未登记。处置：P3 降级——在租户 system 插件复刻 30 行存根页（指向平台后台「上传设置」）后登记映射；**切流前必须项**：确认目标租户管理员具备平台后台访问路径（或平台侧提供入口指引）。批次：C 尾项。状态：assigned(pm)（改判待 diff-scout 确认）。

### DF-007｜打卡任务「允许补卡」开关管理端缺失｜P2｜open
- 旧版：`pages/checkin_task_list.php:152-165` 每行有 allow_makeup 切换表单（POST toggle），列表展示补卡状态。
- 新版：后端已支持（`plugins/checkin/CheckinService.php:293` 读取 `allow_makeup`，:322 写 `is_makeup`），但 `plugins/checkin/views/tasks.php` 无该开关与列（grep 0 命中）。
- 修复建议：按旧 :124、:159 在任务行补「补卡:开/关」切换（POST `checkin/toggle/{id}` 类新端点或新增），列头按旧版补展示。
- **pm 裁定（2026-12-09）**：核实属实（旧 `checkin_task_list.php:154-166` 每行 POST toggle_makeup/task_id/allow_makeup 切换表单；新 `tasks.php` grep 0 命中；后端 `CheckinService.php:292-293` 校验 allow_makeup、:320 写 is_makeup 已支持；新 CheckinController 无 toggle 端点，需新增）。定性：真缺口（补）——管理端无法关补卡会直接影响打卡数据口径。批次：C（功能补齐批），**视图部分并入在途 R3-4 checkin 视图改造串行执行**（tasks.php 已在途未提交），端点部分（CheckinController 新增 POST 端点）可先行。验收：任务行出现补卡开关，切换后学员端补卡被拦/放行（CheckinService:293 生效）。状态：assigned(pm)。

### DF-008｜checkin/student-records 无匹配任务时 404 而非回列表｜P3｜open
- 旧版：`checkin_student_records&student_id=N` 无记录时 302 回 `checkin_task_list`（快照实测）。
- 新版：`checkin/student-records/161` 输出 404 页「任务或学生不存在」（实测）。
- 修复建议：`CheckinController@studentRecords` 查无记录时改 302 `TenantResolver::url('checkin')`，与旧口径一致。
- **pm 裁定（2026-12-09）**：核实属实（旧 `checkin_student_records.php:22` 无记录 `redirect('checkin_task_list')`；新 `CheckinController.php:311` `Response::notFound('任务或学生不存在')`）。定性：真缺口（补），单点一行改。批次：C，可独立先行提交（改控制器，与在途 student_records.php 视图改造不冲突）。验收：无记录学员 id 访问 student-records 得 302 回 `/checkin`。状态：assigned(pm)。

### DF-009｜新版增量控件备案（保留，不改）｜P3｜open（信息性）
- 旧版无、新版多出的控件（见下）。
- `system/settings` 增 remove_logo+「复制」；`system/menus` 增「恢复默认菜单（4 项）」；`system/campus` 增「+ 新增分校」；`student/trash` 增「清空回收站」（`views/trash.php:19`）；`portal/campus-poster` 增「保存海报/保存设置」按钮；`notice_list` 增「发布」快捷键。均为旧版没有的增量，确认保留即可，无需工单处理。
- **pm 裁定（2026-12-09）**：确认为 P10/P11 有意增量，全部保留，本单关闭（closed）；其中「清空回收站」「恢复默认菜单」为破坏性操作，提请 qa 在 R3 批次验收时补确认弹窗用例，不影响本单结论。

### DF-010｜消息详情/通知弹窗等学员域行为等价性确认｜P3｜open（核对单）
- 学员域逐页快照比对结论（供归档，不再立单）：`my_courses/homework_list/submit/checkin mine/user_center/profile/message_list/notice_student/copybook_print/home` 的 title、表单、底栏 5 项与旧版一致；`points_shop` 兑换入口（`points/shop/exchange/{id}`）与旧 `product_id` POST 等价；`referral/code` 复制推荐码/复制链接齐全。学员端未见 P1 功能缺失。
- **pm 裁定（2026-12-09）**：抽查复核通过（`referral/code`、`points/shop` 路由与守卫在 ReferralPlugin:50/PointsPlugin:47 均落实；`message_list/message_detail` ACTION_MAP+FEATURES 已登记 PortalPlugin:55-56,172-173），同意归档结论，本单关闭（verified，供 qa 留档）。

---

## B. 界面 / CSS 差异（指派 ui-dev）

### DF-011｜页面级 CSS 系统性缺失（最大 CSS 问题面）｜P2｜open
- 旧版每个管理页加载 `style.css + ui-kit.css + admin-ui.css + 专属页 CSS`（`css/pages/*.php` 引用，共 66 个页级 CSS）。
- 新版仅 18 个页级 CSS 拷入 `assets/portal/css/pages/`（copybook/course_list/course_show/edit_class_time/homework_chat·edit·submit/login/message_detail/my_course_detail/notice_student/page_content/public_course_list/public_video_play/select_course_time/teacher_show/video_list/video_play），其余管理页只加载 `admin.css + footer-nav.css`（快照 meta 逐页可证），旧版布局/表格/按钮形态全部走样——用户所说“CSS 出现很大问题”的主体。
- **不在 R3-0/R3-1 且工作区未提交批次的缺失页**（立单重点）：`banner_list/banner_edit`、`news_list/news_edit`、`system/menus`、`system/campus(+edit)`、`system/income`、`system/subscribe`、`portal/videos(+edit)`、`portal/pages`、`course/class-times`、`course/renewal_edit`、`mc/*`（若 R3-4 未含样式）、`homework/manage`（同前）、`checkin/*`（同前）。
- 已被计划批次覆盖（勿重复开工，验收时并入）：R3-3 计划的 student 详情系 8 个 CSS（`student_detail/student_edit_schedule/student_select_course/student_set_validity/student_trash/student_wx_bind/student_wx_guests/student_course_time`）；R3-4 的 course form/recharge/records、checkin 系、homework manage/review、mc 系；R3-5 的 news/banner/system/copybook/portal-content。
- 修复建议：逐页把 `D:/xiaoke/css/pages/<page>.css`（及根级 `checkin_task_list.css/homework_manage.css/income_stats.css/campus_list.css/menu_list.css/notice_list.css/promoter_list.css/promotion_details.css/student_list.css/list-pages.css`）原样拷入 `assets/portal/css/pages/`，视图经 `admin_layout_header()` 第 5 参挂载（该参数已由 F1 引入，见 `docs/E1-FUNCTION-GAPS.md` A6），diff 应为空拷贝。

### DF-012｜homework/mine（我的作业）未挂 homework_list.css｜P2｜open
- 旧 `homework_list` 挂 `css/pages/homework_list.css?v=pages-1`；新 `homework/mine` 只加载 admin.css+footer-nav.css（快照 meta）。文件尚不在 `assets/portal/css/pages/`。
- 修复：按 DF-011 流程拷贝挂载（E0 只还原了壳，页级 CSS 漏挂）。

### DF-013｜checkin/mine 标题与页级 CSS 偏差｜P2｜open
- 旧 `checkin_task_student` 标题「打卡任务」、挂 `css/checkin_task_student.css?v=2`；新 `checkin/mine` 标题「我的打卡」、无页级 CSS。
- 修复：标题按旧版回退（pm 口径），CSS 拷贝挂载。

### DF-014｜video_list 标题漂移｜P3｜open
- 旧「视频学习」vs 新「课程视频」（快照 title）。按 §1.4 标题回退清单处理（该清单第 16 项同类）。

### DF-015｜banner/news 行内操作按钮形态｜P3｜open
- 旧版行操作为表单按钮（删除/隐藏/置顶，`inputs: action id status`）；新版为链接式（`_r=banner/delete/{id}`、`_r=news/toggle_top/{id}`）。功能等价，形态按 R3 §1.3 统一为描边按钮即可；并入 DF-011 的页级 CSS 恢复。

### DF-016｜mc_list 列结构差异核对｜P3｜open
- 旧 `mc_list` 表单含 `_csrf do id`（行内操作表单），新 mc 列表表头「任务名称|日期范围|每日分值|成员|记录|状态|操作」+「结束」按钮；需按旧 `pages/mc_list.php` 逐列复核（数据为空无法从快照定论，属 R3-4 范围，登记备查）。

### DF-017｜学员端 homework/checkin 页顶栏已由 F3 处理（验证项）｜P3｜open（验证）
- ee1013e 已提交学员顶栏还原；本轮快照（提交后）确认 `homework/mine`、`checkin/mine` 顶部不再渲染管理端蓝紫顶栏。qa 验收后把本单置 verified。

---

## pm 批次计划（2026-12-09，功能类 12 单）

| 批次 | 内容 | 工单 | 涉及文件 | 在途合并/串行 | 验收要点 |
| --- | --- | --- | --- | --- | --- |
| A（微批，先行） | ACTION_MAP 补登：referral 系 6 项、course_edit/delete、student_restore/destroy、promoter 四项（旧名 promoter_logout） | DF-001/002 兜底半 | `plugins/portal/PortalPlugin.php`（仅此 1 文件，不在在途 45 文件内，可立即提交） | 无冲突，可与 R3-3~5 并行 | 上述 action 经 menuUrl 输出 `/v2.php` 新链；无回退旧站项；student_restore/destroy 无 GET 直链 405 |
| B（页面入口补回） | course/list 三链接直连新路由；student/detail 快捷操作 3 入口（选择课程/销课录入/课时记录） | DF-001、DF-003 | `plugins/course/views/student_course_list.php`、`plugins/course/controllers/CoursePortalController.php:300`、`plugins/student/views/detail.php` | student_course_list.php 在途 R3-2 → **须串行（等 R3-2 提交后叠加）**；detail.php 无冲突可先行 | 页面源码 0 处 `index.php?action=course_edit\|course_delete`；detail 页出现 3 按钮 |
| C（组件/功能批） | ①banner/news/points edit id=0 兼容创建（批次 A 终验扩为 4 控制器：+CourseController，见 DF-005 补记）；②checkin 补卡开关端点+视图；③student-records 404→302；④KindEditor 移植挂载；⑤upload_settings 租户存根页+登记 | DF-005、DF-007、DF-008、DF-004、DF-006 | `BannerController`/`NewsController`/`PointsController`/`CourseController`；`CheckinController`+`checkin/views/tasks.php`；`CheckinController:311`；`assets/portal/kindeditor/`+`news/views/form.php`；`system` 插件新存根视图+`PortalPlugin` | ③可独立先行；②视图并入 R3-4 串行、端点先行；①④⑤与在途无冲突 | edit/0 落新建表单；任务行补卡开关生效（CheckinService:293）；无记录 302 回列表；编辑器插图走 /upload/kindeditor；租户旧入口见指路存根 |
| 择机（P3 兜底） | mc_ajax、register 登记 ACTION_MAP | DF-002 降级项 | `PortalPlugin.php` | 随任一在途批次顺带 | menuUrl 不再回退旧站（当前无 live 依赖） |

切流前必须项汇总：批次 A+B 全量（断链风险）、DF-004（内容生产力）、DF-007（打卡口径）、DF-006 平台后台入口可达性确认。
改判记录：DF-006 由 P2 真缺口改判为「有意增量+迁移期等价」（旧租户页为 30 行指路存根，实配置页在 platform 域且已迁移）；DF-002 内 mc_ajax/register 降级为择机项。
台账勘误：统计表「功能（→pm）12」与实际不符——A 节实列功能工单 10 条（DF-001~DF-010：P1×4 / P2×2 / P3×4），界面/CSS 7 条（DF-011~DF-017），合计 17 条；pm 已按实有 10 条全量裁定。

## 状态流转约定
open → assigned（pm/ui 认领）→ fixed（附 diff/证据）→ verified（qa 或 diff-scout 复核快照）。每完成一条，把“新版行为”改写为修复后实测结果并注明 commit。

## 批次 A 终验（2026-12-09 · pm）

范围：工作区唯一未提交改动 `plugins/portal/PortalPlugin.php`（+26 行，纯新增）。逐项静态复核结论：

1. **14 项 ACTION_MAP ↔ 插件路由逐一比对一致**：student_restore/destroy→`student/restore|destroy/{id}`（StudentPlugin:41-42，POST+CSRF）；course_edit/delete→`course/edit|delete/{id}`（CoursePlugin:28,30，GET）；referral_list→`referral/list`（ReferralPlugin:51）；commission_list→`referral/commissions`（:52）；commission_withdraw_list→`referral/withdraw-list`（:55）；commission_withdraw→`referral/withdraw`（:53-54 GET+POST）；promotion_details→`referral/details`（:68）；promoter_home/referrals/commissions/logout→`referral/promoter/home|referrals|commissions|logout`（:73-76）；upload_settings→`platform/upload-settings`（PlatformPlugin:92-93 GET+POST，插件按 PluginManager:45 scope(插件名) 挂前缀，路由值逐字符吻合）。登记顺序正确：`commission_withdraw_list` 先于 `commission_withdraw`（PortalPlugin:163-164），规避 `currentAction():420-426` 前缀匹配吞并；新条目全部追加在数组尾部，不影响既有条目的 first-match。
2. **功能码与旧 `modules/saas/routes.php` 逐行对照**：student_restore/destroy=student.manage（:11-12）、course_edit/delete=course.manage（:25-26）、referral_list/commission_list/commission_withdraw/commission_withdraw_list=referral.system（:53-56）、promoter_home/referrals/commissions=promoter.system（:60-62）、upload_settings=system.settings（:93）——与 ACTION_FEATURES（PortalPlugin:176-179,240-241,252-253,272-274,279）一致；**promotion_details / promoter_logout 旧 routes.php 未列出，未登记功能码（无码不登记，不放宽）**；未发现多挂码（不收紧）。
3. **既有映射零改动**：`git diff` 仅 +26/-0（14 条 ACTION_MAP + 1 条 ACTION_FEATURES + 注释）；既有 108 条映射与 30 宫格项逐字符不变（含 QA-R1.md:572 F1 30/30 宫格 href 等价基线不受影响）。
4. **勘误采纳复核**：①upload_settings 实登 `platform/upload-settings`（PlatformPlugin:92-93 实路由在，与 DF-006 改判口径一致，租户存根页随批次 C）；②遗留② CourseController edit 字面 {id} 404 原未记录，已补记进 DF-005 批次 C 清单（见 DF-005「批次 A 终验补记」及批次计划 C 行）。
5. **择机项未动**：mc_ajax / register 未出现在 ACTION_MAP/ACTION_FEATURES（grep 0 命中），维持 DF-002 降级处置。
6. **QA 数据静态复核**：docs/QA-R1.md 记载全量 10 套件 162/162 全绿（:28、:88、:161、:231，最近一轮 2026-12-08/09 串行复跑覆盖本批改动）。⚠️ 偏差备案：pm 任务书所述「探针 71 断言」在 QA-R1.md 及 qa_probe 产物中无对应记录（在册探针为 44/44 批A、69/69 批B、96/96+33/33 批C、130/130 E0、136 批D、22/22 F3、7/7 R3-2）——不作阻断项，但该 71 断言出处需补归档或更正表述。
7. **已知边界（不阻断）**：student_restore/destroy 新路由为 POST-only，若未来出现旧式 GET 直链经 menuUrl 兜底会 405；现状 grep 证实新视图（trash.php:42,46）均以 POST 表单直连，无 live 依赖，与 DF-002 裁定一致。

结论：批次 A 通过（verified 待 qa 归档），准予提交。
Commit 建议：`fix(portal): 批次 A ACTION_MAP 补登 14 项（DF-001/002 兜底半）\n\n- 补登 student_restore/destroy、course_edit/delete、referral_list、commission_list/withdraw/withdraw_list、promotion_details、promoter_home/referrals/commissions、promoter_logout、upload_settings\n- ACTION_FEATURES 补 upload_settings=system.settings；promotion_details/promoter_logout 按旧 routes.php 无码不登记\n- commission_withdraw_list 先于 commission_withdraw 登记，规避 currentAction 前缀吞并\n- 既有映射零改动（纯新增 26 行）；CourseController edit id=0 兼容并入 DF-005 批次 C（见 DIFF-LEDGER 补记）`

## 批次 B 终验（2026-12-09 · pm）

范围：工作区未提交 4 文件（+19/-8）：`plugins/student/views/detail.php`(+5)、`plugins/course/views/student_course_list.php`(+9/-6)、`plugins/course/controllers/CoursePortalController.php`(+3/-1)、`plugins/portal/controllers/UserCenterController.php`(+2/-1)。逐项静态复核 + 探针实测结论：

1. **DF-003 学员详情三入口（detail.php:22-25）**：与旧 `pages/student_detail.php:172-189` 逐项对照——销课录入（旧 :173 `course_record_add&student_id=` → 新 `course/record-add`+`student_id`，参数语义一致）、选择课程（旧 :177 `student_select_course&student_id=` → 新 `student/select-course`+`student_id`）、课时记录（旧 :185 `course_record&student_id=` → 新 `course/records`+`student_id`）。三路由均在且守卫对齐：`student/select-course` GET/POST 挂 $adminOnly（StudentPlugin:46-47，对齐旧 `student_select_course.php:2` requireRole([ROLE_ADMIN])）；`course/record-add`/`course/records` 挂 recordGuard requireRole(2,3)+FeatureGate course.record（CoursePlugin:48-52，对齐旧 routes.php:27-28）。**角色包裹裁定**：旧详情页四按钮未按角色隐藏（教师可见选择课程入口，点入被旧目标页拦）；新版对选择课程加 `$isAdmin` 包裹属对齐旧目标页守卫的收紧，页面内行为差异备案不改。销课录入/课时记录 role 2/3 全显，无包裹，符合裁定口径。
2. **DF-001 course/list 三类链接（student_course_list.php:105,108-109,170-174）**：销课→`course/record-add`+course_id（CoursePlugin:51 GET）、编辑→`course/edit/{id}`（:28）、删除→`course/delete/{id}`（:30 GET，confirm 文案与旧 `course_list.php:258` 逐字一致「确定要删除该课程吗？」）、续费包编辑→`course/renewal/edit/{id}`（:67）、续费包删除→`course/renewal/delete/{id}`（:69）。页面源码 0 处 `index.php?action=course_edit|course_delete|renewal_package_*`（探针断言覆盖）。`CoursePortalController.php:300-302` 添加按钮 addUrl 改 `$this->url('create')`/`url('renewal/edit')`（无 id=创建语义，对齐旧 :160 `course_edit`/`renewal_package_edit` 不带 id），legacy()（:36-42）定义未动、仍可兜底；diff 最小（+2 注释 +1 行改）。
3. **遗留② 续费包删除形态变更裁定：接受（守卫收紧，不回退）**。旧版为 GET 链接直删：`course_list.php:299` `<a href=url('renewal_package_delete')...confirm(...)>`，`pages/renewal_package_delete.php` GET 进页即 `db()->delete`（:21），**无 CSRF、无 POST**。新版为内联 POST 表单（`Csrf::field()`）+ 路由 POST-only（CoursePlugin:69，挂 $editGuard+Csrf::middleware()）。confirm 文案与旧 :299 逐字一致「确定要删除该续费包吗？」，按钮 class 同为 `cl-icon-btn is-danger`。定性：行为变更（GET→POST）但属安全加固，与 DF-002 已接受的 student_restore/destroy 同构先例一致；旧式 GET 直链经兜底会 405，现状无 live 依赖（grep 确认仅此表单一处调用）。探针实测 POST 受理 302 且物理删除生效。
4. **UserCenterController（:222-228）**：仅 `commissionUrl` 由 `legacy('commission_list')` 改 `TenantResolver::url('referral/commissions')`（ReferralPlugin:52），+1 注释 +1 行改，legacy() 兜底保留；**`referralUrl` 仍 `legacy('referral_code')`（:224）**——属本批指派范围外，记录在案：referral_list 的 menuUrl 兜底已批次 A 登记，referral_code 未登记，建议并入后续微批（DF-002 择机车）。
5. **QA 数据**：①DIFF 批次 B 探针 `qa_probe/qa_dfb_probe.php`（qa_dfb_ 前缀自建自清）——**pm 于 2026-12-09 现场复跑 28/28 全过、exit 0、cleanup done**（29 处 ok() 调用，if/else 二选一执行故运行时 28 断言，与口径一致）；②全量 162/162 在册（QA-R1.md:231 及尾部皮肤轮 §3，2026-12-08/09 串行，运行于含本批改动的工作区 8910 常驻实例）。⚠️ 偏差备案：**QA-R1.md 无 DIFF 批次 B 对应记录节**（现有「批次 B」节为积分域 2026-12-07），要求 qa 补记本轮 28/28 复跑口径归档，不作阻断项。
6. **已知边界（不阻断）**：`course/renewal/delete/{id}` POST-only，GET 访问 405；`course/delete/{id}` 仍为 GET+confirm（对齐旧版语义，未收紧，与 DF-001 修复建议「保持新守卫」一致）。

结论：批次 B 通过（verified 待 qa 归档），准予提交；DF-001/DF-003 主路径缺口闭合，剩余兜底项均在批次 A 已登记或后续微批范围。
Commit 建议：`fix(course,student): 批次 B 页面入口补回（DF-001/003）+ commissionUrl 落新路由（DF-002）\n\n- student/detail 补回 选择课程(adminOnly)/销课录入/课时记录 三入口，指向新路由（DF-003）\n- student_course_list 三类链接改直连 course/create|edit|delete|record-add、renewal/edit|delete（DF-001）；页面 0 处旧站 action 链接\n- 续费包删除 GET 链接改内联 POST+CSRF 表单（CoursePlugin:69 POST-only），confirm 文案/按钮形态与旧版逐字一致——守卫收紧已裁定接受\n- CoursePortalController addUrl 走新路由，legacy()/menuUrl 兜底保留\n- UserCenterController commissionUrl 改 /referral/commissions（referralUrl 仍 legacy，范围外备案）\n- QA：dfb 探针 28/28（2026-12-09 复跑）+ 全量 162/162 在册；QA-R1.md 待 qa 补记本批探针节`

## 批次 C 首批（2026-12-09 · 协调者记录）
- DF-005 id=0 创建分支：Banner/News/Points::productEdit/Course 四控制器（提交 4d16387）
- DF-008 打卡详情 404→两分支 302（提交 4d16387）
- DF-007 补卡开关 toggleMakeup（存储沿用 checkin_tasks.allow_makeup 列；任务书 getSetting 模式与旧行为不符，按旧行为执行）（提交 4d16387）
- 测试：p11d 17/17、p11c 23/23、p11e 20/20、qa_dfc 探针 18/18；payment_test 2/16 与 d1_acceptance 2 为既有环境问题（stash 复跑确认与本批无关）
- 遗留尾项：DF-004 KindEditor 富文本、DF-006 上传设置存根页、mc_ajax/register 择机
