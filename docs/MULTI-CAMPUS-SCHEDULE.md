# 多校区权限隔离｜施工计划

> 2026-12-17 校长指令：「多校区改造清单先列个施工计划」。
> 依据：`docs/MULTI-CAMPUS-PLAN.md`（改造清单，6 阶段）+ 校长三项裁定（账号绑定校区 / 先出清单 / 总校要分校区对比）。
> 本文件只排施工，不含业务代码改动。**每阶段独立可验收、可回滚；任一阶段验收不通过不进入下一阶段。**

## 〇、施工红线（PM 盯守）

1. **不破坏单校区现状**：租户9 当前只有总校、所有管理员 `campus_id=0`（视同总校长）。改造后他们看到的必须和现在**完全一致**——这是最重要的回归基线，阶段1~6 每次验收都要回归一次。
2. **统一封装，禁止散写**：校区条件一律走新建的 `CampusScope`，不许在查询里手写 `campus_id = ?`。现有各插件 `tenantAnd()` 是各自实现的（至少 10 处），只**追加**校区条件，不重构租户条件（避免扩大改动面）。
3. **读写成对**：任何加了读过滤的表，写入侧必须同步落 `campus_id`（否则新数据 campus=0，分校校长看不到）。
4. **每阶段提交一个原子 commit**，测试随阶段提交；出问题可单阶段回滚。
5. **测试数据即建即清**：造的分校/测试管理员/学生，验收后立即删除；不污染租户9 生产数据。

## 一、阶段总览与依赖

| 阶段 | 名称 | 依赖 | 核心交付 | 状态 |
|---|---|---|---|---|
| 1 | 身份与边界（权限地基） | 无 | 登录 session 强制绑定、切换器收窄、越权校验、`CampusScope` 基座 | ✅ 完成（c9ab252 / 2026-12-17） |
| 2 | A组 P0 核心列表 + 写入 | 1 | 学生/老师/课程/消课/报课 5 类列表与写入隔离 | ✅ 完成（38af525 / 2026-12-17） |
| 3 | B组 P0 财务与学时 | 2 | 学时/充值/流水按学生归属过滤 | 停 |
| 4 | 总校分校区对比视图 | 2、3 | 经营概览/收入/人效的按校区 GROUP BY 对比表 | 可并行后置，不阻断5 |
| 5 | P1/P2 长尾 + 导出 | 2 | 预约/作业/打卡/续费包/提成/导出等 | 可截断交付 |
| 6 | 全量回归 + 双校区实测 | 全部 | 新建校区专项测试、租户9 模拟分校端到端、清理 | 不上线 |

## 二、阶段1｜身份与边界（P0，权限地基）

**目标**：把「谁是哪个校长、能看哪些校区」先钉死，再做数据过滤。本阶段不改任何业务列表查询。

| 任务 | 文件 / 位置 | 动作 | 验收点 |
|---|---|---|---|
| 1.1 登录 session 修正 | `src/Auth/Auth.php:187-193` | 管理员登录时**无条件**按 `users.campus_id` 重置 `session.campus_id`（总校=0 / 分校=该校ID）；现有逻辑是「session 已有值就不重置」，会残留上次切换的校区，是越权入口 | 分校管理员无论之前切过什么校区，重新登录必锁本校 |
| 1.2 可切换校区数据源 | `plugins/system/SystemService.php` 新增 `switchableCampuses()`；旧站 `CampusService::getSwitchableCampuses()` 作参照 | 总校返回全部校区（含0=全部）；分校只返回本校；服务端返回列表，不靠前端藏菜单 | 分校接口查询只拿到本校一条 |
| 1.3 切换器收窄 | `plugins/portal/views/_admin_layout.php:56-107` | 当前 `$switchable` 仅按 `campusId>0` 判断、菜单硬编码「全部校区+当前校区」；改为按 1.2 结果渲染，分校不出现「全部校区」 | 分校校长页面源码与视觉均无「全部校区」项 |
| 1.4 切换动作服务端校验 | `plugins/system/controllers/SystemController.php:419`、`plugins/system/SystemService.php:974` | `campusSwitch(id)` 先查权限：目标校区须在 1.2 列表内，否则 403；禁止只靠前端 | 手改 URL `id=0`/他校ID → 403 |
| 1.5 越权访问统一校验 | 新增 `CampusScope::assertVisible(table,id)`；接入各 `edit/delete/export` 入口（先接核心5类，其余随阶段5） | 记录 `campus_id` 不在权限内 → 403 | 手改学生/课程ID跨校访问 → 403 |
| 1.6 建隔离基座 | 新建 `plugins/system/CampusScope.php`（命名空间 `Plugin\system`；跨插件 `use` 已有惯例） | 提供 `and(alias='')`→`AND alias.campus_id=:cid`（总校返回空串）、`whereStudent(alias)`、`params()`、`assertVisible()`、`writeCampus()` | 单测：campus=0 不加条件；campus=9 加条件并带参数 |
| 1.7 专项测试 | 新建 `tests/p12_campus_test.php` | 覆盖 1.1~1.6：登录锁定、切换越权403、Scope 空/非空两分支 | p12 全绿；p11 系列无回归 |

