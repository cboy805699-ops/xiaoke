<?php /** @var array|null $item @var array $errors @var array $values @var string $action */ ?>
<h1><?= $item === null ? '新建新闻' : '编辑新闻' ?></h1>
<?php foreach ($errors as $msg): ?>
<p style="color:#c00"><?= e($msg) ?></p>
<?php endforeach; ?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
    <p>标题 *：<input type="text" name="title" value="<?= e($values['title']) ?>" size="60"></p>
    <p>摘要：<textarea name="summary" rows="2" cols="60"><?= e($values['summary']) ?></textarea></p>
    <p>内容 *：<textarea name="content" rows="10" cols="60"><?= e($values['content']) ?></textarea></p>
    <p>封面图 URL：<input type="text" name="cover_image" value="<?= e($values['cover_image']) ?>" size="60" placeholder="https://... 或 /uploads/..."></p>
    <p>或上传封面图（F2，优先于 URL）：<input type="file" name="cover_image" accept="image/*"></p>
    <p>作者：<input type="text" name="author" value="<?= e($values['author']) ?>"></p>
    <p>状态：
        <select name="status">
            <option value="1" <?= $values['status'] === 1 ? 'selected' : '' ?>>发布</option>
            <option value="0" <?= $values['status'] === 0 ? 'selected' : '' ?>>草稿</option>
        </select>
    </p>
    <p><button type="submit">保存</button> <a href="<?= e(App\Tenant\TenantResolver::url('/news')) ?>">返回列表</a></p>
</form>
