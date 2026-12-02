<?php
/**
 * 单页内容展示 — P10d 迁移自旧 pages/page_content.php。
 * key 白名单与回落由控制器处理；$content 已经 P10dService::richContent 清洗，直接输出不转义。
 */
require __DIR__ . '/_layout.php';

portal_layout_header($title, '', '/assets/portal/css/pages/page_content.css?v=pages-2');
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-file-alt"></i><?= e($title) ?>
        </div>
    </div>
</div>

<div class="page-content-card">
    <div class="page-content-body rich-content">
        <?= $content ?>
    </div>
</div>

<?php portal_layout_footer($activePage); ?>
