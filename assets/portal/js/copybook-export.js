(function (global) {
    'use strict';

    var config = global.COPYBOOK_EXPORT_CONFIG || {};

    function buildServerDownloadUrl(page) {
        var base = config.downloadUrl || 'index.php?action=copybook_download';
        var sep = base.indexOf('?') >= 0 ? '&' : '?';
        return base + sep + 'page=' + encodeURIComponent(page);
    }

    function showMobileDownloadPanel(pageCount) {
        var overlay = document.createElement('div');
        overlay.className = 'copybook-save-overlay';
        var links = '';
        for (var p = 1; p <= pageCount; p++) {
            links += '<a class="copybook-btn copybook-btn-primary copybook-download-link" href="'
                + buildServerDownloadUrl(p) + '" target="_blank" rel="noopener">下载第 ' + p + ' 页</a>';
        }
        overlay.innerHTML = ''
            + '<div class="copybook-save-dialog">'
            + '<h3>保存字帖图片</h3>'
            + '<p>请点击下方按钮下载 PNG 图片</p>'
            + '<div class="copybook-download-links">' + links + '</div>'
            + '<button type="button" class="copybook-btn copybook-btn-secondary">关闭</button>'
            + '</div>';
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay || e.target.tagName === 'BUTTON') {
                document.body.removeChild(overlay);
            }
        });
        document.body.appendChild(overlay);
    }

    function downloadCopybook() {
        var pageCount = parseInt(config.pageCount, 10) || 1;
        if (pageCount <= 1) {
            window.location.href = buildServerDownloadUrl(1);
            return;
        }
        showMobileDownloadPanel(pageCount);
    }

    global.CopybookExport = {
        downloadCopybook: downloadCopybook
    };
})(window);
