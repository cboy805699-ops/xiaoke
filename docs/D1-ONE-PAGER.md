# D1 支付回调切换——改动与验证说明（一页）

> 2026-12-04 · 库 `school_hdbjwl_cn` · 决策依据 `PLAN-P11.md` D1（双端并存 → 验收后切换 → 切换前对账）

**一句话结论**：D1 定为**路径 B**（notify_url 留空、走默认地址、不写死），配置零变更；已就位只读对账门禁，
并把默认回调地址的**协议探测对齐旧站**，消除反代场景拼出 `http://` 的风险；全量 **139 用例全绿**。
生产切换仍待验收、凭证、域名与窗口确认后执行。

## 一、改动清单（3 次提交）

| 提交 | 内容 |
| --- | --- |
| `f018e32` | 新增只读对账门禁 `tests/pay_reconcile.php` + 执行方案 `D1-PAY-NOTIFY-CUTOVER.md` |
| `96d327c` | 固化路径 B 决策，补默认地址拼装 / 端点可达验证，记录协议隐患 |
| `0c407f5` | **本次重点**：协议探测对齐旧站（新增 `PaymentUrl`，两处调用方改走 helper），payment 15 / 全量 139 全绿 |

## 二、本次重点改动：协议探测对齐旧站

- **问题**：原 `WechatPay/Alipay::defaultNotifyUrl()` 只读 `REQUEST_SCHEME`；反代下 `REQUEST_SCHEME=http` + `HTTPS=on` 会拼出
  `http://` 回调地址，可能被微信/支付宝拒收。路径 B 依赖默认地址，此风险必须消除。
- **修复**：新增 `src/Payment/PaymentUrl.php`（`baseUrl()/scheme()/host()`），协议探测逐字对齐旧站 `buildSiteUrl()` 四路信号：
  `HTTPS` 非 off · `SERVER_PORT=443` · `REQUEST_SCHEME=https` · `HTTP_X_FORWARDED_PROTO` 含 `https`。
  `WechatPay::defaultNotifyUrl` 与 `Alipay::siteBaseUrl`（含 return_url）改走该 helper，消除两处重复探测。
- **约束**：仍按请求域名动态拼、`HTTP_HOST` 为空回退 `localhost`、**不读 SITE_URL、不写死**——符合路径 B。

## 三、验证结果

**协议探测（CLI 八场景，全部符合旧站语义）**

| 场景 | 拼装结果 |
| --- | --- |
| `REQUEST_SCHEME=https` / `HTTPS=on` / `SERVER_PORT=443` / `X-Forwarded-Proto:https` / `…:https,http` | `https://pay.example.com/...` ✅ |
| `REQUEST_SCHEME=http` | `http://pay.example.com/...` ✅ |
| `HTTPS=off` | 保持 `http://`（不强升）✅ |
| 无 host（CLI） | `http://localhost/...` ✅ |

**测试与链路**

- `tests/payment_test.php` 新增 1 用例（反射私有 `defaultNotifyUrl` + `$_SERVER` 保存/恢复隔离）：payment **15/15**。
- 全量 9 套件 **139 用例全绿**（payment 15 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11f 20 / r_tenant 8 / p11e 19）；对账脚本退出码 0，无结构性异常。
- 回调端点真实可达（8910 伪造签名 POST）：微信 → `FAIL/签名错误`、支付宝 → `fail`，均 HTTP 200 进入验签逻辑，无 500/404。

## 四、当前状态与待办

- [x] 路径 B 定案（两键留空、配置零变更）
- [x] 对账门禁就位、基线跑通（7 条孤儿日志 / 5 条明细为 2025-11 历史假数据，不阻断）
- [x] 协议探测对齐旧站、四路信号 + 端点可达已验证、全量回归通过
- [ ] 生产域名 / HTTPS 入口确认
- [ ] 生产商户凭证已配置（当前库全空）
- [ ] P11a 验收通过 + 指定切换窗口
- [ ] 商户平台侧回调配置若为外部操作，需项目负责人执行或授权（路径 B 下通常无需改动）

> 路径 B 下「切换」实质是入口切流 + 观察期对账复核，配置无需改动。详见 `D1-PAY-NOTIFY-CUTOVER.md`。
