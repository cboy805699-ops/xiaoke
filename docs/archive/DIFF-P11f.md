# DIFF-P11f — 系统设置与收尾批（G 域）精确迁移对照

> 开工前逐项对照（同 DIFF-P11b/P11c/P11e 体例）。盘点基线：旧站 `index.php` 的 `$routes` 映射（L99–236）× 新框架 `php v2.php routes`（当前 239 条）× `modules/saas/routes.php` 功能码表（L72–99）× `PortalPlugin::ACTION_MAP`（36 项）× `P10dService::adminDockCatalog()`。
> 本批兼收尾：G 域 15 action + F2 后半（统一上传服务）+ admin 布局翻新 + ACTION_MAP 全面清理 + 旧站 tenant 业务链下线清单 + `CHANGES-P11.md` 总览。

## 一、范围总览

| # | 旧 action | 旧文件（行数） | 功能码 / 守卫 | 新框架现状 | 本批建议 |
|---|---|---|---|---|---|
| 1 | `system_settings` | system_settings.php（327） | `system.settings` / role 3 | 无 tenant 设置页；`PortalService` 仅读 site_name/logo，`CourseRecordService` 有通用 KV | **实迁**：基础/登录地址/小程序入口三组 + logo 上传删除 |
| 2 | `tenant_qr` | tenant_qr.php（28） | `system.settings` / role 3 | 无二维码生成 | **实迁**：图片端点（type=login\|mp, size 钳制, PNG 缓存头） |
| 3 | `menu_list` | menu_list.php（461） | `system.settings` / role 3 | 仅 `PortalService.php:183` 只读 `menus(role_type=1)` | **实迁**：六子操作 + URL 白名单 + 默认恢复 |
| 4 | `teacher_list` | teacher_list.php（205） | `teacher.manage` / role 3 | 无 teacher 账号 CRUD | **实迁**：搜索/分页列表 + delete |
| 5 | `teacher_edit` | teacher_edit.php（191） | `teacher.manage` / role 3 | 无 | **实迁**：新增/编辑 + 名额校验 + 密码校验 |
| 6 | `income_stats` | income_stats.php（374） | `stats.income` / role 3 | 无统计路由（course 插件有明细导出） | **实迁**：日期/课程筛选 + 充值/退费/佣金净收入 |
| 7 | `subscribe_manage` | subscribe_manage.php（299） | 无映射 / role 3 | 仅 mp 侧票据端点 | **实迁**：模板配置 + 消课/到期提醒 + 发送记录 |
| 8 | `subscribe_manage_batch_ajax` | subscribe_manage_batch_ajax.php（113） | 无映射 / role 3 | 无 | **实迁**：批量补发 JSON 端点（≤50 条/批） |
| 9 | `upload_settings` | upload_settings.php（30） | `system.settings` / role 3 | 平台侧 `/platform/upload-settings` 已迁移真实配置 | **不迁**（勘误，见下） |
| 10 | `kindeditor_upload` | kindeditor_upload.php（26） | `cms.news` / role 3 | 无端点/无 KindEditor 资源 | **实迁**（F2 后半）：`imgFile` → `{error:0,url}` |
| 11 | `upload_file` | upload_file.php（103） | 无映射 / 登录 | 无通用端点 | **实迁**（F2 后半）：`files` 单/多 → `{success,files}` |
| 12 | `upload_ticket` | upload_ticket.php（90） | 无映射 / 登录 | 无七牛票据签发 | **实迁**（F2 后半）：`subdir/ext` → 直传 token 或 `direct:false` |
| 13 | `campus_list` | campus_list.php（127） | `campus.manage` / role 3 | 仅会话初始化/只读展示 | **实迁**：校区列表 + 默认校区兜底 |
| 14 | `campus_edit` | campus_edit.php（309） | `campus.manage` / role 3 | 无 | **实迁**：CRUD + 管理员启停 + 时段容量同步 |
| 15 | `campus_switch` | campus_switch.php（16） | 无映射 / role 3 | 无 | **实迁**：session 切换 + `return` 白名单 |

**实迁 14 个 action**（旧文件合计 ~2429 行）+ 1 项不迁（#9）。其中 #10–12 承接 DIFF-P11e 决策 F2「两批都补」的后半：P11e 本批补 news/banner/public_video 自带上传契约，P11f 补通用上传端点；P11e 的 KindEditor 图片上传在 P11f 端点上线后复用，切换前保留 P11e 自带 multipart 端点兜底。

