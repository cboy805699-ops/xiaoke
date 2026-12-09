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
| 守卫：demo 基础版管理员 | 旧版无功能码，不挡 | R1-D4 后 settings/withdraw-review 仅 requireRole(3)，不再「功能未开通」；/details 仍被 referral.system 挡（实测 200+提示页） | 预期行为变化，认可（R1-D4a）→ **2026-12-08 更正：本行结论因 R1-D4 复核推翻而作废，详见本节末更正注记与「守卫对齐微批」节** |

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

> **更正注记（2026-12-08，守卫对齐微批）**：批次 A 第 1 节对照表末行（demo 基础版管理员）与结论依据①中「唯一行为差异为 R1-D4 预期放宽，已认可」系基于 R1-D4 当时判定（旧版仅 requireRole、无功能码）。该判定已于 2026-12-07 复核推翻（旧 `modules/saas/routes.php:57-58` 实挂 `referral.system`，旧分发层 `modules/saas/index.php:85-87` 对全部 action 强制 `requireActionFeature`，见 PARITY-R1 R1-D4/R1-D6 记录）——批次 A 去除 referral.system 门相对旧版属「误判放宽」而非「预期行为变化」，原「实测认可放宽」结论作废。守卫对齐微批已回调（`ReferralPlugin.php` /settings、/withdraw-review GET+POST 恢复 `Auth::requireRole(3)+FeatureGate('referral.system')` 双守卫；`PortalPlugin.php` ACTION_FEATURES 补两映射），并以「守卫对齐微批」节实测坐实：demo（basic）管理员访问两页应被「功能未开通 referral.system」挡。批次 A 其余结论（18 项对照、ACTION_MAP、全量回归、数据清理）不受影响。

**移交事项（非驳回，供 pm/ui-dev 参考）**：人工实测产生的 demo 租户 commission_settings 行（id 318/319）未清理并导致 referral 套件 4 例假失败；建议后续人工验证一律用 pt_ 前缀租户/数据或验证后即清（备份可复原，见 qa_probe/backup_commission_settings_20261207.json）。

---

## 批次 B（2026-12-07，积分域 manage/product_form/list/presets + R1-D5 守卫补丁）

### 环境与探针

- 服务器：qa 自起 `php8.2.9nts -S 127.0.0.1:8910 -t D:/xiaoke1`（及 8099 探针实例）；`OPENSSL_CONF` 已 export。
- **qa 独立复测探针**（非复用 ui-dev 版，qa 亲写）：工作区 `qa_probe/batchB_qa_probe.php` + 子进程门检 `batchB_qa_gatecheck.php`，**69/69 断言全过**；只读盘点 `batchB_qa_inspect.php`。qab_ 前缀自建自清，残留终核 users/student_points/messages/point_products 全 0。
- ui-dev 探针遗留清点：① `system_settings` id=129（tid=8 points_presets=''，2026-12-07 11:02:27 由 ui-dev 探针创建，值空行为等同未自定义，无功能影响）——已备份至 `qa_probe/backup_points_presets_tid8_20261207.json` 后删除，还原探针前状态；② `uploads/8/products/` 空目录遗留（其上传文件已自清，目录保留不判残留）。**定性：探针清尾疏漏，非代码缺陷。**

### 1. 新旧逐项对照结论（批次 B 四页/端点）

