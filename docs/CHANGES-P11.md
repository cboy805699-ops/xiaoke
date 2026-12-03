# CHANGES-P11 — 遗留域收口总览

## 一、背景

P11 承接 P10（学生门户 + H5/小程序切流收口），目标是把旧站 tenant 业务页面全部迁入新框架，旧站仅保留 mp_* 兼容接口与安全兜底。本总览汇总六批进度、决策落地与下线清单（详细逐批文档见 `CHANGES-P11a.md` ~ `CHANGES-P11f.md`，开工前 diff 见 `DIFF-P11b/c/e/f.md`）。

## 二、批次进度

| 批 | 范围 | 状态 | 详档 | 测试 |
| --- | --- | --- | --- | --- |
| P11a | 支付域：PaymentService/WechatPay/Alipay + checkout + 双回调 + 平台剩余 5 页 + expiry_notify | ✅ | `CHANGES-P11a.md` | 14 |
| P11b | 学员管理扩展 B 域 14 action + StudentHourService | ✅ | `CHANGES-P11b.md` | 15 |
| P11c | 课程课时 C 域 7 action + CourseRecordService + 双路由 | ✅ | `CHANGES-P11c.md` | 22 |
| P11d | 签到核销 + 作业教务 D+E 域 9 action（PLAN 12 含勘误）+ mc 插件 | ✅ | `CHANGES-P11d.md` | 14 |
| P11e | 内容运营 F 域 8 action（`home_design` 未注册、`banner_list`/`copybook_edit` 已覆盖；diff 已出） | ⬜ 未开工（diff ✅ `DIFF-P11e.md`） | — | — |
| P11f | 系统设置与收尾 G 域 14 action + 统一上传端点 + admin 布局翻新 + ACTION_MAP 清理 | ✅ | `CHANGES-P11f.md` | 20 |

**当前测试基线**：119 用例全过（payment 14 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11f 20 / r_tenant 8 / p11d 14）；路由 279 条（P10 末 163 → P11a 后 201 → P11b 224 → P11c 239 → P11f 263 → P11d 279）。D1 支付回调地址切换待 P11a 验收后对账单独执行。

## 三、决策落地汇总

| 决策 | 批次 | 结论 |
| --- | --- | --- |
| D1 支付切流 | P11a | 代码双端并存，回调地址切换待验收后单独操作（对账优先） |
| D2 admin 布局 | P11b→P11f | P11b 建骨架、P11b/c 新页接入；P11f 新建 portal 统一骨架，旧页兼容别名 + 23 页导航注入 |
| D3 守卫基线 | 全批 | `Auth::requireRole` + FeatureGate（按旧功能码） |
| D4 批次顺序 | 全批 | 支付先行 → 域推进 → 收尾；用户点名调整 P11e/P11f 的 diff 顺序，代码未动 |
| C1–C8 | P11c | 学生视角双路由、事务外校验、LIKE 占用口径等逐条落地 |
| F1–F6 | P11e diff | F2 已拍板改为「两批都补」：P11e 补 news/banner/video 自带上传，P11f 补统一上传端点 |
| G1–G7 | P11f | 实迁 14 + 不迁 1；功能码按旧码挂 Gate；布局翻新 + ACTION_MAP 清理 + 下线清单固化 |
| D1–D7 | P11d | 纳入对账页、schema 增量加 mc 三表、保持 status=0、补多图补卡、homework_grade 只登记入口、mc 前端逐字移植、mc 仅角色守卫无功能码 |

## 四、旧站 tenant 业务链下线清单（G7 固化）

**原则**：只固化清单，不删除任何旧站文件；双端并存期旧 action 始终可用；待 P11d/P11e 完成 + 真机验收后再归档。

### 已具备新框架替代、可优先下线观察的 tenant action

- 支付域（P11a）：`saas_checkout`、`saas_pay_notify_wechat`、`saas_pay_notify_alipay`（**回调地址切换前不得下线**，见 D1）。
- 学员管理（P11b）：`student_detail` / `wx_bind` / `wx_guests` / `student_trash` / `student_restore` / `student_destroy` / `student_select_course` / `student_edit_schedule` / `student_set_validity` / `student_send_reminder` / `student_gift_hours` / `student_refund` / `assign_teachers` / `student_course_time`。
- 课程课时（P11c）：`course_record` / `course_record_add` / `course_recharge` / `renewal_package_edit` / `renewal_package_delete` / `class_time_list` / `hour_backup`。
- 系统设置（P11f）：`system_settings` / `tenant_qr` / `menu_list` / `teacher_list` / `teacher_edit` / `income_stats` / `subscribe_manage` / `subscribe_manage_batch_ajax` / `kindeditor_upload` / `upload_file` / `upload_ticket` / `campus_list` / `campus_edit` / `campus_switch`。
- 学生门户（P10 全程）：ACTION_MAP 已登记的 71 项（含 P11f 补登的 35 项），门户底栏/宫格/消息均已走新路由。

### 必须保留（暂不下线）

- `index.php` 的 `mp_record_upload` / `mp_copybook_upload` / `mp_subscribe_report` / `mp_record_ticket` / `mp_copybook_ticket` / `mp_subscribe_ticket` / `mp_filesave_ticket`（历史小程序版本兼容，票据互通零成本）。
- 平台超管全部 action（platform 层独立）。
- 支付回调双端并存（D1）。
- `ACTION_MAP` 未登记项经 `TenantResolver::legacyUrl()` 回落旧站的通道（P11e 未开工的入口：`poster_bg_list` / `poster_bg_edit` / `campus_poster` / `news_comment_ajax` / `public_video_list` / `public_video_edit` / `notice_list` / `page_content_manage`）。
- `upload_settings`（tenant）告知页（无真实配置，平台侧已替代；可随平台后台一起归档）。

### 下线操作前置条件

1. P11e 完成并登记 ACTION_MAP（P11d 十项入口已切新路由）；
2. 小程序发版真机检查 7 项通过；
3. D1 支付回调地址切换并完成对账；
4. 观察期无旧站租户页面流量（按租户 slug 维度统计）。

## 五、遗留影响

- **旧函数只读复用**：`uploadFile` / `buildQiniuUploadToken` / `getUploadSettings` / `decryptString` / `SubscribeService` / `CampusService` / `PlanLimits` / `syncClassTimesMaxStudentsFromCampus` 仍由旧站 `modules/functions.php` 提供（`MpPlugin::bootLegacyServices()` 加载）。旧站彻底归档前需先迁出这些函数，或固化一份只读副本到新框架。
- **F2 跨批衔接**：P11e 的 news/banner/video 上传本批已具备统一端点可复用；P11e 开工时自带 multipart 端点与统一端点的选择需在 CHANGES-P11e 记录。
- **布局渐进统一**：23 页保留原内联样式（仅统一导航），后续可收敛到骨架 CSS。
- **功能码权限**：`stats.income` 等旧功能码 demo 基础版未开通时返回「功能未开通」（与旧站等价）；如需展示统计页需调整套餐功能码配置。
- **数据**：全程无 schema 变更；测试数据 pt_ 前缀自清 + 设置值快照恢复。

## 六、回滚与后续

- 每批独立提交、独立可回退；P11f 建议按「业务迁移 / 收尾」两提交回退；旧站 action 双端并存，回退不中断业务。
- 后续：P11e（先精确 diff 已出）→ 下线清单按第四节前置条件执行；D1 支付回调切换单独操作。
