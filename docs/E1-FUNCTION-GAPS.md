# E1-FUNCTION-GAPS — 批次 E1 功能缺口审计（R4-F1 作业提交 / R4-F2 字体统一）

> 维护人：pm（新实例）。产出日期：2026-12-08。性质：**纯只读审计 + 执行计划**，未改任何代码、未 commit。
> 上游：`docs/CHANGES-P11.md` §8（用户硬决策：全部页面按旧版还原）、`docs/PARITY-R2-PLAN.md` §2.1/§6（b 类精简嫌疑、E0 记录）、`docs/R3-VISUAL-ROLLBACK-PLAN.md`（管理端视觉回退，与 F2 有交集）。
> 基线：旧站 `D:/xiaoke`（只读基准），新框架 `D:/xiaoke1`（工作区含 E0/E0-b 未提交改动）。
> 结论摘要：**F1 是真实功能缺口而非换皮债**——旧版 467 行提交页的「选文件 → 七牛直传/服务器中转 → 预览删除 → 双数组入库 → 通知管理员/老师」整条链路在新版被替换为两个手填 URL 文本框，且今日拦截口径、跳转、文案、空态均被改写；必须补回。F2 的 13 页 body 字号本身已是 14px，真正不一致的是内联字体栈/硬编码色与 `checkin/detail` 表格 13px，且该批与 R3-0/R3-4 高度重叠，建议并入 R3 执行而非单起批次。

---

## 1. R4-F1 — 作业提交（旧 `pages/homework_submit.php` vs 新 `plugins/homework/views/submit.php`）

> **状态：已实现（待验证）（2026-12-08）**。ui-dev 已按本清单还原文件选择/直传/预览删除、`$_FILES` 回退、URL 校验与 20 上限、通知管理员/老师、空态「去选课」、已提交完成卡及页头文案；保留「文字说明」与按课程粒度的当日拦截。冒烟与全量回归见交付报告。

### 1.0 引用记号

| 记号 | 文件 |
| --- | --- |
| O | `D:/xiaoke/pages/homework_submit.php` |
| CSS-O | `D:/xiaoke/css/pages/homework_submit.css`（3604 B，旧站完整页面样式） |
| V | `D:/xiaoke1/plugins/homework/views/submit.php`（E0 后 51 行） |
| C | `D:/xiaoke1/plugins/homework/controllers/HomeworkController.php` |
| P | `D:/xiaoke1/plugins/homework/HomeworkPlugin.php` |
| H | `D:/xiaoke1/assets/portal/js/upload-helper.js`（361 行，仅第 153 行票据 URL 改指新端点） |
| UC / US | `plugins/system/controllers/UploadController.php` / `plugins/system/SystemService.php` |
| EDIT | `plugins/homework/views/edit.php` + `HomeworkChatController.php:148-207`（P10e 修改作业） |

判定口径：**已有**＝功能等价；**简化**＝入口还在但口径/文案/字段缩水；**缺失**＝新版完全没有；**增量**＝新版多出、旧版没有。

### 1.1 逐项差异清单

#### A. 页面入口、状态与布局

