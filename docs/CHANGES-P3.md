# P3 变更说明：第一个真实业务插件（学员管理 + 课程管理）

| 项目 | 内容 |
|---|---|
| 阶段 | P3（重构总计划的第三个阶段） |
| 提交 | `9ed993f`（2026-12-01） |
| 父提交 | `e2f4568`（P2 变更说明） |
| 变更规模 | 13 个文件，+1295 / -1 行 |
| 影响范围 | 仅 `D:/xiaoke1`；`D:/xiaoke` 与**线上数据库现存表结构零改动** |
| 对应需求 | 用真实业务验证插件化框架：把学员管理、课程管理做成两个可独立启停的插件，跑通守卫、租户隔离、表单校验和增删改查 |

---

## 一、为什么要做这次变更

P2 把鉴权和租户能力做进了框架，但还没有真实业务插件验证"照着样板写插件"这条路径是否真的顺畅。P3 选择学员管理和课程管理这两个最高频的教务模块，从旧页面迁移核心逻辑，验证三件事：

1. 插件是否真的互不依赖、可单独启停；
2. 新插件能否直接使用 P2 的守卫和租户上下文，不需要重复写权限判断；
3. 新库结构（`sql/schema-clean.sql`）能否支撑插件正常插入数据。

第 3 点在实施中发现了一个隐患：旧 dump 把主键、索引和自增写在独立的 `ALTER TABLE` 语句里，之前的干净库脚本只提取了 `CREATE TABLE`，导致按新库建表后没有主键/索引、`id` 不自增。本次一并修复。

---

## 二、变更清单

### 2.1 新增文件（10 个，两个插件各 5 个）

| 插件 | 文件 | 职责 |
|---|---|---|
| 学员管理 | `plugins/student/plugin.json` | 清单：名称 `student`、功能码 `student.manage`、菜单「教务 / 学员管理」 |
| 学员管理 | `plugins/student/StudentPlugin.php` | 入口：注册 6 条路由，统一挂 `requireRole(2,3)` + `FeatureGate::middleware('student.manage')`；`install()` 为空操作（复用旧表） |
| 学员管理 | `plugins/student/controllers/StudentController.php` | 列表（搜索/分页/剩余课时/关联老师）、新增、编辑、软删除；全部查询带 `tenant_id` |
| 学员管理 | `plugins/student/views/list.php`、`views/form.php` | 纯视图：列表页与表单页 |
| 课程管理 | `plugins/course/plugin.json` | 清单：名称 `course`、功能码 `course.manage`、菜单「教务 / 课程管理」 |
| 课程管理 | `plugins/course/CoursePlugin.php` | 入口：列表限老师/教务，增删改仅教务；挂 `FeatureGate::middleware('course.manage')` |
| 课程管理 | `plugins/course/controllers/CourseController.php` | 列表（含学员数）、新增、编辑、删除；有关联学员时只下架不物理删除 |
| 课程管理 | `plugins/course/views/list.php`、`views/form.php` | 纯视图：列表页与表单页 |

### 2.2 修改文件（3 个）

| 文件 | 改动内容 |
|---|---|
| `tools/build_clean_schema.py` | 除 `CREATE TABLE` 外，额外提取旧 dump 中的 `ALTER TABLE`（主键/唯一键/普通索引/`AUTO_INCREMENT`）；对旧库漏建主键的 6 张表补自增主键；去掉旧的自增值计数 |
| `sql/schema-clean.sql` | 重新生成：仍是 70 张表、零历史数据，新增 125 条 `ALTER TABLE` 语句，主键/索引/自增完整 |
| `v2.php` | CLI 增加 `php v2.php routes` 命令，一次列出所有已注册路由，便于团队调试和验收插件装载 |

---

## 三、改动后的关键行为

### 3.1 学员管理插件（`student`）

| 路由 | 说明 |
|---|---|
| `GET /v2.php?_r=student` | 列表：按姓名/手机号/用户名搜索、15 条分页、剩余课时（充值课时 − 销课课时）、关联老师/课程；关联数据一次查出，无 N+1 |
| `GET/POST /v2.php?_r=student/create` | 新增：用户名、姓名、手机号、校区、初始密码 |
| `GET/POST /v2.php?_r=student/edit/{id}` | 编辑：用户名只读，密码留空则不修改 |
| `GET /v2.php?_r=student/delete/{id}` | 软删除：`status = -1` 并写 `deleted_at`，与旧版行为一致 |

校验规则与旧版保持一致：姓名必填、手机号 `1[3-9]\d{9}`、密码至少 6 位；用户名和手机号在**同一租户内**唯一。所有 SQL 都带 `tenant_id` 条件，跨租户数据不可见。

### 3.2 课程管理插件（`course`）

