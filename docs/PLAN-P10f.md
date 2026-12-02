# PLAN-P10f — bridge 落点切换与切流收尾（实施方案，待确认后执行）

> 状态：**方案待审**——本文只做现状盘点与改动设计，未改任何代码。确认后按「工作项」逐条实施。
> 前置：P10a–P10e 完成（学生门户 28 个入口已全部迁入新框架，总览见 `CHANGES-P10.md`）。

## 一、目标与范围

P10f 是 P10 收尾批，四件事：

1. **登录落点切换**：新登录页登录成功后落新门户 `portal/home`（当前落旧站）；
2. **`/mp/bridge/login` 落点切换**：小程序 web-view 票据换会话后落新门户（当前落旧站）；
3. **小程序原生页切流**：web-view 入口、录音/PDF 上传/订阅回传端点、H5 白名单适配新框架 URL 形态；
4. **旧站 mp 入口链下线清单**：文档化切流后不再有流量的旧站入口（旧站文件保持只读，不删除）。

不做的事：支付域（依赖网关）、教务/管理端后台页面（不在学生 web-view 链路）仍留旧站，本批不迁。

## 二、现状盘点（改动前基线）

### 2.1 新框架侧（D:/xiaoke1，可改）

| 落点 | 位置 | 现状 |
| --- | --- | --- |
| 登录成功跳转 | `plugins/auth/controllers/LoginController.php:55` | `Response::redirect(TenantResolver::legacyUrl('home'))`，注释「home 未迁移前先回旧站」 |
| 推广员登录跳转 | 同文件 `:68` | 已是新框架 `referral/promoter/home` ✅ 无需改 |
| bridge 已登录放行 | `plugins/mp/controllers/MpController.php:65` | 票据无效但会话有效时 `legacyUrl('home')` |
| bridge promoter 分支 | 同文件 `:99` | `legacyUrl('promoter_home')`（旧站推广中心） |
| bridge user 分支 | 同文件 `:118` | 写完会话 `legacyUrl('home')` |
| mp 上传端点 | `/mp/homework/record-upload`、`/mp/copybook/upload`、`/mp/subscribe/report` | P7b 已迁，票据文件新旧互通 ✅ 已就绪 |

### 2.2 小程序侧（D:/xiaoke/miniprogram，**当前约定只读，本批需放开**）

| 位置 | 现状 | 切流影响 |
| --- | --- | --- |
| `config.js` | `H5_BASE = API_BASE = https://school.hdbjwl.cn`（同域） | **无需改**——新框架 `v2.php` 与旧站 `index.php` 同根共存，域名不变则小程序后台业务域名也不用重新配置 |
| `pages/webview/webview.js:22` | web-view 默认 `src = index.php?app=tenant&tenant=..&action=<login|mp_ticket_login>&_mp=1` | 入口进的是旧站；切流后应按 action 分派到新登录页 / 新 bridge |
| `webview.js:92 _sanitizeH5Src` | 要求 src 含 `index.php`，否则丢弃（退回默认首页） | 新框架 URL 是 `v2.php?_r=...`，会被丢弃 → 必须**放宽白名单**，否则刷新/回跳全失效 |
| `record.js:160 _sanitizeBackSrc` | 同上要求含 `index.php` | P10e 已记录：录音 back 当前落 `_lastH5Src` 兜底；放宽后 back 真正生效 |
| `pdfpick.js:120` | 同上 | 同上 |
| `record.js:208` / `pdfpick.js:74` / `subscribe.js:82` | 上传回传端点写死 `/index.php?action=mp_record_upload / mp_copybook_upload / mp_subscribe_report` | 指向旧站；新框架同名端点已就绪，可切换 |

### 2.3 旧站侧（D:/xiaoke，保持只读）

- 学生 web-view 链路全部页面已迁，切流后旧站学生入口不再有新流量；
- 旧站仍承载：教务/管理后台、支付域、`index.php` 的 `mp_*` 路由（历史票据兼容，保留）。

## 三、工作项与改动清单

### F1 登录落点切换（新框架，2 行）

`LoginController.php:55`：
```php
// 改前：Response::redirect(TenantResolver::legacyUrl('home'));
Response::redirect(TenantResolver::url('portal/home'));
```
风险：低。教师/管理员登录后同样落门户首页（旧版行为一致，四宫格/底栏按角色渲染；教务入口经 ACTION_MAP 未登记项自动回落旧站，不断链）。回退：改回一行。

### F2 bridge 落点切换（新框架，3 行）

`MpController.php`：`:65` 与 `:118` 的 `legacyUrl('home')` → `url('portal/home')`；`:99` 的 `legacyUrl('promoter_home')` → `url('referral/promoter/home')`（与 F1 推广员分支对齐）。
风险：低。bridge 写会话逻辑不动，只改最后跳转。回退：改回三行。

### F3 小程序原生页切流（D:/xiaoke/miniprogram，4 个文件 6 处）⚠️ 需放开只读约束

