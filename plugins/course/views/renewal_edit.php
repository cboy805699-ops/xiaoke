<?php
/** 续费包编辑/新增（迁移自旧 pages/renewal_package_edit.php，P11c） */
/** @var array|null $pkg */
/** @var array $courses */
/** @var string $error */
/** @var string $actionUrl */
/** @var string $listUrl */
use App\Core\Csrf;

require_once __DIR__ . '/../../student/views/_layout.php';

student_admin_header($pkg ? '编辑续费包' : '添加续费包', $listUrl);
student_admin_flash(\Plugin\course\CourseStudentService::flashGet());
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/pages/renewal_package_edit.css
   + 旧页 .form-group/.form-row 结构样式 token 化等价实现（页内 scoped）。 */
?>
<style>
/* 旧 css/pages/renewal_package_edit.css 等价实现（.required 原值） */
.panel form .required { color: #e74a3b; }
.panel form label { display: block; font-size: 13px; color: var(--xk-text-2); margin-bottom: 6px; font-weight: 500; }
.panel form input[type="text"], .panel form input[type="number"], .panel form select { width: 100%; height: 40px; border: 1px solid var(--xk-border); border-radius: 8px; padding: 0 12px; font-size: 14px; background: var(--xk-surface); color: var(--xk-text); box-sizing: border-box; }
.panel form p { margin: 0 0 14px; }
.panel form .rp-form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
</style>
<?php if ($error): ?>
<div class="flash error"><?= e($error) ?></div>
<?php endif; ?>

<div class="panel">
  <strong><i class="fa-solid fa-box-open"></i> 续费包信息</strong>
  <form method="POST" action="<?= e($actionUrl) ?>" style="margin-top:10px">
    <?= Csrf::field() ?>
    <p><label>续费包名称 <span class="required">*</span>
      <input type="text" name="name" value="<?= e($_POST['name'] ?? ($pkg['name'] ?? '')) ?>" required placeholder="如：语文续费包10节">
    </label></p>
    <p><label>关联课程 <span class="required">*</span>
      <select name="course_id" required>
        <option value="">请选择课程</option>
        <?php foreach ($courses as $course): ?>
        <option value="<?= (int)$course['id'] ?>" <?= (int)($pkg['course_id'] ?? 0) === (int)$course['id'] ? 'selected' : '' ?>><?= e($course['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label></p>
    <p class="rp-form-row">
      <label>课时数 <span class="required">*</span> <input type="number" name="lessons" min="1" value="<?= e($_POST['lessons'] ?? ($pkg['lessons'] ?? '')) ?>" required></label>
      <label>价格（元）<span class="required">*</span> <input type="number" name="price" step="1" min="1" value="<?= e((string)(int)round((float)($_POST['price'] ?? $pkg['price'] ?? 0))) ?>" required></label>
    </p>
    <p><label>状态
      <select name="status">
        <option value="1" <?= (int)($pkg['status'] ?? 1) === 1 ? 'selected' : '' ?>>启用</option>
        <option value="0" <?= (int)($pkg['status'] ?? 1) === 0 ? 'selected' : '' ?>>禁用</option>
      </select>
    </label></p>
    <button type="submit"><i class="fa-solid fa-check-circle"></i> 保存</button>
  </form>
</div>

<?php student_admin_footer(); ?>