**勘误**：`upload_settings`（tenant）旧页仅 30 行，页首自述「机构端已取消上传设置：改为平台统一配置」，正文无任何表单/字段/POST/DB；真实配置在 `platform/pages/admin/upload_settings.php` 且新框架 `GET/POST /platform/upload-settings` 已完整迁移（`SettingsController.php:113-229`、`PlatformSettings.php:100-163`）。本批不迁该页，只在收尾时把 dock 中 `upload_settings` 入口改为指向平台配置说明（或移除）。

## 二、旧页行为精要（迁移口径）

### 1. system_settings / tenant_qr（表 `system_settings`；文件系统 `uploads/{tid}/logo`）
- settings：三组字段 `site_name`、`footer_copyright`、`site_logo`（上传 multipart + `remove_logo`）；写经 `setSystemSettingValue()`（旧 `functions.php:231-252`，按 `sqlTenantAnd` 隔离）；旧 logo 删除前校验 `str_starts_with(...,'uploads/')`；logo 变更触发 `invalidateTenantQrCache()`；成功 flash + 302。
- qr：`type=login|mp`、`size` 钳制 80–512（默认 200/280）；调旧 `buildTenantLoginQrPng()`/`buildTenantMpQrPng()`（旧 `functions.php:1317,1346`，App::boot 已加载）；失败 302 到公共二维码服务；响应 `image/png` + `Cache-Control: private, max-age=3600`。

### 2. menu_list（表 `menus`，`role_type` 1=学生端/2=管理端）
- 六子操作 `toggle/add/update/delete/sort/restore_default`，均表单 POST + 302；URL 白名单 `isValidMenuUrl()`（仅 `index.php?action=...` 或 http(s)）；列表按 `role_type` + `sqlTenantAnd`；可选项来自旧 `getMenuLinkOptions()`。
- 管理端底栏由 `menus(role_type=2)` 驱动（旧 `functions.php:2995-3027`），新框架 `PortalService.php:183` 只读 `role_type=1`；本批需补管理端写入与读取一致性（F5）。

### 3. teacher_list / teacher_edit（表 `users`，role=2）
- list：`search` 三字段 LIKE，15 条/页，POST `delete_id` 校验 role 后删；edit：新增/编辑共用，用户名+初始密码必填、两次密码一致、手机正则、编辑留空不改密码；名额校验 `PlanLimits::canCreateTeacher()`（旧类可只读复用）；成功 redirect `teacher_list`。

### 4. income_stats（表 `course_records` / `commissions` / `courses` / `users`）
- 只读；日期 `^\d{4}-\d{2}-\d{2}$`，起止倒置则交换；`record_type` 区分充值/退费，按 `sqlTenantAnd('cr')`；净收入 = 实收 − 佣金 − 退费；详情弹窗内联 JSON（非 AJAX）；旧注释明确推广人佣金未计入（遗留标注）。

### 5. subscribe_manage ×2（表 `system_settings` / `mp_subscriptions` / `mp_subscribe_log`）
- `save_config` POST `cfg[key][enabled|tpl_id|fields[slot]]` → 旧 `SubscribeService::saveConfig()`（旧文件已由 `MpPlugin::bootLegacyServices` 引入）；`days ∈ {3,7,15,30,60}` 钳制 1–90。
- batch AJAX：`POST json {kind:'lesson'|'pay', sc_ids:[...]}` + `X-CSRF-Token`；`lesson` 的 id 为 `course_records.id`、`pay` 为 `student_courses.id`；`intval` + 去重 + 前 50 条上限；逐条 `SubscribeService::sendToStudent()` 扣配额写日志；返回 `{success,results:[{id,student,ok,message}]}`。

### 6. 统一上传端点（F2 后半；旧 `functions.php` 的 `uploadFile/buildQiniuUploadToken/getUploadSettings/decryptString/validateDirectUploadUrl` 均可用）
- `kindeditor_upload`：POST `imgFile` → `uploadFile($file,'editor')` → `{error:0,url}` / `{error:1,message}`，HTTP 恒 200，门禁 `cms.news`。
- `upload_file`：登录校验 401 JSON；POST `files` 单/多（`files[name][]`），`type` 被读取但 subdir 恒 `homework` → `{success,files:[{name,path}],errors?}`；`post_max_size` 提示分支；无功能码。
- `upload_ticket`：登录 401 / 非 POST 405；`subdir∈{checkin,homework,videos,news,editor}` + `ext` 白名单（pdf 不直传）；非七牛或配置不全 → `{success:true,direct:false}`；否则签 `insertOnly=1 + fsizeLimit` token → `{success,direct:true,token,key,host,url}`；密钥经 `decryptString()` 解密。

