# CHANGES-P11d — 签到核销与作业教务批（D+E 域）

> 详档体例同 `CHANGES-P11a/b/c/f`。开工前精确 diff 见 `docs/DIFF-P11d.md`（commit `5de157f`）。
> 本批落地 D1/D2/D4/D6 建议项、D3/D5/D7 保守项，均为用户拍板。

## 一、背景

- P11 遗留域中 D 域（签到与人工核销）+ E 域（作业教务）尚未迁移。PLAN-P11 写「12 action」，精确盘点后勘误为：正文列举 9 个注册 action + 3 个已覆盖 checkin action；补入对账页 `checkin_task_detail` 后实迁 **9 个 action**（旧文件约 3119 行）+ 1 项不迁。
- 新框架已有 checkin 插件（P4：任务/记录/点评/学生打卡）与 homework 插件（P4/P10e：列表/点评/提交/对话/编辑），但均为**部分覆盖**：checkin 缺学生维度、缺卡矩阵、点评副作用链与对账聚合；homework 缺统计卡与旧状态别名；mc（manual checkin，人工核销）三表/路由/代码**完全没有**。
- `mc` 缩写经旧站 `mc_check.php` 与 `modules/manual_checkin.php` 确认 = 人工核销/打卡辅助，与正式 checkin 模块完全独立。

## 二、改动清单

| # | 改动 | 文件 | 说明 |
|---|---|---|---|
| 1 | schema 增量 DDL | `sql/schema-clean.sql` | `checkin_tasks` 补 `allow_makeup`/`ended_at` 两列；新增 `mc_tasks`/`mc_members`/`mc_records` 三表（含唯一键 `uk_task_student`/`uk_member_date`） |
| 2 | 签到服务层 | `plugins/checkin/CheckinService.php`（新建） | 学生维度记录 + 缺卡矩阵 + 点评副作用链（积分/站内信/提醒已读/订阅）+ 对账十字段聚合 + 基准日回溯 + 名单合并 + 催打卡 + 打卡三分支 |
| 3 | mc 服务层 | `plugins/mc/McService.php`（新建） | 三表 CRUD + 启动兜底 `ensureTables()` + `requiredDays`/`memberStats` + 积分同步 `syncPointsForRecord` + `mc_ajax` 四 act 逐字契约 |
| 4 | 作业服务层 | `plugins/homework/HomeworkService.php`（新建） | 状态别名 `pending/reviewed → 0/1` + 统计卡 + 级联删除（教师越权校验） |
| 5 | checkin 控制器扩展 | `plugins/checkin/controllers/CheckinController.php` | 新增 8 方法：`studentRecords`/`taskStudent`/`detail`/`notifyUnchecked`/`recordEditForm`/`recordEdit`/`recordDelete` 等 |
| 6 | mc 插件 | `plugins/mc/{plugin.json,McPlugin.php,controllers/McController.php,views/{list,edit,view}.php}`（新建） | 8 路由（4 页 + 编辑/结束/ajax）；D6 前端按旧 `mc_view.php` 内联 JS/CSS 逐字移植，未重写记分表格算法 |
| 7 | checkin 视图 | `plugins/checkin/views/{student_records,task_student,detail,record_edit}.php`（新建） | 教师学生维度、学生任务视图、对账页、多图编辑 |
| 8 | homework 补缺 | `plugins/homework/controllers/HomeworkController.php`、`views/manage.php` | 状态别名兼容 + 三数统计卡 |
| 9 | CSRF 补齐 | `plugins/checkin/CheckinPlugin.php` | 原 `store/update/review/checkin` 四个 POST 补挂 `Csrf::middleware()`；新 POST 全部挂 CSRF |
| 10 | 入口清理 | `plugins/portal/PortalPlugin.php`、`P10dService.php` | ACTION_MAP 登记 10 项（checkin×5 + homework×2 + mc×3），dock 加「打卡辅助」；`checkin_task_list`/`homework_manage` 自动切新路由，message_detail 三处与 HomeworkChatController 两处经 `menuUrl` 自动切换 |
| 11 | 回归脚本 | `tests/p11d_checkin_test.php`（新建） | 14 用例：服务层 11 + HTTP 3（页面 GET / mc ajax 闭环 / CSRF） |

## 三、逐插件影响面

