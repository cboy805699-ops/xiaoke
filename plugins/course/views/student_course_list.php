<?php
/** 课程列表 / 购买申请（迁移自旧 pages/course_list.php，P10b） */
require_once __DIR__ . '/../../portal/views/_layout.php';
use App\Core\Csrf;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService as S;

portal_layout_header($isStudent ? '购买课程' : '课程管理', 'page-list page-courses', '/assets/portal/css/pages/course_list.css?v=1');
$showApprovalModal = $flash && strpos((string)$flash['message'], '申请已提交') !== false;
$pageTitleText = $isStudent ? '购买课程' : '课程管理';
$courseCount = (int)$total;
$renewalCount = count($packages);
$makePageUrl = static function (int $target) use ($paginationUrl): string {
    return $paginationUrl . '&tab=course&page=' . $target;
};
?>

<?php if ($flash): ?>
<div class="alert alert-<?= e($flash['type']) ?>" style="display:none;"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="lp">
    <div class="lp-bar msg-bar">
        <div class="msg-bar-bg" aria-hidden="true"></div>
        <div class="msg-bar-inner">
            <div class="msg-bar-left">
                <h1 class="lp-title"><i class="fa-solid fa-book"></i><?= e($pageTitleText) ?></h1>
            </div>
            <div class="lp-tools">
                <?php if ($isAdmin): ?>
                <a class="lp-icon-btn is-primary" href="<?= e($addUrl) ?>" title="添加"><i class="fa-solid fa-plus"></i></a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <nav class="cl-tabs" aria-label="课程分类">
        <a class="cl-tab <?= $tab === 'course' ? 'is-on' : '' ?>" href="<?= e($paginationUrl) ?>&tab=course">
            <i class="fa-solid fa-book-open"></i>课程
            <span class="cl-tab-count"><?= $courseCount ?></span>
        </a>
        <a class="cl-tab <?= $tab === 'renewal' ? 'is-on' : '' ?>" href="<?= e($paginationUrl) ?>&tab=renewal">
            <i class="fa-solid fa-box"></i>续费包
            <span class="cl-tab-count"><?= $renewalCount ?></span>
        </a>
    </nav>

    <?php if ($isStudent): ?>
    <p class="cl-tip"><i class="fa-solid fa-circle-info"></i><span>线下缴费后由校区管理确认到账，课时才会增加。</span></p>
    <?php endif; ?>

    <div class="cl-stack">
    <?php if ($tab === 'course'): ?>
        <?php if ($courses === []): ?>
        <div class="cl-empty"><i class="fa-solid fa-book-open"></i><p>暂无课程</p></div>
        <?php else: ?>
        <?php foreach ($courses as $course):
            $isActivity = (int)($course['course_type'] ?? 1) === 2;
            $desc = trim((string)($course['description'] ?? ''));
            if ($isActivity) {
                $priceMain = S::money($course['package_price']);
                $priceUnit = '/' . (int)$course['total_lessons'] . '课时';
                $priceSub = '活动课包价';
            } else {
                $priceMain = S::money($course['price']);
                $priceUnit = '/课时';
                $priceSub = (int)$course['duration'] . ' 分钟/节';
            }
            $avatarText = mb_substr((string)$course['name'], 0, 1, 'UTF-8');
            $courseNameJs = json_encode((string)$course['name'], JSON_UNESCAPED_UNICODE);
        ?>
        <article class="cl-card <?= $isActivity ? 'is-activity' : '' ?>">
            <div class="cl-card-top">
                <div class="cl-avatar" aria-hidden="true"><?= e($avatarText) ?></div>
                <div class="cl-main">
                    <div class="cl-name-row">
                        <h3 class="cl-name"><?= e($course['name']) ?></h3>
                        <?php if ($isActivity): ?><span class="cl-badge">活动</span><?php endif; ?>
                    </div>
                    <div class="cl-meta">
                        <?php if (!empty($course['teacher_name'])): ?>
                        <span class="cl-chip"><i class="fa-solid fa-chalkboard-user"></i><strong><?= e($course['teacher_name']) ?></strong></span>
                        <?php endif; ?>
                        <?php if (!empty($course['campus_name'])): ?>
                        <span class="cl-chip"><i class="fa-solid fa-school"></i><?= e($course['campus_name']) ?></span>
                        <?php endif; ?>
                        <?php if (!$isActivity): ?>
                        <span class="cl-chip"><i class="fa-solid fa-clock"></i><?= (int)$course['duration'] ?> 分钟</span>
                        <?php else: ?>
                        <span class="cl-chip"><i class="fa-solid fa-layer-group"></i><?= (int)$course['total_lessons'] ?> 课时包</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($desc !== ''): ?><p class="cl-desc"><?= e($desc) ?></p><?php endif; ?>
                </div>
            </div>
            <div class="cl-foot">
                <div class="cl-price-box">
                    <div class="cl-price">¥<?= e($priceMain) ?><em><?= e($priceUnit) ?></em></div>
                    <div class="cl-price-sub"><?= e($priceSub) ?></div>
                </div>
                <div class="cl-actions">
                    <?php if ($isStudent): ?>
                    <button type="button" class="cl-btn" onclick='showBuyForm(<?= (int)$course['id'] ?>, <?= $courseNameJs ?>, <?= (float)$course['price'] ?>, <?= (int)$course['total_lessons'] ?>)'><i class="fa-solid fa-cart-shopping"></i>申请购买</button>
                    <?php elseif ($isTeacher || $isAdmin): ?>
                    <a class="cl-btn is-ghost" href="<?= e(TenantResolver::url('course/record-add', ['course_id' => (int)$course['id']])) ?>"><i class="fa-solid fa-check"></i>销课</a>
                    <?php endif; ?>
                    <?php if ($isAdmin): ?>
                    <a class="cl-icon-btn" href="<?= e(TenantResolver::url('course/edit/' . (int)$course['id'])) ?>" title="编辑"><i class="fa-solid fa-pen"></i></a>
                    <a class="cl-icon-btn is-danger" href="<?= e(TenantResolver::url('course/delete/' . (int)$course['id'], ['_csrf' => \App\Core\Csrf::token()])) ?>" title="删除" onclick="return confirm('确定要删除该课程吗？')"><i class="fa-solid fa-trash"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <div class="pagination-inner">
                <div class="pagination-nav-group">
                    <?php if ($page > 1): ?><a href="<?= e($makePageUrl(1)) ?>" class="pagination-nav-btn" title="首页">首页</a><?php else: ?><span class="pagination-nav-btn is-disabled">首页</span><?php endif; ?>
                </div>
                <div class="pagination-pages">
                    <label class="pagination-jump" for="paginationJump_course">
                        <span class="pagination-jump-label">全部</span>
                        <select id="paginationJump_course" class="pagination-jump-select" aria-label="跳转到页码" onchange="if(this.value){window.location.href=this.value;}">
                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <option value="<?= e($makePageUrl($i)) ?>"<?= $i === $page ? ' selected' : '' ?>>第<?= $i ?>页</option>
                            <?php endfor; ?>
                        </select>
                    </label>
                </div>
                <div class="pagination-nav-group is-end">
                    <?php if ($page < $totalPages): ?><a href="<?= e($makePageUrl($totalPages)) ?>" class="pagination-nav-btn" title="尾页">尾页</a><?php else: ?><span class="pagination-nav-btn is-disabled">尾页</span><?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    <?php else: ?>
        <?php if ($packages === []): ?>
        <div class="cl-empty"><i class="fa-solid fa-box-open"></i><p>暂无续费包</p></div>
        <?php else: ?>
        <?php foreach ($packages as $pkg):
            $pkgNameJs = json_encode((string)$pkg['name'], JSON_UNESCAPED_UNICODE);
            $avatarText = mb_substr((string)$pkg['name'], 0, 1, 'UTF-8');
        ?>
        <article class="cl-card is-renewal">
            <div class="cl-card-top">
                <div class="cl-avatar" aria-hidden="true"><?= e($avatarText) ?></div>
                <div class="cl-main">
                    <div class="cl-name-row">
                        <h3 class="cl-name"><?= e($pkg['name']) ?></h3>
                        <span class="cl-badge is-renewal">续费包</span>
                    </div>
                    <div class="cl-meta">
                        <span class="cl-chip"><i class="fa-solid fa-book"></i><strong><?= e($pkg['course_name'] ?: '未关联课') ?></strong></span>
                        <span class="cl-chip"><i class="fa-solid fa-graduation-cap"></i><?= (int)$pkg['lessons'] ?> 课时</span>
                    </div>
                </div>
            </div>
            <div class="cl-foot">
                <div class="cl-price-box">
                    <div class="cl-price">¥<?= e(S::money($pkg['price'])) ?><em>/<?= (int)$pkg['lessons'] ?>课时</em></div>
                    <div class="cl-price-sub">打包续费价</div>
                </div>
                <div class="cl-actions">
                    <?php if ($isStudent): ?>
                    <button type="button" class="cl-btn" onclick='showRenewalForm(<?= (int)$pkg['id'] ?>, <?= $pkgNameJs ?>, <?= (int)$pkg['lessons'] ?>, <?= (float)$pkg['price'] ?>, <?= (int)$pkg['course_id'] ?>)'><i class="fa-solid fa-cart-shopping"></i>申请购买</button>
                    <?php endif; ?>
                    <?php if ($isAdmin): ?>
                    <a class="cl-icon-btn" href="<?= e(TenantResolver::url('course/renewal/edit/' . (int)$pkg['id'])) ?>" title="编辑"><i class="fa-solid fa-pen"></i></a>
                    <form method="post" action="<?= e(TenantResolver::url('course/renewal/delete/' . (int)$pkg['id'])) ?>" style="display:inline" onsubmit="return confirm('确定要删除该续费包吗？')">
                        <?= Csrf::field() ?>
                        <button type="submit" class="cl-icon-btn is-danger" title="删除"><i class="fa-solid fa-trash"></i></button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</div>