**阶段1 验收脚本**：建 1 总校管理员 + 1 分校管理员 + 1 分校；分别登录 → 总校能看到「全部校区」菜单并可切换；分校看不到、手改 URL 被拒。

> **阶段1 完工记录（2026-12-17，提交 `c9ab252`）**：
> - 1.6 基座 `plugins/system/CampusScope.php`：`and()/whereStudent()/guard()/assertVisible()/writeCampus()`，整数内联、总校空串放行、白名单表防注入。
> - 1.1 登录 `src/Auth/Auth.php`：无条件重置 `session.campus_id`；绑定总校（is_head=1）→ 0 看全部、绑定分校 → 锁本校。修复「切换后残留校区再登录」越权入口。
> - 1.2/1.3 `SystemService::switchableCampuses()/adminMayViewAll()` + `_admin_layout.php`：多校区才渲染切换菜单；总校=全部+各校区、分校=仅本校。
> - 1.4 `SystemService::campusSwitch()` 服务端鉴权：目标须在可切换列表内，手改 URL 拒绝。
> - 1.5 `CampusScope::guard()` 接入学员/课程/老师编辑删除入口；总校(campus=0)放行、分校跨校 403。
> - **展示层修正**：`PortalService::campusDisplay()` 总校 session=0 时单校区仍显示真实校区名（保持租户9现状），多校区才显示「全部校区」。
> - 验收：p12 8 用例全绿（基座两分支/可切换列表/切换越权/guard/登录重置/展示分支）；全量 14 套 225 用例通过；租户9 端到端实测单校区顶栏无变化、测试数据零残留。
> - **未做**（按计划属后续阶段）：业务列表查询的校区过滤（阶段2/3）、写入侧落 campus_id（阶段2）、分校区对比视图（阶段4）。

## 三、阶段2｜A组 P0 核心列表 + 写入

**目标**：学生/老师/课程/消课/报课——「两校区各建1学生，登录各看各的」。读与写同批改完。

| 任务 | 文件 / 位置 | 动作 | 验收点 |
|---|---|---|---|
| 2.1 学生列表 | `plugins/student/.../StudentController.php`、`plugins/portal/PortalService.php`（`CourseRecordController:1004` 已接，核对口径统一） | 列表/详情/充值选人查询接 `CampusScope`；**写入侧**新建学生落 `session.campus_id` | 总校看2人、分校A只看A校1人 |
| 2.2 老师列表 | `plugins/system/SystemService.php:341,458` | 老师管理列表按校区；新建老师落校区 | 分校只见本校老师；老师下拉不串 |
| 2.3 课程列表与下拉 | `plugins/course/controllers/CourseController.php` | 课程列表/新增/编辑下拉按校区；新建课程落校区 | 分校课程下拉无他校课程 |
| 2.4 消课记录 | `plugins/course/CourseRecordService.php`、`CourseRecordController.php`（列表+统计+录入） | 列表/统计加条件；消课录入写 `campus_id`；**与 §3.86 老师类别过滤叠加：先校区、再类别** | 消课列表不含他校；新消课记录带正确校区 |
| 2.5 报课关联 | `plugins/course/CourseStudentService.php`（`student_courses` 带 campus_id） | 报课列表/新增按校区 | 分校只见本校报课 |
| 2.6 回归 | `tests/p11b_student_test.php`、`p11c_course_test.php`、`p12_campus_test.php` | 每改一类跑一次对应套件 | 三套全绿 |