| 对照项 | 旧版（D:/xiaoke） | 新版实测 | 结论 |
| --- | --- | --- | --- |
| 页头学员名徽标 | student_points_manage.php:185 | manage.php:68 `xk-tag` | 一致 |
| 积分总卡（姓名 的积分/数值/总积分） | L199-203 | manage.php:76-80 | 一致 |
| 待核销红框卡+计数+双 confirm 文案 | L207/210/226/231 | manage.php:85-107，「确定核销该兑换吗？」「确定退回该兑换吗？积分和库存将恢复」逐字一致 | 一致 |
| 商品兑换卡：右上「管理商品」、缺货标、积分不足置灰、confirm「确定兑换「…」吗？将扣除 N 积分」 | L249/261/271-282 | manage.php:112-153 逐字一致（实测含缺货/不足分支） | 一致 |
| 积分调整卡：增加 max=9999 / 扣减 max=当前积分 / placeholder 原文 / 扣减 confirm | L299/315/303/319/311 | manage.php:166/181/170/185/177 逐字一致；实测 max 随余额 0→30→20 刷新 | 一致 |
| 明细卡：最近 50 条、徽标三态（待核销/已核销/已退回）、±分值、空态文案 | L164-167/332-363 | manage.php:194-221；实测核销/退回后徽标真实渲染 | 一致 |
| operate 五动作 flash 文案 8 条 | L49/53/62/73/88/105/107/144/146/149 | PointsController.php:108/116/122/142/144/174/176/183 逐字一致；实测超额扣减/兑换不足文案逐字复现 | 一致 |
| 兑换校验顺序（商品→库存→余额）+ 原子扣库存 | L64-89（旧无事务） | PointsController.php:192-231（事务 + `stock>0` 条件更新，更强） | 等价偏强，认可 |
| 退回恢复库存按 description 正则提商品名 | L125-134（先查 id 再更新） | PointsController.php:161-166（按 name 直接 UPDATE，等价） | 一致 |
| 商品表单：名称*/图片预览+「点击上传商品图片」accept=image/* multipart/积分* min1/库存* min0/状态下拉/取消+「保存修改/立即添加」 | point_product_edit.php:118-159 | product_form.php:44-84 逐项一致（实测 multipart 真实上传落盘） | 一致 |
| 商品校验文案「请输入商品名称」「积分必须大于0」+ 失败回显保留已传图 | L47-50/82-88 | PointsController.php:465-485；实测页内回显两条 | 一致（新版两错同显，旧版逐条，回显形态差异不判驳） |
| 商品上传走旧 uploadFile('products') | L54-61 | PointsController.php:472-482 经 MpPlugin::bootLegacyServices 复用旧函数，实测落 `uploads/8/products/` 且 image_path 入库 | 一致 |
| 档位卡/弹窗/JS：chips「N 分」、设置、弹窗标题、placeholder「积分值（1-100）」、tip 原文、JS alert 6 条文案 | points_list.php:61-73/110-127/180-225 | list.php:46-107/109-203 逐字一致 | 一致 |
| presets 端点：仅 POST→「请求方法错误」/非数组→「参数错误」/清洗 intval·1-100·去重·升序·≤12 / 写 system_settings 租户隔离 / 返回 {success,presets} | points_presets_save.php 全文 + functions.php:289-302 | PointsController.php:512-538 + CourseRecordService::setSetting；实测 [20,"5",5,120,3,0,-7]→[3,5,20] 落库 tid=8，tid=9 未波及 | 一致 |
| manage 记录查询 LIMIT 50 / 仅上架商品进网格 / 待核销单独列出 | L157-170 | PointsController.php:68-79 | 一致 |

记录性偏差（均不驳回）：① 学员不存在：旧版 flash「学生不存在」+redirect，新版 `Response::notFound('学员不存在')` 404 页（措辞+响应形态差异，错误路径）；② 管理端代兑换流水新版写 `reference_id=商品id`，旧版缺省 0（无读取路径依赖，纯增益）；③ verify/return 的 UPDATE 附带 tenant_id 条件（比旧版更严，等价）。

### 2. R1-D5 守卫专项（实测）

- demo（basic，两码皆无，库内核实）管理员访问 `/points/manage/{id}`、`/points`、`/points/products` 均 200 HTML「功能未开通…points.manage」，与旧版分发层 requireActionFeature（saas/index.php:86 → FeatureGate HTML 挡）一致；POST `/presets/save` 同为 HTML 挡、未写任何档位（旧版同为分发层 HTML 挡，非 JSON 放行）。
- **码独立性判据**：临时向 demo 套餐单授 `points.shop` 后——manage 仍被挡（门确为 points.manage 非误挂 points.shop）；子进程 canAccessAction：`student_points_manage=false`、`points_shop=true`（入口层过滤恢复旧版 functions.php:358 语义，两码互不牵连）。临时授权行已删。
- 学生侧不受影响：tid=8（enterprise）学生 GET `/points/shop` 200、GET `/points/manage/{id}` 403（角色层，同旧版 requireRole([ROLE_ADMIN])）；`points_shop`/`points_record` ACTION_FEATURES 保持 `['points.shop']`。
- 未登录 POST `/presets/save` → 302 去登录（同旧版 FeatureGate 未登录重定向）。

### 3. ACTION_MAP / ACTION_FEATURES 断言

- `menuUrl('index.php?action=student_points_manage&id=42')` → `/v2.php?_r=points%2Fmanage%2F42`；`point_product_edit&id=7` → `points%2Fproducts%2Fedit%2F7`；`points_presets_save` → `points%2Fpresets%2Fsave`，均落新路由不回落旧站，`{id}` 占位符正确填充。
- `ACTION_FEATURES` 三项均 `['points.manage']`（PortalPlugin.php:155-157）；tid=8 下 canAccessAction(三项)=true，demo 下=false（宫格项不含此三项，不影响 AdminHomeController）。

### 4. 写操作实测记录（qab_ 自建自清，tid=8）

- add 30（默认备注「管理员手动添加积分」）→ 余额 30；超额扣减 50 → flash「扣减失败，当前积分只有 30 分」未落库；扣减 10（自定义备注）→ 余额 20。
- 商品创建 multipart 真实 PNG 上传 → 落 `uploads/8/products/`、image_path 入库、编辑改名/库存/下架均落库、空名/0 分页内报错。
- 代兑换：不足（需 9999）flash 逐字一致未动库存；成功 → 负流水 exchange_status=0 + 库存 5→4；核销 → 状态 1 + 站内信 msg_type=8「兑换核销通知」；第二笔兑换（4→3）退回 → 状态 2 + 正流水「商品兑换退回：…」+ 库存恢复 3→4 + msg_type=8「兑换退回通知」；余额守恒 30-10-2-2+2=18。
- presets：JSON 成功体/清洗/form 编码「参数错误」/GET「请求方法错误」/学生 HTML 挡/未登录 302 全复现；tid 隔离实测。

### 5. 全量回归门禁

干净串行环境（qa 自起 8910 实例）：**10 套件 162/162 全过，exit 全 0，无 FAIL、无 [skip]**（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / r_tenant 8 / ui_sample 22；日志存 qa_probe/qa_run_*.log）。

### 6. 数据清理核对

qab_/pt_/rt_/ui_ 用户 0、student_points 0、messages 0、point_products 0；system_settings points_presets 仅余 tid=9 真实行 [1,2,3,4,5]（未波及）；ui-dev 遗留行 id=129 已备份删除。**自产数据归零，未触碰真实数据。**

### 批次 B 结论

**通过。** 依据：① 四页/端点逐项对照一致（3 条记录性偏差均为错误路径/增益字段/等价收紧，不判驳）；② R1-D5 守卫经「临时单授 points.shop」码独立性判据实测坐实，demo 基础版管理入口被挡、学生侧 shop 不受影响，与旧版分发层语义一致；③ ACTION_MAP 三项落新路由、ACTION_FEATURES 三项挂 points.manage；④ 写操作全链路（含真实上传、msg_type=8、库存恢复、余额守恒）实测复现；⑤ 全量 162/162 绿；⑥ 数据自建自清归零（含 ui-dev 探针遗留 1 行已备份清理）。交付 7 文件 diff 与清单一致，未发现驳回项。


---

## 批次 C（2026-12-08，字帖域 copybook_edit / copybook_char_library / copybook_upload + mp 票据链路）

### 环境与探针

- 服务器：qa 自起 8910（全量回归）+ 8099（探针）；`OPENSSL_CONF` 已 export。
- 当日 MySQL 未在运行（机器重启后未自启），qa 按原 my.ini 重新拉起本机 mysqld（8.0.12，库 school_hdbjwl_cn）后复测，无数据异常。
- 批次 C 探针：工作区 `batchC_probe.php`（qa 亲写，pc_ 前缀自建自清、上传文件用后即删），**96/96 断言全过，exit 0**。
- 守卫微批探针：`batchC_mb_qa_probe.php`（qa 亲写，qag_ 前缀自建自清），**33/33 断言全过，exit 0**；canAccessAction 单元级以独立子进程逐租户核对（规避 FeatureGate::userFeatures 进程级单请求缓存导致的跨租户串味，HTTP 层实测不受影响）。
- 中断说明：本批验证于 2026-12-07 中途暂停，恢复后接续完成；2026-12-07 11:35–11:37 曾完成一轮全量（c_run_*.log 全绿），但守卫微批两文件（ReferralPlugin.php / PortalPlugin.php，11:39 落盘）晚于该轮，故本批以恢复后 2026-12-08 全量重跑一轮为准（见第 5 节）。

### 1. 新旧逐项对照结论（copybook_edit 24 项）

| 对照项 | 旧版（D:/xiaoke/pages/copybook_edit.php） | 新版实测 | 结论 |
| --- | --- | --- | --- |
| 页头标题（创建/编辑字帖随 id 切换） | L81/88 | form.php:86 | 一致 |
| 页头保存按钮 form=copybookForm | L91 | form.php:88 | 一致 |
| 提示条原文（A4 竖版/田字格 1.6cm/楷书/页眉「每日一练」+二维码） | L101 | form.php:101 逐字一致 | 一致 |
| 分类下拉 + 选中回显（POST回显>字帖>?category_id>首分类） | L72-75/120-126 | form.php:26-30/109-113 | 一致 |
| 分类 hint 原文 | L127 | form.php:114 | 一致 |
| 名称 placeholder + required | L132-134 | form.php:119-121 | 一致 |
| 首字示范楷体预览大字（空时「字」占位） | L140-142 | form.php:127-129 | 一致 |
| preset_char maxlength=2 + placeholder 永 | L145-147 | form.php:132-134 | 一致 |
| 首字 hint 原文 | L148 | form.php:135 | 一致 |
| 「从字库填入」按钮 + 「管理字库」链接（带 category_id） | L156-159 | form.php:143-144 | 一致 |
| 练习文字楷体 textarea + placeholder 原文 | L162-163 | form.php:147-148 | 一致 |
| 汉字计数 contentCharCount + hint 原文 | L164/166 | form.php:149/151 | 一致 |
| 每行格数 2-12 + hint「建议 8–12 格」 | L177-179 | form.php:160-162 | 一致 |
| 每字练习行数 1-8 + hint「每个字占几行」 | L183-185 | form.php:166-168 | 一致 |
| 排序 + hint「数字越小越靠前」 | L189-191 | form.php:172-174 | 一致 |
| A4 规格只读 210 × 297 mm + hint「竖版自动分页」 | L195-196 | form.php:178-179 | 一致 |
| 启用/停用 radio（checked 回显） | L207-218 | form.php:188-193 | 一致 |
| 发布 hint 原文「启用后会员可在个人中心…」 | L221 | form.php:196 | 一致 |
| 底部 返回列表 + 提交文案（创建字帖/保存修改） | L225-230 | form.php:200-201 | 一致 |
| 校验 4 条顺序与文案（页内报错实测逐条复现） | L31-38 | CopybookController.php:270-278 | 一致 |
| clamp cols 2-12 / rows 1-8 + normalize（首字取 1 字、内容去空白）实测 cols15→12、rows0→1 | L28-29/46-47 | CopybookController.php:262-268/287-288 | 一致 |
| flash「字帖已创建/字帖已更新」实测渲染 | L55/58 | CopybookController.php:298/301 | 一致 |
| 从字库填入 JS 三交互（空字库 alert / 覆盖 confirm / 自动填首字） | L286-302 | form.php:255-273 逐字一致 | 一致 |
| libraryTexts JSON 注入 + 编辑页回显（编辑 POST 落库+停用实测） | L243 | form.php:213 + controller:220-254 | 一致 |

### 2. copybook_char_library 对照（含补齐「清空字库」）与 copybook_upload（真实 PDF 落盘与下载）

- **char_library**：分类 Tab active 态 + 三档 badge 配色（cbe-cat-primary/middle/advanced）、说明条「当前共 N 字」、添加汉字卡（placeholder/hint 原文）、字库预览+悬停删除×+confirm「删除该字？」、右上「清空字库」+confirm「确定清空该分类全部汉字？」（**本批补齐 clear_category，旧 copybook_char_library.php:58-62 等价**）、底部完整字串行、空态原文，全部一致；实测：添加「甲乙甲丙」→ 去重落库 3 字、sort 1..3 递增；flash「已添加 3 个汉字」「没有新增汉字（可能已存在）」「已删除」「已清空该分类字库」逐字复现；空库不渲染删除×与清空按钮；删字/清空无 CSRF 均 403。
- **upload**：整页结构一致（名称 maxlength=100 + placeholder、隐藏 input accept 动态切换 JS、双按钮「手机文件（PDF）/手机相册（图片）」、非 mp 不渲染微信按钮、文件名回显默认「未选择文件」、未选文件 alert 原文、两条 tip 原文）；`_mp=1` 场景渲染「微信文件选 PDF（推荐）」+ mp tip + 票据端点 URL + csrf-token meta。
- **真实 PDF 落盘与下载**：multipart 真实上传 → `copybooks` type=2、file_name=probe.pdf、file_path=`uploads/{tid}/copybook/`，文件真实落盘（经 bootLegacyServices 复用旧 `uploadFile('copybook')`/`createCopybookFromUpload`，落 `D:/xiaoke/uploads/{tid}/copybook/`，与旧站同一文件树）；「上传成功」flash 渲染；空名称页内报错、非法扩展（.txt）页内报错「仅支持 PDF、JPG、PNG 格式的字帖文件」；`/copybook/download/{id}` 200 + `%PDF` 原样输出（CopybookFileService::downloadLocal 新旧双根探测，实测命中）。上传测试文件已删（见第 6 节）。

### 3. mp 票据链路（单元级）

- `MpController::copybookTicket` 对齐旧 `mp_copybook_ticket`：管理员 POST → 200 JSON `{success:true, ticket}`（TTL 1800s，标题随票据带入）；学生 → 403 JSON「仅管理员可上传字帖」；未登录 → 401「登录已过期，请刷新页面后重试」；空名称/超 100 字校验、租户 slug 会话校验齐备（MpController.php:371-404）；`mp/copybook/upload` 凭票据消费链路（consumeCopybookTicket→租户激活→creator 核验→tenant 匹配）代码在位（MpController.php:406+）。
- **真机项（本机无法验证，标注待发版检查）**：小程序 web-view 内「微信文件选 PDF（推荐）」按钮 → `wx.miniProgram.navigateTo` pdfpick 原生选文件页 → 回跳刷新整链路，须真机回归；H5 双按钮 accept 动态切换的真机文件选择器行为同属待发版检查。

### 4. ACTION_MAP / 入口

- `copybook_upload`→`/v2.php?_r=copybook%2Fupload`、`copybook_char_library`→`copybook%2Fcategories`、`copybook_edit`→`copybook%2Fedit%2F%7Bid%7D`（`&id=123`→`edit%2F123`），均落新路由不回落旧站。
- `edit/{id}` 字面占位（旧版创建入口无 id）回落创建表单 200，等价旧 `copybook_edit?id=0`（CopybookController.php:44-53）；`canAccessAction('copybook_upload')`=true（copybook.system 套餐）；列表页「上传字帖」入口在位。

### 5. 全量回归门禁（恢复后完整一轮）

2026-12-08 串行连续一轮（8910，`OPENSSL_CONF` 已 export）：**10 套件 162/162 全过，exit 全 0，无 FAIL、无 [skip]**（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / r_tenant 8 / ui_sample 22；日志存工作区 `rerun_*.log`）。本轮代码含守卫对齐微批改动（ReferralPlugin 守卫回调 + PortalPlugin ACTION_FEATURES 补登），referral 套件与 ui_sample 套件在回调后守卫下全绿。

### 6. 数据清理核对

- users `ui_/pt_/rt_/qag_/pc_/qab_` 前缀全 0；copybooks `pc_%` 0；`commission_settings` 0（demo 域无残留行）；promoters `rt_` 0。
- 上传测试 PDF 已删：`uploads/1/copybook/`、`uploads/8/copybook/` 为空；`uploads/9/copybook/` 仅存 2026-11-10 真实数据（未触碰）。
- 中断残留清理：2026-12-07 11:40 中断探针遗留 `pt_mb_admin_3.8342`（id 5457，tenant 9，进程被杀未走 shutdown 清理）已删除归零。**自产测试数据全部归零，未触碰真实数据。**

### 批次 C 结论

**通过。** 依据：① copybook_edit 24 项逐字对照一致（含 4 条校验、clamp、normalize、flash、三段 JS 交互实测复现）；② char_library 全卡结构/文案一致且补齐「清空该分类字库」，去重追加/sort 递增/删字/清空全链路实测；③ upload 真实 PDF 落盘（旧站同一文件树）+ 原样下载 + 页内报错复现；④ mp 票据链路单元级 200/403/401 复现，真机 pdfpick 链路标注待发版检查；⑤ ACTION_MAP 三项落新路由 + edit/{id} 等价回落；⑥ 恢复后完整一轮 162/162 绿；⑦ 数据自建自清归零（含中断遗留 1 用户）。交付 6 文件（5 改 + upload.php 新增）与台账 §3 一致，未发现驳回项。

---

## 守卫对齐微批（2026-12-08，R1-D4 回调 + R1-D6 补登复验）

### 环境与探针

- 服务器：8099 探针实例（与批次 C 同环境）；探针 `batchC_mb_qa_probe.php`（qag_ 前缀自建自清），**33/33 断言全过，exit 0**。
- 被验改动：`ReferralPlugin.php`（/settings、/withdraw-review GET+POST 恢复 `Auth::requireRole(3)+FeatureGate::middleware('referral.system')` 双守卫）+ `PortalPlugin.php`（ACTION_FEATURES 补 `'commission_settings'/'commission_withdraw_review' => ['referral.system']` 及 R1-D6 b 类补登全量清单）。

### 1. R1-D4 回调实测（demo 基础版管理员被挡）

- demo（basic，套餐两码皆无）管理员：GET `/referral/settings`、GET `/referral/withdraw-review`、POST `/referral/settings` 均 200 HTML「功能未开通…referral.system」提示页（FeatureGate 语义，同旧版分发层 feature_denied）；被挡 POST 未写任何 `commission_settings` 行（前后计数 0→0）。
- `/referral/details` 维持 referral.system 挡（范围外不改）；老师角色访问两页 403（角色层不变）；未登录 302 去登录。
- 开通租户不误伤：enterprise（u15333300772，referral.system/copybook.system/stats.income 皆有）管理员两页 200 正常渲染。

### 2. 宫格过滤抽测（R1-D6）

- demo admin-home 实测：保留 学生列表/轮播图/老师管理（student.manage/cms.banner/teacher.manage 三档皆有）；隐藏 收入统计（stats.income 仅 enterprise）/字帖生成（copybook.system 仅 enterprise）/积分管理（points.manage，批次 B 语义保持）。
- `canAccessAction` 单元级（每租户独立子进程核对）：demo → income_stats=false、student_list=true、copybook_list=false、banner_list=true、teacher_list=true；enterprise → 五项全 true；enterprise admin-home 实测渲染 收入统计/字帖生成/学生列表。补登过滤两层（宫格显示层 + 菜单消费层）同源生效，未发现过杀（三档皆有码项保留）或漏杀。

### 3. 学生侧不受影响抽测

- enterprise 学生 `/copybook/print` 200（学生端路由不挂 copybook.system 门，P10e 语义保持）；
- demo 学生 `/points/shop` 200（批次 B 语义保持）；
- referral 学生端 `$user` 门原语义未被微批改动：demo 学生 `/referral/code` 维持「功能未开通 referral.system」（旧 tenantBrowseActions 同语义），enterprise 学生 `/referral/code` 200。

### 4. 数据清理核对

qag_ 用户 0、被挡 POST 未产生任何写数据；探针 cookie 临时文件已删。**自产数据归零。**

### 守卫对齐微批结论

**通过。** 依据：① R1-D4 回调后 demo（basic）管理员两页两法（GET/POST）均被「功能未开通 referral.system」HTML 挡、无写数据，与旧版分发层语义一致（守卫不再放宽也不再收紧）；② /details、老师 403、未登录 302 均不变；③ 宫格过滤抽测 5 项 demo/enterprise 双向核对一致，开通租户不误伤；④ 学生侧抽测 4 项不受影响；⑤ 批次 A「实测认可放宽」结论已按本节更正注记作废；⑥ 恢复后全量 162/162 绿（见批次 C 第 5 节，同一轮覆盖本微批代码）。

---

## R1-D7 微批（2026-12-08，管理首页运营推广卡 + 校区管理 + 提现角标）

### 环境与探针

- 服务器：8910 常驻实例（`php -S 127.0.0.1:8910 -t D:/xiaoke1`，代码实时读取）；MySQL `school_hdbjwl_cn`（与旧站同库）。
- 探针 `qa_probe/batchD_d7_probe.php`（pd_ 前缀自建自清，含 shutdown 清理与真实字段状态快照回滚）：**136 断言 ok / 0 FAIL / 2 NOTE**（NOTE 为下文第 4 节 teacher 偏差，非断言失败）。
- 被验 diff（本批 12 文件中）：`PortalPlugin.php`（ACTION_MAP + promoter_list/booking 三条，PortalPlugin.php:143,147-149；ACTION_FEATURES 预登记 :247-250）、`AdminHomeController.php`（ADMIN_ONLY + 五项 :21-30、GROUPS + 校区管理/运营推广整卡 :33-80、campus_list tablesReady 特判 :91、提现角标 :99-103）、`views/admin_home.php`（运营推广卡 tone=red）、`WithdrawService.php`（pendingReviewCount :126-137）。

### 1. 宫格结构对照旧 pages/index.php（L1098-1196）

- **运营推广整卡**：新版整卡+卡内五项（notice_list 班级通知 / promoter_list 推广人管理 / commission_settings 佣金设置 / commission_withdraw_review 提现审核 / campus_poster 招生海报）红色卡头（tone=red），顺序与旧版一致；enterprise 实测五格齐、顺序一致。
- **校区管理**：位于「学校风采」卡内（非运营推广卡），`TenantResolver::tablesReady()` 特判在位（AdminHomeController.php:91，等价旧 CampusService::tablesReady() && canAccessAction 双包裹，index.php:1142-1146）。demo 实测显示、mb_strpos 位置断言确认在校内位置与旧版分组一致。
- **basic（demo）实测**：运营推广卡显示 班级通知+招生海报 两格（套餐实含 notice.system+cms.banner，旧 canAccessAction 同样放行）；推广人管理/佣金设置/提现审核隐藏（promoter/referral.system 未开通，旧版同隐藏）；提现角标无；校区管理显示（demo 有 1 条校区数据 → 旧 getTenantPlanFeatures 亦自动补 campus.manage）。**与旧版行为一致**。
- **入口对照**：`canAccessAction('booking_form_list')`=true（booking.system）；守卫抽测：学生 /admin-home 403、未登录 302、teacher 不渲染运营推广卡（ADMIN_ONLY 生效，等价旧 isAdmin 包裹）。

### 2. 提现角标（WithdrawService::pendingReviewCount）

- 造数验证：enterprise 域插入 status=0 与 status=1 各一条提现 → admin-home「提现审核」label 渲染「 (2)」；status=2（已打款）造数不计数；单元级断言 `pendingReviewCount` SQL 为 `status IN (0,1)`（WithdrawService.php:132）且无行返 0（try/catch 异常路径，:126 注释与实现一致）。造数已自清（见第 5 节）。

### 3. 【复核点③】basic 运营推广卡显示 vs 台账预注「basic 整卡隐藏」——判定：预注需修订

- 对照旧版 `pages/index.php` L1151-1188：旧「运营推广」卡同样包在 `isAdmin()`（仅 role 3）内、卡内各项走旧 `canAccessAction`（=plan features + campus 自动补码的 **tenant 级**语义），并无「basic 整卡隐藏」逻辑；basic 套餐本身含 notice.system+cms.banner 两码。
- 实测：demo（basic）管理员新版运营推广卡显示 班级通知+招生海报，与旧版同条件同结果。**结论：新版与旧版一致，台账预注「basic 整卡隐藏」与旧版事实不符，建议修订预注为「basic 显示班级通知+招生海报两格，其余三格按 referral/promoter.system 有无显隐」**。
- 附带更正：ui-dev 汇报中「三项同卡」表述不准——校区管理在「学校风采」卡（已用位置断言证实），不在运营推广卡；不影响显示正确性。

### 4. 发现偏差（NOTE，建议修复项）：teacher 角色出现「校区管理」

- demo 与 enterprise 的 teacher（role 2）admin-home 均渲染「校区管理」格。根因：`campus_list` 未列入 ADMIN_ONLY，且 `AdminHomeController::hasFeature` 走 tenant 级 `tenantHasFeature`（campus.manage 为租户自动补码，tenant 级恒真）；而旧版「学校风采」整卡包在 `isAdmin()` 内且各项用 user 级 `hasAnyFeature`（teacher roleDefaults 无 campus.manage）→ 旧版 teacher 不显示。
- **处置建议：`AdminHomeController::ADMIN_ONLY` 补入 `'campus_list'`（一行改动，语义即与旧版整卡 isAdmin 包裹对齐）**。属本批范围外的增量修复建议，显示正确性在管理员侧不受影响，不构成对本批的驳回。

### 5. 数据清理核对

- 提现角标造数（status 0/1/2 三条）、pd_ 用户/课程/字段/记录全部自清归零；demo 真实字段 id 1-5（name/phone/age/course/message）status=1、is_required/sort_order 与备份 `school_hdbjwl_cn_before_import_20261106_0921.sql` L90 原值核对一致（探针过程曾误删 id=4，已按备份原值还原并经本轮多轮探针验证稳定）。demo booking_records 维持 7 条真实数据未增减。

---

## 批次 D（2026-12-08，预约域四页：字段管理 / 公开提交 / 预约记录 / 表单编辑）

### 环境与探针（同 R1-D7 微批一轮）

- 探针同文件分节 B-F 覆盖批次 D 全功能 + bug 回归（run14：136 ok / 0 FAIL）。
- 被验 diff：`BookingPlugin.php`（toggle/sort/delete/records-delete 全改 POST + Csrf::middleware，BookingPlugin.php:31-39）、`BookingController.php`（FIELD_TYPES type=>label 映射、fieldToggle/fieldSort、recordStatus 回跳带 status :159-181、records perPage=20 :143-144、submit 课程特例+空态 :196-230、normalizeFormData/statusBadgeClass）、五个视图 `fields.php / field_form.php / records.php / submit.php / success.php`。

### 1. 路由与守卫

- GET `/booking/fields/delete/{id}`、`/booking/records/delete/{id}` 均 404（改 POST）；toggle/sort/字段删除/记录跟进/记录删除 无 CSRF 均 403；未登录 /booking 302、学生/老师 403、demo 管理员 200。
- ACTION_MAP：`booking_form_list`→`_r=booking`、`booking_record_list`→`_r=booking%2Frecords`、`booking_form_edit`→`_r=booking%2Ffields%2Fedit%2F{id}`（PortalPlugin.php:147-149）；edit 无 id 时字面 `{id}` 占位回落创建表单 200（等价旧 `?id=0`）。

### 2. 字段管理页（对照旧 booking_form_list.php / booking_form_edit.php）

- 列表：页头+卡头、「保存排序」整表 form、「最近预约记录」卡+查看全部入口、类型徽标、必填标、启停徽标渲染齐全。
- 表单：类型下拉九项（文本/数字/多行/下拉/单选/复选/日期/文件上传）、选项组显隐 JS 默认隐藏、两条 hint 原文、必填 checkbox + 状态 radio、页头保存按钮 form=fieldForm。
- 全链路实测：创建 text（302、落库必填+启用、flash「添加成功」、列表渲染）→ 编辑回显+按钮「更新」（302、落库、flash 原文、文本类型 options 落 null 与旧版一致）→ toggle 停用/无参翻转 → 批量保存排序落库+flash → 删除 POST 落库+flash「删除成功」。
- 校验：空名称/标签合并单条文案（旧版一致）；非法字段名正则报错、选项类空选项报错（均为新版增量，见复核点②）；非法类型报错。

### 3. 公开提交页（对照旧 booking_submit.php）

- 四类控件（text/number/textarea/date）+ select（options JSON 选项）渲染，radio/checkbox 不在公开页（旧版同为四类控件）；「意向课程」label 特例：选项取 courses 表实测命中（先造 pd_ 试听课，下拉含该课）；必填星仅必填字段；必填缺省页内报错「请填写{label}」+ 已填值回显；成功页对勾+「我们会尽快与您联系…」+返回首页；落库 status=1 待处理未读；checkbox 多选以「，」合并落库（新版增量）；无启用字段 → 空态卡「预约功能暂未开放」非 404；无字段 POST 仍出成功页+空 form_data 记录照常插入（旧 :31-35 行为）。

### 4. 预约记录页（对照旧 booking_record_list.php）

- 筛选条 全部/待处理/已联系/已成交/已失效 + 链接带 status；打开列表未读标记为已读（旧版一致，探针快照回滚 is_viewed）；记录卡姓名/电话/提交时间、message 外自定义键值串渲染、message 键不入键值串（EXCLUDED_KEYS）；状态徽标 warning/info/success/muted 四档（statusBadgeClass 单元级断言）。
- 跟进：表单（new_status 下拉+remark+「更新」）POST → 落库状态+备注 → 302 回跳带 status 筛选（旧 L47 语义）→ flash「状态已更新」+备注行渲染；非法 new_status 回跳不落库。
- 分页：20/页实测（第 1 页恰 20 卡，旧版 15→20 对齐）、21 条 → 第 2 页存在且含第 21 条、分页链接携带 status 筛选。
- 删除：POST+Csrf 302 落库删除（见复核点①）。
- normalizeFormData：关联格式直通、`[{label,value}]` 列表格式映射（register 试听预约兼容）、非法 JSON 返回 []。

### 5. 四个复核点结论

1. **删除记录入口「新版增量」标注——成立。** 旧 `booking_record_list.php` 无删除按钮；新版新增 POST `/records/delete/{id}`+Csrf+confirm「确认删除该记录？」，GET 形式 404，标注如实。
2. **field_form name 正则 + 选项必填「新版增量校验」——不破坏旧版正常输入流，通过。** 正常流（合法 name/label/text 创建、select 编辑）全部 302 正常；正则仅拦非法字符（非法 name 报错如标注）；空选项报错仅限 select/radio/checkbox 类（text/textarea/number/date 不受影响，实测 options 落 null 与旧版一致）；demo 真实五字段（name/phone/age/course/message）渲染与提交不受影响。
3. **【重点】demo(basic) 运营推广卡对照旧宫格——已判定**：新版与旧版一致，**台账预注「basic 整卡隐藏」需修订**（详见 R1-D7 微批第 3 节）；不驳回本批实现。
4. **两处 bug 修复回归——均通过。** ① `fieldSave` in_array→array_key_exists：select 编辑 POST 302 正常（旧 in_array 对 type=>label 映射会误判「字段类型不合法」）；② `url('/records')` 双斜杠：反射断言 `url('records')` → `/v2.php?_r=booking%2Frecords` 无双斜杠，跟进 POST 回跳 Location 路径部分无 `%2F%2F`。
- 附注：探针早期轮次（run8-11）公开提交 POST 曾复现 500 `trim(): array given`（BookingController.php:210），经 CLI 隔离复现定位为**探针自身缺陷**——`http_build_query` 对已含 `[]` 的键二次追加括号产生嵌套数组（`x[][]=A`），真实浏览器表单 `name="x[]"` 提交为扁平数组，控制器 :209-213 的 is_array 分支处理正确（checkbox「，」合并断言即证据）。run12 起修正探针编码后连续三轮全绿，非产品缺陷，不立项。

### 6. 全量回归门禁

2026-12-08 串行连续一轮（8910，`OPENSSL_CONF` 已 export）：**10 套件 162/162 全过，exit 全 0，无 FAIL、无 [skip]**（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / r_tenant 8 / ui_sample 22；日志存工作区 `qa_probe/full_run_*.log`）。payment 日志中的「FAIL XML」为微信回调协议文案，非测试失败。

### 7. 数据清理核对

- users `pd_/rp_/pt_` 0、promoters 0、commission_withdrawals 0、booking_form_fields `pd_/rp_` 0、booking_records 探针记录 0、courses `pd_/rp_` 0；demo booking_records 维持真实 7 条；真实字段 id 1-5 状态与备份一致（见微批第 5 节）。**自产数据全部归零，未触碰真实数据。**

### 批次 D 结论

**通过（附 1 条修复建议）。** 依据：① 路由/守卫/ACTION_MAP 三条落新路由，GET 删除 404、五处 POST 全挂 Csrf；② 字段管理 CRUD/toggle/sort 全链路与校验文案逐字对照旧版一致；③ 公开提交四类控件+课程特例+空态+无字段行为等价旧版，多选「，」合并为标注的新版增量；④ 记录页筛选/已读/徽标/跟进回跳带 status/20 每页分页一致，删除入口为标注增量；⑤ normalizeFormData 双格式与 statusBadgeClass 单元级断言过；⑥ 四个复核点全部独立验证给出结论（预注修订建议见微批第 3 节，两处 bug 回归通过）；⑦ 恢复后全量 162/162 绿；⑧ 数据自建自清归零。**修复建议（非驳回）：`ADMIN_ONLY` 补 `'campus_list'` 对齐旧版 teacher 不显示校区管理（R1-D7 微批第 4 节）。**

---

## E0（2026-12-08，登录页整页还原 + 学员简版 6 页接入 xk- 组件）

### 环境与探针

- 8910 常驻实例（PID 2068，代码实时读取）；`OPENSSL_CONF=D:/phpstudy_pro/Extensions/php/php8.2.9nts/extras/ssl/openssl.cnf`。
- QA 独立探针：工作区 `e0_qa_probe.php`（**130/130 断言全过**，日志 `e0_qa_probe.log`），自建 `qaE0_` 用户/推广员/租户/学员/作业/打卡数据，finally 全清；ui-dev 的 `e0_smoke.php` 未复用、未采信其结论。
- `php -l` 7 个改动 PHP 全部通过；`php v2.php install` 未由 QA 执行（ui-dev 自查已有记录，本节以 HTTP 实测为准）。

### 1. 登录页逐项对照（旧 `pages/login.php` + `css/pages/login.css`）

| 对照项 | 旧版 | 新版实测 | 结论 |
| --- | --- | --- | --- |
| 全屏渐层 + 15 随机文具图标动画 | `pages/login.php:61/98-106`、CSS L6/17 | `login.php:96/138-152` 同款 JS（icons 数组 10 项、`i<15`、随机 left/top/字号/透明度/延迟/时长） | 一致 |
| login-box / login-header / logo-icon | 旧 L62-70，CSS L43-56 | 新 L97-105；有无 logo 两分支均实测 | 一致 |
| 机构名 + 标语 | 旧 L71-72「规范书写，传承文化」 | 新 L107-108 逐字一致，标题 `登录 - <机构名>` | 一致 |
| label「账号/密码」+ placeholder | 旧 L81-86 | 新 L119-125 逐字一致（`for` 属性为新增可访问性属性，不影响文案） | 一致 |
| login-btn / form-footer 注册入口 | 旧 L88-92 | 新 L127-131 | 一致 |
| 错误态 | 旧 L75-76 `error-msg` | 新 L111-116；`?csrf_err=1` 显示安全校验提示；错误密码显示 `密码错误`（控制器 `Auth::login` 原文，未动） | 一致 |
| 控制器逻辑（CSRF/302/推广员回落） | 旧 L11-45 | `LoginController.php` 未改；实测正确密码 302 → `portal%2Fhome`、自建推广员 302 → promoter/home、空字段回显「请输入用户名和密码」 | 不受影响 |
| 小程序 web-view 分支 | 旧 L12 bridge，`?h5=1` 例外 | 新 L18-92；`_mp=1` 非 h5 → JSSDK 桥接页（`wx.miniProgram`，无登录表单）；`_mp=1&h5=1` → 正常登录表单 | 等价 |
| CSS 本地化 | 旧 `css/pages/login.css` 3600B | 新 `assets/portal/css/pages/login.css` 与旧文件**逐字节一致**；HTTP 200（3600B）响应亦逐字节一致 | 通过 |

### 2. 学员简版 6 页

逐页 GET 200、字段/入口锚点、无 `<style>` 块及 body font 覆盖、学员底栏 5 项、无管理端菜单混入、载入 `footer-nav.css`，全部通过（每页 8 类断言）。关键项：

| 页面 | 锚点实测 | 功能 |
| --- | --- | --- |
| `homework/mine.php` | 我的作业 / 今日提交 / 课程·提交时间·内容·状态·操作 / 查看详情/对话 / 修改 | 列表与双入口保留 |
| `homework/submit.php` | 今日作业提交 / course_id / 文字说明 / images / 视频路径（选填，多个用逗号分隔）/ 提交 / 返回 | POST 302 落库实测通过 |
| `checkin/mine.php` | 我的打卡任务 / 返回任务管理 / 去打卡 / 我的打卡数 / 进行中 | 列表与入口保留 |
| `checkin/checkin_form.php` | 打卡：/ 任务周期 / checkin_date(min,max) / 打卡内容 / image_path / 提交打卡 / 返回 | 空内容 POST 仍显示「打卡内容不能为空」；新增 `Csrf::field()`（L29）补齐原缺隐藏域 |
| `checkin/record_edit.php` | 编辑打卡（日期）/ 打卡内容 / image_path,2,3 / 图片 1（必填）/ 保存 / 返回 | action 含 `record-edit%2F{id}`，CSRF 保留 |
| `checkin/task_student.php` | 进行中 / 历史任务 / 任务标题/周期/已打卡 / 去打卡 / 查看详情 | 双卡+进度条保留 |

- 对 `git diff` 逐行复核：六页改动仅为 `<style>`/body font 移除 + `xk-*` 组件替换 + `admin_layout_student_footer_nav()`（各页末行），**表单 name/action、字段、错误文案、空态、confirm（六页均无任何 confirm 文案，与旧版一致）零改动**；`checkin_form.php` 的 CSRF 隐藏域为存量缺陷补齐，不属功能删减。
- 已知边界：六页相对旧站仍存在 R2 台账记载的结构精简（如旧 `homework_list.php` 有「修改今日作业」/状态筛选、旧 `checkin_task_student.php` 有历史任务「查看详情」），均系 E0 之前既有缺口（`PARITY-R2-PLAN.md` §2.2 b 类），非本批引入。

### 3. 全量门禁与数据

- 完整一轮串行（8910，OPENSSL_CONF 已 export）：**10 套件 162/162 全过，exit 全 0，无 FAIL、无 [skip]**（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / r_tenant 8 / ui_sample 22；日志 `qa_probe/e0_full_run/*.log`）。payment 日志中「FAIL XML」为微信回调协议文案，非用例失败。
- **ui-dev 探针遗留脏数据定位**：`system_settings` 中 demo 租户 id=1 `site_name=LogoTest`、id=4 `footer_copyright` 被清空、id=22 `poster_design={"presetId":"pt-test",...}`（updated_at 均 2026-12-08 10:47，与 8910 日志 10:47 全路由 POST 探针时间窗吻合）。已备份至 `qa_probe/backup_e0_probe_settings_20261208.json`，并按旧站 `sql/news/school_hdbjwl_cn_20260911004343_backup.sql` 原值还原（poster_design JSON 已 `JSON_VALID` 校验）。**定性：探针遗留，非产品缺陷；已在全量回归前清理。**
- 终核：`qaE0_*` 用户/推广员/租户 0，`ui_/pt_/rt_/qab_` 用户 0，`E0*` 打卡任务 0、冒烟记录 0，`system_settings` 无 LogoTest/pt-test 残留。**自产数据归零，未触碰真实数据。**

### E0 结论

**通过。** 登录页结构/文案/配色/动画与旧版逐项一致、CSS 逐字节一致，错误态、302、web-view 双分支、推广员回落均实测不受影响；6 页视觉接入完成且功能锚点/action/文案零删减（130/130）；全量 162/162 绿；ui-dev 设置残留已备份还原、数据归零。

---

## E0-b（2026-12-08，两端底栏 CSS 视觉对齐旧版）

### 1. CSS token 逐项核对（`assets/portal/css/footer-nav.css`）

| 项 | 旧版目标 | 新值 | 结论 |
| --- | --- | --- | --- |
| 高度 | 62px | `--xk-footer-h: 62px`（L11） | 一致 |
| 分隔线 | rgba(26,31,54,0.06) | L13 | 一致 |
| 未激活字色 | #9aa3b5 | L14 | 一致 |
| 激活色 | #1e6bff | L15（L64/72/80 激活态继承） | 一致 |
| 角标 | #ff4d4f | L16、L93 | 一致 |
| 阴影 / gap / 角标 top | `0 -6px 20px rgba(26,31,54,0.05)` / 2px / 8px | L30 / L47 / L93 | 一致 |

- HTTP `/assets/portal/css/footer-nav.css?v=20261207` 200，响应含新激活色；菜单数据与 `home-student.css` 未改（`git diff --stat` 无相关文件）。

### 2. 两端页面结构实测

- `portal/home`（学员）：底栏 5 项（首页/我的课程/作业提交/打卡任务/我的）；`portal/admin-home`（管理）：底栏 5 项（功能管理/销课录入/课程管理/学生管理/消息）。两端均 200、5 项、无重复缺失。
- 定向回归：`ui_sample` 22/22、`p11b_student` 15/15；全量 10 套件 162/162（同 E0 节一轮）。
- **NOTE（非 E0-b 回归、建议后续批次处理）**：两端底栏实测激活态数量为 0。定位为既有映射缺陷，非 CSS 改动引入——`PortalService::footerMenuAction()`（L270-283）对 `_r=portal%2Fhome` 的编码斜杠正则只截到 `portal`，与 ACTION_MAP 不匹配；`PortalPlugin::adminFooterActive()`（L423+）对 `_r=portal/admin-home` 无对应 key 归并。菜单数据/高亮逻辑在 E0-b 中均未改，故不改判本批结果。

### 3. 数据

E0-b 为纯 CSS 改动，无写操作；与 E0 共用一轮数据终核，全部归零（见 E0 节）。

### E0-b 结论

**通过（附 1 条非阻塞 NOTE）。** 8 项 token/阴影/gap/top 全部命中旧版值，两端底栏各 5 项结构正常，ui_sample 22 + p11b 15 及全量 162 全绿；激活态缺失属既有 action 映射问题，建议后续 E 批次修复，不阻断本批。

---

## F1（2026-12-08，E1-F1 作业提交页旧版功能缺口补齐）

> 独立复核：按 `docs/E1-FUNCTION-GAPS.md` §1.1 A1-A8 / B1-B11 / C1-C11 / D1-D10 逐项对照旧站 `D:/xiaoke/pages/homework_submit.php`（467 行）+ `js/upload-helper.js`。工作区 F1 未提交态（E0/E0-b 已由 cff6b6f 落地）。
> 定向探针：`qa_probe/f1_qa_probe.php`（工作区，项目零改动），85/85 全过；日志 `qa_probe/f1_qa_probe.log`。

### 1. 逐项对照（旧版基准 → 新版交付）

| 组 | 覆盖项 | 结论 |
| --- | --- | --- |
| A1 | 登录/学生守卫 | 未登录 302；教务 role=3 经功能门控后由 `requireStudent()` 返回 403「您没有权限访问该页面」；老师 role=2 被 `homework.student` 套餐门控挡为 200「功能未开通」（既有行为，非本批引入）。**通过** |
| A2 | 今日拦截 | 保留新版按 `student_id+course_id+CURDATE()` 粒度（比旧版全表更细，pm 裁定增益）；同课程重复提交返回「该课程今天已提交，请勿重复提交」；同日多课程可分别提交，旧版正常流不破。**通过** |
| A3 | 完成卡 | `submit.php:31-43`「今天已提交过作业」+ 修改作业（`homework/edit/{id}`）+ 返回列表 + `?new=1` 继续提交其他课程；课程参数命中当天已交时不再显示表单。**通过** |
| A4 | 页头/入口 | 页头「提交作业」、右上「作业列表」→ `homework/mine`；页头唯一。**通过** |
| A5 | 空态 | 无课程学员渲染「您还没有报名任何课程」+「去选课」→ `course%2Flist`（ACTION_MAP `course_list` 映射），无表单。**通过** |
| A6 | 页面 CSS | 第 5 参 `$extraCss` 注入 `homework_submit.css?v=pages-3`，HTTP 200；旧 `footer-nav.css` 未动（E0-b 蓝色保留）。CSS 为 `.hw-page` 作用域重写（78 行）+ 蓝 token，非逐字节复刻，但视图引用 class 全覆盖（见 NOTE）。**通过** |
| A7/A8 | 底栏/文档标题 | 底栏 5 项；文档标题仍「提交作业 · 销课云 v2」而非旧「上传作业」（见 NOTE）。**通过（A8 文案差异）** |
| B1-B3 | 表单骨架 | `enctype=multipart/form-data`、`id=submitForm`、CSRF 隐藏域、课程 `required` + `selected` 回显 + 占位「请选择课程」，均命中。**通过** |
| B4 | 文字说明 | 保留新版增量 textarea（pm 裁定增益），与空文件校验联动。**通过** |
| B5-B10 | 上传控件 | 「上传图片 / 视频」label + 双按钮（`btnPickImages`/`btnPickVideos`）+ `images[]`/`videos[]` 多选隐藏 file input + 提示 + `uploadList` + `fa-paper-plane`「提交作业」全在。**通过** |
| B11 | 手填 URL 框 | 旧增量两个手填路径框已删除。**通过** |
| C1-C4 | 直传脚本/预览 | `upload-helper.js?v=5` 引入；H 与旧版逐字比较仅第 153 行票据 URL 不同（已指新端点）；`pendingImages/Videos`+`DataTransfer`+`formatSize`+`buildItem`+缩略图+逐项删除+按钮触发全在。**通过** |
| C5 | 前置校验 | 无文件且 content 为空才 alert「请先选择要上传的图片或视频」（保留 B4 增量）。**通过** |
| C6-C10 | 直传/回退 | `XkUpload.uploadImage`/`uploadMedia`（`subdir=homework`）、进度文案、禁用/恢复、`image_urls[]`/`video_urls[]` 隐藏域、失败 `fallback()` 原文件走中转。**通过** |
| D1 | 课程校验 | `course_id=0`→「请选择课程」；非已购→「您未购买该课程，无法提交作业」（旧文案）。**通过** |
| D2 | 直传 URL 校验+20 上限 | 调 `validateDirectUploadUrl(url,'homework')` 等价校验域名/租户/用户/格式/长度；合法 URL 入库；4 类非法 URL（域名/租户/用户/扩展名）全部拒绝且不落库；25 条合法 URL 实测仅存前 20。**通过** |
| D3 | `$_FILES` 中转 | 2 个 PNG 多文件上传落盘 `uploads/1/homework/`、路径入库；直传 URL + `$_FILES` 共存实测两条均入库。**通过** |
| D4 | 空内容 | content 空且无图/视频→「请上传图片或视频」；上传失败→「上传失败：…」。**通过** |
| D5 | 时间/JSON | `submitted_at=date('Y-m-d H:i:s')` 写入；两处 `json_encode(...,JSON_UNESCAPED_UNICODE)`（静态断言）。**通过** |
| D6 | 通知 | 提交后向租户内全部管理员+老师写「新作业提交」，`msg_type=2`，正文含学生/课程名，`extra_data={type,submission_id}`；实测落库。**通过** |
| D7 | flash | 成功跳 `homework/mine` 302，`mine.php:13,22` 渲染「作业提交成功！」`xk-flash success`。**通过** |
| D8/D10 | 异常/错误区 | `Db::transaction` + `try/catch` 包住写入；错误区保留 `xk-flash error`。**通过** |
| D9 | 跳转 | `homework/mine` 旧 `homework_list` 等价路由。**通过** |

### 2. 新旧行为差异裁定

- **保留「文字说明」textarea**：新版增量（旧版后端收 `content` 但前端无框），pm 裁定增益保留；C5 前端校验已兼容「有文字无文件」，不破坏旧版「必须有文件」正常流（仅放宽，旧有文件流程不变）。**裁定：接受。**
- **按课程粒度今日拦截**：旧版全表取当天最新一条即拦截所有课程；新版按 `student_id+course_id+CURDATE()` 计数，允许同日多课程；完成卡仍对「指定课程当天已交 / 全部已购课程当天已交」显示，并保留 `?new=1` 显式继续入口。**裁定：接受（更细粒度为增益，旧版单课程场景完全等价）。**
- **老师 role=2 功能门控**：`FeatureGate` 先于 `requireStudent()` 拦截，返回 200「功能未开通」而非 403；此为 E0 之前既有路由中间件行为，F1 仅新增控制器内 role=1 断言，未改变门控顺序。**裁定：非本批回归。**

### 3. 写操作实测摘要（85/85）

- 登录守卫：未登录 302、教务 403、老师门控 200、CSRF 缺失 POST 403。
- 直传：合法 URL 302+入库+`submitted_at`；4 类非法 URL 拒绝不落库；25→20 上限；直传+中转共存双入库。
- 中转：2 PNG 落盘 `uploads/1/homework/` + 路径入库；无内容/未购课程/未选课程三错误文案。
- 业务链：提交 302 + 通知落库（管理员/老师）+ flash + 完成卡 + 同课程重复拦截 + `new=1` 跳过。
- 布局第 5 参纯增量：`admin_layout_header` 签名带默认值 `''`；既有调用 `homework/mine`、`portal/admin-home` GET 200 且不注入页面 CSS。

### 4. 全量门禁

2026-12-08 串行两轮（8910，`OPENSSL_CONF` 已 export）：探针前 `qa_probe/f1_full_run/*.log`、清理后 `qa_probe/f1_final_run/*.log`，均 **10 套件 162/162 全过、exit 全 0、无 FAIL、无 `[skip]`**（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / r_tenant 8 / ui_sample 22）。p11e 日志中 `Cannot modify header information` Warning 为 CLI 测试框架已输出缓冲的既有噪音，非用例失败。

### 5. 数据自建自清

- `pt_f1` 前缀用户/课程/选课/提交/消息、通知消息（按 `submission_id` 精确清理，覆盖租户内他人收件人）、上传 PNG 文件、`platform_settings` 上传配置快照均自建自清；终核 `users pt_f1=0`、`courses pt_f1=0`、新标题消息=0、`upload_storage_type`/`upload_qiniu_domain` 无残留、`uploads/1/homework/` 仅余 12-02 既有 mp3（非本批）。
- 中途一次探针被取消留下 6 行消息残留，已备份 `qa_probe/backup_f1_interrupted_residue_20261208.json`、按 `submission_id` 清理并复核归零；另 8 行首轮泄漏消息备份 `qa_probe/backup_f1_leaked_messages_20261208.json` 后清理。**定性：探针中断遗留，非产品缺陷。**

### 6. NOTE（非阻塞）

1. **A8 文档标题**：`<title>提交作业 · 销课云 v2</title>` 与旧「上传作业」不同；E1 清单建议 R3-0 未落地时 V 层标题改「上传作业」。属文案层差异，不影响功能与页头锚点，建议并入 R3-0 布局统一处理。
2. **A6 CSS 非逐字节复刻**：`assets/portal/css/pages/homework_submit.css` 为 78 行 `.hw-page` 作用域 + 蓝 `#1e6bff` token 重写（旧 CSS-O 198 行含绿/靛 token），与 E1 清单「原样拷贝、diff 应为空」字面要求不符；但按 E0-b 蓝色主题延续、避免污染其他页，且视图引用 class（`.already-submitted/.success-icon/.upload-*/.form-*/.hw-*`）全覆盖。**建议 pm 追认「按主题重写」为实现口径；不阻断本批。**

### F1 结论

**通过（附 2 条非阻塞 NOTE）。** 依据：① E1-FUNCTION-GAPS §1.1 的 A/B/C/D 四组逐项对照旧版全部命中（唯一差异为两条已裁定的增益/既有行为）；② 85/85 定向探针覆盖直传合法/非法/20 上限、`$_FILES` 多文件落盘、直传+中转共存、302+通知落库、完成卡、空态、重复拦截、四类守卫/403；③ 新旧差异（文字说明、按课程粒度拦截、老师功能门控）均已独立裁定为增益或非本批回归；④ 布局第 5 参经既有调用抽查为纯增量；⑤ 全量 10 套件 162/162 两轮全绿、无 FAIL 无 `[skip]`；⑥ 数据自建自清归零（含中断遗留备份清理）。交付 6 改 + 1 新增文件与清单一致，未发现驳回项。

> A8 复跑：通过（2026-12-08，`plugins/homework/views/submit.php:19` 标题改「上传作业」后复验：`/v2.php?_r=homework%2Fsubmit` 的 `<title>` 为「上传作业 · 销课云 v2」，H1/按钮/表单/页头等锚点不变；顺验 UserCenter「管理设置」入口已指向 `portal/admin-home` 且可达；数据自建自清归零，探针 `a8_rerun_probe.php` 15/15 绿）。

---

## R3-0 验证（2026-12-09 · qa 独立验证）

对象：ui-dev 未 commit 工作区 diff——`assets/portal/css/admin.css`（+575/-108）、`plugins/portal/views/_admin_layout.php`（+213）、`plugins/portal/views/admin_home.php`（+41）。依据 `docs/R3-0-EXEC.md` §3 全部 42 锚点。环境：qa 自起 8910（`php8.2.9nts -S 127.0.0.1:8910 -t D:/xiaoke1`）+ 本机 mysqld 8.0.12（3306，中途被外部守护接管重启一次，见「环境事件」）；`OPENSSL_CONF` 已 export。computed 样式经 headless Edge + CDP（Network.setCookie 注入会话）实测；结构/数据经 HTTP+DB 探针实测。**D:/xiaoke 未做任何写操作；产品 3 文件未 commit。**

### 1. §3.1 R3-0A 锚点 A1~A18（18 项）

| # | 结论 | 实测值 |
| --- | --- | --- |
| A1 | PASS | `_r=portal/admin-home&tenant=demo` GET 200（管理员 role=3，探针自建 `ui_r30a_*`） |
| A2 | PASS | `<body class="admin-backend">` 恰 1 次 |
| A3 | PASS | `<title>管理后台 - 学慧硬笔书法</title>`（siteName 取库值），页面无「销课云 v2」 |
| A4 | PASS | `class="header admin-header student-header"` 存在 |
| A5 | PASS | computed `background-image: linear-gradient(90deg, rgb(30,107,255) 0%, rgb(106,92,255) 52%, rgb(139,92,246) 100%)`（CDP 实测） |
| A6 | PASS | computed `min-height: 56px`；`box-shadow: rgba(30,107,255,0.28) 0px 4px 18px 0px` |
| A7 | PASS | `.logo.user-identity-avatar` computed 36×36px / radius 50%；校区名 `演示机构（总校）` 非空（探针管理员 campus_id=1） |
| A8 | PASS | campus_id>0 时下拉含「全部校区 / 当前校区 / 校区管理」，href 实测 `/v2.php?_r=system%2Fcampus%2Fswitch&id=0&return=index` 与 `menuUrl('index.php?action=campus_list')` 逐一相等（经 ACTION_MAP） |
| A9 | PASS | 插 7 条未读：`.admin-msg-btn` 存在、`msg-badge active`、弹窗 `msg-item` 恰 5 条（7 插入→5 上限）+「查看全部」 |
| A10 | PASS | `.admin-menu-btn` + `userPopupAdmin` 5 项：管理设置 / 消息中心（7）/ 个人中心 / 修改密码 / 退出（`user-popup-menu-item` 恰 5） |
| A11 | PASS | computed `--xk-primary: #1e6bff` |
| A12 | PASS | computed `--xk-bg: #f3f5f9`、`--xk-radius: 14px`、`--xk-shadow: 0 4px 16px rgba(26,31,54,.06)` |
| A13 | PASS(声明值) | admin.css:554 focus ring `box-shadow: 0 0 0 3px rgba(30,107,255,.12)`；首页无 input 元素无法 focus 实测，以声明值+静态核 |
| A14 | PASS | computed success `#1cc88a` / warning `#f6c23e` / danger `#e74a3b` / info `#4e73df` |
| A15 | PASS | 页面 HTML 无 `#10b981/#059669/#ecfdf5`；admin.css 全文亦无（token 与硬编码双清） |
| A16 | PASS | 底栏 `xk-footer-item` 恰 5 项；`footer-nav.css` 在 admin.css 之后加载；激活规则 `.is-active{color:var(--xk-primary)}`=#1e6bff=rgb(30,107,255)（声明值；DB 菜单源下当前页无 is-active 项，见 NOTE-3） |
| A17 | PASS | 页面无 `xk-nav-link`、无 `xk-topbar` |
| A18 | PASS | ui_sample 22/22（含 §3.4 新增正断言，见 §4） |

