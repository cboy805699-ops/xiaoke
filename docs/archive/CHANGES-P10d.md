# CHANGES-P10d — 学生门户第四批：个人中心 / 视频 / 公开页

## 一、基本信息

| 项 | 内容 |
| --- | --- |
| 阶段 | P10（学生门户 H5 全量迁移，六批）第四批 |
| 范围 | `plugins/portal/` 补个人中心 2 页（`user_center` / `profile`）、视频 2 页（`video_list` / `video_play`）、公开页 7 页（`public_course_list` / `course_show` / `teacher_show` / `page_content` 三 key / `public_video_play`）；`ACTION_MAP` 登记 9 项；静态资产补 8 个页面 CSS + 50 个预设头像 SVG |
| 路由 | 新增 12 条（GET 9 + POST 3：`/portal/user/center×2`、`/portal/user/profile×2`、`/portal/video/list`、`/portal/video/play/{id}×2`、`/portal/public/course-list`、`/portal/public/course-show`、`/portal/public/teacher-show`、`/portal/public/page/{key}`、`/portal/public/video-play/{id}`），路由总数 155 → 167（沿用各批次文档增量口径；`php v2.php routes` 实测 168 → 180） |
| 新增文件 | `plugins/portal/P10dService.php`（头像预设 / 管理 dock / 单页富文本清洗共享服务）、`UserCenterService.php`、`VideoService.php`、`PublicPageService.php`、`controllers/{UserCenter,Video,PublicPage}Controller.php`、8 个视图 `{user_center,profile,video_list,video_play,public_course_list,course_show,teacher_show,page_content,public_video_play}.php`、`assets/portal/css/mine.css` + `pages/{video_list,video_play,public_course_list,course_show,teacher_show,page_content,public_video_play}.css`、`images/avatars/01–50.svg` |
| 修改文件 | `plugins/portal/PortalPlugin.php`（ACTION_MAP 9 项 + 12 条路由） |
| 依赖 | 与旧站共用数据库 `school_hdbjwl_cn`、同一会话；复用 P10a 门户布局 / P10b 课程服务 / P10c 消息服务；`page_contents` / `videos` / `video_progress` / `public_videos` 均为既有表，**零表结构变更** |

## 二、改动原因

P10a 门户首页下拉菜单的「关于我们 / 课程展示 / 师资力量 / 公开课程 / 收费标准 / 联系我们」、头像弹窗的「个人中心」、底栏「我的」均仍指向旧站；视频播放与课程视频列表、修改资料、单页内容亦未迁移。本批把这 11 个高频入口全部迁入新框架，并统一走 `PortalPlugin::menuUrl()` 映射，为 P10f 切流下线旧站入口链做准备。按既定决策，个人中心/修改资料中的**微信登录与绑定区块、订阅提醒入口全部移除**（微信登录随小程序域迁移另行处理）。

## 三、旧实现与新路由对照

| 旧页面（action） | 新路由 | 迁移要点 |
| --- | --- | --- |
| `user_center.php`（user_center） | `GET /portal/user/center`、`POST /portal/user/center` | 学生课时/消息/作业统计；管理端常用入口 dock 的 ajax 保存（CSRF）；微信提示与订阅按钮移除 |
| `profile.php`（profile） | `GET /portal/user/profile`、`POST /portal/user/profile` | 姓名/手机/头像预设/密码单表更新 + PRG；微信登录区块移除；头像 `preset:NN` 与新框架头像渲染打通 |
| `video_list.php`（video_list） | `GET /portal/video/list` | 已登录可见；学生仅看到通用视频或已购课程视频，老师/管理员看全部；15 条分页 |
| `video_play.php`（video_play） | `GET/POST /portal/video/play/{id}` | 仅学生；购课存在性校验；进度 upsert（秒级，每 5 秒上报 / ended 完成） |
| `public_course_list.php` | `GET /portal/public/course-list` | 公开视频列表，卡片弹窗播放、不跳转播放页、不增 view_count |
| `course_show.php` | `GET /portal/public/course-show` | 上架课程展示；`courses` 无 `cover_image` 列，封面固定默认图标 |
| `teacher_show.php` | `GET /portal/public/teacher-show` | 上架老师列表；头像复用 `P10dService::avatarHtml()` |
| `page_content.php`（about/pricing/contact） | `GET /portal/public/page/{key}` | key 白名单 + 非法回落；单页表缺行时幂等补默认；富文本白名单清洗 |
| `public_video_play.php` | `GET /portal/public/video-play/{id}` | 公开访问；view_count 用 `SET view_count = view_count + 1` 原子自增后重读；播放器保留 `playsinline` |

