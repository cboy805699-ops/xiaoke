# DIFF-P11c — 课程与课时域（C 域）精确迁移对照

> 开工前逐项对照（同 DIFF-P11b 体例）。旧代码 7 页共 ~3580 行 + 共享函数域 `modules/class_time_capacity.php`（380 行）与 `deductHours`/`undoDeductHours`/`checkAndSendLowLessonNotification`（functions.php）。
> **勘误**：PLAN-P11 写「C 域 8 action」，实核旧站后 `edit_class_time`（学生端改课，index.php:140）已被 P10b `/course/time/edit/{id}`（CoursePortalController::editTime）完整覆盖（含 pending 审批分支、容量校验、通知文案逐字），**本批实际迁移 7 个 action**，与本批同源的 `select_course_time` 情形一致。

## 一、范围总览

| # | 旧 action | 旧文件（行数） | 功能码 | 守卫 | 新落位（course 插件） |
|---|---|---|---|---|---|
| 1 | `course_record` | course_record.php（1117） | course.record | 仅 requireLogin（页面内三视角分支） | GET `/course/records` + POST（AJAX 撤销）+ GET export CSV |
| 2 | `course_record_add` | course_record_add.php（676） | course.record | requireRole([2,3]) | GET+POST `/course/record-add` + 2 个 AJAX JSON |
| 3 | `course_recharge` | course_recharge.php（587） | course.recharge | requireRole([3]) | GET+POST `/course/recharge`（POST 挂 CSRF） |
| 4 | `renewal_package_edit` | renewal_package_edit.php（118） | course.manage | requireRole([3]) | GET+POST `/course/renewal/edit`（含新建，id=0） |
| 5 | `renewal_package_delete` | renewal_package_delete.php（24） | course.manage | requireRole([3]) | POST `/course/renewal/delete/{id}`（**GET 写改 POST**，同 P11b 惯例） |
| 6 | `class_time_list` | class_time_list.php（494） | course.manage | requireRole([3]) | GET+POST `/course/class-times`（POST 挂 CSRF） |
| 7 | `hour_backup` | hour_backup.php（564） | **routes.php 无映射**（仅 teacher+admin） | requireRole([2,3]) + HMAC 签名旁路 | GET `/course/hour-backup`（页面）+ `?preview=1`（A4 预览）+ `?export=xlsx/csv&sig=`（签名导出） |

已覆盖不迁：`edit_class_time` → P10b editTime；`student_select_course` / `student_course_time` → P10b / P11b。

## 二、旧页行为精要（迁移口径）

### 1. course_record（消课记录，最复杂页）
- **三视角**：学生=只看自己 DEDUCT（标题「我的消课」）；老师=自己 teacher_id 的 DEDUCT；管理=全部 DEDUCT + 筛选（teacher_id / student_id / student_search 姓名手机 LIKE / start_date / end_date）。
- **公共过滤口径**（逐字保留）：`record_type=DEDUCT AND course_id>0 AND (remark IS NULL OR (remark NOT LIKE '取消赠课 #%' AND remark NOT LIKE '%退费%'))` + `sqlTenantAnd('cr')`。
- **月日历**：当月有消课日期标注（count/hours）、上月/下月链接、年月选择器（各月标注 markedMonths，JS 弹层）；未选日时默认选本月最后有记录日。
- **日汇总卡**：按天 GROUP（管理无筛选时按 天+老师 二维分组，其余按天）；卡片含节数/学生数/记录次数/操作人角色标签。
- **AJAX 明细** `ajax_day_detail`：某天（可选 teacher）逐条明细 join 课程/学生/操作人，返回 can_undo（管理=全部；老师=仅自己录入）、sumHours、operator_label/kind。
- **AJAX 撤销** `ajax_undo_deduct`（POST+CSRF token 手动带入）：学生 403；老师仅自己录入；调 `undoDeductHours`；返回 `{ok,message}`。
- **统计区**：总节数/总次数；按课程汇总（跟随筛选，管理端折叠面板）；老师/指定老师时算提成合计（total_hours×commission_per_lesson）。
- **CSV 导出** `export=1`：BOM+`日期,学生姓名,手机号,老师,课程,课时,金额,类型`（课程空显示「课时充值」，类型固定「消课」）。

