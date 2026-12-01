# P4 变更说明：签到打卡 + 作业 + 字帖三个插件

| 项目 | 内容 |
|---|---|
| 阶段 | P4（重构总计划的第四个阶段） |
| 提交 | `c0f3a91`（2026-12-01） |
| 父提交 | `fcbecaa`（登录界面实施约定文档） |
| 变更规模 | 24 个新文件，+1188 行；无修改、无删除 |
| 影响范围 | 仅 `D:/xiaoke1`；`D:/xiaoke` 与**线上数据库表结构零改动** |
| 对应需求 | 把高频教务模块——签到打卡、作业、字帖——做成三个独立插件，跑通"教务端 + 学生端"双视角、守卫、租户隔离和功能开关 |

---

## 一、为什么要做这次变更

P3 的两个插件只覆盖"教务管理"（学员、课程），且都是单向的列表增删改。P4 选取三个**同时有教务端和学生端**的模块，验证框架能否支撑"同一插件内两种身份、两套路由、不同数据可见范围"的场景：

1. **签到打卡**：教务建任务并点评，学生在任务期内打卡；
2. **作业**：教务查看/点评提交，学生按已购课程每日提交；
3. **字帖**：教务管理字帖与字库，学生查看启用中的字帖。

三个模块各自独立成插件，互不依赖，可单独启停。本次没有改动内核、没有改动 P2/P3 代码、没有改动数据库表结构。

---

## 二、变更清单

### 2.1 新增文件（24 个，三个插件各成一套）

| 插件 | 文件 | 职责 |
|---|---|---|
| 打卡 `checkin` | `plugins/checkin/plugin.json` | 清单：功能码 `checkin.manage`、菜单「教务 / 打卡任务」 |
| 打卡 | `plugins/checkin/CheckinPlugin.php` | 入口：注册 13 条路由；教务端 `requireRole(2,3)` + `checkin.manage`，学生端 `requireUser` + `checkin.student` |
| 打卡 | `plugins/checkin/controllers/CheckinController.php` | 任务增删改/结束、记录查看/点评、学生打卡；参与人 JSON 存储、休息日校验、同日去重 |
| 打卡 | `plugins/checkin/views/`（6 个） | 任务列表、任务表单、记录列表、点评表单、我的打卡、打卡表单 |
| 作业 `homework` | `plugins/homework/plugin.json` | 清单：功能码 `homework.manage`、菜单「教务 / 作业管理」 |
| 作业 | `plugins/homework/HomeworkPlugin.php` | 入口：注册 7 条路由；教务端 `requireRole(2,3)` + `homework.manage`，学生端 `requireUser` + `homework.student` |
| 作业 | `plugins/homework/controllers/HomeworkController.php` | 提交列表/点评/删除、学生提交；点评用事务写点评表+积分表+状态 |
| 作业 | `plugins/homework/views/`（4 个） | 管理列表、点评表单、我的作业、提交表单 |
| 字帖 `copybook` | `plugins/copybook/plugin.json` | 清单：功能码 `copybook.system`、菜单「教务 / 字帖管理」 |
| 字帖 | `plugins/copybook/CopybookPlugin.php` | 入口：注册 12 条路由；教务端仅角色 3，学生端 `requireUser`，共用 `copybook.system` 开关 |
| 字帖 | `plugins/copybook/controllers/CopybookController.php` | 字帖增删改/启停、字库增删、学生列表/预览；练习文字去空白、列数行数限幅 |
| 字帖 | `plugins/copybook/views/`（5 个） | 字帖列表、表单、字库管理、打印列表、预览 |

三个插件的 `install()` 都是空操作——所需表（`checkin_tasks`、`checkin_records`、`homework_submissions`、`homework_reviews`、`copybooks`、`copybook_categories`、`copybook_char_library`）已由 `sql/schema-clean.sql` 建立，不重复建表。

### 2.2 功能码

旧库 `features` 表中以下 5 个功能码均已存在，`FeatureGate` 可直接校验，无需补种子数据：

