# 销课云 v2（D:/xiaoke1）

> 面向教培机构的多租户 SaaS 教务系统。新旧项目并行开发，**日常新功能只在 xiaoke1 开发**。

## 三个目录的关系（先看懂这个）

| 目录 | 角色 | 能否改动 |
|---|---|---|
| `D:/xiaoke` | 旧项目（稳定线上版），也是**数据库配置的唯一来源**：`modules/config.php` + `modules/db.php` | 只读，不要改 |
| `D:/xiaoke1` | 新项目：统一框架 + 插件化架构，所有新功能在这里开发 | 随便改 |
| 数据库 | 两边共用同一个 MySQL 库；新库按 `sql/schema-clean.sql` 建，**只建表、不带冗余历史数据** | — |

新框架通过环境变量 `XIAOKE_LEGACY_ROOT` 找到旧项目配置（默认 `D:/xiaoke`）。

## 快速开始

```bash
# 进入项目
cd D:/xiaoke1

# 用本机 PHP 8.2
set PHP=D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe

# 安装/升级插件（幂等，可重复执行）
%PHP% v2.php install

# 本地起服务，浏览器访问 http://127.0.0.1:8099/v2.php?_r=demo
%PHP% -S 127.0.0.1:8099 -t D:/xiaoke1

# 查看插件化框架跑通的示例
http://127.0.0.1:8099/v2.php?_r=demo
```

## 怎么加一个新功能（一句话版）

复制 `plugins/demo/` → 改名 → 写 `plugin.json` + 入口类 + 控制器 + 视图 → 访问 `/v2.php?_r=你的插件名`。**不用改内核，不用改其它插件。**

## 文档索引