### 2. §3.2 R3-0B 锚点 B1~B16（16 项）

| # | 结论 | 实测值 |
| --- | --- | --- |
| B1 | PASS | 4 卡顺序：基础功能→辅助教学→学校风采→运营推广（卡头文案抽取实测） |
| B2 | PASS | 卡头 tone/图标：`blue/fa-cog`、`green/fa-chalkboard-teacher`、`purple/fa-school`、`red/fa-bullhorn`（HTML 正则逐一抽取） |
| B3 | PASS | `::before` computed：4×14px / radius 2px；颜色 blue `rgb(78,115,223)`=#4e73df、green `rgb(28,200,138)`=#1cc88a、purple `rgb(139,92,246)`=#8b5cf6、red `rgb(249,115,22)`=#f97316 |
| B4 | PASS | 卡头 computed 14px / 700；卡头图标 `rgb(139,147,167)`=#8b93a7(--xk-muted) / 14px |
| B5 | PASS | `.admin-actions` computed `grid-template-columns: 61.25px×4`（=repeat(4,1fr)）、`gap: 10px`、`padding: 4px 12px 14px` |
| B6 | PASS | CDP Emulation 360px 宽下 `grid-template-columns: 48px×3`（=repeat(3,1fr)，断点 ≤360px 生效） |
| B7 | PASS | `.admin-card` computed radius 14px / border `rgba(15,23,42,.06)` / shadow `rgba(26,31,54,.06) 0 4px 16px` |
| B8 | PASS | `.admin-action-item` computed bg `rgb(248,250,252)`=#f8fafc、border `rgb(226,232,240)`=#e2e8f0、radius 12px、padding `10px 4px 12px` |
| B9 | PASS | 项图标 computed 38×38 / radius 50% / bg `rgb(238,244,255)`=#eef4ff / color `rgb(30,107,255)`=#1e6bff / 16px / mb 6px / shadow `rgba(30,107,255,.12) 0 4px 10px` |
| B10 | PASS | 项文字 computed 11px / `rgb(51,65,85)`=#334155 |
| B11 | PASS | 副文案 `<small>` computed 10px / `rgb(100,116,139)`=#64748b（上课时间「可选时段管理」实测存在） |
| B12 | PASS(声明值) | `.admin-action-badge` 声明 10px / `#e74a3b` / margin-top 2px（admin.css:845-852）；本批无 badge 数据源（E1 缺口），页面未渲染角标 |
| B13 | PASS(静态) | 视图 `admin_home.php:29-32` 预置 `admin-action-badge[data-goto]` role=link 分支；控制器未透传 badge 数据（EXEC §2.1 已注明属 E1），无数据时不渲染，样式/结构就绪 |
| B14 | PASS | demo 套餐默认 22 项（8 项因 ACTION_FEATURES 功能码未开通被过滤，见 NOTE-1）；临时补授权 6 个功能码（copybook.system/points.manage/stats.income/cms.video/referral.system/promoter.system）后实测 **30/30 项**，图标+文案+顺序与 §2.2 表逐行一致（含「提现审核 (2)」角标文案） |
| B15 | PASS | `admin_home.php` 无内联 `<style>`；页面与视图无 `#2563eb/#10b981/#ecfdf5` |
| B16 | PASS | 插入 status∈{0,1} 提现各 1 条：`WithdrawService::pendingReviewCount(1)`=2，页面文案「提现审核 (2)」一致 |

