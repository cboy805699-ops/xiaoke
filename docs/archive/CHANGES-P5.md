# P5 变更说明：新闻 + 轮播两个插件

| 项目 | 内容 |
|---|---|
| 阶段 | P5（重构总计划的第五个阶段，先做新闻/轮播，其余模块后续） |
| 提交 | `c395b1c`（2026-12-01） |
| 父提交 | `df1086c`（干净库脚本验证） |
| 变更规模 | 12 个新文件，+610 行；无修改、无删除 |
| 影响范围 | 仅 `D:/xiaoke1`；`D:/xiaoke` 与线上数据库表结构零改动 |
| 对应需求 | 新闻与轮播是机构门户和小程序首页的高频内容模块，先于积分/佣金落地 |

---

## 一、为什么要做这次变更

P4 验证了"同一插件内教务端 + 学生端双视角"的可行性。P5 的两个模块与 P4 有两点不同，用于扩展插件的适用边界：

1. **不受套餐控制的基础功能**：旧系统里新闻/轮播页面只做 `requireRole([ROLE_ADMIN])`，没有任何 FeatureGate 判断，且 `features` 表中没有 `news.manage` / `banner.manage` 功能码。新插件保持一致——只挂角色守卫、不挂功能开关，`plugin.json` 中的 `feature` 字段仅作声明（框架不消费该字段）。
2. **内容型模块**：数据主体是文章/图片而非业务流水，删除时需要级联清理评论与点赞。

## 二、变更清单

| 插件 | 文件 | 职责 |
|---|---|---|
| 新闻 `news` | `plugins/news/plugin.json` | 清单：菜单「教务 / 新闻管理」，`feature: news.manage`（声明性） |
| 新闻 | `plugins/news/NewsPlugin.php` | 入口：注册 9 条路由；教务端 `requireRole(3)`，学生端 `requireUser` |
| 新闻 | `plugins/news/controllers/NewsController.php` | 列表搜索/分页、CRUD、置顶切换、学生门户/详情（浏览量+1） |
| 新闻 | `plugins/news/views/`（4 个） | 管理列表、表单、学生门户列表、详情（含评论只读） |
| 轮播 `banner` | `plugins/banner/plugin.json` | 清单：菜单「教务 / 轮播管理」，`feature: banner.manage`（声明性） |
| 轮播 | `plugins/banner/BannerPlugin.php` | 入口：注册 8 条路由，全部 `requireRole(3)` |
| 轮播 | `plugins/banner/controllers/BannerController.php` | 列表（sort_order ASC）、CRUD、显隐切换、行内排序 |
| 轮播 | `plugins/banner/views/`（2 个） | 管理列表（行内排序表单）、表单 |

路由装载后总数从 49 条增至 66 条（P5 新增 17 条）。两个插件的 `install()` 均为空操作，所需表已由 `sql/schema-clean.sql` 建立。

## 三、改动后的关键行为

### 3.1 新闻插件（`news`，9 条路由）

| 路由 | 身份 | 说明 |
|---|---|---|
| `GET /news` | 教务 | 列表：标题搜索、15 条分页、置顶优先（`is_top DESC, created_at DESC`） |
| `GET/POST /news/create` | 教务 | 新增：标题必填、内容必填；状态发布/草稿；首次发布写 `published_at` |
| `GET/POST /news/edit/{id}` | 教务 | 编辑；草稿转发布时补写发布时间（与旧版一致） |
| `GET /news/delete/{id}` | 教务 | 物理删除，事务内级联清理评论、文章点赞、评论点赞 |
| `GET /news/toggle_top/{id}` | 教务 | 置顶/取消置顶 |
| `GET /news/portal` | 学生 | 门户列表：仅 `status=1`，置顶优先、按发布时间排序 |
| `GET /news/view/{id}` | 学生 | 详情：浏览量 +1，评论列表只读（最近 50 条） |

删除级联的表关系：`news_comment_reactions.comment_id → news_comments.id`（该表没有 `news_id` 列），因此先按评论子查询删评论点赞，再删文章点赞、评论、正文。

### 3.2 轮播插件（`banner`，8 条路由）

