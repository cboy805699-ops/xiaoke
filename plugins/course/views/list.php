<?php
/**
 * 课程管理（R3-4k 视觉还原 · 旧 pages/course_list.php:169-308 lp-bar + cl-tabs + cl-card 白卡结构）。
 * 功能契约不变：新增课程/续费包新路由、编辑/删除新路由（删除续费包保留 POST+CSRF）。
 * 差异备案：
 * - 旧版 tab=course/renewal 由控制器 ?tab= 切换，新控制器一次返回全部数据且无 tab 路由，
 *   故同屏先后渲染「课程」与「续费包」两个 cl-stack（卡片样式与旧版逐类对齐）。
 * - 旧分页（renderPagination）依赖旧控制器 LIMIT 口径，新控制器不分页，故不渲染。
 * - 学生购买申请弹窗属学生端（student_course_list.php 已覆盖），管理端不渲染。
 *
 * @var array $rows @var array $packages
 */
use App\Core\Csrf;
use App\Auth\Session;
use App\Tenant\TenantResolver;
use Plugin\student\StudentHourService;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* 页级 CSS：旧 css/pages/course_list.css 拷贝至 pages/（品牌色 token 化） */
admin_layout_header('课程管理', '教务', '', false, '/assets/portal/css/pages/course_list.css?v=pages-1');
admin_layout_flash(StudentHourService::flashGet());

$e = 'htmlspecialchars';
$role = (int)Session::get('role', 0);
$isAdmin = $role === 3;
$canDeduct = $role === 2 || $role === 3;
$courseCount = count($rows);
$renewalCount = count($packages);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-book"></i>课程管理
    <span class="xk-count">共 <?= $e((string)$courseCount) ?> 门</span>
  </h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-sm" href="<?= $e(TenantResolver::url('system/categories')) ?>" title="类别管理"><i class="fa-solid fa-tags"></i> 类别</a>
    <a class="xk-btn xk-btn-sm" href="<?= $e(TenantResolver::url('course/renewal/edit')) ?>"><i class="fa-solid fa-gift"></i> 新增续费包</a>
    <?php if ($isAdmin): ?>
    <a class="xk-btn xk-btn-primary xk-btn-sm" href="<?= $e(TenantResolver::url('course/create')) ?>"><i class="fa-solid fa-plus"></i> 新增课程</a>
    <?php endif; ?>
  </div>
</div>

