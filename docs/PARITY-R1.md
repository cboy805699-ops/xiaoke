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

### 1.1 booking_form_list（预约表单管理）— 状态：已通过（2026-12-08，批次 D）
- 旧版：`D:/xiaoke/pages/booking_form_list.php`（144 行）
- 结构：页头（标题+右上「+」新建按钮 L53）→ 表单字段列表卡（排序数字输入、类型徽标、字段名、必填标、启用/禁用徽标、行内启停表单 L97-104、编辑链接 L105、删除表单 L106-110、底部「保存排序」L115）→ 最近预约记录卡（最近 5 条：姓名/电话/状态徽标/时间，「查看全部」L123）。
- 字段：field_label / field_name / field_type / is_required / status / sort_order。
- 状态机：表单字段 status 1 启用 / 0 禁用（行内 toggle POST，无确认弹窗）。
- 守卫：`requireRole([ROLE_ADMIN])`；功能码 `booking.system`（`modules/saas/routes.php:69`）。
- 入口核实：**旧站无任何静态入口**（全库仅自身 redirect 与路由表 `index.php:175`；管理设置宫格 `pages/index.php` 无 booking 项）→ 实际仅经租户自定义菜单（menus 表）或直达 URL 可达。
- 新版：`booking` 插件 `/booking`（fields.php）+ `/booking/fields/*`，守卫 `Auth::requireRole(3)+FeatureGate('booking.system')` 一致。
- 差异：新版列表**缺行内启用/禁用 toggle、缺批量「保存排序」**（`BookingController.php` 无 toggle/sort 路由）；新版字段行删除为 GET 链接（旧版 POST+confirm，复刻时旧版优先）。
- 复刻风险：低。需补 2 个 POST 能力 + UI 按旧版两卡结构还原。

**复刻执行清单（批次 D，2026-12-07 只读审计精确到控制器/视图级；旧版实为 170 行，此前记 144 行以本次为准）**
- 旧版结构（文件:行号）：
  - 页头标题卡 L47-58：标题「预约表单管理」+ 右上「+」新建按钮（`index.php?action=booking_form_edit`）L53-55；
  - 表单字段列表卡 L60-118：空态 L65-69；`<form id="sort_form">` 包裹整表 L71-72（hidden action=sort）；行 L75-112＝排序数字输入 `sort[{id}]` L77 / 类型徽标+field_name+必填标 L82-86 / 启停徽标 L90-94 / 行内操作 L96-111（toggle 迷你表单 L97-104：按钮文案「禁用/启用」随状态翻转+confirm 无；编辑链接 L105；删除 POST 表单 L106-110，`onsubmit confirm('确定删除？')`）；底部「保存排序」btn-block L115。
  - 最近预约记录卡 L120-167：卡头「最近预约记录」+ 右侧「查看全部」L123；`booking_records` 最近 5 条 L126-128；行＝头像/姓名（`normalizeBookingFormData` 取 name，缺省「未知」）/电话/状态徽标（待处理 warning、已联系 info、已成交 success、已失效 secondary）L151-158/时间 `m-d H:i` L160-162。
  - POST 三动作 L6-35：delete（setFlash「删除成功」）、toggle（无 flash，直接 redirect）、sort（逐行 update sort_order，setFlash「排序已保存」）。
  - 依赖：`css/pages/booking_form_list.css`、`normalizeBookingFormData()`。
- 新版缺口（`plugins/booking/controllers/BookingController.php` + `views/fields.php`）：
  1. 控制器缺 toggle/sort 两端点（现仅 fieldDelete GET L60-64）→ 补 `POST /fields/toggle/{id}`（status 取反写入）与 `POST /fields/sort`（接收 `sort[id]` 数组逐行更新+setFlash「排序已保存」），路由加进 `BookingPlugin.php` L25-29 的 $manage 组；
  2. `views/fields.php` 重写为旧版两卡结构：排序输入列、行内 toggle POST 表单、删除改 POST+confirm（现为 GET 链接 L21，confirm 文案「确认删除该字段？已有预约记录不受影响。」须改旧版「确定删除？」——旧版优先）；底部「保存排序」整表 form；
  3. 补最近预约记录卡（控制器 fields() 增查最近 5 条 booking_records 传视图；空态「暂无预约记录」+「查看全部」链接 `/booking/records`）；
  4. `PortalPlugin.php` ACTION_MAP 补 `'booking_form_list' => 'booking'`（ACTION_FEATURES L239 已预登记，无需动）。
- 改动文件：`plugins/booking/BookingPlugin.php`（+2 路由）、`plugins/booking/controllers/BookingController.php`（+toggle/sort/最近记录查询，约 +40 行）、`plugins/booking/views/fields.php`（整页重写，约 120 行）、`plugins/portal/PortalPlugin.php`（ACTION_MAP +1 行，⚠️同文件有未提交改动，见 R1-D7 交集说明）。
- 风险：低。sort 批量 update 注意逐行 tenant_id 过滤；toggle 后无 flash 与旧版一致（不补）。

### 1.2 booking_form_edit（添加/编辑表单字段）— 状态：已通过（2026-12-08，批次 D）
- 旧版：`D:/xiaoke/pages/booking_form_edit.php`（156 行）
- 结构：页头（保存按钮 L73）→ 字段信息卡：字段名称（hint「用于表单提交时的字段标识」）、字段标签、字段类型 8 种下拉（text/number/textarea/select/radio/checkbox/date/file L51-60）、选项 textarea（select/radio/checkbox 时 JS 显隐 L144-153）、排序、必填 checkbox、状态 radio、提交按钮文案「更新/添加」。
- 校验：字段名称/标签必填；类型不合法报错；错误走页面内 alert-danger（不走 flash）。
- 守卫：ROLE_ADMIN + booking.system。
- 新版：`/booking/fields/create`、`/booking/fields/edit/{id}`（field_form.php）。字段集需逐项对照（尤其 8 种类型与选项显隐 JS、hint 文案）。
- 复刻风险：低。

**复刻执行清单（批次 D）**
- 旧版结构（文件:行号）：页头 L67-76（标题「编辑预约表单」+ 右上「保存」按钮触发 `#submitBtn` click L73）→ 字段信息卡 L78-142：错误 alert-danger L81-83；表单 L85-141＝字段名称 input（placeholder「英文字母，如 name, phone」+hint「用于表单提交时的字段标识」L87-90）/ 字段标签（placeholder「显示给用户看的名称，如 姓名」L92-95）/ 字段类型下拉 8 种中文 label（`text 文本输入 / number 数字输入 / textarea 多行文本 / select 下拉选择 / radio 单选 / checkbox 复选 / date 日期选择 / file 文件上传`，L51-60 与 L99-104，onchange=toggleOptions）/ 选项 textarea（placeholder「每行一个选项」+hint「用于下拉选择、单选、复选，每行一个选项」，select/radio/checkbox 时显示否则 display:none，初始显隐 L106、JS L144-153）/ 排序 number min=0 L112-115 / 必填 checkbox L117-122 / 状态 radio 启用/禁用 L124-136 / 提交按钮文案「更新/添加」L139。
- 校验（L24-27）：字段名称/标签任一空 → 单条报错「请填写字段名称和标签」；类型不在 $fieldTypes → 「字段类型不合法」；options 仅 select/radio/checkbox 落库（其余置 null，L33）；成功 flash「更新成功/添加成功」→ redirect booking_form_list。
- 新版缺口（`views/field_form.php` 全文 25 行 + `BookingController::fieldSave` L197-236）：
  1. 类型下拉现显示英文 value（L12），须换 8 种中文 label（控制器 FIELD_TYPES 改为 `type=>label` 映射或视图内映射）；
  2. 缺选项 textarea 显隐 JS：现常显（L17），须补 onchange toggleOptions（初始显隐按当前类型）；
  3. hint 文案对齐：字段名称 hint 改「用于表单提交时的字段标识」、placeholder 对齐旧版；label 措辞「字段名称/字段标签」对齐（现「字段名/显示名称」）；
  4. 页头加「保存」按钮（触发 submit），按钮文案「更新/添加」；
  5. 校验文案：新版拆为两条+强 name 正则+「该字段类型需要填写选项（每行一个）」（L204-215），比旧版**收紧**——须在验收单标注（字段名格式收紧与选项必填为新版增量校验，或按旧版放宽为「请填写字段名称和标签」单条——实施时与 pm 确认，默认保守=按旧版文案合并名称/标签判空，正则与选项必填保留并在验收单标「新版增量校验」）；
  6. 错误展示改 alert-danger 样式（现为红字 p L3-5）。
  7. ACTION_MAP 补 `'booking_form_edit' => 'booking/fields/edit/{id}'`，id 缺省按创建处理（同批次 C copybook_edit 先例，`fieldEdit`/`fieldEdit 路由` 需容忍 id=0/空 → 落 fieldCreate；或在 ACTION_MAP 层指 create——采用批次 C 先例，控制器兼容）。
- 改动文件：`plugins/booking/controllers/BookingController.php`（FIELD_TYPES 映射+校验文案调整，约 ±15 行）、`plugins/booking/views/field_form.php`（重写，约 90 行）、`plugins/portal/PortalPlugin.php`（ACTION_MAP +1 行）。
- 风险：低。注意 options 落库 null 语义保持（非选项类型不存 options）。

### 1.3 booking_record_list（预约记录）— 状态：已通过（2026-12-08，批次 D）
- 旧版：`D:/xiaoke/pages/booking_record_list.php`（128 行）
- 结构：页头 → 状态筛选条（全部/待处理/已联系/已成交/已失效，L67-69）→ 记录卡列表（姓名标题+状态徽标、电话+提交时间、其余表单字段键值串 L98-104——排除 name/phone/message/姓名/手机号/手机/电话/备注 七个 key、备注行、跟进表单：状态下拉+备注输入+更新按钮）→ 分页（20/页）。
- 状态机：booking_records.status 1→4（待处理/已联系/已成交/已失效），POST update_status 更新 status+remark；**打开页面即把 is_viewed 全部置 1**（L11，隐含行为需复刻）。
- 数据兼容：`normalizeBookingFormData()` 兼容 `{name,phone}` 与 `[{label,value}]` 两种存储（register 注册页写入后者，L83）。
- 守卫：ROLE_ADMIN + booking.system。
- 新版：`/booking/records`（records.php），状态筛选/分页/更新一致；**新版多了「删除记录」路由 `/records/delete/{id}`（旧版无此功能）**。
- 复刻风险：低。决策项：新版新增的删除入口按保守原则建议保留但须在验收单标注为「新版增量」；is_viewed 置 1 行为需确认新版是否复刻。

