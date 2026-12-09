<?php
/** @var array $student @var array $stats @var array $courses @var array $times @var array $records @var array $cancelledGifts @var bool $isAdmin @var ?array $flash @var string $backUrl */
use App\Tenant\TenantResolver;
use Plugin\student\StudentHourService;

require __DIR__ . '/_layout.php';
$timeMap = [];
foreach ($times as $t) {
    $timeMap[(int)$t['id']] = $t;
}
student_admin_header('学员详情', $backUrl);
student_admin_flash($flash);
$days = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];
?>
<div class="panel">
  <strong style="font-size:16px"><?= e($student['real_name'] ?: $student['username']) ?></strong>
  <span class="muted">（ID <?= e($student['id']) ?> · <?= e($student['phone'] ?: '未绑定手机') ?>）</span>
  <span style="float:right">
    <a href="<?= e(TenantResolver::url('student/send-reminder', ['id' => $student['id']])) ?>">发送提醒</a> ·
    <a href="<?= e(TenantResolver::url('student/edit/' . $student['id'])) ?>">编辑资料</a>
    <?php if ($isAdmin): ?>
      · <a href="<?= e(TenantResolver::url('student/select-course', ['student_id' => $student['id']])) ?>">选择课程</a>
    <?php endif; ?>
    · <a href="<?= e(TenantResolver::url('course/record-add', ['student_id' => $student['id']])) ?>">销课录入</a> ·
    <a href="<?= e(TenantResolver::url('course/records', ['student_id' => $student['id']])) ?>">课时记录</a>
  </span>
</div>
<div class="panel" style="display:flex;gap:28px;flex-wrap:wrap">
  <div><div class="muted">剩余课时</div><strong class="num" style="font-size:20px;color:#059669"><?= e($stats['total']) ?></strong></div>
  <div><div class="muted">主课剩余</div><strong class="num" style="font-size:20px"><?= e($stats['main']) ?></strong></div>
  <div><div class="muted">赠课剩余</div><strong class="num" style="font-size:20px;color:#d97706"><?= e($stats['gift']) ?></strong></div>
  <div><div class="muted">已上课时</div><strong class="num" style="font-size:20px"><?= e($stats['used']) ?></strong></div>
</div>
<div class="panel" style="padding:0;overflow:hidden">
  <table>
    <thead><tr><th>课程</th><th>授课老师</th><th>上课时间</th><th>有效期</th><th>操作</th></tr></thead>
    <tbody>
    <?php if ($courses === []): ?>
      <tr><td colspan="5" class="muted" style="text-align:center;padding:24px">暂无已购课程</td></tr>
    <?php endif; ?>
    <?php foreach ($courses as $c): ?>
      <?php
      $labels = [];
      $ids = json_decode((string)($c['class_time'] ?? ''), true);
      if (is_array($ids)) {
          foreach ($ids as $tid2) {
              if (isset($timeMap[(int)$tid2])) {
                  $t = $timeMap[(int)$tid2];
                  $labels[] = ($days[(int)$t['day_of_week']] ?? '') . ' ' . substr((string)$t['start_time'], 0, 5);
              }
          }
      }
      $valid = '永久有效';
      if (!empty($c['valid_until'])) {
          $valid = e(substr((string)$c['valid_from'], 0, 10)) . ' ~ ' . e(substr((string)$c['valid_until'], 0, 10));
          if ((string)$c['valid_until'] < date('Y-m-d')) {
              $valid .= '（已过期）';
          }
      }
      ?>
      <tr>
        <td><?= e($c['course_name'] ?: '#' . $c['course_id']) ?></td>
        <td><?= e($c['teacher_name'] ?: '未分配') ?></td>
        <td><?= e(implode('、', $labels) ?: '未设置') ?></td>
        <td><?= $valid ?></td>
        <td>
          <a href="<?= e(TenantResolver::url('student/edit-schedule', ['student_id' => $student['id']])) ?>">调课</a> ·
          <a href="<?= e(TenantResolver::url('student/course-time', ['student_id' => $student['id'], 'course_id' => $c['course_id']])) ?>">按课设置</a>
          <?php if ($isAdmin): ?> ·
            <a href="<?= e(TenantResolver::url('student/set-validity', ['student_id' => $student['id'], 'course_id' => $c['course_id']])) ?>">有效期</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php if ($isAdmin): ?>
