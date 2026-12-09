<?php
/**
 * 预约成功页（旧 pages/booking_submit.php:49-57 成功态逐项复刻 · PARITY-R1 §1.4 批次 D）。
 * 对勾 icon + 「预约成功！」+「我们会尽快与您联系，请保持电话畅通。」+「返回首页」。
 * 页面壳：公开页无底栏导航。
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_layout.php';

portal_layout_header('预约试听');
?>
<style>
.bks-wrap{max-width:640px;margin:0 auto;padding:16px 12px 32px}
.bks-card{background:var(--xk-card-bg,#fff);border-radius:16px;padding:22px 18px;margin-top:12px;border:1px solid var(--xk-border,#e5e7eb);box-shadow:0 1px 4px rgba(0,0,0,.04)}
.bks-success{text-align:center;padding:40px 20px}
.bks-success i{font-size:60px;color:var(--xk-success,#1cc88a);margin-bottom:20px;display:block}
.bks-title{font-size:20px;font-weight:600;color:var(--xk-text,#333);margin-bottom:10px}
.bks-sub{font-size:14px;color:#666;margin-bottom:25px}
</style>

<div class="bks-wrap">
  <div class="bks-card">
    <div class="bks-success">
      <i class="fa-solid fa-circle-check"></i>
      <div class="bks-title">预约成功！</div>
      <div class="bks-sub">我们会尽快与您联系，请保持电话畅通。</div>
      <a href="<?= e(TenantResolver::url('portal/home')) ?>" class="xk-btn xk-btn-primary"><i class="fa-solid fa-house"></i> 返回首页</a>
    </div>
  </div>
</div>
</main></body></html>