| 插件 | 改动 | 影响 |
|---|---|---|
| `checkin` | 服务层新建 + 8 路由 + 4 视图 + POST 挂 CSRF | 原 P4 主链路由/契约不变；新增路由均走 `checkin.manage`/`checkin.student` 原功能码 |
| `mc` | 全新插件 | D7：只挂 `Auth::requireRole(2,3)`，无功能码（与旧站 FeatureGate 不校验 mc 等价）；`plugin.json` 的 `feature` 留空 |
| `homework` | 服务层新建 + 列表控制器/视图微调 | `status` 参数现接受 `pending`/`reviewed` 字符串别名（旧站口径），原 `0`/`1` 继续有效 |
| `portal` | ACTION_MAP +10、dock +1 | 原 `legacyUrl` 入口经 `menuUrl` 自动切新路由；`homework_grade` 只登记入口不迁页面（D5） |
| `system`/`course`/`student` | 无改动 | — |

## 四、验证记录

| 项 | 结果 |
|---|---|
| `php -l` 全量新增/改动文件 | 通过 |
| `tests/p11d_checkin_test.php`（服务器在线） | **14/14** |
| 全量回归 payment / referral / p11a / p11b / r_tenant / p11c / p11f / p11d | **119 用例全过**（14+18+8+15+8+22+20+14） |
| 路由总数 | 279（+16：checkin 8 + mc 8） |
| 8910 测试服务器 | 已停 |
| 测试数据 | `pt_` 前缀 + shutdown 自清（含 mc 三表 / checkin / student_points / messages） |

**排障记录**：
1. `mc/edit` 500：控制器用 `$values + ['rest_dates' => $rest]` 数组联合（`+` 左侧优先）而 `$values` 默认已含字符串 `'[]'`，导致视图把字符串传给 `in_array()` 触发 TypeError → 改 `array_merge`。
2. 测试用户 `phone` 固定撞 `uk_tenant_phone` 唯一键 → 改随机手机号。
3. 对账用例三条同日打卡撞新框架 `task_student_date` 唯一键（旧站无此约束）→ 改用不同日期。
4. `mc/edit` 视图首次冒烟 403/404 为业务语义（归属校验/参数 id 类型），非缺陷。

## 五、遗留影响与决策落地

| 决策 | 落地 |
|---|---|
| D1 ✅ 纳入 `checkin_task_detail` 对账页 | `CheckinService::reconciliation/statDate/mergeRoster/notifyUnchecked` + `/checkin/detail/{id}` |
| D2 ✅ 本批加 DDL | schema-clean.sql 静态三表 + `McService::ensureTables()` 启动兜底（兼容未迁移租户） |
| D3 ✅ 保守保持 status=0 | checkin `endTask` 仍写 0；mc 独立沿用旧值 2，不做数据迁移 |
| D4 ✅ 补多图与补卡 | `addRecord/editRecord/deleteRecord` 三分支 + `image_path2/3` + `is_makeup`，复用 `uploadFile/validateDirectUploadUrl` 口径（图片 URL 由调用方传，未改上传服务） |
| D5 ✅ `homework_grade` 不迁页面 | 旧页自述废弃纯跳转，只登记 ACTION_MAP → `homework` |
| D6 ✅ mc 前端逐字移植 | `mc::view` 的 `post()/mcOpenSheet/refreshCell/mcSaveRecord/mcClearRecord` 逐字对齐旧 `mc_view.php:190-315`，记分表格算法未重写 |
| D7 ✅ mc 只挂角色守卫 | 无 `mc.*` 功能码，`canAccessAction()` 对无码 action 放行，与旧站权限等价 |

**已知差异（C7 等价语义，不擅自加固）**：
- 旧 `checkin_record` add 的站内信通过 `JSON_EXTRACT(extra_data,'$.task_id') + LIKE 降级` 定位已读；新 `review()` 按 `task_id` 定位，未逐字复刻降级分支（`JSON_EXTRACT` 由 MySQL 8 原生支持）。
- 旧 `checkin_student_records` 启动 `ALTER TABLE` 补列；新框架改静态 schema（D2）。
- `homework_manage` 的 GET 删除（`/homework/delete/{id}`）保留 P4 既有行为，本批未改为 POST（避免破坏既有链接契约）。

## 六、回滚方案

- 代码：`git revert` 本批提交可独立回退（新增插件/服务/视图/路由，无跨批修改既有契约）。
- schema：DDL 为 additive（新增列带默认值 + 新表），`revert` 后旧代码不受影响；如需彻底清理可手工 `DROP TABLE mc_*` 与 `ALTER TABLE checkin_tasks DROP COLUMN ...`（不建议，存量 mc 数据会丢）。
- ACTION_MAP/dock：回退后 10 项入口自动恢复 `legacyUrl` 兜底旧站。

## 七、后续

- P11e 内容运营（8 action + 上传契约，DIFF-P11e 已出，F2 本批已补 news/banner/video 上传）尚未开工。
- 支付回调地址切换（D1，待 P11a 验收后对账执行）、小程序发版真机检查 7 项为 P11 外独立操作。
- mc 三表数据量增长后可视需要加索引/归档；本批按旧站口径未做分页。
