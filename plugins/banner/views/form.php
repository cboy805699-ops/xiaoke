<?php /** @var array|null $item @var array $errors @var array $values @var string $action */ ?>
<h1><?= $item === null ? '新建轮播' : '编辑轮播' ?></h1>
<?php foreach ($errors as $msg): ?>
<p style="color:#c00"><?= e($msg) ?></p>
<?php endforeach; ?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
    <p>标题 *：<input type="text" name="title" value="<?= e($values['title']) ?>" size="50"></p>
    <p>描述：<textarea name="description" rows="2" cols="50"><?= e($values['description']) ?></textarea></p>
    <p>图片 URL *：<input type="text" name="image_path" value="<?= e($values['image_path']) ?>" size="60" placeholder="https://... 或 /uploads/..."></p>
    <p>或上传图片（F2，优先于 URL）：<input type="file" name="image" accept="image/*"></p>
    <p>跳转链接：<input type="text" name="link_url" value="<?= e($values['link_url']) ?>" size="60" placeholder="https://... 或站内路径（可选）"></p>
    <p>排序值：<input type="number" name="sort_order" value="<?= (int)$values['sort_order'] ?>" min="0"> <small>数字越小越靠前</small></p>
    <p>状态：
        <select name="status">
            <option value="1" <?= $values['status'] === 1 ? 'selected' : '' ?>>显示</option>
            <option value="0" <?= $values['status'] === 0 ? 'selected' : '' ?>>隐藏</option>
        </select>
    </p>
    <p><button type="submit">保存</button> <a href="<?= e(App\Tenant\TenantResolver::url('/banner')) ?>">返回列表</a></p>
</form>
