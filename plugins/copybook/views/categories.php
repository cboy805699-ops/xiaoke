<?php
/**
 * 字库管理（旧 pages/copybook_char_library.php 逐项复刻 · PARITY-R1 §3.2 批次 C）。
 * 结构对齐旧版：页头（右上「字帖列表」返回）→ 分类 Tab（初级/中级/高级，badge 配色）→
 * 当前分类说明条（描述+当前共 N 字）→ 添加汉字卡（textarea 连续多个汉字，去重追加、sort 递增）→
 * 字库预览卡（格字+悬停删除×+confirm「删除该字？」；右上「清空字库」+confirm；底部完整字串行）。
 * 写操作均 POST+CSRF（旧版页内 csrfField 等价守卫）。
 *
 * @var array $categories @var ?array $active @var int $activeId
 * @var array $chars @var string $libraryText
 */
use App\Auth\Session;
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$flash = Session::get('flash');
if ($flash !== null) {
    Session::forget('flash');
}

// 分类 Tab badge 配色（旧 getCopybookCategoryBadgeClass：primary 绿 / middle 蓝 / advanced 红）
function cbeCatTabClass(string $slug): string
{
    return match ($slug) {
        'primary' => ' cbe-cat-primary',
        'middle' => ' cbe-cat-middle',
        'advanced' => ' cbe-cat-advanced',
        default => '',
    };
}
admin_layout_header('字库管理', '教务', '', false);
?>
<style>
.cbl-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
.cbl-tab{display:inline-flex;align-items:center;padding:8px 14px;border-radius:999px;background:var(--xk-card-bg,#fff);color:#666;font-size:13px;text-decoration:none;border:1px solid #e8ecf4;box-shadow:0 1px 4px rgba(0,0,0,.04)}
.cbl-tab.active{background:var(--xk-primary);color:#fff;border-color:var(--xk-primary)}
.cbl-tab.cbe-cat-primary.active{background:var(--xk-success);border-color:var(--xk-success)}
.cbl-tab.cbe-cat-middle.active{background:var(--xk-primary-hover);border-color:var(--xk-primary-hover)}
.cbl-tab.cbe-cat-advanced.active{background:#e74a3b;border-color:#e74a3b}
.cbl-tip{display:flex;align-items:flex-start;gap:10px;padding:12px 14px;margin-top:12px;border-radius:12px;background:linear-gradient(135deg,#f8faff 0%,#eef2ff 100%);border:1px solid rgba(78,115,223,.12);font-size:13px;color:#5a6b8c;line-height:1.6}
.cbl-tip i{color:var(--xk-primary);margin-top:2px;flex-shrink:0}
.cbl-card{background:var(--xk-card-bg,#fff);border-radius:16px;padding:18px 16px;margin-top:12px;border:1px solid var(--xk-border,#e5e7eb)}
.cbl-card-head{display:flex;align-items:center;gap:8px;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid var(--xk-border,#f0f2f7);font-size:15px;font-weight:600;color:var(--xk-text,#333)}
.cbl-card-head i{width:28px;height:28px;border-radius:8px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:12px}
.cbl-card-head .cbl-head-form{margin-left:auto}
.cbl-label{display:block;margin-bottom:8px;font-size:13px;font-weight:500;color:var(--xk-text,#555)}
.cbl-textarea{width:100%;box-sizing:border-box;border:1px solid #e4e8f0;border-radius:10px;padding:12px 14px;font-size:14px;color:var(--xk-text,#333);background:#fafbfc;outline:none;font-family:inherit;min-height:96px;line-height:1.8;resize:vertical;font-family:'KaiTi','楷体','STKaiti',serif}
.cbl-textarea:focus{border-color:var(--xk-primary);background:#fff;box-shadow:0 0 0 3px rgba(78,115,223,.1)}
.cbl-grid{display:flex;flex-wrap:wrap;gap:8px}
.cbl-item{position:relative;width:44px;height:44px;border:1px solid #ddd;border-radius:8px;background:#fff;display:flex;align-items:center;justify-content:center}
.cbl-hanzi{font-size:22px;color:#222;font-family:'KaiTi','楷体','STKaiti',serif}
.cbl-del{position:absolute;top:-6px;right:-6px;width:18px;height:18px;border:none;border-radius:50%;background:#e74a3b;color:#fff;font-size:12px;line-height:1;cursor:pointer;padding:0;display:none}
.cbl-item:hover .cbl-del{display:block}
.cbl-empty{padding:24px 0;text-align:center;color:var(--xk-muted,#94a3b8);font-size:13px}
.cbl-full{margin-top:12px;font-size:12px;color:var(--xk-muted,#999);line-height:1.5;word-break:break-all}
.cbe-action-btn{display:inline-flex;align-items:center;justify-content:center;padding:7px 14px;background:#f4f6fb;color:#555;border:none;border-radius:8px;font-size:13px;cursor:pointer;text-decoration:none;transition:background .15s,color .15s}
.cbe-action-btn:hover{background:#e74a3b;color:#fff}
</style>

<div class="xk-page-head">
  <h1><i class="fa-solid fa-book"></i>字库管理</h1>
  <div class="xk-page-actions">
    <a href="<?= e(TenantResolver::url('copybook')) ?>" class="xk-btn xk-btn-ghost xk-btn-sm"><i class="fa-solid fa-list"></i> 字帖列表</a>
  </div>
</div>

<?php admin_layout_flash($flash); ?>

<?php if ($active !== null): ?>
<div class="cbl-tabs">
  <?php foreach ($categories as $cat): ?>
  <a href="<?= e(TenantResolver::url('copybook/categories', ['category_id' => (int)$cat['id']])) ?>"
     class="cbl-tab<?= (int)$cat['id'] === $activeId ? ' active' : '' ?><?= cbeCatTabClass((string)($cat['slug'] ?? '')) ?>"><?= e((string)$cat['name']) ?></a>
  <?php endforeach; ?>
</div>

<div class="cbl-tip">
  <i class="fa-solid fa-circle-info"></i>
  <div>
    <strong><?= e((string)$active['name']) ?></strong>
    <?= e((string)($active['description'] ?? '')) ?>
    · 当前共 <strong><?= count($chars) ?></strong> 字
  </div>
</div>

<div class="cbl-card">
  <div class="cbl-card-head"><i class="fa-solid fa-plus"></i> 添加汉字</div>
  <form method="post" action="<?= e(TenantResolver::url('copybook/categories/add')) ?>">
    <?= Csrf::field() ?>
    <input type="hidden" name="category_id" value="<?= $activeId ?>">
    <div class="cbl-field" style="margin-bottom:12px">
      <label class="cbl-label" for="hanziInput">输入汉字（可连续输入多个）</label>
      <textarea class="cbl-textarea" name="hanzi" id="hanziInput" rows="3"
                placeholder="例如：天地人日月" required></textarea>
    </div>
    <button type="submit" class="xk-btn xk-btn-primary"><i class="fa-solid fa-plus"></i> 添加到字库</button>
  </form>
</div>

<div class="cbl-card">
  <div class="cbl-card-head">
    <i class="fa-solid fa-table-cells"></i> 字库预览
    <?php if ($chars !== []): ?>
    <form class="cbl-head-form" method="post" action="<?= e(TenantResolver::url('copybook/categories/clear')) ?>"
          onsubmit="return confirm('确定清空该分类全部汉字？');">
      <?= Csrf::field() ?>
      <input type="hidden" name="category_id" value="<?= $activeId ?>">
      <button type="submit" class="cbe-action-btn" style="background:#fdecea;color:#e74a3b"><i class="fa-solid fa-broom"></i> 清空字库</button>
    </form>
    <?php endif; ?>
  </div>

  <?php if ($chars === []): ?>
  <div class="cbl-empty">该分类暂无汉字，请上方添加</div>
  <?php else: ?>
  <div class="cbl-grid">
    <?php foreach ($chars as $charId => $hanzi): ?>
    <div class="cbl-item">
      <span class="cbl-hanzi"><?= e((string)$hanzi) ?></span>
      <form method="post" action="<?= e(TenantResolver::url('copybook/categories/delete/' . (int)$charId)) ?>"
            onsubmit="return confirm('删除该字？');">
        <?= Csrf::field() ?>
        <input type="hidden" name="category_id" value="<?= $activeId ?>">
        <button type="submit" class="cbl-del" title="删除">&times;</button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="cbl-full">完整字串：<?= e($libraryText) ?></div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php admin_layout_footer(); ?>
