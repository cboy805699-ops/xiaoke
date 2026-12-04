# CHANGES-P10c — 学生门户第三批：消息域 4 页与未读班级通知弹窗

## 一、基本信息

| 项 | 内容 |
| --- | --- |
| 阶段 | P10（学生门户 H5 全量迁移，六批）第三批 |
| 范围 | `plugins/portal/` 补消息域 4 页（消息列表 / 消息详情 / 班级通知 / 通知回执 JSON 端点）+ `portal_layout_footer()` 的学生未读通知弹窗；`ACTION_MAP` 登记 4 项；静态资产补 2 个页面 CSS |
| 路由 | 新增 7 条（GET 4 + POST 3：`/portal/message/list×2`、`/portal/message/detail/{id}×2`、`/portal/notice/student`、`/portal/notice/popup×2`），路由总数 148 → 155（沿用各批次文档增量口径） |
| 新增文件 | `plugins/portal/MessageService.php`、`plugins/portal/controllers/MessageController.php`、`plugins/portal/views/{message_list,message_detail,notice_student}.php`、`assets/portal/css/pages/{message_detail,notice_student}.css` |
| 修改文件 | `plugins/portal/PortalPlugin.php`（ACTION_MAP 4 项 + 7 条路由）、`plugins/portal/views/_layout.php`（footer 未读通知弹窗） |
| 依赖 | 与旧站共用数据库 `school_hdbjwl_cn`、同一会话；复用 P10b 的 `CourseStudentService::timeLabel()` 与 flash 键；**零表结构变更** |

## 二、改动原因

P10a 门户首页的顶栏铃铛「查看全部」、消息弹窗条目此前仍指向旧站 `message_list` / `message_detail`；旧 `renderFooter()` 的学生未读班级通知弹窗（置顶通知逐条确认）也未迁移。本批把这条学生每日高频链路迁入新框架，并把消息详情里的购买确认/拒绝、调课审核入口一并保留，确保迁移期新旧链接互跳不丢业务动作。

## 三、旧实现与新路由对照

| 旧页面（action） | 新路由 | 迁移要点 |
| --- | --- | --- |
| `message_list.php`（message_list） | `GET /portal/message/list`、`POST /portal/message/list` | 7 类筛选、未读/待确认角标、进入列表不自动标已读、全部已读、批量删除（保留待确认购买）、单条删除、跳转分页 |
| `message_detail.php`（message_detail） | `GET /portal/message/detail/{id}`、`POST /portal/message/detail/{id}` | 打开即单条标已读；购买详情+管理员确认/拒绝（幂等锁+加课时+通知）；调课申请审核入口；打卡/作业业务入口 |
| `notice_student.php`（notice_student） | `GET /portal/notice/student` | 仅充值过的学生可见；置顶/已读标记、卡片点击详情弹窗、异步写已读回执 |
| `notice_popup.php`（notice_popup） | `GET /portal/notice/popup`、`POST /portal/notice/popup` | GET 返回未读置顶通知（标题/内容 HTML 转义）；POST 幂等写 `notice_reads` 并回 `{"success":true}` |
| `renderFooter()` 未读通知弹窗 | 学生端所有门户页 footer 内嵌 | DOM/样式/交互照搬旧版，fetch 端点改为新路由；仅学生渲染，管理员/未登录无此弹窗 |

## 四、行为说明（与旧版逐条对照）

1. **未读口径**：`is_read=0` 或「`msg_type=6` 且 `extra_data` 非空」都算未读（旧 `getUnreadMessageCount`）；列表、分类角标、顶栏铃铛口径一致。
2. **已读语义**：进入列表/「查看全部」不改已读状态；仅打开详情把该条标已读；「全部已读」为显式操作。删除单条时仅本人收件箱可操作，未读消息被删才清未读缓存（旧版逐条复刻）。
3. **批量删除保护**：`NOT (msg_type=6 AND extra_data 非空)` 过滤条件保留——"待确认购买"提醒不参与批量删除；可按当前分类缩窄范围，按钮禁用/确认文案与旧版一致。
4. **消息摘要**：列表预览移除了"日期：YYYY-MM-DD"片段、把"完成了打卡任务"缩为"完成打卡"、压缩残留标点并截断 42 字；详情页正文保留日期原文（仅清理打卡/补卡措辞），与旧版两页各自规则一致。
5. **购买确认幂等**：按 `purchase_request_id`（无 ID 时回落学生+课程+课时+类型）扫描全部待确认消息，当前消息不在匹配集合即拒绝重复操作；确认前先清掉同申请所有消息的 `extra_data` 并标已读，再加课时，避免多管理员重复确认。
6. **线下加课时**：`MessageService::grantCourseHours()` 复刻旧 `grantCourseHours()` 的学生端可用子集——事务内更新 `users.total_lessons`、写 `course_records`、upsert `student_courses`、通知老师（msg_type=7）与学生（msg_type=6）；`amount>0` 时调用已迁移的 `ReferralService::processReferralCommission()`；续费包另发"续费包购买成功"通知，拒绝时发"购课申请未通过"通知。新框架 `Db::insert()` 不自动注入租户，所有写入显式带 `tenant_id`。
7. **调课/作业/打卡入口**：消息详情中的「通过并生效 / 拒绝申请」表单提交到旧站未迁移的 `class_time_list`（携带当前会话 CSRF token，新旧会话互通）；`homework_chat`、`checkin_record`、`checkin_student_records`、`student_select_course` 等入口经 `PortalPlugin::menuUrl()` 生成链接——已迁移走新路由、未迁移经 `legacyUrl()` 落旧站（带 tenant）。
8. **班级通知门控**：学生须有 `course_records` 充值记录才可见通知；`/notice/popup` 只返回 `status=1 AND is_top=1` 且未读的通知；回执按 `(notice_id, student_id)` 幂等写入；JSON 中标题/内容先做 HTML 转义（防前端误用 innerHTML）。
9. **footer 弹窗**：仅在学生登录态注入，逐条展示置顶未读通知，点「我已阅读」写回执后自动切下一条；未登录、老师、管理员页面均不渲染该弹窗，避免与旧后台通知列表冲突。
10. **权限与 CSRF**：列表/详情要求机构用户登录（管理员与老师可看购买/调课业务块）；班级通知与回执端点沿用旧版 `requireRole(ROLE_STUDENT)`（非学生 403）；所有 POST 挂 CSRF 中间件（无 token → 403），fetch 走布局注入的 `X-CSRF-Token`，表单走 `_csrf` 隐藏域。
11. **有意差异**：旧 `grantCourseHours()` 的 `MiniProgramService::promoteWxGuestToFormalIfNeeded()`（微信游客转正式）随小程序域迁移另行处理，本批不调用；管理员班级通知发布页 `notice_list.php` 不属学生 web-view 链路，留待管理端迁移；其余行为与旧版一致。

