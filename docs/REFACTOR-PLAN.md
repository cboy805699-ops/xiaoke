# 销课云（xiaoke）项目文档与重构方案

> 生成日期：2026-12-01
> 现状规模：260 个 PHP 文件 / 约 6.9 万行 / 100 张数据表 / 微信小程序 43 个文件

---

## 一、项目定位

**销课云**是一个面向教培机构（书法/美术/学科类培训机构）的**多租户 SaaS 管理系统**，三层结构：

| 层 | 入口 | 说明 |
|---|---|---|
| 平台层（SaaS 官网 + 超管后台） | `?app=platform` → `platform/router.php` | 官网首页/定价/注册下单、平台超管管理租户/套餐/功能开关/订单 |
| 租户层（机构教务系统） | `?app=tenant&tenant=slug` → `index.php` 路由表 | 机构日常教务：学员/课程/销课/签到/作业/字帖/新闻/预约/佣金/积分 |
| 小程序端（学生/家长） | `miniprogram/` + 根目录 `mp_*.php` 接口 | 课表查询、作业提交、签到、录音/字帖上传、订阅消息 |

技术栈：PHP 8.2 + PDO(MySQL 8, utf8mb4) + 原生小程序。部署：Nginx + PHP-FPM（见 DEPLOY.md）。

## 二、功能清单（按模块）

**学员与课务**：学员档案/微信绑定/回访、课程管理、课时包/续费包、排课（class_times）、销课记录（course_records）、课时备份、停课/赠课/退费。

**签到**：签到任务（定时任务）、学员签到记录、手动补签。

**作业**：作业发布/提交/批改、作业对话（homework_chat，1777 行大文件）。

**字帖**：字帖上传/编辑/字库/导出打印（copybook_*，8 个页面 + 导出模块）。

**内容与运营**：新闻公告（含评论/点赞）、轮播图、海报（campus_poster/referral_poster/copybook 海报 + canvas 模板）、公共视频课、自定义页面（page_content）。

**预约试听**：预约表单自定义字段、预约记录。

**招生裂变**：推广员（promoter）、推荐码、佣金/提现审核、佣金设置。

**积分商城**：学员积分、积分商品、兑换记录。

**多校区**：校区管理/切换、按校区隔离数据（tenant_campuses / user_campus_scopes）。

**SaaS 商业化**：套餐 plans / 功能开关 features / 订单 orders / 微信&支付宝支付回调 / 短信验证码注册、租户分组角色、续费管理。

**平台超管**：租户管理、订单、套餐编辑、公告、上传设置、云存储迁移、海报预设。

**小程序接口**：租户搜索、票据登录（ticket login）、录音/字帖/文件上传、订阅消息上报、微信手机号绑定。

## 三、现状问题诊断（重构依据）

### 3.1 结构性问题
1. **上帝文件**：`modules/functions.php` 3980 行 + `pages/functions.php` 3741 行，几十个全局函数混杂鉴权/工具/业务/HTML 输出。
2. **页面文件=控制器+模型+视图三合一**：`pages/` 150+ 个文件，每个都是"取数+HTML+POST 处理"混写，`homework_chat.php` 1777 行、`pages/index.php` 1443 行。
3. **路由靠 400 行硬编码数组**：`index.php` 里 `action => 文件` 映射 + 多处 action 白名单（上传/录音/CSRF/FeatureGate 各自维护一份列表，新增功能要改 3~4 处）。
4. **全局输出缓冲改写 HTML**：`rewriteTenantUrlsInHtml()` 对每个页面跑 ob 回调改 URL——性能杀手，且掩盖路由设计问题。
5. **散落的根目录入口**：`mp_login.php`、`mp_search.php` 等 10 个根目录接口与 `pages/mp_*.php` 重复，入口不统一。

### 3.2 数据层问题
6. **~100 张表里约 1/3 是无关遗留表**（construction_projects、waybills、logistics、recruitments、member_wallets、order_contracts、languages、social_icons……），来自早期模板项目，徒增备份/心智负担。
7. `fix_checkin_*.sql`（5 个）、`*.bak` 文件、1MB+ 的 SQL 备份混在项目根目录；`release/xiaoke-optimize-update/` 整套代码副本。

### 3.3 性能问题
8. 每请求都 `require functions.php`（近 4000 行）+ saas bootstrap + FeatureGate 查询；无 opcache 预热、无请求级缓存。
9. HTML 全量 ob 改写（见 4）；部分列表页无分页/无索引（`update_optimize_indexes.sql` 是事后补救）。

## 四、重构目标

- **响应更快**：去掉全局 ob 改写、精简每请求加载、补索引、开启 opcache、热点查询加缓存。
- **代码更少**：统一 CRUD 骨架 + 通用列表/表单组件，目标代码量压缩到现有的 40%~50%。
- **利于加功能**：分层清晰（路由→控制器→服务→数据访问），新增一个功能只碰"1 个控制器 + 1 个服务类 + 路由注册"三处。

## 五、目标架构：统一框架 + 插件化（保持 PHP + MySQL + 现有数据库）