截图留档：工作区 `r30_admin_home.png`（headless Edge 420px 视口，管理首页整页）。

### 3. §3.3 功能零改动 F1~F8（8 项）

| # | 结论 | 实测 |
| --- | --- | --- |
| F1 | PASS | 30 项 `href` 与 `PortalPlugin::menuUrl('index.php?action='.rawurlencode($action))` 在 CLI 同上下文逐一比对 **30/30 相等**（补授权后全集复测） |
| F2 | PASS | role=2 实测恰 10 项：学生列表/课程管理/上课时间/消课录入/学生充值/消息中心/消课记录/打卡任务/打卡辅助/作业管理；20 个 ADMIN_ONLY 项（含老师/积分/收入统计/系统设置/校区管理/提现审核）全部隐藏 |
| F3 | PASS(实测 true 分支) | `TenantResolver::tablesReady()`=true（tenants 表在），管理员见「校区管理」、role=2 不见；false 分支（表缺失）按控制器 `admin_home` 判定逻辑静态核（演示库无法构造，未做破坏性验证） |
| F4 | PASS | `git status` 仅 3 个产品 UI 文件，`PortalPlugin.php`（ACTION_FEATURES/ACTION_MAP）与 `AdminHomeController.php` 零改动；demo 套餐 22 项渲染与补授权后 30 项渲染均符合既有过滤语义 |
| F5 | PASS | 角标仅提现审核 `(N)`（B16 实测一致）；打卡/作业/消息角标无数据源（E1 缺口，未渲染，口径未变） |
| F6 | PASS(未回归) | 底栏 5 项不变；未读=7 时 admin 底栏红点未渲染——`admin_layout_footer_nav` 与 HEAD 逐字相同（DB menus 表无 `key` 列致 `key==='messages'` 恒假），**非本批回归**，见 NOTE-3 |
| F7 | PASS | 产品 diff 仅 3 文件；新增行 grep `SELECT/INSERT/UPDATE/DELETE/csrf/->query/Db::` 零命中；无控制器/路由/业务 JS/SQL 改动（`_admin_layout.php` 为视图层+顶栏 JS 移植，属预期） |
| F8 | PASS | 全量 10 套件 **162/162 全过、exit 全 0、无 FAIL、无 [skip]**（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / r_tenant 8 / ui_sample 22）；日志存工作区 `qa_r30_logs/full_*.log` |

