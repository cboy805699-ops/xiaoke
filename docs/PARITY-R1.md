# PARITY-R1 — 旧版界面还原差异台账（R1 批次）

> 维护人：pm。依据 `docs/CHANGES-P11.md` 第八节「真实界面缺口 14 项」逐项核实产出。
> 原则：功能等价优先（不得删字段/删入口/改状态机；缺失信息补回而不是简化）。
> 状态取值：`待复刻` / `待核对（功能已在，需 UI 对照）` / `不还原（附理由）` / `已通过`。
> 旧站只读；行号以当前 D:/xiaoke 工作区为准。

## 0. 总体结论

14 项缺口经旧站源码逐一核实：

- **确认有真实业务入口、需处理：11 项**（其中 8 项新版已有功能实现、仅缺 ACTION_MAP 登记与 UI 对照；3 项新版存在真实功能缺口：`copybook_upload` 整页、`points_presets_save` 端点、booking 字段页的启停/排序保存）。
- **不还原：2 项**——`copybook_export`（旧站路由表 `index.php:223-230` 根本未登记该 action，`pages/copybook_export.php` 是纯 GD 函数库，实际导出功能在 `copybook_download`，新版 `/copybook/download/{id}` 已复刻）；`upload_settings`（无任何静态入口，仅 footer 高亮别名 `functions.php:3017` 引用；且 G7 已定「告知页暂不下线、平台侧已替代」）。
- **共性缺口**：14 项 action 均未登记 `plugins/portal/PortalPlugin.php` 的 `ACTION_MAP`（已核对全量 128 项映射，无一在列）→ 管理首页宫格/自定义菜单点击这些 action 一律回落旧站 URL。

## 1. 预约域（booking，4 项）

### 1.1 booking_form_list（预约表单管理）— 状态：待核对+补功能
- 旧版：`D:/xiaoke/pages/booking_form_list.php`（144 行）
- 结构：页头（标题+右上「+」新建按钮 L53）→ 表单字段列表卡（排序数字输入、类型徽标、字段名、必填标、启用/禁用徽标、行内启停表单 L97-104、编辑链接 L105、删除表单 L106-110、底部「保存排序」L115）→ 最近预约记录卡（最近 5 条：姓名/电话/状态徽标/时间，「查看全部」L123）。
- 字段：field_label / field_name / field_type / is_required / status / sort_order。
- 状态机：表单字段 status 1 启用 / 0 禁用（行内 toggle POST，无确认弹窗）。
- 守卫：`requireRole([ROLE_ADMIN])`；功能码 `booking.system`（`modules/saas/routes.php:69`）。
- 入口核实：**旧站无任何静态入口**（全库仅自身 redirect 与路由表 `index.php:175`；管理设置宫格 `pages/index.php` 无 booking 项）→ 实际仅经租户自定义菜单（menus 表）或直达 URL 可达。
- 新版：`booking` 插件 `/booking`（fields.php）+ `/booking/fields/*`，守卫 `Auth::requireRole(3)+FeatureGate('booking.system')` 一致。
- 差异：新版列表**缺行内启用/禁用 toggle、缺批量「保存排序」**（`BookingController.php` 无 toggle/sort 路由）；新版字段行删除为 GET 链接（旧版 POST+confirm，复刻时旧版优先）。
- 复刻风险：低。需补 2 个 POST 能力 + UI 按旧版两卡结构还原。

### 1.2 booking_form_edit（添加/编辑表单字段）— 状态：待核对
- 旧版：`D:/xiaoke/pages/booking_form_edit.php`（156 行）
- 结构：页头（保存按钮 L73）→ 字段信息卡：字段名称（hint「用于表单提交时的字段标识」）、字段标签、字段类型 8 种下拉（text/number/textarea/select/radio/checkbox/date/file L51-60）、选项 textarea（select/radio/checkbox 时 JS 显隐 L144-153）、排序、必填 checkbox、状态 radio、提交按钮文案「更新/添加」。
- 校验：字段名称/标签必填；类型不合法报错；错误走页面内 alert-danger（不走 flash）。
- 守卫：ROLE_ADMIN + booking.system。
- 新版：`/booking/fields/create`、`/booking/fields/edit/{id}`（field_form.php）。字段集需逐项对照（尤其 8 种类型与选项显隐 JS、hint 文案）。
- 复刻风险：低。

