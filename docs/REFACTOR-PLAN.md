# 销课云 v2 重构总说明（团队版）

| 项目 | 内容 |
|---|---|
| 文档版本 | v1.0 |
| 更新日期 | 2026-12-01 |
| 适用对象 | 开发、测试、运维、新加入的团队成员 |
| 对应代码 | `D:/xiaoke1`（独立 git 仓库，初始提交 `b2d7016`） |
| 旧项目 | `D:/xiaoke`（只读保留，git tag `v1-freeze` 是原版快照） |

---

## 一、为什么要重构

现有系统（D:/xiaoke）能跑，但继续加功能会越来越慢：

| 问题 | 具体证据 | 后果 |
|---|---|---|
| 一个函数文件几千行 | `modules/functions.php` 3980 行、`pages/functions.php` 3741 行 | 谁都不敢改，改一处崩全局 |
| 页面文件里混着查库、业务逻辑和 HTML | `pages/` 下 150+ 个 PHP 文件，`homework_chat.php` 1777 行 | 复用困难，同类功能重复写 |
| 路由靠硬编码数组 | `index.php` 中 400 行 `action => 文件` 映射 | 新增一个功能要同时改多处白名单 |
| 每请求全量改写 HTML | `rewriteTenantUrlsInHtml()` 的全局 `ob_start` 回调 | 响应变慢，问题难排查 |
| 数据表 100 张，约 30 张是早期模板残留 | `waybills`、`construction_projects`、`recruitments` 等在代码中零引用 | 备份、迁移、理解成本都高 |

**目标**：响应更快、代码更少、未来新增科目或功能时只加插件不动老代码。

## 二、重构的四条硬原则

1. **内核极小**：`src/` 只放框架能力（路由、插件管理、请求响应、数据库、视图），**不放任何业务逻辑**。
2. **业务皆插件**：每个功能模块是一个独立目录 `plugins/xxx/`，自带路由、控制器、视图、建表脚本。
3. **加功能不改老代码**：新增科目（美术/音乐/舞蹈等）= 新增一个插件目录；删除功能 = 停用插件。
4. **数据库沿用旧项目的配置**：新项目不复制配置，通过 `D:/xiaoke/modules/config.php` + `db.php` 连接同一个库（`XIAOKE_LEGACY_ROOT` 可改路径）。

## 三、新旧项目与数据库的关系

```text
D:/xiaoke   （旧项目，只读）
  ├── modules/config.php  ─┐
  ├── modules/db.php      ─┼─> 新框架 App::boot() 加载它们 → 同一个 MySQL 库
  └── index.php（旧入口）  ─┘         ↑
                                     │
D:/xiaoke1  （新项目，开发这里）      │
  ├── v2.php（新入口） ── 插件路由 ───┘
  ├── src/（框架内核）
  ├── plugins/（业务插件）
  └── sql/schema-clean.sql（新库结构：70 张表，无历史数据）
```

一句话：**代码分开、配置共用、数据同源；新库不装旧垃圾数据。**

## 四、代码目录说明