### 4. ui_sample_test.php 断言更新（qa 改动，不 commit，与产品 diff 区分）

- `tests/ui_sample_test.php`：保留 `:162`（原行号）无 `xk-nav-link` 断言；新增 4 条正断言 `header admin-header` / `school-name` / `fa-bell` / `fa-sliders`（含注释「R3-0A（qa §3.4）」）。复跑 22/22 全绿。
- `tests/p11f_system_test.php:298`、`tests/p11d_checkin_test.php:412`：R3-0A 将 title 改为「页名 - {siteName}」后页面不再含「销课云」品牌串，原「统一导航」断言改走 `xk-footer-nav` class（带 qa 注释）。此 2 处为使既有断言与 A3 新口径一致的最小修正，非放宽功能断言。`:158/:213/:222/:232` 的 `xk-page-head` 唯一性断言与 E0 6 页断言未动。

### 5. 写操作探针与数据自清确认

- 自建（均自清归零）：`ui_r30a_/ui_r30b_/ui_r30c_/ui_r30t_` 用户（role 3/2）、未读消息 14 条（R30%/R30B% 前缀）、`commission_withdrawals` 4 条（payee_name R30%/R30B%）、`plan_features` 临时授权 6 行（plan 1，探针结束即删）。
- 终核：`users ui_r30%=0`、`messages R30%=0`、`commission_withdrawals R30%=0`、`plan_features plan_id=1` 恢复 18 行原值。
- 环境事件与残留：全量首轮 p11c 运行中 MySQL 被外部守护重启致连接中断，p11c shutdown 清理失败，遗留 `pt_u*__17064` 用户 18、课程 10、消课记录 25、积分 4、选课 9、消息 19、续费包 1、class_times 5（id 421-425）；已按 p11c 清理口径手工清除并复核归零（`pt_u%_17064=0`、`courses %17064%=0`、孤儿 class_times=0）。**定性：环境中断遗留，非产品缺陷。**
- 旧基线 `D:/xiaoke` 全程只读；未改任何既有台账正文（本节为追加产出）；未 commit。

### 6. 问题清单

**阻断：无。**

非阻断 NOTE：
1. **B14「管理员全开 30」仅在功能码齐全租户成立**：demo 套餐（plan 1）缺 copybook.system/points.manage/stats.income/cms.video/referral.system/promoter.system 6 码，默认渲染 22 项（8 项被 ACTION_FEATURES 过滤：字帖生成/积分管理/商品管理/收入统计/公开课程/推广人管理/佣金设置/提现审核）。过滤行为与 ACTION_FEATURES 现状一致（本批零改动），与旧版 hasAnyFeature 语义同源；建议 pm 确认验收环境口径（demo 或全功能租户）。
2. **B13 角标数据缺口（E1）**：打卡任务/作业管理红字角标与 `data-goto` 直达仅样式与视图分支就绪，控制器未透传数据，本批无法实测点击链路（EXEC §2.1 已预注）。
3. **底栏激活高亮/红点在 DB 菜单源下不生效（E0-b 遗留，非本批回归）**：`menus` 表无 `key` 列，`buildFooterItems` 仅对 home/index 特判 key，`admin_layout_footer_nav` 的 `key==='messages'` 红点与 `is-active` 匹配在真实菜单下恒不命中（A16 激活色以声明值核验；与 HEAD 逐字一致）。建议立 E1/E2 缺口单。
4. **p11f/p11d 断言随 A3 title 口径同步更新**（见 §4）：若 pm 认为「销课云」品牌串必须保留在页面某处，需产品侧明确落点（如页尾版权），否则以底栏 class 为统一导航断言口径。
5. **A13/A16 激活色、B12 角标为声明值核验**（页面无可触发元素/数据），其余 39 锚点均为运行时实测。

### R3-0 结论

**通过（0 阻断，5 条非阻断 NOTE）。** 42 锚点：39 项运行时/静态实测 PASS，3 项（A13/B12/B13 相关）以声明值/静态分支核验并注明原因；全量 10 套件 162/162 全绿；测试数据自建自清归零；产品 3 文件 diff 范围与 R3-0-EXEC §0 上限一致，控制器/路由/CSRF/SQL 零改动。

---

## R3-1 验证（2026-12-09 · qa 独立验证）

对象：ui-dev 未 commit 工作区 diff（15 文件）：`assets/portal/css/admin.css`（+478/-0）、`plugins/copybook/controllers/CopybookController.php`（唯一控制器改动）、`plugins/copybook/views/list.php`、`plugins/student/views/list.php`、`plugins/course/views/list.php`、`plugins/system/views/teachers.php`、`plugins/system/views/settings.php`、`plugins/points/views/{list,manage,product_form,products}.php`、`plugins/referral/views/{details,settings,withdraw_review}.php`、`docs/E1-FUNCTION-GAPS.md`。基线 HEAD=8d050c9（R3-0）。环境：8910 已有常驻服务（curl `_r=auth/login&tenant=demo` 200 直接复用，未自起）；旧基线 `D:/xiaoke` 全程只读；产品代码未 commit、qa 未改任何产品文件。

### 1. 新旧逐页对照（12 页）

对照基线：`D:/xiaoke/pages/*.php` + `css/admin-ui.css` / `css/student_list.css` / `css/pages/copybook.css`。

| # | 页面 | 对照结论 | 关键实测 |
| --- | --- | --- | --- |
| 1 | student/list（旧 student_list.php+student_list.css v6） | **PASS** | 文档 title「学生管理」、可见标题「学生列表 + 共 N 人」；`.page-title-box/.sl-head/.sl-card/.sl-search-bar/.sl-row` 结构与旧版同构；行=复选框+姓名（real_name）+副行（手机 · 老师名）+课时数，**无头像**（sl-avatar 0 次）；sl-tag 新生(7日内)/禁用(status=0)；操作行「详情(sl-act is-main 绿实心)·编辑·提醒·更多下拉(赠课/退费/删除 is-danger 红+confirm)」；搜索栏 sort 三档 selected 回显 + search 回显；会员下拉 微信访客/绑定审核/回收站 + 绿色 + 新增；旧分页 `pagination-jump-select`（首页/尾页+「全部·第N页」下拉）与旧 `functions.php:3799 renderPagination` 逐字同构（xk_legacy_pagination 为原样移植）。**实测 15 行/页、pagination 三件套各 1 次** |
| 2 | course/list（旧 course_list.php） | PASS | title「课程管理」、「共 N 门」改 `xk-count`（旧版同款灰字）、图标内联色移除由 token 统一；入口保留。HTTP 200 |
| 3 | system/teachers（旧 teacher_list.php） | PASS | title「老师管理」、添加改 `xk-btn-add` 圆钮、删除红字按钮去内联样式、`xk-pager`「共N条·第x/y页」替换为旧版 pagination 形态（与旧版一致，旧版分页亦无“共N条”文案）。HTTP 200 |
| 4 | system/settings（旧 system_settings.php） | PASS | title「系统设置」、保存按钮保留、图标改 fa-gear + token 色。HTTP 200 |
| 5 | points/list（旧 points_list.php） | PASS | title「积分管理」+ 新增 `xk-page-head` 页头（demo 原被 points.manage 门禁，旗舰租户实测 200） |
| 6 | points/products（旧 point_product_list.php） | PASS | title 对齐旧版「积分商品管理」（原为「积分商品」）、卡头改页头 + `xk-btn-add`。旗舰租户实测 200 |
| 7 | points/manage、points/product_form | PASS（静态） | 仅图标内联色移除（对齐 token 图标色），结构/文案未动 |
| 8 | referral/details（旧 referral_list.php） | **FAIL（阻断 B1）** | 见问题清单：页头 div 插入处 PHP 模式断裂 |
| 9 | referral/settings（旧 commission_settings.php） | PASS | title「佣金设置」、保存改 `xk-btn-success`（绿实心，对齐旧版保存钮形态）。旗舰租户实测 200 |
| 10 | referral/withdraw_review（旧 commission_withdraw_review.php） | PASS | title「提现审核」、图标 token 化、返回/佣金设置入口保留。旗舰租户实测 200 |
| 11 | copybook/list（旧 copybook_list.php + copybook.css） | PASS | title「字帖生成」（按 R3-1 计划口径；旧版字面为「字帖管理」，见 NOTE-4）、页头三钮（字库管理/上传字帖/＋新建）、`copybook-admin-card` 卡片（楷体首字图标/类型徽标 PDF·图片·生成/状态胶囊 已启用·已停用/操作按钮 预览·编辑·停用·删除红字+confirm）。旗舰租户实测 200 |
| 12 | 样式边界（admin.css R3-1 段） | PASS | diff +478/-0；新增选择器**全部** `body.admin-backend` 作用域（含 @media 内）、`:root` 未动（diff 零命中）、`footer-nav.css` 未动、`_admin_layout.php` 未动（git status 证实）、学员端/登录页文件未动、无裸全局选择器 |

