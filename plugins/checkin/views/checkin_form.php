<?php
/**
 * 打卡表单（学员简版 · R2-E0 接入设计系统：xk-page-head/xk-card/xk-form-row/xk-flash）。
 * 功能零改动：任务周期展示、字段（打卡日期 min/max / 打卡内容 / 图片路径）、
 * action、错误文案、「提交打卡/返回」全保留。
 *
 * @var array $task @var array $errors @var string $action
 */
use App\Tenant\TenantResolver;

$action = TenantResolver::url('checkin/checkin/' . $task['id']);

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('打卡', '学员', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-pen-to-square" style="color:var(--xk-primary)"></i>打卡：<?= e($task['title']) ?></h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-sm" href="<?= e(TenantResolver::url('checkin/mine')) ?>"><i class="fa-solid fa-arrow-left"></i>返回</a>
  </div>
</div>

<div class="xk-card" style="max-width:620px">
  <p class="xk-muted" style="margin:0 0 14px">任务周期：<?= e($task['start_date']) ?> ~ <?= e($task['end_date']) ?></p>
<?php if ($errors !== []): ?>
  <div class="xk-flash error"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div>
<?php endif; ?>
  <form method="post" action="<?= e($action) ?>">
    <?= \App\Core\Csrf::field() /*存量缺陷补齐：POST 路由挂 Csrf::middleware，原视图缺隐藏域会 403*/ ?>
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="checkin_date" style="min-width:0;display:block;margin-bottom:6px">打卡日期</label>
      <input class="xk-input" type="date" id="checkin_date" name="checkin_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($task['start_date']) ?>" max="<?= e($task['end_date']) ?>" required style="width:100%">
    </div>
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="content" style="min-width:0;display:block;margin-bottom:6px">打卡内容</label>
      <textarea class="xk-input" id="content" name="content" required></textarea>
    </div>
    <div class="xk-form-row" style="display:block;margin-bottom:20px">
      <label class="xk-form-label" for="image_path" style="min-width:0;display:block;margin-bottom:6px">图片路径（选填，多个用逗号分隔）</label>
      <input class="xk-input" id="image_path" name="image_path" style="width:100%">
    </div>
    <button type="submit" class="xk-btn xk-btn-primary">提交打卡</button>
    <a href="<?= e(TenantResolver::url('checkin/mine')) ?>" style="margin-left:12px">返回</a>
  </form>
</div>

<?php admin_layout_student_footer_nav(); echo '</div></body></html>';
