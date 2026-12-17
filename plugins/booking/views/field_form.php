<?php
/**
 * 添加/编辑表单字段（旧 pages/booking_form_edit.php 逐项复刻 · PARITY-R1 §1.2 批次 D）。
 * 结构对齐旧版：页头（右上「保存」触发 #submitBtn）→ 字段信息卡（错误 alert-danger /
 * 字段名称 + hint「用于表单提交时的字段标识」/ 字段标签 / 字段类型 8 种中文下拉 onchange
 * toggleOptions / 选项 textarea 按 select/radio/checkbox 显隐 + hint / 排序 / 必填 checkbox /
 * 状态 radio 启用·禁用 / 提交按钮「更新/添加」）。
 * 校验文案对齐旧版「请填写字段名称和标签」单条判空；name 正则与选项必填为新版增量校验（保留）。
 *
 * @var ?array $field @var array $errors @var array $values
 * @var array $types @var array $optionTypes @var string $action
 */
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$flash = \App\Auth\Session::get('flash');
if ($flash !== null) {
    \App\Auth\Session::forget('flash');
}

$isEdit = $field !== null;
$optionOn = in_array($values['field_type'], $optionTypes, true);
admin_layout_header($isEdit ? '编辑预约表单' : '新建预约表单', '教务', '', false);
?>
<style>
.bke-card{background:var(--xk-card-bg,#fff);border-radius:16px;padding:18px 16px;margin-top:12px;border:1px solid var(--xk-border,#e5e7eb)}
.bke-card-head{display:flex;align-items:center;gap:8px;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid var(--xk-border,#f0f2f7);font-size:15px;font-weight:600;color:var(--xk-text,#333)}
.bke-card-head i{width:28px;height:28px;border-radius:8px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:12px}
.bke-field{margin-bottom:16px}
.bke-field:last-child{margin-bottom:0}
.bke-label{display:block;margin-bottom:8px;font-size:13px;font-weight:500;color:var(--xk-text,#555)}
.bke-label .req{color:#e74a3b;margin-left:2px}
.bke-input,.bke-textarea,.bke-select{width:100%;box-sizing:border-box;border:1px solid #e4e8f0;border-radius:10px;padding:0 14px;font-size:14px;color:var(--xk-text,#333);background:#fafbfc;outline:none;font-family:inherit;transition:border-color .15s,background .15s,box-shadow .15s}
.bke-input,.bke-select{height:44px}
.bke-textarea{min-height:96px;padding:12px 14px;line-height:1.8;resize:vertical}
.bke-input:focus,.bke-textarea:focus,.bke-select:focus{border-color:var(--xk-primary);background:#fff;box-shadow:0 0 0 3px rgba(78,115,223,.1)}
.bke-hint{margin-top:6px;font-size:12px;color:var(--xk-muted,#999);line-height:1.5}
.bke-radio-group{display:flex;gap:10px}
.bke-radio-item{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:#555}
</style>

<div class="xk-page-head">
  <h1><i class="fa-solid fa-pen-to-square"></i>编辑预约表单</h1>
  <div class="xk-page-actions">
    <button type="submit" form="fieldForm" class="xk-btn xk-btn-primary xk-btn-sm"><i class="fa-solid fa-floppy-disk"></i> 保存</button>
  </div>
</div>

<?php admin_layout_flash($flash); ?>

<div class="bke-card">
  <div class="bke-card-head"><i class="fa-solid fa-file-lines"></i> 字段信息</div>

  <?php if ($errors !== []): ?>
  <div class="xk-flash error" style="margin-bottom:14px"><?php foreach ($errors as $err): ?><div><i class="fa-solid fa-circle-exclamation"></i> <?= e($err) ?></div><?php endforeach; ?></div>
  <?php endif; ?>

  <form method="post" action="<?= e($action) ?>" id="fieldForm">
    <?= Csrf::field() ?>
    <div class="bke-field">
      <label class="bke-label">归属校区</label>
      <div class="bke-hint" style="margin-top:0"><i class="fa-solid fa-location-dot"></i> <?= e($campusLabel) ?><?= $isEdit ? '（归属创建时确定，不可更改）' : '（新建字段落当前操作校区）' ?></div>
    </div>
    <div class="bke-field">
      <label class="bke-label" for="fieldNameInput">字段名称 <span class="req">*</span></label>
      <input type="text" class="bke-input" name="field_name" id="fieldNameInput"
             value="<?= e($values['field_name']) ?>" placeholder="英文字母，如 name, phone" required>
      <div class="bke-hint">用于表单提交时的字段标识</div>
    </div>

    <div class="bke-field">
      <label class="bke-label" for="fieldLabelInput">字段标签 <span class="req">*</span></label>
      <input type="text" class="bke-input" name="field_label" id="fieldLabelInput"
             value="<?= e($values['field_label']) ?>" placeholder="显示给用户看的名称，如 姓名" required>
    </div>

    <div class="bke-field">
      <label class="bke-label" for="field_type">字段类型</label>
      <select class="bke-select" name="field_type" id="field_type" onchange="toggleOptions()">
        <?php foreach ($types as $type => $label): ?>
        <option value="<?= e((string)$type) ?>" <?= $values['field_type'] === $type ? 'selected' : '' ?>><?= e((string)$label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="bke-field" id="options_group" style="<?= $optionOn ? '' : 'display: none;' ?>">
      <label class="bke-label" for="options">选项</label>
      <textarea class="bke-textarea" name="options" id="options" placeholder="每行一个选项"><?= e($values['options']) ?></textarea>
      <div class="bke-hint">用于下拉选择、单选、复选，每行一个选项</div>
    </div>

    <div class="bke-field">
      <label class="bke-label" for="sortInput">排序</label>
      <input type="number" class="bke-input" name="sort_order" id="sortInput" value="<?= (int)$values['sort_order'] ?>" min="0">
    </div>

    <div class="bke-field">
      <label class="bke-radio-item">
        <input type="checkbox" name="is_required" value="1" <?= $values['is_required'] === 1 ? 'checked' : '' ?>>
        <span>必填字段</span>
      </label>
    </div>

    <div class="bke-field">
      <label class="bke-label">状态</label>
      <div class="bke-radio-group">
        <label class="bke-radio-item">
          <input type="radio" name="status" value="1" <?= $values['status'] === 1 ? 'checked' : '' ?>>
          <span>启用</span>
        </label>
        <label class="bke-radio-item">
          <input type="radio" name="status" value="0" <?= $values['status'] === 0 ? 'checked' : '' ?>>
          <span>禁用</span>
        </label>
      </div>
    </div>

    <button type="submit" id="submitBtn" class="xk-btn xk-btn-primary" style="width:100%;justify-content:center">
      <?= $isEdit ? '更新' : '添加' ?>
    </button>
  </form>
</div>

<script>
function toggleOptions() {
    var type = document.getElementById('field_type').value;
    var optionsGroup = document.getElementById('options_group');
    if (type === 'select' || type === 'radio' || type === 'checkbox') {
        optionsGroup.style.display = 'block';
    } else {
        optionsGroup.style.display = 'none';
    }
}
</script>

<?php admin_layout_footer(); ?>