### 1.3 booking_record_list（预约记录）— 状态：待核对
- 旧版：`D:/xiaoke/pages/booking_record_list.php`（128 行）
- 结构：页头 → 状态筛选条（全部/待处理/已联系/已成交/已失效，L67-69）→ 记录卡列表（姓名标题+状态徽标、电话+提交时间、其余表单字段键值串 L98-104——排除 name/phone/message/姓名/手机号/手机/电话/备注 七个 key、备注行、跟进表单：状态下拉+备注输入+更新按钮）→ 分页（20/页）。
- 状态机：booking_records.status 1→4（待处理/已联系/已成交/已失效），POST update_status 更新 status+remark；**打开页面即把 is_viewed 全部置 1**（L11，隐含行为需复刻）。
- 数据兼容：`normalizeBookingFormData()` 兼容 `{name,phone}` 与 `[{label,value}]` 两种存储（register 注册页写入后者，L83）。
- 守卫：ROLE_ADMIN + booking.system。
- 新版：`/booking/records`（records.php），状态筛选/分页/更新一致；**新版多了「删除记录」路由 `/records/delete/{id}`（旧版无此功能）**。
- 复刻风险：低。决策项：新版新增的删除入口按保守原则建议保留但须在验收单标注为「新版增量」；is_viewed 置 1 行为需确认新版是否复刻。

### 1.4 booking_submit（公开预约提交页）— 状态：待核对
- 旧版：`D:/xiaoke/pages/booking_submit.php`（137 行），经 `modules/saas/index.php:306` 装载（租户站点公开路由）。
- 结构：成功态（对勾+「预约成功！」+返回首页按钮）↔ 表单态（按 booking_form_fields status=1 动态渲染：text/number/textarea/select/date 四类控件；select 特例：字段为「课程/意向课程」时选项取 courses 表课程名，否则取字段 options JSON L94-110；必填星号；提交按钮）→ 空态「预约功能暂未开放」。
- 校验：仅必填非空（「请填写{label}」），错误页内 alert；写入 booking_records form_data JSON（status=1 待处理）。**无需登录。**
- 入口核实：旧站无静态链接（预约试听实际入口在 register.php 注册流程 L299「我要预约试听」），booking_submit 靠直达 URL/二维码触达。
- 新版：`/booking/submit` GET+POST（submit.php/success.php），路由不挂守卫，与旧版一致。
- 复刻风险：低。逐字段对照动态控件与「课程下拉取 courses」特例。

## 2. 推广域（referral，2 项）

### 2.1 commission_settings（佣金设置）— 状态：已通过（2026-12-07，批次 A）
- 旧版：`D:/xiaoke/pages/commission_settings.php`（216 行）
- 结构：页头（页头保存按钮 L102）→ 推荐佣金规则卡：学生推荐奖励（金额/课时 radio + 两个数字输入按类型显隐 + 当前值回显「50元/5课时」+ hint「学生成功推荐新生充值后获得的奖励金额/课时」）+ 老师推荐佣金（金额/比例 radio + 数字输入 + hint「按比例时只取整数元」）→ 佣金规则说明卡（固定金额/增加课时/按比例/触发条件 4 条）。
- 校验：学生固定金额>0 / 课时>0、老师值>0、比例≤100（超限 floor 取整 L34-36）；错误页内 alert。
- 状态机：commission_settings 按 role_type（学生/老师）两行 upsert，字段 commission_type/commission_value/commission_lessons。
- 守卫：ROLE_ADMIN（注意：**旧版仅角色守卫，无功能码**——挂 referral.system 需确认与 demo 基础版行为一致，见 2.2 同项）。
- 入口核实：管理设置宫格 `pages/index.php:1170`（canAccessAction 包裹）+ 提现审核页头「佣金设置」按钮 `commission_withdraw_review.php:88` + 菜单链接选项 `functions.php:2957`。
- 新版：referral 插件 `/referral/settings`（settings.php），P11e 第五批已接 admin_layout。
- 复刻风险：低。重点核对：页头保存按钮、radio 显隐 JS、三条校验文案与 floor 行为、说明卡 4 条原文。