## 四、行为说明（与旧版逐条对照）

1. **权限口径**：个人中心/修改资料/视频列表沿用旧 `requireLogin`（机构用户，含管理员/老师），视频播放沿用旧 `requireRole(ROLE_STUDENT)`；5 类公开页均为公开 GET（与 P10a `news/portal` 一致），不挂登录守卫 / FeatureGate（旧站这些 action 本就无功能码），控制器内显式 `tenant_id = ?` 过滤，避免旧站 `sqlTenantAnd()` 在租户上下文丢失时放行跨租户数据。
2. **个人中心统计**：学生「剩余/购买/赠送课时」口径与旧版一致——购买课时只计 `record_type=2` 且备注不含「赠送课时」「推荐奖励」，赠送课时为两类备注之和；未读消息按 `is_read=0`、待提交作业按 `homework_submissions.status=0`。管理端「常用管理」dock 读 `system_settings.user_center_admin_dock`，保存时白名单过滤 + 去重 + 最多 6 项 + 至少 1 项；非管理员只读（保存返回 `{"ok":false,"message":"仅管理员可编辑"}`）。
3. **修改资料**：校验顺序（姓名必填 → 手机号正则 → 头像预设合法 → 两次密码一致且 ≥6 位）与旧版逐条一致；密码留空不改，不校验旧密码，仍写 `users.password` 同一列（`password_hash`）；成功后同步 `real_name` / `avatar` 会话键，避免顶栏头像弹窗显示旧值。采用 PRG（302 回本页）+ `flash` 提示，替代旧版同页局部 `$error/$success`。
4. **头像 `preset:NN` 兼容**：旧站 `renderUserAvatar()` 识别 `preset:NN` 并渲染本地 SVG，新框架 `PortalService::avatarHtml()` 仅认 http/uploads/data 与纯数字，会退化成首字母。本批新增 `P10dService::avatarHtml()` 统一识别 `preset:NN`，并把 50 个 `images/avatars/NN.svg` 拷入新框架 web 根目录；修改资料页头像选择器（50 项 radio + 即时预览）与写回 `preset:NN` 完整保留。
5. **视频列表/播放**：列表 SQL 用两个相关子查询取 `progress` / `is_completed`，学生购课校验 `EXISTS(student_courses)`，与旧版一致（`course_id` 为空/0 的视频人人可看）；`video_play` 的 POST 进度写入挂 `Csrf::middleware()`，有行则 UPDATE（`last_watch_time=NOW()`）、无行则 INSERT（显式带 `tenant_id`），返回 `{"success":true}`。两个进度子查询用不同占位符避免 PDO 同名参数覆盖。播放页隐藏表单补 `Csrf::field()`（旧版整页独立 HTML 无 CSRF，属旧站已知 bug）。
6. **公开课程/课程展示/师资**：分页统一钳制 `page=max(1,intval())`（旧 `public_course_list` 无下限，会产生负 OFFSET）；课程展示只查 `c.id/name/description/price/duration + u.real_name`，**不查不存在的 `cover_image` 列**；师资页固定文案「资深教师，教学经验丰富」与旧版一致。
7. **单页内容**：key 白名单 `about/pricing/contact`，非法值回落 `about`；`P10dService::pageContent()` 在租户缺行时幂等补默认行，并支持旧单租户数据（`tenant_id=0`）认领到当前租户（与旧 `PageContentHelper` 一致）；富文本经白名单清洗（去危险块/事件属性/JS 协议，img/a 仅留安全属性，其余结构标签去属性）后原样输出，非富文本回落 `nl2br` + 转义。
8. **公开视频播放**：view_count 改为 `UPDATE ... SET view_count = view_count + 1` 原子自增并重读展示，修复旧版读改写竞态；`<video>` 保留 `controls autoplay playsinline poster`（微信 iOS web-view 必须 `playsinline`）。列表页弹窗播放不经过该 action、不增计数，与旧版一致。
9. **链接映射**：`ACTION_MAP` 新增 9 项后，门户首页下拉、个人中心宫格、修改资料返回、视频列表播放/返回、公开页分页链接均走新路由；未迁移的教务 action（`class_time_list`、`copybook_print_list` 等）继续经 `TenantResolver::legacyUrl()` 落旧站。
10. **微信决策落地**：个人中心的微信访客/未绑定/待审核提示、订阅提醒按钮、jweixin 注入；修改资料的「微信登录」整段与 `mpBindWechatBtn` JS 全部移除。布局 footer 的 mp 退出联动保持不动（P10a 已迁移）。
11. **有意差异**：视频进度百分比对 `duration=0` 加除零保护（旧版 PHP 8 会抛 `DivisionByZeroError`）；公开视频播放页与列表页统一走门户布局（旧版是自带 reset 的独立 HTML），CSS 只迁移页面级样式以避免全局样式冲突。

