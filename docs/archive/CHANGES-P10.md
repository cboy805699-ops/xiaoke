# CHANGES-P10 — 学生门户 H5 全量迁移总览（P10a–P10e）

> 本文是 P10 六批迁移的**汇总说明**；逐批细节见 `CHANGES-P10a.md` ~ `CHANGES-P10e.md`（回滚方案在各批文档第七章）。
> P10f（bridge 落点切换与切流收尾）已完成，详档 `CHANGES-P10f.md`。

## 一、概述

P10 的目标：把旧站 `D:/xiaoke` `pages/` 下学生端 H5 页面全量迁入新框架 `D:/xiaoke1`（插件化 PHP 8.2），共用数据库 `school_hdbjwl_cn` 与同一会话，**旧站全程只读**。按 2026-12-01 会话确认执行两项决策：

1. **全量迁移（六批）**，而非仅迁 web-view 必需页；
2. **桥登录下线口径**：下线旧站入口链，新框架 `/mp/bridge/login` 保留为 web-view 会话入口，后续小程序发版切 `H5_BASE`（决策记录提交 `34c5a08`）。

迁移期链接策略：`PortalPlugin::ACTION_MAP` 只登记已迁移的旧 action；未迁移 action 由 `PortalPlugin::menuUrl()` 自动经 `TenantResolver::legacyUrl()` 落旧站 URL（同域共用会话，跳过去登录态直接生效），随批次推进逐个登记——保证任何时刻新旧页面互跳不断链。

## 二、分批总览

| 批次 | 提交 | 范围 | 页面数 | 路由增量（文档口径） | 自动回归 |
| --- | --- | --- | --- | --- | --- |
| P10a | `9a38e0b` + `d8739ed` | mp 基座（MpWebView 环境判定/cookie）+ 门户首页 + 登出三分支（含 mp 桥接页）；news 两路由改公开；v2.php 静态直通 | 首页 + 登出 | 138 → 141（+3） | 38/38 |
| P10b | `c458b8d` | 我的课程域：我的课程 / 详情 / 选课列表 / 选择课程时间 / 修改上课时间 | 5 | 141 → 148（+7） | 31/31 |
| P10c | `8fa32a7` | 消息域：消息列表 / 详情 / 班级通知 / 通知回执 + footer 未读班级通知弹窗 | 4 + 弹窗 | 148 → 155（+7） | 34/34 |
| P10d | `fbb3212` | 个人中心 / 修改资料 / 课程视频列表与播放 / 公开页 7 例 | 11 | 155 → 167（+12） | 69/69 |
| P10e | `aad805e` | 作业对话 / 修改作业 / 字帖打印列表 / 文件预览 / 田字格预览 / 下载 | 6 | 167 → 173（+8 注册，其中 2 条为改指向） | 46/46 |
| **合计** | — | 学生门户 28 个入口（含 page_content 三 key） | **28** | 138 → 173（实测 `php v2.php routes` 186） | 五批全过 + 每批交叉回归 |

## 三、链接映射体系（迁移期核心机制）

- **ACTION_MAP**（`PortalPlugin`）：旧 `index.php?action=xxx` → 新路由，`{id}`/`{submission_id}` 占位符由同名 query 参数填充；累计登记 36 项（P10b 5 + P10c 4 + P10d 9 + P10e 6 + P10a 基础项）。
- **ACTION_FEATURES**：学生相关 action → 功能码（任一即可），等价旧 `saas/routes.php` 学生子集；学生端路由本身只挂登录守卫，功能码由菜单/入口层表达（避免基础版租户在 web-view 内被 403 挡住，旧 feature_denied 语义）。
- **footerActive / currentAction**：底栏 active 判定，详情页归并到列表页 key。
- 未迁移 action（教务端、支付域等）继续回落旧站，P10f 切流时统一下线。

## 四、核心技术决策（贯穿五批）