> **阶段2 完工记录（2026-12-17，提交 `38af525`）**：
> - **读过滤**：学员列表/流失预警/续费预警/回收站、老师列表、课程列表+续费包（经主课程继承）、消课列表/排行/汇总/月历（baseWhere 一处生效）、消课录入学生下拉（4 分支）、老师候选与老师筛选下拉、充值页学生/课程下拉、课时备份学生范围——全部接 `CampusScope`，仅管理员视角过滤（老师/学生不参与校区模型）。
> - **写入侧（读写成对）**：新学员未选校区→落当前校区（总校视图=总校ID，与租户9 历史数据 campus_id=4 一致）；新老师/新课程同理；报课关系 3 处写入（期初导入/绑定上课时间/消息自动报课）+ 充值记录 2 处（消息报课/推荐奖励）+ 消课主入口 + 退费/赠课 5 处——全部随**学生校区**落库（消课是学生消费行为，与操作者视图无关）。
> - **叠加口径**：消课录入老师下拉=先校区（SQL）再类别（§3.86 前端 JS），两层不打架。
> - **守卫补强**：撤销消课 AJAX 校验记录校区；跨校区详情 403。
> - **过程修正**：`MessageService`/`CourseRecordService` 的学生 SELECT 原本未取 `campus_id` 字段（写入侧会静默落错），测试暴露后已补。
> - **验收**：p12 14 用例全绿（含 4 条 HTTP 端到端：分校只见本校/跨校 403/手改切换被拒/总校长看全部）；全量 14 套 231 用例通过；租户9 单校区冒烟（学员/课程列表 200）正常，测试数据零残留。

## 四、阶段3｜B组 P0 财务与学时（关联继承，最易漏）

**目标**：不带 campus_id 的表按 `user_id → users.campus_id` 过滤；先不加字段（冗余字段作为可选优化，见 §六）。

| 任务 | 文件 / 位置 | 动作 | 验收点 |
|---|---|---|---|
| 3.1 学时流水 | `plugins/course/CourseRecordService.php` 等（`consumption_records`，含 user_id） | JOIN users 接 `whereStudent()`；列表+统计同时改 | 分校课耗统计只含本校学生 |
| 3.2 充值/流水 | 充值相关 Controller/Service（`recharge_records`、`transactions`） | 按 user_id 关联 users.campus_id；写入时保留学生校区归属 | 分校收入不含他校充值 |
| 3.3 财务汇总复核 | `plugins/portal/P10dService.php`、`OpsReportService.php` 中收入/报表 SQL | 逐条核对是否漏关联；总校仍看全校总数 | 总校数字 ≈ 改造前；分校为子集 |
| 3.4 专项测试 | `tests/p12_campus_test.php` 追加 | 两校区各充值/消课一笔，分别登录核对统计 | 全绿 |

> **阶段3 完工记录（2026-12-17，提交 `35deffb`）**：
> - **收入统计**：`SystemService::incomeStats()` 实收/退费两条查询（共用 $base）、迁移金额查询、课程字典；`incomeTrends()` 实收/退费/课耗三条聚合——全部追加 `CampusScope::and('cr')`（佣金表无 campus_id，按清单留 P2 经推荐人过滤）。
> - **运营报表**：`OpsReportService::daily()` 新增学生/课耗/课次/实收/教材费/退费/新增报课/续费笔数 8 项指标；`prepaidLiability()` 充值/消课/退费三条聚合+课程价目字典；`churnLayers()` 学员分层（sc/cr/u 三处）——全部按校区过滤。
> - **老师人效**：`TeacherEfficiencyService::report()` 老师名单+课耗聚合按校区过滤；成本行经老师列表关联自然收敛到本校（成本表无校区维度，保持租户级）。
> - **统计口径验证**：p12 追加 2 条用例（① 双校区各充值/消课，断言分校=基线+100、总校=基线+300，趋势/日报/负债/流失分层同步核；② 人效：分校只见本校老师、课耗=2课时×价目价、总校含两校老师）——16/16 全绿。
> - **回归**：全量 14 套通过（d1_acceptance 的 C-1/C-3 为 demo 库缺支付凭证的已知环境基线，与本阶段无关）；租户9 冒烟（campus=0 无过滤=改造前口径）：课耗 1426、预收负债 127688.51、流失分层 88 人，各项口径互洽，测试数据零残留。

| 4.3 测试 | `tests/p12_campus_test.php` 追加 | 双校区数据各一组，断言总校有对比、分校无 | 全绿 |

