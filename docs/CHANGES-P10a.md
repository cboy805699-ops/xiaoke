# CHANGES-P10a：mp 基座 + 学生门户首页 + 登出桥（portal 插件第一批）

> 提交：见 git log（P10a 单次提交）
> 前置：P0~P9 完成（见 `CHANGELOG.md`）；迁移范围与桥登录下线决策见 2026-12-01 会话确认（全量迁移 6 批；下线旧站入口链，`/mp/bridge/login` 保留为 web-view 会话入口）

## 一、基本信息

| 项目 | 内容 |
| --- | --- |
| 阶段 | P10a（六批中的第一批）：小程序 web-view 基座（mp 环境判定/cookie 标记）+ 学生门户首页（home）+ 登出（logout 三分支含 mp 桥接页） |
| 范围 | 新增 `plugins/portal/`（plugin.json + PortalPlugin + PortalService + PortalController + `_layout.php` + `home.php`）与 `plugins/mp/MpWebView.php`；静态资产 `assets/portal/`（style.css/ui-kit.css/home-student.css/fontawesome/app.js，自旧站只读拷贝）；`plugins/news/NewsPlugin.php` 学生端两路由改公开（对齐旧版）；`v2.php` 增加静态文件直通（php -S router 返回 false，框架 boot 前判断；生产 Nginx 不经过入口不受影响）；**零表结构变更** |
| 路由 | 3 条（GET /portal、/portal/home、/portal/logout，路由总数 138 → 141） |
| 迁移来源 | 旧 `pages/home.php`（847 行）、`pages/logout.php`、`templates/student_header.php` / `student_footer.php`、`modules/functions.php` 学生端 helper、`modules/CampusService.php` 展示逻辑、`security.php` CSRF 引导脚本、`bootstrap.php` mp 判定与登出桥接脚本 |

## 二、改动原因

按 P10 全量迁移决策，学生门户 H5 面从旧站逐批迁入新框架。本批交付门户首页与登出闭环（含小程序 web-view 返回原生的桥接页），并建立 portal 插件的链接映射体系：已迁移 action 走新路由，未迁移 action 自动落到旧站 URL（同域共用会话，随批次推进逐个登记），保证迁移期新旧页面互跳不断链。

## 三、旧实现与新路由对照

| 旧实现 | 新实现 | 说明 |
| --- | --- | --- |
| bootstrap.php L358-405 mp 判定（`_mp` 参数 / UA 正则 + 30 天 cookie `xk_mp`） | `Plugin\mp\MpWebView`（remember/clear/isMp） | 逐行为等价；cookie 不参与判定 |
| pages/index.php + pages/home.php（home 数据查询 + newsFeature 去重） | GET /portal、/portal/home（PortalController::home） | SQL 逐条一致（tenant 过滤等价 sqlTenantAnd）；查询 try-catch 空态兜底 |
| renderHeader/renderFooter + student_header/student_footer 模板 | `portal_layout_header()/portal_layout_footer()`（plugins/portal/views/_layout.php） | 顶栏（机构名/校区/消息铃铛/头像弹窗/汉堡菜单）+ 底栏（menus 表 role_type=1 驱动）+ CSRF 引导脚本 + mp jweixin/登出拦截脚本 |
| pages/logout.php（ajax JSON / mp 桥接 / 302 三分支） | GET /portal/logout（PortalController::logout） | ajax → `{"ok":true}`；mp web-view 且无 `_mp_exit` → 返回原生桥接页（reLaunch/redirectTo/navigateBack 三级回退 + 按钮重试 15 次 + t0 自动重试 25 次）；否则 302 新登录页 |
| bootstrap.php renderMiniProgramNativeLoginBridge | PortalController::mpLogoutBridge | 等价精简版：jweixin + postMessage(logout) + 三级跳转回退 + 双重重试 |
| FeatureGate::canAccessAction / tenantBrowseActions（旧 saas/routes.php） | `PortalPlugin::ACTION_FEATURES / BROWSE_ACTIONS / canAccessAction()` | 19 项 action→功能码映射逐条一致；无码放行；browse 类登录+套餐即可 |
| 旧 getStudentFooterMenus + tenantMenuUrl | `PortalService::footerMenus()` + `PortalPlugin::menuUrl()` | menus 表无数据回退硬编码 5 项；未迁移 action → `TenantResolver::legacyUrl()`（带 tenant 参数），已迁移 → 新路由（`{id}` 占位符由同名 query 填充） |
| 旧 getLoginCampusDisplay（CampusService） | `PortalService::campusDisplay()` | 管理员 0=全部校区；非管理员回查 users.campus_id；只读展示 |
| 旧 formatDate / formatHours / renderUserAvatar / isValidExternalUrl | `PortalService` 同名等价方法 | 纯数字头像 → `/images/avatars/{n}.svg`（旧站资产，同域可达） |
| 旧 news_detail.php / news_list_public.php（公开访问） | `plugins/news` 的 /news/view/{id}、/news/portal | **守卫修正**：原挂 `Auth::requireUser`，与旧版"公开访问"不一致，本批改为公开 |

## 四、行为说明（与旧版逐条对照 + 有意差异）

