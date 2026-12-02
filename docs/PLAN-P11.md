# PLAN-P11 — 支付域收口与教务后台迁移（批次规划）

> 状态：**规划稿，未动任何代码**。待决策点确认后按批实施。
> 承接：P10 六批已完成（学生门户 + H5/小程序切流收口，`CHANGES-P10.md` / `CHANGES-P10f.md`）。

## 一、背景与目标

P10 后学生侧流量已全量走新框架（小程序侧随发版）。旧站剩余两类未迁移域：

1. **支付域**（platform 层，P8 明确留旧站）：官网下单支付与微信/支付宝异步回调 —— 涉及资金，单独先行；
2. **教务后台**（tenant 层）：旧站 142 个 tenant action 中，学生侧 36 项已入 ACTION_MAP、referral/推广员域已随 P6 整体迁移，剩余教务管理页面约 **55–65 个 action**。

目标：新框架成为唯一业务入口；旧站 tenant/platform 业务页面全部下线引流，仅保留 mp_* 兼容接口（见 P10f 下线清单）与安全兜底。

## 二、现状盘点

### 2.1 已覆盖域（不重复迁移）

| 域 | 批次 | 新框架现状 |
| --- | --- | --- |
| referral 佣金/推广员门户 | P6 | `/referral/*` 23 条路由（含 promoter/* 5 条） |
| 学员基础 CRUD / 课程 CRUD / 课时选择修改 | P3/P10b | `/student/{create,edit,delete}`、`/course/*`、`/course/time/*` |
| 签到核心 / 字帖核心 / 作业点评 / banner / news / booking / points | P4–P6 | 各插件已有主链路由；作业对话/修改 P10e 已补 |
| 学生门户 28 入口 | P10a–f | ACTION_MAP 36 项 + 门户路由 |
| platform 超管：租户/订单/套餐/功能/用户组/公告 + 官网 6 页 | P8 | `/platform/*` 25 条路由（`platform_orders` 已迁） |

### 2.2 遗留域（本轮 P11 范围，规模为对照 142 action 的估算）

| 域 | 约 action 数 | 代表页面（旧站） |
| --- | --- | --- |
| A 支付域 | 3 页 + 3 超管页 + 1 cron | `saas_checkout`、`saas_pay_notify_wechat/alipay`、platform `settings/ops/cloud_migrate/poster_presets/upload_settings`、`expiry_notify` |
| B 学员管理扩展 | ~15 | student_detail / wx_bind / wx_guests / trash·restore·destroy / select_course / edit_schedule / set_validity / send_reminder / gift_hours / refund / assign_teachers / student_course_time |
| C 课程与课时 | ~8 | course_record(+add) / course_recharge / renewal_package_edit·delete / class_time_list / hour_backup |
| D 签到与人工核销 | ~10 | checkin_student_records / checkin_task_student / checkin_record / mc_list·edit·view·ajax |
| E 作业教务 | ~2 | homework_grade / homework_manage |
| F 内容运营 | ~13 | poster_bg×2 / campus_poster / news_edit·comment_ajax / public_video_list·edit / notice_list / page_content_manage / home_design（banner、copybook_edit 疑似已被 P4/P5 插件覆盖，开工时精确 diff） |
| G 系统与杂项 | ~15 | system_settings / tenant_qr / menu_list / teacher_list·edit / income_stats / subscribe_manage×2 / upload_settings / kindeditor_upload / upload_file / upload_ticket / campus_list·edit·switch |

> 精确口径：每批开工时以「旧 action 清单 × 新框架 `php v2.php routes`」做逐项 diff，产出该批 CHANGES 的迁移对照表；本表只定批次边界与规模量级。

### 2.3 支付域依赖（单独盘点结论）

- 服务层：`modules/payment/{PaymentService,WechatPay,Alipay}.php` —— 下单、验签、回调处理，只读引入或等价重写；
- 回调 URL 配置在微信/支付宝商户后台（指向旧站 `index.php?app=platform&action=saas_pay_notify_*`），切流必然涉及商户后台改配置或双端并存；
- 表：platform 订单/支付流水表（schema-clean.sql 已含）；回调幂等（订单状态机 + 唯一约束）为测试重点。

## 三、工作项（分批）

| 批 | 内容 | 说明 |
| --- | --- | --- |
| **P11a 支付域收口** | PaymentService/WechatPay/Alipay 迁移 + `saas_checkout`（官网下单）+ 双异步回调 + platform 剩余 5 页 + `expiry_notify` cron 脚本化 | 规模最小、资金风险最高，独立一批先行；回调验签/幂等/重复通知必须自动化用例覆盖；切换窗口期双端并存（见 D1） |
| **P11b 学员管理扩展** | B 域 15 action：详情/微信绑定/回收站三件套/选课/排课调整/有效期/提醒/赠课时/退费/分配教师 | 最大域；复用 student 插件，补齐 FeatureGate `student.manage` 下的子页 |
| **P11c 课程与课时** | C 域 8 action：课时记录/充值/续费套餐/班级课时列表/课时备份 | 与 course 插件同域收敛；充值涉流水写操作需事务 + 回归 |
| **P11d 签到与人工核销** | D+E 域 12 action：签到学生记录/任务学生视图/核销记录 + mc 四页 + homework_grade/manage | checkin 插件补齐对账侧；mc 域含 ajax 端点 |
| **P11e 内容运营** | F 域 ~13 action | 先做精确 diff（部分或已被 banner/news/copybook 插件覆盖）；含 campus_poster/home_design 富交互页 |
| **P11f 系统设置与收尾** | G 域 ~15 action + 统一 admin 布局落地 + ACTION_MAP 全面清理 + 旧站 tenant 业务链下线清单固化 + 全量回归 | 收口批，产出 `CHANGES-P11.md` 总览 |

每批交付物沿用 P10 惯例：代码 + 七章 CHANGES + README/CHANGELOG/REFACTOR-PLAN 同步 + 回归脚本 + git 提交 + 停测试服务器。

## 四、关键决策点（待确认）

| # | 决策 | 建议 |
| --- | --- | --- |
| D1 | 支付回调切流方式：**a)** 商户后台 notify_url 一次性改指新框架（切换瞬间生效，旧站保留兜底）；**b)** 新旧回调并存观察期后切换 | 建议 **b**：先迁代码并双端回归，回调地址切换放在 P11a 验收后单独操作（资金安全优先，切换前对账脚本比对两端流水） |
| D2 | 教务后台统一布局：现教务页为 P3 早期简版（内联样式），P11 是否新建 admin 布局骨架（复刻旧 `admin_header` 导航/权限菜单），全部教务页统一接入 | 建议新建 `plugins/portal/views/_admin_layout.php`（或独立 admin 布局插件），P11b 起所有教务页统一接入；P11f 收尾时回头统一 P3–P6 旧简版页 |
| D3 | 教务端守卫基线：沿用 `Auth::requireRole(2,3)` + FeatureGate（如 `student.manage`），各域功能码按旧 `functions.php` 权限点补齐 ACTION_FEATURES | 建议 ✅ 与现有 student 插件一致 |
| D4 | 批次顺序：P11a（支付）先行 → B/C/D/E/F 按域推进 → P11f 收尾；每批独立可回退 | 建议 ✅；若需尽早收缩旧站面，可与小程序发版节奏对调（教务域不受小程序影响） |

## 五、风险与回退

| 风险 | 缓解 | 回退 |
| --- | --- | --- |
| 支付回调漏单/重复入账 | 验签 + 订单状态机幂等 + 自动化用例；切换前对账脚本；双端并存期旧回调不删 | 商户后台改回旧 notify_url（分钟级） |
| 教务域写操作多（退费/赠课时/核销） | 每批写操作回归 + 测试数据自造自清（沿用 P10x 惯例） | revert 当批提交 |
| F 域与既有插件重叠导致重复建设 | P11e 开工先做精确 diff，重叠项只补缺口 | 无需回退 |
| 布局统一引发 P3–P6 旧页风格割裂 | D2 决策明确：新页新布局，旧简版页 P11f 统一翻新 | 分批独立，不阻塞 |

## 六、实施顺序

1. **P11a 支付域**：服务层迁移 → checkout + 回调 → 自动化用例（验签/幂等）→ 双端并存回归 → 提交（回调地址切换待验收后单独执行）；
2. **P11b–P11e** 按域逐批：开工先 diff 精确清单 → 实现 + 布局接入 → 回归 → 提交；
3. **P11f**：系统杂项 + admin 布局翻新旧页 + ACTION_MAP 清理 + 下线清单 + 全量回归 + P11 总览收口。