> **阶段4 完工记录（2026-12-17）**：
> - **对比数据服务**：`OpsReportService::campusBreakdown(start, end)`——新增报名/实收/退费/课耗课时/课耗金额/消课人数六指标按校区分组；口径与 incomeStats/incomeTrends 一致（DATE() 区间、迁移截止排除、「取消赠课 #/退费」备注排除）；历史 campus_id=0 归并到本租户总校；总校行排第一；仅 `mayViewAll` 且启用校区 >1 时返回数据（分校/单校区返回空，双保险）。`TeacherEfficiencyService::report()` 新增 `campus_totals`（老师/消课/课耗/成本按校区汇总，未绑校区老师归总校）。
> - **视图**：`income.php` 筛选卡下方新增「分校区对比」卡（7 列表格+合计行，¥ 整数显示，沿用 .is-record-card）；`teacher_efficiency.php` 新增分校区对比卡（含组内人效率）。两处渲染条件均为 `mayViewAll && 行数>1`，分校页面源码无对比区块。
> - **测试**：p12 追加 3 用例（对比服务分组正确性 + income 页 HTTP 双视角 + 人效页 HTTP 双视角）并强化阶段3 人效用例的 campus_totals 断言——19/19 全绿；全量 13 套通过。
> - **过程要点**：① demo 套餐未开通 `stats.income`，income 页被 FeatureGate 拦为「功能未开通」页——测试临时开通并在 shutdown 清理；② 新增报名查询曾用裸 `sc.created_at BETWEEN 日期 AND 日期` 导致当日 00:00 后记录全部漏计，改为 `DATE(sc.created_at)`（其余统计本就用 DATE() 口径，未受影响）；③ 调试脚本在 demo 库的残留数据已全部清理。

> **阶段5 完工记录（2026-12-17）**：
> - **接入范围**：预约（booking 列表/最近记录卡/提交落库/状态/删除）、打卡（checkin 列表/保存落库/学生下拉 + `guardTask()` 包裹 edit/update/delete/endTask/toggleMakeup/records/studentRecords/detail/notifyUnchecked 共 10 处）、作业（homework 列表/统计/课程下拉 + review/reviewForm/delete guard）、人工核销（mc tasks 列表/saveTask 落库 + guardTask 六入口 + 学生下拉）。
> - **口径裁决三例**：① homework/checkin/mc 管理端为 role 2,3 共用 → 校区过滤统一以 `CampusScope::isAdminView()`（role=3）为前置，老师视角不参与校区模型；② messages（按收发件人天然隔离）、class_notices（租户级广播，无 campus_id，二期再加列）、commissions/referrals（市场域，跨校区推广保持租户级）均**不接入**，只登记不改；③ 课时备份导出（hourBackup）export/preview 共用阶段2 已过滤的 `$studentWhere`，无需重复接入。
> - **基座扩展**：`CampusScope` 新增 `isAdminView()` / `whereStudentCol()` / `guardViaStudent()`；`guard()` 收紧为 `isAdminView() && !isAll() && !assertVisible()` 才拦截（老师不再被误拦，既有 role3 专属调用点行为不变）；`assertVisible` 白名单追加 `homework_submissions`、`mc_tasks`。
> - **测试**：p12 追加 3 用例（mc 写入归属与双视角列表 / 作业 stats 与跨校拒绝 / 打卡 HTTP 双视角），22/22 全绿；全量 13 套通过（d1_acceptance C-1/C-3 为已知环境基线）；租户9 单校区冒烟 12 项全过（打卡/核销/作业/预约四模块列表 200 且含本校数据、无 403 拦截页），测试数据零残留。
> - **过程要点**：① `Response::forbidden()` 为 `never`（渲染 403 并退出），CLI 内 guard 拒绝场景改用同语义的 `assertVisible()` 布尔断言；② shutdown 清理对空数组 `implode` 得 `''` 会拼出 `IN ()` 语法错误，空串判断已补；③ demo 库历史 homework_submissions 非零，总校视角统计断言改为基线+增量。

## 五、阶段4｜总校分校区对比视图（校长明确要求）

**目标**：总校看横向对比、分校看不到，与身份层联动。

| 任务 | 文件 / 位置 | 动作 | 验收点 |
|---|---|---|---|
| 4.1 对比数据服务 | `OpsReportService.php`、`TeacherEfficiencyService.php`、`P10dService.php` | 统计 SQL 加 `GROUP BY campus_id`；无校区字段的表按关联补全；输出各校报名/课耗/收入/消课人数 | 总校接口返回按校区分组数组 |
| 4.2 视图渲染 | `ops_report` / `income_stats` 对应 views | 增加对比表；仅 `CampusScope::mayViewAll()` 为真时渲染；沿用 `.xk-*` 组件、金额 ¥ 整数显示 | 分校页面源码无对比区块 |
| 4.3 测试 | `tests/p12_campus_test.php` 追加 | 双校区数据各一组，断言总校有对比、分校无 | 全绿 |