## 五、决策与边界

- 个人中心 / 视频 / 公开页均归属 `portal` 插件，布局复用 `portal::_layout.php`，不新增插件；头像预设、管理 dock、单页清洗抽到 `P10dService` 共享服务，避免三个控制器复制。
- 公开视频的**后台管理页**（`public_video_list` / `public_video_edit`，功能码 `cms.video`，仅管理员）不属学生 web-view 链路，留待管理端迁移；本批只迁公开播放页与公开课程列表。
- 微信登录/绑定/订阅提醒按 P9 决策移除，随小程序域迁移另行处理；本批不改动旧站文件。
- 旧站 `pages/` 与 CSS 原文件只读拷贝，未修改；web-view 迁移顺序不变（P10e 作业对话/字帖预览 → P10f 切流）。

## 六、验证记录

**自动回归 69/69 PASS**（脚本 `/tmp/p10d_test.sh`）：

| 分组 | 项数 | 结果 |
| --- | --- | --- |
| 静态资产（8 页面 CSS + 3 预设头像 SVG） | 11 | ✅ 全过（200） |
| 公开页 7 例未登录 200 且无 PHP 错误 | 14 | ✅ 全过 |
| 未登录守卫（user_center / profile / video_list / video_play） | 4 | ✅ 全过（302 → auth/login） |
| 学生登录 + 4 个登录态页面（200 且无 PHP 错误） | 10 | ✅ 全过 |
| 个人中心 / 修改资料 / 视频 / 公开页关键元素 | 16 | ✅ 全过（含微信区块已移除、preset 头像、playsinline、不查 cover_image） |
| 链接映射（首页下拉 → 新路由） | 2 | ✅ 全过 |
| 写操作（进度 POST + 入库 + 无 CSRF 403；profile POST + 数据更新 + 无 CSRF 403） | 6 | ✅ 全过 |
| 管理员中心 + dock 保存 + 学生越权拒绝 | 4 | ✅ 全过 |
| 公开视频 view_count 原子自增 | 1 | ✅ 全过 |

**写操作实测 4 项（数据已清理）**：

1. 视频进度 POST → `{"success":true}`，`video_progress` 写入 progress=120（后续回归改 180）、is_completed 更新；无 CSRF → 403。
2. 修改资料 POST → 302 PRG，`users.id=55` 的 real_name/phone/avatar 更新为 `preset:05`（后续回归改 07），会话键同步；无 CSRF → 403。
3. 管理员 dock 保存 POST → `{"ok":true,"keys":[...]}` 写入 `system_settings.user_center_admin_dock`；学生保存返回 `{"ok":false,"message":"仅管理员可编辑"}`。
4. 公开视频播放 GET → view_count 5→6 原子自增。

**交叉回归**：P10c 回归 34/34 全过（脚本中「未迁移入口仍落旧站」断言随本批 user_center 迁移更新为「user_center 已迁新路由」）。

**数据清理**：测试视频（`videos` / `public_videos`）、进度记录、dock 设置、`page_contents` 自动补植行均已清理；`users.id=55` 恢复 `real_name=李不秘`、`phone=13900000001`、`avatar=NULL`；`student_courses.id=28` pending 清空；测试服务器已停。

## 七、回滚方案

1. 删除 `plugins/portal/P10dService.php`、`UserCenterService.php`、`VideoService.php`、`PublicPageService.php`、3 个控制器与 9 个视图，以及 `assets/portal/css/mine.css`、`pages/{video_list,video_play,public_course_list,course_show,teacher_show,page_content,public_video_play}.css`、`images/avatars/` 目录。
2. 撤销 `plugins/portal/PortalPlugin.php` 中 9 条 ACTION_MAP 与 12 条路由注册。
3. 回退 `README.md` / `docs/CHANGELOG.md` / `docs/REFACTOR-PLAN.md` 的 P10d 段落。
4. 本批纯代码迁移、零表结构变更；回滚后旧站个人中心/视频/公开页完全不受影响，历史测试数据已清理。