<div class="panel"><strong>课时流水</strong><span class="muted">（管理员可取消赠课 / 撤销充值）</span></div>
<?php else: ?>
<div class="panel"><strong>课时流水</strong></div>
<?php endif; ?>
<div class="panel" style="padding:0;overflow:hidden">
  <table>
    <thead><tr><th>时间</th><th>类型</th><th>课程</th><th>课时</th><th>金额</th><th>备注</th><?php if ($isAdmin): ?><th>操作</th><?php endif; ?></tr></thead>
    <tbody>
    <?php if ($records === []): ?>
      <tr><td colspan="7" class="muted" style="text-align:center;padding:24px">暂无课时记录</td></tr>
    <?php endif; ?>
    <?php foreach ($records as $r): ?>
      <?php
      $type = (int)$r['record_type'];
      $typeLabel = $type === StudentHourService::RECORD_TYPE_RECHARGE ? '充值/赠课' : ($type === StudentHourService::RECORD_TYPE_DEDUCT ? '消耗' : '退费');
      $color = $type === StudentHourService::RECORD_TYPE_RECHARGE ? '#059669' : ($type === StudentHourService::RECORD_TYPE_DEDUCT ? '#dc2626' : '#d97706');
      $remark = (string)($r['remark'] ?? '');
      $isGift = StudentHourService::isGiftRecord($r);
      ?>
      <tr>
        <td class="num"><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
        <td style="color:<?= $color ?>"><?= e($typeLabel) ?></td>
        <td><?= e($r['course_name'] ?: ($r['course_id'] > 0 ? '#' . $r['course_id'] : '—')) ?></td>
        <td class="num"><?= e($r['hours']) ?></td>
        <td class="num"><?= $r['amount'] > 0 ? '¥' . e(number_format((float)$r['amount'], 2)) : '—' ?></td>
        <td class="muted" style="max-width:280px;word-break:break-all"><?= e($remark ?: '—') ?></td>
        <?php if ($isAdmin): ?>
        <td>
          <?php if ($isGift && empty($cancelledGifts[(int)$r['id']])): ?>
            <form method="post" action="<?= e(TenantResolver::url('student/detail/' . $student['id'])) ?>" style="display:inline" onsubmit="return confirm('确定取消该笔赠课并扣回课时？')">
              <?= $csrfField ?? '' ?>
              <input type="hidden" name="form_action" value="cancel_gift">
              <input type="hidden" name="gift_id" value="<?= e($r['id']) ?>">
              <button type="submit" class="gray" style="padding:2px 8px;font-size:12px">取消赠课</button>
            </form>
          <?php elseif ($isGift): ?>
            <span class="muted" style="font-size:12px">已取消</span>
          <?php elseif ($type === StudentHourService::RECORD_TYPE_RECHARGE && (float)$r['hours'] > 0 && !StudentHourService::isGiftLikeRemark($remark)): ?>
            <form method="post" action="<?= e(TenantResolver::url('student/detail/' . $student['id'])) ?>" style="display:inline" onsubmit="return confirm('确定撤销该笔充值并扣回课时？')">
              <?= $csrfField ?? '' ?>
              <input type="hidden" name="form_action" value="revoke_recharge">
              <input type="hidden" name="record_id" value="<?= e($r['id']) ?>">
              <button type="submit" class="danger" style="padding:2px 8px;font-size:12px">撤销充值</button>
            </form>
          <?php endif; ?>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php student_admin_footer(); ?>