## 六、阶段5｜P1/P2 长尾与导出

按清单 A/B 组 P1/P2 逐页扫尾，顺序：续费包 → 预约 → 作业 → 打卡 → mc_tasks → 通知 → 人效成本 → 提成 → 导出。

- 每页执行同一动作：查询接 `CampusScope::and()` / `whereStudent()`；写入接 `writeCampus()`；编辑/删除接 `assertVisible()`。
- 导出（课时备份、报表）必须带校区条件——**导出是最常见的全机构数据泄漏口**。
- 配置类字典（如 `lead_sources`、积分商品）保持全局共享，不隔离（清单已确认招生线索即学生自带 source_id，无需单列）。
- 可选优化：给 `consumption_records` / `recharge_records` 冗余 `campus_id` 字段，写入落库、统计直查。**本阶段末尾再评估**，不前置——先用 JOIN 保证正确性。
- 验收：逐页用分校账号巡检，确认无他校数据。

## 七、阶段6｜全量回归 + 双校区实测 + 清理

1. 全量测试：`tests/*.php`（已知 `d1_acceptance` 2 项支付凭证 FAIL 属 demo 环境既有项，不算回归）。
2. 租户9 造测试分校：建 1 分校 + 1 总校管理员 + 1 分校管理员 + 各 1 学生/课程/消课/充值。
3. 端到端走查：按阶段1~5 验收脚本逐项重跑。
4. **测试数据清理**：删除测试分校、测试账号、测试学生/课程/记录；确认租户9 回到单校区状态、生产数据无残留。
5. 交付：更新 `MULTI-CAMPUS-PLAN.md` 状态列 + HANDOFF + 本计划勾选完成项。

> **阶段6 完工记录（2026-12-17）——多校区改造整体收官**：
> - **全量回归**：p12 校区专项 22/22 + 13 套功能回归全绿（`d1_acceptance` C-1/C-3 为 demo 库缺支付凭证的既有环境基线）。
> - **租户9 双校区实测（生产库，即建即清）**：建测试分校（id=367）+ 总校管理员(campus=0) + 分校管理员 + 两学生/两课程；经服务层报课+充值+消课，落库归属五项校验全过（student_courses/充值 record_type=2/消课 record_type=1 均随学生校区）。
> - **HTTP 端到端走查 22/22 全过**：分校管理员——学员列表只本校、跨校详情 403、本校详情 200、手改 `campus/switch?id=0` 被拒、checkin/mc/homework/booking 四长尾列表 200 且不含总校数据（「2026秋季打卡」「3222」）、income 页无对比区块；总校管理员——学员列表含两校、income 分校区对比区块含测试分校行与合计行、人效页 200。
> - **清理与零残留复查 10/10**：先子表后主表删除（course_records×3 / student_courses×2 / student_points×1 / messages×2 / users×4 / courses×2 / campuses×1，服务层衍生的积分与站内信一并清除）；五表计数恢复基线（users=100 / courses=3 / tenant_campuses=1 / student_courses=89 / course_records=643）、租户9 校区数=1（总校 id=4 完好）、无任何 P6 前缀残留。
> - **口径说明**：充值/退费流水在 `course_records`（record_type=2/3），`recharge_records` 属支付域（user_id、无 campus_id）不参与统计隔离；`student_points`/`mc_records` 等学生维度衍生表已在清理脚本中按学生 ID 扫除。
> - **多校区改造阶段1~6 全部完工**：后续观察项（commissions/referrals 市场域保持租户级、class_notices 二期加 campus_id、公开预约表单分校专属化）见阶段5 记录。

