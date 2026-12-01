# 变更日志（CHANGELOG）

> 汇总 v2 重构各阶段的变更要点；单次变更的详细说明（改动清单 / 业务规则 / 验证记录 / 回滚方式）见对应 `docs/CHANGES-Px.md`。
> 提交均在 `D:/xiaoke1` 独立 git 仓库；旧项目 `D:/xiaoke` 自 P0 基线后零改动。

## P1.5 — 迁移独立项目 + 干净库 + 团队文档（`b2d7016` / `20b3bae`）

- 框架内核、插件样板、重构文档迁至 `D:/xiaoke1`，独立 git 仓库
- 数据库连接改为依赖旧项目 `modules/config.php` + `db.php`（`XIAOKE_LEGACY_ROOT` 可覆盖）
- `sql/schema-clean.sql`：70 张业务表、零历史数据，剔除 30 张遗留表（原因见 `sql/schema-excluded.md`）
- 新增 README 上手指南与《插件开发手册》

## P2 — 鉴权与租户逻辑迁移（`3b24bfe`，详档 `CHANGES-P2.md`）

- `src/Auth/`：Session 与旧系统共用（登录状态互通）；三类身份守卫（机构用户 / 推广人 / 平台超管），登录兼容旧 MD5 自动升级哈希
- `src/Tenant/`：TenantResolver（域名/URL/session 解析、状态校验）、FeatureGate（套餐功能开关，角色默认子集）
- 新增环境变量 `XIAOKE_LEGACY_BASE`（新旧独立部署时的登录跳转）

## P3 — 学员管理 + 课程管理插件（`9ed993f`，详档 `CHANGES-P3.md`）

- 首批真实业务插件，验证插件化路径；学员软删除、课程有关联时下架不删
- 修复干净库脚本：补齐旧 dump 中独立 `ALTER TABLE` 里的主键 / 唯一键 / 索引 / 自增，70 表全部有主键
- CLI 新增 `php v2.php routes`

## 决策记录 — 登录界面（`fcbecaa`）

- 将来重写登录界面时**去掉微信登录**（含管理端相关功能），微信支付保留；执行时机为做 `auth` 插件时

## P4 — 签到 + 作业 + 字帖插件（`c0f3a91`，详档 `CHANGES-P4.md`）

- 三教务端+学生端双视角插件（32 条路由）：打卡任务/点评/同日去重；作业按已购课程每日提交、点评事务写积分；字帖字库去重、启停
- 点评积分用 `Db::transaction` 保证点评 / 积分 / 状态三表一致

## 干净库验证 — 外键顺序修复（`df1086c`，详档 `SCHEMA-VERIFY.md`）

- 真实空库导入发现 ERROR 1822：外键语句排在被引用表建主键之前；修复生成脚本，外键统一放最后
- 验证结果：202 条语句全成功，70 表 / 70 主键 / 2 外键 / 0 历史数据；自增、必填、外键拒绝、级联删除实测通过

## P5 — 新闻 + 轮播插件（`c395b1c`，详档 `CHANGES-P5.md`）

- 新闻：教务发布/置顶 + 学生浏览（浏览量+1、评论只读）；删除事务级联清理评论与点赞
- 轮播：排序 / 显隐管理；链接仅允许 http(s) 或站内路径
- 两插件为全套餐基础功能，与旧版一致**不挂 FeatureGate**（features 表无对应功能码）
- 冒烟测试暴露并修复：`news_comment_reactions` 无 `news_id` 列（`comment_id` 关联）导致删除 500

## 当前状态

- 插件：demo / student / course / checkin / homework / copybook / news / banner，路由 66 条
- 待办：P6 预约 + 积分商城（进行中）→ 小程序统一 `/api/mp/*` → SaaS 官网/套餐/平台后台迁移
- 登录界面：未重写（未登录仍跳旧站登录页）；微信登录去除约定见上