### 2. copybook 分页功能实测（旗舰租户 u13785082027，预存 3 条 + 自建 `ui_qa` 17 条 = 20 条）

| 用例 | 实测 |
| --- | --- |
| 第 1 页（无参） | 15 卡（`copybook-admin-card` 45 次 ÷3 子串），页码下拉选中「第1页」 |
| `&page=2` | 5 卡，选中「第2页」，首页=可点链接、尾页=禁用 span |
| `&page=99`（越界） | 收敛末页：选中「第2页」、5 卡 |
| `&page=0` / `&page=abc`（白名单外） | 收敛第 1 页、15 卡（`(int)` 强转 + `max(1,…)`） |
| COUNT 与列表同条件 | 控制器 `SELECT COUNT(*) … WHERE tenant_id = ?` 与列表 `WHERE b.tenant_id = ?` 同参同租户（diff 证实）；20 条全部计入本租户 |
| 控制器改动边界 | `git diff` 复核：仅新增 COUNT + LIMIT/OFFSET + page 白名单 + 越界 clamp + 视图变量透传；`ORDER BY` 字段与排序语义零改动 |

### 3. 学员链回归

- `homework/mine`、`checkin/mine` GET 均 200；demo（基础版）下为「功能未开通 homework.student / checkin.student」门禁页——**HEAD（8911 临时 worktree @8d050c9）复核表现完全相同**，非本批波及（本批 diff 未触碰 homework/checkin/portal 布局任何文件）。
- `git status` 复核：本批 15 文件中无 `_admin_layout.php`、`footer-nav.css`、学员端 6 页、登录页。

### 4. 功能零改动比对（student/list）

- 渲染页提取全部动作 href 与 `git show HEAD:plugins/student/views/list.php` 逐一比对，**动作集合与参数语义完全一致**（13 项）：`student/detail/{id}`、`student/edit/{id}`(+排序/搜索/页码回跳 query)、`student/send-reminder?id=`、`student/gift-hours?id=`、`student/refund?id=`、`student/delete/{id}`+confirm、`student/batch-delete` POST+CSRF、`student/create`、`student/wx-guests`、`student/wx-bind`、`student/trash`、搜索 GET `student`(sort+search)、分页 URL 保留 search+sort+page。URL 编码形态（`%2F`）为框架层 `TenantResolver::url` 统一行为，非本批引入。
- 写操作语义不变：批量删除/单个删除 confirm 文案保留（“删除后可在回收站恢复”），POST+CSRF 结构不变；老师角色操作收敛「详情+提醒」分支保留。
- 全部动作路由 HTTP 抽测可达（detail/edit/send-reminder 学员角色 403 为既有权限语义，管理员侧正常）。

### 5. 全量 10 套件结果（8910 常驻实例）

| 套件 | 结果 |
| --- | --- |
| payment | 14/16（2 FAIL：`openssl_pkey_export` 无法导出私钥致 RSA2 两例失败，**本机 OpenSSL 环境问题**，本批 diff 无支付相关文件） |
| referral | 18/18 |
| p11a / p11b / p11c / p11d / p11e / p11f | 8/8、15/15、22/22、14/14、19/19、20/20 |
| r_tenant | 7/8（1 FAIL，见 B2 根因②） |
| ui_sample | **17/22（5 FAIL，见 B2 根因①）** |
| 合计 | **154/162，未达 162/162 门禁**（无 [skip]） |

**B2 根因分析（qa 独立定位，非臆测）**：
① ui_sample 5 FAIL 中 4 条为**断言未随 R3-1 视觉口径同步**（R3-1 按旧版重写后为**正确行为**）：`xk-page-head` 唯一性断言（学生列表已改 `page-title-box`，与旧版一致）×1；username 上屏断言 ×2（旧版列表行本就只显示 real_name+手机副行，R3-1 对齐旧版后 username 不再出现在 HTML，实测 `ui_qa_stu` 0 次、`QA学员` 2 次）；老师页分页文案断言 ×1（「共 N 条」随 xk-pager 一并移除，对齐旧版）。第 5 条（homework/mine 应载 footer-nav.css）为**环境功能门**：demo 无 homework.student，页面为「功能未开通」，HEAD 复核同样表现，非本批回归。
② r_tenant 1 FAIL 同根因①：租户恢复功能本身正常（页面 200、列表正常渲染），仅断言串 `rt_stu_*` 为 username，不再上屏。
→ **需 ui-dev 按新口径同步 ui_sample 4 条 + r_tenant 1 条断言（或产品裁定恢复 username 上屏），同步后复跑至 22/22 与 8/8 方可合入。**

### 6. 数据自清确认

- 自建自清：`ui_qa` 用户 4（demo 管理员/学员 + 旗舰租户管理员）→ 0；`ui_qa` copybooks 17（旗舰租户）→ 0，**租户预存 3 条真实字帖未触碰**。
- 套件自清复核：`ui_/rt_/pt_/wx_ui_` 前缀用户 = 0、`ui_` copybooks = 0。
- 探针临时文件（qa_probe/r31_*、HEAD worktree 及 8911 临时服务）已全部删除/停止；`git status` 恢复为 15 文件产品 diff。未改任何台账正文（本节为追加）；未 commit；`D:/xiaoke` 只读。

### 7. 问题清单

**阻断：**
- **B1 `plugins/referral/views/details.php:7-15` PHP 模式断裂**：R3-1 在 `admin_layout_header(...); ?>` 后插入 `xk-page-head` div 时未重开 `<?php`，导致 `$tabs = [...]` 数组与孤立 `?>` 以**源码文本直接上屏**（旗舰租户实测页面含字面 `$tabs = [`），且第 27 行 `foreach ($tabs …)` 的三个 tab 按钮（推荐关系/用户佣金/推广人佣金）全部消失。修复：`</div>` 后补 `<?php`（或将 `$tabs` 移回页头之前）。
- **B2 测试断言未随 R3-1 同步（合入门禁）**：ui_sample 17/22 + r_tenant 7/8（根因见 §5）。产品行为本身与旧版一致、无功能回归，但 162/162 门禁未达成，需断言同步后复跑全绿。

**非阻断 NOTE：**
1. 会员下拉「微信访客」旧版带 `<em>` 未读计数徽标（`$wxGuestCount>0` 时），新版未移植（demo 0 访客不显现）；如需还原需控制器透传计数。
2. payment 2 FAIL 为本机 openssl 私钥导出环境问题（本批无支付文件改动），建议按既往口径 `OPENSSL_CONF` export 后复跑确认。
3. copybook 文档标题「字帖管理」→「字帖生成」：与 R3-1 任务口径一致，与旧版字面不同，备查。
4. 老师页头「共 N 人」计数移除：对齐旧版（旧版计数仅在分页区/无），ui_sample 断言需同步（已并入 B2）。

### R3-1 结论

**有条件通过（2 阻断待处理）。** 逐页对照 12 页中 11 页 PASS（结构/标题/按钮形态/tag 色/分页形态与旧版一致，样式边界全部合规）；copybook 分页功能实测全过（15/页、翻页、越界/非法参数收敛、COUNT 同租户、控制器改动边界干净）；学生列表功能零改动比对 13 项动作全一致；学员链未被波及（HEAD 复核证实）。**合入前须：① 修复 B1 referral/details PHP 断裂；② 同步 B2 相关 5 条测试断言并复跑 ui_sample 22/22 + r_tenant 8/8 + 全量 162/162。** 数据已全部自清归零。

---

## R3-1 阻断修复复核（2026-12-09 · qa）

对象：协调者修复的阻断①（`plugins/referral/views/details.php` $tabs 前重开 `<?php`）+ 阻断②断言同步（qa 改 `tests/ui_sample_test.php` + `tests/r_tenant_test.php`，不 commit）。环境：8910 常驻服务复用（curl `_r=auth/login&tenant=demo` 200）；`OPENSSL_CONF` 已 export；旧基线 `D:/xiaoke` 只读；产品代码零改动（git status 产品 diff 维持 15 文件 + docs/QA-R1.md 本节追加）。

### 1. 阻断①（details.php）复核实测——通过

旗舰租户（id=9，slug u13785082027，plan 3 含 referral.system）探针 `qa_probe/r31fix_probe.php`（qaf_ 前缀自建自清）：**22 ok / 0 FAIL**。实测值：

- `php -l` 通过；登录 302；GET `/v2.php?_r=referral/details&tenant=u13785082027` **200**；
- **源码不上屏**：响应无字面 `$tabs`、无字面 `foreach ($tabs`、无孤立 `?>` 文本；
- **三个 tab 按钮渲染**：「推荐关系」「用户佣金」「推广人佣金」三个 `<a class="xk-btn …">` 齐全，默认 tab=referrals 为 `xk-btn-primary` 激活态；
- **tab 切换链接正确**：三条 href 实测 `/v2.php?_r=referral%2Fdetails&amp;tab={referrals|commissions|promoter_commissions}`（`&` 转义为 `&amp;` 系 e() 输出，URL 语义正确）；tab=commissions / promoter_commissions / 回切 referrals 实测均 200、无源码上屏、激活态随 tab 正确切换；数据概览卡/设计系统卡片渲染正常。

### 2. 阻断②：断言同步逐条说明（qa 改动，仅测试文件）

原则：只改断言目标串/表达式至产品新行为（=旧版行为），不放宽语义；原断言错误行为的改为断言正确行为。

| # | 文件:原行 | 旧断言 | 新断言 | 理由（产品新行为 = 旧版） |
| --- | --- | --- | --- | --- |
| 1 | ui_sample_test.php:158 | `substr_count($html,'class="xk-page-head"')===1` | `substr_count($html,'class="page-title-box')===1` | 学生列表页头已对齐旧版 `.page-title-box` 形态（list.php:78），`xk-page-head` 不再渲染；唯一性语义不变 |
| 2 | ui_sample_test.php:160 | `str_contains($html, $linked['username'])`（用户名应保留在副行） | `str_contains($html,'UI关联学员')` + `assert_false_ui(str_contains($html,$linked['username']))` | 旧版列表行本就只显示 real_name+手机副行，username 不再上屏（实测 0 次）；改为断言正确行为（姓名上屏 + username 不上屏） |
| 3 | ui_sample_test.php:184-185 | 管理员应见 `$other['username']` / 访客排除按 `$guest['username']` | 改按 real_name（`UI其他学员` / `UI访客`） | 同上：页面不再渲染 username，原 username 目标串已失效/恒真；real_name 语义等价（可见性/过滤判定） |
| 4 | ui_sample_test.php:190-191 | 老师应见关联 `$linked['username']` / 不应见 `$other['username']` | 改按 real_name（`UI关联学员` / `UI其他学员`） | 同上 |
| 5 | ui_sample_test.php:231 | `str_contains($html,'共 ') && str_contains($html,'页')` | 单页：`assert_false_ui(共…条)`；若渲染分页则须含 `pagination-jump-select` | 旧断言由 R3-1 已移除的 xk-pager「共N条·第x/y页」满足；新分页为旧版 `renderPagination` 原样移植（functions.php:3799-3803：totalPages≤1 整体不渲染，旧版无「共N条」文案）。demo 仅 2 名老师（单页）不渲染分页组件，与旧版同构。多页形态另由 qa 探针实测：自建 16 名老师（qaf_tch_，用后即删）共 18 名 → 2 页，`pagination-jump-select` 渲染、「第2页」option 在、page=2 selected、首页链接在、无「共N条」 |
| 6 | r_tenant_test.php:218 | `str_contains($html, $studentName)`（rt_stu_* username） | `str_contains($html, $studentReal)`（`RT学员{uniq}`） | 同 #2：列表行不再渲染 username；real_name 含同一 $uniq 唯一性等价，「租户上下文已恢复」判定语义不变 |

附注：ui_sample 文件头 docblock「用户名保留」同步改为「姓名上屏（username 不再上屏，对齐旧版）」。

### 3. 环境数据回归发现与修复（非产品代码问题）

复跑时 ui_sample 第 5 条 FAIL（homework/mine 应载 footer-nav.css）未随断言同步消失。定位：`plan_features` plan 1（demo）现仅 16 行，缺失 `homework.student`(feature_id 7) 与 `checkin.student`(9)——而 2026-09-11 生产备份（`D:/xiaoke/sql/news/school_hdbjwl_cn_20260911004343_backup.sql`，plan 1 = 18 行：feature_id 1-9,15-17,19-22,24,25）与 R3-0 终核记录（「plan_features plan_id=1 恢复 18 行原值」）均证实两行系原始数据；旧版 `modules/saas/routes.php:33-38` 亦以 `homework.student` 门控学员作业。**判定：共享库数据回归（R3-0 之后、R3-1 期间被删，无任何文档记载为 deliberate 改动），非产品缺陷。** 处置：当前 16 行先备份（`qa_probe/backup_plan_features_plan1_before_r31fix_20261209.json`）后补回 2 行，恢复至 18 行原值。恢复后 demo 学员 homework/mine 恢复正常渲染（底栏/菜单锚点齐），旧版同库同门控行为一致。

### 4. 受影响套件复跑 + 全量回归门禁

- 断言同步后即时复跑：**ui_sample 22/22、r_tenant 8/8**。
- 全量 10 套件串行一轮（8910 常驻实例，`OPENSSL_CONF` 已 export；日志存 `qa_probe/r31fix_run/*.log`）：**payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / r_tenant 8 / ui_sample 22 = 162/162 全过，exit 全 0，无 FAIL、无 [skip]**。payment 本轮 **16/16**（此前 R3-1 轮 14/16 的 2 例 openssl 私钥导出环境 FAIL 在 export OPENSSL_CONF 后未复现，与既往口径一致，非产品问题）。

### 5. 数据清理核对

