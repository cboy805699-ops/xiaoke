# CHANGES-P11e — 内容运营批（F 域）

> 详档体例同 `CHANGES-P11a/b/c/d/f`。开工前精确 diff 见 `docs/DIFF-P11e.md`（commit `0f37706`），F2 上传决策「两批都补」见 `docs/DIFF-P11f.md`（commit `74a6d06`）。

## 一、背景

- P11 遗留域 F 域（内容运营）原估「~13 action」，精确盘点后确认 `home_design` 未注册、`banner_list`/`copybook_edit` 已由既有插件覆盖，**实迁 8 action**：`poster_bg_list`/`poster_bg_edit`/`campus_poster`/`news_comment_ajax`/`public_video_list`/`public_video_edit`/`notice_list`/`page_content_manage`（旧页约 4000+ 行）。
- 新框架已有 banner/news/portal 插件覆盖基础列表与管理，但海报背景、招生海报设计器、评论 AJAX 三契约、公开视频、班级通知、单页富文本编辑六块业务完全没有；相关表（`referral_poster_backgrounds`/`news_comments`/`news_reactions`/`news_comment_reactions`/`public_videos`/`class_notices`/`notice_reads`/`page_contents`）均在 `sql/schema-clean.sql` 中，**本批无 schema 变更**。
- F2 决策经用户拍板改为「两批都补」：本批补 news/banner/video 自带 multipart 上传（等价旧 `news_edit`/`banner_edit`/`public_video_edit` 的 `$_FILES` 通道），P11f 已补统一上传端点（`/system/upload/{ticket,kindeditor,file}`）；KindEditor 富文本资源整目录复用并改指 P11f 端点。

## 二、改动清单

| # | 改动 | 文件 | 说明 |
|---|---|---|---|
| 1 | 内容运营服务层 | `plugins/portal/ContentAdminService.php`（新建，~700 行） | 海报背景 CRUD + seed + public URL 解析 + 安全删文件；海报设计 normalize/preset/layout round-trip；班级通知四操作 + 已读统计；单页 key 白名单 + 富文本空判定；公开视频分页/保存/显隐/删除/ajax_upload；上传通道全防御式复用旧 `uploadFile`/`isValidUploadPath` 等函数 |
| 2 | 评论三契约服务层 | `plugins/news/CommentService.php`（新建） | `identity`（登录 user_id / 访客 session visitor_key）、`list`（success/comments/total/article）、`post`（四拦截逐字 + 500 字限制 + 评论开关）、`react`（like/flower 白名单 + 去重 + news 计数回更） |
| 3 | 内容管理控制器 | `plugins/portal/controllers/ContentAdminController.php`（新建） | 7 个 action：posterBgList/posterBgEdit/campusPoster/noticeList/pageContentManage/videoList/videoEdit；POST 分支逐字校验链 + flash + redirect；`?ajax_upload=1` 返回 JSON |
| 4 | 评论 AJAX 控制器 | `plugins/news/controllers/NewsController.php` | 新增 `commentAjax(Request)`：`action_type=list/post/article_react` 三契约 + 未知操作；`save()` 补 F2 封面上传分支（直传 URL 优先 → `$_FILES['cover_image']` 回退） |
| 5 | 轮播上传补齐 | `plugins/banner/controllers/BannerController.php` | `save()` 把上传移到校验前（仅传文件不填 URL 不被空校验误拦），补 `$_FILES['image']` → `uploadFile('banners')` |
| 6 | 路由与守卫 | `plugins/portal/PortalPlugin.php`、`plugins/news/NewsPlugin.php` | 新路由 20 条（poster-bg 6 / campus-poster 2 / videos 6 / notices 2 / pages 2 / comment-ajax 2）；内容管理页挂 `Auth::requireRole(3)` + 旧功能码 FeatureGate（cms.banner/cms.video/notice.system/cms.page），GET/POST 均挂 CSRF；评论 AJAX 公开挂 CSRF |
| 7 | 入口登记 | `plugins/portal/PortalPlugin.php`（ACTION_MAP/ACTION_FEATURES）、`P10dService.php` | 8 项 ACTION_MAP 全切新路由（无旧站回落）；新增 7 项功能码映射；dock 补「海报背景」项 |
| 8 | 视图 | `plugins/portal/views/content/{poster_bg_list,poster_bg_edit,campus_poster,notice_list,page_content_manage,video_list,video_edit,_kindeditor_assets,_poster_canvas}.php`（新建） + `plugins/{news,banner}/views/form.php` + `plugins/portal/views/_admin_layout.php` | 7 页统一 admin 布局「内容」分组；海报设计器复用旧 `poster_editor.js/css` + canvas；KindEditor 资源指向 P11f 上传端点；news/banner 表单加 file input + `enctype` |
| 9 | 静态资源 | `assets/kindeditor/`（整目录）、`assets/portal/js/{upload-helper,poster_editor}.js`、`assets/portal/css/poster_editor.css` | 从旧站复制并改造：KindEditor uploadJson → `/v2.php?_r=system/upload/kindeditor`，upload-helper ticket → P11f `/system/upload/ticket`；海报设计器纯 DOM 无 URL 依赖 |
| 10 | 框架能力补缺 | `src/Core/Request.php` | 新增 `all()`（GET + POST 合并，POST 同名优先，与 `input()` 取值顺序一致）——内容管理 POST 钩子统一收参 |
| 11 | 回归脚本 | `tests/p11e_content_test.php`（新建） | 19 用例：服务层 10 + HTTP 9（含 multipart 上传闭环、CSRF/302/403、三契约 JSON、功能码门控）；测试数据 `pt_` 前缀 + shutdown 自清 + system_settings/page_contents 快照恢复 |

