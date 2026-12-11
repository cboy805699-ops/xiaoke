<?php
/**
 * 久未上课查询（流失预警，2026-12-11 新增，无旧版对应页）。
 * 视觉复用学生列表 sl-* 样式族（admin.css body.admin-backend 作用域）。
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
            <a href="<?= e(TenantResolver::url('student')) ?>" class="page-title-btn-add" title="返回学生列表"
               style="text-decoration:none;font-size:13px;display:inline-flex;align-items:center;gap:6px">
                <i class="fa-solid fa-arrow-left"></i>返回学生列表
            </a>
        </div>
    </div>
</div>

<div class="sl-card">
    <form method="get" class="sl-search-bar" action="<?= e(TenantResolver::url('student/idle')) ?>">
        <label style="font-size:13px;color:var(--xk-text-2,#475569);display:inline-flex;align-items:center;gap:6px">
            超过
            <input type="number" name="days" min="1" max="3650" value="<?= e((string)$days) ?>"
                   style="width:76px;height:34px;border:1px solid var(--xk-border,#d1d5db);border-radius:8px;padding:0 8px;font-size:14px;background:var(--xk-surface,#fff);color:var(--xk-text,#111827)">
            天没来上课的学生
        </label>
        <input type="text" name="search" value="<?= e($search) ?>" placeholder="姓名 / 手机号"
               style="height:34px;border:1px solid var(--xk-border,#d1d5db);border-radius:8px;padding:0 10px;font-size:13px;background:var(--xk-surface,#fff);color:var(--xk-text,#111827)">
        <button type="submit" class="page-title-btn-add" title="查询"
                style="width:auto;padding:0 16px;font-size:13px"><i class="fa-solid fa-magnifying-glass"></i> 查询</button>
    </form>
</div>

<div class="sl-card">
    <?php if ($rows === []): ?>
        <div style="padding:32px;text-align:center;color:var(--xk-text-2,#94a3b8);font-size:14px">
            没有符合条件的学员 —— 当前阈值 <?= e((string)$days) ?> 天内所有学员都来上过课（或暂无报名数据）
        </div>
    <?php else: ?>
        <table style="width:100%;border-collapse:collapse;font-size:13px">
            <thead>
            <tr style="color:var(--xk-text-2,#64748b);text-align:left;border-bottom:1px solid var(--xk-border,#e5e7eb)">
                <th style="padding:10px 12px">学员</th>
                <th style="padding:10px 12px">手机号</th>
                <th style="padding:10px 12px">报名课程</th>
                <th style="padding:10px 12px">最近上课</th>
                <th style="padding:10px 12px">多久没来</th>
                <th style="padding:10px 12px"></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr style="border-bottom:1px solid var(--xk-border,#f1f5f9)">
                    <td style="padding:10px 12px;font-weight:600;color:var(--xk-text,#111827)"><?= e((string)$r['real_name']) ?></td>
                    <td style="padding:10px 12px;color:var(--xk-text-2,#475569)"><?= e((string)($r['phone'] ?? '')) ?></td>
                    <td style="padding:10px 12px;color:var(--xk-text-2,#475569);max-width:260px;word-break:break-all"><?= e((string)($r['course_names'] ?? '')) ?></td>
                    <td style="padding:10px 12px;color:var(--xk-text-2,#475569)">
                        <?= $r['never_attended'] ? '—' : e((string)substr((string)$r['last_class_at'], 0, 10)) ?>
                    </td>
                    <td style="padding:10px 12px">
                        <?php if ($r['never_attended']): ?>
                            <span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;background:var(--xk-warning-soft,#fef3c7);color:var(--xk-warning,#b45309)">从未上课（报名已 <?= e((string)$r['days_away']) ?> 天）</span>
                        <?php else: ?>
                            <span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;background:var(--xk-danger-soft,#fee2e2);color:var(--xk-danger,#b91c1c)"><?= e((string)$r['days_away']) ?> 天没来</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:10px 12px;text-align:right">
                        <a href="<?= e(TenantResolver::url('student/detail/' . (int)$r['id'])) ?>"
                           style="color:var(--xk-primary,#4e73df);text-decoration:none;font-size:13px">详情</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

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
