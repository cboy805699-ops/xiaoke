# DIFF-P11d — 签到核销与作业教务批（D+E 域）精确迁移对照

> 开工前逐项对照（同 DIFF-P11b/P11c/P11e/P11f 体例）。盘点基线：旧站 `index.php` 的 `$routes` 映射（L99–236）× `modules/saas/routes.php` 功能码表（L72–99）× 新框架 `php v2.php routes`（当前 263 条）× `PortalPlugin::ACTION_MAP`（44 项，P11f 后）× `P10dService::adminDockCatalog()` × `sql/schema-clean.sql`。
> 本批承接 P11 遗留 D 域（签到与人工核销）+ E 域（作业教务）：补齐 checkin 对账侧、新建 mc（打卡辅助）全链、补 homework 管理侧缺口与入口登记。

## 一、范围总览

**PLAN 口径勘误**：`PLAN-P11.md:54` 写「D+E 域 12 action」，但同文 L34–35 实际列举 **9 个**（`checkin_student_records / checkin_task_student / checkin_record / mc_list / mc_edit / mc_view / mc_ajax / homework_grade / homework_manage`）；「12」来自 D 域「~10」+ E 域「~2」的规模估算，其中 D 域的 `checkin_task_list/add/detail` 三个已由新框架 checkin 插件覆盖（P4）。本批以实际注册与覆盖缺口为准。

| # | 旧 action | 旧文件（行数） | 功能码 / 守卫 | 新框架现状 | 本批建议 |
|---|---|---|---|---|---|
| 1 | `checkin_student_records` | checkin_student_records.php（651） | `checkin.manage` / role 2,3 | `GET /checkin/records/{id}` + `POST /checkin/review/{id}` 部分覆盖：无 student_id 维度、无缺卡日期矩阵、点评缺积分/站内信/订阅副作用 | **实迁补缺**：学生维度详情 + 全日期缺卡矩阵 + 点评副作用链 |
| 2 | `checkin_task_student` | checkin_task_student.php（154） | `checkin.student` / 登录 | `GET /checkin/mine` 部分覆盖：无进行中/历史分组、分页、进度条、已读标记 | **实迁补缺**：分组/分页/已读/进度 |
| 3 | `checkin_record` | checkin_record.php（1081） | `checkin.student` / 登录 | `GET\|POST /checkin/checkin/{id}` 部分覆盖：仅新增单图打卡；无编辑/删除/补卡/多图/通知 | **实迁补缺**：edit/delete 分支 + 多图 + 补卡 + 管理员/教师通知；登记 ACTION_MAP |
| 4 | `checkin_task_detail` | checkin_task_detail.php（545） | `checkin.manage` / role 2,3 | 无等价页；`/checkin/records/{id}` 仅原始记录列表 | **实迁**：按学生评级汇总（excellent/good/replied/rated/unrated/checked_today/rated_today）+ `notify_unchecked` 催打卡 |
| 5 | `mc_list` | mc_list.php（136） | 无映射 / role 2,3 | 无路由、无表、无代码 | **实迁**：任务列表 + status/新建入口 + 结束任务表单 |
| 6 | `mc_edit` | mc_edit.php（280） | 无映射 / role 2,3 | 无 | **实迁**：任务新增/编辑（day_score/rest_dates/notify_student） |
| 7 | `mc_view` | mc_view.php（360） | 无映射 / role 2,3 | 无 | **实迁**：成员记分表格 + 统计（days/makeup/total/miss）+ 通知开关 + 前端 JS |
| 8 | `mc_ajax` | mc_ajax.php（135） | 无映射 / role 2,3 | 无 | **实迁**：4 个 act（save_record/clear_record/toggle_notify/end_task）JSON 契约逐字 |
| 9 | `homework_grade` | homework_grade.php（11） | `homework.manage` / role 2 | 无独立路由 | **不迁**（勘误：自述废弃的纯跳转页，见下） |
| 10 | `homework_manage` | homework_manage.php（207） | `homework.manage` / role 2,3 | `GET /homework` + delete/review 部分覆盖；状态参数 `0/1` vs 旧 `pending/reviewed`，无统计卡 | **实迁补缺**：状态别名兼容 + 统计卡 + 登记 ACTION_MAP/dock |