<?php if ($isStudent): ?>
<div class="modal-overlay" id="buyModal">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title"><i class="fa-solid fa-file-signature"></i> 申请购买课程（线下）</span>
            <button type="button" class="modal-close" onclick="closeBuyForm()"><i class="fa-solid fa-times"></i></button>
        </div>
        <form method="POST" action="<?= e($listUrl) ?>&tab=course" class="modal-form">
            <?= Csrf::field() ?>
            <input type="hidden" name="apply_course" value="1">
            <input type="hidden" name="course_id" id="buy_course_id">
            <div class="form-group">
                <label><i class="fa-solid fa-book"></i> 课程名称</label>
                <input type="text" id="buy_course_name" readonly>
            </div>
            <div class="form-group">
                <label><i class="fa-solid fa-coins"></i> 单价（元/节）</label>
                <input type="text" id="buy_price" readonly>
            </div>
            <div class="form-group">
                <label><i class="fa-solid fa-graduation-cap"></i> 购买课时</label>
                <input type="text" id="buy_hours" readonly>
                <input type="hidden" name="hours" id="buy_hours_hidden">
            </div>
            <div class="form-group">
                <label for="buy_remark"><i class="fa-solid fa-comment"></i> 备注</label>
                <textarea name="remark" id="buy_remark" rows="2" placeholder="选填"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeBuyForm()"><i class="fa-solid fa-times"></i> 取消</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> 提交申请</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="renewalModal">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title"><i class="fa-solid fa-box"></i> 申请购买续费包（线下）</span>
            <button type="button" class="modal-close" onclick="closeRenewalForm()"><i class="fa-solid fa-times"></i></button>
        </div>
        <form method="POST" action="<?= e($listUrl) ?>&tab=renewal" class="modal-form">
            <?= Csrf::field() ?>
            <input type="hidden" name="apply_renewal" value="1">
            <input type="hidden" name="renewal_id" id="renewal_id">
            <input type="hidden" name="course_id" id="renewal_course_id">
            <div class="form-group">
                <label><i class="fa-solid fa-box"></i> 续费包名称</label>
                <input type="text" id="renewal_name" readonly>
            </div>
            <div class="form-group">
                <label><i class="fa-solid fa-graduation-cap"></i> 课时</label>
                <input type="text" id="renewal_lessons" readonly>
            </div>
            <div class="form-group">
                <label><i class="fa-solid fa-yen-sign"></i> 价格</label>
                <input type="text" id="renewal_price" readonly>
            </div>
            <div class="form-group">
                <label for="renewal_remark"><i class="fa-solid fa-comment"></i> 备注</label>
                <textarea name="remark" id="renewal_remark" rows="2" placeholder="选填"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeRenewalForm()"><i class="fa-solid fa-times"></i> 取消</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> 提交申请</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="approvalModal">
    <div class="modal" style="max-width: 320px;">
        <div class="modal-header" style="justify-content: center; border-bottom: none; padding-bottom: 0;">
            <span class="modal-title" style="font-size: 18px;"><i class="fa-solid fa-check-circle"></i> 提交成功</span>
        </div>
        <div style="text-align: center; padding: 20px 0;">
            <div style="width: 60px; height: 60px; background: linear-gradient(135deg, var(--xk-primary-hover,#4e73df) 0%, var(--xk-brand-deep,#224abe) 100%); border-radius: 50%; margin: 0 auto 15px; display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-check" style="color: #fff; font-size: 28px;"></i>
            </div>
            <p style="font-size: 16px; color: #333; margin: 0;"><i class="fa-solid fa-clock"></i> 请等待校区管理确认（线下到账）。</p>
        </div>
        <div class="modal-footer" style="justify-content: center;">
            <button type="button" class="btn btn-primary" onclick="closeApprovalModal()" style="min-width: 120px;"><i class="fa-solid fa-thumbs-up"></i> 我知道了</button>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
