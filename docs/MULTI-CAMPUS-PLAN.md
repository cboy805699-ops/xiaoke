# 多校区权限隔离改造清单（总校长 / 分校校长）

> 2026-12-17 校长提出：2 家以上校区时，总校长与分校校长看到的管理数据应不同。
> 校长裁定：① 用「账号绑定校区」区分身份；② 先出详细清单；③ 总校需要「分校区对比」视图。
> 本文是可执行的逐条改造清单，确认后按此施工。

## 一、现状结论（已核查代码与数据库）

系统骨架已为多校区准备好，缺的是「接通 + 补齐」，不是推倒重来：

| 已有能力 | 位置 / 状态 |
|---|---|
| 校区表 `tenant_campuses`（`is_head` 总校标识、分校名额 `max_branches`） | ✅ 已有 |
| 管理员账号绑定校区 `users.campus_id` | ✅ 已有 |
| 登录写 `session.campus_id`、顶部「全部校区 / 指定分校」切换器 | ✅ 已有 |
| 总校看全部、分校只看本校的判定规则 `adminMayViewAllCampuses()` | ✅ 旧站已有：`/d/xiaoke/modules/saas/CampusService.php:318` |
| 统一范围条件 `sqlScopeAnd()`（租户+校区） | ✅ 旧站已有：`/d/xiaoke/modules/saas/bootstrap.php:118` |
| `user_campus_scopes`（用户可管多校区授权表） | ⚠️ 表在、数据空、未启用 |
| 12 张业务表直接带 `campus_id` | ✅ 已有（见下表） |
| 学生主体即 `users`（role=1，含 campus_id），学时/消费经 user_id 关联 | ✅ 结构确认 |

**关键判断**：新框架（v2）里校区过滤只零星接了几处（`CoursePortalController`、
`CourseRecordController:1004`），绝大多数查询仍只按 `tenant_id`，也就是——**目前所有管理员看到的
都是全机构数据**，总校/分校的差异还没真正生效。当前租户9只有一个总校，所以问题尚未暴露。

## 二、权限身份模型（沿用现有规则，几乎零开发）

规则（与旧站 `adminMayViewAllCampuses` 完全一致）：

- 管理员（`role=3`）账号 `campus_id` 绑定**总校**（`tenant_campuses.is_head=1`）→ **总校长**：
  `session.campus_id=0`，可看全部校区、可切换任意分校、可见分校区对比视图。
- 管理员账号绑定**某个分校** → **分校校长**：`session.campus_id=该校ID`，锁定本校，
  切换器只显示本校，不能切「全部校区」。
- 账号 `campus_id=0` 的历史管理员 → 视同总校长（看全部），保持向后兼容。
- 老师（role=2）/ 学生（role=1）不参与此模型，仍按各自归属过滤（老师看自己名下学生等）。

落地动作：只需在「校区管理 → 管理员」里给账号指定所属校区，**不加字段、不加角色**。
登录初始化 `session.campus_id` 的逻辑新框架已有（`src/Auth/Auth.php:185`），核对分支即可。

## 三、数据隔离清单（核心工作量）

统一做法：在 `App\Core` 或 `plugins/system` 建一个 `CampusScope` 辅助类，提供
`and(string $alias=''): string`（返回 ` AND {alias}.campus_id = :campus_id` + 参数）
与 `whereStudent(string $alias)`（学生经 user_id 关联 users.campus_id）。
总校长 campus=0 时返回空串（不过滤），分校校长返回过滤条件。
**每条查询接这个函数，不要手写条件。**

### A 组 — 直接带 campus_id 的表（12 张，过滤最直接）

| 表 | 对应页面 / 查询点 | 改法 | 优先级 |
|---|---|---|---|
| `users`（学生 role=1） | 学生列表/详情/充值选人 `StudentController.php`、`PortalService.php`、`CourseRecordController:1004`（已接） | 学生列表查询加 campus 条件 | P0 |
| `users`（老师 role=2） | 老师管理 `SystemService.php:341,458` | 分校只看本校老师；总校看全部 | P0 |
| `courses` | 课程列表/下拉 `CourseController.php` | 按校区过滤课程与下拉 | P0 |
| `course_records` | 消课记录/统计/录入 `CourseRecordService.php`、`CourseRecordController.php` | 列表+统计加条件；录入写 campus_id | P0 |
| `student_courses` | 学生报课关联 `CourseStudentService.php`（字段：campus_id/student_id/course_id/teacher_id） | 按校区过滤 | P0 |
| `renewal_packages` | 续费包 `CourseController`/列表 | 续费包跟随主课程校区（同 §3.79 类别跟随逻辑） | P1 |
| `booking_records` | 预约 `BookingController.php` | 列表加条件 | P1 |
| `homeworks` / `homework_submissions` | 作业 `HomeworkController.php` | 列表加条件 | P1 |
| `checkin_tasks` / `checkin_records` | 打卡 `CheckinService.php` | 列表+统计加条件 | P1 |
| `mc_tasks` | 打卡辅助 `McService.php` | 列表加条件 | P2 |
| `class_notices` | 班级通知 `class_notices` | 列表加条件 | P2 |

### B 组 — 不带 campus_id，需经关联继承（重点：别漏）

