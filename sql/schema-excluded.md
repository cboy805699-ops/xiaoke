# 新库剔除的遗留表

从旧库 100 张表中保留 70 张，剔除以下表（历史数据同样不导入）：

| 表名 | 剔除原因 |
|---|---|
| `company_introductions` | 旧官网模板残留 |
| `company_profiles` | 旧官网模板残留 |
| `construction_projects` | 旧工程模板残留 |
| `construction_workorders` | 旧工程模板残留 |
| `contacts` | 旧官网模板残留 |
| `help_docs` | 旧官网模板残留 |
| `honors` | 旧官网模板残留 |
| `languages` | 旧官网模板残留 |
| `logistics` | 旧物流模板残留 |
| `material_purchase_items` | 旧采购模板残留 |
| `material_purchases` | 旧采购模板残留 |
| `member_types` | 旧会员模板残留 |
| `member_wallets` | 旧会员模板残留 |
| `members` | 旧会员模板残留（代码中零引用） |
| `navigations` | 旧官网模板残留 |
| `order_contracts` | 旧合同模板残留 |
| `pages` | 旧页面模板残留（代码中零引用） |
| `product_categories` | 旧官网模板残留 |
| `products` | 旧官网模板残留（与点券商品 point_products 无关） |
| `projects` | 旧官网模板残留 |
| `recruitments` | 旧招聘模板残留 |
| `service_fees` | 旧财务模板残留 |
| `social_icons` | 旧官网模板残留 |
| `technologies` | 旧官网模板残留 |
| `templates` | 旧模板残留 |
| `user_accounts` | 旧账户模板残留 |
| `user_socials` | 旧社交绑定模板残留（代码中零引用） |
| `waybill_tracks` | 旧物流模板残留 |
| `waybills` | 旧物流模板残留 |
| `websites` | 旧官网模板残留 |

判定标准：`install_saas.php` 的必需租户表清单 + 平台/SaaS/小程序表；
其余在 PHP 业务代码中零引用的表一律不进新库。如后续确认某表需要恢复，
从旧 dump 提取其 CREATE TABLE 语句单独补建即可。
