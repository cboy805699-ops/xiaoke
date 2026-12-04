# D1 支付回调切换——改动与验证说明（一页）

> 2026-12-04 · 库 `school_hdbjwl_cn` · 决策依据 `archive/PLAN-P11.md` D1（双端并存 → 验收后切换 → 切换前对账）

**一句话结论**：D1 定为**路径 B**（notify_url 留空、走默认地址、不写死），配置零变更；已就位只读对账门禁，
并把默认回调地址的**协议探测对齐旧站**，消除反代场景拼出 `http://` 的风险；全量 **140 用例全绿**
（含 `markPaid` 并发幂等加固）。生产切换仍待验收、凭证、域名与窗口确认后执行。

## 一、改动清单（11 次提交，按时间顺序）

| 提交 | 内容 |
| --- | --- |
| `f018e32` | 新增只读对账门禁 `tests/pay_reconcile.php` + 执行方案 `D1-PAY-NOTIFY-CUTOVER.md` |
| `96d327c` | 固化路径 B 决策，补默认地址拼装 / 端点可达验证，记录协议隐患 |
| `0c407f5` | **代码重点**：协议探测对齐旧站（新增 `PaymentUrl`，两处调用方改走 helper），payment 15 / 全量 139 全绿 |
| `3baa0b1` | D1 一页说明：改动清单 / 协议探测修复 / 八场景与 139 用例验证结果 / 待办 |
| `e3c86b4` | 补生产域名 / 商户凭证验收标准（D-1~D-6、C-1~C-9，逐条检查方法与通过标准） |
| `1bf59fd` | 验收标准合并为单张总清单（15 项逐条勾选） |
| `23716d2` | 文档一致性收口：路径 B 定案后的措辞/数字修正 + 全文档章节引用补章节名 |
| `f7cb3ce` | 验收落地：新增 `tests/d1_acceptance.php`（自动 6 项 / 人工 9 项）+ 文档一致性收口 |
| `4055094` | **PM 把关**：消除 D-4 假阳性 / `exec` 禁用降级 / 去硬编码 demo 租户，`--host` 支持 https 前缀 |
| `0dc48da` | 文档一致性把关：改动清单补全 9 次提交、CHANGELOG 补两条、详档去循环引用 |
| `fe82c93` | **代码把关**：`markPaid` 并发幂等加固 + 两子进程真并发用例；payment 15→16、全量 140 全绿 |

## 二、本次重点改动：协议探测对齐旧站

- **问题**：原 `WechatPay/Alipay::defaultNotifyUrl()` 只读 `REQUEST_SCHEME`；反代下 `REQUEST_SCHEME=http` + `HTTPS=on` 会拼出
  `http://` 回调地址，可能被微信/支付宝拒收。路径 B 依赖默认地址，此风险必须消除。
- **修复**：新增 `src/Payment/PaymentUrl.php`（`baseUrl()/scheme()/host()`），协议探测逐字对齐旧站 `buildSiteUrl()` 四路信号：
  `HTTPS` 非 off · `SERVER_PORT=443` · `REQUEST_SCHEME=https` · `HTTP_X_FORWARDED_PROTO` 含 `https`。
  `WechatPay::defaultNotifyUrl` 与 `Alipay::siteBaseUrl`（含 return_url）改走该 helper，消除两处重复探测。
- **约束**：仍按请求域名动态拼、`HTTP_HOST` 为空回退 `localhost`、**不读 SITE_URL、不写死**——符合路径 B。

### 附：并发幂等加固（PM 代码把关，本批）