| # | 旧版功能点 | 新版现状 | 判定 | 复刻方案 |
| --- | --- | --- | --- | --- |
| A1 | 登录 + 学生身份守卫（O:2,6-9 `requireLogin`/`isStudent`） | P:24 `Auth::requireUser` + `homework.student` 功能码；未断言 role=1 | **简化** | C:submitForm/submit 入口补 `Auth::hasRole(1)` 判定（或 `Auth::requireRole(1)`），错误文案沿用旧「您没有权限访问该页面」并 redirect 门户；保留功能码门控 |
| A2 | 今日已提交全局拦截（O:23-29，不区分课程，取当天最新一条） | C:167-173 按 `student_id + course_id + CURDATE()` 计数，允许同日多课程提交 | **简化（业务口径变化）** | C:167-173 改回全局：`SELECT * FROM homework_submissions WHERE student_id=? AND tenant_id=? AND DATE(submitted_at)=CURDATE() ORDER BY submitted_at DESC LIMIT 1`；供 A3 复刻 |
| A3 | 「今天已提交过作业」完成卡 + 「修改作业」/「返回列表」双按钮（O:31-53） | 无；重复提交只出错误文字 | **缺失** | V:22 之上插入分支：控制器把 A2 的 `$todaySubmission` 传入视图；按钮分别指 `homework/edit/{id}` 与 `homework/mine`（旧 `homework_list` 新路由），样式用 `xk-card/xk-btn` 或 CSS-O 的 `.already-submitted/.success-icon/.action-buttons` |
| A4 | 顶部页头「提交作业」+ 右上「作业列表」按钮（O:206-215） | V:15-20 标题「今日作业提交」+ 右上「返回」→ `homework/mine` | **简化** | V:16 文案改「提交作业」，V:18 改 `xk-btn xk-btn-sm outline` + `fa-list` + 文案「作业列表」，链接到 `homework/mine`（旧 `homework_list` 的等价路由） |
| A5 | 无课程时空态「您还没有报名任何课程」+「去选课」→ `course_list`（O:218-225） | C:145-148 仍渲染空 `<select>`；V:29-32 只有「请选择」 | **缺失** | 控制器传 `$courses`，V:22 加 `if ($courses === [])` 分支，复用 `xk-empty` 或 CSS-O `.empty-state/.empty-go-course-btn`，链接 `TenantResolver::url('course/student_course_list')`（按 ACTION_MAP 的 `course_list` 映射核） |
| A6 | `renderHeader('上传作业','page-student')` + `css/pages/homework_submit.css?v=pages-3`（O:32,202-203） | V:13 `admin_layout_header('提交作业','学员','',false)`，无页面 CSS | **缺失（静态资源）** | 拷 CSS-O → `assets/portal/css/pages/homework_submit.css`（原样，`diff` 应为空）；`_admin_layout.php:121` 的 `admin_layout_header()` 加可选第 5 参 `$extraCss=''` 并在 `:129` 前输出 `<link>`，V:13 传 `/assets/portal/css/pages/homework_submit.css?v=pages-3`。此为共享文件最小改动，须与 R3-0 改 `_admin_layout.php` 时协调保留 |
| A7 | 底部 `renderFooter('homework')`（O:467） | V:51 `admin_layout_student_footer_nav()` | **已有** | 保持 E0 现状，勿改 |
| A8 | 文档标题「上传作业」 | V:13「提交作业 · 销课云 v2」 | **简化** | 随 R3-0 布局统一改「上传作业 - {机构名}」；如 R3-0 未落地则 V 层标题改「上传作业」 |

#### B. 表单字段与上传控件

| # | 旧版功能点 | 新版现状 | 判定 | 复刻方案 |
| --- | --- | --- | --- | --- |
| B1 | `<form enctype="multipart/form-data" id="submitForm">`（O:236） | V:26 普通 POST 表单，无 enctype/id | **缺失** | V:26 补 `enctype="multipart/form-data" id="submitForm"`；直传 JS 依赖 `getElementById('submitForm')` |
| B2 | `csrfField()`（O:237） | V 无隐藏域；P:33 POST `/submit` **未挂** `Csrf::middleware()`（对比 P:40/42 的 edit 挂了） | **缺失（低风险）** | V 表单内加 `\App\Core\Csrf::field()`；是否给 P:33 挂中间件须单独决策——挂了会改变现有自动化 POST 用例，建议本批只加隐藏域不挂中间件，与旧版「有字段、中间件由旧框架统一」等价 |
| B3 | 课程 `<select required>` + 旧提交值 `selected` 回显（O:240-245） | V:29-32 required 有，但无 `selected` 回显，占位文案「请选择」 | **简化** | V:31 补 `<?= (int)($postedCourseId ?? 0) === (int)$c['id'] ? ' selected' : '' ?>`，占位文案改「请选择课程」；控制器校验失败时把 `course_id` 回传视图 |
| B4 | 「文字说明」输入框 | V:34-37 textarea | **增量** | **建议保留**。旧版后端 O:57 收 `$_POST['content']` 并写入 O:149，只是前端无框；保留不改变等价性，且 C:156 已依赖该字段。若严格逐字还原，则隐藏该 textarea 但仍传空 content |
| B5 | 「上传图片 / 视频」label + `fa-cloud-arrow-up`（O:248-249） | 无 | **缺失** | V:38-45 两个手填 URL 行整体删除，换成 O:248-264 的上传区结构（class 沿用 CSS-O，或映射为 `xk-form-row`） |
| B6 | `btnPickImages` / `btnPickVideos` 两个图片/视频选择按钮（O:251-258） | 无 | **缺失** | 按 O:251-258 原样复刻 `<button type=button class=upload-btn id=...>`，图标 `fa-image`/`fa-video`，文案「图片」「视频」 |
| B7 | `<input type=file name=images[] id=imagesInput accept=image/* multiple hidden>`（O:260） | 无 | **缺失** | 按 O:260 原样复刻；视频同理 O:261（`videos[]`/`videosInput`/`accept=video/*`） |
| B8 | 提示「可上传多张图片和多个视频，上传后可在下方删除」（O:262） | 无 | **缺失** | 原样复刻到 `.form-hint` |
| B9 | `<div class=upload-list id=uploadList>` 预览容器（O:263） | 无 | **缺失** | 原样复刻；配套 CSS 来自 A6 的 CSS-O（`.upload-list/.upload-item/.upload-thumb/.upload-icon/.upload-info/.upload-delete`） |
| B10 | 提交按钮「提交作业」+ `fa-paper-plane` + `btn-block`（O:266） | V:46「提交」 | **简化** | V:46 文案改「提交作业」，图标 `fa-paper-plane`，class 加 `xk-btn-block` 或保留 CSS-O `.btn-block` |
| B11 | 旧表单无手填「图片路径/视频路径」文本框 | V:38-45 两个逗号分隔 URL 输入框 | **增量（且属错误路径）** | 删除 V:38-45；URL 输入由 B6/B7 的文件选择 + B12 的直传隐藏域取代；模型层不再调用 C:210-218 `paths()` 解析手填串 |

