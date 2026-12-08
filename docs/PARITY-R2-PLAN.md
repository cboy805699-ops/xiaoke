# PARITY-R2-PLAN — 视觉一致性还原（R2）立项盘初稿

> 维护人：pm（新实例）。产出日期：2026-12-08。
> 性质：**只读审计初稿**，未改任何代码/台账；供批次 E 立项与逐页差异对照排期使用。
> 上游依据：`docs/CHANGES-P11.md` 第八节（「已登记映射 ≠ 视觉一致」，145 视图三批推进）、`docs/UI-DESIGN-SYSTEM.md`（铺开顺序与验收门禁）、`docs/PARITY-R1.md`（批次 A~D 真实界面缺口已处理，除 booking 待验证外）。
> 方法：结构级扫描全部 `plugins/*/views/`（布局 require 标记 / `xk-` class / 页内 `<style>` / 行数对照旧版），b 类仅抽样细读；行数以当前工作区为准。

## 0. 口径与总体结论

- 扫描范围：`plugins/*/views/**.php`，排除 demo 插件、platform 官网（25 文件）、布局壳与 partial（`portal/views/_admin_layout.php`、`portal/views/_layout.php`、`student/views/_layout.php`、`content/_kindeditor_assets.php`、`content/_poster_canvas.php`）。
- 实测业务视图 **117 个**（含 `auth/login.php` 独立登录页）。CHANGES-P11 第八节的「145」口径与本清单相差约 28，判断为含 platform 官网页 + 统计时点差异（批次 C/D 新增文件）；**后续以本清单 117 为准**，如需对齐旧口径由 pm 另行核定。
- 三类分布：

| 类 | 定义 | 数量 |
| --- | --- | --- |
| a | 已接设计系统骨架（`admin_layout` + `xk-` 组件，或 `portal_layout` + `pts-/rf-` 专属页），经批次 A~D / P11e·f 验收（booking 5 页、copybook 3 页为「待验证/待真机回归」）；**E0 后含学员简版 6 页** | **36** |
| b | 已接布局壳但未接设计系统组件（`admin_layout_nav` 注入导航 + 页内 `<style>` 旧表格；或 `student/_layout` 链；或 `portal_layout` lp 骨架）——**文案/信息结构有精简嫌疑，需逐页对照旧版**；E0 已移出 6 页 | **72** |
| c | 未接任何布局壳的裸页（裸 `<h1>` + 行内样式 + 原始 table） | **8** |
| — | 原特殊项 `auth/login.php` 已于 **E0** 按旧版整页还原（详见 §6） | 0 |

- **核心发现（b 类精简证据）**：b 类新视图普遍 17~90 行，对照旧版同功能页 115~651 行，精简幅度系统性偏大。抽样坐实：
  - `checkin/views/detail.php` 57 行 vs 旧 `checkin_task_detail.php` 545 行；`student_records.php` 41 vs 651；`task_form.php` 23 vs `checkin_task_add.php` 547；
  - `homework/views/submit.php` 17 行 vs 旧 `homework_submit.php` 467 行；`manage.php` 23 vs 207；`review.php` 17 vs `homework_grade.php`；
  - `mc/views/edit.php` 89 vs 旧 `mc_edit.php` 280（`view.php` 364 vs 360，保留较好，例外）；
  - `course/views/recharge.php` 196 vs 587、`class_times.php` 239 vs 494、`hour_backup.php` 56 vs 564（预览已拆 `hour_backup_preview.php` 独立页，需合并评估）；
  - `system/views/campus_edit.php` 53 vs 309、`menus.php` 74 vs 461、`income.php` 50 vs 374、`subscribe.php` 82 vs 299；
  - `news/views/list.php` 39 vs 119、`banner/views/list.php` 31 vs 115。
  → b 类不是单纯「换皮」债务，**大面积存在字段/表单项/入口缺失嫌疑**，逐页对照必须以旧版为基线补回（功能等价优先原则）。

## 1. a 类清单（已接设计系统，无需动；标注待验证项）

