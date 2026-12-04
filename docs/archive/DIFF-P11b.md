# DIFF-P11b — 学员管理扩展 精确迁移对照（开工前 diff）

> 口径：旧站 `index.php?action=<action>`（`modules/saas/index.php` + 顶层 `index.php` 双入口同 action 名）× 新框架 `php v2.php routes` 实测（199 条）。
> 本文档为 P11b 实施基线，验收后并入 `CHANGES-P11b.md` 第三章。

## 一、结论概览

- PLAN-P11 估「B 域 ~15 action」，精确 diff 后为 **15 个旧 action，其中 1 个已被覆盖，实际需新迁移 14 个**。
- `select_course_time` 是**学生端**页（`requireRole(ROLE_STUDENT)`），P10b 已迁为 `GET /course/time/select`，**移出本批**。
- 新框架 student 插件现有 4 条路由（list / create / edit / delete-软删 status=-1），本批全部为**增量扩展**，复用 `Auth::requireRole(2,3)` + FeatureGate 守卫。
- 共享逻辑：7 项可直接复用已有服务，5 项需新建（核心是赠课/撤销/退费的 remark 协议与 `course_records` 流水写法）。

## 二、逐项迁移对照表

| # | 旧 action | 旧文件(行数) | 功能码 | 旧权限 | 新路由（拟） | 方法 | 状态 | 写表（旧） |
|---|---|---|---|---|---|---|---|---|
| 1 | `student_detail` | student_detail.php (366) | student.manage | teacher+admin | `GET /student/{id}` | GET+POST(取消赠课/撤销充值) | **新增** | users, course_records×2, messages（经共享函数，含事务） |
| 2 | `student_wx_bind` | student_wx_bind.php (140) | student.manage | admin | `GET+POST /student/wx-bind` | POST op=approve/reject | **新增** | 经 MiniProgramService（审批/拒绝绑定申请） |
| 3 | `student_wx_guests` | student_wx_guests.php (186) | student.manage | admin | `GET+POST /student/wx-guests` | POST op=delete/promote/bind | **新增** | 经 MiniProgramService（删除/转正/绑定访客） |
| 4 | `student_trash` | student_trash.php (93) | student.manage | teacher+admin | `GET /student/trash` + `POST /student/trash/empty` | GET+POST(delete_all) | **新增** | 清空循环删 10 表（users+9 关联，见 §4-D1） |
| 5 | `student_restore` | student_restore.php (30) | student.manage | teacher+admin | `POST /student/restore/{id}` | ~~GET~~（旧版 GET 写，新版改 POST） | **新增** | users.status=-1→1；前置 PlanLimits 人数校验 |
| 6 | `student_destroy` | student_destroy.php (30) | student.manage | admin | `POST /student/destroy/{id}` | ~~GET~~（旧版 GET 写，新版改 POST） | **新增** | 删 student_courses/course_records/messages/users（仅 4 表，见 §4-D1） |
| 7 | `student_select_course` | student_select_course.php (300) | student.manage | admin | `GET+POST /student/select-course` | POST 购课 | **新增** | users, course_records, student_courses, messages×2 + 佣金 + 访客转正（经 grantCourseHours） |
| 8 | `select_course_time` | select_course_time.php (99) | —（学生端） | student | `GET /course/time/select` | GET | ✅ **已覆盖（P10b）**，移出本批 | 无 |
| 9 | `student_edit_schedule` | student_edit_schedule.php (401) | student.manage | teacher+admin | `GET+POST /student/edit-schedule` + `GET /student/edit-schedule/ajax` | POST+GET(ajax JSON) | **新增** | student_courses（UPDATE/INSERT 二路径）；需已购校验；时段容量校验 |
| 10 | `student_set_validity` | student_set_validity.php (169) | student.manage | admin | `GET+POST /student/set-validity` | POST valid_from/until | **新增** | student_courses（空串转 NULL） |
| 11 | `student_send_reminder` | student_send_reminder.php (159) | student.manage | teacher+admin | `GET+POST /student/send-reminder` | POST title/content | **新增** | messages（sender_id=0，MSG_TYPE_SYSTEM） |
| 12 | `student_gift_hours` | student_gift_hours.php (355) | **student.finance** | admin | `GET+POST /student/gift-hours` | POST gift/cancel | **新增** | 经 grantCourseHours + messages×2 + cancelAdminGiftHours（事务） |
| 13 | `student_refund` | student_refund.php (451；modules/ 同副本死代码) | **student.finance** | admin | `GET+POST /student/refund` | POST refund_course/refund_all | **新增** | 两个事务块：course_records×2/student_courses/users/messages；全部退费禁用账户 |
| 14 | `assign_teachers` | assign_teachers.php (152) | student.manage | teacher+admin | `GET+POST /student/assign-teachers` | POST assign | **新增** | users.teacher_id + student_courses.teacher_id 循环更新（旧版无事务） |
| 15 | `student_course_time` | student_course_time.php (252) | student.manage | teacher+admin | `GET+POST /student/course-time` | POST class_time/teacher | **新增** | 仅 UPDATE student_courses（不 INSERT）；容量校验失败 flash+redirect |

