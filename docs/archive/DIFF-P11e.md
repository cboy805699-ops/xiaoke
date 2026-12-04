# DIFF-P11e — 内容运营域（F 域）精确迁移对照

> 开工前逐项对照（同 DIFF-P11b/P11c 体例）。盘点基线：旧站 `index.php` 的 `$routes` 映射（L99–236）× 新框架 `php v2.php routes`（当前 239 条）× `modules/saas/routes.php` 功能码表（L72–84）。
> **勘误**：PLAN-P11 写「F 域 ~13 action，含 home_design」，实核旧站后 `home_design` **未注册为 action**（`pages/home_design.php` 存在但 `index.php` 映射与 `switch` 均无该项，访问会落 404），且文件头自述「硬编码定稿样式（不接真实数据）」，视觉已由新框架 `/portal`、`/portal/home` + `assets/portal/css/home-student.css` 承接。本批不迁 `home_design`。

## 一、范围总览

| # | 旧 action | 旧文件（行数） | 功能码 / 守卫 | 新框架现状 | 本批建议 |
|---|---|---|---|---|---|
| 1 | `banner_list` | banner_list.php（115） | `cms.banner` / role 3 | `GET /banner` 等 8 条路由，列表/删除/显隐/排序完整 | **不迁**（已完整覆盖） |
| 2 | `banner_edit` | banner_edit.php（318） | `cms.banner` / role 3 | `GET/POST /banner/create|edit/{id}`，字段等价；**缺文件上传**（表单仅 URL 输入） | **本批补上传**（F2 决策已改为两批都补） |
| 3 | `poster_bg_list` | poster_bg_list.php（134） | `cms.banner` / role 3 | **无**（`platform/poster-presets` 是超管 `platform_poster_presets`，非同表） | **实迁**：列表 + delete（删文件）+ toggle |
| 4 | `poster_bg_edit` | poster_bg_edit.php（117） | `cms.banner` / role 3 | 无 | **实迁**：新增/编辑 + `uploadFile(...,'poster_bg')` |
| 5 | `campus_poster` | campus_poster.php（391） | `cms.banner` / role 3 | 无（新框架无 `poster_design` 键、`html2canvas` 资源） | **实迁**：设计数据 POST 保存 + 预览/导出（富交互，F3） |
| 6 | `news_edit` | news_edit.php（283） | `cms.news` / role 3 | `GET/POST /news/create|edit/{id}` 覆盖字段与 published_at；**缺上传/KindEditor** | **本批补上传/KindEditor**（F2 决策已改为两批都补） |
| 7 | `news_comment_ajax` | news_comment_ajax.php（191） | 无功能码映射 / 登录分支 | 无写路由；`/news/view/{id}` 仅只读渲染最近 50 条评论 | **实迁**：`list` / `post` / `article_react` 三契约 + 开关校验 |
| 8 | `public_video_list` | public_video_list.php（144） | `cms.video` / role 3 | 仅学生侧 `portal/public/course-list` 只读；无管理端 | **实迁**：分页列表 + delete（删文件）+ toggle |
| 9 | `public_video_edit` | public_video_edit.php（533） | `cms.video` / role 3 | 无 | **实迁**：表单保存 + `?ajax_upload=1` multipart 端点 |
| 10 | `notice_list` | notice_list.php（268） | `notice.system` / role 3 | 仅学生侧 `portal/notice/student|popup`；`platform/notices` 是平台公告另一张表 | **实迁**：save / delete / toggle_top / toggle_status |
| 11 | `page_content_manage` | page_content_manage.php（125） | `cms.page` / role 3 | 仅 `portal/public/page/{key}` 只读（含幂等补默认） | **实迁**：管理端 about/pricing/contact 保存 |
| 12 | `copybook_edit` | copybook_edit.php（307） | `copybook.system` / role 3 | `GET/POST /copybook/create|edit/{id}` 字段等价，另有字库/下载 | **不迁**（已完整覆盖） |
| 13 | `home_design` | home_design.php（474，**未注册**） | 无 / 无守卫 | 视觉由 `PortalController::home` + `home-student.css` 承接 | **不迁**（勘误，见上） |