管理端（`admin_layout` + `xk-`）21 页：

| # | 视图 | 来源批次 |
| --- | --- | --- |
| 1 | `plugins/student/views/list.php` | P11b 样板页 |
| 2 | `plugins/course/views/list.php` | P11c |
| 3 | `plugins/system/views/settings.php` | P11c 铺开批 |
| 4 | `plugins/system/views/teachers.php` | P11c 铺开批 |
| 5~8 | `plugins/points/views/{list,manage,products,product_form}.php` | 批次 B |
| 9~10 | `plugins/referral/views/{settings,withdraw_review}.php` | 批次 A |
| 11~14 | `plugins/referral/views/{details,promoter_list,promoter_detail,promoter_form}.php` | P11e 第五批 |
| 15~17 | `plugins/copybook/views/{categories,form,upload}.php` | 批次 C（upload 待真机回归） |
| 18~20 | `plugins/booking/views/{fields,field_form,records}.php` | 批次 D（**待验证**） |
| 21 | `plugins/portal/views/admin_home.php` | P11b 宫格（R1-D7 已补「运营推广」卡；遗留：宫格卡样式仍为页内 `<style>`，可随任一批顺手收敛进 `admin.css`，非阻塞） |

学员端（`portal_layout` + `pts-/rf-`）7 页：`points/{shop,mine}.php`、`referral/{code,commissions,list,withdraw,withdraw_list}.php`（P11e 第四批）。

公开页（批次 D）2 页：`booking/{submit,success}.php`（**待验证**）。

## 2. b 类清单（已接布局，需逐页对照旧版定差异）

判定标记：骨架=页内 `<style>` 旧表格/panel 结构 vs xk 卡片；文案=精简嫌疑；字段/入口=行数差指向的缺失项嫌疑（均为初判，**须逐页对照后复核**）。

### 2.1 管理端（admin_layout_nav 注入导航 + 旧内联样式）——37 页

