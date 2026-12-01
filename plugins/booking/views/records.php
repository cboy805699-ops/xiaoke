<?php /** @var array $rows @var array $fieldMap @var int $status @var int $page @var int $pages */ use App\Tenant\TenantResolver; use Plugin\booking\controllers\BookingController; ?>
<h1>预约记录</h1>
<p>
    <a href="<?= e(TenantResolver::url('/booking/records')) ?>" <?= $status === 0 ? 'style="font-weight:bold"' : '' ?>>全部</a>
    <?php foreach (BookingController::STATUSES as $s => $label): ?>
        | <a href="<?= e(TenantResolver::url('/booking/records?status=' . $s)) ?>" <?= $status === $s ? 'style="font-weight:bold"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
    | <a href="<?= e(TenantResolver::url('/booking')) ?>">表单字段</a>
</p>
<?php if ($rows === []): ?>
<p>暂无预约记录</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>ID</th><th>提交内容</th><th>状态</th><th>备注</th><th>提交时间</th><th>操作</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
        <td><?= (int)$r['id'] ?></td>
        <td>
            <?php foreach (json_decode((string)$r['form_data'], true) ?: [] as $k => $v): ?>
                <?php if ($v !== ''): ?><b><?= e($fieldMap[$k] ?? $k) ?>:</b> <?= e($v) ?><br><?php endif; ?>
            <?php endforeach; ?>
        </td>
        <td><?= e(BookingController::STATUSES[(int)$r['status']] ?? (string)$r['status']) ?></td>
        <td><?= e($r['remark'] ?: '-') ?></td>
        <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
        <td>
            <form method="post" action="<?= e(TenantResolver::url('/booking/records/status/' . $r['id'])) ?>" style="display:inline">
                <select name="new_status">
                    <?php foreach (BookingController::STATUSES as $s => $label): ?>
                    <option value="<?= $s ?>" <?= (int)$r['status'] === $s ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="remark" value="<?= e($r['remark']) ?>" placeholder="跟进备注" size="14">
                <button type="submit">更新</button>
            </form>
            <a href="<?= e(TenantResolver::url('/booking/records/delete/' . $r['id'])) ?>" onclick="return confirm('确认删除该记录？')">删除</a>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php for ($i = 1; $i <= $pages; $i++): ?>
        <?php if ($i === $page): ?><b><?= $i ?></b><?php else: ?><a href="<?= e(TenantResolver::url('/booking/records?page=' . $i . ($status > 0 ? '&status=' . $status : ''))) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</p>
<?php endif; ?>
