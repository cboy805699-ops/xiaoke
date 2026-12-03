# CHANGES-P11c — 课程与课时域（C 域 7 action）

## 一、背景

| 项 | 内容 |
| --- | --- |
| 批次 | P11c 课程课时域（PLAN-P11 第三章 C 域；开工前精确 diff 见 `docs/DIFF-P11c.md`） |
| 范围 | 旧站 7 个 action：`course_record` / `course_record_add` / `course_recharge` / `renewal_package_edit` / `renewal_package_delete` / `class_time_list` / `hour_backup`；另有共享函数 `deductHours` / `undoDeductHours` / `checkAndSendLowLessonNotification` / `getPinyinInitial`（DIFF 勘误：`edit_class_time` 已由 P10b 覆盖，不迁） |
| 性质 | 等价迁移 + 明确差异（见第五章）；查询/写入口径逐字对齐，UI 功能性等价简化（沿用 P11b 先例，统一翻新留 P11f） |
| 新增代码 | 服务层 `plugins/course/CourseRecordService.php`；控制器 `CourseRecordController` / `CourseScheduleController` + `CourseController` 扩展 2 方法；视图 8 个（records / record_add / recharge / renewal_edit / class_times / hour_backup / hour_backup_preview / SimpleXlsx 复制）；回归 `tests/p11c_course_test.php`（22 用例） |
| 前置文档 | `docs/DIFF-P11c.md`（开工前迁移对照与决策 C1–C8） |
| 测试 | 22/22 通过（服务层 14 + HTTP 8）；全量回归 85 用例全过（详见第四章） |
| 路由 | 新增 15 条（course 插件 GET 8 + POST 7）；实测总数 239（P11b 后为 224） |

## 二、改动清单

1. **服务层 `CourseRecordService`**（~990 行，namespace `Plugin\course`）：
   - `deduct()` / `undoDeduct()`：销课与撤销闭环。`deduct()` 校验（购课、余额）保持在事务外（决策 C7），事务内锁 `users FOR UPDATE` → `used_lessons` 同步 → `course_records` 落 DEDUCT（amount=0）→ `messages`（msg_type=1，文案逐字）→ `student_points`（`reference_id` 为消课记录 id，custom 档位优先、0 不写）；commit 后发低课提醒与订阅消息（静默失败）。`undoDeduct()` 拦截链（记录不存在/非 DEDUCT/取消赠课/退费）→ 事务回退积分与 used → SYSTEM 消息。
   - `lowLessonNotify()`：剩余 ≤3 且 >0 时发 LOW_LESSON=4 消息，当日去重。`buildRechargeRemark()`：后端重算应付（活动课 `package_price/total_lessons`、续费包价+教材费、`round(...,2)`）与 remark 协议逐字（续费包/教材费/应付实付差额/备注尾缀）。
   - `hourBackupRows()`：五段聚合（main/gift/取消赠课/used/refund_used）+ 消耗先扣主课后扣赠课 + 上课日期 `n.j`/`n.j×n` 聚合；口径与旧 `hour_backup.php` 逐字一致（**注意：`used` 排除退费销课，退费单独计入 `refund_used` 并参与消耗分摊**）。
   - `deductibleStudents()` / `duplicateToday()` / `keywordSql()` / `chineseCharInitial()` / `pinyinInitials()`：销课录入学生列表与搜索。wx 访客过滤统一 `LEFT(username,3) <> 'wx_'`（旧口径，非 `NOT LIKE`）；首字母 GB2312 区间法 + 姓氏补充表，逐字迁移。
   - `getSetting()` / `setSetting()` / `pointsPresets()`、时段域 `slotLabel()` / `slotMax()` / `slotStudentsMap()` / `allSlots()` / `campusDefaultMax()` / `ensureMaxStudentsColumn()` / `ensurePendingColumns()`、`schoolName()`、`backupNum()`。
