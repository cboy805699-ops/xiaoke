<?php
/** @var array $pending @var array $students @var int $wxGuestCount @var string $error @var ?array $flash @var string $csrfField */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('微信绑定审核');
student_admin_flash($flash);
if ($error !== '') {
    echo '<div class="flash error">' . e($error) . '</div>';
}
?>
<div class="panel muted" style="font-size:13px">
  学生微信登录填写姓名后，若发现同名/同手机已有档案，会提交绑定申请。确认后该微信下次登录将进入对应学生账号（课时、作业同步）。
  仅登录、尚未提交绑定申请的用户，请到 <a href="<?= e(TenantResolver::url('student/wx-guests')) ?>">微信访客</a> 中查看与处理。
</div>
<?php if ($wxGuestCount > 0): ?>
<div class="panel" style="background:#eff6ff;border-color:#bfdbfe;color:#1e40af;font-size:13px">
  另有 <strong class="num"><?= (int)$wxGuestCount ?></strong> 名微信访客（未绑定正式档案、也未提交绑定申请），请在
  <a href="<?= e(TenantResolver::url('student/wx-guests')) ?>"><strong>微信访客</strong></a> 中查看、绑定或删除。
</div>
<?php endif; ?>
<?php if ($pending === []): ?>
<div class="panel muted" style="text-align:center;padding:32px">暂无待审核的绑定申请<?= $wxGuestCount > 0 ? '（未绑定访客请到「微信访客」）' : '' ?></div>
<?php else: ?>
<?php foreach ($pending as $row): ?>
  <?php
  $avatar = (string)($row['avatar'] ?: ($row['wx_avatar'] ?? ''));
  $wxName = (string)($row['real_name'] ?: ($row['wx_name'] ?? '微信用户'));
  $wxPhone = (string)($row['phone'] ?: ($row['wx_phone'] ?? ''));
  $targetName = (string)($row['target_name'] ?? '');
  $targetUser = (string)($row['target_username'] ?? '');
  $targetPhone = (string)($row['target_phone'] ?? '');
  $rid = (int)$row['id'];
  $targetId = (int)($row['target_student_id'] ?? 0);
  ?>
  <div class="panel">
    <div style="display:flex;gap:12px;align-items:flex-start">
      <?php if ($avatar !== ''): ?><img src="<?= e($avatar) ?>" alt="" style="width:44px;height:44px;border-radius:50%"><?php else: ?><div style="width:44px;height:44px;border-radius:50%;background:#e5e7eb"></div><?php endif; ?>
      <div style="flex:1">
        <strong><?= e($wxName) ?> 申请绑定</strong>
        <div class="muted" style="font-size:13px;margin-top:4px">
          微信侧：<?= e($wxName) ?><?= $wxPhone !== '' ? ' · ' . e($wxPhone) : '' ?><br>
          目标档案：<?= $targetName !== '' ? e($targetName) : '—' ?>
          <?= $targetUser !== '' ? '（账号 ' . e($targetUser) . '）' : '' ?>
          <?= $targetPhone !== '' ? ' · ' . e($targetPhone) : '' ?><br>
          申请时间：<span class="num"><?= e((string)($row['created_at'] ?? '')) ?></span>
        </div>
      </div>
      <div>
        <form method="post" action="<?= e(TenantResolver::url('student/wx-bind')) ?>" style="display:inline"
              onsubmit="return confirm('确认将该微信绑定到此学生档案？绑定后微信登录将进入该学生。')">
          <?= $csrfField ?>
          <input type="hidden" name="op" value="approve">
          <input type="hidden" name="request_id" value="<?= $rid ?>">
          <?php if ($targetId > 0): ?>
            <input type="hidden" name="target_student_id" value="<?= $targetId ?>">
          <?php elseif ($students !== []): ?>
            <select name="target_student_id" required style="max-width:180px">
              <option value="">选择学生</option>
              <?php foreach ($students as $s): ?>
                <option value="<?= (int)$s['id'] ?>"><?= e((string)$s['real_name']) ?>（<?= e((string)$s['username']) ?>）</option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
          <button type="submit">确认绑定</button>
        </form>
        <form method="post" action="<?= e(TenantResolver::url('student/wx-bind')) ?>" style="display:inline"
              onsubmit="return confirm('确定拒绝该申请？')">
          <?= $csrfField ?>
          <input type="hidden" name="op" value="reject">
          <input type="hidden" name="request_id" value="<?= $rid ?>">
          <input type="hidden" name="admin_note" value="教务已拒绝">
          <button type="submit" class="gray">拒绝</button>
        </form>
        <?php if ($targetId > 0): ?>
          <a href="<?= e(TenantResolver::url('student/edit/' . $targetId)) ?>" style="margin-left:8px">查看学生</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php endif; ?>
<?php student_admin_footer(); ?>