| 视图 | 旧版对照 | 行数 新/旧 | 差异初判 | 建议批次 |
| --- | --- | --- | --- | --- |
| `student/views/form.php` | `student_edit.php` | — | 骨架+文案+字段（学员编辑表单，旧版字段多） | E1 |
| `course/views/form.php` | `course_edit.php` | 66/275 | 骨架+字段（课程编辑表单，行数差 4 倍） | E1 |
| `course/views/class_times.php` | `class_time_list.php` | 239/494 | 骨架+字段+入口 | E1 |
| `course/views/records.php`（旧 course_record） | `course_record.php` | — | 骨架（消课记录管理视角） | E1 |
| `course/views/record_add.php` | `course_record_add.php` | — | 骨架+字段 | E1 |
| `course/views/recharge.php` | `course_recharge.php` | 196/587 | 骨架+字段+文案（充值页，行数差 3 倍） | E1 |
| `course/views/renewal_edit.php` | `renewal_package_edit.php` | — | 骨架+字段 | E1 |
| `checkin/views/tasks.php` | `checkin_task_list.php` | 19/182 | 骨架+字段+入口（列表信息密度低） | E1 |
| `checkin/views/task_form.php` | `checkin_task_add.php` | 23/547 | **字段（疑似大面积缺表单项）** | E1 |
| `checkin/views/detail.php` | `checkin_task_detail.php` | 57/545 | **字段+入口（详情页信息量悬殊）** | E1 |
| `checkin/views/records.php` | `checkin_record.php` | 21/— | 骨架+字段 | E1 |
| `checkin/views/student_records.php` | `checkin_student_records.php` | 41/651 | **字段+入口** | E1 |
| `checkin/views/review.php` | `homework_grade.php` 同构/待核 | 17/11 | 骨架+文案（对照对象待核） | E1 |
| `homework/views/manage.php` | `homework_manage.php` | 23/207 | **字段+入口** | E1 |
| `homework/views/review.php` | `homework_grade.php` | 17/11 | 骨架+文案 | E1 |
| `mc/views/list.php` | `mc_list.php` | 63/136 | 骨架+字段 | E1 |
| `mc/views/edit.php` | `mc_edit.php` | 89/280 | **字段** | E1 |
| `mc/views/view.php` | `mc_view.php` | 364/360 | 骨架（保留较好，仅换皮） | E1（低优先） |
| `news/views/list.php` | `news_list.php` | 39/119 | 骨架+字段+入口 | E3 |
| `banner/views/list.php` | `banner_list.php` | 31/115 | 骨架+字段+入口 | E3 |
| `system/views/campus.php` | `campus_list.php` | 37/127 | 骨架+字段 | E3 |
| `system/views/campus_edit.php` | `campus_edit.php` | 53/309 | **字段** | E3 |
| `system/views/menus.php` | `menu_list.php` | 74/461 | **字段+入口（自定义菜单编辑器）** | E3 |
| `system/views/income.php` | `income_stats.php` | 50/374 | **字段（报表维度疑缺）** | E3 |
| `system/views/subscribe.php` | `subscribe_manage.php` | 82/299 | **字段+入口** | E3 |
| `system/views/teacher_edit.php` | `teacher_edit.php` | 31/191 | **字段** | E3 |
| `portal/content/notice_list.php` | `notice_list.php` | — | 骨架 | E3 |
| `portal/content/campus_poster.php` | `campus_poster.php` | — | 骨架（海报画布另有 `_poster_canvas` partial） | E3 |
| `portal/content/page_content_manage.php` | `page_content_manage.php` | — | 骨架 | E3 |
| `portal/content/poster_bg_list.php` | `poster_bg_list.php` | — | 骨架 | E3 |
| `portal/content/poster_bg_edit.php` | `poster_bg_edit.php` | — | 骨架 | E3 |
| `portal/content/video_list.php` | `public_video_list.php` | — | 骨架 | E3 |
| `portal/content/video_edit.php` | `public_video_edit.php` | — | 骨架+字段 | E3 |
| `copybook/views/list.php` | `copybook_list.php` | — | 骨架+入口（新增下拉/字库按钮） | E3 |
| `copybook/views/preview.php` | 旧字帖预览页（待核） | — | 骨架 | E3 |
| `copybook/views/print_list.php` | 旧打印列表（待核） | — | 骨架 | E3 |

### 2.2 学员端简版页（`admin_layout_nav($group, true)` 学员菜单，UI-DESIGN-SYSTEM §4 已登记）——6 页【E0 已还原】

| 视图 | 旧版对照 | 差异初判 | 建议批次 | 状态 |
| --- | --- | --- | --- | --- |
| `homework/views/mine.php` | `homework_list.php` | 骨架+字段（旧 597 行） | E2 | ✅ E0 已还原（§6） |
| `homework/views/submit.php` | `homework_submit.php` | **字段（17 vs 467，作业提交表单疑大幅精简）** | E2 | ✅ E0 已还原（§6） |
| `checkin/views/mine.php` | `checkin_record.php` 学员视角 | 骨架+文案 | E2 | ✅ E0 已还原（§6） |
| `checkin/views/checkin_form.php` | 打卡表单（旧版内嵌于 checkin_record） | 骨架+文案 | E2 | ✅ E0 已还原（§6） |
| `checkin/views/record_edit.php` | 编辑打卡记录（旧版内嵌） | 骨架+文案 | E2 | ✅ E0 已还原（§6） |
| `checkin/views/task_student.php` | `checkin_task_student.php` | 骨架+字段（35/154） | E2 | ✅ E0 已还原（§6） |

> 本表保留历史差异初判；6 页已由 b 类移入已还原清单，验收记录见 §6。

### 2.3 学员端/门户 lp 骨架页（`portal_layout_header` + `lp-*`，自有 CSS 未并入 token 体系）——20 页

