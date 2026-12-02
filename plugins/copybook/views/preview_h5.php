<?php
/**
 * 田字格字帖预览/打印（P10e 迁移自旧 pages/copybook_preview.php + templates/copybook_pages.php）
 * @var array $book
 * @var array $pages
 * @var int $pageCount
 * @var string $downloadUrl
 * @var string $pdfUrl
 * @var bool $isMp
 * @var callable $menuUrl
 * @var string $csrfToken
 * @var string $tenantSlug
 * @var string $activePage
 */
use App\Tenant\TenantResolver;
use Plugin\portal\PortalService;

require __DIR__ . '/../../portal/views/_layout.php';

portal_layout_header('字帖预览', 'copybook-print-page', '/assets/portal/css/pages/copybook.css?v=pages-8');

$backUrl = $menuUrl('index.php?action=copybook_print_list');
$siteName = PortalService::siteName();
if ($isMp) {
    // 小程序 web-view 内需要 jweixin 才能调 wx.miniProgram（跳原生保存页）
    echo '<script src="https://res.wx.qq.com/open/js/jweixin-1.6.0.js"></script>';
}
?>
<div class="copybook-toolbar no-print">
    <div class="copybook-toolbar-actions">
        <a href="<?= e($backUrl) ?>" class="copybook-btn copybook-btn-secondary"><i class="fa-solid fa-arrow-left"></i> 返回</a>
        <button type="button" class="copybook-btn copybook-btn-primary" onclick="printCopybook()"><i class="fa-solid fa-print"></i> 打印</button>
        <button type="button" class="copybook-btn copybook-btn-download" id="copybookPdfBtn" onclick="<?= $isMp ? 'mpSaveCopybook()' : 'downloadCopybookPdf()' ?>"><i class="fa-solid fa-<?= $isMp ? 'mobile-screen' : 'file-pdf' ?>"></i> <?= $isMp ? '保存到手机' : '下载PDF' ?></button>
        <?php if (!$isMp): ?>
        <button type="button" class="copybook-btn copybook-btn-download" id="copybookDownloadBtn" onclick="downloadCopybook()"><i class="fa-solid fa-download"></i> 下载图片</button>
        <?php endif; ?>
    </div>
</div>

<div class="copybook-preview-wrap">
    <div class="copybook-print-area">
        <?php foreach ($pages as $pageIndex => $pageRows): ?>
        <?php $pageCols = max(2, (int)($pageRows[0]['cols'] ?? ($book['cols'] ?? 10))); ?>
        <section class="copybook-a4-sheet" data-page="<?= $pageIndex + 1 ?>">
            <div class="copybook-sheet-inner">
                <div class="copybook-sheet-body">
                    <header class="copybook-sheet-header">
                        <div class="copybook-sheet-header-left">
                            <h1 class="copybook-sheet-title">每日一练</h1>
                            <div class="copybook-sheet-site"><?= e($siteName) ?></div>
                        </div>
                        <div class="copybook-sheet-header-right">
                            <!-- 新框架无二维码依赖：仅保留占位容器，不渲染二维码图片 -->
                            <div class="copybook-sheet-qr" aria-hidden="true"></div>
                        </div>
                    </header>
                    <div class="copybook-grid" style="--copybook-cols: <?= $pageCols ?>;">
                        <?php foreach ($pageRows as $row): ?>
                        <div class="copybook-grid-row">
                            <?php for ($c = 0; $c < $pageCols; $c++): ?>
                            <?php $guide = $c === 0 && !empty($row['guide']); ?>
                            <div class="tianzi-cell <?= $guide ? 'tianzi-cell-guide' : 'tianzi-cell-empty' ?>">
                                <div class="tianzi-grid-lines" aria-hidden="true">
                                    <span class="tianzi-line tianzi-line-h"></span>
                                    <span class="tianzi-line tianzi-line-v"></span>
                                    <span class="tianzi-line tianzi-line-d1"></span>
                                    <span class="tianzi-line tianzi-line-d2"></span>
                                </div>
                                <?php if ($guide): ?>
                                <span class="tianzi-char"><?= e($row['char']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endfor; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <footer class="copybook-sheet-footer">第 <?= $pageIndex + 1 ?> 页</footer>
            </div>
        </section>
        <?php endforeach; ?>
    </div>
</div>

<script>
window.COPYBOOK_EXPORT_CONFIG = {
    downloadUrl: <?= json_encode($downloadUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    pdfUrl: <?= json_encode($pdfUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    pageCount: <?= (int)$pageCount ?>
};
</script>
<script src="/assets/portal/js/copybook-export.js?v=3"></script>
<script>
function printCopybook() {
    window.print();
}

function downloadCopybook() {
    if (window.CopybookExport && typeof window.CopybookExport.downloadCopybook === 'function') {
        window.CopybookExport.downloadCopybook();
        return;
    }
    window.location.href = window.COPYBOOK_EXPORT_CONFIG.downloadUrl + '&page=1';
}

function downloadCopybookPdf() {
    window.location.href = window.COPYBOOK_EXPORT_CONFIG.pdfUrl;
}

<?php if ($isMp): ?>
var mpSaveBusy = false;
var MP_CSRF = <?= json_encode($csrfToken, JSON_UNESCAPED_UNICODE) ?>;
var MP_TICKET_URL = <?= json_encode(TenantResolver::url('mp/copybook/filesave-ticket'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
function mpSaveCopybook() {
    if (mpSaveBusy) return;
    var api = null;
    try { if (typeof wx !== 'undefined' && wx.miniProgram) api = wx.miniProgram; } catch (e) {}
    if (!api) {
        window.location.href = window.COPYBOOK_EXPORT_CONFIG.pdfUrl;
        return;
    }
    var btn = document.getElementById('copybookPdfBtn');
    if (btn) { btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> 准备中…'; }
    mpSaveBusy = true;
    var xhr = new XMLHttpRequest();
    xhr.open('POST', MP_TICKET_URL, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.setRequestHeader('X-CSRF-Token', MP_CSRF);
    xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) return;
        mpSaveBusy = false;
        var res = null;
        try { res = JSON.parse(xhr.responseText || '{}'); } catch (e) { res = null; }
        if (xhr.status !== 200 || !res || !res.success) {
            if (btn) { btn.innerHTML = '<i class="fa-solid fa-mobile-screen"></i> 保存到手机'; }
            alert((res && res.message) || '签发保存凭证失败，请重试');
            return;
        }
        var dlUrl = res.url || window.COPYBOOK_EXPORT_CONFIG.pdfUrl;
        var navigated = false;
        var fallback = function () {
            if (navigated) return;
            navigated = true;
            if (btn) { btn.innerHTML = '<i class="fa-solid fa-mobile-screen"></i> 保存到手机'; }
            // 小程序版本过旧没有下载页：退回网页内打开 PDF，避免点了没反应
            window.location.href = dlUrl;
        };
        api.navigateTo({
            url: '/pages/filedl/filedl?url=' + encodeURIComponent(dlUrl)
                + '&name=' + encodeURIComponent(res.name || <?= json_encode((string)($book['title'] ?? '字帖'), JSON_UNESCAPED_UNICODE) ?>)
                + '&kind=' + encodeURIComponent(res.kind || 'pdf'),
            success: function () { navigated = true; },
            fail: function () { fallback(); }
        });
        // 部分微信版本页面不存在时 success/fail 都不回调：超时兜底
        setTimeout(fallback, 2500);
    };
    xhr.send('id=' + encodeURIComponent(<?= (int)($book['id'] ?? 0) ?>));
}
<?php endif; ?>
</script>

<?php portal_layout_footer($activePage); ?>
