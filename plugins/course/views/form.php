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
                    <input type="number" name="price" class="ce-input" step="0.01" min="0" value="<?= $e($values['price']) ?>">
                </div>
                <div class="ce-field">
                    <label class="ce-label">课时时长（分钟）</label>
                    <input type="number" name="duration" class="ce-input" min="1" value="<?= $e($values['duration']) ?>">
                </div>
            </div>

            <div class="ce-row" id="ceActivityRow" hidden>
                <div class="ce-field">
                    <label class="ce-label">套餐价格（元）*</label>
                    <input type="number" name="package_price" id="package_price" class="ce-input" step="0.01" min="0" value="<?= $e($values['package_price']) ?>">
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
                <label class="ce-label">主讲老师</label>
                <select name="teacher_id" class="ce-select">
                    <option value="0">请选择老师</option>
                    <?php foreach ($teachers as $teacher): ?>
                    <option value="<?= (int)$teacher['id'] ?>" <?= (int)$values['teacher_id'] === (int)$teacher['id'] ? 'selected' : '' ?>>
                        <?= $e($teacher['real_name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <span class="ce-hint"><i class="fa-solid fa-circle-info"></i> 多位老师共授一门课时：这里选主讲，其余老师加到下方「协同授课」；每节课实际由谁上课，在消课录入时选择并计入其人效</span>
            </div>

            <div class="ce-field">
                <label class="ce-label">协同授课老师（可多选，可选）</label>
                <select name="teacher_ids[]" class="ce-select" multiple size="4" style="height:auto;">
                    <?php foreach ($teachers as $teacher): ?>
                    <?php if ((int)$teacher['id'] === (int)$values['teacher_id']) { continue; } ?>
                    <option value="<?= (int)$teacher['id'] ?>" <?= in_array((int)$teacher['id'], $coTeacherIds ?? [], true) ? 'selected' : '' ?>>
                        <?= $e($teacher['real_name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <span class="ce-hint"><i class="fa-solid fa-circle-info"></i> 按住 Ctrl/Command 可多选；选中的老师会显示在课程卡片上</span>
            </div>

            <div class="ce-field">
                <label class="ce-label">每节课提成（元）</label>
                <input type="number" name="commission_per_lesson" class="ce-input" step="0.01" min="0" value="<?= $e($values['commission_per_lesson']) ?>" placeholder="老师每销一节课的提成">
                <span class="ce-hint"><i class="fa-solid fa-circle-info"></i> 设置老师每销一节课可获得的提成金额</span>
            </div>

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
})();
</script>

<?php admin_layout_footer(); ?>