| 表 / 功能 | 关联路径 | 改法 | 优先级 |
|---|---|---|---|
| `consumption_records`（学时流水，含 user_id） | user_id → users.campus_id | JOIN users 过滤；或写入时冗余 campus_id（见下方建议） | P0 |
| `recharge_records` / `transactions`（充值/流水） | user_id / member_id → users | 统计与列表按学生归属校区过滤 | P0 |
| `teacher_costs` / `teacher_salary_*`（人效成本） | teacher_id → users.campus_id | 老师人效按校区过滤 | P1 |
| `commissions` / `referral_*`（提成） | referrer_id → users | 按推广人校区过滤 | P2 |
| 招生线索（users 表 `source_id` + 字典 `lead_sources`，无独立线索表） | 线索即学生本人（users.campus_id） | 天然随学生校区隔离，无需单列；字典表全局共享即可 | P1 |
| `point_products` / `notifications` / `messages` | 多为全局配置或站内信 | 评估是否需分校区（配置类可不隔离） | P2 |

**写入侧同样要改**：新建学生/课程/消课/报课时，把 `session.campus_id`（>0 时）写入新记录的
`campus_id`；否则新数据 campus_id=0，分校校长按过滤反而看不到。这是最容易被漏掉的半边。

> 建议：给 `consumption_records`、`recharge_records` 等高频财务表**冗余一个 campus_id 字段**
> （写入时落库），统计时直接过滤，避免每次 JOIN users 的性能损耗。（可选优化，非必须）

## 四、总校「分校区对比」视图（校长明确要求）

总校长（`campus_id=0`）登录后，经营概览 / 收入统计 / 老师人效 增加「按校区」维度：

- 各校区汇总横向对比：报名人数、课耗节数、收入金额、消课人数（数据来自 A/B 组表，
  按 `campus_id` GROUP BY；无 campus_id 的表经关联补全）。
- 实现位置：`OpsReportService.php`、`TeacherEfficiencyService.php`、`P10dService.php`
  的统计 SQL 加 `GROUP BY campus_id`，视图 `ops_report` / `income_stats` 增加对比表格。
- 分校校长登录后**不显示**该对比区，只看本校数字（与身份层联动）。
- 复用现有 `.xk-*` 组件与红涨绿跌约定（财务数据用 ¥）。

## 五、边界与防越权（P0，安全第一）

1. **切换器收窄**：`_admin_layout.php` 的校区下拉改为按 `getSwitchableCampuses()` 输出；
   分校校长只能看到本校，无「全部校区」项。
2. **服务端校验**：所有 `campus/switch`、编辑/删除/导出接口，服务端校验目标记录的校区
   是否在当前管理员权限内（防手改 ID 越权），不通过返回 403。
3. **下拉数据源**：消课录入、报课、充值选人等下拉全部走隔离后的数据源
   （与刚完成的 §3.86 老师按类别过滤叠加：先校区，再类别）。
4. **导出/打印**：课时备份、报表导出同样带校区条件，防止导出全机构数据。

## 六、实施顺序建议（分阶段，每阶段可独立验收）

| 阶段 | 内容 | 依赖 | 验收标准 | 状态（2026-12-17） |
|---|---|---|---|---|
| 阶段1 | 身份层：核对登录 session、切换器收窄、服务端越权校验（第五节） | 无 | 分校校长无法切全部校区/越权访问 | ✅ 完工（p12 基座 8 用例） |
| 阶段2 | A 组 P0（学生/老师/课程/消课/报课列表+写入） | 阶段1 | 建两校区各1学生，登录分别只看本校 | ✅ 完工（读写成对，HTTP 双视角覆盖） |
| 阶段3 | B 组 P0（学时/充值/财务统计关联过滤） | 阶段2 | 分校收入/课耗统计只含本校 | ✅ 完工（统计五口径全接 CampusScope） |
| 阶段4 | 总校分校区对比视图（第四节） | 阶段2,3 | 总校看对比表、分校看不到 | ✅ 完工（income/teacher-efficiency 对比卡） |
| 阶段5 | A/B 组 P1/P2 长尾页面 + 导出 | 阶段2 | 逐页核对无全机构数据泄漏 | ✅ 完工（booking/checkin/homework/mc；未接入项已登记口径） |
| 阶段6 | 全量测试 + 租户9 双校区实测（造一个测试分校，验收后清理） | 全部 | p11c/新校区测试全绿 | ✅ 完工（p12 22/22 + 13 套回归全绿；双校区走查 22/22；清理零残留） |

## 七、结论

- 招生线索无独立表——就是学生（`users`）自带的 `source_id` 字段，天然随学生校区隔离，
  无需额外改造；`lead_sources` 是全局字典，保持共享即可。
- 清单已可直接施工，无遗留阻塞问题。

## 附：核查命令备忘（供施工时复用）

- 校区表结构：`SHOW CREATE TABLE tenant_campuses`
- 带校区字段的表：`SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='school_hdbjwl_cn' AND COLUMN_NAME='campus_id' GROUP BY TABLE_NAME`
- 旧站权限规则：`/d/xiaoke/modules/saas/CampusService.php`
- 旧站统一过滤：`/d/xiaoke/modules/saas/bootstrap.php` 的 `sqlScopeAnd()`