> 路由注意：新增 `GET /student/{id}`（详情）与既有 `GET /student/create`、`GET /student/edit/{id}` 并存，注册顺序须保证具体段优先（实施时以 `php v2.php routes` + curl 验证）。

## 三、服务层：复用与缺口

### 3.1 可直接复用（已存在，零改动或极小改动）

| 旧函数/机制 | 新框架现状 |
|---|---|
| `getStudentHourBreakdown`（课时四项统计） | ✅ `CourseStudentService::hourBreakdown()`（P10b 全量复刻） |
| `validateCourseTeacherSlotCapacity` / `getCourseTeacherSlotCapacityMap` | ✅ `CourseStudentService::validateSlotCapacity()` / `slotCapacityMap()`（P10b） |
| `ensureClassTimesMaxStudentsColumn`（DDL 兜底） | ✅ P10b 已在 `CoursePortalController` 落同款 ALTER |
| `grantCourseHours`（购课/赠课核心） | ✅ `MessageService::grantCourseHours()`（P10c；含事务+佣金，优于旧版无事务；remark 由调用方传入可承载教材费语义） |
| `MiniProgramService` 8 个绑定/访客方法 | ✅ MpPlugin 只读引用旧 `modules/saas/MiniProgramService.php`，可直接调用（approveBindRequest/rejectBindRequest/listWxGuests/bindGuestToStudent/promoteWxGuestToFormalIfNeeded/deleteWxGuest 等） |
| `setFlashMessage`/`redirect`/`renderHeader` | ✅ 各插件等价物（flash helpers、视图布局） |
| `sqlTenantAnd` | ✅ 新框架统一 `tenant_id = ?` + `TenantResolver::id()` |

### 3.2 需新建（本批主要工作量，建议集中到 `plugins/student/StudentHourService.php`）

| 缺口 | 用于 | 要点 |
|---|---|---|
| `cancelAdminGiftHours`（取消赠课，事务） | detail #1、gift_hours #12 | UPDATE users.total_lessons 扣回 + INSERT course_records(DEDUCT, remark=`取消赠课 #<id>`) + INSERT messages |
| `revokeRechargeHours`（撤销充值，事务） | detail #1 | UPDATE users + DELETE course_records(指定 id) + INSERT messages |
| `isAdminGiftRecord` / `isGiftCancelRecord` / `getCancelledGiftMap` / `isGiftHoursRemark` | detail #1、gift_hours #12 | remark 协议判定（`赠送课时%`/`推荐奖励%`/`取消赠课 #%`） |
| `getCourseRecords`（课时流水查询） | detail #1 | 含三值 record_type 与 remark 分类展示 |
| `getStudentRemainingHours/TotalPurchased/TotalDeducted` | trash #4、reminder #11、gift #12 | 可由 hourBreakdown 派生或独立实现（保持旧口径） |
| 退费结算算法 | refund #13 | 可退=实付−单价×已消主课−教材费（remark 正则提教材费）；单课/全部两路径各自事务 |
| `PlanLimits::canCreateStudent` 等价 | restore #5 | 读 tenants.max_students 对比在校学员数（新框架尚无该类，P8 仅内联同步限额） |
| 随机轮转分配 | assign_teachers #14 | 无老师学员 round-robin 分给在职老师，双表 UPDATE |
| `renderPagination` 等价 | trash #4 | 或按新框架列表页既有分页写法 |