#### C. 前端直传、预览删除与回退

| # | 旧版功能点 | 新版现状 | 判定 | 复刻方案 |
| --- | --- | --- | --- | --- |
| C1 | 引入 `js/upload-helper.js?v=3`（O:274） | 无 | **缺失（资源已就位）** | V 尾部加 `<script src="/assets/portal/js/upload-helper.js?v=5"></script>`；H 与旧版**仅第 153 行不同**（已改指 `/v2.php?_r=system/upload/ticket`），无需再拷贝或修改脚本，非静态资源缺口 |
| C2 | `pendingImages/pendingVideos` 多选累计、`DataTransfer.syncInput()` 回写文件列表（O:282-293,359-375） | 无 | **缺失** | 整段照抄 O:275-381 到 V 尾部 `<script>`（先做 DOM 存在性守卫，O:280 已有） |
| C3 | 缩略图 `URL.createObjectURL` + `formatSize` + `buildItem` + 逐项删除/重排（O:295-357） | 无 | **缺失** | 照抄 O:295-357；图片缩略图与删除按钮的视觉来自 A6 CSS-O；**可复用 EDIT 的 `edit.php:53-81` 已上传图片/视频网格 + `:85-100` 预览遮罩 JS** 作为「已入库媒体」回显（A3 修改入口跳过去的页面已具备） |
| C4 | 按钮点击触发隐藏 input（O:377-378）与 `change → acceptFiles`（O:380-381） | 无 | **缺失** | 照抄 O:377-381 |
| C5 | 提交前置校验「请先选择要上传的图片或视频」（O:386-391） | 无；C:164-166 允许纯文字提交 | **缺失** | 照抄 O:386-391；但为保留 B4 增量，条件改为「无文件且 content 也为空」才 `alert` |
| C6 | 图片 `XkUpload.uploadImage` 压缩直传（长边 1600/JPEG 0.82，H:95-146,203-212） | 无 | **缺失** | 照抄 O:437-448 的 `uploadOne()` 图片分支；H:203 已提供 API，`subdir='homework'` 与 US:794 白名单一致 |
| C7 | 视频 `XkUpload.uploadMedia` 原样直传（H:218-225，无客户端超时） | 无 | **缺失** | 照抄 O:449-459；US:832 对 media 扩展名放宽 `fsizeLimit` |
| C8 | 进度文案「图片上传中 i/n…」「视频上传中 i/n…」+ 按钮禁用/恢复（O:396-407,444,454） | 无 | **缺失** | 照抄 O:383-435 |
| C9 | 直传成功后写 `image_urls[]`/`video_urls[]` 隐藏域，禁用 file input 后 `submitForm.submit()`（O:415-435） | 无 | **缺失** | 照抄 O:415-435；后端按 D2 接收 |
| C10 | 未配置云存储或任一上传失败 → `fallback()` 保持原文件走服务器中转（O:409-413,446-459） | 无 | **缺失** | 照抄 O:409-413；服务端中转由 D4 + UC:24-42/US:747-788 承接。**注意：** C:submit 目前不读 `$_FILES`，D4 是必需项而非可选项 |
| C11 | 票据端点 `index.php?action=upload_ticket` | 已由 H:153 改指 `/v2.php?_r=system/upload/ticket`，UC:45-58 + US:791-838 实现 | **已有** | 无需改动，只验证票据 `direct:false` 时前端确实回退 |