1. **零表结构变更**：全部复用既有表；写入显式带 `tenant_id`（新框架 `Db::insert()` 不自动注入）。
2. **统一门户布局**：所有学生页 `require ../../portal/views/_layout.php`，复用 P10a 的顶栏/底栏/消息铃铛/未读通知弹窗/CSRF fetch 注入/mp 退出联动；视图顶部必须 require 布局（否则 `portal_layout_header()` 未定义 500）。
3. **去微信（按 P9 决策）**：登录页零微信元素；个人中心/修改资料的微信绑定与订阅提醒区块、作业对话的微信订阅消息全部移除；微信支付保留。
4. **CSRF**：POST 路由逐条挂 `Csrf::middleware()`；布局自动注入 `X-CSRF-Token` + 表单 `_csrf`；footer 与 header 分属不同函数作用域，token 必须各自重取（P10b 修复的覆盖 bug）。
5. **mp web-view**：`MpWebView::isMp()`（`_mp` 参数或 UA，cookie `xk_mp` 仅记忆不判定）；mp 内登出走 `wx.miniProgram.postMessage/reLaunch` 桥接页；录音/filedl 原生子页票据链路与 back 参数按旧版复刻（原生页白名单要求含 `index.php` 的限制留 P10f 随 `H5_BASE` 切流统一调整，当前由 web-view `_lastH5Src` 兜底回原页）。
6. **旧站资源只读拷贝**：CSS 按页面拷入 `assets/portal/css/`；PDF.js、`copybook-export.js`、楷体字体、50 个预设头像 SVG 拷入新框架 web 根；`copybook_export.php`（纯 PHP PDF）经 `MpPlugin::bootLegacyServices()` 只读引用。
7. **有意差异**（均为修复或简化）：视频进度 `duration=0` 除零保护；公开视频 view_count 原子自增；不查不存在的 `cover_image` 列；分页 `page>=1` 钳制；字帖下载先清输出缓冲保二进制完整；作业消息写入包 `Db::transaction()`（旧版顺序写）；页面统一门户布局（旧版部分为独立 HTML）。

## 五、逐批要点（摘要，详见各批文档）

- **P10a**：门户首页四宫格/底栏按登录态+套餐渲染；ACTION_MAP 机制建立；`news/portal`、`news/view/{id}` 改公开对齐旧版；php -S 下静态资源 404 修复（`v2.php` 静态直通）。
- **P10b**：课时拆分展示、待审核购课去重、调课容量校验、需审核/直接生效两分支、购课申请多管理员通知；5 个课程 action 登记 ACTION_MAP。
- **P10c**：未读消息口径与批量操作；购买确认/拒绝幂等锁（防重复加课时）；线下加课时；referral 佣金展示；通知回执；footer 学生未读班级通知弹窗（置顶逐条确认）。
- **P10d**：学生课时统计口径（购买/赠送分列）；管理端常用入口 dock（白名单+去重+最多 6 项）；头像 `preset:NN` 兼容（新框架头像渲染打通）；单页内容 key 白名单 + 富文本白名单清洗；视频进度 upsert（每 5 秒上报 + ended 完成）。
- **P10e**：对话页提交自身作首条消息；积分点评同一提交限一次（同步 `student_points` upsert）；长按撤回/删除/改积分/删附件权限与旧版逐条一致；作业修改限本人当天未点评+已购课程；附件路径白名单（`uploads/` 无穿越 / http(s) 外链）；文件字帖 cURL HEAD 探测+本地 realpath 防穿越；`MpController::filesaveTicket()` 票据 URL 改签新下载路由。

## 六、验证汇总

| 批次 | 自动回归 | 写操作实测 | 交叉回归 |
| --- | --- | --- | --- |
| P10a | 38/38 | logout 三分支 | —（首批） |
| P10b | 31/31 | 购课申请 / 调课直接生效 / 调课需审核 | — |
| P10c | 34/34 | 购买确认 / 拒绝 / 批量已读删除 / 通知回执 | — |
| P10d | 69/69 | 进度 upsert / 资料更新 / dock 保存 / view_count 自增 | P10c 34/34 |
| P10e | 46/46 | 发消息 / 积分+status / 改积分 / 撤回 / 修改作业 / PNG+PDF 导出 / 票据下载 | P10a–P10d 全过 |

- 每批测试数据自造自清（`P10x-` 前缀），收尾均还原 `student_courses.id=28`、`users.id=55`、`courses.id=12` 等被临时改动的原值；测试服务器（8910）每批用毕即停。
- 回归脚本随批次演进同步更新两条过时断言（P10a 的 my_courses、P10b 的 message_list 由「落旧站」改为「走新路由」——正是迁移完成的正确表现）。
- 已知非代码问题记录：P10c「调课审核入口」失败系测试数据 pending 字段被清理；P10d 视频回归对 `view_count` 初始值敏感，重植后通过。

## 七、遗留与后续（P10f 已收口，2026-12-02）

1. ~~登录成功落点切新门户~~ ✅（`6697c4b`，`portal/home`）。
2. ~~`/mp/bridge/login` 落点改新门户~~ ✅（同上，三分支全切）。
3. ~~小程序原生页白名单适配 `v2.php`~~ ✅（`2af1316`，白名单放宽 + 三上传端点切流，`config.js` H5_BASE 同根共存不改）。
4. ~~旧站 mp 入口链下线清单~~ ✅（清单固化于 `CHANGES-P10f.md` 第四章；旧站 mp 上传/票据接口保留兼容未升级客户端）。小程序真机检查单随发版执行。
5. 未迁移域：支付域（checkout/支付确认/续费，依赖微信/支付宝网关）、教务/管理端后台页面（不在学生 web-view 链路，另行安排）。
