<?php
/**
 * 微信绑定审核（R3-3 视觉还原 · 旧 pages/student_wx_bind.php:59-140 + css/pages/student_wx_bind.css?v=1）。
 * 功能契约不变：POST student/wx-bind（op=approve/reject + request_id/target_student_id/admin_note，CSRF 保留）。
 * 差异备案：目标档案缺失时新版在「确认绑定」表单内联学生下拉（复用 $students），
 * 旧版该场景由后端按同名/同手机自动配对（行为增强，备案保留）。
 *
 * @var array $pending @var array $students @var int $wxGuestCount @var string $error @var ?array $flash @var string $csrfField
 */
use App\Auth\Auth;
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('微信绑定审核', '', '/assets/portal/css/pages/student_wx_bind.css?v=1');
student_admin_flash($flash);
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-brands fa-weixin"></i> 微信绑定审核
        </div>
        <div class="page-title-actions">
            <a href="<?= e(TenantResolver::url('student/wx-guests')) ?>" class="page-title-btn">微信访客</a>
            <a href="<?= e(TenantResolver::url('student')) ?>" class="page-title-btn">学生列表</a>
        </div>
    </div>
</div>

<p class="hint">学生微信登录填写姓名后，若发现同名/同手机已有档案，会提交绑定申请。确认后该微信下次登录将进入对应学生账号（课时、作业同步）。仅登录、尚未提交绑定申请的用户，请到「微信访客」中查看与处理。</p>

<?php if ($wxGuestCount > 0): ?>
<div class="wx-guest-banner" style="margin:0 15px 12px;padding:10px 12px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;font-size:13px;color:#1e40af;line-height:1.5;">
    另有 <strong><?= (int)$wxGuestCount ?></strong> 名微信访客（未绑定正式档案、也未提交绑定申请），请在
    <a href="<?= e(TenantResolver::url('student/wx-guests')) ?>" style="color:#2563eb;font-weight:600;text-decoration:underline;">微信访客</a>
    中查看、绑定或删除。
</div>
<?php endif; ?>

<?php if ($error !== ''): ?>
<div class="error-msg"><?= e($error) ?></div>
<?php endif; ?>

<div class="form-card">
    <?php if ($pending === []): ?>
        <div class="empty-tip">暂无待审核的绑定申请<?= $wxGuestCount > 0 ? '（未绑定访客请点上方「微信访客」）' : '' ?></div>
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
            $tid = (int)($row['target_student_id'] ?? 0);
            ?>
            <div class="bind-item">
                <div class="bind-row">
                    <?php if ($avatar !== ''): ?>
                        <img class="bind-avatar" src="<?= e($avatar) ?>" alt="">
                    <?php else: ?>
                        <div class="bind-avatar"></div>
                    <?php endif; ?>
                    <div class="bind-meta">
                        <div class="bind-title"><?= e($wxName) ?> 申请绑定</div>
                        <div class="bind-sub">
                            微信侧：<?= e($wxName) ?><?= $wxPhone !== '' ? ' · ' . e($wxPhone) : '' ?><br>
                            目标档案：<?= $targetName !== '' ? e($targetName) : '—' ?>
                            <?= $targetUser !== '' ? '（学号/账号 ' . e($targetUser) . '）' : '' ?>
                            <?= $targetPhone !== '' ? ' · ' . e($targetPhone) : '' ?><br>
                            申请时间：<?= e((string)($row['created_at'] ?? '')) ?>
                        </div>
                    </div>
                </div>
                <div class="bind-actions">
                    <form method="POST" style="display:inline" onsubmit="return confirm('确认将该微信绑定到此学生档案？绑定后微信登录将进入该学生。');">
                        <?= $csrfField ?>
                        <input type="hidden" name="op" value="approve">
                        <input type="hidden" name="request_id" value="<?= $rid ?>">
                        <?php if ($tid > 0): ?>
                        <input type="hidden" name="target_student_id" value="<?= $tid ?>">
                        <?php elseif ($students !== []): ?>
                        <select name="target_student_id" required class="bind-select">
                            <option value="">选择学生</option>
                            <?php foreach ($students as $s): ?>
                            <option value="<?= (int)$s['id'] ?>"><?= e((string)$s['real_name']) ?>（<?= e((string)$s['username']) ?>）</option>
                            <?php endforeach; ?>
                        </select>
                        <?php endif; ?>
                        <button type="submit" class="btn-approve">确认绑定</button>
                    </form>
                    <form method="POST" style="display:inline" onsubmit="return confirm('确定拒绝该申请？');">
                        <?= $csrfField ?>
                        <input type="hidden" name="op" value="reject">
                        <input type="hidden" name="request_id" value="<?= $rid ?>">
                        <input type="hidden" name="admin_note" value="教务已拒绝">
                        <button type="submit" class="btn-reject">拒绝</button>
                    </form>
                    <?php if ($tid > 0): ?>
                        <a class="page-title-btn" href="<?= e(TenantResolver::url('student/edit/' . $tid)) ?>">查看学生</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php student_admin_footer(); ?>
