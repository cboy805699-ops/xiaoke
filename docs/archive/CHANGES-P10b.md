# CHANGES-P10b — 学生门户第二批：我的课程域 5 页

## 一、基本信息

| 项 | 内容 |
| --- | --- |
| 阶段 | P10（学生门户 H5 全量迁移，六批）第二批 |
| 范围 | 在 `plugins/course/` 增学生端 5 页（课程域），扩充 `PortalPlugin::ACTION_MAP` 5 项，修正 `portal_layout_footer` CSRF token 作用域；静态资产 `assets/portal/` 补 5 个页面 CSS + `list-pages.css` |
| 路由 | 新增 7 条（GET 5 + POST 2：/course/mine、/course/mine/{id}、/course/list×2、/course/time/select、/course/time/edit/{id}×2），路由总数 141 → 148（沿用各批次文档增量口径） |
| 新增文件 | `plugins/course/CourseStudentService.php`、`plugins/course/controllers/CoursePortalController.php`、`plugins/course/views/student_{my_courses,my_course_detail,course_list,select_course_time,edit_class_time}.php`、`assets/portal/css/{my_courses.css,list-pages.css,pages/{my_course_detail,course_list,select_course_time,edit_class_time}.css}` |
| 修改文件 | `plugins/course/CoursePlugin.php`（路由注册）、`plugins/portal/PortalPlugin.php`（ACTION_MAP）、`plugins/portal/views/_layout.php`（footer CSRF token 修复） |
| 依赖 | 与旧站共用数据库 `school_hdbjwl_cn`、同一会话；**零表结构变更**（旧版自动补的三列在当前库中已存在，保留兼容检查） |

## 二、改动原因

旧站 `pages/my_courses.php` 等 5 页是学生 H5 使用链的核心（我的课程 → 详情 → 选课/调课）。P10a 建立门户基座与链接映射后，首页四宫格与底栏中"我的课程 / 选课"仍指向旧站。本批把这 5 页迁入新框架，并在 `ACTION_MAP` 登记对应 action，使新旧页面互跳时这些入口自动落到新路由。

## 三、旧实现与新路由对照

| 旧页面（action） | 新路由 | 迁移要点 |
| --- | --- | --- |
| `my_courses.php`（my_courses） | `GET /course/mine` | 退费课程剔除、课时四格统计、低课时/临期提醒、进行中打卡入口、待审核购课列表、已购课程列表 |
| `my_course_detail.php`（my_course_detail） | `GET /course/mine/{id}` | 购买校验、已生效/待审核上课时间、课时统计、购买记录与最近 20 条销课记录、底部操作栏 |
| `course_list.php`（course_list） | `GET /course/list`、`POST /course/list` | 课程/续费包双 tab、分页（15 条）、学生线下购课与续费申请（多管理员各发一条消息）、教务端查看/销课/编辑入口 |
| `select_course_time.php`（select_course_time） | `GET /course/time/select` | 按充值记录聚合课程；≤1 门时按旧版直接跳修改页（无记录兜底查 student_courses） |
| `edit_class_time.php`（edit_class_time） | `GET /course/time/edit/{id}`、`POST /course/time/edit/{id}` | 星期分组时段 + 容量显示、审核中提示、容量校验、需/不需审核两条写入分支 |

## 四、行为说明（与旧版逐条对照）

1. **课时统计**：`CourseStudentService::hourBreakdown()` 逐条复刻旧 `getStudentHourBreakdown()`：赠课池=赠送/推荐奖励充值-取消赠课；消耗先扣主课再扣赠课；实际上课量排除"取消赠课"与"退费"记录，退费扣减单独计入消耗。
2. **待审核购课**：按 `purchase_request_id` 去重（无 ID 时回落 course_id+课时+类型+分钟级时间），展示课程/续费包名、课时、金额、备注、提交时间；无已通过课程时展示审核中提示，替代旧的"去选购课程"按钮。
3. **消息写入**：新框架 `Db::insert()` 不像旧 `db()->insert()` 自动注入 `tenant_id`，本批所有 `messages` 写入显式带 `tenant_id = TenantResolver::id()`，否则待审核列表（按租户过滤）读不到申请。
4. **购课申请**：学生 POST 提交后向本机构全体管理员（role=3、status=1、未删除）各发一条 `msg_type=6` 消息，`extra_data` 字段与旧版逐字段一致；无管理员账号时提示联系机构管理员。
5. **调课容量**：提交时把所选时段过滤为 `status=1` 且属本租户的时段，再按"课程+老师+时段"统计占用人数；`max_students=0` 表示不限；满员返回旧版文案「「周一 16:30-18:00」该老师本课程已满（45人），请选择其他时间段」。表单里已选中的满员时段不禁用（与旧版一致）。
6. **调课两分支**：`class_time_change_need_approval=0` 时直接写 `class_time`，通知授课老师+本机构管理员（去重）；`!=0` 时只写 `pending_class_time/pending_class_time_at`，通知管理员到「上课时间管理 → 调课待确认」处理，学生详情页与编辑页显示审核中提示且表单默认勾选申请时段。
7. **权限**：`course/mine`、`course/mine/{id}`、`course/list` 要求机构用户登录（非学生在我的课程/详情重定向门户首页，与旧版 `redirect('index')` 一致）；`select`、`time/edit` 沿用旧版 `requireRole(ROLE_STUDENT)`（非学生 403）；所有 POST 挂 CSRF 中间件（无 token → 403）。
8. **迁移期链接**：已迁移 action 生成新路由链接（含 `{id}` 占位符填充），未迁移 action（消息列表、个人中心、销课、课程编辑等）经 `TenantResolver::legacyUrl()` 生成旧站 URL（带 tenant，会话互通）；分页链接同样走新路由。
9. **有意差异**：登录按钮/登录弹窗在新框架统一为直链新登录页（P10a 已定）；`formatHours` 沿用旧版四舍五入整数、`formatDate` 空值显示 `-`、`formatMoney` 千分位两位小数；flash 消息沿用旧 `$_SESSION['flash']` 键，新旧框架互认。
10. **P10a 遗留修复**：`portal_layout_footer()` 与 header 是不同函数作用域，原先 footer 内 `$csrfToken` 为空导致 `ensureFormToken()` 把表单中正确的 `_csrf` 覆盖为空字符串——本批在 footer 内重新取 `Csrf::token()`，POST 表单才可正常提交。