| 视图 | 旧版对照 | 差异初判 | 建议批次 |
| --- | --- | --- | --- |
| `portal/views/home.php` | `home.php` | 文案+入口（四宫格/跑马灯结构已复刻，逐项核对 P10a 备注） | E2 |
| `portal/views/message_list.php` / `message_detail.php` | `message_list.php` / `message_detail.php` | 文案+字段（角标/待确认计数） | E2 |
| `portal/views/notice_student.php` | `notice_student.php` + `notice_popup` 弹窗 | 文案+入口（弹窗链路核对） | E2 |
| `portal/views/user_center.php` / `profile.php` | `user_center.php` / `profile.php` | 文案+字段 | E2 |
| `portal/views/course_show.php` / `teacher_show.php` | `course_show.php` / `teacher_show.php` | 文案+字段 | E2 |
| `portal/views/video_list.php` / `video_play.php` | `video_list.php` / `video_play.php`（待核） | 文案+字段 | E2 |
| `portal/views/public_course_list.php` / `public_video_play.php` | `public_course_list.php` / `public_video_play.php` | 文案+字段 | E2 |
| `portal/views/page_content.php` | `page_content.php` | 文案 | E2 |
| `homework/views/chat.php` | `homework_chat.php` | 文案+字段（对话页含积分点评档位） | E2 |
| `homework/views/edit.php` | `homework_edit.php` | 文案+字段 | E2 |
| `course/views/student_my_courses.php` | `my_courses.php` | 文案+字段 | E2 |
| `course/views/student_my_course_detail.php` | `my_course_detail.php` | 文案+字段 | E2 |
| `course/views/student_select_course_time.php` | `select_course_time.php` | 文案+字段 | E2 |
| `course/views/student_edit_class_time.php` | `edit_class_time.php` | 文案+字段 | E2 |
| `course/views/student_course_list.php` | 待核（疑 my_courses 分支） | 文案+字段 | E2 |

### 2.4 学员端布局链（`student/views/_layout.php` → admin_layout_nav，管理/学员双视角共用壳）——13 页

| 视图 | 旧版对照 | 差异初判 | 建议批次 |
| --- | --- | --- | --- |
| `student/views/detail.php` | `student_detail.php` | **字段+入口（学员详情为最高频管理页，旧版信息量大）** | E1 |
| `student/views/{course_time,edit_schedule,select_course,set_validity,send_reminder,gift_hours,assign_teachers}.php` | `student_course_time` / `student_edit_schedule` / `student_select_course` / `student_set_validity` / `student_send_reminder` / `student_gift_hours` / `assign_teachers` | 骨架+文案+字段（独立表单页） | E1 |
| `student/views/{refund,trash,wx_bind,wx_guests}.php` | `student_refund` / `student_trash` / `student_wx_bind` / `student_wx_guests` | 骨架+文案+字段 | E1 |
| `course/views/{hour_backup,hour_backup_preview}.php`（preview 为 c 类裸页） | `hour_backup.php` | 骨架（预览打印页可豁免视觉，仅核对数据列） | E1（低优先） |

*注：`hour_backup_preview.php` 行数计入 c 类表。*

### 2.5 H5 专版页（`portal_layout`，打印/查看链路）——3 页

| 视图 | 旧版对照 | 差异初判 | 建议批次 |
| --- | --- | --- | --- |
| `copybook/views/{preview_h5,print_list_h5,view_h5}.php` | P10e 复刻链路（旧打印预览页） | 骨架（H5 专用视觉，低优先核对） | E3 |

## 3. c 类清单（未接任何布局壳的裸页）——8 页

| 视图 | 旧版对照 | 差异初判 | 建议批次 |
| --- | --- | --- | --- |
| `banner/views/form.php` | `banner_edit.php` | 骨架+字段+校验文案（裸 h1 表单、错误为行内红字） | E3 |
| `news/views/form.php` | `news_edit.php` | 骨架+字段+校验文案（同上） | E3 |
| `news/views/detail.php` | `news_detail.php` | 骨架+字段（评论/点赞/送花交互核对） | E3 |
| `news/views/portal.php` | `news_list_public.php` | 骨架+文案（公开动态列表） | E3 |
| `referral/views/promoter_home.php` | `promoter_home.php` | 骨架+字段（推广人中心，行内样式裸页） | E3 |
| `referral/views/promoter_commissions.php` | `promoter_commissions.php` | 骨架+字段 | E3 |
| `referral/views/promoter_referrals.php` | `promoter_referrals.php` | 骨架+字段（原始 border table） | E3 |
| `course/views/hour_backup_preview.php` | `hour_backup.php` 预览分支 | 打印专用 A4 输出，**建议豁免视觉统一**，仅核对数据列与导出链接 | E3（豁免候选） |