核心设计理念：**内核极小、业务皆插件**。未来新增科目（美术/音乐/舞蹈等）或新功能，都是"安装一个新插件"，不碰内核和其它插件。

```text
src/                     # 内核（框架，不含任何业务逻辑）
  Core/
    Autoloader.php       # 自动加载（内核 + 插件）
    App.php              # 启动器：配置、DB、Session、插件装载
    Router.php           # 动态路由：插件可注册路由，支持参数与中间件
    Request.php          # 请求封装
    Response.php         # 响应封装（html/json/redirect）
    View.php             # 模板渲染（插件自带视图目录）
    Db.php               # 数据访问封装（复用现有 modules/db.php 的 Database）
    PluginManager.php    # 插件管理：扫描/装载/启停/校验
    MenuRegistry.php     # 菜单注册表：插件声明菜单项，统一渲染侧边栏
    PluginInterface.php  # 插件契约
  Auth/                  # 平台超管 / 机构用户 / 小程序票据 三种守卫
  Tenant/                # TenantResolver、CampusService、FeatureGate（迁移现有实现）
plugins/                 # 业务插件目录，每个功能模块一个目录
  demo/                  # 示例插件（契约样板）
    plugin.json          # 插件清单：名称/版本/依赖/菜单声明
    DemoPlugin.php       # 插件入口类：注册路由/菜单/迁移
    controllers/
    views/
    migrations/          # 该插件自己的建表/改表脚本
routes/
  web.php  api.php  mp.php   # 兜底路由（登录、上传等公共能力）
v2.php                   # 新框架入口（与旧 index.php 并行，逐步切流）
miniprogram/             # 小程序（API 调用统一走 /api/*）
sql/                     # 全局迁移记录表 migrations
```

**插件契约（plugin.json + PluginInterface）**：

```json
{
  "name": "calligraphy",
  "title": "书法科目",
  "version": "1.0.0",
  "requires": ["core-checkin"],
  "feature": "copybook",
  "menu": [
    {"path": "calligraphy/copybooks", "title": "字帖管理", "group": "教务", "icon": "book"}
  ]
}
```

插件入口类实现 `PluginInterface`：
- `register(Router $r)` —— 注册自己的路由（自动挂上鉴权/租户中间件）
- `menu(): array` —— 声明侧边栏菜单（配合 plugin.json）
- `install()/uninstall()` —— 幂等迁移（建表、补索引、写种子数据）
- 依赖声明：插件可声明依赖其它插件，PluginManager 按拓扑序装载
- **与 SaaS 套餐打通**：plugin.json 的 `feature` 字段对接现有 features/plan_features 表——套餐勾选了该功能，插件才对该租户可见可访问

**新功能 = 写插件**：一个新科目或新功能的改动范围被限制在 `plugins/xxx/` 一个目录内（控制器+视图+迁移），满足"利于后期加功能"的硬需求。

## 六、分阶段实施计划

| 阶段 | 内容 | 交付物 |
|---|---|---|
| P0 准备 | git 打 tag `v1-freeze`；建 `v2/` 开发分支或新目录；清理 .bak/临时 SQL/release 副本 | 干净基线 |
| P1 框架内核 | App/Router/Request/Response/View/Db + PluginManager/MenuRegistry + 插件契约 + demo 示例插件跑通 | 框架骨架可用 |
| P2 核心教务 | 学员、课程、排课、销课（使用频率最高的 4 个模块） | 机构可日常使用 |
| P3 教学延伸 | 签到、作业、字帖 | — |
| P4 运营变现 | 新闻/轮播/海报、预约、积分商城、佣金推广 | — |
| P5 小程序 | `/api/mp/*` 统一接口，小程序只改 API_BASE | 小程序全功能 |
| P6 SaaS 层 | 官网、套餐/功能开关/订单/支付回调、平台超管后台 | 商业闭环 |
| P7 数据瘦身与性能 | 删除无关遗留表、补索引、opcache、缓存层 | 响应达标 |

每阶段结束跑一遍验收清单（DEPLOY.md 第 7 节）再进入下一阶段；旧版整目录保留可随时回滚。

## 七、性能优化清单（贯穿各阶段）

1. Nginx `try_files` 不变；PHP 开启 opcache（`opcache.enable=1, validate_timestamps=1`）。
2. 删除全局 `ob_start('rewriteTenantUrlsInHtml')`（估算节省每请求 5~15ms + 内存）。
3. `functions.php` 按用途拆进 `Support/` + `Services/`，按需自动加载（composer classmap 或简易 spl_autoload）。
4. 列表页统一分页 + 复查索引（沿用 `update_optimize_indexes.sql` 成果，迁移到版本化迁移脚本）。
5. 租户配置/套餐/功能开关查询加请求级缓存（单请求只查一次），可选文件缓存。
6. 小程序高频接口（课表、作业列表）加 60 秒微缓存。

## 八、风险与回滚

- 全程 git 管理，P0 打基线 tag；每阶段独立 commit。
- 新旧目录并行期（如选新目录方案），Nginx 切换前用线上库副本做回归测试。
- 支付回调、小程序票据登录、CSRF 白名单三类逻辑迁移时单独重点验证。
