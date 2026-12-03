# CHANGES-P11f — 系统设置与收尾批（G 域 14 action）

## 一、背景

| 项 | 内容 |
| --- | --- |
| 批次 | P11f 系统设置与收尾（PLAN-P11 第三章 G 域；开工前精确 diff 见 `docs/DIFF-P11f.md`） |
| 范围 | 旧站 14 个 action：`system_settings` / `tenant_qr` / `menu_list` / `teacher_list` / `teacher_edit` / `income_stats` / `subscribe_manage` / `subscribe_manage_batch_ajax` / `kindeditor_upload` / `upload_file` / `upload_ticket` / `campus_list` / `campus_edit` / `campus_switch`；`upload_settings`（tenant）为纯告知页、真实配置已由 `/platform/upload-settings` 覆盖，不迁 |
| 性质 | 等价迁移 + 收尾统一：查询/写入口径逐字对齐旧版；F2「两批都补」后半落统一上传端点；G5 统一 admin 布局翻新；G6 ACTION_MAP 全面清理 |
| 新增代码 | 服务层 `plugins/system/SystemService.php`；控制器 `SystemController` / `UploadController`；插件 `SystemPlugin` + `plugin.json`；视图 9 个（settings / menus / teachers / teacher_edit / income / subscribe / campus / campus_edit + 统一 `_admin_layout.php`）；回归 `tests/p11f_system_test.php`（20 用例） |
| 前置文档 | `docs/DIFF-P11f.md`（开工前迁移对照与决策 G1–G7）；`docs/DIFF-P11e.md`（F2 改为两批都补） |
| 测试 | 20/20 通过（服务层 9 + HTTP 11）；全量回归 105 用例全过（详见第四章） |
| 路由 | 新增 24 条（system 插件 GET 12 + POST 12）；实测总数 263（P11c 后为 239） |

## 二、改动清单

1. **服务层 `SystemService`**（namespace `Plugin\system`，~700 行）：
   - 系统设置：`siteInfo()` 三组字段（site_name/footer_copyright/logo + 登录链接 + 两类二维码 URL，`MiniProgramService::getTenantPayload` 判配置态）；`saveSettings()` 逐字迁移 logo 上传/删除旧文件（仅 `uploads/` 前缀）、二维码缓存 bust；`qrPng()`/`qrFallbackUrl()` 走旧 `buildTenantLoginQrPng/buildTenantMpQrPng`，失败 302 公共二维码。
   - 菜单：`menus()` / `menuOptions()` / `menuAction()` 六子操作（toggle/add/update/delete/sort/restore_default），URL 白名单 `isValidMenuUrl()`、默认菜单两组、成功文案逐字；新框架 `Db::insert` 不自动补 `tenant_id`，新增时显式带租户（旧 `db()->insert` 会自动补）。
   - 教师：`teachers()` 15 条/页三字段 LIKE + `teacher()` / `teacherDelete()` / `teacherSave()` 校验链（用户名/姓名/密码一致/手机正则/名额 `PlanLimits::canCreateTeacher()`），错误文案逐字。
   - 收支：`incomeStats()` 日期钳制（非法回退、倒置交换）+ 充值/退费/推荐佣金三段聚合 + 净收入 = 实收 − 佣金 − 退费；沿用旧版「推广人佣金未单独统计」口径。
   - 订阅：`subscribeData()` / `subscribeSaveConfig()` / `subscribeBatch()`；配置走旧 `SubscribeService::saveConfig`，批量补发 `kind=lesson|pay`、50 条硬上限、`smHoursText` 去尾零、逐条 `sendToStudent()` 返回 `{success,results}`。
   - 校区：`campusData()` / `campus()` / `campusAdmins()` / `campusSave()` / `campusCreateAdmin()` / `campusToggleAdmin()` / `campusSwitch()`；旧 `CampusService` 只读复用，容纳人数保存后 `syncClassTimesMaxStudentsFromCampus()` 同步；总校 `code` 禁改。
   - 统一上传（F2 后半）：`kindeditorUpload()`（`{error:0,url}` / `{error:1,message}`）、`uploadFiles()`（单/多文件、`translateUploadError`、`post_max_size` 提示在控制器）、`uploadTicket()`（subdir/ext 白名单、七牛 `insertOnly=1 + fsizeLimit` token、`direct:false` 回退）。
