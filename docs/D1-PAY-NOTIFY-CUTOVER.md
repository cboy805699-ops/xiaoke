# D1 支付回调地址切换执行方案（待验收后对账执行）

> 依据：`docs/archive/PLAN-P11.md` 决策 D1（建议 b：代码双端并存 → 验收后单独切换 → 切换前对账）、
> `docs/archive/CHANGES-P11a.md` 第 6 条（notify_url 留空走默认新框架地址，商户后台已配置不受影响）、
> `docs/CHANGES-P11.md` 第 24/39/58 行（回调切换待验收后单独操作、对账优先、切换前旧回调不得下线）。
>
> 本文是**执行方案 + 勘察结论**，不是已执行的变更。真正的切换窗口由项目负责人确认后执行。
>
> **决策（2026-12-04）：路径 B——两键留空、走默认地址、不写死。** 下文第三节「切换的两种路径」保留路径 A 备查，但本批不采用。
> 路径 B 下配置层面「零变更」：`platform_settings.wechat_pay_notify_url` / `alipay_notify_url` 本就为空，
> 现状即目标态；回调去向由**下单请求的 `HTTP_HOST`** 决定（见第八节「路径 B 验证记录」的拼装验证与协议隐患）。

## 一、当前勘察结论（2026-12-04，库 `school_hdbjwl_cn`）

| 项 | 现状 | 含义 |
| --- | --- | --- |
| 新框架回调端点 | 已就位：`POST /v2.php?_r=platform/site/pay-notify/wechat`（XML）、`/alipay`（form），无守卫/无 CSRF，验签在 `WechatPay/Alipay::handleNotify` | 代码侧已具备接收能力 |
| 幂等与事务 | `PaymentService::markPaid` 事务内更新 `orders` + 续期订阅；仅 `pay_status=0` 才落账，重复回调直接返回失败响应 | 重复通知不会重复入账（已有 15 条 payment 用例覆盖） |
| `platform_settings` 中的 notify_url | `wechat_pay_notify_url` = 空、`alipay_notify_url` = 空 | 处于 D1「双端并存」：新框架下单默认打新回调，旧站下单默认打旧回调 |
| 商户凭证 | `wechat_pay_appid/mchid/key`、`alipay_app_id/private_key/public_key` **全部为空** | 当前库无法发起真实网关支付；若生产同库，须先确认凭证来源 |
| 订单流水 | `orders` 仅 1 笔（id=11，调试订单 `XKDBG…`，`pay_status=0` 未支付）；无已支付订单 | 无可比对的成功回调流水，对账只能覆盖结构完整性 |
| 生产域名 | 库中资源 URL 均为 `https://xiaoke.hdbjwl.cn/…`；旧站 `.env` 的 `SITE_URL=http://192.168.1.4/`（内网，陈旧）；新框架**不读 SITE_URL**，回调默认地址按请求 `HTTP_HOST` 动态拼 | 切换前必须确认生产访问域名，避免回调拼到内网/测试域名 |
| 对账基线 | `tests/pay_reconcile.php` 已跑通，基线快照 `data/pay_reconcile_baseline.json`（已被 gitignore）；结论：无结构性异常，7 条孤儿日志 + 5 条孤儿明细均为 2025-11 历史假数据，与支付回调无关 | 切换前门禁脚本就绪 |

**判断**：当前库是开发/准生产状态（凭证空、无真实流水、SITE_URL 为内网）。真正的生产切换须在**生产库 / 生产环境**执行下列步骤，并以生产环境重跑对账基线为准。

## 二、目标回调地址（切换后）

以生产域名 `xiaoke.hdbjwl.cn` 为例（**执行前请确认实际生产域名与协议**）：

| 渠道 | 目标 notify_url |
| --- | --- |
| 微信支付 | `https://xiaoke.hdbjwl.cn/v2.php?_r=platform/site/pay-notify/wechat` |
| 支付宝 | `https://xiaoke.hdbjwl.cn/v2.php?_r=platform/site/pay-notify/alipay` |

这个地址是**新框架默认地址**（`WechatPay::defaultNotifyUrl()` / `Alipay::defaultNotifyUrl()` 按 `HTTP_HOST` 拼出），
也是旧站 `PlatformSettings::get('wechat_pay_notify_url')` 留空时的对照基线。

## 三、切换的两种路径（本批选定 B；A 作为备选保留）

### 路径 A：系统设置页显式写入绝对地址（备选，本批不采用）