#### D. 后端校验、上限、写入与通知

| # | 旧版功能点 | 新版现状 | 判定 | 复刻方案 |
| --- | --- | --- | --- | --- |
| D1 | `course_id<=0 → '请选择课程'`、非已购 → `'您未购买该课程，无法提交作业'`（O:72-75） | C:160-163 `'请选择已购课程'` | **简化** | C:161-163 拆成两条旧文案，复用 C:200-208 `myCourses()` 的 `array_column` 结果 |
| D2 | `image_urls[]`/`video_urls[]` 各 `array_slice(...,0,20)` + `validateDirectUploadUrl($url,'homework')`（O:69-70,84-102） | C:157-158 `paths()` 解析手填逗号串，**无校验、无上限** | **缺失（安全 + 等价）** | C:151 起：先 `if (function_exists('validateDirectUploadUrl'))`（插件全量注册时 `MpPlugin::register()`→`bootLegacyServices()` 已加载 `D:/xiaoke/modules/functions.php:3580-3603`，可稳用）；对每个数组 `array_slice(...,0,20)` 后逐条校验，非法 URL 丢弃并累计 `$uploadErrors`。**复用样式**：`plugins/news/controllers/NewsController.php:185-198` 的「直传 URL 优先 + `$_FILES` 回退」 |
| D3 | `$_FILES['images'/'videos']` 多文件，`collectUploads()` 各限 20、`uploadFile($file,'homework')`、失败逐条收集（O:104-138） | 完全无 `$_FILES` 处理（C:151-188 只用 `$req->input`） | **缺失** | C 内照抄 O:104-138 的闭包；`uploadFile` 由 `SystemService::bootLegacy()`（US:21-24）加载。可改为调 US:747-788 `uploadFiles()`，但该函数写死 `subdir='homework'`（US:759,777）且出参是 `{files:[{name,path}]}`，需包装成 O 的 `$store[]=$result['path']` 口径；建议直接 `\uploadFile()` 以逐字等价 |
| D4 | 内容为空且图片/视频均为空 → `'请上传图片或视频'`；含上传失败则 `'上传失败：…'`（O:76-77,140-143） | C:164-166 `'请填写文字或上传图片/视频'` | **简化** | C:164-166 + D2/D3 之后按 O:140-143 重写；保留 B4 content 参与判定 |
| D5 | `homework_submissions` 写入 `submitted_at=date('Y-m-d H:i:s')`、`json_encode(...,JSON_UNESCAPED_UNICODE)`（O:146-154） | C:177-186 依赖 DB `DEFAULT CURRENT_TIMESTAMP`、普通 `json_encode` | **简化** | C:177-186 补 `'submitted_at' => date('Y-m-d H:i:s')`，两处 `json_encode` 加 `JSON_UNESCAPED_UNICODE`（schema `sql/schema-clean.sql:258-269` 已支持，不需改表） |
| D6 | 提交成功写入 messages 通知全部管理员 + 老师，标题「新作业提交」、正文含学生/课程名、`msg_type=MSG_TYPE_HOMEWORK`、`extra_data={type,submission_id}`（O:156-184） | 无通知 | **缺失（真实业务功能）** | C:186 之后按 O:156-184 插入；复用 `plugins/homework/HomeworkChatService.php:279-286` 的消息结构（`MSG_TYPE_HOMEWORK=2`，`MessageService::MSG_TYPE_HOMEWORK=2`），租户条件用 `TenantResolver::id()`，避免依赖旧全局常量 |
| D7 | 部分文件失败时成功提示追加「（部分文件未上传成功：…）」（O:186-190） | 无 flash，直接 redirect `homework/mine` | **缺失** | 用 `CourseService::flashSet`（EDIT 的 `HomeworkChatController.php:193` 已用）或框架 flash 通道，写 `'作业提交成功！'` + 失败明细；框架无 flash 时用 session 键并在 V:23-25 的 `xk-flash` 渲染 |
| D8 | `catch(Throwable)` → `'保存失败，请稍后重试'`（APP_DEBUG 附详情）（O:192-197） | 无 try/catch | **缺失** | C:177-186 外包 `Db::transaction` + `try/catch`，错误走 V 的 `xk-flash error` |
| D9 | 成功跳转 `homework_list`（O:191） | C:187 跳 `homework/mine` | **简化** | `homework/mine` 是旧 `homework_list` 的新路由等价（PARITY-R2 §6），**保持现状**即可；仅补 D7 flash |
| D10 | 错误提示区 `alert alert-danger` + `fa-exclamation-circle`（O:228-230） | V:23-25 `xk-flash error` | **已有（等价）** | 保持 E0 的 xk-flash，不改样式 |