2. **控制器 `SystemController`**：settings（GET/POST）、qr（PNG 直出/302）、menus（双 tab 六操作）、teachers + teacherEdit、income、subscribe + subscribeBatch（JSON）、campus + campusEdit（含管理员增删停用）+ campusSwitch。
3. **控制器 `UploadController`**：kindeditor / file / ticket 三 JSON 端点；未登录 401、非 POST 405、KindEditor 恒 200 的旧契约逐字保留。
4. **`SystemPlugin` 路由**：`/system/{settings,qr,menus,teachers,teachers/edit,teachers/edit/{id},income,subscribe,subscribe/batch,campus,campus/edit,campus/edit/{id},campus/switch,upload/kindeditor,upload/file,upload/ticket}`；**决策 G3**：旧站有功能码的挂 `FeatureGate::middleware(旧码)`（`system.settings`/`teacher.manage`/`stats.income`/`campus.manage`/`cms.news`），旧站无映射的（subscribe×2 / upload_file / upload_ticket / campus_switch）仅角色/登录守卫；全部 POST 挂 `Csrf::middleware()`。
5. **统一 admin 布局（决策 G5）**：新建 `plugins/portal/views/_admin_layout.php`（`admin_layout_header/footer/flash` + 轻量 `admin_layout_nav`）；`plugins/student/views/_layout.php` 的 `student_admin_*` 改为兼容别名，P11b/P11c 的 18 个视图零改动自动获得统一导航与样式；另向 23 个 P3–P6 简版教务页（student/course/checkin/copybook/homework/banner/news/booking/points）注入统一导航条，保留原内联样式与全部行为契约。
6. **`PortalPlugin::ACTION_MAP` 清理（决策 G6）**：补登 P11b/P11c 已迁管理入口 21 项（student_* / class_time_list / course_record / course_record_add / course_recharge / renewal_package_* / hour_backup）+ 本批 G 域 14 项；`adminDockCatalog` 中 teacher_list/income_stats/menu_list/system_settings/subscribe_manage/campus_list 等入口不再回落旧站；依赖 P11d/P11e 的条目（checkin_task_list/homework_manage/public_video_list/notice_list/page_content_manage/campus_poster）保留旧站兜底，待各批登记。
7. **回归测试 `tests/p11f_system_test.php`**：20 用例（服务层 9 + HTTP 11），pt_ 前缀数据 + shutdown 自清 + 设置值快照恢复；覆盖设置读写/路径安全、菜单六操作+白名单、教师校验链、收支钳制、订阅参数校验、校区 CRUD、上传票据白名单、9 页 GET + 统一导航、二维码 PNG、菜单/教师 POST 闭环、批量端点 400、三上传端点契约、ACTION_MAP 不回落旧站。

## 三、逐插件影响面

| 插件/模块 | 影响 | 说明 |
| --- | --- | --- |
| `system`（新） | **本批主改动** | 新增 1 服务类 + 2 控制器 + 8 视图 + 24 路由 + `plugin.json`；无既有路由/视图被改。 |
| `portal` | 布局骨架 + ACTION_MAP | 新建 `_admin_layout.php`（统一导航/样式/flash），23 页注入 `admin_layout_nav()`；`ACTION_MAP` 补 35 项（P11b/P11c 21 + G 域 14）。 |
| `student` | 布局兼容别名 | `_layout.php` 的 `student_admin_header/footer/flash` 改委托 `admin_layout_*`，12 个 P11b 视图零改动自动统一；另有 2 个 P3 简版页注入导航。 |
| `course` | 2 页注入导航 | `views/list.php` / `views/form.php` 注入 `admin_layout_nav()`；行为契约不变。 |
| `checkin` / `copybook` / `homework` / `banner` / `news` / `booking` / `points` | 各页注入导航（共 19 页） | 仅模板头部新增一行 `require_once + admin_layout_nav()`，保留原 CSS 与全部标记。 |
| `mp` | 只读引用无改动 | `bootLegacyServices()` 提供旧 `functions.php` / `SubscribeService` / `CampusService` / `PlanLimits` 上下文（同 P10c 先例）。 |
| `platform` | 无改动 | `/platform/upload-settings` 已覆盖真实配置；tenant `upload_settings` 告知页不迁。 |
| `auth` / `tenant` | 无改动 | 守卫沿用 `Auth::requireRole/requireUser`；FeatureGate 挂旧功能码（G3）。 |

## 四、验证记录