2. **控制器 `CourseRecordController`**：records / my-records（C1 双路由，共用一个 `recordsView($mode)`，学生分支只看本人记录）、record-add（批量销课 + 双 AJAX）、recharge（分页搜索 + 充值 POST + 成功明细）、hourBackup（页面 / A4 预览 / xlsx|csv 导出；HMAC 签名旁路逐字迁移旧 `hb_sig_build/verify/deny`，key 用 `ENCRYPTION_KEY`，TTL 1800s）。
3. **控制器 `CourseScheduleController`**：`class_time_list` 四写操作（add/delete/toggle/set_change_rule）+ 调课审批（approve/reject，含启用校验、`validateSlotCapacity`、逐字通知文案）+ 按日时段分组与人数弹窗数据。删除占用判断沿用 `class_time LIKE '%id%'` 模糊口径（决策 C3）。
4. **`CourseController` 扩展**：`renewalEdit()`（新建/编辑共用表单，id 为空即新建）+ `renewalDelete()`（旧 GET 写改 POST + CSRF，决策 C2）；`index()` 传 `renewal_packages` 给视图。
5. **`CoursePlugin` 路由**：`/records`(GET/POST)、`/my-records`(GET)、`/record-add`(GET/POST)、`/recharge`(GET/POST)、`/hour-backup`(GET，**不挂守卫**，见第五章)、`/class-times`(GET/POST)、`/renewal/edit`、`/renewal/edit/{id}`、`/renewal/delete/{id}`(POST+CSRF)。全部 POST 挂 `Csrf::middleware()`；课时备份无 FeatureGate（决策 C4）。
6. **视图**：`records.php`（三视角/日历/日汇总/AJAX 明细/撤销/CSV）、`record_add.php`、`recharge.php`、`renewal_edit.php`、`class_times.php`、`hour_backup.php`、`hour_backup_preview.php`（独立 A4 横向打印纸）、`SimpleXlsx.php`（从旧站原样复制，全局类）。
7. **回归测试 `tests/p11c_course_test.php`**：22 用例（服务层 14 + HTTP 8），pt_ 前缀数据 + shutdown 自清；覆盖销课/撤销/积分/低课提醒/remark/拼音/搜索/课时备份五段/可销课分桶/查重/设置/时段/7 页 GET/AJAX 闭环/充值 POST/时段 CRUD/续费包 CRUD/签名导出/学生视角双路由。

## 三、逐插件影响面

| 插件/模块 | 影响 | 说明 |
| --- | --- | --- |
| `course` | **本批主改动** | 新增 1 服务类 + 2 控制器 + 8 视图 + 15 路由；`CoursePlugin` 原路由/课程列表入口保持兼容（`list.php` 顶部增入口面板与续费包管理表）。 |
| `portal` | 复用无改动 | `MessageService::grantCourseHours` 提供充值落账与推荐佣金；其内部已 `INSERT student_courses`（唯一键 `student_course`），测试侧改用 upsert 助手避免重复插入。 |
| `student` | 1 行回跳修正 | P11c 所有视图复用 `plugins/student/views/_layout.php` 的 `student_admin_header()/footer()/flash()`（P11b 建立的管理端骨架）；兑现 P11b 遗留待办：`StudentWxController::promote_recharge` 成功回跳由旧站 `legacyUrl('course_recharge')` 改为新路由 `TenantResolver::url('course/recharge', ['student_id' => $guestId])`。 |
| `mp` | 只读引用无改动 | `MpWebView::isMp()` 控制课时备份页微信提示；充值成功后显式调 `\MiniProgramService::promoteWxGuestToFormalIfNeeded`（容错），补 `grantCourseHours` 无 `promote_wx_guest` 参数之差。 |
| `auth` / `tenant` | 无改动 | 守卫沿用 `Auth::requireRole/requireUser`；课时导出签名绑定 `tenant slug`；`TenantResolver::url()` 生成 query 风格 URL（测试显式带 `tenant=demo`）。 |
| `platform` | 无改动 | `system_settings` 读写（积分档位、调课审批开关）走既有表，无 schema 变更。 |

## 四、验证记录

