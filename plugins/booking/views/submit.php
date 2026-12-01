<?php /** @var array $fields @var array $formData @var array $errors */ use App\Tenant\TenantResolver; ?>
<h1>预约试听</h1>
<?php foreach ($errors as $msg): ?>
<p style="color:#c00"><?= e($msg) ?></p>
<?php endforeach; ?>
<form method="post" action="<?= e(TenantResolver::url('/booking/submit')) ?>">
    <?php foreach ($fields as $f): ?>
    <p>
        <b><?= e($f['field_label']) ?></b><?= (int)$f['is_required'] === 1 ? ' *' : '' ?><br>
        <?php $val = (string)($formData[$f['field_name']] ?? ''); ?>
        <?php if ($f['field_type'] === 'textarea'): ?>
            <textarea name="<?= e($f['field_name']) ?>" rows="3" cols="40"><?= e($val) ?></textarea>
        <?php elseif (in_array($f['field_type'], ['select', 'radio'], true)): ?>
            <?php $opts = array_filter(array_map('trim', explode("\n", (string)$f['options']))); ?>
            <?php foreach ($opts as $opt): ?>
                <label style="margin-right:12px">
                    <input type="<?= e($f['field_type'] === 'select' ? 'radio' : $f['field_type']) ?>"
                           name="<?= e($f['field_name']) ?>" value="<?= e($opt) ?>" <?= $val === $opt ? 'checked' : '' ?>>
                    <?= e($opt) ?>
                </label>
            <?php endforeach; ?>
        <?php elseif ($f['field_type'] === 'checkbox'): ?>
            <?php $opts = array_filter(array_map('trim', explode("\n", (string)$f['options']))); ?>
            <?php $vals = array_filter(array_map('trim', explode(',', $val))); ?>
            <?php foreach ($opts as $opt): ?>
                <label style="margin-right:12px">
                    <input type="checkbox" name="<?= e($f['field_name']) ?>[]" value="<?= e($opt) ?>" <?= in_array($opt, $vals, true) ? 'checked' : '' ?>>
                    <?= e($opt) ?>
                </label>
            <?php endforeach; ?>
        <?php else: ?>
            <input type="<?= e(in_array($f['field_type'], ['number', 'date'], true) ? $f['field_type'] : 'text') ?>"
                   name="<?= e($f['field_name']) ?>" value="<?= e($val) ?>">
        <?php endif; ?>
    </p>
    <?php endforeach; ?>
    <p><button type="submit">提交预约</button></p>
</form>