## 4. 批次 E 建议排期（沿用「写 → 验 → 报」+ 全量 162 用例门禁）

- **E1 管理端高频（约 32 页，拆 3 个子批）**
  - E1-1 学员域（14 页）：`student/detail` + 12 个子表单/操作页 + `student/form` —— 首批首选：学员详情/编辑是日常最高频管理页，且共用 `student/_layout` 壳可一次同构处理。
  - E1-2 消课/课程域（7 页）：`course/{form,class_times,records,record_add,recharge,renewal_edit}`（+`hour_backup` 合并评估）。
  - E1-3 打卡+作业管理端（9 页）：`checkin/{tasks,task_form,detail,records,student_records,review}` + `homework/{manage,review}` + `mc/{list,edit,view}`（mc 可视工作量并入或独立微批）。
- **E2 学员端高频（约 26 页，拆 2 个子批）**
  - E2-1 学员简版页（§2.2 的 6 页已由 **E0** 完成并移出，本批仅剩 `homework/{chat,edit}`）。
  - E2-2 门户 lp 页（§2.3 其余 18 页，含 home/message/user_center 等公开触达页）。
- **E3 长尾（约 20 页）**：内容运营 11 页（§2.1 后段 + §3 news/banner 表单）+ system 长尾 6 页 + H5 3 页 + promoter 3 页；`hour_backup_preview` 申请豁免。

## 5. 风险与待决事项

1. **行数差 ≠ 缺失**：部分旧版行数为重复 HTML/内联 JS，逐页对照时以「字段/入口/文案三清单」为准，不得凭行数强判缺失。
2. booking 5 页（a 类待验证）须先完成批次 D 验证并回写 PARITY-R1 §1 状态，再视结果决定是否并入 R2 复核范围。
3. `portal/views/admin_home.php` 宫格样式收敛、`student/_layout` 壳与 xk 组件的合并策略，建议在 E1-1 动工前由 pm 定案。
4. `homework/review.php`、`course/student_course_list.php`、`portal/views/video_list.php` 等 3 处旧版对照文件待核（本轮未逐一确认 action 映射）。
5. 本清单为结构级初判；E 批次每页动工前必须按 R1 先例产出逐页「旧版结构（文件：行号）+ 新版缺口」执行清单，经 pm 确认后实施。

## 6. E0 完成记录（2026-12-08，登录页 + 学员简版 6 页）

**状态**：已验收（2026-12-08）。终验复核无异议：qa 已验证通过（`docs/QA-R1.md` §E0 :368 / §E0-b :418；登录页逐项一致、CSS 逐字节一致、130/130 锚点、8/8 token、全量 162/162 两轮全绿）；6 学员简版页属学员端，不在 R3 管理端回退范围，与 E0-b 底栏蓝色对齐不冲突；`footer-nav.css` 仅视觉 token，菜单数据与两端共用结构零改动；底栏激活态缺失为既有 action 映射问题（非阻塞，后续批次修）。

**结论**：登录页从「特殊项」移入已还原清单；§2.2 的 6 页从 b 类移入 a 类已还原清单。改动均为视觉/结构层，功能契约（表单字段、action、CSRF、错误文案、跳转、空态、入口）零改动；未 commit。

### 6.1 改动文件与 diff 概要