**实迁 9 个 action**（旧文件合计 ~3119 行，含 #4 对账页）+ 1 项不迁（#9）。另补 schema：`checkin_tasks.allow_makeup/ended_at` 两列与 `mc_tasks/mc_members/mc_records` 三表（旧站靠运行时 `mcEnsureTables()` 幂等建表，新框架落 `sql/schema-clean.sql` + 启动兜底）。

**勘误 1 — `homework_grade`**：`pages/homework_grade.php:2-7` 自述「读取已不存在的 `homeworks` 表 / `score/comment/submit_time` 字段失效 / 把已批改当 status=2」，无 UI 链接指向；全文件有效代码仅 `requireRole(TEACHER)` + `setFlashMessage('success','旧版批改页已合并到「作业管理」，请使用新版批改流程')` + `redirect('homework_manage')`（L8–11）。实际批改由新框架 `GET|POST /homework/review/{id}` + `HomeworkChatService` 承担。本批不迁，仅在 ACTION_MAP 登记 `homework_grade → homework`（P11f G6 同类处理）。

**勘误 2 — `mc` 缩写**：= manual checkin（人工核销/打卡辅助）。依据 `mc_check.php:2-5`「打卡辅助模块诊断脚本」与 `modules/manual_checkin.php:4-5`「与正式打卡模块（checkin_*）完全独立」。四页均接真实数据，无 P11e `home_design` 那种硬编码空壳。

**勘误 3 — PLAN 数字**：12 → 实际列举 9 个注册 action + 3 个已覆盖项；本批扩为 10 行对照（补入 #4 `checkin_task_detail` 的对账缺口）。

## 二、旧页行为精要（迁移口径）

### 1. checkin_student_records（表 `checkin_records` / `student_points` / `messages`）
- **启动即写**：`ALTER TABLE checkin_records ADD image_path2/image_path3`（try/catch 吞异常）→ 新框架 `schema-clean.sql:59-60` 已内置，无需迁移该 DDL。
- 教师越权校验：`student_courses(student_id, teacher_id)`（L41–50）；列表 `WHERE task_id AND student_id` + 租户 + `ORDER BY checkin_date DESC`（L162–165）。
- POST 点评（L52–160）：`record_id, rating(1/2/3), score(0–100 clamp), comment` → `UPDATE checkin_records` → 清除旧 `student_points(type='checkin',reference_id)` 再按新分重插 → `messages` 打卡提醒置已读 + `invalidateUnreadMessageCache()` → `INSERT messages(extra_data={type:'checkin_review',task_id,record_id})` → `SubscribeService::notifyCheckinReview(...)` 微信订阅消息。
- `allDates` 从 `start_date` 倒推至「最新打卡日或 min(end_date,today)」（L177–199）；逐行累加 `totalScore`（L167–170）。

### 2. checkin_task_student（表 `checkin_tasks` / `checkin_records` / `messages`）
- **启动即写**：`UPDATE messages SET is_read=1 WHERE receiver_id AND msg_type=MSG_TYPE_CHECKIN`（L6–10）。
- 主 SQL 子查询 `my_checkin_count`（L16–23）；分组：`status==1 && end_date>=today && participant_students JSON 含 uid` → 进行中，其余且 `my_checkin_count>0` → 历史（L25–46）；分页 `perPage=10` + `array_slice`（L12–14,48–50）。