### 2. course_record_add（销课录入）
- 表单：课程（含单价/默认老师）、老师（管理可选「全部老师」=selected_teacher_id 传 0 则 operator 取当前用户；老师固定自己）、节课数（min 1）、备注。
- **AJAX 学生列表** `ajax_get_students`：按课程(+可选老师)取 student_courses join，排除 wx_ 访客；**逐生过滤**：① 该课程 RECHARGE 总和>0（买过）② 今日该课程无 DEDUCT（未销）；剩余课时=RECHARGE 总和−DEDUCT 总和（全课程口径）；标注今日有课（class_time JSON 含今日 class_times day_of_week）/「加课」标签、剩余、时段标签；按拼音首字母分组排序（GBK 区间法 getPinyinInitial + 姓氏多音字补充表，**整体照搬**）；默认只返回今日有课学生，show_all=1 返回全部。
- **AJAX 查重** `ajax_check_duplicate`：所选学生今日该课程已销者返回姓名列表（前端 alert 拦截，不阻断服务端——服务端 POST 后逐生 deductHours 自然幂等失败）。
- **POST 批量销课**：逐生调 `deductHours(sid, hours, courseId, operatorId, remark, coursePoints)`；积分档位 `student_points[sid]`（preset 或 custom，0–100 截断）；flash「操作完成：成功 X 个，失败 Y 个」→ redirect course_record。

### 3. deductHours（functions.php:2435，销课核心，旧版**无事务包裹前半段**）
1. student_courses 存在校验（未购课拒绝）；
2. 余额=RECHARGE 总和−DEDUCT 总和（全课程口径），不足拒绝；
3. 事务：FOR UPDATE 锁 users → used_lessons+=hours → INSERT course_records(amount=0, teacher_id=operatorId, remark) → 消息（title 销课通知，content `Y-m-d H:i 上了一节 X，授课老师：Y。剩余 Z 节课。`，**msg_type=MSG_TYPE_CLASS=1**）→ student_points(type='course', reference_id=record_id, description=`上课积分：X`，customPoints ?? course.course_points，>0 才写)；
4. commit 后：`checkAndSendLowLessonNotification`（剩余≤3 且>0，当日无 LOW_LESSON=4 消息才发，文案逐字）+ `SubscribeService::notifyLessonConsumed(...)`（订阅消息，静默失败）。

### 4. undoDeductHours（functions.php:2547）
拦截：记录存在（租户内）/record_type=DEDUCT/course_id>0/remark 不以 `取消赠课 #` 开头且不含 `退费`；事务：锁 used_lessons → `max(0, used−hours)` → DELETE student_points(type='course', reference_id=rid)（表缺失容错）→ DELETE course_records → 消息（title 销课已撤销，content 含课程名+节数+当前剩余 getStudentRemainingHours，msg_type=SYSTEM=3）。

### 5. course_recharge（学生充值）
- 搜索：keyword（userKeywordSql：姓名/首字母/手机号）分页 5，排除 wx_ 访客；student_id 直开弹窗（访客转正回跳场景，不在当前页则 unshift 顶部）。
- POST：校验 student/course/hours≤999/teacher 必填 → 后端重算应付（course_type=2 且有 package_price：单价=package_price/total_lessons；选续费包且包与 course+lessons 匹配：应付=包价+教材费，否则单价×课时+教材费，round 2 位）→ 实付以表单为准（负数回退应付）→ **remark 协议**：`购买课程：X` +（续费包：`（续费包：Y）`）+（教材费>0：`（含教材费¥z）`）+（实付≠应付：`（应付¥a，实付¥b）`）+（备注：` - 备注`）→ `grantCourseHours([...referral=true, promote_wx_guest=true, notify 双 true])`。
- 成功弹窗明细：内容/课时（去尾零）/单价（续费包包价折算标注）/教材费/应付/实付。
- **与新框架差异**：MessageService::grantCourseHours（P10c）无 `promote_wx_guest` 参数——照 P11b selectCourse 惯例，控制器在成功后显式调 `MiniProgramService::promoteWxGuestToFormalIfNeeded`。

### 6. renewal_package_edit / delete
edit：id=0 新建 / id>0 编辑（name/course_id/lessons/price/status，全部必填校验），成功 redirect course_list（新框架 redirect `/course`）。delete：存在校验 → 物理删除 → flash → redirect course_list；**改 POST+CSRF**。