- **问题**：`PaymentService::markPaid` 原在事务外 SELECT 待付订单，UPDATE 只按 `id` 不带状态条件；两个回调真并发时可各自读到 pending 并各自续期，导致租户被多送订阅期。串行重放用例覆盖不到此窗口。
- **修复**：SELECT 移进事务，改为带 `pay_status=0` 条件的 UPDATE，按影响行数原子抢占——只有把订单真正改成已付的那一方续期；并发另一方阻塞后当前读重新判定，影响 0 行直接失败。
- **验证**：新增两子进程真并发用例（共用发令枪同时冲 `markPaid`），断言恰好一方成功、租户仅续期一次；临时回退旧逻辑该用例即时失败（鉴别力已证），修复版连跑 3 次 16/16 稳定。关键表 `orders`/`tenants` 均为 InnoDB，事务有效。

## 三、验证结果

**协议探测（CLI 八场景，全部符合旧站语义）**

| 场景 | 拼装结果 |
| --- | --- |
| `REQUEST_SCHEME=https` / `HTTPS=on` / `SERVER_PORT=443` / `X-Forwarded-Proto:https` / `…:https,http` | `https://xiaoke.hdbjwl.cn/...` ✅ |
| `REQUEST_SCHEME=http` | `http://xiaoke.hdbjwl.cn/...` ✅ |
| `HTTPS=off` | 保持 `http://`（不强升）✅ |
| 无 host（CLI） | `http://localhost/...` ✅ |

**测试与链路**

- `tests/payment_test.php` 累计 2 例新增：协议探测（反射私有 `defaultNotifyUrl` + `$_SERVER` 保存/恢复隔离）+ `markPaid` 并发抢占（两子进程真并发落账，断言仅一方成功、租户只续期一次；旧逻辑下该用例失败，具备鉴别力）：payment **16/16**。
- 全量 9 套件 **140 用例全绿**（payment 16 / referral 18 / p11a 8 / p11b 15 / p11c 22 / p11d 14 / p11f 20 / r_tenant 8 / p11e 19）；对账脚本退出码 0，无结构性异常。并发用例连跑 3 次稳定。
- 回调端点真实可达（8910 伪造签名 POST）：微信 → `FAIL/签名错误`、支付宝 → `fail`，均 HTTP 200 进入验签逻辑，无 500/404。

## 四、当前状态与待办

