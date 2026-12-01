<?php /** @var array|null $field @var array $errors @var array $values @var array $types @var array $optionTypes @var string $action */ ?>
<h1><?= $field === null ? '新建字段' : '编辑字段' ?></h1>
<?php foreach ($errors as $msg): ?>
<p style="color:#c00"><?= e($msg) ?></p>
<?php endforeach; ?>
<form method="post" action="<?= e($action) ?>">
    <p>字段名 *：<input type="text" name="field_name" value="<?= e($values['field_name']) ?>" pattern="[a-zA-Z_][a-zA-Z0-9_]*" placeholder="英文字母，如 name、phone"> <small>存入预约记录的键名</small></p>
    <p>显示名称 *：<input type="text" name="field_label" value="<?= e($values['field_label']) ?>" placeholder="如 姓名"></p>
    <p>类型 *：
        <select name="field_type">
            <?php foreach ($types as $t): ?>
            <option value="<?= e($t) ?>" <?= $values['field_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
        </select>
        <small>select/radio/checkbox 需填写选项</small>
    </p>
    <p>选项（每行一个）：<textarea name="options" rows="3" cols="40"><?= e($values['options']) ?></textarea></p>
    <p>排序值：<input type="number" name="sort_order" value="<?= (int)$values['sort_order'] ?>" min="0"></p>
    <p><label><input type="checkbox" name="is_required" value="1" <?= $values['is_required'] === 1 ? 'checked' : '' ?>> 必填</label></p>
    <p>状态：
        <label><input type="radio" name="status" value="1" <?= $values['status'] === 1 ? 'checked' : '' ?>> 启用</label>
        <label><input type="radio" name="status" value="0" <?= $values['status'] === 0 ? 'checked' : '' ?>> 停用</label>
    </p>
    <p><button type="submit">保存</button> <a href="<?= e(App\Tenant\TenantResolver::url('/booking')) ?>">返回</a></p>
</form>
