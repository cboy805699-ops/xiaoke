<?php
/**
 * 学生端字帖打印列表（P10e 迁移自旧 pages/copybook_print_list.php）
 * @var array $rows
 * @var callable $menuUrl
 * @var callable $fileUrl
 * @var bool $isStudent
 * @var callable $formatDate
 * @var bool $isMp
 * @var string $activePage
 */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';

portal_layout_header('字帖打印', '', '/assets/portal/css/pages/copybook.css?v=pages-8');

$inWeChat = $isMp || stripos((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'MicroMessenger') !== false;
if ($isMp) {
    echo '<script src="https://res.wx.qq.com/open/js/jweixin-1.6.0.js"></script>';
}
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-print"></i> 字帖打印</div>
    </div>
</div>

<div class="copybook-list-page">
    <?php if (empty($rows)): ?>
    <div class="copybook-empty">
        <div class="copybook-empty-visual">
            <div class="copybook-empty-grid">
                <div class="copybook-empty-cell copybook-empty-cell-guide">字</div>
                <div class="copybook-empty-cell"></div>
                <div class="copybook-empty-cell"></div>
                <div class="copybook-empty-cell"></div>
                <div class="copybook-empty-cell"></div>
                <div class="copybook-empty-cell"></div>
                <div class="copybook-empty-cell"></div>
                <div class="copybook-empty-cell"></div>
                <div class="copybook-empty-cell"></div>
            </div>
            <div class="copybook-empty-icon"><i class="fa-solid fa-print"></i></div>
        </div>
        <div class="copybook-empty-title">暂无可用字帖</div>
        <div class="copybook-empty-desc">管理员尚未发布字帖<br>发布后即可在此预览、打印或下载</div>
    </div>
    <?php else: ?>
    <?php foreach ($rows as $item): ?>
    <?php
    $isFile = (int)($item['type'] ?? 1) === 2 && trim((string)($item['file_path'] ?? '')) !== '';
    $rawPath = (string)($item['file_path'] ?? '');
    $urlPath = parse_url($rawPath, PHP_URL_PATH);
    $fileExt = strtolower(pathinfo(is_string($urlPath) && $urlPath !== '' ? $urlPath : $rawPath, PATHINFO_EXTENSION));
    if ($fileExt === 'jpeg') {
        $fileExt = 'jpg';
    }
    $viewUrl = $menuUrl('index.php?action=copybook_' . ($isFile ? 'view' : 'preview') . '&id=' . (int)$item['id']);
    ?>
    <?php if ($isFile): ?>
    <div class="copybook-list-card">
        <a href="<?= e($viewUrl) ?>" class="copybook-list-hit">
            <div class="copybook-list-icon"><?= e(mb_substr((string)($item['preset_char'] ?? ''), 0, 1, 'UTF-8')) ?></div>
            <div class="copybook-list-main">
                <div class="copybook-list-title"><?= e($item['title'] ?? '') ?></div>
                <div class="copybook-list-meta"><?= $fileExt === 'pdf' ? 'PDF 字帖' : '图片字帖' ?> · 可在线预览</div>
            </div>
        </a>
        <div class="copybook-list-actions">
            <a href="<?= e($viewUrl) ?>" class="copybook-mini-btn copybook-mini-btn-primary"><i class="fa-solid fa-eye"></i> 预览</a>
            <?php if ($isMp): ?>
            <button type="button" class="copybook-mini-btn" style="border:0;font-family:inherit;cursor:pointer;" data-fallback="<?= e($fileUrl($item)) ?>" onclick="mpDownloadCopybook(<?= (int)$item['id'] ?>, this)"><i class="fa-solid fa-download"></i> 下载</button>
            <?php elseif (!$inWeChat): ?>
            <a href="<?= e($fileUrl($item)) ?>" class="copybook-mini-btn" download><i class="fa-solid fa-download"></i> 下载</a>
            <?php endif; ?>
        </div>
    </div>
    <?php else: ?>
    <a href="<?= e($viewUrl) ?>" class="copybook-list-card">
        <div class="copybook-list-icon"><?= e(mb_substr((string)($item['preset_char'] ?? ''), 0, 1, 'UTF-8')) ?></div>
        <div class="copybook-list-main">
            <div class="copybook-list-title"><?= e($item['title'] ?? '') ?></div>
            <div class="copybook-list-meta">
                田字格
                · 每行 <?= (int)($item['cols'] ?? 10) ?> 格
                · 可预览/打印/下载
            </div>
        </div>
        <i class="fa-solid fa-chevron-right" style="color:#ccc;"></i>
    </a>
    <?php endif; ?>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if ($isMp): ?>
<script>
// 小程序内下载：换一次性票据 → 跳原生页 pages/filedl（wx.downloadFile + wx.openDocument）
(function () {
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var ticketUrl = <?= json_encode(TenantResolver::url('mp/copybook/filesave-ticket'), JSON_UNESCAPED_UNICODE) ?>;
    var busy = false;

    window.mpDownloadCopybook = function (id, btn) {
        if (busy) return;
        var api = null;
        try { if (typeof wx !== 'undefined' && wx.miniProgram) api = wx.miniProgram; } catch (e) {}
        // 拿不到小程序 API（JSSDK 未加载 / 普通浏览器）：直接走网页下载
        if (!api) {
            window.location.href = btn ? btn.getAttribute('data-fallback') : '';
            return;
        }

        busy = true;
        var html = btn ? btn.innerHTML : '';
        if (btn) btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> 准备';
        var restore = function () { busy = false; if (btn) btn.innerHTML = html; };

        var xhr = new XMLHttpRequest();
        xhr.open('POST', ticketUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.setRequestHeader('X-CSRF-Token', csrf);
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) return;
            restore();
            var res = null;
            try { res = JSON.parse(xhr.responseText || '{}'); } catch (e) {}
            if (xhr.status !== 200 || !res || !res.success || !res.url) {
                alert((res && res.message) || '获取下载地址失败，请重试');
                return;
            }
            api.navigateTo({
                url: '/pages/filedl/filedl?url=' + encodeURIComponent(res.url)
                    + '&name=' + encodeURIComponent(res.name || '')
                    + '&kind=' + encodeURIComponent(res.kind || 'pdf'),
                fail: function () {
                    alert('小程序还不是最新版本，下载页暂时打不开。请更新小程序后再试。');
                }
            });
        };
        xhr.send('id=' + encodeURIComponent(id));
    };
})();
</script>
<?php endif; ?>

<?php portal_layout_footer($activePage); ?>
