# CHANGES-P11a — 支付域收口：订阅支付服务 / checkout / 双异步回调 / 平台剩余 5 页 / 到期提醒 cron

## 一、基本信息

| 项 | 内容 |
|---|---|
| 批次 | P11a（P11 六批第 1 批，详见 `docs/PLAN-P11.md`） |
| 范围 | 旧 `modules/payment/*`、`modules/sms/SmsService.php`、`modules/platform/PlatformSettings.php`、`modules/DatabaseBackup.php`、`platform/pages/website/checkout.php`、`platform/pages/website/pay_notify_{wechat,alipay}.php`、`platform/pages/admin/{settings,upload_settings,ops,cloud_migrate,poster_presets}.php`、`platform/cron/expiry_notify.php` |
| 交付 | 服务层 5 类 + 控制器 4 个 + 视图 6 个 + CLI 1 个 + 回归 2 套（22 用例） |
| 决策依据 | PLAN-P11 D1（回调双端并存）、D3（守卫沿用）、D4（支付先行）已确认 |

## 二、改动原因

- 支付域是旧站遗留域中**资金风险最高**的一块，独立一批先行迁移并配套自动化用例（验签/幂等/重复通知）。
- P8 批次迁移官网时 checkout 留在旧站（依赖支付网关）；本批补齐后官网注册→续费全链在新框架闭环。
- 旧 `Alipay::sign()` 曾存在乱码混淆的损坏代码（发起支付宝支付会 fatal），迁移时重写修复。
- 旧站 register/checkout 双页共用 `SmsService`，而 P8 批次的官网注册在新框架自建了一条 sms_logs 校验链（stub），存在双轨；本批统一收口。

## 三、旧实现与新路由对照

| 旧入口（index.php?app=platform&action=…） | 新路由（/v2.php?_r=platform/…） | 说明 |
|---|---|---|
| `saas_checkout`（GET/POST） | `site/checkout` | 官网订阅续费/升级支付页；POST 挂 CSRF |
| `saas_pay_notify_wechat`（POST XML） | `site/pay-notify/wechat` | 无守卫无 CSRF；应答 SUCCESS/FAIL XML |
| `saas_pay_notify_alipay`（POST form） | `site/pay-notify/alipay` | 无守卫无 CSRF；应答 success/fail 纯文本 |
| `saas_sms_send`（POST） | `site/sms-send` | P8 已有，本批接入真实发送（SmsService） |
| `platform_settings`（GET/POST） | `settings` | 备份/下载 + 支付/短信/小程序 16 key |
| `platform_upload_settings`（GET/POST） | `upload-settings` | 本地/七牛/腾讯三选 + 密钥加密 + test_upload |
| `platform_ops`（GET） | `ops` | 五维巡检看板（只读） |
| `platform_cloud_migrate`（GET/POST） | `cloud-migrate` | 存量文件分批迁移（进度续传/失败重试/重置） |
| `platform_poster_presets`（GET/POST） | `poster-presets` | 海报预设 CRUD + 同步机构 + 推云 |
| `platform/cron/expiry_notify.php` | `tools/expiry_notify.php`（仅 CLI） | 到期前 7/3/1 天写 sms_logs |

新增服务层（`src/`）：`Platform\PlatformSettings`（KV 配置）、`Payment\PaymentService`（下单/落账/订阅续期事务/模拟支付）、`Payment\WechatPay`（NATIVE 扫码，MD5+XML）、`Payment\Alipay`（page.pay，RSA2）、`Sms\SmsService`（验证码发送/校验，register/renew 双 purpose）、`Support\DatabaseBackup`（纯 PHP 全库备份）。

## 四、行为说明（与旧版逐条对照）