| 路由 | 说明 |
|---|---|
| `GET /v2.php?_r=course` | 列表：课程类型、价格、总课时、授课老师、已关联学员数、上下架状态 |
| `GET/POST /v2.php?_r=course/create` | 新增：常规课程按课时计价（单价 > 0）；活动课程按套餐计价（套餐价 > 0） |
| `GET/POST /v2.php?_r=course/edit/{id}` | 编辑：字段与新增一致 |
| `GET /v2.php?_r=course/delete/{id}` | 有 `student_courses` 关联 → 只置 `status = 0` 下架；无关联 → 物理删除，与旧版一致 |

### 3.3 权限与租户

- 学员模块：老师（角色 2）和教务（角色 3）可访问；课程模块的写操作仅教务，老师只能看列表。
- 两个插件都挂了 `FeatureGate::middleware(...)`，套餐未开通时由 P2 的"功能未开通"页提示，无需插件自己判断。
- 菜单由 `plugin.json` 声明，自动汇总到「教务」分组；停用插件 = 移出 `plugins/` 目录，路由和菜单一起消失。
- 视图里的链接统一用 `TenantResolver::url()` 生成，在查询串路由和多租户 URL 下都能正确跳转。

### 3.4 干净库结构修复

| 项目 | 修复前 | 修复后 |
|---|---|---|
| 主键 | 只有 64 张表有 `ADD PRIMARY KEY` | 70 张表全部有；旧库漏建的 6 张日志/流水表补自增主键 |
| 索引 | 未导出（丢失） | 旧 dump 中的唯一键、普通键全部保留 |
| 自增 | 未导出（丢失），新库无法插入 | 65 张整型主键表带 `AUTO_INCREMENT`，且不继承旧计数 |
| 历史数据 | 无 | 仍然无（70 张表、零 INSERT） |

---

## 四、兼容性影响

| 项目 | 说明 |
|---|---|
| 旧项目 `D:/xiaoke` | 完全未改；旧入口 `index.php` 和旧页面照常运行 |
| 线上数据库 | 本次**没有执行任何建表/改表 SQL**，只在共享库里做了测试数据增删，且已清理；`schema-clean.sql` 的变化只影响今后新建的库 |
| 已有插件 | demo 插件路由与行为不变；新插件通过独立前缀 `/student`、`/course` 隔离 |
| 数据库配置 | 仍通过 `XIAOKE_LEGACY_ROOT` 指向旧项目的 `modules/config.php` + `db.php`，本次未变 |
| 插件安装 | `php v2.php install` 现在输出 `course, demo, student`；两个新插件的 `install()` 均为空操作，不建表 |

---

## 五、验证记录

| 场景 | 期望 | 实测 |
|---|---|---|
| PHP 语法检查（10 个新文件） | 全通过 | ✅ |
| `php v2.php install` | 安装 course / demo / student | ✅ |
| `php v2.php routes` | 列出 17 条路由（含 6 条 POST） | ✅ |
| 未登录访问 `/student` | 302 → 旧站登录页 | ✅ |
| 教务登录访问 `/student`、`/course` | 200 + 页面标题正确 | ✅ |
| 学员新增 → 列表出现 → 编辑改名 → 删除 → 列表消失 | 每步 302，数据一致 | ✅ |
| 课程新增 → 列表出现 → 编辑改名 → 删除 → 列表消失 | 每步 302，数据一致 | ✅ |
| 学员空姓名、课程空名称提交 | 200 + 表单显示对应错误 | ✅ |
| 学生角色（role=1）访问学员列表/课程新增 | 403「无权访问」 | ✅ |
| 未知路由 | 404 | ✅ |
| 干净库脚本核对 | 70 表全部有主键，users/courses 有自增 | ✅ |
| 干净库真实导入 | 能建库导入、无历史数据 | ✅ 2026-12-01 补验通过（见 `docs/SCHEMA-VERIFY.md`）；首次导入曾发现外键顺序错误，已修复 |

测试产生的学员记录（软删除后已物理删除）、课程记录、临时 Session 夹具均已清理；测试服务器已停止；git 工作区干净。

---

## 六、配置与回滚

本次**没有新增环境变量或配置项**。回滚命令：

```bash
git -C D:/xiaoke1 revert 9ed993f
```

注意：整体回滚会同时撤销干净库脚本的修复，使 `schema-clean.sql` 退回"无主键/索引/自增"的状态。如果只想撤掉业务插件、保留库脚本修复，请只删除 `plugins/student/` 和 `plugins/course/` 两个目录，不要整体 revert。

---

## 七、已知限制与下一步

- 学员列表的"剩余课时"仍按旧版口径由 `course_records` 汇总；充值/销课/退款操作本身尚未迁入插件。
- 校区（`campus_id`）目前只做表单字段存取，尚未接入旧版的校区数据范围过滤。
- 课程删除实物操作直接执行 `DELETE`，没有 recycle bin；旧版的批量删除、续费套餐、选课时间配置也未迁。
- 干净库脚本已在真实空库导入验证通过（2026-12-01 补验，详见 `docs/SCHEMA-VERIFY.md`）。
- 下一步 P4：签到、作业、字帖三个插件；建议先用 P3 的两个插件走一遍"安装 → 挂载守卫 → 菜单出现 → 验收"的完整流程，形成团队操作规范。