```text
xiaoke1/
├── v2.php                  新入口（旧系统 index.php 不受影响）
├── src/
│   ├── helpers.php         全局帮助函数 view() / e()
│   ├── Core/
│       ├── App.php         启动器：加载旧项目配置、实例化插件
│       ├── Router.php      路由：/插件名/路径，支持 {id} 参数和中间件
│       ├── PluginManager.php 扫描插件清单、按依赖排序、装载与安装
│       ├── PluginInterface.php 插件必须实现的契约
│       ├── MenuRegistry.php  收集插件菜单，供后台统一渲染
│       ├── Request.php / Response.php / View.php / Db.php
│   ├── Auth/
│   │   ├── Session.php     与旧系统共用 Session（名称/路径/Cookie 策略一致）
│   │   └── Auth.php        三类身份守卫、登录、角色校验（可作路由中间件）
│   └── Tenant/
│       ├── TenantResolver.php 租户解析（域名/URL/session）、状态校验、链接生成
│       └── FeatureGate.php  套餐功能开关校验，支持插件声明 feature
├── plugins/
│   ├── demo/               示例插件（所有新插件的样板）
│   │   ├── plugin.json     清单：名称/版本/依赖/功能开关/菜单
│   │   ├── DemoPlugin.php  入口：注册路由、菜单、建表
│   │   ├── controllers/    业务逻辑
│   │   ├── views/          模板
│   │   └── migrations/     （可选）复杂迁移
│   ├── student/            学员管理插件（真实业务样板）
│   ├── course/             课程管理插件（真实业务样板）
│   ├── checkin/            签到打卡插件（教务建任务/点评 + 学生打卡）
│   ├── homework/           作业插件（教务点评 + 学生每日提交）
│   ├── copybook/           字帖插件（字帖/字库管理 + 学生预览）
│   ├── news/               新闻插件（教务发布/置顶 + 学生浏览，不受套餐控制）
│   ├── banner/             轮播插件（教务排序/显隐管理，不受套餐控制）
│   ├── booking/            预约试听插件（动态表单 + 公开提交 + 记录跟进）
│   ├── points/             积分商城插件（兑换事务防超卖 + 核销/退回 + 学生商城）
│   ├── mp/                 小程序统一接口（/api/mp/*：机构信息/票据换会话/订阅消息/录音与字帖上传）
│   ├── referral/           佣金插件（推荐码/结算引擎/提现状态机/推广员管理）
│   ├── platform/           SaaS 平台侧（官网+注册事务流 / 超管后台：租户、订单、套餐、功能、用户组、公告）
│   └── auth/               登录插件（账号密码登录 + 推广员回落 + 登出；按决策无微信登录）
├── sql/
│   ├── schema-clean.sql    干净库：70 张业务表，无 INSERT 历史数据
│   └── schema-excluded.md  剔除的 30 张冗余表及原因
├── tools/build_clean_schema.py  从旧 dump 重新生成干净库结构的脚本
├── README.md               上手指南
└── docs/
    ├── REFACTOR-PLAN.md    本文档
    └── PLUGIN-DEVELOPMENT.md 插件开发手册
```

## 五、插件机制（重点）

### 5.1 一个插件是什么

一个目录 = 一个插件。最小插件只需 4 个文件：

```text
plugins/你的插件名/
├── plugin.json        身份证
├── 你的插件名Plugin.php  入口类
├── controllers/       逻辑
└── views/             页面
```

### 5.2 自动获得的能力

| 能力 | 说明 |
|---|---|
| 路由前缀 | 插件注册 `/list`，实际访问 `/v2.php?_r=你的插件名/list`，插件之间不会撞路径 |
| 菜单 | 插件在 `menu()` 里声明菜单项，`MenuRegistry` 自动汇总，后台侧边栏不用改模板 |
| 建表迁移 | `install()` 里写幂等 SQL（`CREATE TABLE IF NOT EXISTS`），执行 `php v2.php install` 即可 |
| 依赖管理 | `plugin.json` 的 `requires` 声明依赖，框架按拓扑顺序装载；缺依赖会报错跳过 |
| 套餐联动 | `plugin.json` 的 `feature` 对应旧库 `features` 表；将来租户没开通该功能时插件不可见 |

### 5.3 插件运行流程

```text
请求 → v2.php → App::boot() → 加载旧项目 DB 配置
                            → PluginManager 扫描 plugins/*/plugin.json
                            → 依赖排序 → 实例化插件 → 注册路由/菜单
                       → Router 匹配路径 → 中间件 → 插件控制器 → 视图 → 响应
```

## 六、数据库方案

### 6.1 连接

新项目**不保存数据库密码**，由 `D:/xiaoke/modules/config.php` 读取旧项目 `.env` 提供。
`XIAOKE_LEGACY_ROOT` 环境变量可指定旧项目路径，方便部署到别的机器。

### 6.2 新库结构

| 项目 | 数量 | 说明 |
|---|---|---|
| 旧库 | 100 张表 | 含历史数据 |
| 新库 | **70 张表** | 只建结构，**不导入任何历史数据** |
| 剔除 | 30 张 | 早期模板残留，业务代码零引用（清单见 `sql/schema-excluded.md`） |

保留标准 = 旧项目 `install_saas.php` 认定的必需租户表 + 平台/SaaS/小程序/通知/流水表。

### 6.3 建库步骤（给运维）