## 三、逐插件影响面

| 插件 | 改动 | 影响 |
|---|---|---|
| `portal` | 服务层/控制器/7 视图/路由/入口 | 原 banner/news 管理页不变；新增内容分组 7 页统一布局；海报背景 `cms.banner`、视频 `cms.video`（demo 基础版未开通，显示「功能未开通」与旧站等价）、通知 `notice.system`、单页 `cms.page` 功能码门控 |
| `news` | CommentService + commentAjax 路由 + 表单上传 | 公开端点无功能码；评论需登录、点赞/送花需登录（契约内）；封面上传直传 URL 优先于 `$_FILES` |
| `banner` | save 上传分支 + 表单 | 图片上传优先于 URL 校验；不上传文件时 URL 路径照旧可用 |
| `system` | 无代码改动 | KindEditor/uploa d-helper 静态资源改指 P11f 已有上传端点（`/system/upload/{kindeditor,ticket}`） |
| `core` | `Request::all()` 新增 | 纯增量方法，不改任何既有方法签名 |

## 四、验证记录

| 项 | 结果 |
|---|---|
| `php -l` 全量新增/改动文件 | 通过 |
| `tests/p11e_content_test.php`（服务器在线） | **19/19** |
| 全量回归 payment / referral / p11a / p11b / p11c / p11d / p11f / r_tenant / p11e | **138 用例全过**（14+18+8+15+22+14+20+8+19） |
| 路由总数 | 299（+20） |
| 8910 测试服务器 | 已停 |
| 测试数据 | `pt_` 前缀 + shutdown 自清；`poster_design`/`news_comments_enabled` 与 `page_contents` 三页快照恢复；临时功能码 `plan_features(1,cms.video)` finally 恢复 |