<div class="xk-card xk-card-flush">
  <div class="xk-row" style="padding:12px 16px;margin:0;gap:8px;align-items:center;">
    <span style="font-size:13px;color:#64748b;"><i class="fa-solid fa-filter"></i> 类别</span>
    <?php $catQuery = static function (int $id) { return TenantResolver::url('course') . (str_contains(TenantResolver::url('course'), '?') ? '&' : '?') . 'category_id=' . $id; }; ?>
    <a class="xk-btn xk-btn-sm<?= (int)($categoryId ?? -1) === -1 ? ' xk-btn-primary' : ' xk-btn-ghost' ?>" href="<?= $e($catQuery(-1)) ?>">全部</a>
    <a class="xk-btn xk-btn-sm<?= (int)($categoryId ?? -1) === 0 ? ' xk-btn-primary' : ' xk-btn-ghost' ?>" href="<?= $e($catQuery(0)) ?>">未分类</a>
    <?php foreach (($categoryOptions ?? []) as $catOpt): ?>
    <a class="xk-btn xk-btn-sm<?= (int)($categoryId ?? -1) === (int)$catOpt['id'] ? ' xk-btn-primary' : ' xk-btn-ghost' ?>" href="<?= $e($catQuery((int)$catOpt['id'])) ?>"><?= $e((string)$catOpt['name']) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="xk-card xk-card-flush">
  <div class="xk-card-head"><i class="fa-solid fa-bolt"></i>常用操作</div>
  <div class="xk-row" style="padding:12px 16px;margin:0">
    <?php foreach ([['course/records', '消课记录', 'fa-clock-rotate-left'], ['course/record-add', '消课录入', 'fa-plus-minus'], ['course/recharge', '学生充值', 'fa-wallet'], ['course/class-times', '上课时间', 'fa-calendar-days'], ['course/hour-backup', '课时备份', 'fa-file-arrow-down']] as [$path, $label, $icon]): ?>
      <a class="xk-btn xk-btn-ghost xk-btn-sm" href="<?= $e(TenantResolver::url($path)) ?>"><i class="fa-solid <?= $e($icon) ?>"></i><?= $e($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="lp" style="margin-top:14px">
    <nav class="cl-tabs" aria-label="课程分类">
        <span class="cl-tab is-on"><i class="fa-solid fa-book-open"></i>课程<span class="cl-tab-count"><?= $courseCount ?></span></span>
        <span class="cl-tab"><i class="fa-solid fa-box"></i>续费包<span class="cl-tab-count"><?= $renewalCount ?></span></span>
    </nav>

    <div class="cl-stack">
        <?php if ($rows === []): ?>
        <div class="cl-empty"><i class="fa-solid fa-book-open"></i><p>暂无课程</p></div>
        <?php else: ?>
        <?php foreach ($rows as $row):
            $isActivity = (int)($row['course_type'] ?? 1) === 2;
            $desc = trim((string)($row['description'] ?? ''));
            if ($isActivity) {
                $priceMain = number_format((float)$row['package_price'], 2);
                $priceUnit = '/' . (int)$row['total_lessons'] . '课时';
                $priceSub = '活动课包价';
            } else {
                $priceMain = number_format((float)$row['price'], 2);
                $priceUnit = '/课时';
                $priceSub = (int)$row['duration'] . ' 分钟/节';
            }
            $avatarText = mb_substr((string)$row['name'], 0, 1, 'UTF-8');
        ?>
        <article class="cl-card <?= $isActivity ? 'is-activity' : '' ?>">
            <div class="cl-card-top">
                <div class="cl-avatar" aria-hidden="true"><?= $e($avatarText) ?></div>
                <div class="cl-main">
                    <div class="cl-name-row">
                        <h3 class="cl-name" title="课程名称"><?= $e((string)$row['name']) ?></h3>
                        <?php if ($isActivity): ?><span class="cl-badge">活动</span><?php endif; ?>
                        <span class="cl-badge <?= (int)$row['status'] === 1 ? '' : 'is-off' ?>"><?= (int)$row['status'] === 1 ? '上架' : '下架' ?></span>
                    </div>
                    <div class="cl-meta" title="老师">
                        <?php $catName = ($categoryMap ?? [])[(int)($row['category_id'] ?? 0)] ?? null; ?>
                        <?php if ($catName !== null): ?>
                        <span class="cl-chip" title="类别"><i class="fa-solid fa-tag"></i><strong><?= $e($catName) ?></strong></span>
                        <?php endif; ?>
                        <?php if (!empty($row['teacher_name'])): ?>
                        <span class="cl-chip" title="主讲老师"><i class="fa-solid fa-chalkboard-user"></i><strong><?= $e((string)$row['teacher_name']) ?></strong></span>
                        <?php endif; ?>
                        <?php foreach ((($coTeacherMap ?? [])[(int)$row['id']] ?? []) as $coName): if ($coName === '') { continue; } ?>
                        <span class="cl-chip" title="协同授课老师"><i class="fa-solid fa-user-group"></i><strong><?= $e($coName) ?></strong></span>
                        <?php endforeach; ?>
                        <?php if (!$isActivity): ?>
                        <span class="cl-chip"><i class="fa-solid fa-clock"></i><?= (int)$row['duration'] ?> 分钟</span>
                        <?php else: ?>
                        <span class="cl-chip"><i class="fa-solid fa-layer-group"></i><?= (int)$row['total_lessons'] ?> 课时包</span>
                        <?php endif; ?>
                        <span class="cl-chip" title="学员数"><i class="fa-solid fa-user-graduate"></i><?= (int)$row['student_count'] ?> 人</span>
                    </div>
                    <?php if ($desc !== ''): ?>
                    <p class="cl-desc"><?= $e($desc) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="cl-foot">
                <div class="cl-price-box">
                    <div class="cl-price">¥<?= $e($priceMain) ?><em><?= $e($priceUnit) ?></em></div>
                    <div class="cl-price-sub"><?= $e($priceSub) ?></div>
                </div>
                <div class="cl-actions">
                    <?php if ($canDeduct): ?>
                    <a class="cl-btn" href="<?= $e(TenantResolver::url('course/record-add', ['course_id' => (int)$row['id']])) ?>"><i class="fa-solid fa-check"></i>销课</a>
                    <?php endif; ?>
                    <?php if ($isAdmin): ?>
                    <a class="cl-icon-btn" href="<?= $e(TenantResolver::url('course/edit/' . $row['id'])) ?>" title="编辑"><i class="fa-solid fa-pen"></i></a>
                    <a class="cl-icon-btn is-danger" href="<?= $e(TenantResolver::url('course/delete/' . $row['id'], ['_csrf' => \App\Core\Csrf::token()])) ?>" title="删除" onclick="return confirm('确定要删除该课程吗？')"><i class="fa-solid fa-trash"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="cl-stack" style="margin-top:14px">
        <?php if ($packages === []): ?>
        <div class="cl-empty"><i class="fa-solid fa-box-open"></i><p>暂无续费包</p></div>
        <?php else: ?>
        <?php foreach ($packages as $pkg):
            $avatarText = mb_substr((string)$pkg['name'], 0, 1, 'UTF-8');
        ?>
        <article class="cl-card is-renewal">
            <div class="cl-card-top">
                <div class="cl-avatar" aria-hidden="true"><?= $e($avatarText) ?></div>
                <div class="cl-main">
                    <div class="cl-name-row">
                        <h3 class="cl-name"><?= $e((string)$pkg['name']) ?></h3>
                        <span class="cl-badge is-renewal">续费包</span>
                        <span class="cl-badge <?= (int)$pkg['status'] === 1 ? '' : 'is-off' ?>"><?= (int)$pkg['status'] === 1 ? '启用' : '禁用' ?></span>
                    </div>
                    <div class="cl-meta">
                        <span class="cl-chip"><i class="fa-solid fa-book"></i><strong><?= $e((string)($pkg['course_name'] ?: '未关联课')) ?></strong></span>
                        <span class="cl-chip"><i class="fa-solid fa-graduation-cap"></i><?= (int)$pkg['lessons'] ?> 课时</span>
                    </div>
                </div>
            </div>
            <div class="cl-foot">
                <div class="cl-price-box">
                    <div class="cl-price">¥<?= $e(number_format((float)$pkg['price'], 2)) ?><em>/<?= (int)$pkg['lessons'] ?>课时</em></div>
                    <div class="cl-price-sub">打包续费价</div>
                </div>
                <div class="cl-actions">
                    <?php if ($isAdmin): ?>
                    <a class="cl-icon-btn" href="<?= $e(TenantResolver::url('course/renewal/edit/' . $pkg['id'])) ?>" title="编辑"><i class="fa-solid fa-pen"></i></a>
                    <form method="post" action="<?= $e(TenantResolver::url('course/renewal/delete/' . $pkg['id'])) ?>" style="display:inline" onsubmit="return confirm('确定要删除该续费包吗？')">
                        <?= Csrf::field() ?>
                        <button type="submit" class="cl-icon-btn is-danger" title="删除"><i class="fa-solid fa-trash"></i></button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php admin_layout_footer(); ?>
