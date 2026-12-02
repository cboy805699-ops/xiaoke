# CHANGES-P10f — 学生门户收口：H5 落点切换 / 小程序切流 / 旧站 mp 入口下线清单

## 一、基本信息

| 项 | 内容 |
| --- | --- |
| 批次 | P10f（P10 收口批） |
| 日期 | 2026-12-02 |
| 新框架提交 | `6697c4b`（F1/F2，D:/xiaoke1） |
| 小程序提交 | `2af1316`（F3，D:/xiaoke 仓库 miniprogram/） |
| 涉及文件（新框架） | `plugins/auth/controllers/LoginController.php`、`plugins/mp/controllers/MpController.php`（共 5 行落点） |
| 涉及文件（小程序） | `pages/webview/webview.js`、`pages/record/record.js`、`pages/pdfpick/pdfpick.js`、`pages/subscribe/subscribe.js`、`config.js`（仅注释） |
| 数据库变更 | 无 |
| 方案文档 | `docs/PLAN-P10f.md`（决策点 D1–D4 已全部确认通过） |

## 二、改动原因

P10a–P10e 已把学生门户 web-view 全链（首页/课程/消息/个人中心/视频/作业对话/字帖预览）迁至新框架，但三处入口仍把流量送回旧站：

1. 新框架表单登录成功后 `legacyUrl('home')` 落旧站首页；
2. mp 桥接 `bridgeLogin()` 三个分支落旧站（`home` / `promoter_home`）；
3. 小程序 web-view src 与原生子页（录音上传 / 字帖上传 / 订阅回传）全部直连旧站 `index.php`，且 `_sanitize*` 白名单只认 `index.php`，会把新框架 URL 丢弃。

本批把这三层入口全部切到新框架，完成后学生侧流量不再进入旧站；旧站仅保留教务后台、支付域，以及为未升级小程序版本兜底的 mp 上传/票据接口。

## 三、旧实现与新路由对照

| # | 位置 | 旧实现 | 新实现 |
| --- | --- | --- | --- |
| F1 | `LoginController::login` 登录成功（原 :55） | `Response::redirect(TenantResolver::legacyUrl('home'))` | `Response::redirect(TenantResolver::url('portal/home'))` |
| F2a | `MpController::bridgeLogin` 票据无效但会话有效放行（原 :65） | `legacyUrl('home')` | `url('portal/home')` |
| F2b | `bridgeLogin` promoter 分支写会话后（原 :99） | `legacyUrl('promoter_home')` | `url('referral/promoter/home')` |
| F2c | `bridgeLogin` user 分支写会话后（原 :123） | `legacyUrl('home')` | `url('portal/home')` |
| F3a | `webview.js` onLoad src 拼接（原 :22） | 统一 `index.php?app=tenant&tenant=..&action=<x>&_mp=1` | 按 action 分派：`mp_ticket_login` → `v2.php?_r=mp%2Fbridge%2Flogin&tenant=..&ticket=..&_mp=1`；`home` → `v2.php?_r=portal%2Fhome&tenant=..&_mp=1`；`login` → `v2.php?_r=auth%2Flogin&tenant=..&_mp=1`；未知 action 保守回落旧站 |
| F3b | `webview.js _sanitizeH5Src` / `record.js _sanitizeBackSrc` / `pdfpick.js _sanitizeBackSrc` | 入口文件仅认 `index.php`；黑名单 `action=mp_ticket_login`、`action=logout`、`_mp_exit=1` | 入口文件认 `index.php` 或 `v2.php`；黑名单增加 `_r=mp%2Fbridge%2Flogin`（一次性票据页）与 `_r=portal%2Flogout`（退出页），原三条保留 |
| F3c | `record.js _upload`（原 :208） | `index.php?action=mp_record_upload` | `v2.php?_r=mp%2Fhomework%2Frecord-upload` |
| F3d | `pdfpick.js onUpload`（原 :74） | `index.php?action=mp_copybook_upload` | `v2.php?_r=mp%2Fcopybook%2Fupload` |
| F3e | `subscribe.js _report`（原 :82） | `index.php?action=mp_subscribe_report` | `v2.php?_r=mp%2Fsubscribe%2Freport` |
| F3f | `webview.js onShow` 票据页识别 / `onWebLoad` 退出检测 | 只识别 `action=mp_ticket_login` / `action=logout` | 同时识别新形式 `_r=mp%2Fbridge%2Flogin` / `_r=portal%2Flogout` |

## 四、行为说明（与旧版逐条对照）

1. **表单登录落点**：旧版登录成功 `redirect('home')` 进旧站门户首页；新版落 `portal/home`，页面按角色渲染同一套四宫格（教师/管理员/学生视图已在 P10a 迁移），会话写法不变。
2. **bridge 换票登录**：票据消费 → 写会话 → 落 `portal/home`，与旧 `mp_ticket_login` 行为一致；推广员票据落 `referral/promoter/home`（P10 系列已迁移的推广员门户）。票据文件仍落旧站 `data/mp_tickets`，新旧端点共用 `MiniProgramService`，未升级客户端不受影响。
3. **免票据放行**：已登录且机构一致的会话直接进 `portal/home`（旧版防白屏逻辑等价迁移）。
4. **web-view 默认入口**：`home.js` 登录成功带票进 webview（`mp_ticket_login`）→ 现走新 bridge；已登录兜底（`action=home`）→ 新门户首页；未登录兜底（`DEFAULT_ACTION=login`）→ 新登录页。`_mp=1` 标记保留，`MpWebView` 桥接行为不变。
5. **返回/刷新白名单**：录音、选 PDF 子页返回时的 `back` 校验与 web-view 刷新白名单同时放行 `index.php` 与 `v2.php`；票据页与退出页在新 URL 形式下同样被拒绝重载/触发回原生，防白屏与防退出环逻辑不变。
6. **原生子页上传回传**：三个 `wx.uploadFile/wx.request` 端点改打新框架，票据字段名与响应 JSON 结构（`success/message`）不变，服务端错误文案不变。