**排障记录**：
1. 首次 HTTP 段「全绿」是假象：测试服务器未启动，`$alive=false` 分支直接跳过所有 HTTP 用例。重启服务器后暴露 6 个真实 500：`Request::all()` 不存在（新增方法）、`flashSet` 私有（改 public）、7 个视图 `_admin_layout.php` include 路径多跳一层（`/../../portal/views/` → `/../`）。
2. 海报背景上传后 delete 文件断言失败：PHP `is_file()` stat 缓存导致客户端进程读到删除前的状态 → 加 `clearstatcache(true, $abs)`。
3. demo 基础版无 `cms.video`，视频 POST 写闭环被功能门拦截 → 测试内临时挂 `plan_features(1,18)` 并用 `finally` 恢复，GET 页仍断言「功能未开通」等价行为。
4. 评论 AJAX 未登录用例被前面测试的管理员 cookie 污染 → 改用独立 cookie jar。
5. 服务层 `isValidUploadPath` 回退分支过宽（放行 `ftp://x` 与反斜杠）→ 对齐旧函数语义（非空 + 无 `..`/`\` + 必须 `uploads/` 开头）。
6. 全量回归中 p11b 曾出现 1 例失败：诊断脚本遗留 81 个 `pt_` 用户触发 `canRestoreStudent()` 人数限额 → 清理测试数据后 15/15 恢复，与 P11e 代码无关。

## 五、遗留影响与决策落地

| 决策/约定 | 落地 |
|---|---|
| F2 两批都补（用户拍板） | 本批 news/banner/video 自带 multipart 上传；P11f 统一端点已就绪；KindEditor 改指 P11f 端点，表单直传 URL 优先于 `$_FILES` |
| F3 campus_poster 前端只读复用 | `poster_editor.js/css` 与 `_poster_canvas.php` 从旧站复制，无 URL 依赖；二维码改新 `system/qr?type=mp`；预设/版式走旧函数规范化 |
| F4 旧功能码 FeatureGate | 四组管理页挂 `cms.banner`/`cms.video`/`notice.system`/`cms.page`；`cms.video` demo 未开通显示等价提示；`ACTION_FEATURES` 同步登记 7 项 |
| F5 写操作等价 | insert 带 `tenant_id`；update/delete 按旧站条件（无租户额外条件），未擅自加固租户隔离 |
| F6 ACTION_MAP/dock | 8 项入口全部切新路由；海报背景 dock 登记；`ACTION_FEATURES` 同步 |

**已知差异（等价语义，不擅自加固）**：
- CLI 服务层测试未加载旧 `functions.php`，海报预设/规范化走防御式回退（返回空容器）；真实链路在 HTTP 段 `campus-poster` POST 验证（presetId/title 落 `system_settings.poster_design`）。
- `uploaded_cover_path` 非法时被静默忽略（旧逻辑：两个校验都不过则不替换）；『封面图片路径不合法』仅在编辑旧行封面本身不合法时触发——测试按此口径。
- `noticeSave` 的 `status`/`is_top` 为 checkbox 语义（未勾选字段缺失 → 0），传字符串 `'0'` 仍视为勾选，与旧版一致。
- `ajax_upload` 端点因 demo 无 `cms.video` 被功能门拦截，测试断言该等价行为；写闭环由服务层与临时开通功能码的 HTTP 用例覆盖。

## 六、回滚方案

- 代码：`git revert` 本批提交可独立回退；新增服务/控制器/视图/路由全为增量，`Request::all()` 为新增方法不影响既有调用。
- 静态资源：`assets/kindeditor/` 与 `assets/portal/js/*` 为复制新增，回退后旧 `/assets/kindeditor/` 引用消失，但旧站仍有原资源可回退引用。
- 入口：回退后 8 项 ACTION_MAP 自动恢复 `legacyUrl` 兜底旧站；功能码映射与 dock 项同步回退。
- 数据：无 schema 变更；本批写入的 `poster_design`/`page_contents` 等由测试快照恢复，生产数据未被测试污染。

## 七、后续

- P11 六批（a/b/c/d/e/f）全部完成；剩余 P11 外独立操作：支付回调地址切换（D1，待验收后对账执行）、小程序发版真机检查 7 项。
- 下线清单（G7）前置条件已具备（ACTION_MAP 八项入口已切新路由 + 全量回归通过），待真机验收后再按 CHANGES-P11 第四节执行归档。
- `cms.video` 仅旗舰版开通属套餐设计；如需在 demo 演示公开视频，可在后台调整套餐功能码（非代码缺陷）。