- [x] 路径 B 定案（两键留空、配置零变更）
- [x] 对账门禁就位、基线跑通（7 条孤儿日志 / 5 条明细为 2025-11 历史假数据，不阻断）
- [x] 协议探测对齐旧站、四路信号 + 端点可达已验证、全量回归通过
- [ ] 生产域名 / 协议 / 商户凭证按 [第五节验收总清单](#五验收总清单) 逐条通过
- [ ] P11a 验收通过 + 指定切换窗口
- [ ] 商户平台侧回调配置若为外部操作，需项目负责人执行或授权（路径 B 下通常无需改动）

> 路径 B 下「切换」实质是入口切流 + 观察期对账复核，配置无需改动。详见 `D1-PAY-NOTIFY-CUTOVER.md`。

## 五、验收总清单

切换门禁：**下列 15 项全部通过才算可切换**，任一项不通过则不得切换。

**一键自检**：`php tests/d1_acceptance.php --host=https://xiaoke.hdbjwl.cn`（只读；`--host` 支持带协议前缀，
不带协议时按 CLI 缺省 `http`，且 D-4 会降级为 `MANUAL` 提示重跑）。
脚本自动判定 6 项（D-3/D-4、C-1/C-3/C-5/C-9，输出 PASS/FAIL）；其余 9 项因依赖生产环境 / 商户平台 / 真实支付，
输出 `MANUAL` 并附检查要点——**脚本退出码 0 不代表可切换，须 MANUAL 项也逐条勾选**。

D 组确认生产域名 / 协议 / 端点（库侧已验证拼装与可达，本组查生产环境侧）；
C 组确认两家网关凭证真实、配对、可用（当前 `platform_settings` 全空 = demo 模式）。凭证属敏感信息，
通过超管后台「系统设置 → 支付短信与备份」页录入，**勿写入仓库**。

| ✓ | # | 验收项 | 检查方法 | 通过标准 |
| --- | --- | --- | --- | --- |
| ☐ | D-1 | 对外域名确定 | 确认 `xiaoke.hdbjwl.cn` 为生产入口；浏览器访问 `https://xiaoke.hdbjwl.cn/` | 可访问；旧 `.env` 的 `192.168.1.4` 确认已失效 / 不再对外 |
| ☐ | D-2 | HTTPS 对外 | `curl -I https://xiaoke.hdbjwl.cn/v2.php?_r=platform/site/checkout` | HTTP 200/301/302；证书有效、非自签过期 |
| ☐ | D-3 | 反代协议透传 | 在下单请求上下文查 `PaymentUrl::scheme()`，或看真实下单发起的 URL | 四路信号至少一路命中，拼出 `https://…`（不再是 `http://`） |
| ☐ | D-4 | 回调端口径一致 | 确认下单页面与回调端点同域名同协议 | 下单 `https://xiaoke.hdbjwl.cn` → 回调 `https://xiaoke.hdbjwl.cn/v2.php?_r=platform/site/pay-notify/{wechat\|alipay}` |
| ☐ | D-5 | 回调端点公网可达 | 从外网 POST 两个端点（伪造签名即可） | 微信返回 `FAIL/签名错误`、支付宝返回 `fail`，HTTP 200；不被 WAF/防火墙拦截 |
| ☐ | D-6 | 无多云 / 多域名分裂 | 确认无第二个对外域名或 CDN 回源改写 Host | 所有用户下单入口收敛到同一域名，`HTTP_HOST` 唯一 |
| ☐ | C-1 | 微信凭证齐全 | 查 `platform_settings` 三键；`WechatPay::isConfigured()` | `wechat_pay_appid` / `wechat_pay_mchid` / `wechat_pay_key` 均非空；`isConfigured()` 为 true |
| ☐ | C-2 | 微信凭证真实 | 在微信商户平台核对 AppID / 商户号 / API 密钥；用真实密钥可完成一笔扫码 | 凭证与商户平台一致；微信侧能查到该商户的订单 |
| ☐ | C-3 | 支付宝凭证齐全 | 查 `platform_settings` 三键；`Alipay::isConfigured()` | `alipay_app_id` / `alipay_private_key` / `alipay_public_key` 均非空；`isConfigured()` 为 true（注意：`public_key` 不参与 `isConfigured()`，但回调验签必需，须单独确认） |
| ☐ | C-4 | 支付宝密钥配对 | 用支付宝提供的签名工具验证「应用私钥 ↔ 支付宝公钥」配对；代码兼容 PKCS#1 / PKCS#8（见 `Alipay::sign()`） | 签名验签自测通过；非「私钥改了公钥没改」的错配 |
| ☐ | C-5 | 回调 URL 字段留空 | 查 `platform_settings` 两键 | 路径 B 下 `wechat_pay_notify_url` / `alipay_notify_url` 保持**空串**（写死则偏离路径 B 决策） |
| ☐ | C-6 | 真实下单通道 | 小额真实下单各一笔（微信 NATIVE / 支付宝 page.pay） | 不走 demo 模式；网关返回真实支付二维码 / 跳转链接；订单出现在商户平台 |
| ☐ | C-7 | 真实回调落账 | 完成支付后查 `orders` 与租户 | `pay_status=1`、`trade_no`/`paid_at` 有值、租户 `expires_at` 顺延；回调返回 `SUCCESS` / `success` |
| ☐ | C-8 | 幂等复核 | 用网关「重发通知」或重放一次回调 POST | 第二次返回失败响应、`expires_at` 不再变化（不重复续期） |
| ☐ | C-9 | 对账门禁 | `php tests/pay_reconcile.php --snapshot=data/pay_reconcile_baseline.json` | 退出码 0、无异常项；仅新增的 2 笔已付订单与订阅变化 |

> 勾选方式：逐项核对后将 ☐ 改为 ☑。D 组任一不通过 → 默认回调地址可能拼错或不可达；C 组任一不通过 → 下单或回调会失败。两组均为切换硬门禁。
