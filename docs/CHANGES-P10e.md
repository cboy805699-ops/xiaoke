# CHANGES-P10e — 学生门户第五批：作业对话 / 字帖预览

## 一、基本信息

| 项 | 内容 |
| --- | --- |
| 阶段 | P10（学生门户 H5 全量迁移，六批）第五批 |
| 范围 | `plugins/homework/` 补作业对话 2 页（`homework_chat` / `homework_edit`）；`plugins/copybook/` 补学生字帖 4 页（`copybook_print_list` / `copybook_view` / `copybook_preview` / `copybook_download`）；`ACTION_MAP` 登记 6 项；静态资产补 3 个页面 CSS + PDF.js + 字帖导出 JS + 楷体字体 |
| 路由 | 新增 8 条注册（`GET /homework/chat/{id}`、`POST /homework/chat/{id}`、`GET /homework/edit/{id}`、`POST /homework/edit/{id}`、`GET /copybook/view/{id}`、`GET /copybook/download/{id}`，另 2 条 `/copybook/print`、`/copybook/preview/{id}` 改指向新控制器），路由总数 167 → 173（沿用各批次文档增量口径；`php v2.php routes` 实测 180 → 186） |
| 新增文件 | `plugins/homework/HomeworkChatService.php`、`controllers/HomeworkChatController.php`、`views/{chat,edit}.php`；`plugins/copybook/CopybookFileService.php`、`controllers/CopybookStudentController.php`、`views/{print_list_h5,view_h5,preview_h5}.php`；`assets/portal/css/pages/{homework_chat,homework_edit,copybook}.css`、`assets/portal/js/copybook-export.js`、`assets/portal/js/vendor/pdfjs/{pdf.min,pdf.worker.min}.js`、`assets/fonts/Kaiti.ttf` |
| 修改文件 | `plugins/homework/HomeworkPlugin.php`（+4 路由）、`plugins/copybook/CopybookPlugin.php`（学生 4 路由改指向）、`plugins/homework/views/mine.php`（加对话/修改入口）、`plugins/mp/controllers/MpController.php`（`filesaveTicket` 票据 URL 改签新下载路由）、`plugins/portal/PortalPlugin.php`（ACTION_MAP +6、ACTION_FEATURES +4、footerActive +2） |
| 依赖 | 与旧站共用数据库 `school_hdbjwl_cn`、同一会话；复用 P10a 门户布局 / P10dService / P7 mp 票据端点；作业与字帖表均为既有表，**零表结构变更**；字帖 PNG/PDF 导出复用旧站 `modules/copybook_export.php`（只读引入） |

## 二、改动原因

P10a 规划的「P10e：homework_chat / homework_edit 补进 homework 插件；copybook_view / print_list / download 补进 copybook 插件；四类 mp 原生子页 back 联动」尚未落地。此前学生从「我的作业」列表点进详情、老师点评对话、学生修改当天作业，以及字帖打印预览/文件预览/下载，均需回落到旧站 `index.php?action=...`。本批把这 6 个高频入口迁入新框架，并接通小程序 web-view 的录音回跳与字帖下载票据链路，为 P10f 切流收尾做准备。

## 三、旧实现与新路由对照