1. **下单取价**：createOrder 按 plan `price_yearly/price_monthly` 取价、订单号 `XK+时间+8hex`，等价旧版。
2. **支付落账事务**：markPaid 事务内「orders 置已付 + activateSubscription 续期租户」；续期基准 `max(now, 当前到期)` +1 月/+1 年，同步套餐配额、清 trial 标记——逐行等价。
3. **幂等**：markPaid 仅当订单仍为待付时处理；重复回调第二次查不到待付订单返回失败应答（微信 FAIL XML / 支付宝 fail），不再续期。
4. **微信回调验签**：MD5（ksort 拼接 `&key=`），签名比对改用 `hash_equals`（时序安全，行为等价）。
5. **支付宝回调验签**：RSA2-SHA256，剔除 sign/sign_type 后排序拼接；`sign()` 按公钥同款 PEM 模板重写并支持 PKCS#1/PKCS#8 私钥双格式（修复旧版损坏代码）。
6. **回调默认地址**：notify_url 未配置时默认指新框架 `/v2.php?_r=platform/site/pay-notify/*`；**商户后台已配置的 notify_url 不受影响（D1 双端并存）**，切换由验收后单独操作。
7. **checkout**：GET 渲染 + POST create_order（短信开启验手机号+renew 验证码；关闭时取租户 owner）+ POST simulate_pay（仅 `APP_DEBUG=1` 或 `APP_ENV=development`）；`paid=1` 回跳展示成功——逐条等价。
8. **短信收口**：官网注册与续费统一走 `App\Sms\SmsService`（`sms_verification_codes` 表，60 秒频控、10 分钟有效、purpose 隔离）；废弃 P8 过渡期的 sms_logs 直查校验链。开发模式行为与旧版一致（debug_code 回传、万能码 123456）。
9. **平台设置页**：备份/下载（GET 带 `_csrf`）、16 key 保存、上传存储三选（密钥 `encryptString` 加密、留空不修改）、test_upload 六前缀实测——等价。
10. **运维/迁移/海报**：五维看板查询、分批迁移（每批 20、25 秒预算、进度存 platform_settings）、海报 CRUD/seed_all/push_local_to_cloud——逻辑等价；海报保存/删除不再 `setFlashMessage`+redirect，改为直接渲染结果消息（新框架无旧 flash 链，行为差异仅消息呈现方式）。
11. **依赖引入**：云上传/加密/海报函数经 `MpPlugin::bootLegacyServices()` 只读引入旧 `functions.php`（沿用 P7b/P10 惯例）；`STORAGE_TYPE_*`/`UPLOAD_PATH`/`DB_NAME` 由旧 config.php 提供（App::boot 已加载）。
12. **备份目录**：`DatabaseBackup` 落 `xiaoke1/data/backups`（旧站为 `xiaoke/data/backups`），保留 20 份、.htaccess/index.html 守护。

## 五、决策与边界

- **D1 双端并存**：本批只迁代码不改商户后台；旧站 checkout/回调页面原样保留可回退。切换 notify_url 前建议先跑对账脚本比对两端流水。
- **守卫（D3）**：4 个超管页沿用 `Auth::requirePlatformAdmin` + POST CSRF；checkout 官网上下文免登录；回调端点无守卫无 CSRF（协议要求）。
- **布局**：平台后台 5 页沿用 `platform_layout_header` 朴素内联风格（旧 pfa-* 样式类随 D2 统一布局时重构，不在本批）。
- **NAV**：追加「系统设置 / 运维监控 / 海报预设」三项。
- **不做**：微信支付 V3 API、真实阿里云短信 SDK（旧版即 stub，`dev:logged`/`aliyun:stub` 行为保持）、备份异地存储。

## 六、验证记录

全部自动回归通过（测试服务器 php -S 127.0.0.1:8910）：

- **`tests/payment_test.php` 14/14**：下单取价 / 套餐不存在 / 模拟支付落账+续期（年付基准=max(now,到期)）/ markPaid 幂等（二次失败且 expires_at 不变）/ 月付+1月且过期租户以当前时间为基准 / PlatformSettings 读写回环 / SmsService 发送+renew 校验+已用失效+频控+purpose 隔离 / **微信回调（HTTP）合法签名落账 SUCCESS** / **重复通知幂等（第二次 FAIL 且不续期）** / **篡改签名 FAIL 且不落账** / **支付宝回调（HTTP）RSA2 合法签名落账 success** / **非成功态回 success 不落账 + 篡改签名 fail** / checkout GET 渲染 / paid=1 已付回跳展示成功。
- **`tests/p11a_admin_test.php` 8/8**：超管登录 → settings 备份表+三组配置表单 → settings 保存 16 key 回环（读库校验+还原）→ upload_settings 三选+区域 → ops 五维看板 → cloud_migrate 看板（本地存储提示）→ poster_presets 列表+同步卡（遗留函数引入正常）→ 未登录访问 302。
- **`tools/expiry_notify.php` CLI 冒烟**：正常退出 `done, sent=0`（无到期机构时不写日志）。
- 语法检查全部新增/修改文件通过。

调试期修复记录（供后来者参考）：`App\Payment` 命名空间内未 `use App\Platform\PlatformSettings` 导致回调 500；Windows CLI 下 `openssl_pkey_new` 需先 `export OPENSSL_CONF`（脚本内 putenv 太晚）；支付宝测试签名数据须剔除 `sign_type` 后拼接（与真实支付宝回调一致）。

## 七、回滚方案

- 回调/checkout 均为双端并存，回滚 = 商户后台 notify_url 维持旧站地址 + 用户访问旧站入口即可，**无数据迁移**。
- 代码回滚：`git revert` 本批提交；新框架路由与 NAV 随代码回滚，旧站文件全程未动。
- 本批新增表/列：无（platform_settings / sms_verification_codes / platform_poster_presets 均为既有表，ensureTable 幂等）。
- 测试数据：回归脚本自带 shutdown 清理（订单/租户/套餐/验证码/配置还原），无残留。