### 7. campus_list / campus_edit / campus_switch（表 `tenant_campuses` / `users` / `class_times`）
- list：`ensureDefaultCampus()` + `getCampuses()` + `getBranchLimits()`/`canCreateBranch()`；`adminMayViewAllCampuses` 限定可见范围。
- edit：POST 主保存写 `tenant_campuses`（总校禁改 `code`）+ `create_admin`/`toggle_admin` 管教师账号，保存后 `syncClassTimesMaxStudentsFromCampus()` 同步时段容量；新增分校受套餐名额限制。
- switch：`return` 白名单 `^[a-z0-9_]+$`，写 `$_SESSION['campus_id']` 经旧 `CampusService::switchCampus()`（旧 `modules/saas/CampusService.php:288-315`）。

## 三、服务层复用与缺口

### 已有可复用（新框架 / 旧函数只读）
| 能力 | 位置 |
|---|---|
| 通用 `system_settings` KV 读写 | `plugins/course/CourseRecordService.php:63-92` |
| 站点名/logo 读取与路径校验 | `plugins/portal/PortalService.php:29-73` |
| 平台上传配置 + 连通性测试 | `plugins/platform/controllers/SettingsController.php:113-229`、`src/Platform/PlatformSettings.php:100-163` |
| 订阅票据/上报（读旧 `SubscribeService`） | `plugins/mp/controllers/MpController.php:174,549`；`MpPlugin::bootLegacyServices():83-102` 已引入旧服务 |
| 旧上传/二维码/直传 token/管理员名额/校区切换 | 旧 `modules/functions.php:1317,1346,2010,3502-3568,3854`、`modules/saas/CampusService.php:288-315`、`PlanLimits`；App::boot 已加载，同 P10c 先例只读复用 |
| 功能码判定 | `src/Tenant/FeatureGate.php:16-168`（`campus.manage` 在 `:88-100` 自动补） |
| 权限守卫 / CSRF / 租户 | `Auth::requireRole(3)` / `Csrf::middleware()` / `TenantResolver` |

### 缺口（本批新建，拟落位）
1. **系统设置服务**（建议 `plugins/system/SystemSettingsService.php` 或落 `portal`）：三组设置读写 + logo 上传/删除 + 二维码缓存失效等价；`menu`/`teacher`/`campus`/`stats` 可按域拆服务或集中在同一服务。
2. **统一上传服务与端点**（F2 后半，建议 `plugins/portal/UploadService.php` + 三个端点路由）：封装 `uploadFile` 调用、路径/扩展名/MIME 校验、七牛直传票据与 `direct:false` 回退；`kindeditor_upload` 挂 `cms.news`，`upload_file`/`upload_ticket` 仅登录。
3. **订阅管理端点**：配置保存 + 批量补发（沿用旧 `SubscribeService`，不重写发送逻辑）。
4. **admin 统一布局**：新建 `plugins/portal/views/_admin_layout.php`（D2），提供 `admin_layout_header()/footer()/flash()`；P11b/P11c 的 `student_admin_*` 骨架保留为兼容别名，P3–P6 简版页（student/course/checkin/copybook/homework/banner/news/booking/points 共 20+ 页）逐页接入。
5. **ACTION_MAP 全面清理**：`PortalPlugin::ACTION_MAP`（36 项，学生侧已全映射）补齐 G 域 14 项 + 前批遗漏项；`P10dService::adminDockCatalog()` 逐项核对：`teacher_list/income_stats/menu_list/system_settings/subscribe_manage/campus_list` 为本批；`class_time_list/course_record_add/course_recharge/course_record/message_list` 为 P11c 已完成但未登记；`checkin_task_list/homework_manage` 依赖 P11d；`public_video_list/notice_list/page_content_manage/campus_poster/banner_list/news_list` 依赖 P11e；`points_list/point_product_list/copybook_list/promoter_list/commission_settings/commission_withdraw_review` 按已迁插件路由映射。

## 四、决策点（待用户拍板）