**复刻执行清单（批次 D）**
- 旧版结构（文件:行号）：页头 L55-62（「预约记录」）→ 状态筛选条 L66-71（全部/待处理/已联系/已成交/已失效，active 高亮，GET 翻页带 status）→ 记录卡 L81-122：标题 name（缺省「未知」）+状态徽标（L90-95）、「电话：… | 提交时间：Y-m-d H:i」L97、其余字段键值串 L98-104（**排除 name/phone/message/姓名/手机号/手机/电话/备注 七个 key**，`is_scalar && !== ''` 才显示，分隔符「；」）、备注行 L105-107（有 remark 才显示）、跟进表单 L108-120（状态下拉+remark input placeholder「备注」+「更新」按钮）→ 分页 `renderPagination(20/页)` L125。
- 关键行为：`UPDATE booking_records SET is_viewed = 1 WHERE is_viewed = 0` L11（GET 打开即触发）；update_status POST L34-49（new_status 严格 in_array 校验、写 status+remark、setFlash「状态已更新」、**redirect 回带 status 筛选的列表** L47）。
- 新版现状（`BookingController::records` L68-101 + `views/records.php`）：
  1. is_viewed 置 1 **已复刻**（controller L72，含 tenant_id 过滤）✔；
  2. perPage=15（L82），旧版 20 → 改 20；
  3. 展示形态为 table，form_data 用 fieldMap 把 field_name 映射成 label 且**未排除七个 key**（records.php L19-21）→ 重写为旧版卡片结构+排除名单（normalizeBookingFormData 语义在新框架需等效实现：兼容 `{name,phone}` 与 `[{label,value}]`）；
  4. recordStatus redirect 丢 status 筛选（L108/116 固定 `/records`）→ 带回 `?status=`；
  5. remark placeholder「跟进备注」→ 旧版「备注」；
  6. 删除入口 `/records/delete/{id}`（L36）：**R1-D2 已裁定保留，验收单标注「新版增量」**，confirm 文案现「确认删除该记录？」维持。
  7. ACTION_MAP 补 `'booking_record_list' => 'booking/records'`。
- 改动文件：`plugins/booking/controllers/BookingController.php`（perPage+redirect 回跳，约 ±8 行）、`plugins/booking/views/records.php`（重写为卡片结构，约 110 行）、`plugins/portal/PortalPlugin.php`（ACTION_MAP +1 行）。
- 风险：低。`[{label,value}]` 兼容解析须覆盖 register 注册页写入的数据（回归用例必须含该形态）。

### 1.4 booking_submit（公开预约提交页）— 状态：已通过（2026-12-08，批次 D）
- 旧版：`D:/xiaoke/pages/booking_submit.php`（137 行），经 `modules/saas/index.php:306` 装载（租户站点公开路由）。
- 结构：成功态（对勾+「预约成功！」+返回首页按钮）↔ 表单态（按 booking_form_fields status=1 动态渲染：text/number/textarea/select/date 四类控件；select 特例：字段为「课程/意向课程」时选项取 courses 表课程名，否则取字段 options JSON L94-110；必填星号；提交按钮）→ 空态「预约功能暂未开放」。
- 校验：仅必填非空（「请填写{label}」），错误页内 alert；写入 booking_records form_data JSON（status=1 待处理）。**无需登录。**
- 入口核实：旧站无静态链接（预约试听实际入口在 register.php 注册流程 L299「我要预约试听」），booking_submit 靠直达 URL/二维码触达。
- 新版：`/booking/submit` GET+POST（submit.php/success.php），路由不挂守卫，与旧版一致。
- 复刻风险：低。逐字段对照动态控件与「课程下拉取 courses」特例。

**复刻执行清单（批次 D）**
- 旧版结构（文件:行号）：无登录（仅 require 4 个 module，L1-5）；查 status=1 字段 L7-9 与 status=1 课程 L11-13；POST 校验仅必填非空（「请填写{label}」L24-27）→ 插入 booking_records（form_data JSON、status=BOOKING_STATUS_PENDING，L31-35）→ 成功态 L49-57（对勾 icon + 「预约成功！」+「我们会尽快与您联系，请保持电话畅通。」+「返回首页」按钮）↔ 表单态 L58-134：卡头（毕业帽 icon + 「填写预约信息」L66-69）；动态控件四类 L71-119——text/number → `<input type=text|number>`（placeholder「请输入{label}」，L78-83）、textarea rows=3（L84-89）、select（L90-112：首项「请选择」；**特例 L94**：`field_name==='course'` 或 field_label 含「意向课程」或含「课程」时选项取 courses 表 name，否则取 options JSON）、date → `<input type=date>`（L113-117）；必填星号 L76；label 图标按类型映射 L74；提交按钮「提交预约」L122；空态卡「预约功能暂未开放」L126-132；`$pageType='public'` 无底栏导航 L40-42。
- 新版缺口（`views/submit.php` 38 行 + `views/success.php` 3 行 + `BookingController::submit` L132-168）：
  1. **select 渲染错误**：现 select/radio 均渲染为 radio（submit.php L13-21），旧版 select 是 `<select>` 下拉 → 修正；
  2. **缺「课程/意向课程」特例**：现一律取 options（L14），须补 courses 表查询（status=1）与判断条件（field_name==='course' || label 含「意向课程」|| 含「课程」）；
  3. checkbox 多选 implode『，』（controller L148）为新版增量行为（旧版无 checkbox 控件渲染——旧版四类不含 radio/checkbox；新版多支持的两类在验收单标注「新版增量」，或按旧版仅渲染四类——默认按旧版四类渲染，radio/checkbox 类型字段不渲染）；
  4. 空态：控制器 `Response::notFound('预约未开启')`（L140/247）→ 旧版为页内空态卡「预约功能暂未开放」，改为渲染空态视图；
  5. success.php 文案对齐：「预约成功！」+「我们会尽快与您联系，请保持电话畅通。」+「返回首页」按钮（现「提交成功/再提交一条」）；
  6. 页面壳：公开页无底栏（新框架公开路由默认无 admin_layout，核对 portal 公开页壳一致性即可）。
- 改动文件：`plugins/booking/views/submit.php`（重写，约 110 行）、`plugins/booking/views/success.php`（±10 行）、`plugins/booking/controllers/BookingController.php`（courses 查询+空态分支，约 ±15 行）。
- 风险：低。特例判断中 label 含「课程」二字即命中（旧版行为如此），注意勿误伤含「课程」的其他字段语义——按旧版原样复刻即可。

## 2. 推广域（referral，2 项）

### 2.1 commission_settings（佣金设置）— 状态：已通过（2026-12-07，批次 A）
- 旧版：`D:/xiaoke/pages/commission_settings.php`（216 行）
- 结构：页头（页头保存按钮 L102）→ 推荐佣金规则卡：学生推荐奖励（金额/课时 radio + 两个数字输入按类型显隐 + 当前值回显「50元/5课时」+ hint「学生成功推荐新生充值后获得的奖励金额/课时」）+ 老师推荐佣金（金额/比例 radio + 数字输入 + hint「按比例时只取整数元」）→ 佣金规则说明卡（固定金额/增加课时/按比例/触发条件 4 条）。
- 校验：学生固定金额>0 / 课时>0、老师值>0、比例≤100（超限 floor 取整 L34-36）；错误页内 alert。
- 状态机：commission_settings 按 role_type（学生/老师）两行 upsert，字段 commission_type/commission_value/commission_lessons。
- 守卫：页内 `requireRole([ROLE_ADMIN])`（`pages/commission_settings.php:2`）+ **分发层功能码 `referral.system`**（`modules/saas/routes.php:58`，分发层 `modules/saas/index.php:85-87` 对全部 action 强制 `FeatureGate::requireActionFeature`；旧 `tenantBrowseActions` 不含本 action，无旁路）。~~旧版仅角色守卫，无功能码~~（2026-12-07 复核推翻，见 R1-D4）。
- 入口核实：管理设置宫格 `pages/index.php:1170`（canAccessAction 包裹）+ 提现审核页头「佣金设置」按钮 `commission_withdraw_review.php:88` + 菜单链接选项 `functions.php:2957`。
- 新版：referral 插件 `/referral/settings`（settings.php），P11e 第五批已接 admin_layout。
- 复刻风险：低。重点核对：页头保存按钮、radio 显隐 JS、三条校验文案与 floor 行为、说明卡 4 条原文。