1. `tests/p11c_course_test.php` **22/22**：服务层 14（销课闭环/拦截文案/自定义积分/撤销闭环/低课提醒/remark 五分支/拼音/搜索/课时备份五段/今日分桶/查重/设置/时段辅助/时段写操作）+ HTTP 8（登录/7 页 GET+关键内容/消课 AJAX 闭环/充值 POST/时段 CRUD/续费包 CRUD/签名导出旁路/C1 学生视角）。
2. 全量回归 **85 用例全过**：p11c 22 + payment 14 + referral 18 + p11a 8 + p11b 15 + r_tenant 8。payment 跑法需先 `export OPENSSL_CONF="D:/phpstudy_pro/Extensions/php/php8.2.9nts/extras/ssl/openssl.cnf"`（脚本内 `putenv` 太晚，历史已知）。
3. 路由：`php v2.php routes` 实测 239 条（P11b 后 224，+15）。
4. 全量 `php -l` 通过（course 插件服务/控制器/视图）。
5. 首轮调试修复记录（供后来者参考）：
   - `CourseRecordController::recordsView()` 的 `$baseWhere` 初始漏 `WHERE` 前缀，导致登录后页面 500；统一改为 `'WHERE ' . $where`（覆盖日历标注、分组、统计、课程统计、CSV 导出 9 处拼接）。
   - `CourseRecordService::slotStudentsMap()` 多表 join 下 `tenantAnd()` 未带别名，`tenant_id` 歧义 1052 → 改 `tenantAnd('sc')`。
   - 课时备份导出允许无会话签名访问，但 `/hour-backup` 路由曾抢挂 `Auth::requireRole(2,3)` → 无签名请求 302 而非旧版 403；已移除路由守卫，权限/签名校验全部内聚到控制器。
   - 测试侧：`grantCourseHours` 会内部插 `student_courses`，手工插入撞唯一键 → 改 upsert 助手 `ptLink()`；充值表单仅在选中学生后渲染 CSRF → 测试 GET 带 `student_id`；销课录入默认仅列今日有课学员（`show_all=0`）→ 测试带 `show_all=1`；`hourBackupRows` 的 `used` 口径与 `remain` 期望按旧站修正。

## 五、遗留影响与决策落地

- **C1 双路由**：管理端 `/course/records`（role 2,3 + `course.manage`），学生端 `/course/my-records`（requireUser + role 1；非学生 302 回 records），共用同一查询入口按视角分叉；学生视角标题「我的消课」，不出现销课录入入口。
- **C2**：`renewal_package_delete` 旧 GET 写改 POST + CSRF。
- **C3**：`class_time` 删除占用判断沿用 `LIKE '%id%'` 模糊口径（旧版有误判风险，保持等价，注释标注）。
- **C4**：`hour_backup` 不挂 FeatureGate；但导出签名旁路要求路由不带 requireRole（见第四章）。
- **C7**：`deduct()` 前置校验保持在事务外（与旧 `deductHours` 等价，不「顺手加固」以免改变报错语义），写操作在事务内。
- **UI 简化**：功能性等价、字段与 AJAX 契约逐字一致，但视觉为简版；P11f 统一后台布局时翻新。
- **测试副作用**：pt_ 数据 shutdown 自清；支付测试会写 `system_settings` 支付宝密钥（ptFixture 快照恢复）；无存量数据迁移。
- 旧站 action 双端并存期间始终可用；本批不触碰 `D:/xiaoke`。

## 六、回滚方案

- 代码：`git revert` 本批单个提交即可；15 条新路由随插件注册消失，旧站 7 个 action 仍可用。
- 数据：无 schema 变更（`max_students` 列若缺则由 `ensureMaxStudentsColumn()` 幂等 ALTER 兜底，回滚无需逆操作）；测试数据 pt_ 前缀自清，无存量数据迁移。
- 单独回滚路由守卫兼容：若需恢复旧行为，`CoursePlugin` 中 `/hour-backup` 重新挂 `Auth::requireRole(2,3)`（会让签名导出在微信跳浏览器场景失效，不推荐）。

## 七、后续

- P11d 签到核销 + 作业教务（D+E 域 12 action）；P11e 内容运营（先精确 diff）；P11f 系统设置 + 收尾（统一 admin 布局翻新、ACTION_MAP 清理、下线清单、全量回归）。
- 独立操作 D1：支付回调地址切换，待 P11a 验收后对账执行（双端并存期不动）。
- 小程序发版真机检查单 7 项（含课时备份微信跳浏览器导出场景）。