### 1.2 复刻顺序与复用点（给实施的精确指引）

1. **后端先行**：`C:151-188 submit()` 按 D1→D2→D3→D4→D5→D6→D7→D8 重写；`C:210-218 paths()` 删除或仅保留为兼容手填 URL 的兜底（D2 的新数组输入优先）。`A2/A3` 的当日查询移到 `submitForm()` 与 `submit()` 共用私有方法。
2. **视图其次**：以 E0 后的 `V:12-51` 为壳（`admin_layout_header/footer` 与 `xk-*` 保留），把 `V:15-20` 页头按 A4 改，`V:22-49` 表单按 A3/A5/B1-B11 换成 O:206-268 的结构（class 用 CSS-O，容器仍用 `xk-card`，避免与 F2「去内联样式」冲突）；A6 引入页面 CSS。
3. **前端最后**：O:275-465 整段脚本贴到 V 尾部（约 190 行），只改两处：脚本 src 指新资源（C1）、提交校验兼容 B4 的 content（C5）。
4. **复用边界（重要澄清）**：协调者提示的「homework/edit 已实现媒体直传」**与代码不符**——`plugins/homework/views/edit.php:51-80` 明确写「新框架不提供文件上传入口」，只有两个手填 URL textarea；它可复用的是 `:53-81` 已上传媒体回显网格 + `:85-100` 图片预览遮罩 JS，以及 `HomeworkChatController.php:172-195` 的校验/flash 写法。**直传实现样板**应取：H 的用法二注释（`:13-15`）与 `uploadImage/uploadMedia`（`:203-225`）、`plugins/portal/views/content/video_edit.php:63-79` 的脚本引入与 XHR 回调、`NewsController.php:185-198` 的直传优先 + `$_FILES` 回退。
5. **静态资源清单**：需新增拷贝 1 个文件 → `assets/portal/css/pages/homework_submit.css`（源 CSS-O，原样）。`assets/portal/js/upload-helper.js` 已在库中且仅票据 URL 一处差异，**不拷、不改**。字体图标沿用布局已加载的 fontawesome，无需新增。
6. **测试口径**：新增定向用例应覆盖 ①无课程空态「去选课」；②已提交完成卡；③图片/视频多选与逐项删除；④直传 URL 合法入库（20 上限、非法 URL 丢弃）；⑤未配七牛时 `$_FILES` 回退成功；⑥管理员/老师收到「新作业提交」消息；⑦部分失败 flash 文案；⑧同日多课程按旧版被拦截；⑨role≠1 被拒。全量 10 套件 162 用例须保持全绿。

---

## 2. R4-F2 — 13 页字体统一方案

### 2.1 现状判定