```bash
# 1. 建空库
mysql -uroot -p -e "CREATE DATABASE xiaoke_v2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. 导入干净结构（只有 CREATE TABLE，没有数据）
mysql -uroot -p xiaoke_v2 < sql/schema-clean.sql

# 3. 改旧项目 .env 的 DB_NAME 为 xiaoke_v2（新项目通过旧配置连库）
# 4. 初始化平台基础数据：用旧项目的 install_saas.php（仅首次，装完关掉 ALLOW_INSTALL）
# 5. 安装插件表：php v2.php install
```

注意：新库是空业务数据，旧租户/学员数据不要直接灌进来；需要迁移的具体表和数据另行评估，逐表写迁移脚本。

## 七、阶段计划与当前进度

### 登录界面实施约定（已执行，P9）

> 2026-12-01 决策：**将来重写登录界面时，不实现任何微信登录方式**；旧程序中与微信登录相关的入口，以及管理端里与微信登录相关的功能，一并去掉。当前阶段不改动登录相关代码，登录仍走旧站。

| 项目 | 内容 |
|---|---|
| 范围：去掉 | 微信快捷登录 / 小程序票据登录、`mp_wx_login.php`、`mp_ticket_login.php`、`mp_wx_bind_apply.php`、`mp_wx_bind_self.php`、`mp_wx_complete_profile.php`、`pages/student_wx_bind.php`、`pages/student_wx_guests.php`、`pages/profile.php` 中的「微信登录」区块，以及 `MiniProgramService` 中微信登录、资料补全相关逻辑和 SaaS bootstrap 中的微信登录桥接判断 |
| 范围：保留 | **微信支付**（`modules/payment/WechatPay.php`、`platform/pages/website/pay_notify_wechat.php`）不属于登录功能，本次决策不涉及；历史数据表（如 `wx_bind_requests`）保留不删，避免破坏历史数据，只移除功能入口与调用逻辑 |
| 执行时机 | 编写 `auth` 登录插件、新登录页上线时同步执行；届时新登录页只保留账号密码方式，旧站与管理端相关入口一并移除 |
| 验收标准 | 新登录页无微信登录入口；旧站与管理端不再出现微信登录/绑定功能；账号密码登录、已登录用户跨系统会话保持正常 |
| 当前状态 | ✅ 已执行（P9 auth 插件上线：新登录页仅账号密码；mp_wx_* 等旧站微信功能不迁移、随旧站退役；`/mp/bridge/login` 为 web-view 会话桥接**保留**——2026-12-01 确认 bridge/login 先别删，web-view 页面先出完再评估下线，见 `docs/archive/CHANGES-P9.md` 第五章） |

| 阶段 | 内容 | 状态 |
|---|---|---|
| P0 | git 基线、清理临时文件/重复副本 | ✅ 完成 |
| P1 | 框架内核 + 插件契约 + demo 插件跑通 | ✅ 完成 |
| P1.5 | 迁移到独立项目 xiaoke1 + 干净库结构 + 团队文档 | ✅ 完成 |
| P2 | 鉴权守卫（机构用户/推广人/平台超管）；TenantResolver / FeatureGate 迁入框架。小程序票据登录仍走旧入口 | ✅ 完成 |
| P3 | 第一个真实业务插件：学员管理 + 课程管理（CRUD / 守卫 / 租户隔离）；修复干净库脚本丢失主键/索引/自增 | ✅ 完成 |
| P4 | 签到、作业、字帖插件（教务+学生双端、租户隔离、功能开关） | ✅ 完成 |
| P5 | 新闻、轮播插件（教务管理 + 新闻学生端浏览；不受套餐控制，与旧版一致） | ✅ 完成 |
| P6 | 预约试听（公开提交+记录跟进）+ 积分商城（兑换事务防超卖、核销/退回）插件 | ✅ 完成 |
| P7 | 小程序统一 `/api/mp/*` 接口（两批 10 条）+ referral 佣金插件（23 条，含结算引擎/提现状态机/推广人管理） | ✅ 完成 |
| P8 | SaaS 官网/套餐/订单/平台后台迁移（platform 插件 25 条路由 + Csrf 组件）；checkout/支付留旧站随支付域迁移 | ✅ 完成 |
| P9 | 登录界面重写（auth 插件，执行去微信登录决策：仅账号密码 + 推广员回落 + 守卫切换） | ✅ 完成 |
| P10 | 学生门户 H5 全量迁移（六批）：P10a mp 基座+门户首页+登出桥 ✅ → P10b 我的课程域 ✅ → P10c 消息域 ✅ → P10d 个人中心/视频/公开页 ✅ → P10e 作业对话/字帖预览 ✅ → P10f H5 落点切换+小程序切流+旧站 mp 入口下线清单 ✅ | ✅ 完成（总览见 `archive/CHANGES-P10.md`，分批详档 `archive/CHANGES-P10a.md` ~ `archive/CHANGES-P10f.md`；小程序发版后学生流量全量走新框架，真机检查单见 `archive/CHANGES-P10f.md` 第六章） |
| P11 | 遗留域六批收口（划分见 `archive/PLAN-P11.md`）：P11a 支付域（服务层/checkout/双回调/平台剩余 5 页/到期提醒 cron）✅ → P11b 学员管理扩展（B 域 14 action + StudentHourService）✅ → P11c 课程课时（C 域 7 action + CourseRecordService + 双路由）✅ → P11d 签到核销+作业教务（D+E 域 9 action + CheckinService/McService/HomeworkService + mc 插件 + schema 增量）✅ → P11e 内容运营（F 域 8 action + ContentAdminService/CommentService + F2 上传补齐）✅ → P11f 系统设置+收尾（G 域 14 action + 统一上传端点 + admin 布局翻新 + ACTION_MAP 清理）✅ | ✅ 六批全部完成（总览 `CHANGES-P11.md`；详档 `CHANGES-P11a/b/c/d/e/f.md`；138 用例全过；支付回调地址切换与小程序发版真机检查待验收后单独执行，见 D1） |

