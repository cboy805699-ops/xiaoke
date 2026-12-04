# 干净库脚本导入验证记录

| 项目 | 内容 |
|---|---|
| 验证日期 | 2026-12-01 |
| 验证对象 | `sql/schema-clean.sql`（70 张业务表，零历史数据） |
| 验证环境 | 本机 MySQL 8.0.12，独立临时库 `xiaoke_schema_verify` |
| 结果 | ✅ 通过（修复一处脚本缺陷后） |
| 线上影响 | **零**：使用独立临时库，验证后已删除；线上库 `school_hdbjwl_cn` 未做任何改动 |

---

## 一、为什么要做这次验证

P3、P4 的变更说明里都标注了"干净库脚本未在真实空库导入验证"——因为业务账号 `school_hdbjwl_cn` 没有 `CREATE DATABASE` 权限。这次用本机 MySQL 的 root 账号建了一个**独立临时库**完成真实导入，补上这个验证项。

## 二、发现并修复的问题

首次导入报错：

```
ERROR 1822 (HY000) at line 961: Failed to add the foreign key constraint.
Missing index for constraint 'consumption_records_ibfk_1' in the referenced table 'users'
```

**根因**：生成脚本 `tools/build_clean_schema.py` 按表名字母序输出 `ALTER TABLE`。外键 `consumption_records.user_id → users.id` 排在第 961 行，而 `users` 表的主键 `ALTER TABLE` 排在第 1370 行。MySQL 要求外键引用的列必须先有索引，所以外键先建时找不到 `users.id` 的索引。

**修复**：生成脚本时把含 `FOREIGN KEY` 的 ALTER 语句单独收集，统一放在所有普通 ALTER（主键/索引/自增）之后输出，并加注释说明顺序要求。重新生成后外键语句移到文件末尾（第 1409 行之后）。

这个缺陷只有真实导入才能发现——之前的静态核对只检查"语句是否存在"，无法发现"语句顺序错误"。

## 三、验证方法

1. 用 root 建独立临时库 `xiaoke_schema_verify`（utf8mb4 / unicode_ci）；
2. 逐条执行 `sql/schema-clean.sql` 的 202 条语句（跳过注释行，按分号切分），记录任何失败；
3. 查询 `information_schema` 核对表数、主键、自增列、索引、外键、是否有历史数据；
4. 在临时库里实际插入/删除数据，验证自增主键和外键级联是否真正生效；
5. 删除临时库与验证脚本。

业务账号没有建库权限，因此只用它确认了权限边界；真正导入使用本机 root，全程不碰线上库。

## 四、验证结果

| 检查项 | 结果 |
|---|---|
| 语句执行 | 202 条全部成功，失败 0 |
| 表总数 | 70（与干净库设计一致） |
| 有主键的表 | 70（全部） |
| 自增列 | 65 |
| 索引总数 | 253 |
| 外键 | 2（`consumption_records`、`recharge_records` → `users`） |
| 非空表（历史数据） | 0 |
| 自增主键实测 | 连续插入两条用户，id = 1、2 ✅ |
| 必填字段约束实测 | 缺少 `real_name` 插入被拒 ✅ |
| 外键约束实测 | 插入不存在的 `user_id=9999` 被拒 ✅ |
| 级联删除实测 | 删除用户后关联消费记录自动删除 ✅ |
| 临时库清理 | 已删除 ✅ |

## 五、结论与后续

`sql/schema-clean.sql` 现在可以在空库上完整导入，主键/索引/自增/外键齐全，且不含任何历史数据。运维按 README 的建库步骤执行即可。

注意：干净库只有表结构，没有种子数据（`features`、`plans`、`system_settings` 等基础数据需从旧库单独迁移或按业务初始化）；插件的 `install()` 在干净库上无需再建表。

相关文件：
- `tools/build_clean_schema.py`：已修复外键顺序
- `sql/schema-clean.sql`：已重新生成
- `docs/CHANGES-P3.md`、`docs/CHANGES-P4.md`：验证状态已更新