**实迁 8 个 action**（#3/4/5/7/8/9/10/11，旧文件合计 ~1903 行）+ 2 项缺口本批补齐（#2/6，F2 两批都补）+ 3 项不迁（#1/12/13）。富交互依赖：`js/poster_editor.js`（~257 行）、`templates/poster_canvas.php`、`js/upload-helper.js`（#9 用）。

## 二、旧页行为精要（迁移口径）

### 1. poster_bg_list / poster_bg_edit（租户海报背景，表 `referral_poster_backgrounds`）
- list：仅 ADMIN + `cms.banner`；`ensureReferralPosterBackgroundTables()` + `getReferralPosterBackgrounds(false)`；POST `action=delete` 先按 `isValidUploadPath` 校验并 `unlink` 图片再删行，`action=toggle` 翻转 status。**旧写操作未带租户条件**（等价迁移还是补租户，见 F5）。
- edit：GET `id` 查询带 `sqlTenantAnd('')`；POST `title/sort_order/status/image`，`uploadFile($_FILES['image'],'poster_bg')` 后 `canonicalizeUploadStoredPathForDb`；按 `$bgId` 决定 update/insert（写条件同样无租户）；成功 redirect `poster_bg_list`。

### 2. campus_poster（招生海报设计器，最复杂）
- `ensureReferralPosterBackgroundTables()` + `seedCalligraphyPosterBackgroundsForCurrentTenant()` + `getReferralPosterBackgrounds(true)` + `loadPosterDesign(null, 租户名)`；
- POST 字段：`presetId/orgName/title/subtitle/intro/ctaText/logoUrl/background/layoutJson/applyPresetLayout/courses[]`；经 `normalizePosterDesign()` / `applyPosterPresetLayout()` 规范化后 `savePosterDesign()` 写 `system_settings.poster_design`（`modules/poster_design.php:240-244`）；
- 无服务端 AJAX：布局坐标由 `js/poster_editor.js` 拖拽后写回隐藏域 `layoutJson`；预览与导出共用 `templates/poster_canvas.php`（`campus_poster.php:234,243`），html2canvas 在浏览器导出 PNG；
- 保存成功提示文案「文案与版式会同步到学生推广海报」需逐字保留。

### 3. news_comment_ajax（公开 AJAX，无功能码，登录分支）
- 三契约（旧 `pages/news_comment_ajax.php`）：
  - `GET|POST action_type=list&news_id=N` → `{success, comments:[{id,nickname,content,created_at}], total, article}`；
  - `POST action_type=post&news_id&content` → 登录校验返回 `need_login`；500 字上限；`news.status=1`；`system_settings.news_comments_enabled` 开关；写 `news_comments` 后返回同 list 结构；
  - `POST action_type=article_react&news_id&reaction_type∈{like,flower}` → `getNewsReactionIdentity()` 去重（user_id 或 visitor_key）、写 `news_reactions`、回更 `news.like_count/flower_count`，返回 `{success, article}`。
- 统一 JSON 出口 `newsCommentJson()`；POST 受 CSRF（`_csrf` 或 `X-CSRF-Token`）约束；`index.php:81` 将其列入 URL 重写跳过名单。

### 4. public_video_list / public_video_edit（表 `public_videos`）
- list：role 3 + `cms.video`；15 条/页（`sort_order ASC, id DESC`）；POST `delete`（先清 `video_path` 与 `cover_image` 文件再删行）/ `toggle`；旧写条件无租户。
- edit：POST `title/description/uploaded_video_path/uploaded_cover_path/video_path/duration/sort_order/status`（表单无 status 控件但服务端读 `$_POST['status'] ?? 1`）；路径经 `isValidUploadPath`/`isValidExternalUrl` 校验；
- **AJAX 上传**：`POST public_video_edit?ajax_upload=1`（multipart 字段 `file`）→ `{success:true,path}` 或 `{success:false,message}`；`uploadFile($file,'videos')`；客户端优先 `XkUpload.uploadMedia/uploadImage` 七牛直传，失败回退此端点（XHR 带 `X-CSRF-Token`）。