| 旧页面（action） | 新路由 | 迁移要点 |
| --- | --- | --- |
| `homework_chat.php`（homework_chat） | `GET/POST /homework/chat/{id}` | 双端共用；学生看自己提交、教师/管理员看自己课程的提交；消息列表含提交自身作为首条；文字/图片/视频/音频发送 + 积分点评 + 长按撤回/删除/改积分/删附件；mp 录音票据 + back 联动 |
| `homework_edit.php`（homework_edit） | `GET/POST /homework/edit/{id}` | 仅学生本人当天未点评作业；课程须为已购；媒体用直传 URL 文本输入（新框架无 `upload_file` 路由）；PRG + flash |
| `copybook_print_list.php`（copybook_print_list） | `GET /copybook/print` | 学生字帖打印列表：田字格型进预览、文件型进文件预览；两类均可下载；空态保留 |
| `copybook_view.php`（copybook_view） | `GET /copybook/view/{id}` | 上传文件字帖预览：PDF.js 逐页 canvas / 图片直链 + 失败回落下载；捏合缩放/双击放大/iOS 手势拦截；非文件型 302 回落田字格预览 |
| `copybook_preview.php`（copybook_preview） | `GET /copybook/preview/{id}` | 田字格 A4 预览：`copybook-print-page` body 类 + `@media print` 保真；`COPYBOOK_EXPORT_CONFIG` 导出配置；mp 内 filedl 下载 |
| `copybook_download.php`（copybook_download） | `GET /copybook/download/{id}` | 无路由守卫，控制器内判定票据（小程序 filedl）或登录会话；上传文件走 cURL HEAD 探测/本地 realpath 防穿越，田字格走 GD 导 PNG / 纯 PHP 拼 PDF；小程序 web-view 内 `inline`、否则 `attachment` |
| 我的作业列表 | `views/mine.php` 补链接 | 每条提交加「查看详情/对话」与未点评时的「修改」入口 |

## 四、行为说明（与旧版逐条对照）

1. **作业对话权限**：学生要求 `submission.student_id == 当前 user_id`；教师/管理员要求 `courses.teacher_id == 当前 user_id`（管理员非课程负责人同样无权，与旧版 `isTeacher()` 分支一致）。路由只挂登录守卫，功能码由 `ACTION_FEATURES` 表达；POST 挂 `Csrf::middleware()`。
2. **消息列表**：把提交本身作为第 1 条消息（学生气泡），其后 `homework_reviews` 按 `reviewer_id == submission.student_id` 决定气泡方向；`message_type` 1 文字/2 图片/3 视频/4 音频/5 积分，展示与旧版一致。
3. **发消息校验**：学生允许 1–4、教师 1–5；类型 1 必须 `content`、2/3/4 必须 `file_path`；积分 0–100 且同一提交只能奖励一次（`SUM(student_points)>0` 判断）。附件路径白名单：`uploads/` 开头且无 `..`/反斜杠，或 `http(s)://` 外链（对齐旧 `isValidUploadPath()` / `isValidExternalUrl()`），不合法则丢弃。微信订阅消息按既定决策**移除**。
4. **积分与事务**：教师发积分写 `homework_reviews`（type=5, points>0）+ `student_points`（description=`作业点评积分：{course_name}`）+ `homework_submissions.status=1`，并把站内信 `messages.msg_type=2`、`extra_data={"type":"homework_review","submission_id":N}` 发给对方（跳过自己）；学生回复发给课程教师，无教师时通知全部管理员。全部写入包在 `Db::transaction()` 内，修复旧版顺序写的不一致风险。
5. **长按操作**：`recall` 仅作者本人、`delete` 仅教师、`update_points` 仅教师且 1–100（同步 upsert `student_points`）、`remove_file` 教师或提交人且路径必须在提交 JSON 内（空数组写 `null`，**不删物理文件**）；积分消息撤回同步删积分记录，全事务。
6. **作业修改**：本人 + `submitted_at` 是今天 + `status != 1` + 课程在已购列表，与旧版一致；媒体改为每行一个直传 URL（新框架无通用 `upload_file` 路由，既有 mp 直传端点保留），成功 PRG + flash。
7. **字帖权限口径**：学生端 print/preview/view/download 路由只挂登录守卫（与 P10b/P10d 学生域一致），`copybook.system` 功能码由 `PortalPlugin::ACTION_FEATURES` 表达；控制器内学生只读 `status=1`。下载路由无守卫是为兼容小程序 `wx.downloadFile` 的票据免会话场景，控制器内票据无效返回 403 纯文本。
8. **文件字帖预览**：`type=2` 用 PDF.js（`/assets/portal/js/vendor/pdfjs/`）逐页渲染到 canvas，`IntersectionObserver` 懒加载；图片用 `directUrl`（CDN/`uploads/` 静态直链）失败时回落 `fileUrl`；非文件型 302 到田字格预览，避免空白。
9. **田字格预览保真**：`body.copybook-print-page` + 拷入的完整 `copybook.css`（含 `@media print`、A4 分页、`-webkit-print-color-adjust:exact`）；`tianzi-*` 网格 DOM 与旧模板一致；二维码按决策不画（仅保留占位容器）。
10. **下载实现**：先 `ob_end_clean()` 清空所有输出缓冲，避免破坏二进制；上传文件型：云地址用 cURL HEAD 探测 + GET 分块 flush，本地文件 `realpath` 后校验位于 uploads 根内（防目录穿越），缺失 404；田字格型：复用旧 `copybook_export.php` 的 `outputCopybookPagePng()` / `outputCopybookPdf()`，响应头带 `Content-Disposition` 的 `filename` + `filename*=UTF-8''`（rawurlencode），小程序 web-view 内 `inline` 否则 `attachment`。
11. **票据 URL**：`MpController::filesaveTicket()` 由旧站 `index.php?action=copybook_download` 改为签新框架 `TenantResolver::url('copybook/download/{id}', ['ticket'=>..., 'app'=>'tenant', 'tenant'=>slug, 'format'=>...])`，票据文件仍落旧 `data/mp_tickets`，新旧入口票据互通，旧站下载页继续兼容历史票据。
12. **mp back 联动**：作业对话页录音按钮在 mp 环境 POST `/mp/homework/record-ticket` 换票据，`wx.miniProgram.navigateTo('/pages/record/record?ticket=&sid=&tenant=&back=')` 带当前页 URL（去 `_r` 戳），并监听 `pageshow` 刷新；字帖列表/预览/文件预览的下载按钮 POST `/mp/copybook/filesave-ticket` 后跳 `/pages/filedl/filedl?url=&name=&kind=`（该原生页不传 back，与旧版一致）。**注意**：原生页 `_sanitizeBackSrc()` 白名单要求 back 含 `index.php`，而新框架 URL 为 `/v2.php?_r=...`，当前会落到 web-view 的 `_lastH5Src` 兜底（仍回到作业详情）；P10f 切流时随 H5_BASE 一并调整原生页白名单。
13. **有意差异**：媒体发送改为填直传 URL（无 `upload_file` 路由）；自定义积分档位保存接口未迁（`pointsPresets` 固定 `[5,10,15,20]`）；媒体预览手势简化为点按关闭；找不到提交时用 flash + redirect（旧版同）。