| 文件 | 概要 |
| --- | --- |
| `plugins/auth/views/login.php` | 按旧 `pages/login.php` 整页结构重写：`bg-icons`+15 图标 JS、`logo-icon`（有 logo 用 img，否则 `fa-graduation-cap`）、机构名、`slogan-text`「规范书写，传承文化」、账号/密码 label+placeholder、`login-btn`、`form-footer` 注册链接；保留 `$csrfErr`/`$error`/推广员回落/`$registerUrl`；视图层补小程序 web-view 桥接（`?h5=1` 例外），与旧 `renderMiniProgramNativeLoginBridge` 等价。 |
| `assets/portal/css/pages/login.css`（新增） | 从旧 `D:/xiaoke/css/pages/login.css` 原样迁移，`diff` 为空；login.php 以 `/assets/portal/css/pages/login.css?v=pages-1` 引用，HTTP 200。 |
| `plugins/homework/views/mine.php` | 去 `<style>`/body font 覆盖，改 `admin_layout_header(..., false)` + `xk-page-head/xk-card/xk-table/xk-tag/xk-empty`，接 `admin_layout_student_footer_nav()`；保留今日提交/查看详情对话/修改入口与空态。 |
| `plugins/homework/views/submit.php` | 同上，改 `xk-card/xk-form-row/xk-select/xk-input/xk-btn/xk-flash`；课程/文字说明/图片路径/视频路径字段与错误文案保留。 |
| `plugins/checkin/views/mine.php` | 同上，改 `xk-table/xk-tag`；ID/任务/周期/我的打卡数/状态/去打卡与返回任务管理保留。 |
| `plugins/checkin/views/checkin_form.php` | 同上，改 `xk-card/xk-form-row`；打卡日期 min/max、内容、图片路径与提交/返回保留；补 `Csrf::field()`（POST 路由挂 CSRF 中间件，原视图缺隐藏域会 403）。 |
| `plugins/checkin/views/record_edit.php` | 同上，改 `xk-form-row/xk-flash`；内容、图片 1-3、保存/返回、`；` 合并错误文案保留。 |
| `plugins/checkin/views/task_student.php` | 同上，改双卡 `xk-card-head/xk-list-row/xk-tag-success` 与进度条 token 变量；进行中/历史任务、计数、去打卡/查看详情与空态保留。 |

`checkin/views/tasks.php` **不在 E0 范围**：它是管理端打卡任务列表（§2.1 管理端表，旧 `checkin_task_list.php`，建议批次 E1），不属于 §2.2 学员端 6 页，故未改动。

### 6.2 自查结果

- 语法：`php -l` 7 个改动 PHP 全通过；`php v2.php install` 连续两遍均输出 17 插件、无报错。
- 登录页（8099）：GET 200；锚点全过——`bg-icons#bgIcons`、`logo-icon`/`fa-graduation-cap`、`login-title`、slogan「规范书写，传承文化」、账号 label/占位符「请输入账号」、密码 label/占位符「请输入密码」、`login-btn`、`form-footer`+「立即注册」、CSS 链接 200；`?csrf_err=1` 显示 `error-msg` 安全校验提示；错误密码显示 `error-msg` 用户名或密码错误；正确密码 POST 返回 302；小程序 UA `h5=1` 显示登录页，非 h5 显示 JSSDK 桥接页（含 `wx.miniProgram`、无登录表单）。
- 六页（8099）：逐页 GET 200，关键元素/字段锚点全过，学员菜单底栏均 5 项，均含 `xk-page-head`+`xk-card`，源码与响应均无 `<style>`/body font 覆盖。
- 探针：10/10 PASS（4 项登录/错误态/302/web-view + 6 页逐页）。
- 定向回归（8910，`OPENSSL_CONF` 已 export）：`ui_sample` 22/22、`p11b` 15/15、`p11d` 14/14。
- 全量回归（8910，`OPENSSL_CONF` 已 export）：10 套件 **162/162 全过、exit 全 0、无用例失败**（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / r_tenant 8 / ui_sample 22；日志中「FAIL XML」为微信回调协议文案，非用例失败）。
- 数据与端口：`e0_` 夹具（含会话中断遗留）及 p11b 残留测试用户已清理归零；8099 自测服务已停，8910 保留归 qa。
