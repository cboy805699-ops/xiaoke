# QA-R1 — 新旧功能对比验证报告（销课云 v2 重构）

> 维护人：qa。按批次追加；每批含「全量回归 + 新旧功能对比结论表 + 数据清理核对」。

## 基线（2026-12-07，ui-dev 交付前对照组）

### 环境

- 服务器：`php8.2.9nts -S 127.0.0.1:8910 -t D:/xiaoke1`（8910 另有 09:52 启动的同站点常驻实例，代码实时读取不受影响；本机实例待命）。
- `OPENSSL_CONF=D:/phpstudy_pro/Extensions/php/php8.2.9nts/extras/ssl/openssl.cnf`（payment 套件必需，已按脚本头注释 export）。
- 数据库与生产同源（school_hdbjwl_cn）。

### 全量回归结果（10 套件 / 162 用例）

| 套件 | 用例 | 结果 | exit |
| --- | --- | --- | --- |
| payment | 16 | 全过 | 0 |
| referral | 18 | 全过 | 0 |
| p11a_admin | 8 | 全过 | 0 |
| p11b_student | 15 | 全过 | 0 |
| p11c_course | 22 | 全过 | 0 |
| p11d_checkin | 14 | 全过 | 0 |
| p11e_content | 19 | 全过 | 0 |
| p11f_system | 20 | 全过 | 0 |
| r_tenant | 8 | 全过 | 0 |
| ui_sample | 22 | 全过 | 0 |

**结论：162/162 全绿，无 FAIL、无 [skip]，与 docs/CHANGES-P11.md 记载基线一致。**

### 观察到的偶发现象（已排查，不判失败）

首轮全量跑完后连续两次复跑 ui_sample 在「推广管理端：提现审核与推广人管理保留操作入口」报「提现审核应保留『返回』」失败，随后排查：

- 该文案在 `plugins/referral/views/withdraw_review.php:14` 为无条件渲染，且输出位置在含「待审核/待打款/已处理」的 tabs（第 22 行）之前，正常响应不可能「tabs 命中而『返回』缺失」；
- 专用探针（自建 pt_ 管理员，用后即删）单独请求该页 200 正常；带响应落盘的套件副本连跑 10 次、原套件又连跑 6 次，共 16 连绿，10 份落盘响应逐字节一致（2733B，均含全部四个锚点文案）；
- 两次失败恰好发生在首轮被中断的命令可能残留并发测试进程的时间窗内（期间合并日志出现段落错乱、重复段，符合两个循环并发写同一文件/并发请求单线程内置服务器的特征）。

处置：判为环境竞争导致的偶发，非产品缺陷；后续每轮回归若在**干净环境**下复现，将连同响应落盘证据退回 ui-dev。探针副本与本报告证据留存于工作区 `qa_probe/`（不在项目目录内，项目零改动）。

### 数据清理核对

回归结束后抽查：`users` 中 `ui_ / pt_ / rt_ / pt_qaprobe` 前缀均为 0，`promoters` 中 `rt_` 为 0。**自产测试数据已全部归零，未触碰真实数据。**

---

## 批次 A（2026-12-07，commission_settings + commission_withdraw_review + R1-D4）

### 环境与探针

- 服务器：8910 常驻实例（代码实时读取）；`OPENSSL_CONF` 已 export。
- 实测探针：工作区 `qa_probe/batchA_probe.php`（pt_ 前缀自建自清，项目零改动），**44/44 断言全过**。
- 另有调试脚本 `qa_probe/accept_dbg.php`（approve→待打款 accept 渲染专项，用后即清）。

### 1. 新旧逐项对照结论（批次 A 两页）

