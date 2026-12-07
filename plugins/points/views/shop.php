<?php
/** @var array $products @var int $balance */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';
portal_layout_header('积分商城', 'page-points', '/assets/portal/css/points-pages.css?v=20261207');
?>
<div class="pts-page">
    <section class="pts-hero">
        <div class="pts-hero-label"><i class="fa-solid fa-star"></i> 我的积分</div>
        <div class="pts-hero-balance"><?= (int)$balance ?><small>分</small></div>
        <a class="pts-hero-link" href="<?= e(TenantResolver::url('/points/mine')) ?>">查看积分明细 <i class="fa-solid fa-chevron-right"></i></a>
    </section>

    <section class="pts-section">
        <h2 class="pts-section-title"><i class="fa-solid fa-gift"></i> 可兑换商品</h2>
        <?php if ($products === []): ?>
        <div class="pts-empty"><i class="fa-regular fa-face-frown"></i><p>暂无可兑换商品</p></div>
        <?php else: ?>
        <div class="pts-grid">
            <?php foreach ($products as $p): ?>
            <?php
                $out = (int)$p['stock'] <= 0;
                $poor = !$out && (int)$balance < (int)$p['points'];
            ?>
            <article class="pts-card">
                <div class="pts-card-cover">
                    <?php if ((string)$p['image_path'] !== ''): ?>
                        <img src="<?= e($p['image_path']) ?>" alt="<?= e($p['name']) ?>">
                    <?php else: ?>
                        <i class="fa-solid fa-gift"></i>
                    <?php endif; ?>
                </div>
                <div class="pts-card-body">
                    <h3 class="pts-card-name"><?= e($p['name']) ?></h3>
                    <div class="pts-card-meta">
                        <span class="pts-cost"><?= (int)$p['points'] ?> 分</span>
                        <span class="pts-stock <?= $out ? 'is-out' : '' ?>"><?= $out ? '暂无库存' : '库存 ' . (int)$p['stock'] ?></span>
                    </div>
                    <?php if ($out || $poor): ?>
                        <div class="pts-card-tip"><?= $out ? '暂无库存' : '积分不足（差 ' . ((int)$p['points'] - (int)$balance) . ' 分）' ?></div>
                    <?php else: ?>
                    <form method="post" action="<?= e(TenantResolver::url('/points/shop/exchange/' . $p['id'])) ?>"
                          onsubmit="return confirm('确认用 <?= (int)$p['points'] ?> 积分兑换「<?= e($p['name']) ?>」？')">
                        <button class="pts-exchange" type="submit">立即兑换</button>
                    </form>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</div>
<?php portal_layout_footer('points_shop'); ?>
