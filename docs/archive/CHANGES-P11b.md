# CHANGES-P11b — 学员管理扩展（B 域 14 action）

## 一、基本信息

| 项 | 内容 |
| --- | --- |
| 批次 | P11b 学员管理扩展（PLAN-P11 第二章 B 域） |
| 范围 | 旧站 `pages/` 下 14 个教务 action：student_detail / student_wx_bind / student_wx_guests / student_trash / student_restore / student_destroy / student_select_course / student_edit_schedule / student_course_time / student_set_validity / student_send_reminder / student_gift_hours / student_refund / assign_teachers（`select_course_time` 为学生端页，P10b 已覆盖，移出本批） |
| 性质 | 等价迁移 + 明确差异（见第四章 D1–D8） |
| 新增代码 | 服务层 `plugins/student/StudentHourService.php`；控制器 `StudentHoursController` / `StudentScheduleController` / `StudentWxController` + `StudentController` 扩展 5 方法；视图 12 个 + 统一布局 `_layout.php`；回归 `tests/p11b_student_test.php`（15 用例） |
| 前置文档 | `docs/DIFF-P11b.md`（开工前精确 diff，迁移对照表以本文为准） |
| 测试 | 15/15 通过（服务层 9 + HTTP 6）；回归 payment 14/14、p11a_admin 8/8、referral 18/18 |
| 路由 | 新增 25 条（student 插件 GET 12 + POST 13），实测总数 224 |

## 二、改动原因

P11a 后支付域收口，教务后台剩余域中 B 域（学员管理扩展）最大且被 C/D 域依赖（退费/赠课的 remark 协议、课时流水写法被课时域与核销域复用）。先行迁移可沉淀 `StudentHourService`，供 P11c/P11d 直接调用。

## 三、新旧路由对照

| 旧 action（index.php?action=） | 新路由 | 方法 | 守卫 |
| --- | --- | --- | --- |
| student_detail&id=N | GET /student/detail/{id}；POST 取消赠课/撤销充值 | detail | role 2,3 + student.manage |
| student_trash | GET /student/trash；POST /student/trash/empty（清空） | trash / trashEmpty | role 2,3 + student.manage（POST 加 CSRF） |
| student_restore&id=N | POST /student/restore/{id}（旧 GET 改 POST） | restore | 同上 + CSRF |
| student_destroy&id=N | POST /student/destroy/{id}（旧 GET 改 POST） | destroy | role 3 + student.manage + CSRF |
| student_select_course&student_id=N | GET+POST /student/select-course | selectCourse | role 3 + student.manage + CSRF(POST) |
| student_gift_hours&id=N | GET+POST /student/gift-hours | giftHours | role 3 + **student.finance** + CSRF(POST) |
| student_refund&id=N | GET+POST /student/refund | refund | role 3 + **student.finance** + CSRF(POST) |
| student_send_reminder&id=N | GET+POST /student/send-reminder | sendReminder | role 2,3 + student.manage + CSRF(POST) |
| student_edit_schedule&student_id=N | GET(+ajax_get_schedule=1 JSON)+POST /student/edit-schedule | editSchedule | role 2,3 + student.manage + CSRF(POST) |
| student_course_time&student_id=N | GET+POST /student/course-time | courseTime | 同上 |
| student_set_validity&student_id=N | GET+POST /student/set-validity | setValidity | role 3 + student.manage + CSRF(POST) |
| assign_teachers | GET+POST /student/assign-teachers | assignTeachers | role 2,3 + student.manage + CSRF(POST) |
| student_wx_bind | GET+POST /student/wx-bind | wxBind | role 3 + student.manage + CSRF(POST) |
| student_wx_guests | GET+POST /student/wx-guests | wxGuests | 同上 |

功能码依据旧 `modules/saas/routes.php`：全部 `student.manage`，唯 `student_gift_hours` / `student_refund` 为 `student.finance`。

## 四、行为说明（含有意差异）