### 2.2 commission_withdraw_review（提现审核）— 状态：已通过（2026-12-07，批次 A）
- 旧版：`D:/xiaoke/pages/commission_withdraw_review.php`（183 行）
- 结构：页头（右上「佣金设置」按钮 L88）→ 四 Tab（待审核(n)/待打款(n)/已处理/全部，带计数 L101-116）→ 流程说明行（L118-119 原文保留）→ 申请卡（金额大字、申请人+电话、状态标签、收款方式/姓名/账号、申请时间、申请备注、拒绝原因、已打款凭证链接+打款时间）→ 待审核卡操作（通过 / 拒绝+原因输入+confirm「确认拒绝并退回余额？」）→ 待打款卡操作（上传凭证 image/*+pdf 必选 +「上传凭证并完结」）→ 分页（20/页）。
- 状态机：WITHDRAW_STATUS 0 待审核→（approve）1 待打款→（complete+凭证）2/3 已打款；reject 退回余额；`reviewCommissionWithdraw`/`completeCommissionWithdraw` 在 `modules/withdraw_helper.php`（凭证 MIME 校验等，referral 插件 P11 前已对齐）。
- 守卫：ROLE_ADMIN。
- 入口核实：管理设置宫格 `pages/index.php:1176`。
- 新版：`/referral/withdraw-review`（withdraw_review.php），P11e 第五批已接 admin_layout。
- 复刻风险：低。重点核对四 Tab 文案与计数、拒绝 confirm 文案、凭证 accept 类型、流程说明原文。

## 3. 字帖域（copybook，4 项，其中 1 项不还原）

### 3.1 copybook_edit（创建/编辑字帖）— 状态：待核对（功能已在）
- 旧版：`D:/xiaoke/pages/copybook_edit.php`（307 行），id=0 时为创建（copybook_list 新增菜单两入口之一 L186）。
- 结构：页头（保存按钮）→ 提示条（A4 竖版/田字格 1.6cm/楷书/页眉「每日一练」+登录二维码说明，L99-102 原文保留）→ 基本信息卡（字帖分类下拉*、字帖名称*、首字示范*：楷体预览大字+输入框 maxlength=2+hint、练习文字*：textarea 楷体+「从字库填入」按钮（确认覆盖弹窗+自动填首字）+「管理字库」链接+汉字计数）→ 排版设置卡（每行格数 2-12、每字练习行数 1-8、排序、A4 规格只读「210 × 297 mm」）→ 发布设置卡（启用/停用 radio+hint「启用后会员可在个人中心『字帖打印』中查看」）→ 底部返回列表+提交。
- 校验：名称/分类/首字（normalize 后取 1 个汉字）/内容非空；cols/rows clamp（L46-47）。
- 守卫：ROLE_ADMIN（+csrfField）。
- 新版：`/copybook/create` + `/copybook/edit/{id}`（form.php）。
- 复刻风险：中。页面大、JS 多（首字预览/计数/字库填入），逐项对照；「从字库填入」交互必须保留。

### 3.2 copybook_char_library（字库管理）— 状态：待核对+补功能
- 旧版：`D:/xiaoke/pages/copybook_char_library.php`（158 行）
- 结构：页头（右上「字帖列表」返回）→ 分类 Tab（初级/中级/高级，badge 配色）→ 当前分类说明条（描述+当前共 N 字）→ 添加汉字卡（textarea 连续多个汉字，去重追加、sort 递增）→ 字库预览卡（格字+悬停删除×+confirm；右上「清空字库」+confirm；底部完整字串行 L152）。
- 状态机：copybook_char_library 按分类增/删/清空。
- 守卫：ROLE_ADMIN + csrfField。
- 入口：copybook_list 页头字库按钮 L74 + copybook_edit「管理字库」L159。
- 新版：`/copybook/categories` + `/categories/add` + `/categories/delete/{id}`（categories.php）。**缺「清空该分类字库」（clear_category）**。
- 复刻风险：低。补清空入口 + 三卡结构/文案对照。

### 3.3 copybook_upload（上传字帖）— 状态：待复刻（新版整页缺失）
- 旧版：`D:/xiaoke/pages/copybook_upload.php`（158 行）
- 结构：页头（返回）→ 上传卡：字帖名称*（maxlength=100）、文件选择（隐藏 input accept 动态切换：「手机文件（PDF）」/「手机相册（图片）」双按钮 + 小程序 web-view 内追加「微信文件选 PDF（推荐）」按钮走 mp_copybook_ticket 票据→wx.miniProgram.navigateTo pdfpick 原生页→回跳刷新 L107-155）、文件名回显、提交校验未选文件 alert、tip 文案两条（PDF≤50MB/图片≤20MB；上传后学生端可见可下载原文件）。
- 状态机：createCopybookFromUpload（`modules/functions.php`）写 type=2 字帖（PDF/图片），旧 copybook_download L37 原样下载逻辑已由新版 `/copybook/download/{id}` 覆盖。
- 守卫：ROLE_ADMIN + csrfField；mp 票据链路依赖 `mp_copybook_ticket`（保留项，不下线）。
- 入口：copybook_list「新增」下拉第一项 `copybook_list.php:178`。
- 新版：**无对应路由/视图**（CopybookPlugin 14 条路由无 upload）。
- 复刻风险：中高。涉及上传函数迁移（uploadFile 旧函数只读复用约束，见 CHANGES-P11 第五节）、MP web-view 判定与票据联动；建议独立小批实现。

### 3.4 copybook_export — 状态：不还原
- 理由：旧站路由表 `index.php` 未登记 `copybook_export`（action 无法到达）；`pages/copybook_export.php` 实为 GD 导出函数库（238 行，无输出），被 `modules/copybook_export.php`/`copybook_download.php:172` 体系使用；实际用户功能「下载 PNG/PDF」已由新版 `/copybook/download/{id}`（P10e，含票据免会话）复刻。无 UI 可还原，不占批次。

## 4. 积分域（points，3 项）

### 4.1 student_points_manage（学员积分管理）— 状态：已通过（2026-12-07，批次 B）
- 旧版：`D:/xiaoke/pages/student_points_manage.php`（367 行）
- 结构：页头（学员名徽标）→ 积分总卡（姓名的积分/总积分）→ 待核销兑换卡（红框，计数；每条：描述/时间/积分 + 核销 confirm + 退回 confirm）→ 商品兑换卡（右上「管理商品」链接；商品网格：图/缺货标/名称/积分/库存；可兑换出表单 confirm「确定兑换…将扣除 N 积分」，积分不足/缺货置灰标）→ 积分调整卡（增加/扣减两块，数量 1-9999/max=当前积分 + 备注 + confirm）→ 积分明细卡（最近 50 条：描述+待核销/已核销/已退回徽标+时间+±分值）。
- 状态机：exchange_status 0 待核销→1 已核销 / 2 已退回；核销/退回发 messages 站内信（MSG_TYPE_EXCHANGE）；退回恢复库存（按 description 正则提取商品名匹配，L124-134）。
- 守卫：ROLE_ADMIN + 功能码 `points.manage`（`modules/saas/routes.php:20`，分发层 `saas/index.php:86` requireActionFeature）；入口 points_list 行内「管理」`points_list.php:104`。
- 新版：`/points/manage/{studentId}` + POST operate（PointsController L70-126 注释与旧版五动作一一对应，含站内信 msg_type=8、按商品名恢复库存）。
- 复刻风险：低。逐卡对照（缺货/不足置灰、confirm 文案、徽标三态）。

### 4.2 point_product_edit（商品添加/编辑）— 状态：已通过（2026-12-07，批次 B）
- 旧版：`D:/xiaoke/pages/point_product_edit.php`（163 行）
- 结构：页头（返回按钮）→ 商品信息卡：名称*、商品图片（现有图预览 + 点击上传 accept=image/*，uploadFile('products')）、所需积分*（min 1）、库存数量*（min 0）、状态下拉（上架/下架）→ 取消/保存按钮（「保存修改/立即添加」）。
- 校验：名称非空、积分>0；上传失败页内报错。
- 守卫：ROLE_ADMIN + 功能码 `points.manage`（`modules/saas/routes.php:51`）；入口 point_product_list 右上「+」L95 与行内编辑 L140。
- 新版：`/points/products/create`、`/points/products/edit/{id}`（product_form.php）。
- 复刻风险：低。对照图片预览/上传文案与两按钮文案。

### 4.3 points_presets_save（自定义积分档位保存端点）— 状态：已通过（2026-12-07，批次 B）
- 旧版：`D:/xiaoke/pages/points_presets_save.php`（35 行）
- 行为：AJAX JSON 端点。守卫 requireLogin+isAdmin（JSON 错误体）；仅 POST；接受 JSON body 或 form；`setPointsPresets()` 写 `system_settings['points_presets']`（JSON 数组，见 `modules/functions.php:275-309`，去重/整数化后落库）；返回 `{success, presets}`。
- 守卫补充：分发层功能码 `points.manage`（`modules/saas/routes.php:47`）+ 页内 requireLogin+isAdmin。
- 调用方：积分管理列表页 `points_list.php:207` 与作业对话页 `homework_chat.php:921`（积分点评档位自定义）。
- 新版：**读侧已有**（`CourseRecordService::getPointsPresets` L94-97，homework/views/chat.php:149 消费），**写侧无端点、points 列表页无档位编辑 UI**。
- 复刻风险：低（单端点 + 列表页编辑入口），但涉及 system_settings 写操作，注意租户隔离与快照测试约定。

## 5. 系统域（1 项）

### 5.1 upload_settings（上传设置告知页）— 状态：不还原
- 理由：① 无任何静态入口（全库仅路由表 `index.php:207` 与 footer 高亮别名 `functions.php:3017`）；② 页面本体只是告知「存储已改平台统一设置」（`upload_settings.php` 30 行，无表单无写操作）；③ CHANGES-P11 第四节 G7 已固化「必须保留（暂不下线）：告知页（无真实配置，平台侧已替代）」。
- 处置：保持旧站页面随平台域归档节奏处理；新框架不建页。如后续管理设置页需要指引，可在 `system/settings` 加一行说明文案（另立决策，不属本批）。

## 6. 决策记录（协商栏）

| # | 事项 | 决策 | 依据 |
| --- | --- | --- | --- |
| R1-D1 | copybook_export / upload_settings 不还原 | 不还原，理由见 3.4 / 5.1 | 旧站无可达入口或页面为纯函数库/告知页；G7 已固化 |
| R1-D2 | booking_record_list 新版多出的「删除记录」入口 | 待与 ui-dev/qa 协商；保守方案=保留并在验收单标注「新版增量」 | 旧版无删除；删除为破坏性操作，不得静默引入或静默去除 |
| R1-D3 | booking_form_list 行内启停/保存排序、字库「清空」、points_presets_save 端点 | 属「删入口/删功能」类缺失，必须补回（不是简化） | 功能等价优先原则 |
| R1-D4 | commission_settings 守卫挂 referral.system 与否 | 旧版仅 requireRole(ADMIN)、无功能码；新版若加 FeatureGate 需确认基础版租户不被 403 挡（同 copybook.system 的 P10e 处理先例） | 守卫不因视觉调整放宽，也不因迁移收紧 |
| R1-D4a | R1-D4 落地（ui-dev，批次 A 执行记录，待 pm 复核）→ **验收通过（2026-12-07，批次 A 终验）**：实际 git diff 与本条执行记录一致（`ReferralPlugin.php` /settings、/withdraw-review GET+POST 仅 `Auth::requireRole(3)`，/details 单独保留 referral.system；`PortalPlugin.php` ACTION_MAP 补两映射且未进 ACTION_FEATURES；`ReferralController.php:321` 补 flash 同旧版 session 键）。qa 独立验证 18 项对照一致、ACTION_MAP 落新路由、清残留后全量 162/162、探针 44/44（详见 QA-R1.md 批次 A）。复核时发现台账 2.1/5.1 引用行号 `functions.php:2957/3017` 实为 3116/3176（漂移，不影响决策，已核实功能存在） | 实测 demo（基础版）管理员访问 `/referral/settings` 返回「功能未开通 referral.system」提示页，坐实「迁移收紧」；已将 `ReferralPlugin` 中 `/settings` 与 `/withdraw-review` 路由守卫改为仅 `Auth::requireRole(3)`（referral.system 功能码交由 `PortalPlugin::canAccessAction` 入口层表达，同 copybook.system P10e 先例）；`/details` 不在台账范围维持原守卫；`ACTION_MAP` 补登两项且不进 `ACTION_FEATURES`（旧版无功能码）。老师角色实测 403，管理页功能码过滤语义不变 | 实测 + 台账 2.1/2.2 守卫记录 |
| R1-D5 | 批次 B 积分域守卫码漂移裁定：新版管理侧路由统一挂 `points.shop` 且三 action 未进 `ACTION_FEATURES`，旧版挂 `points.manage`（`routes.php:20/46/47/50/51`） | **裁定：需补丁，改挂 `points.manage` 并将三 action 补进 `ACTION_FEATURES`（`['points.manage']`）。** → **验收通过（2026-12-07，批次 B 终验）**：git diff 复核与本条裁定一致（`PointsPlugin.php` $manage 改挂 points.manage、$presetsGate 同码覆盖 /presets/save GET+POST；`PortalPlugin.php` ACTION_MAP 补三映射、ACTION_FEATURES 三项挂 `['points.manage']`；学生侧 /shop、/shop/exchange 守卫未动，ACTION_FEATURES 中 points_shop/points_record 保持 `['points.shop']`）。qa 独立验证 19 项对照一致（详见 QA-R1.md 批次 B）、R1-D5 专项实测坐实码独立性（demo 管理员被 points.manage HTML 挡、临时单授 points.shop 后 manage 仍挡且 canAccessAction 两码互不牵连、学生侧 shop 200/manage 403）、写操作 69/69（msg_type=8、库存守恒）、全量 162/162 exit 0。3 条记录性偏差（404 措辞/reference_id 增益/UPDATE 附 tenant 收紧）经 pm 复核定性为「错误路径/纯增益/等价收紧」，均不破坏旧版正常行为，不驳回 | 依据（2026-12-07 只读核实）：① 旧版证据——`modules/saas/routes.php:20`（student_points_manage）、`:47`（points_presets_save）、`:50/:51`（point_product_list/edit）、`:46`（points_list）均挂 `points.manage`，分发层 `modules/saas/index.php:86` requireActionFeature 强制校验，菜单层 `modules/functions.php:358` 经 canAccessAction 按码过滤；仅 `points_shop`/`points_record` 挂 `points.shop`（`:48/:49`）。② 库内实况（features 表 id10/11 两码并存）——basic 套餐（demo 租户所在）两码皆无，pro/enterprise 两码皆有：现网套餐下两码恰好共 grant/共缺席，行为碰巧等价，但 `features.php:15-16` 中两码是独立可勾选项，平台侧单勾任一码即出现「旧版放行新版拒绝（收紧）」或「旧版拒绝新版放行（放宽）」，等价性是种子数据巧合而非语义保证。③ 角色层：旧版页内 `requireRole([ROLE_ADMIN])`（student_points_manage.php:2 等）+ 分发层 points.manage；新版路由 `requireRole(3)+FeatureGate('points.shop')`，管理员取套餐全量功能，student 默认角色含 points.shop 不含 points.manage（旧版靠 points.manage 拒绝、新版靠 requireRole(3) 拒绝，结果一致）；自定义用户组场景下（tenant_group_features 可单授 points.manage）新挂 points.shop 会误拒 → 收紧。④ 菜单入口层：三 action 不进 `ACTION_FEATURES` 时 `PortalPlugin::canAccessAction`（PortalPlugin.php:372-389）无码放行，旧版基础版租户下经 `functions.php:358` 隐藏的入口（自定义菜单/footer 指向 student_points_manage 等的项）新版会露出 → 放宽；补 `['points.manage']` 后恢复旧版过滤语义（三 action 非管理宫格项，不影响 AdminHomeController 宫格）。⑤ 与 R1-D4a 方向相反但原则同源：R1-D4a 是新版多挂了旧版没有的码（收紧→去除）；本项是新版挂错了旧版已有的码（码漂移→改回旧码）。**附随发现（不属本批、另立决策 R1-D6 建议项）**：`AdminHomeController::GROUPS` 中 points_list/point_product_list 及 copybook_list、income_stats、teacher_list、system_settings 等管理宫格项均不在 `ACTION_FEATURES`（该表自述仅覆盖学生侧子集），基础版租户管理宫格会显示旧版因无 `points.manage`/`stats.income`/`system.settings` 等码而隐藏的入口（旧版过滤链 `pages/index.php` → `functions.php:358` canAccessAction）——此为批次 B 之前的既有漂移，跨域影响，待 pm 单独裁定是否统一补登 | 旧版 routes.php/functions.php 行号证据 + 库内 plan_features 只读查询 + R1-D4a 同源原则「守卫不因迁移收紧，也不放宽」 |

## 7. 建议复刻批次（每批 1~3 个同类页，供 ui-dev 任务 #2 排序）

1. **批次 A（推广管理端收尾）**：commission_settings + commission_withdraw_review —— 功能已在，重点是逐字段/文案对照 + ACTION_MAP 补登（`commission_settings→referral/settings`、`commission_withdraw_review→referral/withdraw-review`）。
2. **批次 B（积分域）**：student_points_manage + point_product_edit（对照为主）+ points_presets_save（新增端点+列表页档位编辑入口）。
3. **批次 C（字帖域）**：copybook_edit + copybook_char_library（补清空字库）+ copybook_upload（新页+mp 票据联动，若工作量大可拆 C1/C2）。
4. **批次 D（预约域）**：booking_form_list（补启停/排序）+ booking_form_edit + booking_record_list（含 is_viewed 行为核对与 R1-D2 决策落地）+ booking_submit（公开页核对）。

每批完成须跑：对应套件 + 全量 10 套件 162 用例门禁（无 FAIL、无 `[skip]`），并在本文件对应条目状态改为「已通过」。