`checkin.manage`、`checkin.student`、`homework.manage`、`homework.student`、`copybook.system`

---

## 三、改动后的关键行为

### 3.1 打卡插件（`checkin`，13 条路由）

| 路由 | 身份 | 说明 |
|---|---|---|
| `GET /checkin` | 教务/老师 | 任务列表；角色 2（老师）只看自己创建的或公共任务，带记录数与参与人数 |
| `GET/POST /checkin/create` | 教务/老师 | 新建任务：标题、起止日期、天数、参与学生（多选）、封面/示例视频 |
| `GET/POST /checkin/edit/{id}` | 教务/老师 | 编辑任务 |
| `GET /checkin/delete/{id}` | 教务/老师 | 删除任务及关联打卡记录 |
| `GET /checkin/end/{id}` | 教务/老师 | 结束任务（`status = 0`） |
| `GET /checkin/records/{id}` | 教务/老师 | 查看某任务的全部打卡记录 |
| `GET/POST /checkin/review/{id}` | 教务/老师 | 点评单条记录：评分、星级、评语 |
| `GET /checkin/mine` | 学生 | 我的打卡任务列表，显示每个任务的打卡次数 |
| `GET/POST /checkin/checkin/{id}` | 学生 | 打卡：日期、内容、图片路径 |

学生打卡校验（与旧版一致）：必须在参与人名单内；日期格式正确且在任务期内；非休息日；任务未结束且未过期；内容非空；同一任务同一天只能打卡一次。

### 3.2 作业插件（`homework`，7 条路由）

| 路由 | 身份 | 说明 |
|---|---|---|
| `GET /homework` | 教务/老师 | 提交列表，支持按状态筛选，显示获得的积分；老师只看自己授课课程的提交 |
| `GET/POST /homework/review/{id}` | 教务/老师 | 点评：内容必填，积分 0~100 |
| `GET /homework/delete/{id}` | 教务/老师 | 删除提交，同时清理点评、积分记录、关联消息 |
| `GET /homework/mine` | 学生 | 我的提交记录（最近 100 条） |
| `GET/POST /homework/submit` | 学生 | 按已购且上架的课程提交，内容必填 |

关键行为：
- 重复提交拦截：同一学生、同一课程、当天已有提交时提示"该课程今天已提交，请勿重复提交"；
- 点评用 `Db::transaction()` 包住三步——写 `homework_reviews`、先删旧积分再写 `student_points`、更新提交状态为已点评；重复点评不会重复加分；
- 删除提交时同步清理三张关联表，不留脏数据。

### 3.3 字帖插件（`copybook`，12 条路由）

| 路由 | 身份 | 说明 |
|---|---|---|
| `GET /copybook` | 教务 | 字帖列表，按状态/排序 |
| `GET/POST /copybook/create`、`/edit/{id}` | 教务 | 新增/编辑字帖：名称、分类、首字示范、练习文字、列数（2~12）、每字行数（1~8）、排序、状态 |
| `GET /copybook/delete/{id}` | 教务 | 删除字帖 |
| `GET /copybook/toggle/{id}` | 教务 | 启用/停用切换 |
| `GET /copybook/categories`、`POST /copybook/categories/add`、`GET /copybook/categories/delete/{id}` | 教务 | 字库管理：按分类查看汉字、添加（同分类去重、自动排序）、删除 |
| `GET /copybook/print` | 学生 | 打印列表：只显示启用中的字帖 |
| `GET /copybook/preview/{id}` | 学生 | 预览字帖：停用后学生立即不可访问 |

练习文字会自动去掉所有空白字符（`preg_replace('/\s+/u', '', ...)`），空内容提示"练习文字不能为空"；首字示范必填。

### 3.4 租户与权限

- 所有查询、插入、更新、删除都带 `tenant_id` 条件，跨租户数据不可见；
- 三个插件都由 P2 的守卫自动拦未登录请求（302 跳登录），由 `FeatureGate` 自动判断套餐是否开通；
- 角色分工：打卡与作业允许老师（2）和教务（3）管理；字帖仅教务（3）可管理，老师与学生只能查看；
- 视图链接全部用 `TenantResolver::url()` 生成，新旧 URL 风格下都能正确跳转；
- 路由装载后总数从 17 条增至 49 条（P4 新增 32 条）。