- 13 页的内联片段**首句都是 `body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}`**——字号确实是 14px，与 `assets/portal/css/admin.css:48-55` 的 14px 基准相同。真正的不一致是：①内联 `font` 把字体栈写死成 3 段（缺 `"Segoe UI"`），且把 `background`/`color` 硬编码为 `#f5f6f8/#222`（R3 目标背景 `#f3f5f9`、文字 `#1a1f36`）；②`checkin/views/detail.php:7` 的表格被 `font-size:13px` 压小；③内联 `<style>` 在 `<!doctype>` 之后输出，覆盖 `admin_layout_nav()`（`_admin_layout.php:103-114`）先于 doctype 注入的 CSS；④每页带自己的 `.panel/.wrap/h1{22px}`，与统一组件不是一套。
- R3 全局基座（`docs/R3-VISUAL-ROLLBACK-PLAN.md` §1.1/§2）会把 `admin.css` token 换成旧版蓝紫、字体栈改 `"Microsoft YaHei",sans-serif`、正文仍 14px。因此 F2 的终态应与 R3 一致：**删掉内联 body font/硬编码色，统一继承布局 CSS**；不要反过来把 admin.css 改成这 13 页的写法。

### 2.2 逐页处理表

统一做法（每页均适用）：删除该页 `<style>` 中的 `body{font:...}`，保留结构类（`.wrap/.panel/table`）直到 R3 逐页换组件；页面仍由 `admin_layout_nav()` 注入的 `admin.css`（R3 后叠加 `ui-kit.css`/`style.css`）提供 `body{font-size:14px}`。不得只改 `font-size` 数值而留下内联 `font` 简写。

| # | 视图（行号） | 要删除/覆盖的片段 | R3 后目标 | 仅改样式验收点 |
| --- | --- | --- | --- | --- |
| 1 | `plugins/checkin/views/tasks.php:7` | `body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}`；`h1{font-size:22px}`；`.panel`/`table` 硬编码 | 去 body font；保留表格数据列 | 打卡任务列表 ID/标题/周期/天数/参与人数/打卡数/状态/编辑/记录/结束/删除全部在 |
| 2 | `plugins/checkin/views/task_form.php:7` | 同上 + `label{...13px}`、`input,textarea,select{font:inherit}` | 去 body font；`font:inherit` 可留 | 标题/描述/天数/起止日期/参与学生勾选/封面图/示例视频字段与保存/返回在 |
| 3 | `plugins/checkin/views/detail.php:7` | 同上 + **`table{...font-size:13px}`（改继承 14px 或交 `.xk-table`）**；`h1{22px}`；`.tag{12px}` | **表格回 14px**，其余标签尺寸按 R3 组件 | 基准日/任务期、四种筛选、催打卡按钮、对账表格列、空态全在；无 13px 表格 |
| 4 | `plugins/checkin/views/records.php:7` | 同 #1（无 13px 表格） | 去 body font | 打卡记录表格 9 列与「点评」入口在 |
| 5 | `plugins/checkin/views/review.php:8` | 同 #2（`label{margin-bottom:14px}`） | 去 body font | 学生/日期/内容展示与评级/评分/点评/保存/返回在 |
| 6 | `plugins/checkin/views/student_records.php:7` | 同 #1 + `.tag{12px}/.err/.miss/.ok` 颜色硬编码 | 去 body font；颜色交 R3 token | 日期矩阵、累计评分、缺勤红色标记、明细表、错误文案在 |
| 7 | `plugins/copybook/views/list.php:8` | 同 #1（含 `.empty`/`a{margin-right:8px}`） | 去 body font | 上传字帖/+新建字帖/字库管理/学生可见列表与字帖表格列在；flash 渲染在 |
| 8 | `plugins/copybook/views/preview.php:12` | 同 #1 + `.cell{font-size:26px}`（字帖格内容，**保留**，属业务排版）；`h1{22px}` | 只去 body font，格字号 26px 不动 | 打印/PDF 入口、格子矩阵与 `@media print` 规则在 |
| 9 | `plugins/copybook/views/print_list.php:7` | 同 #1 | 去 body font | 可打印字帖列表与「预览/打印」入口在 |
| 10 | `plugins/homework/views/manage.php:7` | 同 #1 + `form{display:flex...}`、`h1{22px}`、统计卡 `font-size:20px/12px` | 去 body font；统计卡字号可保留 | 课程/状态筛选、总提交/待点评/已点评三数、我的作业、列表 8 列与点评/删除入口在 |
| 11 | `plugins/homework/views/review.php:8` | 同 #2（`.err` 硬编码） | 去 body font | 学生/课程/提交时间、内容、点评内容/奖励积分/保存/返回在 |
| 12 | `plugins/course/views/form.php:13` | `body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}`（多行 `<style>` 首行）+ `h1{font-size:22px}` | 去 body font；表单行交 R3 组件 | 课程编辑字段（名称/老师/课时/价格/状态等）与错误文案、保存/返回在 |
| 13 | `plugins/student/views/form.php:13` | 同 #12（`input,select{font:inherit}`） | 去 body font | 学员编辑字段与错误文案、保存/返回在 |