### 3. checkin_record（表 `checkin_records` / `student_points` / `messages`）
- **启动即写**：`ALTER checkin_records ADD image_path2/3` + `ALTER checkin_tasks ADD allow_makeup TINYINT(1) DEFAULT 1`（旧站运行时补列；新框架 `schema-clean.sql:65-82` 缺 `allow_makeup`，本批补列）。
- POST 三分支（L65–247）：`edit`（record_id/edit_content/edit_image_url1-3/edit_image1-3，经 `validateDirectUploadUrl(...,'checkin')` 或 `uploadFile(...,'checkin')`）、`delete`（`DELETE checkin_records` + `DELETE student_points(type='checkin',reference_id)`）、默认 `add`（任务期/休息日/`allow_makeup`/重复/至少 1 张图校验）。
- add 后逐条 `INSERT messages` 给全部 ADMIN 与 TEACHER：`title='学生打卡提醒'`、`extra_data={type:'checkin_submit',task_id,task_title,student_id,student_name,checkin_date}`（L191–238）；`missedDates` = `[start_date, min(today,end_date))` 内无记录且非休息日（L268–277）。
- 消息已读用 `JSON_EXTRACT(extra_data,"$.task_id")`，失败降级 `LIKE '%"task_id":N%'`（L48–60）。

### 4. checkin_task_detail（对账口径，旧 `checkin_task_detail.php:145-165`）
- `GROUP BY cr.student_id ORDER BY checkin_count DESC`：`COUNT(cr.id)`、`SUM(rating=3)` excellent、`SUM(rating=2)` good、`SUM(comment非空)` replied、`SUM(rating>0)` rated、`SUM(rating=0 OR NULL)` unrated、`SUM(checkin_date=today)` checked_today、`SUM(checkin_date=today AND rating>0)` rated_today、`MAX(created_at)` last_checkin_at、`MAX(CASE checkin_date=today)` today_checkin_at；`FROM checkin_records cr LEFT JOIN users u ON cr.student_id=u.id WHERE cr.task_id AND 租户 AND u.status=1`，教师追加 `EXISTS(student_courses sc.teacher_id=教师)`。
- 基准日 `statDate`（L18–33）：进行中且今天 ≥ start 时，从今天回溯跳过休息日并落在 `[start,end]`；否则 null 退回历史口径。名单合并 L167–255：零值初始化 → `participants` 覆盖 → 兜底仅补「未设名单老任务」或「名单内在读用户」。
- 写操作：`POST action=end_task` → `UPDATE checkin_tasks status=0`；`notify_unchecked` → 基准日未打卡学生 24h 内无 `MSG_TYPE_CHECKIN` 则发 `title='打卡提醒'`（L98–142）。筛选 `all/checked/unchecked/review`，支持 `?filter=` 深链。

### 5–8. mc 四页（表 `mc_tasks` / `mc_members` / `mc_records` / `student_points(type='manual_checkin')` / `messages`）
- **模块函数**（`modules/manual_checkin.php`，309 行）可只读复用其口径：`mcEnsureTables()` L11–103 幂等建三表（含 `notify_student` 补列 + `mc_notify_backfill` 一次性回填）；`mcRequiredDays()` L182–193 = 区间天数 − 休息日数；`mcMemberStats()` L196–227 返回 `{days,makeup,total,miss}`（`miss` = 今天「含」之前应打卡但未记录的非休息日）；`mcSyncPointsForRecord()` L249–288 清旧 `student_points(type='manual_checkin',reference_id)` → 按新分重插 → `notify_student` 开时发 `title='打卡辅助记分'` 站内信（`msg_type=MSG_TYPE_CHECKIN`、`extra_data={type:'manual_checkin',task_id,record_id}`）；`mcDeletePointsByMemberIds()` L293–306 按 member 列表联删积分。
- **mc_ajax 契约逐字**（`pages/mc_ajax.php`，公共参数 `act,task_id`，任务不存在 → `{"success":false,"message":"任务不存在"}`）：
  - `save_record`：入参 `member_id,date,score,makeup`；`score=max(0,(int)round((float)$_POST['score']))`；拦截文案逐字 `分值不正确` / `日期不正确` / `不能记录未来日期` / `成员不存在` / `该日是休息日，不需要打卡`；`date<today` 强制 `makeup=1`；写 `mc_records`（存在则 update `score/is_makeup/created_by`，否则 insert）后 `mcSyncPointsForRecord(...,true,uid)`；响应 `{"success":true,"record":{"member_id":…,"record_date":…,"score":…,"is_makeup":…}}`。
  - `clear_record`：入参 `member_id,date`；非 `Y-m-d` → `{"success":false,"message":"日期不正确"}`；先 `SELECT r.id,m.student_id FROM mc_records r INNER JOIN mc_members m …` 逐条删积分，再 `DELETE r FROM mc_records r INNER JOIN mc_members m … + 租户`；响应 `{"success":true}`。
  - `toggle_notify`：入参 `notify` → `UPDATE mc_tasks SET notify_student` → `{"success":true,"notify":0|1}`。
  - `end_task`：`UPDATE mc_tasks SET status=2,ended_at=now()` → `{"success":true}`。
  - 兜底 `{"success":false,"message":"未知操作"}`。