---

## 四、兼容性影响

| 项目 | 说明 |
|---|---|
| 旧项目 `D:/xiaoke` | 完全未改；旧入口 `index.php` 和三个模块的旧页面照常运行 |
| 线上数据库 | 本次**没有执行任何建表/改表 SQL**；测试只在共享库中增删测试记录，已全部清理（8 项残留检查均为 0） |
| 已有插件 | demo、student、course 的路由与行为不变；新插件通过独立前缀 `/checkin`、`/homework`、`/copybook` 隔离 |
| 数据库配置 | 仍通过 `XIAOKE_LEGACY_ROOT` 指向旧项目的 `modules/config.php` + `db.php`，本次未变 |
| 插件安装 | `php v2.php install` 现在列出 `checkin, copybook, course, demo, homework, student`；三个新插件的 `install()` 均为空操作 |
| 登录界面 | 本次未涉及；三个插件的未登录跳转仍指向旧站登录页，与 P2 现状一致 |

---

## 五、验证记录

| 场景 | 期望 | 实测 |
|---|---|---|
| PHP 语法检查（24 个新文件） | 全通过 | ✅ |
| `php v2.php install` | 列出 6 个插件 | ✅ |
| `php v2.php routes` | 49 条路由，P4 新增 32 条 | ✅ |
| 未登录访问三个插件 | 302 → 登录页 | ✅ |
| 教务登录访问 `/checkin`、`/homework`、`/copybook` | 200 + 标题正确 | ✅ |
| 学生登录访问 `/checkin/mine`、`/homework/mine`、`/copybook/print` | 200 + 标题正确 | ✅ |
| 学生访问 `/copybook`（教务页） | 403「无权访问」 | ✅ |
| 打卡：建任务 → 列表出现 → 学生打卡 → 教务点评（评分 95）→ 结束 → 删除 | 每步 302，数据与状态一致 | ✅ |
| 作业：提交 → 同日重复提交被拦截 → 教务点评（80 积分）→ 删除 | 点评后状态=1、积分记录=1、点评=1；删除后三表归零 | ✅ |
| 字帖：空内容校验 → 新建 → 列表出现 → 学生预览 → 停用后不可预览 → 恢复 → 字库添加 → 编辑 → 删除 | 全程符合预期 | ✅ |
| 测试数据清理 | 8 项残留检查全部为 0 | ✅ |
| 临时 Session 夹具 / 测试服务器 | 已删除 / 已停止 | ✅ |

---

## 六、配置与回滚

本次**没有新增环境变量或配置项**。回滚命令：

```bash
git -C D:/xiaoke1 revert c0f3a91
```

这是纯新增提交，回滚只会删除 `plugins/checkin/`、`plugins/homework/`、`plugins/copybook/` 三个目录，不影响内核、P2/P3 代码和数据库。也可以只移除其中某个插件目录——插件之间无依赖，单独停用不会报错。

---

## 七、已知限制与下一步

- 打卡和字帖的"图片/封面"目前只存路径字段，没有文件上传接口（表单填 URL）；需等统一上传服务。
- 打卡任务的休息日 `rest_dates` 建任务时固定为 `[]`，旧版按周配置的休息日尚未迁。
- 作业插件没有"教务发布作业"的概念，沿用旧版学生按已购课程提交的模式；作业模板/题库未迁。
- 字帖预览是文字排版预览，旧版的小程序端字帖图片生成（按格线输出图片）未迁。
- 干净库脚本仍未在真实空库上导入验证（当前数据库账号无 `CREATE DATABASE` 权限，非脚本错误），需在运维环境补验。
- 登录界面仍未重写；按第七章的约定，将来做 `auth` 插件时去掉微信登录。
- 下一步 P5：新闻/轮播/海报、预约、积分、佣金插件。