### 2.2 commission_withdraw_review（提现审核）— 状态：已通过（2026-12-07，批次 A）
- 旧版：`D:/xiaoke/pages/commission_withdraw_review.php`（183 行）
- 结构：页头（右上「佣金设置」按钮 L88）→ 四 Tab（待审核(n)/待打款(n)/已处理/全部，带计数 L101-116）→ 流程说明行（L118-119 原文保留）→ 申请卡（金额大字、申请人+电话、状态标签、收款方式/姓名/账号、申请时间、申请备注、拒绝原因、已打款凭证链接+打款时间）→ 待审核卡操作（通过 / 拒绝+原因输入+confirm「确认拒绝并退回余额？」）→ 待打款卡操作（上传凭证 image/*+pdf 必选 +「上传凭证并完结」）→ 分页（20/页）。
- 状态机：WITHDRAW_STATUS 0 待审核→（approve）1 待打款→（complete+凭证）2/3 已打款；reject 退回余额；`reviewCommissionWithdraw`/`completeCommissionWithdraw` 在 `modules/withdraw_helper.php`（凭证 MIME 校验等，referral 插件 P11 前已对齐）。
- 守卫：页内 `requireRole([ROLE_ADMIN])`（`pages/commission_withdraw_review.php:2`）+ 分发层功能码 `referral.system`（`modules/saas/routes.php:57`，分发层强制校验同 2.1，2026-12-07 复核补正）。
- 入口核实：管理设置宫格 `pages/index.php:1176`。
- 新版：`/referral/withdraw-review`（withdraw_review.php），P11e 第五批已接 admin_layout。
- 复刻风险：低。重点核对四 Tab 文案与计数、拒绝 confirm 文案、凭证 accept 类型、流程说明原文。

## 3. 字帖域（copybook，4 项，其中 1 项不还原）

### 3.1 copybook_edit（创建/编辑字帖）— 状态：已通过（2026-12-08，批次 C）
- 旧版：`D:/xiaoke/pages/copybook_edit.php`（307 行），id=0 时为创建（copybook_list 新增菜单两入口之一 L186）。
- 结构：页头（保存按钮）→ 提示条（A4 竖版/田字格 1.6cm/楷书/页眉「每日一练」+登录二维码说明，L99-102 原文保留）→ 基本信息卡（字帖分类下拉*、字帖名称*、首字示范*：楷体预览大字+输入框 maxlength=2+hint、练习文字*：textarea 楷体+「从字库填入」按钮（确认覆盖弹窗+自动填首字）+「管理字库」链接+汉字计数）→ 排版设置卡（每行格数 2-12、每字练习行数 1-8、排序、A4 规格只读「210 × 297 mm」）→ 发布设置卡（启用/停用 radio+hint「启用后会员可在个人中心『字帖打印』中查看」）→ 底部返回列表+提交。
- 校验：名称/分类/首字（normalize 后取 1 个汉字）/内容非空；cols/rows clamp（L46-47）。
- 守卫：ROLE_ADMIN（+csrfField）。
- 新版：`/copybook/create` + `/copybook/edit/{id}`（form.php）。
- 复刻风险：中。页面大、JS 多（首字预览/计数/字库填入），逐项对照；「从字库填入」交互必须保留。

### 3.2 copybook_char_library（字库管理）— 状态：已通过（2026-12-08，批次 C）
- 旧版：`D:/xiaoke/pages/copybook_char_library.php`（158 行）
- 结构：页头（右上「字帖列表」返回）→ 分类 Tab（初级/中级/高级，badge 配色）→ 当前分类说明条（描述+当前共 N 字）→ 添加汉字卡（textarea 连续多个汉字，去重追加、sort 递增）→ 字库预览卡（格字+悬停删除×+confirm；右上「清空字库」+confirm；底部完整字串行 L152）。
- 状态机：copybook_char_library 按分类增/删/清空。
- 守卫：ROLE_ADMIN + csrfField。
- 入口：copybook_list 页头字库按钮 L74 + copybook_edit「管理字库」L159。
- 新版：`/copybook/categories` + `/categories/add` + `/categories/delete/{id}`（categories.php）。**缺「清空该分类字库」（clear_category）**。
- 复刻风险：低。补清空入口 + 三卡结构/文案对照。

### 3.3 copybook_upload（上传字帖）— 状态：已通过（2026-12-08，批次 C；真机 pdfpick 链路与 H5 accept 动态切换待发版真机回归）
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
| R1-D4 | commission_settings 守卫挂 referral.system 与否 | ~~旧版仅 requireRole(ADMIN)、无功能码~~ → **2026-12-07 复核推翻，原判定有误**：旧 `modules/saas/routes.php:57-58` 实挂 `referral.system`，旧分发层 `modules/saas/index.php:85-87` 对全部 action（除 mp_* 三例外）强制 `requireActionFeature`，旧 `FeatureGate::tenantBrowseActions`（FeatureGate.php:69-81）不含这两 action、无白名单旁路——旧版 basic 套餐（无 referral.system）管理员访问这两页会被 feature_denied 拦截、宫格入口隐藏。原判定混淆了「页内守卫（仅 requireRole）」与「分发层功能码门」两层。新版对齐旧版须挂 FeatureGate（同 R1-D5 修正方向） | 守卫不因视觉调整放宽，也不因迁移收紧；复核证据：旧 routes.php:57-58 + index.php:85-87 + FeatureGate.php:69-81/131-160 + pages/index.php:1169/1175 canAccessAction 包裹 |
| R1-D4a | R1-D4 落地（ui-dev，批次 A 执行记录，待 pm 复核）→ **验收通过（2026-12-07，批次 A 终验）**：实际 git diff 与本条执行记录一致（`ReferralPlugin.php` /settings、/withdraw-review GET+POST 仅 `Auth::requireRole(3)`，/details 单独保留 referral.system；`PortalPlugin.php` ACTION_MAP 补两映射且未进 ACTION_FEATURES；`ReferralController.php:321` 补 flash 同旧版 session 键）。qa 独立验证 18 项对照一致、ACTION_MAP 落新路由、清残留后全量 162/162、探针 44/44（详见 QA-R1.md 批次 A）。复核时发现台账 2.1/5.1 引用行号 `functions.php:2957/3017` 实为 3116/3176（漂移，不影响决策，已核实功能存在）→ **2026-12-07 复核改判：本条执行基于 R1-D4 的错误前提（旧版实挂 referral.system），批次 A 守卫改动属误判——去除 `referral.system` 门相对旧版是「放宽」，须回调（修正补丁见 R1-D4 改判记录：`ReferralPlugin.php` /settings、/withdraw-review GET+POST 恢复 `FeatureGate::middleware('referral.system')`，仅保留 `Auth::requireRole(3)` 叠加不变；`PortalPlugin.php` ACTION_FEATURES 补 `'commission_settings' => ['referral.system']`、`'commission_withdraw_review' => ['referral.system']`；`/details` 守卫不动；ACTION_MAP 两映射维持）。回调实施排独立微批，实施后按批次 A 同等门禁复验。→ **已回调并验收（2026-12-08，守卫对齐微批）**：`ReferralPlugin.php` $manage 恢复 `Auth::requireRole(3)+FeatureGate::middleware('referral.system')` 双守卫（/settings、/withdraw-review GET+POST）；`PortalPlugin.php` ACTION_FEATURES 补两映射；demo（basic）管理员两页两法均 200 HTML「功能未开通 referral.system」、被挡 POST 无写数据，enterprise 租户不误伤；微批探针 33/33、恢复后全量 162/162 绿（详见 QA-R1.md「守卫对齐微批」节）。** | 实测 demo（基础版）管理员访问 `/referral/settings` 返回「功能未开通 referral.system」提示页，坐实「迁移收紧」；已将 `ReferralPlugin` 中 `/settings` 与 `/withdraw-review` 路由守卫改为仅 `Auth::requireRole(3)`（referral.system 功能码交由 `PortalPlugin::canAccessAction` 入口层表达，同 copybook.system P10e 先例）；`/details` 不在台账范围维持原守卫；`ACTION_MAP` 补登两项且不进 `ACTION_FEATURES`（旧版无功能码）。老师角色实测 403，管理页功能码过滤语义不变 | 实测 + 台账 2.1/2.2 守卫记录 |
| R1-D5 | 批次 B 积分域守卫码漂移裁定：新版管理侧路由统一挂 `points.shop` 且三 action 未进 `ACTION_FEATURES`，旧版挂 `points.manage`（`routes.php:20/46/47/50/51`） | **裁定：需补丁，改挂 `points.manage` 并将三 action 补进 `ACTION_FEATURES`（`['points.manage']`）。** → **验收通过（2026-12-07，批次 B 终验）**：git diff 复核与本条裁定一致（`PointsPlugin.php` $manage 改挂 points.manage、$presetsGate 同码覆盖 /presets/save GET+POST；`PortalPlugin.php` ACTION_MAP 补三映射、ACTION_FEATURES 三项挂 `['points.manage']`；学生侧 /shop、/shop/exchange 守卫未动，ACTION_FEATURES 中 points_shop/points_record 保持 `['points.shop']`）。qa 独立验证 19 项对照一致（详见 QA-R1.md 批次 B）、R1-D5 专项实测坐实码独立性（demo 管理员被 points.manage HTML 挡、临时单授 points.shop 后 manage 仍挡且 canAccessAction 两码互不牵连、学生侧 shop 200/manage 403）、写操作 69/69（msg_type=8、库存守恒）、全量 162/162 exit 0。3 条记录性偏差（404 措辞/reference_id 增益/UPDATE 附 tenant 收紧）经 pm 复核定性为「错误路径/纯增益/等价收紧」，均不破坏旧版正常行为，不驳回 | 依据（2026-12-07 只读核实）：① 旧版证据——`modules/saas/routes.php:20`（student_points_manage）、`:47`（points_presets_save）、`:50/:51`（point_product_list/edit）、`:46`（points_list）均挂 `points.manage`，分发层 `modules/saas/index.php:86` requireActionFeature 强制校验，菜单层 `modules/functions.php:358` 经 canAccessAction 按码过滤；仅 `points_shop`/`points_record` 挂 `points.shop`（`:48/:49`）。② 库内实况（features 表 id10/11 两码并存）——basic 套餐（demo 租户所在）两码皆无，pro/enterprise 两码皆有：现网套餐下两码恰好共 grant/共缺席，行为碰巧等价，但 `features.php:15-16` 中两码是独立可勾选项，平台侧单勾任一码即出现「旧版放行新版拒绝（收紧）」或「旧版拒绝新版放行（放宽）」，等价性是种子数据巧合而非语义保证。③ 角色层：旧版页内 `requireRole([ROLE_ADMIN])`（student_points_manage.php:2 等）+ 分发层 points.manage；新版路由 `requireRole(3)+FeatureGate('points.shop')`，管理员取套餐全量功能，student 默认角色含 points.shop 不含 points.manage（旧版靠 points.manage 拒绝、新版靠 requireRole(3) 拒绝，结果一致）；自定义用户组场景下（tenant_group_features 可单授 points.manage）新挂 points.shop 会误拒 → 收紧。④ 菜单入口层：三 action 不进 `ACTION_FEATURES` 时 `PortalPlugin::canAccessAction`（PortalPlugin.php:372-389）无码放行，旧版基础版租户下经 `functions.php:358` 隐藏的入口（自定义菜单/footer 指向 student_points_manage 等的项）新版会露出 → 放宽；补 `['points.manage']` 后恢复旧版过滤语义（三 action 非管理宫格项，不影响 AdminHomeController 宫格）。⑤ 与 R1-D4a 方向相反但原则同源：R1-D4a 是新版多挂了旧版没有的码（收紧→去除）；本项是新版挂错了旧版已有的码（码漂移→改回旧码）。**附随发现（不属本批、另立决策 R1-D6 建议项）**：`AdminHomeController::GROUPS` 中 points_list/point_product_list 及 copybook_list、income_stats、teacher_list、system_settings 等管理宫格项均不在 `ACTION_FEATURES`（该表自述仅覆盖学生侧子集），基础版租户管理宫格会显示旧版因无 `points.manage`/`stats.income`/`system.settings` 等码而隐藏的入口（旧版过滤链 `pages/index.php` → `functions.php:358` canAccessAction）——此为批次 B 之前的既有漂移，跨域影响，待 pm 单独裁定是否统一补登 | 旧版 routes.php/functions.php 行号证据 + 库内 plan_features 只读查询 + R1-D4a 同源原则「守卫不因迁移收紧，也不放宽」 |
| R1-D6 | 管理宫格（AdminHomeController::GROUPS）入口的功能码过滤必须与旧版一致：旧版因无码隐藏的入口新版不得露出；旧版有码的，新版 ACTION_FEATURES 按同码过滤 | **原则批准（2026-12-07），代码实施排批次 C 之后独立微批；本轮只读审计与映射表见 §6.1。→ 补登已实施并验收（2026-12-08，守卫对齐微批，见 §6.1 与 QA-R1.md）。** 审计结论：宫格 24 项中一致 4 / 需补登 18 / 旧版即无码 2；ACTION_FEATURES 全量层面另有一批非宫格缺登项与 2 处偏离项；并发现 ① 新 GROUPS 缺旧版「运营推广」整卡与「校区管理」项（已立 R1-D7），② R1-D4 记录前提（commission_settings/commission_withdraw_review 旧版无码）与 v1-freeze 基线冲突——旧 `modules/saas/routes.php:57-58` 实挂 `referral.system`，且旧分发层 `modules/saas/index.php:84-87` 对全部 action 强制 `requireActionFeature` → **pm 复核定案（2026-12-07）：R1-D4 原判定推翻，两 action 确属 b 类需补登（码=`referral.system`）** | 旧 `modules/saas/routes.php`（v1-freeze 基线，git 仅 1 个提交）× 旧 `pages/index.php` 宫格 canAccessAction 包裹逐项比对；features 套餐分布为库内只读实测（§6.1 附表） |
| R1-D7 | 新版 AdminHomeController::GROUPS 缺旧版「运营推广」整卡与「学校风采」卡内「校区管理」项（还原缺口，R1-D6 审计发现） | **登记为独立还原缺口，排批次 D 之后或独立还原微批实施，本批不动代码。** 旧版证据：① 「运营推广」整卡 `D:/xiaoke/pages/index.php:1151-1188`（isAdmin 包裹，内含 notice_list L1157、promoter_list L1163、commission_settings L1169、commission_withdraw_review L1175、campus_poster L1181，均 `canAccessAction` 包裹）；② 「校区管理」项 `D:/xiaoke/pages/index.php:1142-1146`（`CampusService::tablesReady() && canAccessAction('campus_list')` 双重包裹，位于「学校风采」卡 1099-1149 内、系统设置项之后）。新版 GROUPS 缺失上述五+一项，属整卡级还原缺口，须按旧版结构（卡头文案/图标配色/项序/包裹条件）复刻 **→ R1-D7 还原方案（2026-12-07 只读审计，可直接执行）：** ① 前提核对（全部就绪）：五项+校区管理对应新路由均已存在——`notice_list→portal/notices`（PortalPlugin.php:140，notice.system 门）、`campus_poster→portal/campus-poster`（:132，cms.banner 门）、`commission_settings→referral/settings` 与 `commission_withdraw_review→referral/withdraw-review`（ReferralPlugin.php:62-65，referral.system 门）、`campus_list→system/campus`（SystemPlugin.php:56，campus.manage 门）；唯一缺口 `promoter_list`：管理路由已在 `ReferralPlugin.php:80`（`GET /referral/promoters`，promoter.system+ROLE_ADMIN）但 ACTION_MAP 未登记 → 需补 `'promoter_list' => 'referral/promoters'`（否则宫格该项 menuUrl 回落旧站 URL）。ACTION_FEATURES：六 action 均已登记（notice_list:183、campus_poster:180、commission 两项:236-237、campus_list:234、promoter_list:242 预登记），无需补。② AdminHomeController.php 改动（`plugins/portal/controllers/AdminHomeController.php`）：(a) GROUPS「学校风采」数组末尾（:56 `system_settings` 之后）追加 `['campus_list', 'fa-location-dot', '校区管理']`；(b) 新增「运营推广」卡（红色卡头 `fa-bullhorn`，项序同旧版）：`['notice_list', 'fa-bell', '班级通知'], ['promoter_list', 'fa-user-plus', '推广人管理'], ['commission_settings', 'fa-money-bill', '佣金设置'], ['commission_withdraw_review', 'fa-clipboard-check', '提现审核'], ['campus_poster', 'fa-scroll', '招生海报']`；(c) ADMIN_ONLY 补 `'promoter_list'`（旧版五项均在 isAdmin 包裹内；notice_list/commission 两项/campus_poster 虽非现 ADMIN_ONLY 成员，但旧版整卡 isAdmin 包裹 → 本卡全部五项对 role=2 隐藏，即将此五项加入 ADMIN_ONLY 即可等价）；(d) 「提现审核」角标：旧版 `countPendingWithdrawals()`（`modules/withdraw_helper.php:244`，`status IN (0,1)` 计数，异常返 0）——新框架无独立 helper，在 `plugins/referral/services/WithdrawService.php` 补 `pendingReviewCount(int $tenantId): int`（同款 COUNT 查询），AdminHomeController::index() 对 `commission_withdraw_review` 项特判拼 label `'提现审核 (N)'`（N>0 时；GROUPS 是常量，角标在循环内追加，不改常量结构）；(e) 「校区管理」双包裹：旧版 `CampusService::tablesReady()`（旧 saas/CampusService.php:27-38，检测 tenant_campuses 表存在）等价于新框架 `TenantResolver::tablesReady()`（tenant_campuses 由 schema-clean.sql 建立，随租户表就绪）→ 在 index() 循环内对 `campus_list` 特判 `!TenantResolver::tablesReady() 则 continue`（或统一支持 items 第 4 元素条件回调，二选一，前者改动最小）。③ 实施排期与文件交集：本方案触碰 `AdminHomeController.php`（无未提交改动，干净）与 `PortalPlugin.php`（ACTION_MAP +1 行 promoter_list；**该文件已有批次 C/守卫微批未提交改动**，hunk 落点：ACTION_MAP promoter_list 建议插在 L140 notice_list 附近或批次 C 段之后新起注释段，避免与既有未提交 hunk（L63-79、L170+ 段）文本冲突）与 `WithdrawService.php`（referral 插件，**ReferralPlugin.php 有 R1-D4 回调未提交改动但 WithdrawService.php 本身干净**）。提交顺序建议：先提交批次 C + 守卫微批（含 PortalPlugin.php/ReferralPlugin.php），再落 R1-D7 独立微批；若合并提交，须在验收单分别列示两批 hunks。④ 验收门禁：同批次门禁（全量 162 用例 + demo/pro/enterprise 三套餐宫格快照对照旧版 pages/index.php 渲染项集，basic 套餐下「运营推广」卡为同码逐项过滤（旧版 canAccessAction 同码同显隐，非整卡开关）——旧版 basic 下 promoter_list/commission 两项被 referral.system/promoter.system 过滤，campus_poster 被 cms.banner 过滤、notice_list 被 notice.system 过滤，故 basic 管理员该卡实际显示「班级通知+招生海报」两格，其余三格按码隐藏，属预期（2026-12-08 qa 判定与旧版一致，pm 据此修订原「basic 整卡隐藏」预注）。 | 旧 pages/index.php 逐行比对（R1-D6 §6.1「宫格显示层缺口」初记，本次正式立条） → **已实施并验收（2026-12-08，R1-D7 微批，含 campus_list 守卫补丁；qa 验证通过 + pm 终验）**：AdminHomeController GROUPS 补「校区管理」（tablesReady 特判）与「运营推广」整卡（红色 fa-bullhorn，五项项序同旧版）、ADMIN_ONLY 补五项；WithdrawService::pendingReviewCount（status IN (0,1)，异常返 0）+ 角标 label「提现审核 (N)」特判；PortalPlugin ACTION_MAP 补 promoter_list；admin_home 视图补 red 卡头（#f97316）。自查：php -l 四文件、install 两遍、ui_sample+p11a+referral 全绿；admin-home HTTP 冒烟 22 项全过（守卫 302/角色卡隐藏、enterprise 整卡+角标(2)+校区管理、测试数据 0/1 各一条自清归零）。**实测注意：demo（basic）现有套餐数据含 notice.system+cms.banner 且有 1 条校区数据（campus.manage 自动授予回退，兼容旧版语义）→ basic 下「运营推广」卡实际显示「班级通知+招生海报」且「校区管理」显示，该行为与旧版 canAccessAction 同码过滤语义一致（宫格过滤两层同源），非实现偏差；原「basic 整卡隐藏」预注已由 pm 按 qa 判定修订（见本条「验收门禁」，改同码逐项过滤语义）。** campus_list 入 ADMIN_ONLY（2026-12-08，qa 建议采纳）。 |

### 6.1 R1-D6 审计明细（2026-12-07，只读审计，未改任何代码）

单一来源口径：`action → 功能码` 以旧 `modules/saas/routes.php`（v1-freeze 基线）为准；两层消费——宫格显示层（`AdminHomeController::GROUPS` 经 `ACTION_FEATURES` 过滤）与 ACTION_MAP 消费层（`PortalService` 菜单/footer 经 `PortalPlugin::canAccessAction` 过滤）共用同一张 `PortalPlugin::ACTION_FEATURES`，故补登一次即同时修正两层。旧版分发层（`modules/saas/index.php:84-87`）对所有 action 强制 `requireActionFeature`，页面访问与入口显示同码。

**features 套餐分布（库内只读实测 school_hdbjwl_cn）**：
- 三档皆有：student.manage、course.manage、course.record、course.recharge、homework.manage/student、checkin.manage/student、cms.banner、cms.news、cms.page、message.system、notice.system、video.course、system.settings、teacher.manage、booking.system
- basic+enterprise（无 pro）：student.finance
- pro+enterprise：points.manage、points.shop、referral.system、campus.manage
- 仅 enterprise：cms.video、copybook.system、promoter.system、stats.income
- 「basic 应隐藏」判定依据：points.manage/shop、referral.system、campus.manage 不在 basic；cms.video/copybook.system/promoter.system/stats.income 仅 enterprise。

**a) 已一致（无需动，29 项）**：course_list、message_list、public_video_list、page_content_manage（此 4 项为宫格项）；homework_list、homework_submit、homework_edit、homework_chat、checkin_task_student、checkin_record、points_shop、points_record、student_points_manage、point_product_edit、points_presets_save、message_detail、notice_student、notice_list、video_list、video_play、referral_code、referral_list、commission_list、commission_withdraw、commission_withdraw_list、poster_bg_list、poster_bg_edit、campus_poster、public_video_edit（非宫格）。

**b) 旧版有码、新版 ACTION_FEATURES 缺失（需补登）**

b1 宫格项（18 项，直接影响 AdminHomeController 显示；basic 租户下 points_list/point_product_list/copybook_list/income_stats 等当前会错误露出）：
- student_list、student_wx_guests、student_wx_bind → student.manage（routes.php:6/21/22）
- class_time_list → course.manage（:96）
- course_record、course_record_add → course.record（:27/28）
- course_recharge → course.recharge（:29）
- checkin_task_list → checkin.manage（:40）
- homework_manage → homework.manage（:38）
- copybook_list → copybook.system（:63）
- points_list、point_product_list → points.manage（:46/50）
- teacher_list → teacher.manage（:94）
- income_stats → stats.income（:89，仅 enterprise）
- banner_list → cms.banner（:72）
- news_list → cms.news（:77）
- menu_list、system_settings → system.settings（:92/90）

b2 非宫格项（ACTION_MAP 已登记或待迁移）：
- student_detail/edit/delete/trash/restore/destroy/select_course/edit_schedule/course_time/set_validity/send_reminder、assign_teachers → student.manage（:7-17/23）
- student_gift_hours、student_refund → student.finance（:18/19）
- teacher_edit → teacher.manage（:95）；tenant_qr → system.settings（:91）
- course_edit、course_delete、renewal_package_edit、renewal_package_delete → course.manage（:25/26/30/31）
- checkin_task_add、checkin_task_detail、checkin_student_records → checkin.manage（:41-43）
- homework_grade → homework.manage（:39）
- banner_edit → cms.banner（:73）；news_edit、kindeditor_upload → cms.news（:78/79；注意新版 kindeditor_upload 已归入 system/upload 域，码仍按旧版 cms.news）
- campus_list、campus_edit → campus.manage（:97/98）
- copybook_edit、copybook_char_library、copybook_upload → copybook.system（:64/65/68，随批次 C 迁移时一并登记）
- booking_form_list、booking_form_edit、booking_record_list → booking.system（:69-71，随批次 D）
- promoter_list、promoter_home、promoter_referrals、promoter_commissions → promoter.system（:59-62，未迁移）
- commission_settings、commission_withdraw_review → referral.system（:58/57）——**2026-12-07 pm 复核已定案：R1-D4 原判定推翻（见决策表），旧版实挂 referral.system 且分发层强制校验，本两项确属 b 类需补登（码=`referral.system`），不再带⚠️**。
- upload_settings → system.settings（:93）：5.1 已定不还原，无需登记。

**c) 旧版无码（保持不登记，「旧版即无码」）**
- 宫格项：mc_list（旧 pages/index.php:1045 不裹 canAccessAction）、hour_backup（:1089 裹 canAccessAction 但旧 routes.php 无此 action → 恒放行，仅 admin 可见）
- 已登记 ACTION_MAP 的无码项：mc_edit、mc_view、upload_file、upload_ticket、campus_switch、subscribe_manage、subscribe_manage_batch_ajax、news_comment_ajax、user_center、profile、select_course_time、edit_class_time、my_courses、my_course_detail、public_course_list、course_show、teacher_show、page_content、public_video_play、news_list_public、news_detail、notice_popup、home/index/logout

**d) 偏离项（新版多登，旧版无码，建议 pm 裁定是否回调）**：copybook_view、copybook_download 新版挂 copybook.system（PortalPlugin.php:165-166），旧 routes.php 无此二 action（P10e 有意决策，见 CHANGES-P10e；copybook.system 仅 enterprise，basic 学生下载被收紧）。
→ **pm 裁定（2026-12-07）：维持现状，不回调。** 理由：① 旧版本无 `copybook_view` action，`copybook_download` 虽存在但旧版无码（旧 routes.php 无映射，且旧 index.php:73 将其列入免 URL 重写名单、走 mp_copybook_ticket 票据免会话链路），属 P10e 有意的产品级设计而非迁移疏漏，CHANGES-P10e 已固化；② 对齐=去除 copybook.system 门，会把新版新增的 copybook_view 管理入口在未开通套餐下放开，属「因迁移放宽」，违反守卫原则的反向应用场景不成立（该二 action 本就不是旧版功能的等价迁移，而是新版增量端点）；③ 若后续产品侧认为 basic 学生下载应收放开，应另立决策项调整（同时需复核票据免会话与 FeatureGate 的兼容），不属本台账回调范畴。本条在验收单标注「新版增量+有意挂码」即可。

**宫格显示层缺口（GROUPS，随微批一并处理）**：旧版「运营推广」整卡（notice_list、promoter_list、commission_settings、commission_withdraw_review、campus_poster）与「学校风采」卡内「校区管理」（campus_list，旧版还裹 CampusService::tablesReady()）在新 GROUPS 缺失；ADMIN_ONLY 集合与旧 isAdmin() 包裹逐项一致，mc_list 无码放行一致。

**建议补登 diff（供微批直接执行，文件：plugins/portal/PortalPlugin.php，ACTION_FEATURES 常量内追加）——已实施并验收（2026-12-08，守卫对齐微批；git diff 与本清单全量一致，含批次 C copybook 三项与 R1-D4 两项，实测 33/33 + 全量 162/162，见 QA-R1.md「守卫对齐微批」节）**：
```php
// ---- R1-D6：功能码补登（以旧 saas/routes.php 为准；宫格+菜单两层同源生效） ----
'student_list' => ['student.manage'],
'student_wx_guests' => ['student.manage'],
'student_wx_bind' => ['student.manage'],
'student_detail' => ['student.manage'],
'student_edit' => ['student.manage'],
'student_delete' => ['student.manage'],
'student_trash' => ['student.manage'],
'student_restore' => ['student.manage'],
'student_destroy' => ['student.manage'],
'student_select_course' => ['student.manage'],
'student_edit_schedule' => ['student.manage'],
'student_course_time' => ['student.manage'],
'student_set_validity' => ['student.manage'],
'student_send_reminder' => ['student.manage'],
'student_gift_hours' => ['student.finance'],
'student_refund' => ['student.finance'],
'assign_teachers' => ['student.manage'],
'class_time_list' => ['course.manage'],
'course_record' => ['course.record'],
'course_record_add' => ['course.record'],
'course_recharge' => ['course.recharge'],
'course_edit' => ['course.manage'],
'course_delete' => ['course.manage'],
'renewal_package_edit' => ['course.manage'],
'renewal_package_delete' => ['course.manage'],
'checkin_task_list' => ['checkin.manage'],
'checkin_task_add' => ['checkin.manage'],
'checkin_task_detail' => ['checkin.manage'],
'checkin_student_records' => ['checkin.manage'],
'homework_manage' => ['homework.manage'],
'homework_grade' => ['homework.manage'],
'copybook_list' => ['copybook.system'],
'points_list' => ['points.manage'],
'point_product_list' => ['points.manage'],
'teacher_list' => ['teacher.manage'],
'teacher_edit' => ['teacher.manage'],
'income_stats' => ['stats.income'],
'banner_list' => ['cms.banner'],
'banner_edit' => ['cms.banner'],
'news_list' => ['cms.news'],
'news_edit' => ['cms.news'],
'kindeditor_upload' => ['cms.news'],
'menu_list' => ['system.settings'],
'tenant_qr' => ['system.settings'],
'system_settings' => ['system.settings'],
'campus_list' => ['campus.manage'],
'campus_edit' => ['campus.manage'],
'commission_settings' => ['referral.system'],        // R1-D4 复核定案：旧版实挂（routes.php:58）
'commission_withdraw_review' => ['referral.system'], // 同上（routes.php:57）
```
执行注意：① 补登后 `canAccessAction` 对 basic 租户将隐藏 points_list/point_product_list/copybook_list/income_stats 等（恢复旧版语义，属预期）；② 补登项不改变各插件路由自身守卫，页面访问层语义另行核对；③ copybook_edit/char_library/upload、booking_*、promoter_* 未迁移，登记不生效无害，随对应批次激活。

## 7. 建议复刻批次（每批 1~3 个同类页，供 ui-dev 任务 #2 排序）

1. **批次 A（推广管理端收尾）**：commission_settings + commission_withdraw_review —— 功能已在，重点是逐字段/文案对照 + ACTION_MAP 补登（`commission_settings→referral/settings`、`commission_withdraw_review→referral/withdraw-review`）。
2. **批次 B（积分域）**：student_points_manage + point_product_edit（对照为主）+ points_presets_save（新增端点+列表页档位编辑入口）。
3. **批次 C（字帖域）**：copybook_edit + copybook_char_library（补清空字库）+ copybook_upload（新页+mp 票据联动，若工作量大可拆 C1/C2）。
4. **批次 D（预约域）**：booking_form_list（补启停/排序）+ booking_form_edit + booking_record_list（含 is_viewed 行为核对与 R1-D2 决策落地）+ booking_submit（公开页核对）。

每批完成须跑：对应套件 + 全量 10 套件 162 用例门禁（无 FAIL、无 `[skip]`），并在本文件对应条目状态改为「已通过」。

## 8. R3-0 终验结论（pm 功能对照审核 · 2026-12-09 追加）

依据：`docs/R3-0-EXEC.md` 42 锚点；`docs/QA-R1.md`「R3-0 验证」节；ui-dev 工作区 diff（admin.css / _admin_layout.php / admin_home.php 三文件）逐行核对；旧基线 `D:/xiaoke`（pages/index.php:951-1188、templates/admin_header.php、css/ui-kit.css:5-35、css/admin-ui.css:101-210）只读抽查。**结论：通过（含 5 条 NOTE 裁定，见下）。**

### 8.1 EXEC 符合性逐项结论

- **§1.1 token 表**：admin.css `:root` 与 EXEC 表逐行一致（primary #1e6bff / hover #4e73df / active #1554d1 / soft #eef4ff、三个 grad 渐变、bg #f3f5f9、border #e2e8f0+卡片 rgba(15,23,42,.06)、text #1a1f36 / #8b93a7 / #9aa3b5、success #1cc88a / warning #f6c23e / danger #e74a3b / info #4e73df、radius 14/10+title-radius/title-font/title-icon、shadow 两值、header-h 56 / footer-h 62、字体栈 Microsoft YaHei、h1 17px/图标 18px）；nav-* 三 token 及 `.xk-topbar` 深色规则已删。硬编码清理表 8 项（focus ring、tag、th 背景、topbar 整段、footer 62px、卡片 14/16+15、按钮 #4e73df/#3a5fc8/圆角 20px/8px、link-btn 详情实心 #0f766e）逐项落实。
- **§1.2 顶栏**：`admin_layout_topbar()` 按旧 admin_header.php:29-152 结构还原（header admin-header student-header / 36px 圆形 logo / school-title-row / 铃铛+msg-popup 5 条 / 管理设置下拉 5 项）；数据源全走 PortalService / MessageService / PortalPlugin::menuUrl(ACTION_MAP)，零 CampusService / renderUserAvatar / getUnreadMessageCount；JS 三组开合+document.click 互斥成对移植。`admin_layout_header()` title 改「页名 - siteName」、body 加 admin-backend、样式顺序 admin.css→icon→footer-nav.css→**$extraCss 仍最后（F1 第 5 参/末位 link 原样，仅 :120 注释下方未动）**。`admin_layout_nav()` 简版页以 script 补挂 body.admin-backend（调用点在 body 内，成立）。`admin_layout_footer_nav()` **零改动**（diff 无该函数 hunk），footer-nav.css 文件不在本批 diff。
- **§2.1/§2.2/§2.3 宫格十条清单**：① 内联 `<style>` 全删；② header 调用不带第 5 参；③ admin-section 包裹；④ 卡头 tone+图标映射（''→blue/fa-cog 等 4 组）；⑤ admin-actions；⑥ admin-action-item 且 href 仍 e($item['href'])；⑦ 图标保留+span 11px；⑧ badge 预置分支（`!empty($item['badge'])`，无数据不渲染）；⑨ footer 不动；⑩ 全部视觉值落 admin.css body.admin-backend 作用域。与旧 admin-ui.css:101-210 抽查逐值一致（卡头四色竖条、图标 38×38 圆形蓝 #1e6bff+投影、11px/#334155、360px 断点 3 列）。
- **§3.3 F1~F8**：qa 实测 F1 30/30 href 相等、F2 role=2 恰 10 项、F3 true 分支实测+false 分支静态核、F4 控制器/ACTION_FEATURES 零改动、F5 角标口径未变、F6 底栏未回归、F7 diff 仅 3 文件且无 SQL/CSRF/路由、F8 162/162 全绿——与 git diff 实际相符，确认无越界改动。

### 8.2 五条 NOTE 裁定

| # | 裁定 |
| --- | --- |
| NOTE-1 | **通过，验收口径定为「全功能租户 30 项 + demo 套餐按 ACTION_FEATURES 过滤 22 项」双口径**。与旧版 hasAnyFeature 语义同源，本批对该过滤零改动（qa 已以临时补授权 6 码实测 30/30 逐行一致），不立单。 |
| NOTE-2 | **确认不在本批范围**。EXEC §2.1 已预注角标数据属 E1；本批仅交付样式与视图分支（B12/B13 声明值/静态 PASS 可接受）。缺口随 E1-FUNCTION-GAPS 打卡/作业条目一并排期，不重复立单。 |
| NOTE-3 | **立缺口单，排 R3 之后、优先级中**。确认为 E0-b 遗留（DB menus 无 key 列致 `key==='messages'` 红点与 is-active 恒不命中），非本批回归（footer_nav 与 HEAD 逐字一致）。建议记入 E1-FUNCTION-GAPS 新条目「底栏激活态/消息红点在 DB 菜单源下失效」，与菜单源改造（补 key 派生列或 action 映射）同批处理；激活色 token 本身已就位，改造成本低。 |
| NOTE-4 | **裁定：三处均为最小必要修正，未放宽功能断言，通过**。ui_sample 新增 4 正断言与 EXEC §3.4 清单逐字一致且保留 :162 负断言；p11f:298 / p11d:412 系 A3 新口径（title 去「销课云 v2」）导致的必然适配——原断言意图是「统一导航存在」，改走 `xk-footer-nav` class 语义等价且更精确（p11d 的「功能未开通」回退分支保留）。品牌串是否回补页面（如页尾版权）留待产品决策，不阻断。 |
| NOTE-5 | **确认可接受**。A13/A16 激活色、B12 角标为纯 CSS 声明值且 admin.css 源值与旧基准逐字符核对一致（本终验已复核），页面无可触发 focus 元素/无 badge 数据属客观条件限制；其余 39 锚点均为运行时实测，覆盖充分。 |

### 8.3 终验结论

**R3-0（全局视觉打底 + 管理首页宫格还原）：通过。** EXEC 42 锚点与三文件 diff 全量符合，F1 保护行原样，footer-nav.css 零改动，控制器/路由/SQL/CSRF 零改动，162/162 全绿，数据自清归零，无驳回项。可进入 commit。

---

## 9. R3-1 高频精修批 · pm 终验（2026-12-09）

> 口径：只读审计。对象为 ui-dev 未 commit 工作区 diff（产品 15 文件 = admin.css + CopybookController.php + 13 视图，另 docs/E1-FUNCTION-GAPS.md 为 F3 缺口补登；qa 侧 docs/QA-R1.md 两节 + 2 个 tests/*.php 断言同步不随本批产品改动 commit 判定）。依据 `docs/R3-VISUAL-ROLLBACK-PLAN.md` §1.3/§1.4 与 R3-1 批次定义；qa 报告见 docs/QA-R1.md「R3-1 验证」+「R3-1 阻断修复复核」。

### 9.1 逐项符合性结论

| # | 核对项 | 结论 | 依据（抽查记录） |
| --- | --- | --- | --- |
| 1 | 11 页标题回退 | **符合** | student：`admin_layout_header('学生管理',…)`（文档 title）+ 可见「学生列表 + 共 N 人」（.sl-count）＝旧 student_list.php:119/131-132 逐字一致；course「课程管理」、teachers「老师管理」、settings「系统设置」、points list/manage「积分管理」、products 文档 title 改「积分商品管理」、referral details「推广明细」/settings「佣金设置」/withdraw_review「提现审核」、copybook「字帖生成」（可见+文档 title，与批次定义口径一致，旧版文档 title 字面为「字帖管理」，见 NOTE-3 裁定）。图标内联 `style="color:var(--xk-primary,…)"` 全部移除、由 token 统一。 |
| 2 | 按钮形态（§1.3） | **符合** | 学生列表操作行 `.sl-act is-main`（详情，绿实心）＋编辑/提醒/更多描边（.sl-act）＋更多下拉删除 `is-danger` 红字＋confirm；批量删除/搜索按钮改旧 .sl-* 形态；teachers/products 添加改 `.xk-btn-add` 圆钮；referral settings 保存改 `xk-btn-success`（旧版保存钮绿实心形态）。 |
| 3 | 列表行（§1.3） | **符合** | 学生列表行 = 复选框（isAdmin）+ real_name + 副行（手机 · 老师名）+ 课时数，**无圆形头像**（xk-avatar 已移除，username 不再上屏）＝旧版 .sl-row 同构；sl-tag 新生/禁用保留。 |
| 4 | 分页（§1.3） | **符合** | `xk_legacy_pagination` 为旧 `modules/functions.php:3799 renderPagination` 逐字等价移植（本次对照源函数核实：totalPages≤1 不渲染、首页/尾页链接或禁用 span、`pagination-jump-select`「全部·第N页」下拉、jumpId 派生式相同）；student/teachers/copybook 三页接入，旧 xk-pager「共N条·第x/y页」移除。 |
| 5 | 边界：布局/学员端/登录页未触碰 | **符合** | git status 18 文件中无 `_admin_layout.php`、`footer-nav.css`、学员端 6 页、`auth/views/login.php`。 |
| 6 | 边界：admin.css :root 未动、R3-1 段作用域 | **符合** | admin.css diff +478/-0，无任何 :root 行；全部新增规则行（含 @media 内）均 `body.admin-backend` 前缀，仅 @media 包裹行本身裸写、其内部选择器已核全部带作用域。 |
| 7 | 控制器改动边界 | **符合** | 全部控制器 diff 仅 `CopybookController::index`：新增 COUNT（同 tenant_id 同参）+ LIMIT/OFFSET 15 + GET page `(int)` 白名单 + `max(1,…)`/越界收敛末页 + 视图变量透传；`ORDER BY b.status DESC, b.sort_order DESC, b.id DESC` 与查询口径零改动。toggle/delete 等其余 action 未动。 |
| 8 | 功能等价：student 13 项动作 | **符合（抽查 3 项）** | 编辑 `student/edit/{id}` 携排序/搜索/页码回跳 query（$editReturnQuery=$listQuery($page)）、提醒 `student/send-reminder?id=`、删除 `student/delete/{id}`+confirm（文案「删除后可在回收站恢复」保留）——href 与参数语义与 HEAD 版一致；批量删除 POST+CSRF、会员下拉三入口、搜索 GET sort+search 均保留（qa 已全量比对 13 项，结论一致）。 |
| 9 | 功能等价：copybook toggle/delete | **符合** | 仍 GET 链接 `copybook/toggle/{id}`/`delete/{id}` + confirm；confirm 文案「确定切换状态？/确定删除该字帖？」与旧版 POST form confirm（copybook_list.php:141/147）文案一致；控制器未改这两个 action 的路由语义。 |
| 10 | 功能等价：分页不改查询口径 | **符合** | copybook COUNT 与列表同 tenant_id；teachers 分页参数仅透传 search，URL 构建经 TenantResolver 与原 pageUrl 同源；无任何 SQL 口径变化。 |
| 11 | 旧版对照抽查（各 2 处） | **符合** | ① `D:/xiaoke/pages/student_list.php:131` 可见标题「学生列表 + sl-count 共 N 人」＝新 diff 同构；`:228 .sl-act is-main` 详情按钮＝新 `.sl-act is-main` 同名同位。② `D:/xiaoke/pages/copybook_list.php:72` 可见标题「字帖生成」＝新一致；`:7-8,17` perPage=15 + LIMIT/OFFSET 分页＝新控制器同参同式。 |

### 9.2 qa 报告 NOTE 裁定（4 条）

| NOTE | 内容 | 裁定 |
| --- | --- | --- |
| NOTE-1 | 会员下拉「微信访客」未读计数徽标未移植（旧版 `$wxGuestCount>0` 时 `<em>` 红点） | **立单，排 R3-3 学员域批之后**。属数据透传缺口（控制器未透出计数），非视觉回归；记入 E1-FUNCTION-GAPS「学员域管理视角」关联条目，与 wx-guests 页面同域处理，不阻断本批。 |
| NOTE-2 | points/referral 列表分页仍新形态（本批未接 xk_legacy_pagination） | **接受，属批次范围切分**。R3-1 批次定义的分页优先项为学生列表/老师管理/字帖生成（§1.3 明示），points/referral 列表分页回退归入 R3-2/R3-4 其余 a 类批，不立单。 |
| NOTE-3 | copybook 文档 title「字帖管理」→「字帖生成」与旧版字面不同 | **接受，按批次定义口径**。§1.4 #7 明确回退「字帖生成」（旧版可见标题即「字帖生成」，仅 renderHeader 参数为「字帖管理」）；本批文档 title 取「字帖生成」与用户点名口径一致，视为有意决策，不回改、不立单。 |
| NOTE-4 | payment openssl 环境项 + 真机截图比对建议 | openssl：**接受**——阻断修复复核轮 `OPENSSL_CONF` export 后 payment 16/16 未复现，确证为本机环境问题，与既往口径一致，不立单。真机截图比对：**立单排期（低优先级）**——qa 已完成 DOM/锚点级逐项对照，像素级真机核对留待 R3 全批完成后统一做一轮，避免逐批重复投入。 |

### 9.3 终验结论

**R3-1（高频精修批）：通过，同意合入。** 逐项 11 项核对全部符合；qa 两阻断（B1 details.php PHP 断裂、B2 断言同步）修复经复核 diff 确认在位（details.php `$tabs` 前已重开 `<?php`；tests 6 处断言同步未放宽语义）；全量 10 套件 162/162 全绿（payment 16/16）；样式边界（:root 未动、body.admin-backend 全作用域、布局/学员端/登录页零触碰）与控制器改动边界（仅 index 分页）干净；旧版抽查 4 处关键值逐字一致。4 条 NOTE 均已裁定（接受 2、立单 2，均不阻断）。

**建议 commit 信息：**

```
R3-1 高频精修批：11 页管理端视觉回退 + copybook 分页补齐

- admin.css：+478 行 R3-1 段（页头白卡 page-title-box / sl-* 列表 / 旧 renderPagination
  分页 / copybook-admin-card），全部 body.admin-backend 作用域，:root 未动
- 视图 13 页：标题回退（学生列表/字帖生成/积分商品管理等）、按钮形态对齐旧版
  （详情绿实心/编辑提醒更多描边/删除红字）、列表行去头像去 username、
  student/teachers/copybook 接入旧形态分页（首页/尾页+页码下拉）
- CopybookController::index：补 COUNT + LIMIT 15 分页（GET page 白名单、越界收敛），
  排序与租户口径零改动；toggle/delete 等其余 action 未动
- 学员端 6 页/_admin_layout/footer-nav.css/登录页未触碰；测试随 qa 断言同步另行提交
- 验证：qa 两节报告（docs/QA-R1.md），全量 162/162；pm 终验见 docs/PARITY-R1.md §9
```

---

## 10. F3 学员顶栏还原 · pm 终验（2026-12-09 追加）

> 对象：ui-dev 未提交 diff——`plugins/portal/views/_admin_layout.php`（+155/-4）+ `assets/portal/css/admin.css`（+325）。依据 `docs/E1-FUNCTION-GAPS.md` §5 缺口单与 `docs/QA-R1.md`「F3 验证」节（qa：S1~S7 全 PASS、162/162）。pm 本节为只读静态复核，未跑任何用例、未改代码。

### 10.1 逐项核对结论

| # | 核对项 | 结论 | 依据 |
| --- | --- | --- | --- |
| 1a | `admin_layout_student_topbar()` 与旧 `student_header.php` 逐段对照（抽查 logo-box / 铃铛弹窗 3 条上限 / avatar-btn 32px / userPopup 我的信息三要素） | **符合** | 四要素逐段一致：logo-box 整体可点回 `index.php?action=home`（经 menuUrl 落 portal/home）+ 36px logo（无则 `fa-graduation-cap`）+ school-name + campus-name-sub is-head 态；铃铛 `msg-circle-btn`+红点 active 态+弹窗 `MessageService::list($uid,0,1,3)` 取 3 条（管理端同函数为 5 条，学员页实测 3，qa S3b）+ 详情跳 message_detail + 底部「查看全部」→ message_list；`avatar-btn` 内联 `avatarHtml(...,32)`；userPopup 标题「我的信息」+ 剩余课时 stat + 个人中心 + 退出登录。JS 四函数成对移植且与管理端命名隔离（QA-R1 F3 §1 S2~S4 全 PASS） |
| 1b | 分流条件覆盖与不误伤 | **符合** | 全库 grep `admin_layout_header(`：第 2 参 `'学员'` 恰好仅 6 处——`checkin/{mine,checkin_form,record_edit,task_student}` + `homework/{mine,submit}`，与缺口单 6 页名单逐页一致；其余全部为 教务/系统/内容/管理页。`admin_layout_nav(` 全部 14 处调用均为 `('教务')` 且未传第 2 参（studentNav 恒 false → 走管理端顶栏），`$studentNav=true` 分支当前无调用点、为缺口单方案 §2 预留，不误伤任何管理页。管理页实测 S5-1/S5-2（admin-home、checkin/index）仍 `header admin-header student-header`，零波及 |
| 2a | 管理端 `admin_layout_topbar()` 函数体零改动 | **符合** | 以 `sed` 括号配对提取 HEAD 与工作区函数体逐字节 diff：**完全一致**（TOPBAR_IDENTICAL）；`admin_layout_student_footer_nav()` 同法比对亦一致（FOOTER_IDENTICAL）。布局文件其余改动仅为：新增 student_topbar 函数、header/nav 两处分流分支、CSS 版本号 `?v=20261209f3` |
| 2b | admin.css 纯末尾追加、`:root` 未动 | **符合** | `git diff assets/portal/css/admin.css` 删行 0（唯一 `-` 行为 diff 头），追加自 @@ -1342,3 起 325 行；diff 中无 `:root` 行，R3-0/R3-1 已落规则零触碰。新增规则全部 `body.admin-backend .header.student-header:not(.admin-header)` 前缀，与管理端顶栏 class 互斥 |
| 2c | 无控制器/视图/SQL 改动 | **符合** | `git status --short`：产品改动仅 2 文件（admin.css、_admin_layout.php）+ `docs/QA-R1.md`（qa 自身报告追加）；无任何控制器/路由/业务视图/SQL；6 个学员视图文件零触碰。注：工作区另有未跟踪 `docs/SKIN-PROPOSALS.md`，非本批产物，不并入本 commit |
| 3 | 数据来源合规 + 剩余课时 SQL 语义等价 | **符合** | 顶栏未调用旧 `CampusService`/`renderUserAvatar`/`getStudentRemainingHours`；数据全部走 `PortalService::siteName/siteLogo/campusDisplay/unreadMessageCount/avatarHtml/formatDate/formatHours/remainingHours` + `MessageService::list`。`PortalService::remainingHours`（PortalService.php:77-89）与旧 `functions.php:459-472 getStudentRemainingHours` 逐项等价：同为 `course_records` 按 `student_id` 过滤、`SUM(hours)`、record_type 常量一致（新 `RECORD_TYPE_RECHARGE=2/DEDUCT=1` ↔ 旧 `config.php:149-150` 同值）、`购买−扣除` 口径、租户条件同为拼接 `tenantAnd`/`sqlTenantAnd`；仅返回形态 fetchOne 数组→scalar 浮点，语义不变 |
| 4 | qa 三条 NOTE 裁定 | 见 10.2 | — |
| 5 | 未移植项裁定 | 见 10.3 | — |

### 10.2 qa NOTE 裁定（3 条）

| NOTE | 内容 | 裁定 |
| --- | --- | --- |
| NOTE-1 | 头像 32px 与弹窗样式为声明值核验（浏览器级 computed 工具本轮不可用） | **接受。** 声明值已与旧 `style.css` 逐值一致（顶栏 padding/shadow/sticky、logo 36px 渐变、school-name 17px、campus-sub 12px、msg-popup 260px/z-1200、avatar 32px 等），且作用域 `:not(.admin-header)` 隔离已经 S5 运行时实测；纯 CSS 值核对的可信度足够，不构成合入风险。同意 qa 建议：R3 全批完成后统一做一轮真机/浏览器目检（与 R3-1 终验 NOTE-4 真机截图比对项并轨），不立新单 |
| NOTE-2 | `admin_layout_nav()` 分流处注释缩进与原结构不一致 | **接受，不修。** 纯注释外观，php -l 与运行行为无影响；要求 ui-dev 为缩进返工会引入无意义 diff 噪音 |
| NOTE-3 | 学员 md5 密码登录成功即被升级为 password_hash | **接受。** 属新框架 `Auth::login` 既有兼容行为（旧版登录同为 md5 校验语义，升级 hash 为安全增益），测试账号随探针清理删除，无数据残留、无行为回退风险，不需任何处置 |

### 10.3 未移植项裁定（旧 student_header.php 的 menu-circle-btn / nav-login-btn）

| 项 | 裁定 |
| --- | --- |
| `menu-circle-btn` 汉堡菜单 + `student-dropdown-menu`（关于我们/课程展示/师资力量/新闻中心/公开课程/收费标准/联系我们 7 个公开页链接） | **接受不移植，不立单。** 该汉堡菜单服务旧站公开页访客场景；本批 6 个学员页均为登录态功能页（checkin/homework 域），其导航职责已由学员底栏 5 项（S6 实测）承担，公开页入口在学员首页（portal/home）另行承载。缺口单 §5 修复方案亦未将其列入移植范围，属批次定义内的有意裁剪而非遗漏 |
| `nav-login-btn` 未登录「登录」按钮 + `openLoginModal()` | **接受不移植，不立单。** 6 页均挂登录守卫：未登录访问 302 去登录页（旧版同语义），学员顶栏的未登录分支在本布局下不可达（`$isLoggedIn=false` 时 header-right 渲染为空，不影响页面守卫行为），按钮无实际触发场景 |

### 10.4 终验结论

**F3：通过，同意合入（0 阻断，qa 3 条 NOTE 全部裁定为接受，2 项未移植项裁定为有意裁剪不立单）。** 依据：① diff 与缺口单 §5 方案逐条一致（新函数、双分流、CSS 追加、底栏不动四项全中）；② 学员顶栏四要素抽查与旧 student_header.php 逐段一致；③ 分流恰覆盖 6 学员页且管理页零误伤（grep 全调用点 + S5 实测双证）；④ 管理端顶栏/学员底栏函数体与 HEAD 逐字节零改动、admin.css 纯追加且 `:root` 未动、无控制器/视图/SQL 改动；⑤ 剩余课时为新框架等价实现，SQL 口径与旧 `getStudentRemainingHours` 语义相同（购买−扣除、同表同常量同租户条件）；⑥ qa S1~S7 全 PASS + 全量 162/162 全绿。

**建议 commit 信息：**

```
F3 学员顶栏还原：6 学员页退出管理端蓝紫顶栏，按旧 student_header.php 移植学员头

- _admin_layout.php：新增 admin_layout_student_topbar()（logo-box 回首页/36px logo/
  机构名+校区名、铃铛弹窗最近 3 条+红点+查看全部、32px 头像+我的信息弹窗：
  剩余课时/个人中心/退出；JS 四函数成对移植并与管理端命名隔离）；
  admin_layout_header 按 $group==='学员'、admin_layout_nav 按 $studentNav 分流；
  admin_layout_topbar()/admin_layout_student_footer_nav() 函数体零改动
- admin.css：末尾追加 325 行学员头样式（旧 style.css 原值移植），
  全部 body.admin-backend .header.student-header:not(.admin-header) 作用域，
  :root 与 R3-0/R3-1 规则零触碰；CSS 版本号 ?v=20261209f3
- 数据走 PortalService/MessageService 新框架实现，不调用旧函数；
  剩余课时口径与旧 getStudentRemainingHours 语义等价（course_records 购买−扣除）
- 未移植（有意裁剪）：menu-circle-btn 汉堡菜单 / nav-login-btn（6 页均登录态，
  见 docs/PARITY-R1.md §10.3）
- 验证：qa S1~S7 全 PASS（docs/QA-R1.md「F3 验证」节），全量 10 套件 162/162；
  pm 终验见 docs/PARITY-R1.md §10
```

---

## 11. R3-2 终验（pm 功能对照审核，2026-12-09）

对象：未 commit 工作区 R3-2 批（基线 ee1013e）：referral/{promoter_list,promoter_detail,promoter_form} + copybook/{categories,form,upload} + booking/{fields,field_form,records} 共 9 页 + admin.css 末尾 is-settle 追加；qa 报告 docs/QA-R1.md「R3-2 验证」节（162/162 全绿）。

### 11.1 diff 与旧版抽查（D:/xiaoke 只读基线）

| 抽查点 | 旧版 | 新版 | 结论 |
| --- | --- | --- | --- |
| promoter_list 标题/加号 | page-title「推广人管理」+ page-title-btn-add 圆形绿加号（promoter_list.php:247-258） | `<h1><i fa-user-plus>推广人管理` + xk-btn-add（绿渐变 #1cc88a→#169b6b 同值） | 一致 |
| promoter_list 核销色 | .pl-action-btn.settle #fff8e6/#f6d365/#d68910，hover #fef3cd/#b9770e（css/promoter_list.css:160-169） | admin.css:1700-1701 .xk-link-btn.is-settle 逐值同（hover 多带 border-color:#f6d365） | 一致（见 NOTE-3） |
| promoter_detail 编辑 | 页头 page-title-btn 蓝实心 #4e73df（promoter_list.php:264） | 页头 xk-btn-primary（#4e73df），移出卡片头 | 一致 |
| promoter_form 标题/详情/保存 | 动态标题；edit 态页头 outline 详情；保存 .pl-form-btn.save 绿渐变 #1cc88a→#169a6a（css:286） | 动态标题 + 编辑态页头 ghost 详情 + 保存 xk-btn-success 绿实心 | 形态一致；保存为绿实心非渐变（NOTE-1） |
| copybook 三页标题 | 字库管理（char_library.php:74）/编辑·创建字帖（edit.php:88）/上传字帖 | 逐字一致，图标 fa-book/fa-pen-fancy/fa-file-arrow-up 对应 | 一致 |
| booking 三页标题/新建 | 预约表单管理+圆形加号（form_list.php:50-54）/编辑预约表单/预约记录 | 逐字一致；新建 href=/booking/fields/create 不变 | 一致 |
| 页头保存（copybook form / booking field_form） | page-title-btn green 绿实心（edit.php:91、form_edit.php:73） | xk-btn-primary 蓝 | 偏差（NOTE-2，超本批 scope） |

### 11.2 功能等价（diff 逐行抽查）

- 核销 href=/referral/promoters/settle/{id} + confirm 原文不变；详情/编辑/删除 href 不变；promoter_form 返回/取消编辑态指 detail/{id}，与旧 cancelUrl（promoter_list.php:338-340）语义一致；booking 新建/字段保存 href、form 结构、CSRF 均未动。
- 六页（copybook×3 + booking×3）内联色删除仅为 style 内 color/var token 替换与页头 icon 去内联色，无任何业务属性（name/action/method/href/文案）变动。
- QA HTTP 级实测（新增→详情→核销 DB 归零、booking 字段入库）已复核报告，与 diff 结论互证。

### 11.3 qa 3 条 NOTE 裁定

| NOTE | 裁定 |
| --- | --- |
| ① promoter_form 保存绿实心 vs 旧绿渐变 | **接受现态，立低优尾巴单（排期下一 a 类批）**。xk-btn-success 为全局共享类（旧 .page-title-btn.green 同源），改渐变会波及他页；绿系同族非阻断。修法：页头局部类补渐变，勿动全局类 |
| ② copybook/booking 页头保存仍蓝 vs 旧 green | **立单排期下一批**。本批对该两文件 scope 仅清内联色，按钮配色未在批次定义内；与 NOTE-① 同批处理 |
| ③ is-settle hover 带 border-color:#f6d365 | **接受，仅记录不立单**。与旧静止态边框同值，hover 背景变化时边框不变，无视觉偏差 |

### 11.4 ui-dev 遗留 4 条裁定

| 遗留 | 裁定 |
| --- | --- |
| ① 列表详情绿实心 vs 旧灰描边 | **接受，不立单**。R3-2 将详情从描边升为 is-main 绿实心，承接核销改黄描边后的行内主操作位，与全局列表行内主操作规范（sl-act.is-main 同源）一致；如日后要求逐像素还原再并入 NOTE-① 尾巴单 |
| ② form 编辑态返回/取消仍指列表 vs 旧指详情 | **不成立（代码已正确）**。promoter_form.php 返回与取消编辑态均指 detail/{id}，与旧 cancelUrl 语义一致；ui-dev 记忆偏差，无需处理 |
| ③ 新增页文档 title「页名 - 机构名」vs 旧「添加表单字段」 | **接受，不立单**。旧 title 为 renderHeader 历史遗留未按页更新；「勿拼机构名」顾虑仅针对小程序 web-view 同步的学员 H5 页，管理端不适用，统一为改进 |
| ④ qa_probe/r32/qa_r32_write_test.php 是否入库 | **入库**。脚本自建 qa_r32_ 前缀、结束自清、依赖 tests/lib.php 可复跑，属回归资产；随本批 git add qa_probe/r32/ |

### 11.5 边界与重要说明

- admin.css：`:root` 既有 token 值零改动、is-settle 为末尾纯追加 ✓；**但工作区同文件另含并发 skin 批次改动**（:root 内新增约 30 个 --xk-* 衍生 token 及全文件硬编码色 var() 化），qa 报告「唯一 hunk 为末尾追加」系其快照时点结论，终验时点已不成立，特此说明。
- admin_home 零改动 ✓（git status 未列出）；无任何控制器改动 ✓。
- 工作区并发存在 skin 批次未提交内容：plugins/skin/、tests/skin_test.php、docs/SKIN-PROPOSALS.md、_admin_layout.php skin 注入、settings.php 皮肤卡、约 30 个视图 var(--xk-*) 令牌化（qa_probe/skin 日志全绿）。该批不在本轮终验范围，需另行走验收。
- 提交建议：分两笔。第一笔 R3-2：9 个视图 + admin.css（git add -p 仅取末尾 is-settle hunk）+ docs/QA-R1.md + docs/PARITY-R1.md + qa_probe/r32/；第二笔 skin 批：其余（admin.css 余量 hunk、_admin_layout.php、settings.php、plugins/skin/、tests/skin_test.php、docs/SKIN-PROPOSALS.md、各视图 var 化）。若团队决定合并提交，须在 commit 信息中分段列明两批内容。

### 11.6 R3-2 终验结论

**通过，同意合入（0 阻断；qa 3 NOTE：2 立单排期 + 1 记录；ui-dev 4 遗留：1 不成立 + 3 接受不立单 + 1 入库）。** 9 页页头白卡/标题/按钮形态与旧版逐字逐值一致（核销黄描边 promoter_list.css:160-169 逐值比对通过），功能语义零改动，写链路 QA 实测 + 162/162 全绿佐证；边界（admin_home、控制器、:root 既有值）守住。R3-2 达成合入条件。

**建议 commit 信息（第一笔 R3-2）：**

```
R3-2 推广人/字帖/预约 9 页页头白卡还原 + 核销黄描边

- referral 三视图：promoter_list 页头白卡+xk-btn-add+详情 is-main+核销
  is-settle（旧 promoter_list.css:160-169 #fff8e6/#f6d365/#d68910 逐值移植，
  admin.css 末尾追加）；promoter_detail 编辑移页头（蓝实心=旧 page-title-btn）；
  promoter_form 动态标题+编辑态页头详情 ghost+保存 xk-btn-success，
  返回/取消编辑态指详情页（同旧 cancelUrl）
- copybook/booking 六视图：categories/form/upload + fields/field_form/records
  清内联 var(--xk-primary,#2563eb)，页头结构对齐旧版，href/confirm/form 零改动
- admin.css：仅末尾追加 .xk-link-btn.is-settle 2 规则+注释（:root 既有值零改动）
- docs/QA-R1.md「R3-2 验证」162/162 全绿；qa_probe/r32 写链路探针入库
- 裁定与尾巴单见 docs/PARITY-R1.md §11（NOTE-1/2 页头保存按钮配色下批处理）
```