## 五、决策与边界

- 消息域归属 `portal` 插件，布局复用 `portal::_layout.php`，不新增插件；加课时与佣金结算复用已迁移的 `course` / `referral` 服务，不复制业务规则。
- 管理员侧调课审核表单仍落旧站 `class_time_list`，待该教务页迁移后再登记 `ACTION_MAP`；本批不改动旧站文件。
- 旧站 `pages/` 与 CSS 原文件只读拷贝，未修改；web-view 迁移顺序不变（P10d 个人中心/视频/公开页 → P10e 作业/字帖 → P10f 切流）。

## 六、验证记录

**自动回归 34/34 PASS**（脚本 `/tmp/p10c_test.sh`）：

| 分组 | 项数 | 结果 |
| --- | --- | --- |
| 静态资产（list-pages / message_detail / notice_student CSS） | 3 | ✅ 全过（200） |
| 未登录守卫（list / detail / notice / popup） | 4 | ✅ 全过（302 → auth/login） |
| 登录态 3 页（200 且无 PHP 错误） | 6 | ✅ 全过 |
| 列表元素（7 分类、详情链、批量/单条删除表单、csrf、标题） | 5 | ✅ 全过 |
| 详情元素（卡片/图标/返回、正文保留日期原文） | 2 | ✅ 全过 |
| 班级通知（卡片+详情弹窗、置顶标记） | 2 | ✅ 全过 |
| footer 弹窗（DOM、新路由端点、未登录不渲染） | 3 | ✅ 全过 |
| 链接映射（顶栏"查看全部"→新路由、未迁移入口→旧站） | 2 | ✅ 全过 |
| 通知 JSON（GET 合法、POST 写回执） | 2 | ✅ 全过 |
| CSRF（POST 无 token → 403） | 1 | ✅ 全过 |
| 管理员详情（登录、调课审核入口、无学生通知弹窗） | 3 | ✅ 全过 |

**写操作实测 4 项（数据已清理）**：

1. 管理员确认购买 POST → 302；同申请的学生消息与管理员消息 `extra_data` 同时清空并标已读；学生 `total_lessons` 60→61，新增 `course_records`（46 元/1 节）、老师通知（msg_type=7）与学生到账通知（msg_type=6）；详情 flash 显示"已确认购买，课时已到账（线下）"。重复 POST 被幂等锁拒绝。
2. 管理员拒绝购买 POST → 302；申请消息 `extra_data` 清空，学生收到"购课申请未通过"通知（含拒绝原因）；详情 flash 显示"已拒绝该购买申请，并通知学生"。
3. 批量已读/单条删除/一键删除 POST（type=8）→ 均 302 且数据变更正确；待确认购买消息未被批量删除；无 CSRF → 403。
4. 通知回执 POST → `{"success":true}`，置顶未读通知 GET 从 `has_unread:true` 变为 `false`；学生列表页/详情页均弹窗，管理员页无弹窗。

**数据清理**：测试消息（含自动生成的老师/学生通知）、置顶通知及回执、`course_records` 测试记录已删除；`users.id=55.total_lessons` 恢复 60，`student_courses.id=28` 恢复 `teacher_id=44`、`class_time=["4","6","7"]` 且 pending 字段清空；测试服务器已停。

## 七、回滚方案

1. 删除 `plugins/portal/MessageService.php`、`plugins/portal/controllers/MessageController.php` 与 3 个消息域视图，以及 `assets/portal/css/pages/{message_detail,notice_student}.css`。
2. 撤销 `plugins/portal/PortalPlugin.php` 中 4 条 ACTION_MAP 与 7 条路由注册；撤销 `plugins/portal/views/_layout.php` 中 footer 未读通知弹窗代码块。
3. 回退 `README.md` / `docs/CHANGELOG.md` / `docs/REFACTOR-PLAN.md` 的 P10c 段落。
4. 本批纯代码迁移、零表结构变更；回滚后旧站消息页与通知弹窗完全不受影响，历史测试数据已清理。
