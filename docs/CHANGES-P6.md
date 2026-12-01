# CHANGES-P6：预约试听 + 积分商城插件

> 提交：`8ee4fe8`（P6: 预约试听 + 积分商城插件（含冒烟测试夹具））
> 前置阶段：P0~P5（见 `CHANGELOG.md` 索引）

## 一、基本信息

| 项目 | 内容 |
| --- | --- |
| 阶段 | P6（预约 + 积分商城，两模块同批交付） |
| 范围 | 仅新增 `plugins/booking`、`plugins/points`、`tools/p6_fixture.php`，未改动框架与旧项目 |
| 规模 | 18 个文件，+1309 行 |
| 框架依赖 | Router 插件路由、Auth 守卫、TenantResolver 租户隔离、FeatureGate 套餐开关（均为 P2 既有能力，本阶段零框架改动） |

## 二、改动原因

P6 在重构计划中对应旧系统的两块业务：

1. **预约试听**：机构在官网/落地页收集试听线索（动态表单），教务端跟进（联系、标记成交/失效）。
2. **积分商城**：学员通过作业/打卡等获得积分，用积分兑换实物商品；教务端核销发货，支持退回。

旧系统这两块代码散落在 `index.php` 巨型入口与多个 action 中，本次按 P3~P5 同样的插件方式重写：独立可启停、路由挂守卫、数据带 `tenant_id` 隔离，业务规则逐条对照旧代码迁移。

## 三、文件清单

### plugins/booking（预约试听）
| 文件 | 说明 |
| --- | --- |
| `plugin.json` | 清单：name=booking，feature=booking.system，菜单含"预约记录/表单字段" |
| `BookingPlugin.php` | 管理端路由挂 `Auth::requireRole(3)` + `FeatureGate('booking.system')`；提交页无中间件（公开） |
| `controllers/BookingController.php` | 字段 CRUD、记录列表/状态/删除、公开提交 |
| `views/fields.php` `field_form.php` `records.php` `submit.php` `success.php` | 五个页面 |

### plugins/points（积分商城）
| 文件 | 说明 |
| --- | --- |
| `plugin.json` | 清单：name=points，feature=points.shop，菜单含"商品管理/积分管理" |
| `PointsPlugin.php` | 教务端路由挂 requireRole(3)+FeatureGate；学生端（shop/mine/exchange）挂 requireUser+FeatureGate |
| `controllers/PointsController.php` | 积分列表/明细/操作分发、商品 CRUD+上下架、商城/兑换/我的积分 |
| `views/list.php` `manage.php` `products.php` `product_form.php` `shop.php` `mine.php` | 六个页面 |

### tools/p6_fixture.php（测试夹具，长期保留）
生成测试用户（p6admin 教务 / p6stu 学生）、booking 测试字段、两个积分商品、学生初始积分，并输出两个会话 Cookie 供 curl 冒烟。会话名自动读取旧项目 `.env` 的 `SESSION_NAME`。

## 四、行为说明（与旧版逐条对照）

### 预约 booking
- **表单字段**：类型白名单 `text/number/textarea/select/radio/checkbox/date/file`；select/radio/checkbox 必须填 options，其余类型 options 置 NULL；字段名限 `/^[a-zA-Z_][a-zA-Z0-9_]*$/`。列表页即编辑入口，与旧版一致。
- **公开提交页**：无需登录，仅校验必填（与旧版一致）；checkbox 多选按**中文逗号（，）**拼接存文本；`form_data` 以 `json_encode(..., JSON_UNESCAPED_UNICODE)` 存 JSON；新记录 `status=1（待处理）、is_viewed=0`。
- **记录跟进**：列表打开即把本租户 `is_viewed=0` 全部置 1（旧版同款"打开即已读"）；状态更新参数为 `new_status`+`remark`，状态枚举 `1待处理/2已联系/3已成交/4已失效`。
- **守卫**：字段与记录管理仅教务（role=3）且机构开通 `booking.system`；提交页对所有人开放。

### 积分商城 points
- **余额口径**：`SUM(student_points.points)`，无独立余额列（与旧版一致）。
- **手动调整**：加分直接写正流水；扣分校验余额，不足返回友好失败页（HTTP 200 + 返回链接，不抛 500）。
- **兑换**（学生自主与教务代兑换共用 `doExchange`，事务内）：
  1. 商品存在且上架（代兑换允许下架商品，与旧版一致）；
  2. 库存 > 0，余额足够；
  3. `UPDATE ... SET stock = stock - 1 WHERE id = ? AND stock > 0` 原子扣减，`affected === 1` 防并发超卖；
  4. 写负流水 `type=exchange, reference_id=商品id, description='兑换商品：X', exchange_status=0`；
  5. 学生自主兑换时给本租户全部在职教务发站内信（`msg_type=8`，与旧版 `MSG_TYPE_EXCHANGE` 一致）。
- **核销**：`exchange_status 0→1`，并给学生发"兑换已核销"通知。
- **退回**：写等额正流水（type=manual）补回积分、原负流水置 `exchange_status=2`、按描述正则 `/兑换商品：(.+)/` 提取商品名恢复库存 +1（与旧版同款约定，因此商品改名会导致退回时库存挂错商品——见"限制"）。
- **商品管理**：名称必填、所需积分 > 0、库存 ≥ 0；上下架 toggle；删除直接物理删。下架商品学生端不可见。
- **学生端**：商城只列上架商品并标注"积分不足/暂无库存"；我的积分含分类型汇总与近 100 条流水（兑换流水标注 待核销/已核销/已退回）。

## 五、兼容性