> **二期A 完工记录（2026-12-17）——班级通知分校化**：
> - **勘误**：`class_notices` 表**已有 `campus_id` 列**（历史行 campus_id=0），阶段5 登记「无列需二期加列」有误；二期A 直接利用现有列，**零 DDL**。
> - **改造范围（4 文件 +129/−7）**：`CampusScope` assertVisible 白名单加 `class_notices`；`ContentAdminService` 列表双分支加 `CampusScope::and('n')` 严格隔离、写入落 `writeCampus()`、noticeSave(update)/Delete/ToggleTop/ToggleStatus 四处加 `guard`；`MessageService` 新增 `noticeCampusAnd()` 接入 notices/unreadNotices；`PortalController::home()` 门户公开页仅展示总校广播（campus_id=0 或本租户总校）。
> - **口径裁决**：管理端=严格校区隔离（分校只见本校、总校长全见）；学生端=广播语义（本校 + 总校广播 + 历史 campus_id=0），总校长发布的通知落总校 ID、送达全部分校学生；公开门户首页=仅总校广播。
> - **测试中发现并修复的真 bug**：`noticeCampusAnd` 初版 SQL 漏总校 ID 分支（`campus_id = 0 OR campus_id = 本校`），总校广播无法送达分校学生，与设计口径不符——p12 新用例抓出后已补 `OR campus_id = {总校ID}`。
> - **验收**：p12 校区专项 **24/24 全绿**（新增 2 条二期A 用例：管理端写入归属/列表隔离/assertVisible 三向守卫 + 学生端广播口径/notices/unreadNotices）；13 套全量回归全绿（`d1_acceptance` C-1/C-3 仍为 demo 库缺支付凭证既有基线）；shutdown 清理零残留（P12 通知 0、notice_reads 无孤儿）。测试引导补载 `src/helpers.php`（全局 `e()` 此前缺失）。

> **二期B 完工记录（2026-12-17）——预约表单分校专属**：
> - **DDL（demo 库 + `sql/schema-clean.sql` 同步）**：`booking_form_fields` 加 `campus_id int unsigned DEFAULT 0`（0=全校通用，历史行自动归通用）；唯一键 `field_name` → `(field_name, campus_id)` 复合（各校区可共存同名「姓名」字段）+ `idx_campus_id`。
> - **管理端**：字段列表加 `CampusScope::and()` 严格隔离（分校只管本校字段，通用字段归总校长）；新建字段落 `writeCampus()`；edit/toggle/delete 加 `guard('booking_form_fields', …)`，批量 sort 按 `assertVisible` 逐行过滤（跨校 id 静默忽略不中断）；列表加归属徽标（通用/校区名）、编辑页加归属提示。
> - **公开提交页**：支持 `?campus={id}`（仅本租户启用校区生效，非法/缺省回退）；字段口径 `campus_id = 0 OR campus_id = {cid}`，无参仅通用字段（与改造前行为兼容）；表单回传 campus 隐藏域；提交记录：带合法 campus 落该校，否则落本租户总校（`writeCampus()` 兜底，阶段5 既有口径）。
> - **测试中发现并修复的真 bug**：`submitForm`（GET 渲染入口）初版未解析 `?campus=` 参数导致分校专属字段不显示——p12 HTTP 用例抓出后补 `resolvePublicCampus()`；另注 demo 原始通用字段 `name/phone` 必填，公开提交测试须一并携带。
> - **验收**：p12 校区专项 **26/26 全绿**（新增 2 条二期B 用例：服务层复合唯一键共存+可见性隔离；HTTP 管理隔离+公开页参数化+提交归属+跨校删除 403+总校长全见）；13 套全量回归全绿（`d1_acceptance` 仍为既有基线）；清理零残留（booking 字段/记录/校区按前缀与标记清空）。

> **二期C 完工记录（2026-12-17）——工程卫生清理**：
> - **测试口令收口**：`tests/lib.php` 新增 `\MiniT\test_pass(key, fallback)` 统一入口（环境变量 `XK_TEST_PASS_<KEY>` 优先，缺省回退原值）；`pt/p12/rt/ui` 四组字面量口令共 **42 处**（8 个用例文件）全部替换，`php -l` 全过、覆写路径实测生效。
> - **约定落档**：`docs/PLUGIN-DEVELOPMENT.md`「注意事项」追加两条——提交信息前缀规范（`feat(<域>):` / `fix(<域):` / `docs:` / `test:`，与既有提交链风格一致）与测试口令禁硬编码。
> - **验收**：受影响 9 套测试全绿（p12 26 / p11b 17 / p11c 38 / p11f 23 / p11g 12 / p11h 10 / ui 22 / r_tenant 8 / lib 语法），生产行为零改动。

