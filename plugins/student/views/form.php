<?php
/**
 * 新增/编辑学员（R3-3 视觉还原 · 旧 pages/student_edit.php:211-412 + css/student_edit.css?v=2）。
 * 功能契约不变：POST student/create|edit/{id}（username/real_name/phone/campus_id/password）。
 * 2026-12-17 追加：招生来源 source_id 下拉（漏斗统计）；创建时可选「期初课时」
 * （initial_course_id + initial_lessons → 自动生成「期初导入」充值记录，金额 0 不计实收）。
 * 差异备案（新控制器无对应数据/口径，不渲染）：
 * - 旧「课时」期初结转卡（initial_lessons）与「状态」选择：新 save() 无 status/initial_lessons 字段；
 * - 旧「微信绑定」卡与「课程信息」卡：新 form() 未传 wxBlock/studentCourses；
 * - 校区下拉：2026-12-16 已对齐旧程序——form() 传 campusOptions（本租户启用校区），
 *   渲染下拉显示校区名 + 总校标注，name=campus_id 契约与 save() 不变。
 *
 * @var ?array $student @var array $errors @var array $values @var string $action
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* 页级 CSS：旧 css/student_edit.css 拷贝至 pages/（品牌色 token 化） */
admin_layout_header($student ? '编辑学员' : '新增学员', '教务', '', false, '/assets/portal/css/pages/student_edit.css?v=2');
$listReturnUrl = TenantResolver::url('student');
?>
<div class="se-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-user-pen"></i><?= $student ? '编辑学员' : '新增学员' ?>
            </div>
            <div class="page-title-actions">
                <a href="<?= e($listReturnUrl) ?>" class="page-title-btn" title="返回学生列表">
                    <i class="fa-solid fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>
    </div>

    <?php if ($errors !== []): ?>
    <div class="se-error"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <form method="POST" id="studentForm" action="<?= e($action) ?>">
        <?= \App\Core\Csrf::field() ?>
        <div class="se-card">
            <div class="se-card-title">
                <span>基本信息</span>
                <?php if ($student): ?>
                <span class="se-badge<?= (int)($student['status'] ?? 1) === 1 ? '' : ' is-off' ?>">
                    <?= (int)($student['status'] ?? 1) === 1 ? '启用中' : '已禁用' ?>
                </span>
                <?php else: ?>
                <span class="se-badge">新建</span>
                <?php endif; ?>
            </div>

            <?php if (!$student): ?>
            <div class="se-field">
                <label class="se-label">用户名 *</label>
                <input type="text" class="se-input" name="username" value="<?= e($values['username']) ?>" placeholder="请输入用户名" required>
                <span class="se-hint">用户名将作为登录账号，创建后不可修改</span>
            </div>
            <?php else: ?>
            <div class="se-field">
                <label class="se-label">用户名</label>
                <div class="se-readonly"><?= e((string)$student['username']) ?></div>
            </div>
            <?php endif; ?>

            <div class="se-field">
                <label class="se-label">真实姓名 *</label>
                <input type="text" class="se-input" name="real_name" value="<?= e($values['real_name']) ?>" placeholder="请输入真实姓名" required>
            </div>

            <div class="se-field">
                <label class="se-label">手机号码</label>
                <input type="tel" class="se-input" name="phone" value="<?= e($values['phone']) ?>" placeholder="请输入手机号码">
            </div>

            <?php
            // 校区下拉（2026-12-16 对齐旧 student_edit.php:268-281）：显示校区名 + 总校标注。
            // 原 campus_id 已停用/跨租户时补一项「已停用」，避免编辑保存被静默改到别的校区；
            // 无校区数据时兜底「总校(0)」保证 select 至少一项、提交不丢字段。
            $campusOptions = $campusOptions ?? [];
            $curCampus = (int)$values['campus_id'];
            $campusIds = array_map(static fn ($c) => (int)$c['id'], $campusOptions);
            if ($curCampus > 0 && !in_array($curCampus, $campusIds, true)) {
                $campusOptions[] = ['id' => $curCampus, 'name' => '原校区（已停用）', 'is_head' => 0];
            }
            if ($campusOptions === []) {
                $campusOptions[] = ['id' => 0, 'name' => '总校（默认）', 'is_head' => 1];
            }
            ?>
            <div class="se-field">
                <label class="se-label">所属校区</label>
                <select class="se-select" name="campus_id">
                    <?php foreach ($campusOptions as $campusOpt): ?>
                    <?php $cName = (string)$campusOpt['name']; ?>
                    <option value="<?= (int)$campusOpt['id'] ?>" <?= $curCampus === (int)$campusOpt['id'] ? 'selected' : '' ?>>
                        <?= e($cName) ?><?= (int)$campusOpt['is_head'] === 1 && !str_contains($cName, '总校') ? '（总校）' : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php
            // 招生来源下拉（2026-12-17 招生漏斗 P1-6）：来源字典来自 LeadService（租户级启用来源）。
            // 原 source_id 已停用/已删除时补一项「原来源（已停用）」，避免编辑保存被静默改成未登记。
            $sourceOptions = $sourceOptions ?? [];
            $curSource = (int)($values['source_id'] ?? 0);
            $sourceIds = array_map(static fn ($s) => (int)$s['id'], $sourceOptions);
            if ($curSource > 0 && !in_array($curSource, $sourceIds, true)) {
                $sourceOptions[] = ['id' => $curSource, 'name' => '原来源（已停用）'];
            }
            ?>
            <div class="se-field">
                <label class="se-label">招生来源</label>
                <select class="se-select" name="source_id">
                    <option value="0" <?= $curSource === 0 ? 'selected' : '' ?>>未登记</option>
                    <?php foreach ($sourceOptions as $sopt): ?>
                    <option value="<?= (int)$sopt['id'] ?>" <?= $curSource === (int)$sopt['id'] ? 'selected' : '' ?>><?= e((string)$sopt['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="se-hint">用于招生漏斗统计，可在「招生漏斗」页维护来源</span>
            </div>

            <?php if (!$student): ?>
            <?php
            // 期初课时（2026-12-17 新校迁入）：创建学员时直接填入旧系统剩余课时。
            // 保存后自动生成一笔「期初导入」充值（type=2、金额 0 不计实收），余额重放口径立即生效。
            $courseOptions = $courseOptions ?? [];
            ?>
            <div class="se-field">
                <label class="se-label">期初课时（新校迁入，可选）</label>
                <div style="display:flex;gap:8px;">
                    <select class="se-select" name="initial_course_id" style="flex:1;">
                        <option value="0">不导入</option>
                        <?php foreach ($courseOptions as $copt): ?>
                        <option value="<?= (int)$copt['id'] ?>" <?= (int)$values['initial_course_id'] === (int)$copt['id'] ? 'selected' : '' ?>><?= e((string)$copt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" class="se-input" name="initial_lessons" min="0.01" max="999" step="0.01" placeholder="课时数" style="width:110px;" value="<?= e($values['initial_lessons']) ?>">
                </div>
                <span class="se-hint">新接入系统的学员可直接填入剩余课时：保存后自动生成一笔「期初导入」充值（金额 0，不计入实收），余额立即生效。多门课的学员保存后到「学生充值」补录其余课程。</span>
            </div>
            <?php endif; ?>
        </div>

        <div class="se-card">
            <div class="se-card-title"><span>账号安全</span></div>

            <?php if (!$student): ?>
            <div class="se-field">
                <label class="se-label">初始密码 *</label>
                <input type="password" class="se-input" name="password" placeholder="请输入初始密码（至少6位）" required autocomplete="new-password">
            </div>
            <?php else: ?>
            <div class="se-field">
                <label class="se-label">新密码（留空不修改）</label>
                <input type="password" class="se-input" name="password" placeholder="请输入新密码（至少6位）" autocomplete="new-password">
            </div>
            <?php endif; ?>
        </div>

        <div class="se-footer">
            <a href="<?= e($listReturnUrl) ?>" class="se-btn-back">
                <i class="fa-solid fa-arrow-left"></i> 返回
            </a>
            <button type="submit" class="se-btn-save">
                <i class="fa-solid fa-floppy-disk"></i> 保存
            </button>
        </div>
    </form>
</div>

<?php admin_layout_footer(); ?>