### 2.3 F2 验收口径（每页统一）

1. **只改样式**：不改任何表单 `name`、action、CSRF 隐藏域、按钮文案、链接、PHP 变量与 SQL；diff 中不得出现业务行增删。
2. **字体**：目标页无 `body{font:` / `font-family:` 内联覆盖；浏览器 computed `body` 字号 14px、字体栈与同批其他管理页一致；`checkin/detail` 表格 computed 14px。
3. **结构**：页头唯一、底栏仍 5 项且蓝色（E0-b 的 `footer-nav.css` 不得回退）、无 `<style>` 与布局 CSS 的冲突色（R3 后为蓝紫 token）。
4. **回归**：每页 GET 200 + 关键字段断言；`ui_sample` 22/22；全量 10 套件 162/162；无 FAIL、无 `[skip]`。
5. **范围隔离**：F2 只覆盖上表 13 页；E0 的 6 页学员简版、登录页（`auth/login.php`）不在内；`hour_backup_preview.php` 打印页豁免。

---

## 3. 批次建议

**结论：F1 与 F2 分两批，F1 优先独立成批；F2 不单起批，并入 R3 的 R3-0 + R3-4 执行。**

| 批次 | 内容 | 理由 |
| --- | --- | --- |
| **E1-F1（最高优先，独立）** | 后端 `HomeworkController` + 视图/JS + 1 个 CSS 拷贝 + 定向测试 | 唯一涉及**真实功能差异**（上传链路、通知、上限、校验）。改动集中在 homework 插件 + 1 个静态文件，边界清晰、可独立回退；学员每日高频操作，缺失直接导致用户无法按旧习惯交作业。与 F2 的样式页无文件交集（F2 的 homework 页是 `manage/review`，不是 `submit`） |
| **F2（并入 R3）** | 13 页去内联 body font / 表格 13px | 13 页全在 `admin_layout_nav` 链，R3-0 会改 `admin.css` token 与字体栈、R3-4 会逐页精修其中 11 页（`course/form`、`student/form`、`checkin/*`、`homework/manage/review`）。若先做 F2 再做 R3-0，会被全局 token 二次覆盖、产生返工与冲突；若 F2 独立先做而 R3 后做，diff 归属不清。建议：R3-0 落地后在 R3-4 顺手删除这 13 页的 body font 与 13px 表格，copybook 3 页随 R3-5 处理 |

**执行顺序**：E0 提交 → E1-F1（写 → 定向探针 → 全量回归 → 报告）→ R3-0（全局 token/字体基座）→ F2 并入 R3-4/R3-5 → 全量门禁。两批不得在同一页同时改业务契约；F1 的 `homework/submit` 与 R3 的管理端范围不重叠。

---

## 4. 与现有未提交改动（E0 / E0-b）的衔接