### 5. notice_list（班级通知，表 `class_notices` / `notice_reads`）
- role 3 + `notice.system`；POST 四子操作：`save`（update/insert `class_notices`）、`delete`（同时删 `notice_reads`）、`toggle_top`、`toggle_status`，旧写条件均无租户；
- 列表关联 `notice_reads` 计数与 `users`（role 学生 + status=1）统计已读/总人数，带租户条件并有 catch 回退；
- 置顶/启停/删除由 JS 动态构造隐藏表单提交（非 AJAX），弹窗表单发布/编辑。

### 6. page_content_manage（单页内容，表 `page_contents`）
- role 3 + `cms.page`；GET `key` 白名单 `about/pricing/contact`，经 `PageContentHelper::getPage()` 读取；
- POST `page_key/title/content`：`isRichContentEmpty()` 校验后 `db()->update('page_contents',...,'page_key=:key')`（**旧更新条件无租户**，内联 SQL 无命名服务函数），成功 redirect；
- 列表按 `FIELD(page_key,'about','pricing','contact')` 排序；KindEditor 由 `templates/kindeditor_assets.php` 引入（F2：P11e 本批补，P11f 统一上传服务再补）。

## 三、服务层复用与缺口

### 已有可复用（新框架）
| 能力 | 位置 |
|---|---|
| Banner 管理 CRUD / 排序 / 显隐 | `plugins/banner/controllers/BannerController.php`（本批不迁该域，仅参考实现范式） |
| News 管理 CRUD / 删除级联（评论/点赞） | `plugins/news/controllers/NewsController.php:14-38,75-79,151-187` |
| Copybook 管理 CRUD + 字库 | `plugins/copybook/controllers/CopybookController.php`（本批不迁） |
| 学生侧内容消费 | `plugins/portal/P10dService.php::pageContent`（幂等补默认/认领 tenant_id=0）、`PublicPageService::publicVideos/publicVideoPlay`、`MessageService::noticeStudent/noticePopup` |
| 系统设置读写 | `CourseRecordService::getSetting/setSetting`（P11c）或直接 `system_settings` 读写；`poster_design` / `news_comments_enabled` 复用同表 |
| CSRF / 守卫 / 租户 | `Csrf::middleware()` / `Auth::requireRole(3)` / `FeatureGate::middleware('cms.*')` |

### 缺口（本批新建，拟落位）
1. **内容管理服务**（建议 `plugins/portal/ContentAdminService.php` 或分域服务）：海报背景 CRUD（含安全删文件 + `canonicalizeUploadStoredPathForDb` 等价）、`poster_design` 规范化/预设套用（旧 `modules/poster_design.php` 的 6 个函数按只读引用或等价移植）、`class_notices` 四操作、`page_contents` 保存。
2. **评论互动服务**：`list/post/article_react` 三契约 + 去重 + 计数回更 + `news_comments_enabled` 开关；表 `news_comments`/`news_reactions`/`news_comment_reactions` 已在 schema-clean。

> 旧函数可只读引用（同 P10c 先例）：`modules/poster_design.php` 与 `modules/saas/PageContentHelper.php`；新框架 App::boot 已加载旧 functions.php 上下文。

## 四、决策点（待用户拍板）