### 旧站 mp 入口链下线清单（F4，仅文档；下线 ≠ 删除，旧站文件只读保留）

小程序发版生效后，以下旧站入口不再有**学生侧新流量**（教务/支付域不受影响）：

| 类别 | 旧站入口 |
| --- | --- |
| 学生 web-view 页 | `pages/home.php`、`pages/logout.php`（学生侧）、`student_header/footer` 导航、`my_courses` / `my_course_detail` / `course_list` / `select_course_time` / `edit_class_time`、`message_list` / `message_detail` / `notice_student`、`user_center` / `profile`、`video_list` / `video_play`、`public_*`（course-list / course-show / teacher-show / page / video-play）、`homework_list` / `homework_submit` / `homework_chat` / `homework_edit`、`copybook_print_list` / `copybook_view` / `copybook_preview` / `copybook_download`、`checkin_*`、`points_*`、`news_list_public` / `news_detail` |
| mp 桥接 | `index.php?action=mp_ticket_login`（新入口走 `/mp/bridge/login`；已发出的历史票据 90 秒过期，无需兼容处理） |
| **保留**（不下线） | `index.php` 的 `mp_record_upload` / `mp_copybook_upload` / `mp_subscribe_report` / `mp_record_ticket` / `mp_copybook_ticket` / `mp_subscribe_ticket` / `mp_filesave_ticket`（兼容未升级的历史小程序版本，票据互通零成本）；教务后台、支付域全部页面；`ACTION_MAP` 未登记项经 `TenantResolver::legacyUrl()` 回落旧站的通道 |

确认无流量后另行归档，本批不删除任何旧站文件。

## 五、决策与边界

| # | 决策 | 结论 |
| --- | --- | --- |
| D1 | 登录/bridge 落点统一 `portal/home`（教师/管理员同页按角色渲染） | ✅ 通过 |
| D2 | 修改小程序代码（放开 `D:/xiaoke/miniprogram` 只读约束，4 文件 6 处） | ✅ 通过，已实施 |
| D3 | 切流节奏：F1/F2（H5 侧）先行提交，F3（小程序）随发版生效 | ✅ 分两步上线，线上旧版小程序不受影响（仍进旧站） |
| D4 | 旧站 mp 上传接口保留（兼容未升级客户端），不下线 | ✅ 票据互通，保留零成本 |

边界说明：

- `webview.js` 对未知 `action` 保守回落旧站 `index.php`（当前调用方仅传 `mp_ticket_login` / `home`，兜底不影响现网行为）。
- `config.js` 的 `H5_BASE` / `API_BASE` **不改**：新框架 `v2.php` 与旧站 `index.php` 同根共存，业务域名无需变更；仅新增注释。
- F1/F2 与 F3 可独立回退/上线：H5 侧切换后旧版小程序照常进旧站；小程序发版后学生流量才真正全量走新框架。

## 六、验证记录

| 项 | 结果 |
| --- | --- |
| `php -l` 两个改动 PHP 文件 | 通过 |
| `node --check` 五个改动 js | 通过 |
| P10f 回归 `/tmp/p10f_test.sh`（登录 302 落点、门户登录态、bridge user/promoter/免票据/坏票据五分支、会话写入） | 14/14 |
| 五批既有回归重跑（P10a–E） | 38 + 31 + 34 + 69 + 46 全过（共 218） |
| 三个上传端点路由探测（无票据返回业务错误 JSON 而非 404） | `mp/homework/record-upload` 403、`mp/copybook/upload` 403、`mp/subscribe/report` 200 |
| 录音端到端（真实 mp3 + 旧格式 record 票据 + submission 34） | `success=true`，`homework_reviews` 写入、票据消费、通知产生，随后测试数据已清理 |
| 测试数据清理 | P10c/P10d 自造消息/视频/进度、端到端点评与通知、过期票据文件全部清零；`student_courses.id=28.pending_class_time_at` 恢复 NULL |
| 小程序真机项（待发版前执行，需开发者工具/真机） | ① web-view 进新门户；② 未登录进新登录页；③ 登录成功带票换会话落门户；④ 作业详情录音→回跳刷新；⑤ 字帖列表→PDF 上传→回列表；⑥ 订阅授权回传；⑦ 门户退出回原生登录页 |

## 七、回滚方案

| 范围 | 回退方式 |
| --- | --- |
| F1/F2（新框架） | revert `6697c4b`（两文件共 5 行落点改回 `legacyUrl`），无数据变更 |
| F3（小程序） | revert `2af1316`；已发版则需走小程序审核发旧版，旧站 mp 接口在保留期内随时可承接流量 |
| 票据互通 | 新旧端点共用同一 `data/mp_tickets` 与 `MiniProgramService`，回退任一侧不影响票据有效性 |
