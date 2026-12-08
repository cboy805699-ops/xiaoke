<?php
/**
 * 编辑打卡记录（学员简版 · R2-E0 接入设计系统：xk-page-head/xk-card/xk-form-row/xk-flash）。
 * 功能零改动：字段（打卡内容 / 图片 1-3）、action、CSRF、错误合并文案（「；」）、
 * 「保存/返回」、图片 placeholder 全保留。
 *
 * @var array $record @var array $errors
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('编辑打卡', '学员', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-pen-to-square" style="color:var(--xk-primary)"></i>编辑打卡（<?= e($record['checkin_date'] ?? '') ?>）</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-sm" href="<?= e(TenantResolver::url('checkin/mine')) ?>"><i class="fa-solid fa-arrow-left"></i>返回</a>
  </div>
</div>

<div class="xk-card" style="max-width:720px">
<?php if ($errors !== []): ?>
  <div class="xk-flash error"><?= e(implode('；', $errors)) ?></div>
<?php endif; ?>
  <form method="post" action="<?= e(TenantResolver::url('checkin/record-edit/' . $record['id'])) ?>">
    <?= \App\Core\Csrf::field() ?>
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="content" style="min-width:0;display:block;margin-bottom:6px">打卡内容</label>
      <textarea class="xk-input" id="content" name="content" rows="4" required><?= e($record['content'] ?? '') ?></textarea>
    </div>
<?php for ($i = 1; $i <= 3; $i++): $col = $i === 1 ? 'image_path' : 'image_path' . $i; ?>
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="<?= $col ?>" style="min-width:0;display:block;margin-bottom:6px">图片 <?= $i ?><?= $i === 1 ? '（必填）' : '' ?></label>
      <input class="xk-input" type="text" id="<?= $col ?>" name="<?= $col ?>" value="<?= e($record[$col] ?? '') ?>" placeholder="图片 URL（可用系统上传端点）" style="width:100%">
    </div>
<?php endfor; ?>
    <div style="margin-top:20px">
      <button type="submit" class="xk-btn xk-btn-primary">保存</button>
      <a href="<?= e(TenantResolver::url('checkin/mine')) ?>" style="margin-left:12px">返回</a>
    </div>
  </form>
</div>

<?php admin_layout_student_footer_nav(); echo '</div></body></html>';