- **调用方**（`mc_view.php:190-210`）：`POST index.php?action=mc_ajax`，头 `X-CSRF-Token: <meta[name="csrf-token"]>`、`timeout=15000`；失败判定 `xhr.status!==200 || !res.success` → `alert((res && res.message) || '操作失败，请重试')`；`mcSaveRecord()` L283–298 / `mcClearRecord()` L300–306 / 通知开关 L311–315。前端**未调用** `end_task`（`mc_list.php:36-50` 结束任务走普通表单 `POST do=end`）。
- **勘误**：`mc_ajax.php:4` 注释漏列 `toggle_notify`；`mc_edit.php:24` 已 `max(0,round())`，L41 `$dayScore<0 → 1.0` 为不可达分支。
- **无功能码**：`modules/saas/routes.php` 全表无 `mc_*`，`FeatureGate::requireActionFeature()` 对 mc 不生效；新框架同理只挂角色守卫。

### 9. homework_manage（表 `homework_submissions` / `homework_reviews` / `student_points` / `messages`）
- 教师课程范围 `SELECT c.id,c.name FROM courses c WHERE c.teacher_id AND status=1` + 租户；管理员取全部（L11–22）。
- POST `action=delete_submission` + `submission_id`（L24–51）：越权校验 `course_id` 在本师课程内；级联 `DELETE homework_reviews` / `DELETE student_points(student_id,type='homework',reference_id)` / `DELETE messages WHERE extra_data LIKE '%"submission_id":N%'` / `DELETE homework_submissions`。新框架 `HomeworkController::delete` L106–124 级联范围一致，但为 **GET 触发**且无 CSRF。
- 列表 SQL（L71–80）含 `earned_points = (SELECT SUM(points) FROM homework_reviews WHERE submission_id=hs.id)`；筛选 `course_id>0` → 精确，否则教师课程 `IN(...)`；`status=pending → hs.status=0`、`reviewed → hs.status=1`（L54–68）。新框架 `HomeworkController::index` L25–34 用 `0/1` 原生值，需兼容旧别名。统计 `total/pending/reviewed` 按行累加（L82–93），新框架无统计卡。

## 三、服务层复用与缺口