切流方式：新旧入口并行，一个模块迁移完成并验收后再把该模块流量切到新入口，不做一次性大爆炸切换。

## 八、性能约束

1. 不在全局做 HTML 字符串改写（去掉旧版 `rewriteTenantUrlsInHtml`）。
2. 每个请求只加载内核 + 已启用插件，不加载 4000 行的 `functions.php`。
3. 列表查询统一分页；新建表必须有索引；慢查询进 `logs/`。
4. 租户配置、套餐、功能开关做请求级缓存，单请求只查一次。
5. 开启 PHP opcache。

## 九、团队协作规范

**提交规范**：`类型: 简短说明`，如 `feat: 学员插件列表页`、`fix: 修复签到统计`。

**新增功能的标准动作**：

1. `cp -r plugins/demo plugins/新功能名`
2. 改 `plugin.json`（name 必须与目录同名）、改入口类名
3. 写控制器、视图、迁移脚本
4. `php v2.php install` 建表
5. 访问 `/v2.php?_r=新功能名` 自检
6. 提交到 xiaoke1 的 git

**禁止事项**：

- 不要把业务逻辑写进 `src/` 内核
- 不要在插件里直接改别的插件的文件
- 不要修改 `D:/xiaoke` 的任何代码（它只提供数据库配置）
- 不要把数据库密码写进 xiaoke1（包括 `.env`）

**验收清单**（每个插件交付前）：

- [ ] `php -l` 语法检查通过
- [ ] 列表页、新增、编辑、删除都点过一遍
- [ ] 重复执行 `php v2.php install` 不报错（幂等）
- [ ] 没有引入旧项目里的大文件式写法

## 十、常见问题

**Q：为什么连库还要依赖旧项目？**
A：用户要求单一配置源，避免两边 `.env` 不一致导致连错库。

**Q：新库为什么要去掉 30 张表？**
A：它们是早期模板项目残留，业务代码零引用，只增加备份和理解成本。确需恢复时从旧 dump 单独提取建表语句。

**Q：旧数据怎么办？**
A：暂时不迁。新库从空数据起步，确需迁移的表逐表写脚本、逐表验收，不整体倒入。

**Q：怎么确认框架正常？**
A：访问 `/v2.php?_r=demo` 能看到示例页；`php v2.php install` 输出 `已安装插件: demo`。

**Q：旧系统还能用吗？**
A：能。`D:/xiaoke/index.php` 完全没改，旧功能照常运行，直到某个模块迁移完成并切流。未登录跳转默认去同域 `/index.php`；若新旧项目独立部署，设置环境变量 `XIAOKE_LEGACY_BASE=https://旧站域名/` 即可。