在**新框架**超管后台「系统设置 → 支付短信与备份」页：
`GET/POST /v2.php?_r=platform/settings`（超管守卫 + CSRF），把两个回调 URL 输入框填为第二节「目标回调地址」的绝对地址并保存。

- 写入落点：`platform_settings.wechat_pay_notify_url` / `platform_settings.alipay_notify_url`（平台全局，无 tenant 维度）。
- 效果：`WechatPay/Alipay` 下单时 `$cfg['*_notify_url'] !== ''` 命中，用**写死的绝对地址**，不再依赖运行时 `HTTP_HOST`；
  即使生产走反向代理 / 多域名 / 内网回源，回调地址也稳定。
- 与旧站关系：**新旧站共用同一 `platform_settings`**，写入后旧站下单也会把回调打到新框架地址——这正是「切换」的效果；
  旧站旧回调页面（`saas_pay_notify_*`）保留不删，作为回退兜底（D1 要求）。

### 路径 B：保持留空，依赖默认地址

什么都不改，只要生产入口已全部切到新框架、访问域名正确（HTTPS + `xiaoke.hdbjwl.cn`），
新框架下单的 notify_url 默认就是第二节「目标回调地址」中的地址。

- 风险：地址随 `HTTP_HOST` 变化，反向代理 / 多域名配置不当会拼错；**协议探测已对齐旧站四路信号（见第八节「路径 B 验证记录」），反代场景已消除该风险**。
- 适用：本批已选定路径 B——确认生产单一入口域名、HTTPS 正常即可，配置零变更。

### 商户平台侧（微信商户平台 / 支付宝开放平台）

微信/支付宝下单请求携带的 `notify_url` 参数优先于商户平台配置。因此**路径 B 下回调地址由下单请求动态携带，商户平台侧通常无需改动**。
若历史在商户平台配置过回调地址（D1 所称「商户后台已配置的 notify_url」），请核对它与第二节「目标回调地址」中的地址一致；
如不一致，以下单请求实际携带的地址为准，或在商户平台同步更新（外部操作，需项目负责人执行）。

## 四、执行前门禁（全部满足才切）

1. **验收状态**：P11a 支付域已完成回归（payment 16 用例全绿，含 markPaid 并发抢占），项目负责人确认验收通过。
2. **生产环境确认**：确认生产库地址、生产域名（`xiaoke.hdbjwl.cn`?）、协议（HTTPS?）、商户凭证已正确配置（当前库为空）。
3. **对账基线**：在生产环境跑 `php tests/pay_reconcile.php --snapshot=data/pay_reconcile_baseline.json`，确认退出码 0、无异常项。
4. **切换窗口**：选低峰时段；通知相关方；保留旧站回调页面不删。
5. **回退预案**：见第六节「回退（分钟级）」，分钟级可回退。

## 五、切换后验证清单

1. 路径 A 保存后，回读 `platform_settings` 两键确认为目标地址；或路径 B 下确认下单请求里的 notify_url 参数为目标地址。
2. 真实小额下单各一笔（微信、支付宝），完成支付，确认：
   - `orders.pay_status = 1`、`trade_no` 有值、`paid_at` 有值、`pay_method` 正确；
   - 对应租户 `tenants.expires_at` 按周期顺延、`plan_id` 同步、`trial_ends_at` 清空；
   - 日志无「重复入账」（`markPaid` 幂等应使第二次回调返回失败响应但订单不重复）。
3. 再跑 `php tests/pay_reconcile.php --snapshot=data/pay_reconcile_baseline.json`：
   - 快照对比应仅显示新增的 2 笔已付订单及其订阅变化；
   - 无异常项、退出码 0。
4. 观察一个结算周期，确认对账无差异后再考虑下线旧站回调页面。

## 六、回退（分钟级）

- 路径 A：系统设置页把两个 notify_url 清空并保存（回到留空 → 各自默认地址），或直接把 `platform_settings` 两键置空。
- 路径 B：无需改动（本就留空）。
- 商户平台侧若改过：改回原回调地址。
- 旧站 `saas_pay_notify_*` 页面在观察期结束前一直保留，随时可承接回退后的回调。

## 七、对账脚本说明

`tests/pay_reconcile.php`（只读，绝不改业务数据）：

```bash
# 首次/切换前：落盘基线
php tests/pay_reconcile.php --snapshot=data/pay_reconcile_baseline.json

# 切换后：带基线对比，只看差异
php tests/pay_reconcile.php --snapshot=data/pay_reconcile_baseline.json
```

