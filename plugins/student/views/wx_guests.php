<?php
/**
 * 微信访客（R3-3 视觉还原 · 旧 pages/student_wx_guests.php:89-186 + css/pages/student_wx_guests.css?v=1）。
 * 功能契约不变：绑定 ?bind={id} 面板 + POST student/wx-guests（op=bind/delete/promote_recharge，CSRF 保留）；
 * 转正成功后新控制器 302 至 course/recharge（StudentWxController:111，不再回落旧站）。
 *
 * @var array $guests @var array $students @var string $keyword @var int $bindGuestId @var string $error @var ?array $flash @var string $csrfField
 */
use App\Auth\Auth;
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('微信访客', '', '/assets/portal/css/pages/student_wx_guests.css?v=1');
student_admin_flash($flash);
$isAdmin = Auth::isAdmin();
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-brands fa-weixin"></i> 微信访客</div>
        <div class="page-title-actions">
            <a href="<?= e(TenantResolver::url('student/wx-bind')) ?>" class="page-title-btn">绑定审核</a>
            <a href="<?= e(TenantResolver::url('student')) ?>" class="page-title-btn">学生列表</a>
        </div>
    </div>
</div>

<p class="hint">此处为微信快捷登录、尚未绑定正式档案的访客。可：绑定到已有学生、转为正式学生后充值开课，或删除。新学员也可在学生端自行「购买课程」申请。</p>

<?php if ($error !== ''): ?>
<div class="error-msg"><?= e($error) ?></div>
<?php endif; ?>

<form method="GET" class="search-bar" action="<?= e(TenantResolver::url('student/wx-guests')) ?>">
    <input type="text" name="q" value="<?= e($keyword) ?>" placeholder="搜索姓名/手机号">
    <button type="submit">搜索</button>
</form>

<div class="form-card">
    <?php if ($guests === []): ?>
        <div class="empty-tip">暂无微信访客</div>
    <?php else: ?>
        <?php foreach ($guests as $g): ?>
            <?php
            $gid = (int)$g['id'];
            $avatar = (string)($g['avatar'] ?? '');
            $oid = (string)($g['mp_openid'] ?? '');
            $oidMask = $oid !== '' ? (substr($oid, 0, 6) . '…' . substr($oid, -4)) : '—';
            $qSuffix = $keyword !== '' ? '&q=' . rawurlencode($keyword) : '';
            ?>
            <div class="guest-item">
                <div class="guest-row">
                    <?php if ($avatar !== ''): ?>
                        <img class="guest-avatar" src="<?= e($avatar) ?>" alt="">
                    <?php else: ?>
                        <div class="guest-avatar"></div>
                    <?php endif; ?>
                    <div class="guest-meta">
                        <div class="guest-title"><?= e((string)($g['real_name'] ?: '微信用户')) ?></div>
                        <div class="guest-sub">
                            账号 <?= e((string)$g['username']) ?>
                            <?= !empty($g['phone']) ? ' · ' . e((string)$g['phone']) : '' ?><br>
                            微信 <?= e($oidMask) ?> · 进入时间 <?= e((string)($g['created_at'] ?? '')) ?>
                        </div>
                    </div>
                </div>
                <div class="guest-actions">
                    <?php if ($isAdmin): ?>
                    <a class="btn-bind" href="<?= e(TenantResolver::url('student/wx-guests', array_filter(['bind' => $gid, 'q' => $keyword ?: null], static fn ($v) => $v !== null))) ?>">绑定到学生</a>
                    <form method="POST" style="display:inline" onsubmit="return confirm('将该微信访客转为正式学生，并进入课时充值？');">
                        <?= $csrfField ?>
                        <input type="hidden" name="op" value="promote_recharge">
                        <input type="hidden" name="guest_id" value="<?= $gid ?>">
                        <button type="submit" class="btn-bind" style="background:#059669;">充值开课</button>
                    </form>
                    <form method="POST" style="display:inline" onsubmit="return confirm('确定删除该微信访客？删除后其微信需重新登录才会再出现。');">
                        <?= $csrfField ?>
                        <input type="hidden" name="op" value="delete">
                        <input type="hidden" name="guest_id" value="<?= $gid ?>">
                        <button type="submit" class="btn-del">删除</button>
                    </form>
                    <?php else: ?>
                    <span style="font-size:12px;color:#94a3b8;">仅校区管理可绑定/充值开课</span>
                    <?php endif; ?>
                </div>

                <?php if ($bindGuestId === $gid): ?>
                <div class="bind-panel">
                    <div style="font-weight:700;font-size:14px;">绑定到正式学生</div>
                    <form method="POST">
                        <?= $csrfField ?>
                        <input type="hidden" name="op" value="bind">
                        <input type="hidden" name="guest_id" value="<?= $gid ?>">
                        <select name="target_student_id" required>
                            <option value="">请选择学生</option>
                            <?php foreach ($students as $s): ?>
                            <option value="<?= (int)$s['id'] ?>">
                                <?= e((string)$s['real_name']) ?>
                                （<?= e((string)$s['username']) ?>）
                                <?= !empty($s['phone']) ? ' · ' . e((string)$s['phone']) : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn-bind">确认绑定</button>
                        <a href="<?= e(TenantResolver::url('student/wx-guests', $keyword !== '' ? ['q' => $keyword] : [])) ?>" class="btn-del" style="text-decoration:none;line-height:32px;">取消</a>
                    </form>
                    <?php if ($students === []): ?>
                    <div class="form-hint" style="margin-top:8px;color:#94a3b8;font-size:12px;">暂无正式学生可选，请先在学生列表添加。</div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php student_admin_footer(); ?>
