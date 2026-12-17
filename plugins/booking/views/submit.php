<?php
/**
 * 公开预约提交页（旧 pages/booking_submit.php 逐项复刻 · PARITY-R1 §1.4 批次 D）。
 * 无需登录（路由不挂守卫，与旧版一致）；按 booking_form_fields status=1 动态渲染
 * text/number/textarea/select/date 四类控件（旧版四类；radio/checkbox 类型字段不渲染，
 * 新版增量支持不在公开页展开）；select 特例：字段为「课程/意向课程」时选项取 courses 表课程名，
 * 否则取字段 options JSON；必填星号；空态页内卡「预约功能暂未开放」。
 * 页面壳：公开页无底栏导航（旧 pageType=public / showFooterNav=false）。
 *
 * @var array $fields @var array $formData @var array $errors @var array $courses
 */
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_layout.php';

portal_layout_header('预约试听');
?>
<style>
.bks-wrap{max-width:640px;margin:0 auto;padding:16px 12px 32px}
.bks-card{background:var(--xk-card-bg,#fff);border-radius:16px;padding:22px 18px;margin-top:12px;border:1px solid var(--xk-border,#e5e7eb);box-shadow:0 1px 4px rgba(0,0,0,.04)}
.bks-card-head{text-align:center;border-bottom:1px solid #eee;padding-bottom:16px;margin-bottom:16px}
.bks-card-head i{font-size:32px;color:var(--xk-primary-hover,#4e73df);margin-bottom:10px;display:block}
.bks-card-title{font-size:18px;font-weight:600;color:var(--xk-text,#333)}
.bks-group{margin-bottom:16px}
.bks-label{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:500;color:var(--xk-text,#555);margin-bottom:8px}
.bks-label .req{color:#e74a3b}
.bks-input,.bks-textarea,.bks-select{width:100%;box-sizing:border-box;border:1px solid #e4e8f0;border-radius:10px;padding:0 14px;font-size:14px;color:var(--xk-text,#333);background:#fafbfc;outline:none;font-family:inherit;height:44px}
.bks-textarea{min-height:88px;padding:12px 14px;line-height:1.8;height:auto;resize:vertical}
.bks-input:focus,.bks-textarea:focus,.bks-select:focus{border-color:var(--xk-primary);background:#fff;box-shadow:0 0 0 3px rgba(78,115,223,.1)}
.bks-submit{width:100%;justify-content:center;padding:12px 0;font-size:15px}
.bks-empty{padding:36px 0;text-align:center;color:var(--xk-muted,#94a3b8);font-size:14px}
.bks-empty i{display:block;font-size:34px;margin-bottom:10px;color:#c7d2fe}
</style>

<div class="bks-wrap">
  <?php if ($errors !== []): ?>
  <div class="xk-flash error" style="margin-top:12px"><?php foreach ($errors as $err): ?><div><i class="fa-solid fa-circle-exclamation"></i> <?= e($err) ?></div><?php endforeach; ?></div>
  <?php endif; ?>

  <?php if ($fields !== []): ?>
  <div class="bks-card">
    <div class="bks-card-head">
      <i class="fa-solid fa-graduation-cap"></i>
      <div class="bks-card-title">填写预约信息</div>
    </div>
    <form method="post" action="<?= e(TenantResolver::url('/booking/submit')) ?>">
      <?= Csrf::field() ?>
      <?php if (!empty($campus)): ?>
      <input type="hidden" name="campus" value="<?= (int)$campus ?>">
      <?php endif; ?>
      <?php foreach ($fields as $f): ?>
      <?php
      // 旧版渲染 text/number/textarea/select/date 四类控件（booking_submit.php:71-119）；
      // 2026-12-17 增量：补 radio/checkbox 渲染（提交端 is_array 早已支持，仅缺控件）
      if (!in_array((string)$f['field_type'], ['text', 'number', 'textarea', 'select', 'date', 'radio', 'checkbox'], true)) {
          continue;
      }
      $val = (string)($formData[$f['field_name']] ?? '');
      $icon = match ((string)$f['field_type']) {
          'text' => 'fa-font',
          'number' => 'fa-hashtag',
          'date' => 'fa-calendar',
          'select' => 'fa-list',
          'radio' => 'fa-dot-circle',
          'checkbox' => 'fa-square-check',
          default => 'fa-pen',
      };
      // 选项来源（与 select 一致）：课程特例字段取 courses 表，其余取字段 options JSON
      $isCourseField = (string)$f['field_name'] === 'course'
          || mb_strpos((string)$f['field_label'], '意向课程') !== false
          || mb_strpos((string)$f['field_label'], '课程') !== false;
      $options = $isCourseField && $courses !== []
          ? $courses
          : (function () use ($f): array {
              $decoded = json_decode((string)($f['options'] ?? ''), true);
              return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
          })();
      // checkbox 回显：历史值按「，」拆分（提交端 implode('，') 存储）
      $valArr = $val === '' ? [] : array_map('trim', explode('，', $val));
      ?>
      <div class="bks-group">
        <label class="bks-label" for="field_<?= e((string)$f['field_name']) ?>">
          <i class="fa-solid <?= e($icon) ?>"></i>
          <?= e((string)$f['field_label']) ?>
          <?php if ((int)$f['is_required'] === 1): ?><span class="req">*</span><?php endif; ?>
        </label>
        <?php if ((string)$f['field_type'] === 'text' || (string)$f['field_type'] === 'number'): ?>
        <input type="<?= e((string)$f['field_type']) ?>" class="bks-input" id="field_<?= e((string)$f['field_name']) ?>"
               name="<?= e((string)$f['field_name']) ?>" value="<?= e($val) ?>"
               placeholder="请输入<?= e((string)$f['field_label']) ?>"
               <?= (int)$f['is_required'] === 1 ? 'required' : '' ?>>
        <?php elseif ((string)$f['field_type'] === 'textarea'): ?>
        <textarea class="bks-textarea" id="field_<?= e((string)$f['field_name']) ?>"
                  name="<?= e((string)$f['field_name']) ?>" rows="3"
                  placeholder="请输入<?= e((string)$f['field_label']) ?>"
                  <?= (int)$f['is_required'] === 1 ? 'required' : '' ?>><?= e($val) ?></textarea>
        <?php elseif ((string)$f['field_type'] === 'select'): ?>
        <select class="bks-select" id="field_<?= e((string)$f['field_name']) ?>"
                name="<?= e((string)$f['field_name']) ?>" <?= (int)$f['is_required'] === 1 ? 'required' : '' ?>>
          <option value="">请选择</option>
          <?php foreach ($options as $opt): ?>
          <option value="<?= e((string)$opt) ?>" <?= $val === (string)$opt ? 'selected' : '' ?>><?= e((string)$opt) ?></option>
          <?php endforeach; ?>
        </select>
        <?php elseif ((string)$f['field_type'] === 'radio' || (string)$f['field_type'] === 'checkbox'): ?>
        <div style="display:flex;flex-direction:column;gap:8px;padding-top:2px">
          <?php foreach ($options as $opt): ?>
          <label style="display:flex;align-items:center;gap:8px;font-size:14px;color:var(--xk-text,#555);font-weight:400">
            <input type="<?= e((string)$f['field_type']) ?>"
                   name="<?= e((string)$f['field_name']) ?><?= (string)$f['field_type'] === 'checkbox' ? '[]' : '' ?>"
                   value="<?= e((string)$opt) ?>"
                   <?= (string)$f['field_type'] === 'radio' && $val === (string)$opt ? 'checked' : '' ?>
                   <?= (string)$f['field_type'] === 'checkbox' && in_array((string)$opt, $valArr, true) ? 'checked' : '' ?>
                   <?= (int)$f['is_required'] === 1 ? 'required' : '' ?>>
            <span><?= e((string)$opt) ?></span>
          </label>
          <?php endforeach; ?>
          <?php if ($options === []): ?><span style="font-size:12px;color:var(--xk-muted,#999)">暂无可选项</span><?php endif; ?>
        </div>
        <?php elseif ((string)$f['field_type'] === 'date'): ?>
        <input type="date" class="bks-input" id="field_<?= e((string)$f['field_name']) ?>"
               name="<?= e((string)$f['field_name']) ?>" <?= (int)$f['is_required'] === 1 ? 'required' : '' ?>>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
      <button type="submit" class="xk-btn xk-btn-primary bks-submit"><i class="fa-solid fa-paper-plane"></i> 提交预约</button>
    </form>
  </div>
  <?php else: ?>
  <div class="bks-card">
    <div class="bks-empty"><i class="fa-solid fa-calendar-times"></i>预约功能暂未开放</div>
  </div>
  <?php endif; ?>
</div>
</main></body></html>
