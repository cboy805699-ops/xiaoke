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
?>
<?php if ($error): ?>
<div class="flash error"><?= e($error) ?></div>
<?php endif; ?>

<div class="panel">
  <strong>续费包信息</strong>
  <form method="POST" action="<?= e($actionUrl) ?>" style="margin-top:10px">
    <?= Csrf::field() ?>
    <p><label>续费包名称 *
      <input type="text" name="name" value="<?= e($_POST['name'] ?? ($pkg['name'] ?? '')) ?>" required placeholder="如：语文续费包10节">
    </label></p>
    <p><label>关联课程 *
      <select name="course_id" required>
        <option value="">请选择课程</option>
        <?php foreach ($courses as $course): ?>
        <option value="<?= (int)$course['id'] ?>" <?= (int)($pkg['course_id'] ?? 0) === (int)$course['id'] ? 'selected' : '' ?>><?= e($course['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label></p>
    <p>
      <label>课时数 * <input type="number" name="lessons" min="1" value="<?= e($_POST['lessons'] ?? ($pkg['lessons'] ?? '')) ?>" required></label>
      <label>价格（元）* <input type="number" name="price" step="0.01" min="0.01" value="<?= e($_POST['price'] ?? ($pkg['price'] ?? '')) ?>" required></label>
    </p>
    <p><label>状态
      <select name="status">
        <option value="1" <?= (int)($pkg['status'] ?? 1) === 1 ? 'selected' : '' ?>>启用</option>
        <option value="0" <?= (int)($pkg['status'] ?? 1) === 0 ? 'selected' : '' ?>>禁用</option>
      </select>
    </label></p>
    <button type="submit">保存</button>
  </form>
</div>

<?php student_admin_footer(); ?>