| # | 决策 | 建议 |
|---|---|---|
| F1 | 实迁范围：8 个无/弱覆盖 action；`banner_list`/`copybook_edit` 已完整覆盖不迁，`home_design` 无旧路由不迁 | ✅ 按本文范围总览执行，开工前不再扩面 |
| F2 | 上传通道缺口：`news_edit`（封面图+KindEditor）、`banner_edit`（图片）旧有而新框架只有 URL 输入；`public_video_edit` 自带 `ajax_upload` | **已拍板：两批都补** —— P11e 本批同时补 `news_edit` 封面图 + KindEditor、`banner_edit` 图片上传、`public_video_edit` 的 `ajax_upload`；P11f 再补 G 域统一上传服务（`upload_settings`/`kindeditor_upload`/`upload_file`/`upload_ticket`），两批均不留缺口 |
| F3 | `campus_poster` 富交互：html2canvas + `poster_editor.js` + `poster_canvas` 模板 | 服务端设计与保存全迁；前端 JS/CSS 从旧站只读复用（仅改 URL 与 CSRF 注入），不重写拖拽算法 |
| F4 | 功能码：旧 `cms.banner`/`cms.news`/`cms.video`/`cms.page`/`notice.system` 在新框架无 action 级映射 | 本批新管理路由挂 `FeatureGate::middleware(旧功能码)`，与旧站权限等价；不新增 features 表数据 |
| F5 | 旧站若干写操作未带租户条件（poster_bg/notice/page_content/public_video 等） | 按 C7 先例**保持等价**（不「顺手加固」），但测试用 pt_ 数据 + 当前租户；在 CHANGES 遗留影响中逐条标注 |
| F6 | `ACTION_MAP` 与 `P10dService::adminDockCatalog()` 仍列旧管理入口（未登记即回落旧站 URL） | 本批将 8 个新路由登记进 ACTION_MAP 与 adminDockCatalog，避免上线后管理入口仍跳旧站 |

## 五、测试计划（`tests/p11e_content_test.php`，拟）

服务层（CLI，pt_ 前缀自清）：
1. 海报背景 CRUD：新增/编辑/删除/显隐 + 安全删文件边界（非上传路径不删）；
2. `poster_design` 规范化/预设套用 + 保存/读取 round-trip（tenant 隔离）；
3. 评论三契约：`list` 结构、`post` 登录/字数/发布态/开关四拦截、`article_react` like/flower 去重与计数回更；
4. 公开视频管理：分页/删除（含文件清理）/显隐 + `ajax_upload` 路径校验；
5. 班级通知：save/delete/toggle_top/toggle_status + 已读统计口径；
6. 单页内容：key 白名单、`isRichContentEmpty` 拦截、保存回读；
7. 上传通道（F2 两批都补）：news 封面 / banner 图片 / public_video `ajax_upload` / KindEditor 图片，路径校验（`isValidUploadPath`/`isValidExternalUrl`）与 CSRF 头。

HTTP 段（8910，未启动自动跳过）：8 页 GET 200 + 关键内容、四类 POST 写闭环、comment AJAX 三契约 JSON 字段逐字、`ajax_upload` multipart 响应、news/banner/KindEditor 上传闭环、未登录 302 / 越权 403、ACTION_MAP 入口不再回落旧站。

回归：payment 14 + referral 18 + p11a 8 + p11b 15 + r_tenant 8 + p11c 22 + 本批（目标全绿）。

## 六、风险与回滚

- **富交互风险最高**：`campus_poster` 依赖 html2canvas CDN 与浏览器端 PNG 导出，旧 JS 只读复用时 CDN 可用性与 CSP 需在真机验证；A4/画布尺寸差异记入 CHANGES 遗留。
- **文件删除副作用**：旧 delete 分支会 `unlink` 上传文件，测试必须仅操作 pt_ 造数据，禁止指向真实素材；路径校验沿用 `isValidUploadPath`。
- **旧写操作缺租户条件**：等价迁移保留（F5），测试需限定当前租户并自清。
- 回滚：本批为新增路由/服务/视图 + ACTION_MAP/adminDockCatalog 登记，`git revert` 单提交即可；无 schema 变更（表均已在 schema-clean.sql）；旧站 8 个 action 双端并存期间仍可用。