1. **服务层收敛**：赠课/取消赠课/撤销充值/退费的 `course_records` 写法与 `users.total_lessons` 同步收敛进 `StudentHourService`；旧五处重复实现变单一入口。`grantCourseHours` 复用 P10c `MessageService::grantCourseHours`（内含事务与推荐佣金，优于旧版无事务）。
2. **remark 协议逐字保留**：`购买课程：X（含教材费¥x）（应付¥y，实付¥z）` / `赠送课时：…` / `取消赠课 #<id>` / `退费销课：…` / `课程退费：…` / `全部退费：…`；`record_type` 1=DEDUCT / 2=RECHARGE / 3=REFUND。
3. **退费算法逐式复刻**：可退 = 实付合计 −（实付−教材费）/购买课时 × 已消主课课时（不含取消赠课与历史退费清课）；赠课清零不退钱；全部退费清剩余并禁用账户。教材费从 remark 正则 `含教材费¥x` 提取（同旧版）。
4. **D1 删除范围保持等价**：trash 清空删 10 表（users+9 关联，最终 users 不带租户条件，旧版如此）；destroy 只删 4 表——历史不一致原样保留并在此记录。
5. **D2 GET 写改 POST**：restore/destroy 由旧 GET 改 POST + CSRF；trash 清空保持 POST。
6. **D3 补 CSRF**：旧 refund 的 POST 无 token，新框架全部 POST 挂 `Csrf::middleware`。
7. **D4 去弹窗**：select_course 成功由 JS alert+location 改 flash + redirect 详情页；赠课保留两次确认语义（confirm_gift 隐藏位 + confirm）。
8. **D5 加固**：assign_teachers 轮转分配包 `Db::transaction`（旧版无事务）；round-robin 顺序（`teacherIds[i % n]`）与旧版一致。
9. **D8 转正补挂**：P10c 版 grantCourseHours 未含 `promote_wx_guest`，select_course 与 gift_hours 在控制器层显式调 `\MiniProgramService::promoteWxGuestToFormalIfNeeded`（容错，不影响入账）。
10. **微信绑定/访客**：业务全走只读引用的旧 `MiniProgramService`（approve/reject/listWxGuests/bindGuest/promote/delete 8 方法，返回 `ok` 键语义与旧版一致）；转正成功跳 `course_recharge` 暂落旧站 URL（P11c 迁移后切新路由）。
11. **排课容量**：复用 `CourseStudentService::validateSlotCapacity / slotCapacityMap`；edit_schedule 保留 AJAX JSON 端点（teacher_id/已选时段/容量 map）；course_time 仅 UPDATE 已存在行（不 INSERT，同旧版）；两页入口做 `max_students` 列 DDL 兜底（幂等）。
12. **到期提醒**：仅站内消息（sender_id=0，MSG_TYPE_SYSTEM），无短信/微信模板消息（同旧版）；详情页管理员首次查看置 `new_viewed=1`。

## 五、决策与边界

- 不动旧站文件（双端并存，旧 action 仍可用）；ACTION_MAP 属学生门户域，本批不登记教务后台 action。
- `TenantResolver::url()` 不自动追加 tenant 参数：`_r` 风格 URL 不触发旧 `action` 的会话租户恢复，测试环境须显式带 `tenant=demo`；生产走域名解析不受影响（本次测试发现并记录，框架级修复留待后续批次评估）。
- `select_course_time`（学生端选课入口）不迁移（P10b `/course/time/select` 已覆盖）。
- `modules/student_refund.php` 与 `pages/functions.php` 为死副本，未据此迁移。
- admin 统一布局骨架 `plugins/student/views/_layout.php` 本批建立（P11c–f 复用，P11f 统一翻新旧简版页）。

## 六、验证记录

1. `tests/p11b_student_test.php` 15/15：服务层 9（赠课取消闭环/消耗不可取消/撤销充值三态/退费试算含教材费样本/单课退费/全部退费/round-robin 律/回收站删表范围/限额文案）+ HTTP 6（登录/14 页 200+关键内容/赠课 POST→取消 POST 闭环/回收站恢复+彻底删除/老师角色 403/未登录 302）。
2. 回归：payment_test 14/14（OPENSSL_CONF 已设）、p11a_admin_test 8/8、referral_test 18/18。
3. 路由：`php v2.php routes` 实测 224 条（+25）。
4. 调试修复记录：路由优先级最终采用 `/student/detail/{id}` 避开通配冲突（未用裸 `/student/{id}`）；测试首次运行波及全租户学员分配，已按 `updated_at` 窗口回滚（22 users + 14 student_courses），分配用例改为快照-恢复模式；`_r` URL 内嵌 `?` 参数与租户上下文两处测试写法问题已修正。
5. 遗留影响说明：首次运行的 `emptyTrash` 用例清理了 demo 租户当时全部回收站学员（无法追溯数量），属测试副作用，后续用例已改为仅操作 pt_ 数据。

## 七、回滚方案

- 代码：revert 本批提交即可；新路由随插件注册消失，旧站 action 双端并存期间始终可用。
- 数据：本批未改表结构（`max_students` 列 P10b 已存在）；测试数据 `pt_` 前缀、shutdown 自清；无存量数据迁移。