### 7. class_time_list（上课时间管理 + 调课审批）
- 4 个写操作（POST+CSRF）：`add`（day 1–7、start<end，max_students=校区默认 getCampusClassTimeMaxStudents）；`delete`（class_time LIKE '%id%' 在用拦截——沿用旧模糊口径）；`toggle`（启停）；`set_change_rule`（system_settings `class_time_change_need_approval`，checkbox 未勾=0；ajax=1 返回 JSON 不跳转）。
- **调课审批**：pending_class_time 非空的 student_courses 列表；`approve`：申请时段须全部启用 + validateCourseTeacherSlotCapacity（teacher 取 sc.teacher_id ?: course.teacher_id）→ 更新 class_time=新 JSON、清 pending → pushClassTimeNotice(学生,『调课申请已通过』文案逐字)；`reject`：仅清 pending → 『调课申请未通过』。
- 展示：按星期分组时段卡（容纳人数 getClassTimeMaxStudents + 已排人数）、时段人数弹窗（getStudentsGroupedByClassTimeSlot 全量一次取，JS 渲染，学生名链到 student_detail）。
- DDL 兜底：ensureClassTimesMaxStudentsColumn / ensureClassTimePendingColumns（新框架 P10b ensureSchema 已含 pending 列，max_students 列需核实 schema-clean 是否已含，缺则同法兜底）。

### 8. hour_backup（课时备份，离线记账底稿）
- 范围：老师=EXISTS student_courses(sc.teacher_id=自己)；管理=全机构；均排 wx_ 访客、status≠-1。
- **课时口径**（单 SQL 五段聚合，与 getStudentHourBreakdown 同口径）：main_bought（RECHARGE 非 赠送课时/推荐奖励）、gift_bought（RECHARGE 且 赠送课时/推荐奖励）、gift_cancelled（DEDUCT 取消赠课 #）、used（DEDUCT 非取消赠课/退费）、refund_used（DEDUCT 含退费）；消耗先扣主课后扣赠课；行内展示 `total（main+gift）` 去尾零。
- **上课日期**：实际销课（排除取消赠课/退费）按天聚合，标签 `n.j`，同日多次 `×n`。
- 三个出口：页面（汇总行）、`preview=1`（独立 HTML A4 横向打印纸，机构名取校区/租户/站点名三级回退）、`export=xlsx|csv&sig=`（**HMAC 签名旁路**：绑定 user+tenant slug+过期 30min，key=ENCRYPTION_KEY，供微信跳系统浏览器无 Cookie 下载；签名仅用于导出）。xlsx 经 `modules/SimpleXlsx.php`（只读引用），日期列按文本写防吞零，表头合并单元格。

## 三、服务层复用与缺口

### 已有可复用（新框架）
| 能力 | 位置 |
|---|---|
| 课时三段口径 hourBreakdown / hourStats | CourseStudentService::hourBreakdown / StudentHourService::hourStats（与 hour_backup 聚合同口径） |
| 容量校验/容量表/时段解析与标签 | CourseStudentService::validateSlotCapacity / slotCapacityMap / timeIds / timeLabel / timeStartLabel |
| 调课开关/管理员/通知 | CourseStudentService::needApproval / adminIds / pushNotice（=pushClassTimeNotice） |
| 充值落账（事务+佣金） | MessageService::grantCourseHours（P10c） |
| 访客转正 | MpPlugin 只读 \MiniProgramService::promoteWxGuestToFormalIfNeeded |
| 订阅消息 | MpPlugin 只读 \SubscribeService（notifyLessonConsumed；loadConfig 已有先例） |
| flash / money / hours 格式化 | CourseStudentService::flashSet 等 |
| pending 列 DDL 兜底 | CoursePortalController::ensureSchema 模式 |

### 缺口（本批新建 `CourseRecordService` + course 插件内私有 helper）
1. `deduct()` / `undoDeduct()` —— 销课/撤销核心（事务口径见 §二.3/.4；MSG_TYPE_CLASS=1、MSG_TYPE_LOW_LESSON=4、MSG_TYPE_SYSTEM=3 常量入服务）；
2. `lowLessonNotify()` —— 低课提醒（当日去重）；
3. `recharge()` —— 充值应付重算 + remark 构造（含续费包分支；与 P11b selectCourse 的 remark 构造合并为一处实现，两处调用）；
4. `hourBackupRows()` —— 五段聚合 + 消耗分摊 + 上课日期聚合；
5. 时段域补齐：ensureMaxStudentsColumn（information_schema 检查+ALTER 兜底）、campusDefaultMax（campus 设置读取，campus 表未迁前按旧 SQL 直查）、slotStudentsMap（时段学生分组）、slotLabel；
6. `getSetting()/setSetting()` —— system_settings 读写（points_presets / class_time_change_need_approval 已有读；补写与 points_presets 解析）；
7. 拼音首字母排序 getPinyinInitial + compareStudentsByInitial —— **整体照搬**（GBK 区间法 + 姓氏补充表）；
8. SimpleXlsx / HMAC 签名 —— hour_backup 专用，控制器内实现（hash_hmac sha256 截 32 位，逐字对齐）。

