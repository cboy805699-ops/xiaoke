<?php
/**
 * 课程新增/编辑（R3-4k 视觉还原 · 旧 pages/course_edit.php:133-273 lp-bar + ce-dock 三卡结构）。
 * 功能契约不变：POST 字段与 course::form 控制器协议一致（name/description/course_type/price/
 * package_price/duration/total_lessons/teacher_id/commission_per_lesson/status）。
 * 差异备案：
 * - 旧版进入表单前有「选择课程类型」独立页（course_edit 无 type 时），新路由无该分支，
 *   故类型改为表单内下拉切换（JS 按类型显隐价格/套餐价字段，提交字段不变）。
 * - 旧版活动课隐藏 price、常规课隐藏 package_price；新版两字段始终提交（0 值由控制器归零），
 *   仅视觉上按类型显隐，与控制器 save() 的归零口径兼容。
 *
 * @var ?array $course @var array $errors @var array $values @var array $teachers @var string $action
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* 页级 CSS：旧 css/list-pages.css 的 lp-bar/msg-bar + ce-* 段拷贝至 pages/（品牌色 token 化） */
admin_layout_header($course ? '编辑课程' : '添加课程', '教务', '', false, '/assets/portal/css/pages/list_pages.css?v=pages-2');
$e = 'htmlspecialchars';
$pageTitleText = $course ? '编辑课程' : '添加课程';
?>
<div class="lp">
    <div class="lp-bar msg-bar">
        <div class="msg-bar-bg" aria-hidden="true"></div>
        <div class="msg-bar-inner">
            <div class="msg-bar-left">
                <h1 class="lp-title"><i class="fa-solid fa-book"></i><?= $e($pageTitleText) ?></h1>
            </div>
            <div class="lp-tools">
                <a class="lp-icon-btn" href="<?= $e(TenantResolver::url('course')) ?>" title="返回" aria-label="返回课程列表">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
            </div>
        </div>
    </div>

    <?php if ($errors !== []): ?>
    <div class="ce-alert"><i class="fa-solid fa-circle-exclamation"></i> <?= $e(implode('；', $errors)) ?></div>
    <?php endif; ?>

    <form method="POST" id="course-form" class="ce-form" action="<?= $e($action) ?>">
        <?= \App\Core\Csrf::field() ?>
        <section class="ce-dock">
            <div class="ce-dock-hd">
                <div class="ce-dock-title">基本信息</div>
                <span class="ce-badge" id="ceTypeBadge"><i class="fa-solid fa-book"></i> 常规</span>
            </div>

            <div class="ce-field">
                <label class="ce-label">课程名称 *</label>
                <input type="text" name="name" class="ce-input" value="<?= $e($values['name']) ?>" placeholder="请输入课程名称" required>
            </div>

            <div class="ce-field ce-field-last">
                <label class="ce-label">课程类型</label>
                <select name="course_type" id="course_type" class="ce-select">
                    <option value="1" <?= (int)$values['course_type'] === 1 ? 'selected' : '' ?>>常规课程（按课时计价）</option>
                    <option value="2" <?= (int)$values['course_type'] === 2 ? 'selected' : '' ?>>活动课程（按套餐计价）</option>
                </select>
            </div>

            <div class="ce-field ce-field-last">
                <label class="ce-label">课程描述</label>
                <textarea name="description" class="ce-textarea" placeholder="请输入课程描述（选填）"><?= $e($values['description']) ?></textarea>
            </div>
        </section>

        <section class="ce-dock">
            <div class="ce-dock-hd">
                <div class="ce-dock-title" id="cePriceTitle">价格与课时</div>
            </div>

            <div class="ce-row" id="ceNormalRow">
                <div class="ce-field">
                    <label class="ce-label">单价（元/课时）*</label>
                    <input type="number" name="price" class="ce-input" step="1" min="0" value="<?= $e($values['price']) ?>">
                </div>
                <div class="ce-field">
                    <label class="ce-label">课时时长（分钟）</label>
                    <input type="number" name="duration" class="ce-input" min="1" value="<?= $e($values['duration']) ?>">
                </div>
            </div>

            <div class="ce-row" id="ceActivityRow" hidden>
                <div class="ce-field">
                    <label class="ce-label">套餐价格（元）*</label>
                    <input type="number" name="package_price" id="package_price" class="ce-input" step="1" min="0" value="<?= $e($values['package_price']) ?>">
                </div>
                <div class="ce-field">
                    <label class="ce-label">包含课时数 *</label>
                    <input type="number" name="total_lessons" id="total_lessons" class="ce-input" min="0" value="<?= $e($values['total_lessons']) ?>">
                </div>
            </div>

            <div class="ce-package-summary" id="cePkgSummary" hidden>
                <i class="fa-solid fa-box"></i>
                套餐：<strong>¥<span id="display_price"><?= $e($values['package_price']) ?></span></strong>
                /
                <strong><span id="display_lessons"><?= $e($values['total_lessons']) ?></span> 节课</strong>
            </div>

            <div class="ce-field ce-field-last" id="ceLessonsField">
                <label class="ce-label">总课时数 *</label>
                <input type="number" name="total_lessons" id="total_lessons_normal" class="ce-input" min="0" value="<?= $e($values['total_lessons']) ?>">
            </div>
        </section>

        <section class="ce-dock">
            <div class="ce-dock-hd">
                <div class="ce-dock-title">授课与状态</div>
            </div>

            <div class="ce-field">
                <label class="ce-label">归属类别</label>
                <select name="category_id" class="ce-select">
                    <option value="0">未分类</option>
                    <?php foreach (($categoryOptions ?? []) as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= (int)$values['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= $e((string)$cat['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <span class="ce-hint"><i class="fa-solid fa-circle-info"></i> 类别在「老师管理 → 类别管理」维护</span>
            </div>

            <div class="ce-field">
                <label class="ce-label">授课老师</label>
                <?php if (($teachers ?? []) === []): ?>
                <span class="ce-hint"><i class="fa-solid fa-circle-info"></i> 暂无可用老师，请先到「老师管理」添加</span>
                <?php else: ?>
                <div class="ce-teachers">
                    <?php foreach ($teachers as $teacher): $tid = (int)$teacher['id']; ?>
                    <label class="ce-teacher-item" data-cat="<?= (int)($teacher['category_id'] ?? 0) ?>">
                        <input type="checkbox" name="teacher_ids[]" value="<?= $tid ?>" <?= in_array($tid, $teacherAllIds ?? [], true) ? 'checked' : '' ?>>
                        <span><?= $e((string)$teacher['real_name']) ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div id="ceTeacherEmpty" class="ce-hint" hidden><i class="fa-solid fa-circle-exclamation"></i> 该类别暂无授课老师：请先到「老师管理」给老师设置所属类别，或把课程归属改为「未分类」后再选老师</div>
                <?php endif; ?>
                <span class="ce-hint"><i class="fa-solid fa-circle-info"></i> 勾选所有上这门课的老师；排最前的授课老师默认为主讲（消课时默认选中），每节课可单独更换老师，老师休息时可由其他授课老师代上</span>
            </div>

            <div class="ce-field">
                <label class="ce-label">每节课提成（元）</label>
                <input type="number" name="commission_per_lesson" class="ce-input" step="1" min="0" value="<?= $e($values['commission_per_lesson']) ?>" placeholder="老师每销一节课的提成">
                <span class="ce-hint"><i class="fa-solid fa-circle-info"></i> 统一提成金额；如每位老师提成不同，在下方单独设置</span>
            </div>

            <?php if (($teachers ?? []) !== []): ?>
            <div class="ce-field">
                <label class="ce-label">老师单独提成（可选）</label>
                <div class="ce-rate-list">
                    <?php foreach ($teachers as $teacher): $tid = (int)$teacher['id'];
                        $rateVal = ($teacherRates ?? [])[$tid] ?? null; ?>
                    <div class="ce-rate-row" data-teacher="<?= $tid ?>" <?= in_array($tid, $teacherAllIds ?? [], true) ? '' : 'hidden' ?>>
                        <span class="ce-rate-name"><?= $e((string)$teacher['real_name']) ?></span>
                        <input type="number" name="rate[<?= $tid ?>]" class="ce-input ce-rate-input" step="1" min="0"
                               value="<?= $rateVal !== null ? $e((string)$rateVal) : '' ?>" placeholder="按统一提成">
                        <span class="ce-rate-unit">元/节</span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <span class="ce-hint"><i class="fa-solid fa-circle-info"></i> 留空 = 按上方统一提成计；消课时按实际上课老师的提成自动结算</span>
            </div>
            <?php endif; ?>

            <div class="ce-field ce-field-last">
                <label class="ce-label">状态</label>
                <select name="status" class="ce-select">
                    <option value="1" <?= (int)$values['status'] === 1 ? 'selected' : '' ?>>上架</option>
                    <option value="0" <?= (int)$values['status'] === 0 ? 'selected' : '' ?>>下架</option>
                </select>
            </div>
        </section>

        <div class="ce-footer">
            <a href="<?= $e(TenantResolver::url('course')) ?>" class="ce-btn-ghost">
                <i class="fa-solid fa-arrow-left"></i> 返回
            </a>
            <button type="submit" class="ce-btn-save">
                <i class="fa-solid fa-floppy-disk"></i> 保存
            </button>
        </div>
    </form>
</div>

<style>
/* 2026-12-17 一课多师 v2：授课老师勾选组 */
/* 页内 hidden 总规则：防止 .ce-row/.ce-teacher-item 等类的 display 声明覆盖 hidden（§3.84/§3.85c 同源坑） */
[hidden] { display: none !important; }
.ce-teachers { display: flex; flex-wrap: wrap; gap: 8px; }
.ce-teacher-item {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 7px 14px; border: 1px solid var(--xk-border, #e2e8f0);
    border-radius: 999px; background: var(--xk-surface, #fff);
    cursor: pointer; font-size: 13px; color: var(--xk-text, #334155);
    transition: border-color .15s, background .15s; user-select: none;
}
.ce-teacher-item:hover { border-color: var(--xk-success, #059669); }
.ce-teacher-item:has(input:checked) {
    border-color: var(--xk-success, #059669);
    background: color-mix(in srgb, var(--xk-success, #059669) 10%, transparent);
    color: var(--xk-success-deep, #047857); font-weight: 600;
}
.ce-teacher-item input[type="checkbox"] { accent-color: var(--xk-success, #059669); margin: 0; }
.ce-primary-tag {
    display: inline-block; margin-left: 2px; padding: 1px 7px;
    font-size: 11px; font-weight: 600; line-height: 1.5;
    border-radius: 999px; color: #fff; background: var(--xk-success, #059669);
}
.ce-rate-list { display: flex; flex-direction: column; gap: 6px; }
.ce-rate-row { display: flex; align-items: center; gap: 8px; }
.ce-rate-name { min-width: 72px; font-size: 13px; color: var(--xk-text, #334155); }
.ce-rate-input { width: 110px; }
.ce-rate-unit { font-size: 12px; color: var(--xk-muted, #94a3b8); }
#ceTeacherEmpty[hidden] { display: none !important; }
</style>

<script>
(function () {
    var typeSelect = document.getElementById('course_type');
    var badge = document.getElementById('ceTypeBadge');
    var priceTitle = document.getElementById('cePriceTitle');
    var normalRow = document.getElementById('ceNormalRow');
    var activityRow = document.getElementById('ceActivityRow');
    var pkgSummary = document.getElementById('cePkgSummary');
    var lessonsField = document.getElementById('ceLessonsField');
    var pkgPrice = document.getElementById('package_price');
    var pkgLessons = document.getElementById('total_lessons');
    var displayPrice = document.getElementById('display_price');
    var displayLessons = document.getElementById('display_lessons');

    function sync() {
        var isActivity = typeSelect.value === '2';
        normalRow.hidden = isActivity;
        activityRow.hidden = !isActivity;
        pkgSummary.hidden = !isActivity;
        lessonsField.hidden = isActivity;
        priceTitle.textContent = isActivity ? '套餐设置' : '价格与课时';
        badge.innerHTML = isActivity
            ? '<i class="fa-solid fa-gift"></i> 活动'
            : '<i class="fa-solid fa-book"></i> 常规';
        badge.classList.toggle('is-activity', isActivity);
    }
    if (typeSelect) {
        typeSelect.addEventListener('change', sync);
        sync();
    }
    if (pkgPrice && displayPrice) {
        pkgPrice.addEventListener('input', function () { displayPrice.textContent = this.value; });
    }
    if (pkgLessons && displayLessons) {
        pkgLessons.addEventListener('input', function () { displayLessons.textContent = this.value; });
    }
    // 重名 total_lessons 双字段：禁用当前类型不用的那个，保证提交值唯一（控制器取单值）
    document.getElementById('course-form').addEventListener('submit', function () {
        var isActivity = typeSelect && typeSelect.value === '2';
        var n = document.getElementById('total_lessons_normal');
        if (n) n.disabled = isActivity;
        if (pkgLessons) pkgLessons.disabled = !isActivity;
    });

    // 2026-12-17 一课多师 v2：主讲徽标跟随「显示序第一个勾选的老师」（与服务端推导规则一致）
    var tItems = Array.prototype.slice.call(document.querySelectorAll('.ce-teacher-item'));
    var rateRows = {};
    Array.prototype.slice.call(document.querySelectorAll('.ce-rate-row')).forEach(function (row) {
        rateRows[row.getAttribute('data-teacher')] = row;
    });
    // 2026-12-17 老师候选按归属类别联动：切类别实时重筛；
    // 初始不清勾选（已选老师即使类别不符也保留显示，防换类别保存即丢）；
    // 用户主动切换类别时，类别外勾选自动取消（所见即所得）。
    var catSelect = document.querySelector('select[name="category_id"]');
    var emptyTip = document.getElementById('ceTeacherEmpty');
    function syncTeacherFilter(clearForeign) {
        var cat = catSelect ? catSelect.value : '0';
        var visibleCount = 0;
        tItems.forEach(function (item) {
            var box = item.querySelector('input[type="checkbox"]');
            var catMatch = (cat === '0') || (item.getAttribute('data-cat') === cat);
            if (!catMatch && clearForeign && box) box.checked = false;
            var keepChecked = box && box.checked && !clearForeign;
            item.hidden = !(catMatch || keepChecked);
            if (!item.hidden) visibleCount++;
            var row = box ? rateRows[box.value] : null;
            if (row) row.hidden = !box.checked;
        });
        if (emptyTip) emptyTip.hidden = visibleCount > 0;
    }
    if (catSelect) catSelect.addEventListener('change', function () { syncTeacherFilter(true); });
    window.addEventListener('pageshow', function () { syncTeacherFilter(false); syncPrimary(); });
    function syncPrimary() {
        var marked = false;
        tItems.forEach(function (item) {
            var box = item.querySelector('input[type="checkbox"]');
            var tag = item.querySelector('.ce-primary-tag');
            var isPrimary = !marked && box && box.checked;
            if (tag) tag.remove();
            if (isPrimary) {
                var s = document.createElement('span');
                s.className = 'ce-primary-tag';
                s.textContent = '主讲';
                item.appendChild(s);
                marked = true;
            }
            // 老师单独提成行随勾选显隐
            var row = box ? rateRows[box.value] : null;
            if (row) row.hidden = !box.checked;
        });
    }
    tItems.forEach(function (item) {
        var box = item.querySelector('input[type="checkbox"]');
        if (box) box.addEventListener('change', syncPrimary);
    });
    syncTeacherFilter(false);
    syncPrimary();
})();
</script>

<?php admin_layout_footer(); ?>