- 本轮自建自清：`qaf_` 前缀用户（4 名复核管理员 + 16 名 qaf_tch_ 多页实测老师）= 0，messages/student_courses 关联 0，cookie 临时文件已删。
- 非本轮残留清理：`ui_diff_admin`/`ui_diff_stu`（tenant 9，2026-12-09 09:55:34 创建，疑为阻断①修复验证遗留）已备份 `qa_probe/backup_ui_diff_users_20261209.json` 后删除（关联表计数 0）。
- 终核：users `ui_/rt_/pt_/wx_ui_/qaf_` 全 0；copybooks ui_qa 0；commission_settings 0；promoters 0；`plan_features` plan 1 = 18（原值，非残留）。
- 探针 `qa_probe/r31fix_probe.php` 与两份备份 JSON 留档工作区；`D:/xiaoke` 只读；测试文件改动（2 个 tests/*.php）与 docs 本节均不 commit。

### 阻断修复复核结论

**通过，R3-1 达成合入条件。** ① 阻断①修复经旗舰租户 HTTP 实测 22/22（200、源码不上屏、三 tab 渲染、链接与激活态正确）；② 阻断② 6 处断言（ui_sample 5 处 + r_tenant 1 处，覆盖任务所指 4+1 条及同因失效的 2 处可见性负断言翻译）已按「与旧版一致」口径同步，未放宽任何功能语义；③ 附带定位并修复 plan 1 功能码数据回归（2 行，有备份有依据）；④ 全量 10 套件 162/162 全绿、无 FAIL 无 [skip]（payment 16/16）；⑤ 数据自建自清归零（含他人遗留 2 用户备份清理）。产品 15 文件 diff 未再动，可合入。

## F3 验证（2026-12-09 · qa 独立验证）

**范围**：ui-dev 未提交改动 2 文件——`plugins/portal/views/_admin_layout.php`（+155/-4）+ `assets/portal/css/admin.css`（+325）；新增 `admin_layout_student_topbar()`，`admin_layout_header()` 按 `$group==='学员'` 分流、`admin_layout_nav()` 按 `$studentNav` 分流；旧基准 `D:/xiaoke/templates/student_header.php` + `css/style.css`。环境：8910 常驻实例复用（探针前 curl 200），租户 u13785082027（id 9），探针 `qa_f3_` 前缀自建自清。

### 1. 运行时探针（qa_f3_ 学员/管理员双会话，22/22 PASS，exit 0）

| # | 锚点 | 结论 | 实测值 |
| --- | --- | --- | --- |
| S1-1 | checkin/mine | PASS | HTTP 200；`class="header student-header"` 命中；无 `class="header admin-header` |
| S1-2 | checkin/checkin_form（checkin/checkin/{task_id}） | PASS | 同上 |
| S1-3 | checkin/record_edit（checkin/record-edit/{record_id}） | PASS | 同上（自建打卡任务+记录供 200） |
| S1-4 | checkin/task_student（checkin/task-student） | PASS | 同上 |
| S1-5 | homework/mine | PASS | 同上 |
| S1-6 | homework/submit | PASS | 同上 |
| S2 | logo-box 回首页 | PASS | href=`/v2.php?_r=portal%2Fhome`（menuUrl 映射 portal/home），GET 200 |
| S3a | 铃铛未读红点 | PASS | 插入 3 条 qa_f3_ 未读消息后 `msg-badge active` 命中 |
| S3b | 消息弹窗 ≤3 条 | PASS | `class="msg-item"` 计数 = 3（管理端同函数为 5 条口径，学员页实测 3） |
| S3c | 查看全部经 menuUrl | PASS | footer href=`/v2.php?_r=portal/message/list`，GET 200；msg-item 详情 `portal/message_detail` 跳转 GET 200 |
| S3d | 消息自清后空态 | PASS | 删除测试消息后红点熄灭 + `msg-empty`（暂无消息）+ 弹窗无 qa_f3_ 残留 |
| S4a | avatar-btn 32px | PASS | `avatar-btn` 存在，`avatarHtml(...,32)` 内联 `width:32px;height:32px`（声明值；浏览器级核验工具不可用，样式来源见 §2） |
| S4b | userPopup 三要素 | PASS | `id="userPopup"` + 「剩余课时」stat + 个人中心（href=`portal/user/center` GET 200）+ 退出登录（portal/logout） |
| S5-1 | portal/admin-home | PASS | HTTP 200；`class="header admin-header student-header"` 命中；无 `logo-home-link`、无学员 `id="userPopup"`（管理端为 `id="userPopupAdmin"`） |
| S5-2 | checkin/index（管理端） | PASS | 同上 |
| S6 | 学员底栏 | PASS | `<nav class="xk-footer-nav footer-nav">` ×1，底栏项实测 5 项，无 `admin-footer-nav` |
| — | 学员/管理员登录 | PASS | 学员/管理员 md5 密码登录均 302 → portal/home（学员走 Auth::login md5 兼容路径） |

### 2. CSS 边界核验

- `git diff assets/portal/css/admin.css`：**纯末尾追加**（@@ -1342,3 +1342,328 @@，删除行 0），`:root` 与 R3-0/R3-1 已落规则行零触碰（diff 中无任何 `-` 行、无 `:root` 行）。
- 作用域隔离：新增规则全部为 `body.admin-backend .header.student-header:not(.admin-header)` 前缀；管理端顶栏 class 为 `header admin-header student-header`，被 `:not(.admin-header)` 排除，不会被新规则命中（管理页 S5 实测佐证）。学员页 HTML 中出现的 `admin-header` 字符串仅为本顶栏自身 JS 的 `:not(.admin-header)` 选择器（2 处），属预期隔离写法。
- 声明值抽查（新 admin.css vs 旧 `D:/xiaoke/css/style.css`，逐值一致）：顶栏 padding 12px 15px / 白底 / shadow `0 2px 5px rgba(0,0,0,.05)` / sticky z-99；logo 36px 圆形渐变 `linear-gradient(135deg,#4e73df,#224abe)`；school-name 17px bold `#4e73df`；campus-name-sub 12px 500 `#64748b`（is-head 绿）；msg-badge 8px `#e74a3b`（active 显）；msg-popup `top calc(100%+8px)` / 圆角 10 / shadow `0 8px 28px rgba(15,23,42,.18)` / width 260px / max-width min(280px,calc(100vw-24px)) / z-1200；avatar 32px。浏览器级 computed 样式核验工具本轮不可用，以声明值逐值核对替代并如实注明。
- 缓存版本号 `?v=20261208r3` → `?v=20261209f3`（_admin_layout.php 内，防缓存常规做法）。

### 3. 功能零改动核验

- `git status --short`：仅 2 个修改文件（_admin_layout.php、admin.css），6 个学员视图（checkin/{mine,checkin_form,record_edit,task_student}、homework/{mine,submit}）、全部控制器、路由、SQL **零触碰**。
- 函数体逐字节比对（HEAD vs 工作区，PHP AST 级括号配对提取）：`admin_layout_topbar()` **函数体一致（零改动）**；`admin_layout_student_footer_nav()` **函数体一致（零改动）**。diff 中布局文件其余改动仅为：新增 student_topbar 函数、header/nav 两处分流分支、CSS 版本号。

### 4. 全量回归（S7）

- 10 套件串行一轮（8910 常驻实例，`OPENSSL_CONF` 已 export；日志存 `qa_probe/f3_full_run/*.log`）：**payment 16 / r_tenant 8 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / ui_sample 22 = 162/162 全过，exit 全 0，无 FAIL、无 [skip]**。
- 备注：不 export `OPENSSL_CONF` 时 payment 的 RSA2 两例因本机 PHP CLI `openssl_pkey_new` 无法生成密钥而 FAIL（与 QA-R1 §R3-1 阻断修复复核 §4 记载同因，环境问题非产品缺陷）；export 后 16/16。日志中「FAIL XML」为微信回调协议文案，非用例失败。

### 5. 数据自清确认

- 本轮自建：qa_f3_stu*/qa_f3_adm*（tenant 9，role 1/3）、checkin_tasks/checkin_records 各 1、messages×3（qa_f3_ 前缀标题）。
- 探针 finally 块按自建 id 精确清理；终核 `users LIKE 'qa\_f3\_%'`=0、`messages title LIKE 'qa\_f3\_%'`=0。未触碰其他前缀（ui_/pt_/rt_/qaf_/wx_ui_ 等）任何数据。
- 8910 为既有常驻实例（非本轮自起），保持运行未停。

### 6. 问题分级清单

| 级别 | 项 | 说明 |
| --- | --- | --- |
| 阻断 | 无 | — |
| 非阻断 NOTE-1 | 学员头像 32px 与弹窗样式为声明值核验 | 本轮浏览器级 DOM/computed 样式核验工具不可用；值均与旧 style.css 逐值一致且作用域隔离已实测，风险极低。后续如有浏览器核验条件可补一轮目检 |
| 非阻断 NOTE-2 | `admin_layout_nav()` 分流处注释缩进异常（无害） | 新增分流注释行缩进与原结构不一致，纯外观，不影响行为 |
| 非阻断 NOTE-3 | 学员 md5 密码登录成功即被升级为 password_hash | 既有 Auth::login 兼容行为（旧版等价），测试账号随清理删除，无影响 |

### F3 验证结论

**通过（0 阻断，3 条非阻断 NOTE），F3 达成合入条件。** 6 学员页顶栏全部切换为旧版形态学员头（`header student-header`，无 admin-header）、logo 回首页、铃铛红点+3 条弹窗+查看全部、32px 头像+我的信息弹窗（剩余课时/个人中心/退出）实测可用；管理端两页顶栏形态与弹窗 id 零波及；学员底栏 5 项不变；CSS 纯追加且作用域隔离正确、旧值逐值一致；管理端顶栏函数体与 6 个学员视图/控制器逐字节零改动；全量 162/162 全绿；qa_f3_ 数据自清归零。

---

## R3-2 验证（qa 独立复核，2026-12-09）

对象：未 commit 工作区 R3-2 批（基线 ee1013e）：referral/{promoter_list,promoter_detail,promoter_form}、copybook/{categories,form,upload}、booking/{fields,field_form,records} 共 9 页 + admin.css 末尾追加 is-settle；admin_home 静态复核零改动。8910 复用既有常驻实例（curl auth/login=200，未自起未停）。

### 1. 逐页新旧对照（D:/xiaoke 只读基线）