### 已有可复用（新框架 / 旧函数只读）
| 资产 | 位置 | 用途 |
|---|---|---|
| `checkin_records` 多图列 / `is_makeup` | `sql/schema-clean.sql:52,59-60` | #3 补卡/多图无需 DDL |
| `uploadFile` / `validateDirectUploadUrl` | 旧 `modules/functions.php`（P11f 已引入启动链） | #3 edit/add 图片直传与校验 |
| `SubscribeService::notifyCheckinReview` | 旧 `modules/saas/SubscribeService.php` | #1 点评订阅消息 |
| `mcEnsureTables` / `mcRequiredDays` / `mcMemberStats` / `mcSyncPointsForRecord` / `mcDeletePointsByMemberIds` | 旧 `modules/manual_checkin.php:11,182,196,249,293` | #5–8 口径来源（表结构照搬，逻辑等价重写） |
| `P10dService::tenantAnd()` | `plugins/portal/P10dService.php` | 跨插件租户条件（HomeworkChatService 已用） |
| `CourseRecordService::flashSet/flashGet` | `plugins/course/CourseRecordService.php` | 提示与分页闪存（P11c 先例） |
| `FeatureGate::middleware` 角色默认子集 | `src/Tenant/FeatureGate.php:134-139` | `checkin.manage/student`、`homework.manage/student` 已在册 |

### 缺口（本批新建，拟落位）
1. **`plugin.json` + 路由**：扩展 checkin 插件（+6 路由：student-records / task-detail / record-edit / record-delete / notify-unchecked / export）与 homework 插件（+1 路由：manage 状态别名）；新建 `mc` 插件（plugin.json + McPlugin.php，4 页 + 1 ajax 路由，仅角色守卫）。
2. **服务层**：新建 `CheckinService.php`（学生维度记录 + 缺卡矩阵 + 点评副作用链 + 对账聚合 + 催打卡）、`McService.php`（三表 CRUD + 积分同步 + 统计 + ajax 四 act）、`HomeworkService.php`（统计卡 + 状态别名 + 级联删除收敛）；不重写旧七牛签名。
3. **schema**：`sql/schema-clean.sql` 补 `checkin_tasks.allow_makeup TINYINT(1) DEFAULT 1`、`checkin_tasks.ended_at DATETIME NULL`；新增 `mc_tasks/mc_members/mc_records` 三表 DDL（照搬旧 `mcEnsureTables()`，含 `notify_student` 列与唯一键）；`sql/schema-excluded.md` 登记说明。
4. **ACTION_MAP / dock 登记**：`checkin_student_records / checkin_record / checkin_task_list / checkin_task_detail / checkin_task_add / homework_manage / homework_grade / mc_list / mc_edit / mc_view` 十项切新路由；dock「打卡任务」「作业管理」两项改指新路由；`plugins/portal/views/message_detail.php:198,234,243` 三处 `legacyUrl(checkin_*)` 改 `TenantResolver::url()`；`HomeworkChatController.php:32,54` 的 `menuUrl('index.php?action=homework_manage')` 改新路由。
5. **CSRF 补齐**：checkin 全部 POST 路由（当前 `CheckinPlugin.php:26,28,33,37` 均无 CSRF）与 homework `index/review/delete/submit` 的 POST 挂 `Csrf::middleware()`；mc ajax 前端 `X-CSRF-Token` 契约保留（旧站全局 csrfProtect 等价）。
6. **状态口径**：`checkin_tasks.status` 结束值旧 `end_task` 写 `2`、新 `endTask` 写 `0`；本批按 C7 先例保持**新框架既有口径 `0`，不擅自改**（在 CHANGES 逐条标注差异）；`homework_manage` 的 `pending/reviewed` 由新控制器做别名兼容映射。

## 四、决策点（用户已拍板：D1/D2/D4/D6 按建议，D3/D5/D7 保守处理）