### 3.3 remark 协议（跨 5 处共享，必须原样保留，供 P11c/P11d 继续依赖）

- `购买课程：X（含教材费¥x）（应付¥y，实付¥z）`（select_course）
- `赠送课时：…`（gift_hours）
- `取消赠课 #<记录id>`（cancelAdminGiftHours）
- `退费销课：…` / `课程退费：…` / `全部退费：…`（refund）
- `record_type`：RECHARGE(充值/赠课) / DEDUCT(销课/清课) / REFUND(退费)

## 四、有意差异与决策点

| # | 项 | 旧版行为 | 新版处置（建议） |
|---|---|---|---|
| D1 | 删除范围不一致 | trash 清空删 10 表；destroy 只删 4 表（少 homework/points/video/checkin/notice/referrals） | **保持等价**（不趁机"修复"，避免与旧站回收站数据状态分叉）；在 CHANGES 记录该历史不一致 |
| D2 | GET 写操作 | restore/destroy 用 GET 执行（旧站靠 csrfGetActions+confirm JS 兜底） | **改 POST**（新框架惯例），入口按钮改表单 |
| D3 | refund 无 CSRF | 旧版 POST refund_course/refund_all 无 token，仅靠 confirm | **补 CSRF**（新框架 POST 一律挂） |
| D4 | select_course 成功反馈 | 页内 JS alert 后跳 detail | 改 flash + redirect（行为等价，去掉 JS 弹窗） |
| D5 | assign_teachers 循环写无事务 | 逐条 UPDATE users+student_courses | **加 Db::transaction 包裹**（纯加固，失败全回滚，不改变成功态行为） |
| D6 | wx_bind/guests 的 DDL 副作用 | 页面入口调 ensureWxBindTable/ensureMpOpenidColumn | 沿用（幂等 DDL，MpPlugin 已有同款兜底则不重复） |
| D7 | student_detail 的 new_viewed 清零 | 管理员首次查看 UPDATE users.new_viewed=1 | 等价保留 |
| D8 | gift_hours 转正参数 | grantCourseHours(promote_wx_guest=true) | P10c 版服务未含该参数：gift/购课两页如需保留转正语义，在控制器层显式调 `MiniProgramService::promoteWxGuestToFormalIfNeeded`（等价） |

## 五、测试计划（`tests/p11b_student_test.php`）

1. **服务层**：gift→cancel 闭环（total_lessons 扣回 + DEDUCT 记录 + 消息）；revoke_recharge 删除流水；refund 单课/全部（金额算法断言：含教材费样本）；restore 受 PlanLimits 限制分支。
2. **HTTP**：admin 登录态遍历 14 页 GET 200 断言；POST 各写操作（带 CSRF）后库态断言；未登录 302；teacher 角色访问 admin-only 页（wx-bind/wx-guests/select-course/set-validity/gift/refund/destroy）应 403 或 redirect。
3. **容量**：edit-schedule / course-time 超容量拒绝分支。
4. 测试数据自造自清（`pt_` 前缀惯例）。

## 六、风险

| 风险 | 缓解 |
|---|---|
| 退费金额算法复杂（remark 正则、三种清课口径） | 用例覆盖含教材费/赠课/历史退费混合样本；算法独立成服务方法便于断言 |
| trash 清空物理删除 10 表不可逆 | 新版加二次确认 + 保留旧版逐表删除顺序；不引入新表 |
| `/student/{id}` 与既有路由冲突 | 实施第一步先 curl 验证路由优先级 |
| `student.finance` 功能码 | 旧站同源功能码（plans/features 表已有），上线前抽一租户验证 FeatureGate 放行 |