1. **门户首页四区块**：banner 轮播（4s 自动播 + 圆点 + 无 banner 品牌区）/ 通知跑马灯（5s 淡出切换 + 详情弹窗 + 全部列表分页弹窗）/ 四宫格快捷入口 / 精选公开课横滑（cms.video 门控 + 视频弹窗）/ 校园动态（cms.news 门控 + 头条去重列表）。全部 JS（swiper/课程轮播 touch/通知 ticker/分页渲染）照搬，通知数据 JSON 注入等价。
2. **四宫格登录态三分支**（与旧版一致）：学生登录 → 门控过滤（canAccessAction）后直链；教务/管理员 → 点击跳旧站管理端（`legacyUrl('index')`，管理端未迁移）；未登录 → `void(0)` + openLoginModal（app.js 无弹窗元素时经 `window.xkLoginUrl` 跳新登录页，见差异 4）。
3. **MP 内 title 不拼机构名**：`<title>` 仅显示页名/机构名（同步小程序原生顶栏，避免两层）；`body.is-mp-webview` 标记；jweixin-1.6.0 仅 MP 内注入；登出链接点击被拦截 → 先 fetch `portal/logout?ajax=1` 清会话 → reLaunch `/pages/home/home?logged_out=1&tenant=<slug>`（redirectTo / location.replace 兜底）。
4. **有意差异（3 处）**：① 未登录顶栏"登录"为直链新登录页（旧为弹窗表单提交旧站）；② `app.js` 的 `openLoginModal` 无弹窗时兜底跳 `window.xkLoginUrl`（布局注入 `Auth::loginUrl()`，旧为 `index.php?action=login`）；③ 顶栏消息弹窗"查看全部"/消息项链接经 menuUrl 映射（message_list/message_detail 未迁移 → 旧站，行为不变）。
5. **迁移期链接策略**：`PortalPlugin::ACTION_MAP` 只登记 11 个已迁移 action（home/index/logout/homework_list/homework_submit/checkin_task_student/news_list_public/news_detail/points_shop/points_record/referral_code）；首页内 `select_course_time`、`my_courses`、`public_course_list`、`course_list` 等未迁移入口自动落到旧站 URL（带 tenant 参数，会话互通），随 P10b~P10f 逐批登记。
6. **底栏 active 判定**：菜单原始 action 与 `PortalPlugin::currentAction()`（从 `_r` 反查 ACTION_MAP）比对，详情页归并到列表页 key（等价旧 resolveFooterActive）。

## 五、验证记录（全部通过）

| # | 验证项 | 结果 |
| --- | --- | --- |
| 1 | php -l 全部新文件（portal 6 文件 + MpWebView + NewsPlugin） | ✅ |
| 2 | GET /portal/home&tenant=demo 200，无 PHP 错误；未登录壳：登录按钮 + `window.xkLoginUrl` 注入 + 无铃铛/头像 | ✅ |
| 3 | 未登录四宫格 4 项 `javascript:void(0)`（openLoginModal 兜底）；页面链接：已迁移 → 新路由（news/view/{6..10} 占位符填充正确）、未迁移 → 旧站 legacyUrl（带 tenant） | ✅ |
| 4 | student1 登录后首页 200：铃铛/头像/校区名（演示机构（总校）is-head）/剩余课时弹窗齐全；四宫格 4 项（homework→`_r=homework/mine`、checkin→`_r=checkin/mine`，另两项旧站）；底栏 5 项 menus 表驱动 + 映射正确 | ✅ |
| 5 | logout 三分支：ajax → `{"ok":true}`；UA=miniProgram → 桥接页（reLaunch `/pages/home/home?logged_out=1&tenant=demo`）；普通 → 302 `/auth/login&tenant=demo`，登录态已清（home 回未登录壳） | ✅ |
| 6 | `_mp=1` → 30 天 cookie `xk_mp` + `body.is-mp-webview` + jweixin 注入 | ✅ |
| 7 | news 守卫修正后 /news/view/9 与 /news/portal 未登录均 200（对齐旧版公开访问） | ✅ |
| 8 | 全量回归脚本 38 项 PASS=38 FAIL=0（静态资产 5 项、未登录壳 12 项、登录态 9 项、news 公开 2 项、mp web-view 8 项、logout 3 项；含 v2.php 静态直通修复后复测） | ✅ |

## 六、回滚方案

- 单提交回滚：`git revert <P10a 提交>` 摘除 portal 插件、MpWebView、assets/portal 与 news 守卫修正；路由随代码回退（数据库零变更）。
- 链接回退：`PortalPlugin::ACTION_MAP` 清空即全部入口回旧站 URL（插件壳保留，不影响其他批次）。

## 七、后续（P10b~P10f）

- **P10b**：我的课程域 5 页（my_courses / my_course_detail / course_list / select_course_time / edit_class_time）
- **P10c**：消息域 4 页 + 顶栏未读班级通知弹窗（renderFooter 的 noticeModal）
- **P10d**：user_center / profile（微信绑定区块按决策移除）+ video_list / video_play + 公开页 7 页
- **P10e**：homework_chat / homework_edit 补进 homework 插件；copybook_view / print_list / download 补进 copybook 插件；四类 mp 原生子页 back 联动
- **P10f**：登录成功落点切新门户；`/mp/bridge/login` 落点改新门户；小程序 H5_BASE 切流说明；旧站 mp 入口链下线清单；全面回归
