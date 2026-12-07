<?php
/**
 * 课程管理（旧 course_list.php 信息结构，UI 设计系统样板第二批）。
 * @var array $rows @var array $packages
 */
use App\Core\Csrf;
use App\Tenant\TenantResolver;
use Plugin\student\StudentHourService;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('课程管理', '教务', '', false);
admin_layout_flash(StudentHourService::flashGet());

$links = [
    ['course/records', '消课记录', 'fa-clock-rotate-left'],
    ['course/record-add', '消课录入', 'fa-plus-minus'],
    ['course/recharge', '学生充值', 'fa-wallet'],
    ['course/class-times', '上课时间', 'fa-calendar-days'],
    ['course/hour-backup', '课时备份', 'fa-file-arrow-down'],
];
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-book" style="color:var(--xk-primary)"></i>课程管理
    <span class="xk-tag xk-tag-muted">共 <?= e((string)count($rows)) ?> 门</span>
  </h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-sm" href="<?= e(TenantResolver::url('course/renewal/edit')) ?>"><i class="fa-solid fa-gift"></i> 新增续费包</a>
    <a class="xk-btn xk-btn-primary xk-btn-sm" href="<?= e(TenantResolver::url('course/create')) ?>"><i class="fa-solid fa-plus"></i> 新增课程</a>
  </div>
</div>

<div class="xk-card xk-card-flush">
  <div class="xk-card-head"><i class="fa-solid fa-bolt"></i>常用操作</div>
  <div class="xk-row" style="padding:12px 16px;margin:0">
    <?php foreach ($links as [$path, $label, $icon]): ?>
      <a class="xk-btn xk-btn-ghost xk-btn-sm" href="<?= e(TenantResolver::url($path)) ?>"><i class="fa-solid <?= e($icon) ?>"></i><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($packages !== []): ?>
<div class="xk-card xk-card-flush">
  <div class="xk-card-head"><i class="fa-solid fa-gift"></i>续费包 <span class="xk-tag xk-tag-muted"><?= e((string)count($packages)) ?></span></div>
  <table class="xk-table">
    <thead><tr><th>ID</th><th>名称</th><th>关联课程</th><th>课时</th><th>价格</th><th>状态</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($packages as $pkg): ?>
      <tr>
        <td class="xk-num">#<?= e((string)$pkg['id']) ?></td>
        <td><?= e((string)$pkg['name']) ?></td>
        <td><?= e((string)($pkg['course_name'] ?: ('#' . $pkg['course_id']))) ?></td>
        <td class="xk-num"><?= e((string)$pkg['lessons']) ?></td>
        <td class="xk-num">¥<?= e((string)$pkg['price']) ?></td>
        <td><span class="xk-tag <?= (int)$pkg['status'] === 1 ? 'xk-tag-success' : 'xk-tag-muted' ?>"><?= (int)$pkg['status'] === 1 ? '启用' : '禁用' ?></span></td>
        <td>
          <a class="xk-link-btn" href="<?= e(TenantResolver::url('course/renewal/edit/' . $pkg['id'])) ?>">编辑</a>
          <form method="post" action="<?= e(TenantResolver::url('course/renewal/delete/' . $pkg['id'])) ?>" style="display:inline" onsubmit="return confirm('确定删除该续费包？')">
            <?= Csrf::field() ?>
            <button type="submit" class="xk-btn xk-btn-danger xk-btn-sm">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="xk-card xk-card-flush">
  <div class="xk-card-head"><i class="fa-solid fa-book-open"></i>课程列表</div>
  <?php if ($rows === []): ?>
    <div class="xk-empty"><div class="xk-empty-icon">📚</div>暂无课程数据</div>
  <?php else: ?>
  <table class="xk-table">
    <thead><tr><th>ID</th><th>课程名称</th><th>类型</th><th>价格</th><th>课时</th><th>老师</th><th>学员数</th><th>状态</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr>
        <td class="xk-num">#<?= e((string)$row['id']) ?></td>
        <td><strong><?= e((string)$row['name']) ?></strong></td>
        <td><span class="xk-tag xk-tag-muted"><?= (int)$row['course_type'] === 2 ? '活动' : '常规' ?></span></td>
        <td class="xk-num">¥<?= e((string)((int)$row['course_type'] === 2 ? $row['package_price'] : $row['price'])) ?></td>
        <td class="xk-num"><?= e((string)$row['total_lessons']) ?></td>
        <td><?= e((string)($row['teacher_name'] ?: '—')) ?></td>
        <td class="xk-num"><?= e((string)$row['student_count']) ?></td>
        <td><span class="xk-tag <?= (int)$row['status'] === 1 ? 'xk-tag-success' : 'xk-tag-danger' ?>"><?= (int)$row['status'] === 1 ? '上架' : '下架' ?></span></td>
        <td>
          <a class="xk-link-btn is-main" href="<?= e(TenantResolver::url('course/edit/' . $row['id'])) ?>">编辑</a>
          <a class="xk-link-btn is-danger" href="<?= e(TenantResolver::url('course/delete/' . $row['id'])) ?>" onclick="return confirm('确定删除该课程？')">删除</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