| 对照项 | 旧版（D:/xiaoke） | 新版实测 | 结论 |
| --- | --- | --- | --- |
| 页头保存按钮 form=settingsForm | commission_settings.php:102 | settings.php:33，`form="settingsForm"` | 一致 |
| 学生金额/课时 radio + 显隐 JS | L134/141 + L204-208 `toggleStudentFields` | settings.php:51/55 + L104-108 同名函数 | 一致 |
| 三个 placeholder 原文 | L148/149/175 | settings.php:60/63/83 逐字一致 | 一致 |
| 两条 hint 原文 | L150/176 | settings.php:65/84 逐字一致 | 一致 |
| 当前值回显（50元/5课时/100元%） | L125-129/157 | settings.php:47/70（无行时回落同款默认值） | 一致 |
| 老师比例 floor 取整 | L34-36 | ReferralController.php:315；实测 POST 比例 33.3 → 落库 33.00 | 一致 |
| 校验文案 4 条 | L17/21/25/29 | ReferralController.php:297/301/305/309 逐字一致；「比例>100%」页内报错实测复现 | 一致 |
| 说明卡 4 条 | L184-199 | settings.php:91-94 逐字一致 + 保留新版「每个被推荐人只结算一次」补充 | 一致 |
| 保存成功 flash「佣金设置已保存」 | L76 setFlashMessage | ReferralController.php:322 同 session 键；实测 302 后渲染 | 一致（本批补齐） |
| 四 Tab 文案与计数 | commission_withdraw_review.php:103-108 | withdraw_review.php:9/22；实测四 Tab 均渲染、计数随自建数据变化 | 一致 |
| 拒绝 confirm「确认拒绝并退回余额？」 | L161 | withdraw_review.php:62 逐字一致 | 一致 |
| 凭证 accept=image/*,.pdf | L173 | withdraw_review.php:72；实测 approve 后待打款行真实渲染 | 一致 |
| 流程说明原文 | L119 | withdraw_review.php:25 逐字一致 | 一致 |
| 页头右上「佣金设置」入口 | L88 | withdraw_review.php:15（指向 `_r=referral%2Fsettings`） | 一致（本批补齐） |
| 保留「返回」入口 | （旧版无，ui_sample 契约要求） | withdraw_review.php:14 保留 | 通过 |
| 分页 20/页 | L52-54/179 | ReferralController.php:256-257 + 视图 pager | 一致 |
| 守卫：未登录 302 / 老师 403 | requireRole([ROLE_ADMIN]) | 实测未登录 settings/withdraw-review 均 302；老师均 403 | 等价 |
| 守卫：demo 基础版管理员 | 旧版无功能码，不挡 | R1-D4 后 settings/withdraw-review 仅 requireRole(3)，不再「功能未开通」；/details 仍被 referral.system 挡（实测 200+提示页） | 预期行为变化，认可（R1-D4a） |

### 2. ACTION_MAP 断言

- `PortalPlugin::menuUrl('index.php?action=commission_settings')` → `/v2.php?_r=referral%2Fsettings`；`commission_withdraw_review` → `/v2.php?_r=referral%2Fwithdraw-review`，均落新路由、不再回落旧站。
- admin-home 实测响应中不再出现 `index.php?action=commission_settings` / `commission_withdraw_review` 旧站链接。
- 两项未进 `ACTION_FEATURES`（旧版无功能码），与 R1-D4 语义自洽。

### 3. 全量回归门禁

- 第一轮（未清库）：9 套件全过，referral 4/18 失败。
- **定位**：失败非批次 A 代码问题——`commission_settings` 表存在 6 行外来残留：tenant_id=1 的 id 318/319（created_at=2026-12-07 10:39:51，值为页面默认 50元/5课时、100元，系 R1-D4a 人工实测 POST 落库，未被清理）遮蔽了 referral 套件 rtSetting 造的用例行（Db::first 无 ORDER BY 取低 id）；tenant_id=9999 的 id 20/324/330/336（value=999，referral_test 租户隔离用例历史硬杀残留）。
- 处置：6 行全量备份至工作区 `qa_probe/backup_commission_settings_20261207.json` 后删除（demo 页面回落默认值，行为不变）。
- 第二轮（干净串行）：**10 套件 162/162 全过，exit 全 0，无 FAIL、无 [skip]**。
- 残留终核：users `rt_/pt_/ui_`=0、promoters `rt_`=0、commission_withdrawals=0、commission_settings=0。**自产数据归零；真实数据仅删除上表 6 行残留（有备份）。**

### 4. 写操作实测记录（自建自清）

- settings POST：学生 fixed 88.5 + 老师比例 33.3 → 落库 88.50 / 33.00（floor）；flash 渲染；非法（比例150）页内报错。探针 shutdown 未删 settings 行（见第 3 条备份删除说明）。
- withdraw-review POST：pt_ 学员申请 50 → 拒绝（confirm 前置为前端行为，服务端实测 302+退回余额 200+状态 REJECTED+拒绝原因入「已处理」Tab）→ 第二笔申请放行（「进行中唯一」拦截不误伤已拒绝单）→ 通过 → 待打款行渲染凭证上传表单。pt_ 用户与提现单全部清除。

### 5. ui_sample「返回」偶发复现核查

本轮全量在干净串行环境下连跑，ui_sample 22/22 一次通过（含「提现审核应保留『返回』」），**未复现**上轮偶发。维持基线节「环境竞争偶发」定性，不改判。

### 批次 A 结论

**通过。** 依据：① 新旧逐项对照 18 项全部一致（唯一行为差异为 R1-D4 预期放宽，已认可）；② ACTION_MAP 两项落新路由不回落；③ 清理外来残留后全量 162/162 绿；④ 探针 44/44、写操作含 floor/flash/退回余额均实测复现；⑤ 数据自建自清，残留归零。交付 5 文件 diff 与清单一致，未发现驳回项。

**移交事项（非驳回，供 pm/ui-dev 参考）**：人工实测产生的 demo 租户 commission_settings 行（id 318/319）未清理并导致 referral 套件 4 例假失败；建议后续人工验证一律用 pt_ 前缀租户/数据或验证后即清（备份可复原，见 qa_probe/backup_commission_settings_20261207.json）。