| # | 决策 | 建议（✅ = 已按此落地） |
|---|---|---|
| D1 | `checkin_task_detail` 对账页不在 PLAN 列举的 9 个 action 内，但其聚合与 `notify_unchecked` 是 P11d「补齐对账侧」的核心，是否纳入本批 | ✅ **纳入**（#4），否则 P11d 目标落空；旧文件 545 行，口径已逐字盘点 |
| D2 | mc 三表新增 DDL（历史批均无 schema 变更） | ✅ **本批加**：照搬旧 `mcEnsureTables()`，并保留启动 `SHOW TABLES` 兜底（兼容未跑迁移的存量租户）；不用运行时 CREATE（避免 P11c `ensureMaxStudentsColumn` 那样的重复 DDL） |
| D3 | `checkin_tasks.status` 结束值不一致（新 0 / 旧 mc 2 / 旧 checkin_task_detail 0） | ✅ **保持新框架现状 0**（C7 等价语义优先，不引入数据迁移）；在 CHANGES 标注 mc 独立用 2 |
| D4 | 多图与补卡：新 `CheckinController::checkin` 仅单图、无 `is_makeup`；旧站 add/edit/delete 三分支 | ✅ **本批补齐** edit/delete 与多图/补卡，复用 P11c 已引入的 `uploadFile/validateDirectUploadUrl`；不重写上传服务 |
| D5 | `homework_grade` 勘误处理 | ✅ **不迁页面**，只在 ACTION_MAP 登记 `homework_grade → homework`，与 P11e `home_design`、P11f `upload_settings` 同类处理 |
| D6 | mc 前端资源（`mc_view.php` 内联 JS ~170 行；无独立 `mc.js`） | ✅ **服务端全迁 + 前端按旧内联 JS 逐字移植到新视图**，不重写记分表格算法（F3 先例） |
| D7 | mc 无功能码（旧站 FeatureGate 不校验） | ✅ **只挂 `Auth::requireRole(2,3)`**，与旧站权限等价（G3 先例）；不新增 `mc.*` 功能码 |

## 五、测试计划（`tests/p11d_checkin_test.php`，拟）

**服务层**：checkin 学生维度记录 + `allDates` 缺卡矩阵（含休息日/end_date 钳制）；点评副作用链（rating clamp / student_points 重插 / messages 已读与新增 / extra_data 契约）；对账聚合十字段逐项断言（含教师 EXISTS 过滤）；`notify_unchecked` 24h 去重；mc 三表 CRUD + `mcRequiredDays/mcMemberStats` 五字段 + `mcSyncPointsForRecord` 清旧插新 + `notify_student` 开关 + `mc_ajax` 四 act 响应 JSON 逐字（含 5 条拦截文案）；homework 状态别名 `pending/reviewed` + 统计卡 + 级联删除。

**HTTP 段（8910）**：登录即可用（D7 无功能码）→ 9 页 GET 200 + 统一导航、checkin 两写闭环（点评/打卡编辑删除）、mc ajax 四 act multipart/JSON 闭环、homework 管理 POST 删除闭环、ACTION_MAP 十项不再回落旧站、未登录 302 / 越权 403、CSRF 中间件覆盖。

## 六、风险与回滚

- **风险 1**：mc 三表 DDL 与存量租户数据——旧站靠 `mcEnsureTables()` 运行时建表，存量库可能已有表且带历史数据；新 DDL 用 `CREATE TABLE IF NOT EXISTS` + `SHOW COLUMNS` 补列，不覆盖数据；测试用独立 `pt_` 前缀 + shutdown 自清。
- **风险 2**：checkin 点评副作用链漏写任一项会导致积分/消息不一致——按 C7 先例把校验放事务外、写操作放事务内，测试逐字段断言。
- **风险 3**：`checkin_task_detail` 对账聚合口径复杂（基准日回溯/名单合并/教师 EXISTS）——测试固定日期构造数据，避免依赖 `date('N')`。
- **风险 4**：ACTION_MAP 登记十项后，`canAccessAction()` 对无功能码 action 直接放行（D7）——保留角色守卫，不引入越权。
- **回滚**：本批为新增服务/路由/视图 + schema 增量 DDL + ACTION_MAP/dock 登记，建议按「checkin 补缺 / mc 全链 / homework + 入口清理」分三提交；`git revert` 可独立回退代码，DDL 为 additive 不影响回滚（旧站仍保留表与数据）。