## 五、决策与边界

- 作业对话/修改归属 `homework` 插件、字帖学生页归属 `copybook` 插件，视图统一 `require ../../portal/views/_layout.php` 复用 P10a 门户布局，不新增插件。
- 上传文件字帖的**后台管理页**（`copybook_list` / `copybook_edit` / `copybook_upload` / `copybook_char_library`）不属学生 web-view 链路，留待管理端迁移；本批只迁学生查看/下载页。
- 微信订阅消息、微信登录/绑定按 P9/P10d 决策继续移除；本批不改动旧站文件（PDF.js / 导出版权资源只读拷贝）。
- 字帖 PNG/PDF 导出依赖 GD + 楷体字体（`assets/fonts/Kaiti.ttf` 已拷入），纯 PHP 拼 PDF 无第三方库；二维码按决策不画。
- 四类 mp 原生子页中：录音（`record`）与字帖下载（`filedl`）的 H5 侧链路本批接通；PDF 选文件（`pdfpick`）的 H5 发起页 `copybook_upload` 未迁，仍走旧站回落；订阅（`subscribe`）不传 back，保持原样。
- 旧站 `pages/` 与 CSS/JS 原文件只读拷贝，未修改；web-view 迁移顺序不变（P10f 切流收尾）。

## 六、验证记录