| 文档 | 内容 |
|---|---|
| [docs/CHANGELOG.md](docs/CHANGELOG.md) | 变更日志：P0~P6 各阶段提交与要点汇总（**快速了解项目演进看这个**） |
| [docs/MIGRATION.md](docs/MIGRATION.md) | 迁移过程说明：代码重写数据不动的策略、共用库与会话、测试数据约定、上线切流方式 |
| [docs/REFACTOR-PLAN.md](docs/REFACTOR-PLAN.md) | 重构总说明：为什么改、改成什么样、数据库方案、阶段计划、团队规范（**新成员先读这个**） |
| [docs/PLUGIN-DEVELOPMENT.md](docs/PLUGIN-DEVELOPMENT.md) | 插件开发手册：从零写一个插件的完整步骤和代码模板 |
| [docs/CHANGES-P2.md](docs/CHANGES-P2.md) | P2 变更说明：鉴权与租户迁移的改动清单、行为说明、验证记录与回滚方式 |
| [docs/CHANGES-P3.md](docs/CHANGES-P3.md) | P3 变更说明：学员/课程插件的路由与业务规则、干净库脚本修复、验证记录与回滚方式 |
| [docs/CHANGES-P4.md](docs/CHANGES-P4.md) | P4 变更说明：签到/作业/字帖插件的双端路由与业务规则、验证记录与回滚方式 |
| [docs/CHANGES-P5.md](docs/CHANGES-P5.md) | P5 变更说明：新闻/轮播插件的路由与业务规则、删除级联、验证记录与回滚方式 |
| [docs/CHANGES-P6.md](docs/CHANGES-P6.md) | P6 变更说明：预约/积分商城插件的路由与业务规则、兑换事务与核销退回、验证记录与回滚方式 |
| [docs/CHANGES-P7.md](docs/CHANGES-P7.md) | P7 变更说明：小程序统一接口 /api/mp/*（票据体系、三层鉴权）+ referral 佣金插件（结算引擎、提现状态机、推广人管理）的验证记录与回滚方式 |
| [docs/CHANGES-P8.md](docs/CHANGES-P8.md) | P8 变更说明：platform 插件（SaaS 官网/机构注册事务流/超管后台）四批迁移对照、Csrf 组件、验证记录与回滚方式 |
| [docs/CHANGES-P9.md](docs/CHANGES-P9.md) | P9 变更说明：auth 登录插件（账号密码 + 推广员回落 + 守卫切换）与"去微信登录"决策执行范围 |
| [docs/CHANGES-P10.md](docs/CHANGES-P10.md) | P10 总览：学生门户 H5 全量迁移五批汇总（分批对照、链接映射体系、核心决策、验证汇总、P10f 待办） |
| [docs/CHANGES-P10a.md](docs/CHANGES-P10a.md) | P10a 变更说明：学生门户第一批（mp 基座 + 门户首页 + 登出桥）、迁移期链接映射策略、news 公开守卫修正 |
| [docs/CHANGES-P10b.md](docs/CHANGES-P10b.md) | P10b 变更说明：我的课程域 5 页（课时拆分/待审核购课/调课两分支）、ACTION_MAP 扩充、footer CSRF token 修复 |
| [docs/CHANGES-P10c.md](docs/CHANGES-P10c.md) | P10c 变更说明：消息域 4 页 + 未读班级通知弹窗（购买确认幂等锁、通知回执、footer 弹窗迁移） |
| [docs/CHANGES-P10d.md](docs/CHANGES-P10d.md) | P10d 变更说明：个人中心 2 页 / 视频 2 页 / 公开页 7 页（微信区块移除、头像 preset 兼容、进度 upsert、单页富文本清洗、公开视频 view_count 原子自增） |
| [docs/CHANGES-P10e.md](docs/CHANGES-P10e.md) | P10e 变更说明：作业对话/修改 2 页 + 字帖预览/下载 4 页（消息积分事务、mp 录音 back、PDF.js 预览、PNG/PDF 导出、filedl 票据 URL 切新路由） |
| [docs/CHANGES-P10f.md](docs/CHANGES-P10f.md) | P10f 变更说明：H5 登录/bridge 落点切新站 + 小程序 web-view 与原生子页切流（白名单放宽、三上传端点切 v2.php）+ 旧站 mp 入口链下线清单 |
| [docs/PLAN-P11.md](docs/PLAN-P11.md) | P11 批次规划：遗留域六批划分（支付域先行 + 教务后台五批）、决策点 D1–D4、风险与回退 |
| [docs/CHANGES-P11a.md](docs/CHANGES-P11a.md) | P11a 变更说明：支付域收口（订阅支付服务 / checkout / 微信+支付宝异步回调 / 平台剩余 5 页 / 到期提醒 cron）、验签幂等回归、双端并存切流边界 |
| [docs/DIFF-P11b.md](docs/DIFF-P11b.md) / [docs/CHANGES-P11b.md](docs/CHANGES-P11b.md) | P11b 开工前精确 diff 与变更说明：学员管理扩展 B 域 14 action 迁移对照、StudentHourService 服务层收敛、remark 协议、D1–D8 决策 |
| [docs/DIFF-P11c.md](docs/DIFF-P11c.md) / [docs/CHANGES-P11c.md](docs/CHANGES-P11c.md) | P11c 开工前精确 diff 与变更说明：课程课时 C 域 7 action 迁移对照、CourseRecordService（销课/充值/课时备份五段口径）、学生视角双路由 C1、签名导出旁路、C2–C8 决策 |
| [docs/DIFF-P11d.md](docs/DIFF-P11d.md) / [docs/CHANGES-P11d.md](docs/CHANGES-P11d.md) | P11d 签到核销与作业教务（D+E 域 9 action + CheckinService/McService/HomeworkService + mc 插件 + 首次 schema 增量）、D1–D7 决策 |
| [docs/DIFF-P11e.md](docs/DIFF-P11e.md) / [docs/CHANGES-P11e.md](docs/CHANGES-P11e.md) | P11e 内容运营（F 域 8 action：海报背景/招生海报/评论 AJAX/公开视频/班级通知/单页 + F2 上传补齐，home_design 未注册）开工前 diff 与变更说明 |
| [docs/DIFF-P11f.md](docs/DIFF-P11f.md) / [docs/CHANGES-P11f.md](docs/CHANGES-P11f.md) / [docs/CHANGES-P11.md](docs/CHANGES-P11.md) | P11f 系统设置收尾（G 域 14 action + 统一上传端点）diff 与变更说明，及 P11 总览（六批全完成、决策汇总、下线清单 G7） |
| [docs/D1-PAY-NOTIFY-CUTOVER.md](docs/D1-PAY-NOTIFY-CUTOVER.md) | D1 支付回调切换执行方案（待验收后对账执行）：现状勘察、目标 notify_url、两种切换路径、执行前门禁、验证清单与分钟级回退；配套只读对账脚本 `tests/pay_reconcile.php` |
| [docs/D1-ONE-PAGER.md](docs/D1-ONE-PAGER.md) | D1 一页说明：改动清单（10 次提交 + 本批）、协议探测对齐旧站的修复、八场景验证表与 140 用例回归结果、15 项验收总清单与当前待办；配套 `tests/d1_acceptance.php` 一键自检（自动判定 6 项、人工 9 项） |
| [docs/CHANGES-R-TENANT.md](docs/CHANGES-R-TENANT.md) | 框架修复：`_r` 风格 URL 的租户会话恢复（TenantResolver）、platform 前缀排除决策、影响面评估与回归记录 |
| [docs/SCHEMA-VERIFY.md](docs/SCHEMA-VERIFY.md) | 干净库脚本导入验证记录：真实空库导入结果、发现的外键顺序问题与修复 |
| [sql/schema-clean.sql](sql/schema-clean.sql) | 新库建表脚本（70 张业务表，无历史数据） |
| [sql/schema-excluded.md](sql/schema-excluded.md) | 剔除的 30 张冗余表及原因 |

## 当前状态（2026-12-02）

- ✅ 插件化框架内核：路由 / 插件管理 / 菜单注册 / 数据库访问 / 视图
- ✅ demo 示例插件跑通（含建表、列表、增删改）
- ✅ 干净库结构生成（70 张表，剔除 30 张遗留表），已在真实空库导入验证通过
- ✅ 鉴权守卫（机构用户/推广人/平台超管）+ 租户解析 + 套餐功能开关已迁入框架
- ✅ demo 插件含受保护路由示例（`/demo/protected`、`/demo/admin`）
- ✅ 第一个真实业务插件：学员管理 + 课程管理（CRUD / 守卫 / 租户隔离 / 表单校验）
- ✅ 签到打卡 + 作业 + 字帖插件（教务端与学生端双视角，共 32 条路由）
- ✅ 新闻 + 轮播插件（仅教务管理；新闻含学生端浏览，删除级联清理评论点赞）
- ✅ 预约试听 + 积分商城插件（公开提交页 + 记录跟进；兑换事务防超卖、核销/退回全链路）
- ✅ 小程序统一接口两批：机构信息/搜索、web-view 票据换会话、录音/订阅票据、录音上传/字帖上传与下载票据（响应与旧版逐字段兼容）
- ✅ referral 佣金插件（23 条路由：推荐/佣金/提现、教务审核与规则设置、推广人端与管理端；结算引擎四分支+幂等，提现状态机与凭证 MIME 校验与旧版一致）
- ✅ 服务层自动化测试（零依赖 MiniT 框架）：`tests/referral_test.php` 覆盖结算引擎四分支/幂等/租户隔离、提现全状态机、纯函数；`tests/payment_test.php` 覆盖支付落账/订阅续期/回调验签与幂等（需先 `export OPENSSL_CONF`，见脚本头注释）；`tests/p11a_admin_test.php` 覆盖平台后台页面与守卫（数据自建自清，rt_/pt_ 前缀隔离）；`tests/p11b_student_test.php` 覆盖学员课时域闭环（赠课取消/撤销充值/退费算法/轮转分配/回收站）+ 14 页 HTTP 冒烟（需 8910 服务器）；`tests/r_tenant_test.php` 覆盖 `_r` URL 租户会话恢复（CLI 5 场景 + HTTP 强区分，HTTP 段需 8910 服务器）
- ✅ SaaS 平台侧迁移（platform 插件 25 条路由）：官网 6 页 + 机构注册七表事务流（试用 14 天/教务组/总校/权限复制）+ 超管后台（登录/仪表盘/租户/订单/套餐/功能/用户组/公告）；新增框架级 Csrf 组件；checkout/支付确认留旧站随支付域迁移
- ✅ 登录界面重写（auth 插件 3 条路由）：机构用户账号密码登录（MD5 兼容自动升级、campus_id 会话初始化）+ 推广员回落登录 + 登出；守卫未登录跳新登录页；按既定决策**无任何微信登录**（详见 [docs/CHANGES-P9.md](docs/CHANGES-P9.md)）
- ✅ 学生门户第一批（portal 插件 3 条路由，P10a）：mp web-view 基座（MpWebView 环境判定/cookie 标记）+ 门户首页（banner 轮播/通知跑马灯+双弹窗/四宫格门控/精选课程/校园动态）+ 登出三分支（ajax JSON / mp 桥接回原生 / 302 登录页）；迁移期链接映射：已迁移 action 走新路由、未迁移自动落旧站 URL（详见 [docs/CHANGES-P10a.md](docs/CHANGES-P10a.md)）
- ✅ 学生门户第二批（course 插件 7 条路由，P10b）：我的课程 / 详情 / 选课列表 / 选择课程 / 修改上课时间 5 页；课时拆分与待审核购课复刻、调课容量校验与需审核/直接生效两分支、购课申请多管理员通知（详见 [docs/CHANGES-P10b.md](docs/CHANGES-P10b.md)）
- ✅ 学生门户第三批（portal 插件 7 条路由，P10c）：消息列表 / 详情 / 班级通知 / 通知回执 4 页 + footer 未读通知弹窗；购买确认幂等锁与线下加课时、调课审核入口、批量已读/删除与通知回执（详见 [docs/CHANGES-P10c.md](docs/CHANGES-P10c.md)）
- ✅ 学生门户第四批（portal 插件 12 条路由，P10d）：个人中心 / 修改资料（微信区块移除、头像 preset:NN 兼容、管理端 dock 编辑）/ 课程视频列表与播放（进度 upsert + CSRF）/ 公开页 7 例（公开课程、课程展示、师资力量、单页内容三 key、公开视频播放 view_count 原子自增）；覆盖 69 项自动回归（详见 [docs/CHANGES-P10d.md](docs/CHANGES-P10d.md)）
- ✅ 学生门户第五批（homework/copybook 插件 8 条注册，P10e）：作业对话 / 修改作业（文字图片音视频 + 积分点评 + 撤回/改积分/删附件事务、mp 录音 back 联动）/ 字帖打印列表 / 文件预览（PDF.js）/ 田字格预览（A4 打印保真）/ 下载（PNG/PDF 导出 + 票据免会话）；覆盖 46 项自动回归（详见 [docs/CHANGES-P10e.md](docs/CHANGES-P10e.md)）
- 🔒 已定决策：重写登录界面时去掉微信登录——✅ P9 已执行；微信支付保留
- ✅ 支付域收口（platform 插件 13 条路由，P11a）：订阅支付服务层（PaymentService 落账事务+订阅续期 / WechatPay NATIVE / Alipay RSA2 修复旧版损坏 sign）+ 官网 checkout + 微信/支付宝异步回调（验签/幂等回归覆盖）+ 平台剩余 5 页（系统设置含数据库备份 / 上传存储 / 运维监控 / 存量迁移 / 海报预设）+ `tools/expiry_notify.php`；短信收口至 `App\Sms\SmsService`（详见 [docs/CHANGES-P11a.md](docs/CHANGES-P11a.md)）；商户后台回调地址切换待验收后单独执行（D1 双端并存）
- ✅ 课程课时域收口（course 插件 15 条新路由，P11c）：消课记录三视角+日历+撤销+CSV、消课录入双 AJAX、学生充值、续费包 CRUD、上课时间管理+调课审批、课时备份（A4 预览 + HMAC 签名导出）；新增 `CourseRecordService`（销课/撤销/低课提醒/remark/五段聚合/拼音搜索），学生视角双路由 `/course/my-records`（详见 [docs/CHANGES-P11c.md](docs/CHANGES-P11c.md)）
- ✅ 系统设置与收尾（G 域 14 action，P11f）：系统设置/二维码、菜单、教师、收支统计、订阅消息+批量补发、校区管理 + 统一上传端点（kindeditor/file/ticket）；新增 `SystemService`、统一 admin 布局骨架（23 页接入 + 18 页兼容别名）、ACTION_MAP 补登 35 项；回归 20 用例、全量 105 全过（详见 [docs/CHANGES-P11f.md](docs/CHANGES-P11f.md) 与总览 [docs/CHANGES-P11.md](docs/CHANGES-P11.md)）
- ✅ 内容运营域收口（F 域 8 action，P11e）：海报背景/招生海报设计器/评论三契约 AJAX/公开视频/班级通知/单页富文本 + news/banner/video 自带上传（F2 两批都补）；新增 `ContentAdminService`/`CommentService`、7 页统一「内容」分组布局、KindEditor 资源改指 P11f 端点；回归 19 用例、全量 138 全过（详见 [docs/CHANGES-P11e.md](docs/CHANGES-P11e.md)）
- ✅ P11 六批（a–f）全部完成；剩余独立操作：支付回调地址切换（D1）、小程序发版真机检查 7 项（详见 [docs/CHANGES-P11.md](docs/CHANGES-P11.md)）
