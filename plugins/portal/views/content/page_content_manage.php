<?php

/**
 * 单页内容管理（P11e，等价旧 page_content_manage.php；F2 本批接 KindEditor）
 * @var array $pageContents
 * @var string $editKey
 * @var array|null $editPage
 * @var array $defaultTitles
 * @var string $error
 * @var string $formUrl
 * @var string $listUrl
 * @var string $previewBase
 */
require_once __DIR__ . '/../_admin_layout.php';
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/pages/page_content_manage.css
   page-card 列表 + form-card 编辑表单形态回退；KindEditor（F2）契约不动。 */
admin_layout_header('单页管理', '内容', \App\Tenant\TenantResolver::url('portal/home'), false);
$e = 'htmlspecialchars';
?>
<style>
/* 旧 css/pages/page_content_manage.css token 化等价实现 */
.page-card { background: var(--xk-surface); border-radius: 10px; padding: 15px; margin-bottom: 10px; box-shadow: var(--xk-shadow); border: 1px solid var(--xk-border); }
.page-header-row { display: flex; align-items: center; margin-bottom: 12px; }
.page-icon-round { width: 40px; height: 40px; border-radius: 50%; background: linear-gradient(135deg, var(--xk-primary-hover) 0%, var(--xk-brand-deep) 100%); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 16px; margin-right: 12px; flex-shrink: 0; }
.page-info { flex: 1; }
.page-name { font-size: 15px; font-weight: bold; color: var(--xk-text); margin-bottom: 4px; }
.page-meta { font-size: 12px; color: var(--xk-text-3); }
.page-actions { display: flex; gap: 8px; justify-content: flex-end; }
.pc-action-btn { padding: 8px 16px; background: #f8f9fa; color: var(--xk-text-2); border: none; border-radius: 6px; font-size: 13px; cursor: pointer; text-decoration: none; display: inline-block; }
.pc-action-btn:hover { background: #e9ecef; text-decoration: none; }
.pc-action-btn.primary { background: var(--xk-primary-hover); color: #fff; }
.pc-action-btn.primary:hover { background: var(--xk-primary-active); color: #fff; }
.pc-form-card { background: var(--xk-surface); border-radius: 10px; padding: 20px; box-shadow: var(--xk-shadow); border: 1px solid var(--xk-border); margin-bottom: 15px; }
.pc-form-title { font-size: 15px; font-weight: bold; color: var(--xk-text); margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid var(--xk-border); }
.pc-form-item { margin-bottom: 15px; }
.pc-form-label { display: block; margin-bottom: 8px; font-size: 13px; color: var(--xk-text-2); }
.pc-form-input { width: 100%; height: 42px; border: 1px solid var(--xk-border); border-radius: 8px; padding: 0 12px; font-size: 14px; outline: none; box-sizing: border-box; color: var(--xk-text); }
.pc-form-input:focus { border-color: var(--xk-primary); box-shadow: var(--xk-focus-ring); }
.pc-form-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }
</style>
<?php if ($error !== ''): ?>
    <div class="flash error"><?= $e($error) ?></div>
<?php endif; ?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-file-lines"></i>单页管理</div>
        <div class="page-title-actions">
            <a href="<?= $e(\App\Tenant\TenantResolver::url('portal/home')) ?>" class="xk-link-btn"><i class="fa-solid fa-arrow-left"></i> 返回</a>
        </div>
    </div>
</div>
<?php if ($editPage): ?>
    <div class="pc-form-card">
        <div class="pc-form-title">编辑 - <?= $e($defaultTitles[$editKey] ?? $editPage['title']) ?></div>
        <form method="post" action="<?= $e($formUrl) ?>" id="pageForm">
            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
            <input type="hidden" name="page_key" value="<?= $e($editPage['page_key']) ?>">
            <div class="pc-form-item">
                <label class="pc-form-label">页面标题 *</label>
                <input type="text" class="pc-form-input" name="title" value="<?= $e($editPage['title']) ?>" placeholder="请输入页面标题" required>
            </div>
            <div class="pc-form-item">
                <label class="pc-form-label">页面内容 *</label>
                <textarea class="kindeditor-field" id="pageContent" name="content" placeholder="请输入页面内容" style="min-height:240px;width:100%;border:1px solid var(--xk-border);border-radius:8px;padding:12px;font-size:14px;box-sizing:border-box"><?= $e($editPage['content']) ?></textarea>
            </div>
            <div class="pc-form-actions">
                <button type="button" class="pc-action-btn" onclick="location.href='<?= $e($listUrl) ?>'">取消</button>
                <button type="submit" class="pc-action-btn primary">保存</button>
            </div>
        </form>
    </div>
    <?php
    // F2：KindEditor 编辑器（等价旧 templates/kindeditor_assets.php；资源已复制到 /assets/kindeditor）
    $editorFieldId = 'pageContent';
    $editorFormId = 'pageForm';
    $editorHeight = '360px';
    include __DIR__ . '/_kindeditor_assets.php';
    ?>
<?php else: ?>
    <?php foreach ($pageContents as $page): ?>
    <div class="page-card">
        <div class="page-header-row">
            <div class="page-icon-round">
                <i class="fa-solid <?= $page['page_key'] === 'about' ? 'fa-info-circle' : ($page['page_key'] === 'pricing' ? 'fa-dollar-sign' : 'fa-phone') ?>"></i>
            </div>
            <div class="page-info">
                <div class="page-name"><?= $e($page['title']) ?> <span class="muted" style="font-size:12px">(<?= $e($page['page_key']) ?>)</span></div>
                <div class="page-meta">更新时间：<?= $e(substr((string)$page['updated_at'], 0, 16)) ?></div>
            </div>
            <div class="page-actions">
                <a href="<?= $e($previewBase . '/' . rawurlencode((string)$page['page_key'])) ?>" target="_blank" class="pc-action-btn">预览</a>
                <a href="<?= $e($listUrl . '?key=' . rawurlencode((string)$page['page_key'])) ?>" class="pc-action-btn primary">编辑</a>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php admin_layout_footer(); ?>