**自动回归 46/46 PASS**（脚本 `/tmp/p10e_test.sh`，自造 P10e- 前缀数据、可重复运行）：

| 分组 | 项数 | 结果 |
| --- | --- | --- |
| 学生/教师登录 + 未登录守卫（6 个页面） | 8 | ✅ 全过（302 → auth/login） |
| 页面 200 无 PHP 错误（作业列表/对话/修改/教师对话/字帖 4 页） | 8 | ✅ 全过 |
| 类型回落（田字格 view → preview） | 1 | ✅ 全过 |
| 关键元素（对话消息区/输入区/票据入口、列表对话入口、A4/Tianzi 网格、PDF.js 等） | 10 | ✅ 全过 |
| CSRF token | 1 | ✅ 全过 |
| 写操作（发消息/积分/重复积分拒绝/无 CSRF 403/积分入库/status 更新/改积分/撤回/越权拒绝/修改作业回写） | 12 | ✅ 全过 |
| 字帖下载（PNG/PDF 魔数、Content-Disposition、缺文件 404、未登录跳登录） | 5 | ✅ 全过 |
| 路由登记 | 2 | ✅ 全过 |

**写操作实测要点（数据已清理）**：

1. 学生发文字消息 → `{"success":true}` 入库；教师发 10 积分 → `student_points` 写入、作业 `status=1`、站内信送达；重复积分被拒；无 CSRF → 403。
2. 教师改积分 10→15 → 积分记录同步；学生撤回自己消息成功、撤回教师消息被拒。
3. 修改作业 POST → 302 PRG，content/images 回写；已点评作业被拒。
4. 字帖导出 PNG 魔数 `89504e47`、PDF 魔数 `25504446`；`Content-Disposition` 带 `filename*=UTF-8''`；文件型字帖缺源文件 → 404；票据免会话下载 200。

**交叉回归**：P10a 38/38、P10b 31/31、P10c 34/34、P10d 69/69 全过。同步更新两条过时断言：P10a「未迁移入口 my_courses → 旧站」改为「已迁移入口走新路由」（P10b 已迁）、P10b「未迁移入口 message_list → 旧站」改为「已迁移入口走新路由」（P10c 已迁）；P10d/P10c 视频与消息测试数据重植后复跑全过。

**数据清理**：测试作业（`homework_submissions` / `homework_reviews` / `student_points` / 关联 `messages`）、测试字帖（`copybooks`）、P10c 消息与班级通知、P10d 视频与进度全部删除；`courses.id=12.teacher_id` 恢复 `NULL`、`student_courses.id=28` pending 清空、`users.id=55` 资料恢复；测试服务器已停。

## 七、回滚方案

1. 删除 `plugins/homework/HomeworkChatService.php`、`controllers/HomeworkChatController.php`、`views/{chat,edit}.php`；`plugins/copybook/CopybookFileService.php`、`controllers/CopybookStudentController.php`、`views/{print_list_h5,view_h5,preview_h5}.php`；拷入的 CSS/JS/字体资产。
2. 撤销 `plugins/homework/HomeworkPlugin.php` +4 路由、`plugins/copybook/CopybookPlugin.php` 学生路由指向、`plugins/homework/views/mine.php` 入口链接。
3. 回退 `plugins/mp/controllers/MpController.php` 的 `filesaveTicket()` 票据 URL（改回 `tenantAppUrl('copybook_download', ...)`）。
4. 撤销 `plugins/portal/PortalPlugin.php` 中 6 条 ACTION_MAP、4 条 ACTION_FEATURES、2 条 footerActive 映射。
5. 回退 `README.md` / `docs/CHANGELOG.md` / `docs/REFACTOR-PLAN.md` 的 P10e 段落。
6. 本批纯代码迁移、零表结构变更；票据文件新旧互通，回滚后小程序下载仍可走旧站 `copybook_download`；历史测试数据已清理。