## 四、决策点

| # | 决策 | 建议 |
|---|---|---|
| C1 | **course_record 学生视角**（「我的消课」）：旧站学生与教务同一页。新框架管理端挂 course.record 守卫；学生端另挂 `/course/my-records`（requireUser+role 1，仅渲染学生分支） | 本批一并做双路由，服务层同一查询入口按视角分叉 |
| C2 | renewal_package_delete GET 写改 POST+CSRF | ✅ 直接落实（P11b 惯例） |
| C3 | class_time delete 的在用判断沿用 `class_time LIKE '%id%'` 模糊口径（旧版如此，有误判可能但保持等价） | ✅ 保持等价，注释标注 |
| C4 | hour_backup 无 FeatureGate 映射 | 挂 requireRole(2,3) 不挂 FeatureGate，与旧一致 |
| C5 | HMAC 导出签名继续用 ENCRYPTION_KEY + tenant slug 绑定 | ✅ 逐字对齐（含 30min TTL、仅导出可用签名） |
| C6 | course_record_add 的 AJAX 契约（students/today_count/other_count、has_duplicate）逐字段保持 | ✅ 前端脚本整体照搬改 URL |
| C7 | deductHours 前半段校验在事务外（旧版行为） | 保持：校验在事务外、写操作在事务内（与旧等价，不「顺手加固」以免改变报错语义） |
| C8 | 提成合计仅老师/指定老师视角计算（isAdmin 且未筛老师不算） | ✅ 保持 |

## 五、测试计划（tests/p11c_course_test.php）

服务层（CLI，pt_ 前缀自清）：
1. deduct 闭环：购课校验 / 余额不足 / 落 DEDUCT+amount=0 / used_lessons 同步 / 消息 MSG_TYPE_CLASS 文案 / student_points（custom 档位与 course_points 回退）；
2. 低课提醒：剩余≤3 触发、当日去重、>3 不发；
3. undoDeduct：正常回退（含 used_lessons 归零下限）/ 积分扣回 / 非消课类型拒绝 / 取消赠课与退费 remark 拒绝；
4. recharge：套餐单价折算 / 续费包应付（包价+教材费）/ remark 协议逐字（含续费包片段与应付实付差异）/ hours>999 拒绝；
5. hourBackupRows：构造 main/gift/取消赠课/退费混合样本断言分摊口径与上课日期聚合（×n）；
6. class_times：add 校验 / delete 在用拦截 / toggle / set_change_rule 回环（含 ajax JSON）；
7. renewal_packages CRUD 回环。

HTTP 段（8910，服务器未启动自动跳过）：7 页 200+关键内容、record_add 双 AJAX JSON 契约、ajax_undo_deduct 闭环（带 CSRF）、recharge POST→detail 数据断言、hour_backup 导出签名有效/过期拒绝（403 文本）、CSV 导出表头断言、学生视角 my-records 200 且只见本人记录、老师越权撤销 403 语义（ok=false）。

回归：payment 14 + referral 18 + p11a 8 + p11b 15 + r_tenant 8 + 本批全量。

## 六、风险与回滚

- **course_record 是全站最复杂只读页**（三视角×日历×分组×AJAX×导出），UI 分支多，回归重点放在查询口径逐字（尤其 remark 过滤与 GROUP 维度切换）；
- deduct/undo 写 users.used_lessons 与 course_records 双处，测试用快照-恢复模式防污染真实学员（P11b 分配用例教训）；
- hour_backup 的 HMAC 依赖 ENCRYPTION_KEY 常量（旧 config 已有，新框架 boot 时已加载 config.php，可直接用）；
- 回滚：本批全部为新增路由/服务/视图，`git revert` 单提交即可，无 schema 变更（max_students 列若需 ALTER 兜底，为幂等 DDL，回滚无需逆操作）。