| 路由 | 身份 | 说明 |
|---|---|---|
| `GET /banner` | 教务 | 列表：`sort_order ASC, id DESC`，行内排序表单、显隐切换 |
| `GET/POST /banner/create` | 教务 | 新增：标题必填、图片必填；链接须为 http(s) 或 `/` 开头站内路径 |
| `GET/POST /banner/edit/{id}` | 教务 | 编辑，字段与新增一致 |
| `GET /banner/delete/{id}` | 教务 | 物理删除 |
| `GET /banner/toggle/{id}` | 教务 | 显示/隐藏切换 |
| `POST /banner/sort/{id}` | 教务 | 保存排序值（≥0，数字越小越靠前） |

### 3.3 权限与租户

- 两个插件的管理端**仅教务（角色 3）**，与旧版 `requireRole([ROLE_ADMIN])` 一致；老师和学生访问均 403。
- 学生端仅新闻有（portal / view），轮播无学生页面——小程序轮播数据接口属 P6 统一 `/api/mp/*` 范畴。
- 所有 SQL 带 `tenant_id`；视图链接走 `TenantResolver::url()`。

## 四、兼容性影响

| 项目 | 说明 |
|---|---|
| 旧项目 `D:/xiaoke` | 完全未改；旧新闻/轮播页面照常运行 |
| 线上数据库 | 未执行任何建表/改表 SQL；测试数据（2 个用户、1 条新闻及评论点赞、1 条轮播）已全部清理，残留检查为 0 |
| 已有插件 | P2~P4 插件路由与行为不变；新插件通过独立前缀隔离 |
| 功能开关 | 与旧版一致不做套餐校验；`features` 表未新增种子数据 |
| 图片上传 | 沿用 P4 约定：封面/图片填 URL，无文件上传接口（等统一上传服务） |

## 五、验证记录

| 场景 | 期望 | 实测 |
|---|---|---|
| PHP 语法检查（12 个新文件） | 全通过 | ✅ |
| `php v2.php install` | 列出 8 个插件 | ✅ |
| `php v2.php routes` | 66 条路由，P5 新增 17 条 | ✅ |
| 未登录访问 news / banner / news/portal | 302 → 登录页 | ✅ |
| 教务访问两个管理列表 + 学生访问门户 | 200 + 标题正确 | ✅ |
| 学生访问 news 管理、老师访问 news / banner | 403（管理端仅教务） | ✅ |
| 新闻：空标题拦截 → 草稿新增（无 published_at）→ 编辑转发布（补发布时间）→ 置顶切换 → 学生门户可见 → 详情浏览量 0→1 → 删除级联清三表 | 每步符合预期 | ✅ |
| 轮播：空图片拦截、非法链接拦截 → 新增 → 行内排序 5→2 → 显隐切换 → 编辑 → 删除 | 每步符合预期 | ✅ |
| 测试数据清理（新闻/评论/点赞/轮播/2 个测试用户） | 全部为 0 | ✅ |
| 临时会话夹具 / 测试服务器 | 已删除 / 已停止 | ✅ |

测试中发现并修复一个真实缺陷：删除新闻时误用 `news_comment_reactions.news_id`（该列不存在，实际是 `comment_id` 关联），导致 500；修正为按评论子查询删除后通过。该缺陷由冒烟测试直接暴露。

## 六、配置与回滚

本次**没有新增环境变量或配置项**。回滚命令：

```bash
git -C D:/xiaoke1 revert c395b1c
```

纯新增提交，回滚只删除 `plugins/news/` 与 `plugins/banner/` 两个目录，不影响内核与既有插件；两个插件互不依赖，也可单独停用。

## 七、已知限制与下一步

- 图片（新闻封面、轮播图）只存 URL，未接文件上传；旧版的 `uploadFile()` 等统一上传服务迁移后再接入。
- 新闻评论的发布、点赞/送花、评论开关（`system_settings.news_comments_enabled`）未迁——学生端评论当前只读。
- 新闻封面文件的物理删除未做（旧版会 `unlink` 上传文件）；改用统一上传服务后一并处理。
- 轮播的小程序端数据接口（`mp_banner` 类）未迁，属 P6 `/api/mp/*` 统一接口范畴。
- P5 其余模块（预约、积分商城、佣金）留待下一批插件。