1. **前置条件**：`git status` 显示 `plugins/homework/views/submit.php` 被 E0 修改（`docs/PARITY-R2-PLAN.md:189` 记录其改为 `xk-card/xk-form-row/xk-select/xk-input/xk-btn/xk-flash`）。**F1 必须在 E0/E0-b 由 pm 终验并 commit 之后动工**；在 commit 前不得触碰该文件，否则会与 E0 的表现层 diff 冲突，也无法区分失败归属。
2. **基线**：F1 从 E0 后的 `V:1-51` 起改，保留 `admin_layout_header(...,false)` + `admin_layout_student_footer_nav()` + `xk-*` 容器与无 `<style>`/body font 的现状；只把表单体换成 O:206-268 的功能结构。不得整文件回退到 P4 初版（`c0f3a91`）或把旧站 PHP 直接拷进来。
3. **共享文件**：A6 需给 `plugins/portal/views/_admin_layout.php:121` 的 `admin_layout_header()` 加可选第 5 参；该文件也是 R3-0 的改造对象。衔接约定：E1-F1 先加参数并保持向后兼容，R3-0 改造时**保留该参数与 `<link>` 输出位置**；若 R3-0 先落地则由 F1 在其新签名上追加。
4. **E0-b 不可回退**：`assets/portal/css/footer-nav.css` 已由 E0-b 改蓝 `#1e6bff`（`docs/R3-VISUAL-ROLLBACK-PLAN.md:145`），F1/F2/R3 均不得改回绿色；两端底栏继续共用这一份 CSS。
5. **E0 记录口径**：`docs/PARITY-R2-PLAN.md:180` 声明 E0「功能契约零改动」——本次 F1 正是补回 E0 未覆盖的 P4 初版遗留功能缺口，不推翻该声明；实施后应在 PARITY-R2 §6 后追加 F1 完成记录（视图功能 diff + 测试结果），并把 `homework/submit` 标记为「视觉 E0 已还原 / 功能 F1 已补齐」。
6. **回归隔离**：F1 用 E0 commit 后的同一基线跑 162 用例；若 E0 尚未落库，只记录差异、不改他人文件、不 stash。F2 并入 R3 后按 R3 既有批次门禁执行。

---

## 5. F3 缺口补登（2026-12-09，协调者）：学员页误挂管理端顶栏（R3-0 波及，用户实测报告）

**现象**：R3-0（8d050c9）重做 `_admin_layout.php` 顶栏后，走该布局的 6 个学员页（`checkin/{mine,checkin_form,record_edit,task_student}`、`homework/{mine,submit}`）顶部渲染出**管理端蓝紫渐变顶栏**（`header admin-header student-header`：机构名/校区切换/铃铛/管理设置下拉），学员视角视觉错误。用户以 `homework/mine` 与 `checkin/mine` 截图实测报告。

**旧版基准**：学员端头部为独立组件 `D:/xiaoke/templates/student_header.php`（99 行，`renderHeader()` 按 `isAdminBackend()` 分流，modules/functions.php:3306-3316）：
- 左：`logo-box logo-home-link`（点击回 `index.php?action=home`）+ 36px siteLogo（无则 `fa-graduation-cap`）+ `school-name` + `campus-name-sub`（is_head 态）
- 右（登录学员）：铃铛 `msg-circle-btn` + 未读红点 + 消息弹窗（**最近 3 条**，点击跳 message_detail，底部「查看全部」）+ `avatar-btn` 32px 头像 + `userPopup`（标题「我的信息」：**剩余课时** stat / 个人中心 / 退出登录）

**修复方案（F3 批）**：
1. `_admin_layout.php` 新增 `admin_layout_student_topbar()`，按旧 student_header.php 移植；数据走 `PortalService::siteName/siteLogo/campusDisplay/unreadMessageCount` + `MessageService::list($uid,0,1,3)` + 剩余课时（新框架内等价实现，不调用旧 CampusService/renderUserAvatar）；JS `toggleMsgPopup/toggleUserPopup/closeUserPopup` 成对移植（与管理端三弹窗命名隔离，避免冲突）。
2. 分流判定：`admin_layout_header()` 第 2 参 `$group === '学员'` 时渲染学员顶栏（6 页全部传 '学员'，已核实）；`admin_layout_nav()` 的 `$studentNav` 同步联动顶栏选择。
3. `admin.css` 追加 `body.admin-backend` 下学员头样式（旧 style.css 中 `.header.student-header/.msg-*/.avatar-btn/.user-popup/.user-stat-*` 数值移植），不改 R3-0 已落的 token 与管理端规则行。
4. `admin_layout_student_footer_nav()`（学员底栏）保持不变。

**验收锚点（qa）**：S1 6 页顶部为 `header student-header`（无 `admin-header`）；S2 logo-box 可点击回 portal/home；S3 铃铛弹窗 ≤3 条 + 查看全部经 menuUrl；S4 头像 32px + userPopup 含剩余课时/个人中心/退出；S5 管理端页（admin-home 等）顶栏不受影响（仍 admin-header）；S6 学员底栏 5 项不变；S7 全量 162/162。

**排期**：R3-1 高频批交付验证后立即执行（F3 只改 `_admin_layout.php` + `admin.css` 追加区块，与 R3-1 页面级 CSS 串行避免撞车）。