| # | 决策 | 建议 |
|---|---|---|
| G1 | 实迁范围：14 个 action；`upload_settings`（tenant）已由平台页覆盖不迁 | ✅ 按本文范围执行；G 域不再扩面 |
| G2 | F2 后半统一上传端点（kindeditor_upload/upload_file/upload_ticket） | ✅ 本批全部实迁；旧 `uploadFile/getUploadSettings/buildQiniuUploadToken` 只读复用，不重写七牛签名；P11e 的 KindEditor 端点切换在本批上线后做，保留 P11e 自带端点兜底 |
| G3 | 功能码：旧 `system.settings`/`stats.income`/`teacher.manage`/`campus.manage`/`cms.news` 新框架无 action 级映射 | 新路由挂 `FeatureGate::middleware(旧功能码)`；`subscribe_manage`/`upload_file`/`upload_ticket`/`campus_switch` 旧无映射则仅角色/登录守卫，与旧站等价 |
| G4 | 旧写操作未带租户条件（如 `tenant_qr`/`menu` 部分分支） | 按 C7/F5 先例保持等价、不「顺手加固」，CHANGES 遗留影响逐条标注 |
| G5 | admin 布局翻新范围与节奏（D2） | 新建统一骨架，P3–P6 简版页 **本批统一翻新**（20+ 页）；P11b/P11c 骨架保留别名兼容；仅做样式/导航统一，页面行为契约不变 |
| G6 | ACTION_MAP / dock 清理 | 本批全量补齐已迁路由；依赖 P11d/P11e 的条目由那两批各自登记，本批做总核对与遗留清单；未迁项仍走 `legacyUrl()` 兜底 |
| G7 | 旧站下线清单固化 | 在 `CHANGES-P11.md` 固化 tenant 业务链清单 + 明确保留项（mp_* 兼容接口、双支付回调、ACTION_MAP 未登记兜底）；**不删除任何旧站文件**，待真机验收后另行归档 |

## 五、测试计划（`tests/p11f_system_test.php`，拟）

服务层（CLI，pt_ 前缀自清）：
1. system_settings：三组读写 + logo 上传/删除路径校验 + 二维码缓存失效；
2. menu_list：六子操作 + URL 白名单拦截 + `role_type` 隔离；
3. teacher_list/edit：搜索分页 + delete + 名额校验 + 密码一致性；
4. income_stats：日期钳制 + 充值/退费/佣金净收入口径；
5. subscribe_manage：配置保存 + batch AJAX 的 `lesson/pay` 两类 ID、50 条上限、配额/日志；
6. 统一上传：`kindeditor_upload` 的 `{error:0,url}`、`upload_file` 单/多文件、`upload_ticket` 的 `direct:true/false` 两分支与扩展名白名单；
7. campus：list/edit/switch + 容量同步 + `return` 白名单拦截。

HTTP 段（8910）：14 页/端点 GET/POST 200 + 关键内容、上传端点 multipart 与 JSON 字段逐字、未登录 401/302 与越权 403、ACTION_MAP 不再回落旧站（本批 6 项 + 前批已完成项）、admin 布局翻新页共用骨架标记。
回归：payment 14 + referral 18 + p11a 8 + p11b 15 + p11c 22 + p11d（待）+ p11e（待）+ r_tenant 8 + 本批（目标全绿）。

## 六、风险与回滚

- **admin 布局翻新面最大**：20+ 页改动仅动视图不动契约，逐页 lint + HTTP 200 + 关键文案断言；发现行为差异立即单页回滚。
- **上传端点安全**：沿用旧函数白名单/MIME 校验，测试只用 pt_ 临时文件，禁止指向真实素材；七牛直传票据需验 `insertOnly` 与 `fsizeLimit`。
- **订阅补发有副作用**：会扣配额、写日志、发真实订阅消息；测试用 pt_ 学员 + 禁用实际推送（参照 MessageService 测试的 notify 开关）。
- **旧函数只读复用**：`uploadFile/buildQiniuUploadToken/SubscribeService/CampusService` 均为 legacy 上下文，若后续旧站下线需先迁出（列入 CHANGES-P11 遗留）。
- **回滚**：本批为新增服务/路由/视图 + ACTION_MAP/dock 登记 + 布局翻新，建议分两提交（业务迁移 / 收尾翻新）；`git revert` 可独立回退；无 schema 变更。