检查项：配置现状与凭证提示、订单状态分布、已付订单 `trade_no/paid_at/pay_method/金额` 完整性、
状态机一致性（未付却有流水号）、订单号/流水号重复、`orders` vs `order_items` 金额口径、
订单-日志引用完整性、已付订单对应租户订阅到期一致性、`recharge_records` 辅助流水。
异常项退出码 1（可作切换门禁），结构性无异常退出码 0。

另有 `tests/d1_acceptance.php`（只读）对 `D1-ONE-PAGER.md` 第五节「验收总清单」15 项做一键自检：
自动判定 D-3/D-4、C-1/C-3/C-5/C-9 共 6 项（其中 C-9 复用本对账脚本），其余 9 项输出 `MANUAL` 附检查要点。
退出码 0 仅表示自动项无 FAIL，**不代表可切换**——MANUAL 项仍须逐条人工核对。

## 八、路径 B 验证记录（2026-12-04）

已选定路径 B（留空走默认、不写死），本批做了如下只读验证，**未改任何配置**：

1. **配置现状**：`platform_settings` 两键均为空串 → 现状即路径 B 目标态，配置零变更。
2. **默认地址拼装**（反射调用 `defaultNotifyUrl()`，模拟 `HTTP_HOST=xiaoke.hdbjwl.cn`）：
   - `REQUEST_SCHEME=https` → `https://xiaoke.hdbjwl.cn/v2.php?_r=platform/site/pay-notify/wechat`（支付宝同理 `/alipay`）——正确。
   - `REQUEST_SCHEME=http` → `http://xiaoke.hdbjwl.cn/...`——协议随请求，符合预期。
3. **端点真实可达**（8910 本地服务器，伪造签名 POST）：
   - 微信端点 → HTTP 200，`<return_code>FAIL</return_code><return_msg>签名错误</return_msg>`；
   - 支付宝端点 → HTTP 200，`fail`；
   - 两者均进入 `handleNotify` 验签逻辑并正确拒绝伪造签名，**无 500 / 404**，回调链路通。
4. **对账基线**：`tests/pay_reconcile.php` 退出码 0，无结构性异常（详见第一节「当前勘察结论」）。

### 路径 B 协议拼装隐患 —— 已修复（2026-12-04）

新框架原 `WechatPay/Alipay::defaultNotifyUrl()` 只读 `REQUEST_SCHEME`，不读 `HTTPS` / `HTTP_X_FORWARDED_PROTO`，
在反代场景（`REQUEST_SCHEME=http` + `HTTPS=on`）会拼出 `http://` 回调，可能被网关拒收。

**已按「改默认地址协议探测对齐旧站」处理**：新增 `src/Payment/PaymentUrl.php`（`baseUrl()/scheme()/host()`），
协议探测逐字对齐旧站 `buildSiteUrl()` 四路信号——`HTTPS` 非 off、`SERVER_PORT=443`、`REQUEST_SCHEME=https`、
`HTTP_X_FORWARDED_PROTO` 含 `https`；`WechatPay::defaultNotifyUrl` 与 `Alipay::siteBaseUrl`（含 return_url）均改走该 helper。
仍按请求域名动态拼、**不读 SITE_URL、不写死**，符合路径 B 决策。

验证（协议探测修复当时的时点记录）：`tests/payment_test.php` 新增协议探测用例覆盖四路 https 信号 + http 保持 + HTTPS=off 不强升 + CLI 回退 localhost；
payment 专项 15/15、全量 9 套件 139 用例全绿，对账通过。**当前基线已更新为 140 用例（payment 16，另含并发幂等用例），以 `docs/CHANGES-P11.md` 与一页说明第三节为准。**

## 九、待项目负责人拍板

> 生产域名 / 商户凭证的逐条验收标准（D-1~D-6、C-1~C-9，含检查方法与通过标准）合并见 `docs/D1-ONE-PAGER.md` 第五节「验收总清单」，此处不重复维护。

- [x] 路径选择：**路径 B（留空走默认、不写死）** —— 已定。
- [x] 协议探测对齐旧站、反代场景 https 拼装正确性 —— 已修复并回归（见上）。
- [ ] 确认生产域名与协议（虽已支持四路探测，仍建议确认入口域名为 `xiaoke.hdbjwl.cn` 且对外 HTTPS）。
- [ ] 确认生产商户凭证已配置（当前库全空）。
- [ ] 确认 P11a 验收通过、指定切换窗口（路径 B 下配置零变更，主要动作是入口切流与观察）。
- [ ] 商户平台侧回调配置若为外部操作，需你自行执行或授权；配置零变更后通常无需改动商户平台。