function showBuyForm(courseId, courseName, price, lessons) {
    document.getElementById('buy_course_id').value = courseId;
    document.getElementById('buy_course_name').value = courseName;
    document.getElementById('buy_price').value = price;
    document.getElementById('buy_hours').value = lessons + '';
    document.getElementById('buy_hours_hidden').value = lessons;
    document.getElementById('buy_remark').value = '';
    document.getElementById('buyModal').classList.add('active');
}
function closeBuyForm() { document.getElementById('buyModal').classList.remove('active'); }
function showRenewalForm(pkgId, pkgName, lessons, price, courseId) {
    document.getElementById('renewal_id').value = pkgId;
    document.getElementById('renewal_course_id').value = courseId;
    document.getElementById('renewal_name').value = pkgName;
    document.getElementById('renewal_lessons').value = lessons + '课时';
    document.getElementById('renewal_price').value = '¥' + price;
    document.getElementById('renewal_remark').value = '';
    document.getElementById('renewalModal').classList.add('active');
}
function closeRenewalForm() { document.getElementById('renewalModal').classList.remove('active'); }
function closeApprovalModal() { document.getElementById('approvalModal').classList.remove('active'); }
<?php if ($showApprovalModal): ?>
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('approvalModal').classList.add('active');
});
<?php endif; ?>
</script>

<?php portal_layout_footer('courses'); ?>