> **二期B 口径修正（2026-12-17 晚，用户反馈「姓名/联系电话不显示」）**：
> - **根因一（管理端可见性）**：字段列表原用 `CampusScope::and()` 严格过滤，`campus_id=0` 的通用字段（姓名/联系电话等历史字段）在分校管理员视角整行消失。修正：列表改为 `campus_id = 0 OR campus_id = 本校`——分校可见本校+通用，通用行只读展示（操作按钮替换为「总校管理」锁标、排序禁用），操作守卫保持严格（通用字段仍仅总校长可改）。
> - **根因二（公开页写入）**：总校长新建字段原落 `writeCampus()`=总校 ID，而公开页无参口径仅认 `campus_id=0`，导致总校长新建的字段在公开页不显示。修正：新建字段落 `CampusScope::current()`——分校视图=本校，总校视图=0（全校通用）；编辑页归属提示同步。
> - **验收**：p12 26/26 全绿（新增断言：分校列表含通用字段+只读标记；总校长新建字段落 0 且无参公开页可见）；13 套全量回归全绿（d1 仍为既有基线）；demo 公开页实测姓名/联系电话/年龄/意向课程/留言五字段全部渲染。

> **二期B 增量（2026-12-17 晚，用户反馈「多选框没有作用」）——公开页补 radio/checkbox 渲染**：
> - **缺口**：公开提交页沿用旧版四类控件白名单（text/number/textarea/select/date），管理端可建 8 种类型但「单选/复选」字段在公开页不渲染（提交端 `is_array` 多值处理早已支持，仅缺控件）。
> - **修复**：`submit.php` 选项来源统一为字段级计算（课程特例 + options JSON，与 select 同源），新增 radio（单选组）/ checkbox（`name[]` 复选组）渲染分支，含回显（checkbox 历史值按「，」拆分）、必填（组内至少一项）与空选项占位。
> - **验收**：实测复选多选提交落 `钢琴，书法`（逗号连接）、单选落选中值；p12 26/26 全绿（新增渲染+提交断言）、p11e 20/20 全绿。

> **移动端表格修复（2026-12-17 晚，用户反馈「布局手机下没一屏全显示」）**：
> - **全站扫描**：Playwright 以 375/320px 视口实测 10 个管理页 + 公开页 + 门户首页——仅**作业管理**表格（8 列，443px）被外壳 `overflow:hidden` 裁死（右侧列不可见且无法滚动）；核销表格（472px）经 `.tbl-scroll` 可滑 + xk-mfit 压缩后收敛；其余页面全部一屏无溢出。
> - **修复**：`homework/manage.php` 表格外包全局 `.tbl-scroll`（`overflow-x:auto` 横滑兜底），ID/积分列加 `data-mhide`（≤720px 整列隐藏，桌面还原，xk-mobile-table.js 既有机制）；作业表保留「学生/课程/提交时间/内容/状态/操作」六列手机一屏可用。
> - **验收**：实测作业页表格容器 inner=443/326 可滚动=true、页面级无溢出；临时排查管理员即建即删零残留；p12 26/26 全绿。

> **预约表单字段调整（2026-12-17 晚，用户裁定）——下线「姓名/联系电话」**：
> - **操作**：demo 租户 `booking_form_fields` 的 name/phone 两行 `status=0`（禁用，非删除）——公开页不再显示、提交不再强制填写；管理端列表保留禁用行，随时可重新启用。零代码改动，纯数据开关。
> - **连带**：记录卡空姓名占位「未知」→「—」（fields.php / records.php），避免新预约显示误导性「未知」；历史记录仍正常显示原姓名电话。
> - **验收**：公开页实测仅剩 年龄/意向课程/留言 三字段；p12 26/26 全绿（HTTP 提交用例不受字段禁用影响）。

> **移动端「一条记录一行」全局硬规则（2026-12-17 晚，用户反馈「不要人名和老师名一个字一行」）**：
> - **排查**：Playwright 320/375/768 三宽度 × demo/租户9 × 列表+详情 22+ 页面实测，竖排现象均未复现（此前已有 xk-mfit nowrap + 长文本钳制 + 操作列 sticky 三层防护）。
> - **根治**：`admin.css` 追加手机端（≤720px）硬规则 `body.admin-backend table th/td { white-space: nowrap }`——所有管理端表格一律禁止单元格内竖排换行，超宽内容交由既有横滑容器（tbl-scroll / xk-mfit / mc-grid-wrap）兜底；桌面端不受影响，学员列表手机端仍为卡片形态。
> - **验收**：复扫脚本（因临时账号文件格式缺陷中断后改硬编码修复）双租户 × 12 路由 24/24 全 OK——无竖排单元格、无页面级溢出；临时管理员即建即删零残留。
> - **提交**：`fdf6f28`。

