<?php
/** @var array $guests @var array $students @var string $keyword @var int $bindGuestId @var string $error @var ?array $flash @var string $csrfField */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('微信访客');
student_admin_flash($flash);
if ($error !== '') {
    echo '<div class="flash error">' . e($error) . '</div>';
}
?>
<div class="panel muted" style="font-size:13px">
  此处为微信快捷登录、尚未绑定正式档案的访客。可：绑定到已有学生、转为正式学生后充值开课，或删除。
  新学员也可在学生端自行「购买课程」申请。
</div>
<form class="panel" method="get" action="<?= e(TenantResolver::url('student/wx-guests')) ?>" style="display:flex;gap:8px">
  <input type="text" name="q" value="<?= e($keyword) ?>" placeholder="搜索姓名/手机号">
  <button type="submit">搜索</button>
</form>
<?php if ($guests === []): ?>
<div class="panel muted" style="text-align:center;padding:32px">暂无微信访客</div>
<?php else: ?>
<?php foreach ($guests as $g): ?>
  <?php
  $gid = (int)$g['id'];
  $avatar = (string)($g['avatar'] ?? '');
  $oid = (string)($g['mp_openid'] ?? '');
  $oidMask = $oid !== '' ? (substr($oid, 0, 6) . '…' . substr($oid, -4)) : '—';
  ?>
  <div class="panel">
    <div style="display:flex;gap:12px;align-items:flex-start">
      <?php if ($avatar !== ''): ?><img src="<?= e($avatar) ?>" alt="" style="width:44px;height:44px;border-radius:50%"><?php else: ?><div style="width:44px;height:44px;border-radius:50%;background:#e5e7eb"></div><?php endif; ?>
      <div style="flex:1">
        <strong><?= e((string)($g['real_name'] ?: '微信用户')) ?></strong>
        <div class="muted" style="font-size:13px;margin-top:4px">
          账号 <?= e((string)$g['username']) ?><?= !empty($g['phone']) ? ' · ' . e((string)$g['phone']) : '' ?><br>
          微信 <?= e($oidMask) ?> · 进入时间 <span class="num"><?= e((string)($g['created_at'] ?? '')) ?></span>
        </div>
      </div>
      <div>
        <a href="<?= e(TenantResolver::url('student/wx-guests', array_filter(['bind' => $gid, 'q' => $keyword ?: null], static fn ($v) => $v !== null))) ?>">绑定到学生</a>
        <form method="post" action="<?= e(TenantResolver::url('student/wx-guests')) ?>" style="display:inline"
              onsubmit="return confirm('将该微信访客转为正式学生，并进入课时充值？')">
          <?= $csrfField ?>
          <input type="hidden" name="op" value="promote_recharge">
          <input type="hidden" name="guest_id" value="<?= $gid ?>">
          <button type="submit" style="background:#059669;border-color:#059669">充值开课</button>
        </form>
        <form method="post" action="<?= e(TenantResolver::url('student/wx-guests')) ?>" style="display:inline"
              onsubmit="return confirm('确定删除该微信访客？删除后其微信需重新登录才会再出现。')">
          <?= $csrfField ?>
          <input type="hidden" name="op" value="delete">
          <input type="hidden" name="guest_id" value="<?= $gid ?>">
          <button type="submit" class="danger">删除</button>
        </form>
      </div>
    </div>
    <?php if ($bindGuestId === $gid): ?>
    <div style="margin-top:12px;padding-top:12px;border-top:1px solid #eee">
      <form method="post" action="<?= e(TenantResolver::url('student/wx-guests')) ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <?= $csrfField ?>
        <input type="hidden" name="op" value="bind">
        <input type="hidden" name="guest_id" value="<?= $gid ?>">
        <strong style="font-size:13px">绑定到正式学生：</strong>
        <select name="target_student_id" required style="max-width:280px">
          <option value="">请选择学生</option>
          <?php foreach ($students as $s): ?>
            <option value="<?= (int)$s['id'] ?>"><?= e((string)$s['real_name']) ?>（<?= e((string)$s['username']) ?>）<?= !empty($s['phone']) ? ' · ' . e((string)$s['phone']) : '' ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit">确认绑定</button>
        <a href="<?= e(TenantResolver::url('student/wx-guests', $keyword !== '' ? ['q' => $keyword] : [])) ?>">取消</a>
      </form>
      <?php if ($students === []): ?><div class="muted" style="font-size:12px;margin-top:6px">暂无正式学生可选，请先在学生列表添加。</div><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<?php endif; ?>
<?php student_admin_footer(); ?>
