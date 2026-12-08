<?php
/**
 * 提交作业（学员简版 · R2-E0 接入设计系统：xk-page-head/xk-card/xk-form-row/xk-flash）。
 * 功能零改动：字段（课程/文字说明/图片路径/视频路径）、action、错误文案、「提交/返回」全保留。
 *
 * @var array $courses @var array $errors
 */
use App\Tenant\TenantResolver;

$errors = $errors ?? [];

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('提交作业', '学员', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-upload" style="color:var(--xk-primary)"></i>今日作业提交</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-sm" href="<?= e(TenantResolver::url('homework/mine')) ?>"><i class="fa-solid fa-arrow-left"></i>返回</a>
  </div>
</div>

<div class="xk-card" style="max-width:620px">
<?php if ($errors !== []): ?>
  <div class="xk-flash error"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div>
<?php endif; ?>
  <form method="post" action="<?= e(TenantResolver::url('homework/submit')) ?>">
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="course_id" style="min-width:0;display:block;margin-bottom:6px">课程</label>
      <select class="xk-select" id="course_id" name="course_id" required style="width:100%">
        <option value="0">请选择</option>
<?php foreach ($courses as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="content" style="min-width:0;display:block;margin-bottom:6px">文字说明</label>
      <textarea class="xk-input" id="content" name="content" rows="5"></textarea>
    </div>
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="images" style="min-width:0;display:block;margin-bottom:6px">图片路径（选填，多个用逗号分隔）</label>
      <input class="xk-input" id="images" name="images" style="width:100%">
    </div>
    <div class="xk-form-row" style="display:block;margin-bottom:20px">
      <label class="xk-form-label" for="videos" style="min-width:0;display:block;margin-bottom:6px">视频路径（选填，多个用逗号分隔）</label>
      <input class="xk-input" id="videos" name="videos" style="width:100%">
    </div>
    <button type="submit" class="xk-btn xk-btn-primary">提交</button>
    <a href="<?= e(TenantResolver::url('homework/mine')) ?>" style="margin-left:12px">返回</a>
  </form>
</div>

<?php admin_layout_student_footer_nav(); echo '</div></body></html>';