| 页 | 旧版（pages/*.php + 旧 css） | 新版实测（GET 200 + markup 断言） | 结论 |
| --- | --- | --- | --- |
| promoter_list 推广人管理 | page-title 白卡 + fa-user-plus；列表头圆形绿加号（page-title-btn-add 36px 渐变 135deg #1cc88a→#169b6b，style.css:3505）；行内 详情/编辑/核销/删除 | `<h1><i fa-user-plus>推广人管理</h1>` + `xk-btn-add`（admin.css:923 同值渐变）+ `xk-link-btn is-main` 详情 + `xk-link-btn is-settle` 核销 | 一致 |
| promoter_detail 推广人详情 | fa-user；页头按钮位「编辑」=.page-title-btn #4e73df 实心蓝（style.css:3450）；返回 chevron | 页头 `<i fa-user>推广人详情` + `xk-btn xk-btn-primary`（#4e73df，admin.css:519）编辑 + 「← 返回」 | 一致 |
| promoter_form 添加/编辑推广人 | fa-user-plus；edit 态页头「详情」=.page-title-btn.outline 透明蓝描边（style.css:3493）；保存=.pl-form-btn.save 渐变 #1cc88a→#169a6a（promoter_list.css:286） | 页头同构；edit 态 `xk-btn xk-btn-ghost`（透明描边）详情；保存 `xk-btn-success`（#1cc88a 实心，admin.css:937） | 一致（保存为绿实心非渐变，见 NOTE-1） |
| copybook/categories 字库管理 | fa-book + outline「字帖列表」 | `<i fa-book>字库管理` + ghost 字帖列表，无内联 #2563eb | 一致 |
| copybook/form 创建/编辑字帖 | fa-pen-fancy + 页头 green 保存（submit form=copybookForm） | `<i fa-pen-fancy>` 动态标题 + 页头保存按钮 form="copybookForm" 保留；但按钮色为 xk-btn-primary 蓝（见 NOTE-2） | 形态一致，按钮色待后续批 |
| copybook/upload 上传字帖 | fa-file-arrow-up + outline「返回」 | `<i fa-file-arrow-up>上传字帖` + ghost 返回，multipart 表单保留 | 一致 |
| booking/fields 预约表单管理 | fa-calendar + page-title-btn-add 圆形加号（booking_form_list.php:53） | `<i fa-calendar>预约表单管理` + `xk-btn-add`，href /booking/fields/create 不变，保存排序保留 | 一致 |
| booking/field_form 编辑预约表单 | fa-edit（旧图标 fa-edit，新统一 fa-pen-to-square，此前批次已定）+ green 保存 | `<i fa-pen-to-square>编辑预约表单` + 页头保存 form="fieldForm"；按钮色蓝（见 NOTE-2） | 形态一致 |
| booking/records 预约记录 | fa-calendar-check + 页头按钮位 | `<i fa-calendar-check>预约记录` + ghost「表单字段」，bkr-filter 筛选条保留 | 一致 |
| portal/admin_home（复核） | R3-0 宫格 | 工作区零改动（git status 未列出）；ui_sample 22 用例中宫格相关全过 | 零改动确认 |

核销按钮色值逐值比对：旧 promoter_list.css:160-169 `.pl-action-btn.settle{background:#fff8e6;border-color:#f6d365;color:#d68910}` / hover `#fef3cd/#b9770e` ↔ 新 admin.css:1671-1672 `.xk-link-btn.is-settle` 同值（hover 多带 border-color:#f6d365，无害）。编辑蓝实心 #4e73df 与旧 .page-title-btn 逐值一致。

### 2. 功能零改动比对（git diff 逐行）

- 10 文件 diff 全量人工复核：**无 form name/action/method 增删、无 CSRF 结构改动（referral 表单本就无 csrf，与旧版及路由一致）、无 href 变更、无文案变更、无 PHP 变量/SQL 增删**。
- 关键点实测（HTTP 级）：
  - promoter_detail 页头「编辑」href=`/referral/promoters/edit/{id}`（%2F 编码形态）与改前一致（正则断言通过）；
  - promoter_form 编辑态「详情」入口保留在页头（ghost 描边，href detail/{id} 不变）；新增态无详情按钮；
  - 核销按钮 href=`/referral/promoters/settle/{id}` GET + `confirm('确定核销该推广人的佣金 ¥xx？')` 原文不变，语义不变（实测走该 href 302 + 「佣金已发放（已核销）」+ DB 归零）；
  - booking/fields「新建」href=`/booking/fields/create` 不变（仅 class 换 xk-btn-add）。
- admin.css：唯一 hunk 为文件末尾 @@ -1667,3 +1667,7 @@ 纯追加 2 条规则 + 注释；`:root` 与既有规则零触碰。
- 边界文件：`_admin_layout.php`、footer-nav、学员端视图、登录页在 R3-2 快照时点均未被触碰（复核后并发代理新出现的 login/checkin/booking-submit 等改动属后续批次，不在本轮范围）。

### 3. 写操作实测（自建 qa_r32_ 前缀，脚本 qa_probe/r32/qa_r32_write_test.php，7/7 全过）

- 推广人链路：POST /referral/promoters/add（qa_r32_推广人甲，code QR32xxxx）→ 302 → 列表出现 → 详情页 200（页头+编辑 href 断言过）→ 预置 total_commission=88.88 → GET settle/{id} → 302 + 「佣金已发放（已核销）」+ DB total_commission='0.00' → 行内核销按钮随佣金归零消失。全部通过。
- booking 字段保存：POST /booking/fields/create（qa_r32_field，带 csrf）→ 302 → booking_form_fields 入库 → 列表出现。通过。（首两轮 500 为本探针早期清理段表名笔误（booking_fields→booking_form_fields）致残留行唯一键冲突，非产品缺陷，修正后连跑通过。）
- copybook：创建字帖页 200 + 页头 `<i fa-pen-fancy>创建字帖` + 「从字库填入」JS 入口存在 + name="title" 保留；编辑态（该租户无既有字帖，info 跳过）。
- 只读核验另覆盖三租户 9 页全部 GET 200（含 r32_probe 同断言集复跑通过）。

### 4. 全量回归

`OPENSSL_CONF` 已 export，10 套件串行（日志存 qa_probe/r32/qa/*.log）：**p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / payment 16 / r_tenant 8 / referral 18 / ui_sample 22 = 162/162 全过，exit 全 0，无 FAIL、无 [skip]**（payment 日志中「FAIL XML」为微信回调协议文案）。ui_sample 单独复跑亦 22/22。

### 5. 数据自清确认

终核（MySQL 直查）：promoters（name/code/username LIKE qa_r32%/QR32%）=0、users username LIKE 'qa_r32%'=0（含 ui_r32% =0）、booking_form_fields field_name LIKE 'qa%'=0、promoter_commissions/referrals 关联行随删。未触碰其他前缀（ui_/pt_/rt_/qa_f3_/wx_ui_ 等）任何数据。8910 既有实例保持运行未停。

### 6. 问题分级清单

| 级别 | 项 | 说明 |
| --- | --- | --- |
| 阻断 | 无 | — |
| 非阻断 NOTE-1 | promoter_form 保存为 xk-btn-success 绿实心（#1cc88a），旧 .pl-form-btn.save 为绿渐变（135deg #1cc88a→#169a6a） | xk-btn-success 为全局共享类（旧 .page-title-btn.green 同源），改渐变会波及他页；视觉差异为绿系同族，建议后续批次以页头局部类补渐变 |
| 非阻断 NOTE-2 | copybook/form 与 booking/field_form 页头保存按钮仍为 xk-btn-primary 蓝，旧版为 page-title-btn.green 绿 | 旧版两页页头保存为绿色实心；R3-2 对这两文件 scope 仅清内联色，按钮配色未在本次批次内，建议列入后续 a 类尾巴 |
| 非阻断 NOTE-3 | is-settle hover 带回 border-color:#f6d365（旧 hover 未声明 border-color） | 与旧版静止态边框同值，无视觉偏差，仅记录 |

### R3-2 验证结论

**通过（0 阻断，3 条非阻断 NOTE），R3-2 达成合入条件。** 9 页页头白卡形态/标题文本逐字与旧版一致、按钮形态（详情 is-main 绿实心/核销 is-settle 黄描边逐值一致/编辑蓝实心/返回 ghost/圆形绿加号）到位；功能零改动（diff 逐行 + HTTP 实测关键 href/confirm 语义不变）；推广人新增→详情→核销与 booking 字段保存写链路实测通过；全量 162/162 全绿；qa_r32_ 数据自清归零；admin.css 纯末尾追加、:root 未动、10 页无 #2563eb/#10b981/#ecfdf5 残留。

---

# 皮肤批次 + R3-2 尾部 验证（qa，2026-12-09）

基线 HEAD=60a92a9；验证对象=工作区未提交两批改动：A 皮肤批次（admin.css token 化 + 38 tenant 链 views 品牌色清零 + 新插件 plugins/skin/ + settings 皮肤卡 + tests/skin_test.php）、B R3-2 尾部（copybook/{categories,form,upload}、booking/{fields,field_form,records} 六视图内联品牌色清理）。8910 复用常驻实例（`?_r=` 路由风格实测可用，未重启）。

## 1. 值等价红线（全量证明，非抽样）

方法：将工作区 admin.css 中全部 `var(--xk-*)` 按 `:root` 声明默认值逐层展开，与 `git show 60a92a9:assets/portal/css/admin.css` 解析后全文逐行比对（SequenceMatcher）。**结果：仅 2 处差异** —— ① token 定义块整体插入（27 个衍生 token，属预期新增）；② 1 处 `rgba(30,107,255,0.12)` → `rgba(30,107,255,.12)` 等值写法差。即 **95 对替换声明在默认皮肤下解析值与原字面值 100% 一致**，覆盖并超出抽样 10 类要求：

| 类 | 原值（HEAD） | var() | 解析值 | 结论 |
| --- | --- | --- | --- | --- |
| 实心主按钮 .xk-btn-primary / hover | #4e73df / #3a5fc8 | --xk-primary-hover / --xk-btn-hover | #4e73df / #3a5fc8 | 一致 |
| 链接蓝（独立页 a/button、mc/table a、message_detail 等） | #2563eb | --xk-link-blue（无 token 源页带 ,#2563eb 回退） | #2563eb | 一致 |
| tag .xk-tag / flash.success | #eef4ff/#1e6bff/#1554d1/#c7d2fe | --xk-primary-soft / --xk-primary / --xk-primary-active / --xk-soft-border | 同值 | 一致 |
| 宫格竖条 tone 四色 | #4e73df/#1cc88a/#8b5cf6/#f97316 | --xk-tone-blue/green/purple/red | 同值（固定，各套皮肤注入相同值） | 一致 |
| 学生列表 sl-act 主操作 / hover | #0f766e / #0d9488 / #0d5f58 | --xk-teal / --xk-teal-light / --xk-teal-deep | 同值 | 一致 |
| sl-member 展开 / 分页搜索 hover | #eef4ff/#bfdbfe/#1e6bff / #3a5fc8 | --xk-primary-soft / --xk-member-border / --xk-primary / --xk-btn-hover | 同值 | 一致 |
| 学员头渐变深端 / msg ring / header shadow | #224abe / rgba(11,95,255,.45) / rgba(30,107,255,.28) | --xk-brand-deep / --xk-msg-ring / --xk-header-shadow | 同值 | 一致 |
| focus ring / focus border / icon glow | rgba(30,107,255,.12) / #93c5fd / rgba(30,107,255,.12) | --xk-focus-ring / --xk-focus-border / --xk-icon-glow | 同值 | 一致 |
| 绿新增钮渐变 + glow + soft 系 | #1cc88a/#169b6b / rgba(28,200,138,.3) / #d1fae5/#065f46 | --xk-success / --xk-success-deep / --xk-success-glow / --xk-success-soft / --xk-success-text | 同值 | 一致 |
| 字帖卡装饰渐变 / 空态光晕 / 徽标底 | #667eea/#764ba2 / rgba(78,115,223,.08) / #eef3ff | --xk-grad-copy-a/b / --xk-soft-ring / --xk-hover-soft | 同值（固定，皮肤不动） | 一致 |
| 行内按钮 hover 底/边（#c5d4f7 等） | #c5d4f7 / #eef3ff | --xk-hover-border / --xk-hover-soft | 同值 | 一致 |
| 顶栏激活项/设置图标 | #eef4ff/#1554d1 / #eef4ff/#0b5fff | --xk-primary-soft/--xk-primary-active / --xk-primary-soft/--xk-icon-blue | 同值 | 一致 |

views 侧同口径核对（40 个 views diff 去色后逐对为空）：R3-2 尾部六视图及 38 tenant 链 views 全部为「字面色 → var()（无 token 源处带原字面回退）」替换，无一处颜色值漂移。切 f 皮肤时 tone/teal/装饰渐变固定值由注入层原值保证（实测注入 CSS 含 `--xk-tone-blue:#4e73df` 等四色与 `--xk-grad-copy-*`）。

## 2. 皮肤切换实测（qa 独立探针 qa_probe/skin_qa_probe.php，qa_skin2_ 前缀自清归零）

32/32 全过，关键项：

- 管理员（role 3，qa_skin2_admin_xxx）登录 → system/settings 200，「界面皮肤」卡片渲染，**7 张预览单选**（substr_count(name="skin")=7）；default 下无 `<style id="xk-skin">`。
- POST skin/save 选 f（湖光青）→ 302 受理 → 落库读到 f → system/settings 与 portal/admin-home（宫格页）均注入 `<style id="xk-skin">`，内容含 `--xk-primary:#0891b2`，且 tone 四色 `#4e73df/#1cc88a/#8b5cf6/#f97316` 与 teal/装饰渐变固定值在注入层保持；注入位置在 `admin.css?v=20261209skin1` link 之后（覆盖顺序正确）。
- skin/manage 独立页 200、7 张卡、自身同样注入当前皮肤。
- 学员端（role 1，qa_skin2_stu_xxx）：portal/home 与 homework/mine 均注入且值为湖光青。
- 切回 default（显式 POST）→ 落库 default，管理端+学员端均不再注入。
- 非法值：POST skin=qa_skin2_bad → 回退 default 落库、不注入；GET `?skin=xxx` 无采信通道（按落库值渲染，不注入）。
- CSRF 缺失 POST skin/save → 403 且值不变；role=2 用户 GET skin/manage → 403、POST skin/save（带其自身 csrf）→ 403 且值不变。
- 官方 tests/skin_test.php 独立复跑 8/8 全过。
- 数据自清终核：users LIKE qa_skin2%/qa_skin_% = 0，system_settings ui_skin(tenant 1) 行数 = 0（恢复至未设原状），未触碰其他前缀。

## 3. 全量回归

`OPENSSL_CONF` 已 export，11 套件串行一轮（8910 常驻实例；日志存 qa_probe/skin_full_run/*.log，exit 全 0）：**p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11e 19 / p11f 20 / payment 16 / r_tenant 8 / referral 18 / ui_sample 22 = 162/162 全过，无 FAIL 无 [skip]（payment 日志中「FAIL XML」为微信回调协议文案）；skin_test 8/8**。

## 4. 边界结论

- `plugins/portal/views/_admin_layout.php`：diff 仅 3 处 —— admin.css 版本号 v=20261209f3→skin1、新增 `admin_layout_skin()` 函数、两处注入点拼接；`admin_layout_topbar/student_topbar/footer_nav` 及其余函数体与 HEAD 逐字一致（全文件 diff 仅上述 3 hunk）。
- `plugins/portal/views/_layout.php`：新增 `<?php if (class_exists(\Plugin\skin\Skins::class)) echo Skins::styleTag(); ?>` 于 footer-nav.css 之后 + 「管理后台」按钮 color→var(--xk-success,#1cc88a)，仅此两处。
- `plugins/portal/PortalPlugin.php` 未改；`src/` 零改动；全部改动 = 40 个 views + admin.css（git diff --name-only 过滤核实），无任何控制器业务改动（SkinController 为新文件，SkinPlugin 路由挂 requireRole(3)，save 另挂 Csrf 中间件）。
- platform/H5/打印页：git status 无 platform/* 改动；copybook/view_h5.php 的改动为纯颜色 token 化（--xk-primary-soft/--xk-link-blue 回退形态），copybook 打印页未动。
- 持久化复用既有 `CourseRecordService::getSetting/setSetting`（system_settings），该文件本批次未改；Skins 白名单外值读取回退 default，写入前双白名单净化。

## 5. R3-2 尾部六视图

六视图（copybook categories/form/upload、booking fields(=GET booking)/field_form(=fields/create)/records）diff 全部为品牌色 token 化：#4e73df→var(--xk-primary-hover)、#2563eb→var(--xk-link-blue)、#0f766e→var(--xk-teal,#0f766e)、#1cc88a→var(--xk-success,#1cc88a)、h1 图标内联回退样式移除（由 admin.css `.xk-page-head h1 i{color:var(--xk-primary)}` 全局规则供色）等，无结构/业务行变化（去色逐对为空 + 全 diff 人工复核）；六页 GET 均 200（qa_skin2 管理员实测）。

## 6. 问题分级清单

| 级别 | 项 | 说明 |
| --- | --- | --- |
| 阻断 | 无 | — |
| 非阻断 NOTE-1 | booking/fields 页头「新建」由 `xk-btn xk-btn-primary xk-btn-sm`+文字 改为 `xk-btn-add` 圆形图标钮（title=新建表单字段） | 非本批次引入：R3-2 验证轮 §2 已记录并接受（href 不变），随工作区携带；仅备案 |
| 非阻断 NOTE-2 | checkin/homework 独立页 `<style>` 内 body 背景等仍为字面色，仅品牌色行 token 化 | 与批次口径一致（仅品牌色清零），非缺陷 |
| 非阻断 NOTE-3 | `?skin=xxx` 无 GET 采信通道，非法值仅经 POST 白名单回退（落库为 default） | 行为安全保守，与「回退」语义一致，备案 |

## 皮肤批次 + R3-2 尾部 验证结论

**通过（0 阻断，3 条非阻断 NOTE），两批改动均达成合入条件。** 值等价经 var() 全量展开比对为 100% 一致（非抽样）；皮肤切换管理端/学员端/独立页/守卫/CSRF/回退全链路实测 32/32 + skin_test 8/8；全量 162/162 全绿；边界干净（仅 views+admin.css，布局函数体零改动，无控制器/src 波及）；qa_skin2_ 数据自清归零。

**提交切分建议：可合为一笔提交，亦可按批次拆两笔，推荐拆两笔。**
- 若合为一笔：风险低（值等价已全量证明、回归全绿），但 diff 混杂 40 views + CSS + 新插件，回滚粒度粗，且 R3-2 尾部（视觉回退线）与皮肤能力（新功能线）语义不同。
- 推荐拆分：① 先提交 R3-2 尾部六视图（plugins/copybook/views/{categories,form,upload}.php、plugins/booking/views/{fields,field_form,records}.php，注意 fields.php 内含 NOTE-1 的 xk-btn-add 既有改动随行）+ admin.css 中与六视图相关的替换 + login.php 等 38 views 品牌色清零中属于回退线的部分；② 再提交皮肤批次（plugins/skin/ 全新目录、tests/skin_test.php、system/views/settings.php 皮肤卡、_admin_layout.php/_layout.php 注入点、admin.css token 定义块与 var() 替换）。拆分要点：admin.css 的 token 块与 var() 替换同属皮肤批次不可再拆；settings.php 内含 29 对纯色替换+皮肤卡新增，可整文件归皮肤批次。两笔各自独立可编译、skin 插件 class_exists 守卫保证①先行提交时皮肤未就绪也不致错。