1. `tests/p11f_system_test.php` **20/20**：服务层 9（设置/路径/菜单/教师/收支/订阅/校区/上传票据/空文件）+ HTTP 11（登录与 CSRF/9 页 GET + 导航/二维码 PNG/菜单 POST/教师 POST/批量端点 400/kindeditor 契约/upload_ticket 契约/upload_file 未登录/未登录守卫/ACTION_MAP 映射）。
2. 全量回归 **105 用例全过**：p11f 20 + p11c 22 + payment 14 + referral 18 + p11a 8 + p11b 15 + r_tenant 8。payment 跑法需先 `export OPENSSL_CONF="D:/phpstudy_pro/Extensions/php/php8.2.9nts/extras/ssl/openssl.cnf"`（历史已知）。
3. 路由：`php v2.php routes` 实测 263 条（P11c 后 239，+24）。
4. 全量 `php -l` 通过（system 插件服务/控制器/视图、portal 布局、23 个注入页、测试脚本）。
5. 调试记录：① 新 `Db::insert` 不像旧 `db()->insert` 自动补 `tenant_id`，菜单/教师新增落 `tenant_id=0` 导致租户查询漏数据 → 服务层显式携带租户；② `TenantResolver::url()` 对 `_r` 做 URL 编码，断言需 `urldecode()` 后判断 `system/`；③ demo 基础版套餐不含 `stats.income`，`income` 页按 G3 返回 200「功能未开通」（与旧站 FeatureGate 等价，非缺陷）；④ 上传端点 POST 未带 CSRF 时中间件先返回 403，早于端点内 401 登录校验（与旧站全局 `csrfProtectCurrentRequest()` 顺序一致）。

## 五、遗留影响与决策落地

- **G1**：实迁 14 action；`upload_settings`（tenant）不迁（30 行告知页，真实配置已在平台侧）。
- **G2 / F2 后半**：统一上传三端点本批补齐，`uploadFile/buildQiniuUploadToken/getUploadSettings/decryptString` 等旧函数只读复用、不重写七牛签名；P11e 的 KindEditor 图片上传在 P11f 端点上线后复用，P11e 自带 multipart 端点保留兜底。
- **G3**：功能码按旧站挂 `FeatureGate::middleware()`；demo 基础版 `stats.income` 未开通时显示「功能未开通」为等价行为；旧站无功能码映射的端点仅角色/登录守卫。
- **G4**：旧写操作未带租户条件的保持等价、未「顺手加固」；新框架 insert 显式带租户属于框架适配（旧 `db()->insert` 自动补），非口径变更。
- **G5**：统一骨架 + 23 页导航注入 + 18 页兼容别名；保留各页原有内联样式（视觉统一采用「统一导航 + 各自面板样式」的渐进方式），页面行为契约零变化。
- **G6**：ACTION_MAP 补登 35 项，依赖 P11d/P11e 的入口仍落旧站（双端并存不中断）；未迁项继续走 `legacyUrl()`。
- **G7**：下线清单在 `CHANGES-P11.md` 总览固化；不删除任何旧站文件。
- **遗留风险**：旧 `uploadFile/SubscribeService/CampusService/PlanLimits` 仍为 legacy 上下文只读引用，旧站彻底下线前需先迁出（已在总览登记）；校区容量的 `syncClassTimesMaxStudentsFromCampus()` 为旧函数，依赖 `class_time_capacity.php` 加载链。

## 六、回滚方案

- 代码：本批建议按两个逻辑提交回退——业务迁移（system 插件 + ACTION_MAP）与收尾（布局 + 文档）；`git revert` 对应提交即可，24 条新路由随插件消失，旧站 14 个 action 仍可用。
- 数据：无 schema 变更；测试数据 pt_ 前缀自清 + 系统设置值快照恢复；`site_logo` 上传测试未走真实文件（未产生素材）。
- 布局回滚：删 `plugins/portal/views/_admin_layout.php`、把 `plugins/student/views/_layout.php` 恢复为原内联骨架、从 23 页删 `admin_layout_nav()` 注入行即可（可用 `git revert` 精确回退）。
- ACTION_MAP 回滚：删除本批新增的 35 项映射即全部回落旧站 URL（同 P10 迁移期策略）。

## 七、后续

- P11d 签到核销 + 作业教务（D+E 域 12 action）、P11e 内容运营（F 域 8 action，diff 见 `docs/DIFF-P11e.md`）尚未开工；待两批完成后将 dock 中残留的 `checkin_task_list/homework_manage/public_video_list/notice_list/page_content_manage/campus_poster` 登记进 ACTION_MAP。
- 统一 admin 布局后续可将 23 页的内联样式逐步收敛到骨架 CSS（本批仅统一导航与基础样式，避免行为契约变化）。
- 独立操作 D1：支付回调地址切换，待 P11a 验收后对账执行（双端并存期不动）。
- 小程序发版真机检查单 7 项（含上传端点/订阅消息真机链路）。
