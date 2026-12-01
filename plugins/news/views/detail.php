<?php /** @var array $item @var array $comments */ ?>
<h1><?= e($item['title']) ?></h1>
<p>
    <small>
        <?= e($item['author'] ?: '机构发布') ?> ·
        <?= e(substr((string)($item['published_at'] ?: $item['created_at']), 0, 16)) ?> ·
        浏览 <?= (int)$item['view_count'] + 1 ?> ·
        赞 <?= (int)$item['like_count'] ?> · 花 <?= (int)$item['flower_count'] ?>
    </small>
</p>
<?php if ($item['cover_image'] !== ''): ?>
<p><img src="<?= e($item['cover_image']) ?>" alt="封面" style="max-width:100%"></p>
<?php endif; ?>
<div><?= nl2br(e($item['content'])) ?></div>
<hr>
<h3>评论（<?= count($comments) ?>）</h3>
<?php if ($comments === []): ?>
<p>暂无评论</p>
<?php else: ?>
<ul>
    <?php foreach ($comments as $c): ?>
    <li>
        <b><?= e($c['nickname']) ?></b>：
        <?= e($c['content']) ?>
        <small><?= e(substr((string)$c['created_at'], 0, 16)) ?> · 赞 <?= (int)$c['like_count'] ?> · 花 <?= (int)$c['flower_count'] ?></small>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<p><a href="<?= e(App\Tenant\TenantResolver::url('/news/portal')) ?>">返回列表</a></p>
