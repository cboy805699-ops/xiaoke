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
admin_layout_header('单页管理', '内容', \App\Tenant\TenantResolver::url('portal/home'));
$e = 'htmlspecialchars';
?>
<?php if ($error !== ''): ?>
    <div class="flash error"><?= $e($error) ?></div>
<?php endif; ?>
<?php if ($editPage): ?>
    <div class="panel">
        <h3 style="margin-top:0">编辑 - <?= $e($defaultTitles[$editKey] ?? $editPage['title']) ?></h3>
        <form method="post" action="<?= $e($formUrl) ?>" id="pageForm">
            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
            <input type="hidden" name="page_key" value="<?= $e($editPage['page_key']) ?>">
            <div class="row" style="flex-direction:column;align-items:stretch">
                <label>页面标题 *</label>
                <input type="text" name="title" value="<?= $e($editPage['title']) ?>" placeholder="请输入页面标题" required>
            </div>
            <div class="row" style="flex-direction:column;align-items:stretch">
                <label>页面内容 *</label>
                <textarea class="kindeditor-field" id="pageContent" name="content" placeholder="请输入页面内容" style="min-height:240px"><?= $e($editPage['content']) ?></textarea>
            </div>
            <div class="row">
                <button type="button" class="gray" onclick="location.href='<?= $e($listUrl) ?>'">取消</button>
                <button type="submit">保存</button>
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
    <div class="panel">
        <table>
            <tr><th>页面</th><th>更新时间</th><th class="no-print">操作</th></tr>
            <?php foreach ($pageContents as $page): ?>
                <tr>
                    <td><?= $e($page['title']) ?> <span class="muted">(<?= $e($page['page_key']) ?>)</span></td>
                    <td class="muted"><?= $e(substr((string)$page['updated_at'], 0, 16)) ?></td>
                    <td class="no-print">
                        <a href="<?= $e($previewBase . '/' . rawurlencode((string)$page['page_key'])) ?>" target="_blank">预览</a>
                        <a href="<?= $e($listUrl . '?key=' . rawurlencode((string)$page['page_key'])) ?>">编辑</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
<?php endif; ?>
<?php admin_layout_footer(); ?>