## 五、决策与边界

- 学生端课程页归属 `course` 插件（教务课程管理同插件），布局复用 portal 插件的 `_layout.php`，不新增插件。
- `course_list` 的教学/管理操作（销课、课程编辑/删除、续费包管理）继续指向旧站，待对应教务页迁移后登记映射。
- 旧站 `pages/` 与 CSS 原文件只读拷贝，未修改；小程序 web-view 页面迁移顺序不变（P10c 消息域 → P10d 个人中心/视频/公开页 → P10e 作业/字帖 → P10f 切流）。

## 六、验证记录

**自动回归 31/31 PASS**（脚本 `/tmp/p10b_test.sh`）：

| 分组 | 项数 | 结果 |
| --- | --- | --- |
| 静态资产（5 个页面 CSS + list-pages.css） | 6 | ✅ 全过（200） |
| 未登录守卫（mine / list / select / edit） | 4 | ✅ 全过（302 → auth/login） |
| 登录态 5 页（200 且无 PHP 错误） | 10 | ✅ 全过（单课程 select 按旧版 302 → edit/12） |
| 关键元素（四格课时、详情三记录、双 tab/弹窗、15 时段表单、footer token） | 5 | ✅ 全过 |
| 链接映射（首页四宫格 → 新路由、未迁移入口 → 旧站、底栏 → 新路由） | 3 | ✅ 全过 |
| CSRF（POST 无 token → 403） | 1 | ✅ 全过 |

**写操作实测 3 项（数据已清理）**：

1. 购课申请 POST（course_id=12、hours=2、备注）→ 302；管理员 id=1/255 各收一条 `msg_type=6` 消息，`tenant_id=1`，`extra_data` 字段齐全；我的课程页显示"待审核"、课时、金额 ¥92.00、备注。
2. 调课直接生效（`need_approval=0`）→ 302；`student_courses.class_time` 改为 `[1]`，老师 44 + 管理员 1/255 各收一条 `class_time_changed` 通知，详情 flash 显示"上课时间已更新"。
3. 调课需审核（临时把设置改为 `1`）→ 302；`class_time` 保持 `["4","6","7"]`，`pending_class_time=[2]` 且写入时间，管理员 1/255 各收一条 `class_time_request` 通知，详情显示"调课申请审核中"。

**数据清理**：测试消息（2864/2865/2869/2870）已删除，`student_courses.id=28` 恢复原 `class_time=["4","6","7"]` 且清空 pending 字段，系统设置 `class_time_change_need_approval` 恢复 `0`；调试探针文件已删除，git 工作区仅保留本批交付文件。

## 七、回滚方案

1. 删除 `plugins/course/CourseStudentService.php`、`plugins/course/controllers/CoursePortalController.php` 与 5 个 `student_*.php` 视图，以及 `assets/portal/css/my_courses.css`、`list-pages.css` 与 `css/pages/` 目录。
2. 撤销 `plugins/course/CoursePlugin.php` 中 P10b 路由段、`plugins/portal/PortalPlugin.php` 中 5 条 ACTION_MAP、`plugins/portal/views/_layout.php` 的 footer token 行。
3. 回退 `README.md` / `docs/CHANGELOG.md` / `docs/REFACTOR-PLAN.md` 的 P10b 段落。
4. 本批为纯代码迁移，不新增表/列（兼容检查保留在控制器内，无副作用）；回滚后旧站页面完全不受影响，历史测试数据已清理。