> **上课时段「人数/满数」形态（2026-12-17 晚，用户裁定）**：
> - **改动**：`course/views/class_times.php` 容纳列由「限 8 人 · 已排 3 人（占用 37%）」改为「3/8」（上限 0 显示「N/不限」），人数弹窗按钮同步「人数 3/8」；占用变色预警（≥90% 红 / ≥70% 橙）保留，纯百分比文字移除。
> - **验收**：实测 demo 租户渲染 12/45、11/15 等形态正确；p11c 38/38（占用率断言随新格式更新）、p12 26/26 全绿。
> - **提交**：`b7bb4b7`。

> **课程分类整体下线（2026-12-17 晚，用户裁定「回退到课程分类没有的时候」）**：
> - **范围**：应用层全撤——报课管理页类别筛选条与课程卡类别标、页头「类别」入口；课程新建/编辑「归属类别」下拉与存在性校验；续费包跟随主课程类别过滤；消课录入老师按课程类别过滤（record_add JS + 控制器）；老师管理类别筛选/任教类别标/编辑下拉/保存校验；`system/categories` 类别管理页（路由+视图+CategoryService）。
> - **保留**：`categories` 表与 `users/courses.category_id` 列及历史数据（零 DDL，将来可重启）；`tools/migrate_categories.php` 迁移脚本；copybook（字帖）字库分类为独立功能不受影响。
> - **测试**：删除 `tests/p11g_category_test.php`（专测分类）；p11c 撤 3 个分类用例（续费包跟随/老师候选过滤/消课老师过滤）。
> - **验收**：实测报课管理/老师管理/消课录入/课程新建四页均无分类 UI、`system/categories` 404；回归 p11a~h + p12 + referral 共 9 套全绿（175 用例）。
> - **提交**：`36e17d4`。

> **上课时段「名称」字段（2026-12-17 晚，用户需求：美术/音乐/书法共用同一时间段的区分）**：
> - **背景**：系统允许同一星期+起止时间重复添加多条时段（各 ID 独立、人数分开统计），但列表上无法辨认哪条属于哪个班。
> - **改动**：`class_times` 新增 `label VARCHAR(100)`（DDL + schema-clean.sql + ensureLabelColumn 幂等兜底）；添加表单加可选「名称」；列表时间列显示紫底徽标；`slotLabel()`（CourseRecordService / CourseStudentService 双处）与 `timeLabel()`（学生端我的课程、调课通知共用）均以「美术 · 周一 09:00-10:00」形式前缀；学生报课选时段（edit_schedule checkbox 与当前安排 tag）同步显示名称。
> - **验收**：实测同名时段「美术」「书法」徽标可辨；p11c 39/39（新增 label 前缀 + HTTP 落库/徽标断言）、p12 26/26 全绿。
> - **提交**：`2838fa9`。








## 八、风险登记（PM 持续跟踪）

| 风险 | 影响 | 对策 |
|---|---|---|
| 登录 session 残留校区（阶段1.1 已发现） | 分校校长可能看到全机构数据 | 无条件重置 session；专项测试覆盖「切换后再登录」 |
| 读写不成对 | 新数据 campus=0，分校看不到 | 每任务读写同批改；阶段2/3 验收必查新记录 campus_id |
| `§3.86` 类别过滤与本改造叠加 | 下拉过滤互相覆盖 | 先校区、再类别；阶段2.4 专项断言 |
| 变更面大、易漏页 | 长尾页面泄漏他校数据 | 阶段5 逐页扫尾 + 分校账号巡检；允许截断交付但需登记 |
| 校区条件散写 | 后续维护走样 | 统一 CampusScope；代码审查逐条查 `campus_id = ?` 硬编码 |
| 清理不彻底 | 测试分校污染生产 | 阶段6 清理清单逐项确认；清理后复查租户9 校区数=1 |

## 九、开工闸门（需校长确认后执行）

1. 本施工计划确认——尤其是**阶段1.1 的登录 session 强制重置**（会改变「切换后保持校区」的现有行为，改为「重新登录回到绑定校区」，这是防越权的必要收紧）。
2. 阶段4 对比视图的口径确认：报名人数 / 课耗节数 / 收入金额 / 消课人数——**是否还要加「续费金额」「线索转化率」**？（现有数据支持前者，后者需额外口径）
3. 施工顺序默认按 1→2→3→4→5→6；若校长希望先解决「两校区数据串在一起」，可只做阶段1+2 就先上线观察，阶段3+ 后续追加。