| # | 文件 | 改动 |
| --- | --- | --- |
| a | `webview.js` src 拼接（:22 起） | 按 action 分派：`mp_ticket_login` → `v2.php?_r=mp%2Fbridge%2Flogin&tenant=..&ticket=..&_mp=1`；`login` → `v2.php?_r=auth%2Flogin&tenant=..&_mp=1`（新登录页） |
| b | `webview.js _sanitizeH5Src`（:92） | `index.php` 检查放宽为 `/index\.php|v2\.php/`；黑名单（mp_ticket_login/logout/_mp_exit）保留，黑名单匹配串同步适配（`_r=mp%2Fbridge%2Flogin`、`_r=portal%2Flogout`） |
| c | `record.js _sanitizeBackSrc`（:160）+ 录音回传端点（:208） | 白名单同 b；`mp_record_upload` → `v2.php?_r=mp%2Fhomework%2Frecord-upload` |
| d | `pdfpick.js`（:74、:120） | 白名单同 b；`mp_copybook_upload` → `v2.php?_r=mp%2Fcopybook%2Fupload`（含票据 URL 与 back 生成，`mpBackUrl` 指向 `v2.php?_r=copybook%2Fprint&tenant=..&_mp=1`） |
| e | `subscribe.js`（:82） | `mp_subscribe_report` → `v2.php?_r=mp%2Fsubscribe%2Freport` |
| f | `config.js` | **不改**（同域共存）；新增注释说明 H5_BASE 指向的域名下新旧入口共存、v2.php 为新框架入口 |

注意：小程序上传回传由原生页 `wx.uploadFile` 直连（非 web-view），切换后旧站 mp 上传接口即无流量；但**发版节奏独立**——小程序审核发布前，H5 侧（F1/F2）先行切换不影响线上旧版小程序（它仍进旧站）。

### F4 旧站 mp 入口链下线清单（仅文档，不改旧站文件）

在 `CHANGES-P10f.md` 固化下线清单（切流生效后不再有新流量的旧站入口）：

- 学生 web-view 链：`pages/home.php`、`logout.php`、`student_header/footer` 导航、`my_courses/my_course_detail/course_list/select_course_time/edit_class_time`、`message_list/message_detail/notice_student`、`user_center/profile`、`video_list/video_play`、`public_*`、`homework_list/homework_submit/homework_chat/homework_edit`、`copybook_print_list/copybook_view/copybook_preview/copybook_download`、`checkin_*`、`points_*`、`news_list_public/news_detail`
- mp 桥接链：`mp_ticket_login`（新入口走 `/mp/bridge/login`）
- **保留**：`index.php` 的 `mp_record_upload / mp_copybook_upload / mp_subscribe_report / mp_*_ticket`（兼容未升级的历史小程序版本）、教务/支付全部页面
- 下线 ≠ 删除：旧站文件只读保留，仅停止从新框架/小程序入口引流；确认无流量后另行归档

### F5 全面回归

1. 新增 P10f 断言（并入 `/tmp/p10f_test.sh`）：登录成功 302 → `_r=portal%2Fhome`；bridge 换票 302 → 新门户；推广员 bridge → `referral/promoter/home`；bridge 已登录免票据放行 → 新门户。
2. 重跑五批回归脚本（38+31+34+69+46）确认无回归；重点复核 mp 录音 back 全链路（白名单放宽后 back 生效）与 filedl 票据下载。
3. 小程序真机项（列检查单，需真机/开发者工具）：web-view 进新门户、登录、录音回跳作业详情、PDF 上传回字帖列表、订阅授权、退出回原生。

## 四、关键决策点（请确认）

| # | 决策 | 建议 |
| --- | --- | --- |
| D1 | 登录/bridge 落点统一到新门户 `portal/home`（教师/管理员也落此页） | ✅ 与旧版行为一致，四宫格按角色渲染 |
| D2 | 本批是否修改小程序代码（放开 `D:/xiaoke/miniprogram` 只读约束，4 文件 6 处） | ✅ 必须改，否则白名单丢弃新 URL、上传端点仍打旧站 |
| D3 | 切流节奏：F1/F2（H5 侧）先行提交，F3（小程序）随发版生效，F4 清单随 F3 固化 | ✅ 分两步上线，线上旧版小程序不受影响 |
| D4 | 旧站 mp 上传接口保留（兼容未升级小程序版本），不下线 | ✅ 票据互通，保留零成本 |

## 五、风险与回退

| 风险 | 缓解 | 回退 |
| --- | --- | --- |
| 未迁移教务/支付入口断链 | ACTION_MAP 未登记项自动落旧站（同域同会话） | 无需回退 |
| 原生页白名单放宽后引入异常跳转 | 保留 base 前缀校验 + 三条黑名单 | 恢复原 `index.php` 检查 |
| 上传端点切换后旧客户端仍打旧站 | 旧站接口保留、票据互通 | 小程序不发新版即可 |
| 登录落点影响后台用户习惯 | 门户首页与旧版 home 结构一致（P10a 迁移） | F1 单行回退 |

## 六、实施顺序（确认后执行）

1. F1 + F2（新框架 5 行）→ 跑 F5 新断言 + 五批回归 → 提交（第一批次）；
2. F3 小程序 6 处 → 开发者工具走查检查单 → 提交（第二批次，随发版）；
3. F4 清单 + `CHANGES-P10f.md` 七章 + README/CHANGELOG/REFACTOR-PLAN 同步 → P10 全部收尾。
