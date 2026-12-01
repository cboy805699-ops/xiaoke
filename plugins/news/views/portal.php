<?php /** @var array $rows @var int $page @var int $pages */ use App\Tenant\TenantResolver; ?>
<h1>机构动态</h1>
<?php if ($rows === []): ?>
<p>暂无新闻</p>
<?php else: ?>
<ul>
    <?php foreach ($rows as $n): ?>
    <li>
        <?= (int)$n['is_top'] === 1 ? '【置顶】' : '' ?>
        <a href="<?= e(TenantResolver::url('/news/view/' . $n['id'])) ?>"><?= e($n['title']) ?></a>
        <small><?= e(substr((string)($n['published_at'] ?: $n['created_at']), 0, 10)) ?> · 浏览 <?= (int)$n['view_count'] ?></small>
        <?php if ($n['summary'] !== ''): ?><br><small><?= e(mb_substr($n['summary'], 0, 60)) ?></small><?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php for ($i = 1; $i <= $pages; $i++): ?>
        <?php if ($i === $page): ?><b><?= $i ?></b><?php else: ?><a href="<?= e(TenantResolver::url('/news/portal?page=' . $i)) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</p>
<?php endif; ?>
