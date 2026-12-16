<?php
/**
 * 久未上课查询（流失预警，2026-12-11 新增，无旧版对应页）。
 * 视觉复用学生列表 sl-* 样式族 + 全局 xk-table/xk-tag（admin.css）。
 *
 * 口径见 StudentController::idle() 注释：消课(record_type=1)为「来上课」；
 * 从未上课学员纳入并标注，天数按最早报名时间算；阈值 days 页面自选（默认 30）。
 *
 * @var array  $rows   每行含 id/real_name/phone/course_names/last_class_at/never_attended/days_away
 * @var int    $total  @var int $page @var int $pages @var int $days @var string $search
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('久未上课查询', '教务', '', false);

$listQuery = static fn (int $p): array => array_filter([
    'page' => $p > 1 ? $p : null,
    'days' => $days !== 30 ? $days : null,
    'search' => $search !== '' ? $search : null,
], static fn ($v) => $v !== null);
$totalPages = max(1, (int)ceil($total / 15));
$buildUrl = static fn (int $p): string => TenantResolver::url('student/idle', $listQuery($p));
?>
<div class="page-title-box sl-head">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-hourglass-half"></i>久未上课查询
            <span class="sl-count">共 <?= e((string)$total) ?> 人</span>
        </div>
        <div class="page-title-actions">
            <a href="<?= e(TenantResolver::url('student')) ?>" class="xk-btn-head" title="返回学生列表">
                <i class="fa-solid fa-arrow-left"></i><span>返回学生列表</span>
            </a>
        </div>
    </div>
</div>

<div class="sl-card">
    <form method="get" class="sl-search-bar" action="<?= e(TenantResolver::formAction()) ?>">
        <?= TenantResolver::formFields('student/idle') ?>
        <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--xk-text-2);flex:0 0 auto">
            超过
            <input type="number" name="days" min="1" max="3650" value="<?= e((string)$days) ?>" class="sl-sort" style="flex:0 0 84px">
            天没来上课的学生
        </label>
        <input type="text" name="search" value="<?= e($search) ?>" placeholder="搜索姓名 / 手机号" class="sl-search-input">
        <button type="submit" class="sl-search-btn"><i class="fa-solid fa-magnifying-glass"></i> 查询</button>
    </form>
</div>

<div class="sl-card">
    <?php if ($rows === []): ?>
        <div style="padding:36px;text-align:center;color:var(--xk-text-2);font-size:14px">
            <i class="fa-solid fa-circle-check" style="font-size:22px;color:var(--xk-success);display:block;margin-bottom:10px"></i>
            没有符合条件的学员 —— 当前阈值<?= e((string)$days) ?>天内所有学员都来上过课（或暂无报名数据）
        </div>
    <?php else: ?>
        <table class="xk-table" style="table-layout:fixed">
            <colgroup>
                <col style="width:14%">
                <col style="width:13%">
                <col style="width:31%">
                <col style="width:13%">
                <col style="width:17%">
                <col style="width:12%">
            </colgroup>
            <thead>
            <tr>
                <th>学员</th>
                <th>手机号</th>
                <th>报名课程</th>
                <th>最近上课</th>
                <th>多久没来</th>
                <th style="text-align:right">操作</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td style="font-weight:600;color:var(--xk-text);word-break:break-all"><?= e((string)$r['real_name']) ?></td>
                    <td style="color:var(--xk-text-2);white-space:nowrap"><?= e((string)($r['phone'] ?? '')) ?: '—' ?></td>
                    <td style="color:var(--xk-text-2)"><span class="sl-idle-course" title="<?= e((string)($r['course_names'] ?? '')) ?>"><?= e((string)($r['course_names'] ?? '')) ?: '—' ?></span></td>
                    <td style="color:var(--xk-text-2);white-space:nowrap"><?= $r['never_attended'] ? '—' : e((string)substr((string)$r['last_class_at'], 0, 10)) ?></td>
                    <td>
                        <?php if ($r['never_attended']): ?>
                            <span class="xk-tag xk-tag-warning">从未上课 · 报名已 <?= e((string)$r['days_away']) ?> 天</span>
                        <?php else: ?>
                            <span class="xk-tag xk-tag-danger"><?= e((string)$r['days_away']) ?> 天没来</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right">
                        <a href="<?= e(TenantResolver::url('student/detail/' . (int)$r['id'])) ?>"
                           class="sl-idle-more"
                           style="color:var(--xk-primary);text-decoration:none;font-size:13px">详情<i class="fa-solid fa-chevron-right"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<style>
/* 久未上课表：报名课程最多两行省略（行高整齐）；操作列「详情›」不换行、箭头垂直居中 */
.sl-idle-course { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; word-break: break-all; }
.sl-idle-more { white-space: nowrap; }
.sl-idle-more i { font-size: 10px; margin-left: 4px; vertical-align: 1px; }
</style>

<?php if ($totalPages > 1): ?>
<div class="pagination">
    <div class="pagination-inner">
        <?php if ($page > 1): ?>
            <a href="<?= e($buildUrl(1)) ?>" class="pagination-nav-btn" title="首页">首页</a>
        <?php else: ?>
            <span class="pagination-nav-btn is-disabled">首页</span>
        <?php endif; ?>
        <select class="pagination-jump" onchange="if(this.value){window.location.href=this.value}">
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <option value="<?= e($buildUrl($p)) ?>" <?= $p === $page ? 'selected' : '' ?>>第 <?= $p ?> / <?= $totalPages ?> 页</option>
            <?php endfor; ?>
        </select>
        <?php if ($page < $totalPages): ?>
            <a href="<?= e($buildUrl($totalPages)) ?>" class="pagination-nav-btn" title="尾页">尾页</a>
        <?php else: ?>
            <span class="pagination-nav-btn is-disabled">尾页</span>
        <?php endif; ?>
    </div>
</div>
<?php endif;

admin_layout_footer_nav();