- **数据库**：零表结构变更。复用既有 `booking_form_fields / booking_records / point_products / student_points / messages / users`，`v2.php install` 对 booking/points 均为 no-op（建表由 `sql/schema-clean.sql` 承担）。
- **旧系统**：未改任何旧文件；新页面通过 `/v2.php?_r=...` 访问，登录态与旧系统共用同一 session（会话名/保存路径一致）。
- **套餐开关**：`booking.system`、`points.shop` 在 `features` 表中已存在（=1）。机构未开通时对应菜单与路由自动关闭（feature 字段为声明，开关由 FeatureGate 消费）。
- **站内信**：`msg_type=8` 沿用旧版枚举，旧消息中心可直接显示新通知。

## 六、验证记录（HTTP 冒烟，2026-12-01，测试服务器 127.0.0.1:8908）

| # | 用例 | 结果 |
| --- | --- | --- |
| 1 | 未登录访问 `/points` → 302 跳登录 | ✅ |
| 2 | 学生（role=1）访问教务路由 → 403 无权访问 | ✅ |
| 3 | 教务访问积分列表/明细/商品管理/新增编辑页 → 200 | ✅ |
| 4 | 学生访问商城/我的积分 → 200 | ✅ |
| 5 | 兑换 900 分商品（余额 500）→ 失败页"积分不足，当前 500 分，需要 900 分" | ✅ |
| 6 | 兑换 100 分商品 → 库存 3→2、负流水 -100（status=0）、教务收到 msg_type=8 通知、余额 500→400 | ✅ |
| 7 | 教务核销 → status=1、学生收到"兑换已核销"通知 | ✅ |
| 8 | 教务退回 → 补正流水 +100、原流水 status=2、库存恢复 +1、余额还原 | ✅ |
| 9 | 手动 +50/-30、超扣 99999 → 失败页"当前积分只有 450 分" | ✅ |
| 10 | 教务代兑换（不足/成功）→ 失败页/负流水，最终余额 320 与手工核算一致 | ✅ |
| 11 | 商品新增/校验失败（名称空、积分 0 双提示）/编辑/下架/删除，下架后学生端不可见 | ✅ |
| 12 | 预约公开提交（checkbox 多选）→ form_data JSON 正确、多选存"百度，抖音"、status=1、is_viewed=0 | ✅ |
| 13 | 教务打开记录列表 → is_viewed 0→1；更新状态/备注（new_status 参数）→ 生效 | ✅ |
| 14 | 预约字段新增（select）/编辑页/删除 → 列表页 `/booking` 正常 | ✅ |
| 15 | 租户隔离：tenant=u15333300772 视角看不到 demo 租户学员 | ✅ |
| 16 | 会话租户不匹配保护：换 tenant 参数访问 → 会话被清除并跳登录（预期安全行为） | ✅ |

**冒烟过程中的踩坑（已固化到夹具注释，供后续阶段复用）**
1. CLI 夹具必须设 `session_save_path('D:/xiaoke/data/sessions')`（P5 已知坑，复现确认）。
2. 会话名以旧项目 `.env` 的 `SESSION_NAME` 为准（开发环境 `school_system_dev6`），硬编码 `school_system_session` 会导致 Web 端读不到会话、全部 302。
3. session 操作前有任何输出（哪怕一行 echo）会使后续 `session_id()` 静默失效——夹具全程用 `ob_start()` 缓冲。
4. `booking_records` 表无 name/phone 独立列，全部在 `form_data` JSON 中（与旧版一致）。
5. 预约状态更新参数是 `new_status`（不是 `status`）；booking 字段删除、商品上下架/删除是 GET 路由（与旧版交互一致）。
6. 发现并修复：`PointsController` 缺 `use App\Auth\Auth;`，学生端三方法运行时会类名解析失败——提交前已修正。

## 七、回滚

```bash
git revert 8ee4fe8   # 或 git reset --hard e0dc553
php v2.php install   # 重载插件（no-op，幂等）
```
- 无表结构变更，无数据迁移，回滚零数据风险。
- 回滚后旧系统两条业务不受影响（本阶段未改旧代码）。

## 八、限制与已知问题

1. **退回按商品名恢复库存**：沿用旧版"描述正则提取商品名"的约定，商品改名后退回会把库存加到新名商品上。后续如做"退回"，建议改为按 `reference_id` 定位商品（表结构已支持，本次未动以保持与旧版行为一致）。
2. **测试数据未清理**：冒烟产生的测试数据（用户 p6admin/p6stu、P6 商品与积分流水、本次站内信、booking 测试记录 id=8、测试会话文件）仍在库中，待统一清理归零。
3. **待核销提醒依赖学生兑换**：教务代兑换不产生教务通知（与旧版一致，教务本人操作无需通知）。
4. **商品图片**：`image_path` 为手填路径，未做上传组件（与旧版一致）。
5. **分页**：积分列表 15 条/页；流水与记录列表固定最近 100 条（与旧版一致）。

## 九、生产部署清单（2026-12-01 已确认：库层面无需迁移）

P6 冒烟测试一直直接跑在生产库 `school_hdbjwl_cn` 上（新旧系统共用同一数据库），因此**数据库零动作**：无新表、无结构变更、无初始数据（商品/字段由机构在界面自行创建）。上线只需：

1. 同步代码到服务器（含 `plugins/booking/`、`plugins/points/`、`tools/p6_fixture.php`）；
2. `features` 表确认 `booking.system`、`points.shop` 为 1（旧库已存在，通常无需操作）；
3. nginx rewrite 规则沿用 P0 已有配置（`/v2.php?_r=` 兼容模式无需 rewrite）；
4. 验证两插件菜单在教务端出现、公开提交页可匿名访问。

