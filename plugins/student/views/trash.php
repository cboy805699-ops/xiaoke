<?php
/** @var array $rows @var int $total @var int $page @var int $pages @var string $search @var ?array $flash */
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;

require __DIR__ . '/_layout.php';
student_admin_header('学员回收站', TenantResolver::url('student'));
student_admin_flash($flash);
?>
<div class="panel">
  <form method="get" action="<?= e(TenantResolver::url('student/trash')) ?>" style="display:flex;gap:8px;flex-wrap:wrap">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="姓名 / 手机号 / 用户名">
    <button type="submit">搜索</button>
  </form>
</div>
<?php if ($total > 0): ?>
<div class="panel" style="display:flex;justify-content:space-between;align-items:center">
  <span>回收站共 <strong class="num"><?= e($total) ?></strong> 人</span>
  <form method="post" action="<?= e(TenantResolver::url('student/trash/empty')) ?>" onsubmit="return confirm('清空回收站将彻底删除全部学员及其关联数据，无法恢复！确定继续？')">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
    <button type="submit" class="danger">清空回收站</button>
  </form>
</div>
<?php endif; ?>
<div class="panel" style="padding:0;overflow:hidden">
  <?php if ($rows === []): ?>
    <div class="muted" style="padding:32px;text-align:center">回收站暂无学员</div>
  <?php else: ?>
  <table>
    <thead><tr><th>姓名</th><th>用户名</th><th>手机号</th><th>总课时</th><th>已上</th><th>剩余</th><th>删除时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr>
        <td><?= e($row['real_name']) ?></td>
        <td><?= e($row['username']) ?></td>
        <td><?= e($row['phone'] ?: '未绑定') ?></td>
        <td class="num"><?= e(CourseStudentService::hours($row['stats']['purchased'])) ?></td>
        <td class="num"><?= e(CourseStudentService::hours($row['stats']['deducted'])) ?></td>
        <td class="num" style="color:#059669"><?= e(CourseStudentService::hours($row['stats']['remaining'])) ?></td>
        <td class="num"><?= e(substr((string)$row['deleted_at'], 0, 10)) ?></td>
        <td>
          <form method="post" action="<?= e(TenantResolver::url('student/restore/' . $row['id'])) ?>" style="display:inline" onsubmit="return confirm('确定恢复该学员？')">
            <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
            <button type="submit" style="padding:2px 8px;font-size:12px">恢复</button>
          </form>
          <form method="post" action="<?= e(TenantResolver::url('student/destroy/' . $row['id'])) ?>" style="display:inline" onsubmit="return confirm('彻底删除后无法恢复，确定删除吗？')">
            <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
            <button type="submit" class="danger" style="padding:2px 8px;font-size:12px">彻底删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php if ($pages > 1): ?>
<div class="panel pager">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <?php if ($i === $page): ?><strong class="num"><?= $i ?></strong>
    <?php else: ?><a class="num" href="<?= e(TenantResolver::url('student/trash', ['search' => $search, 'page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?>
</div>
<?php endif; ?>
<?php student_admin_footer(); ?>
