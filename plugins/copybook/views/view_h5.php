<?php
/**
 * 上传字帖（PDF / 图片）在线预览（P10e 迁移自旧 pages/copybook_view.php）
 * 小程序 web-view 内无法内联打开 PDF，用 PDF.js 逐页 canvas 绘制，全程留在微信内。
 * @var array $book
 * @var string $directUrl
 * @var callable $fileUrl
 * @var bool $isMp
 * @var callable $menuUrl
 * @var string $csrfToken
 * @var string $tenantSlug
 * @var string $activePage
 */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';

$rawPath = trim((string)($book['file_path'] ?? ''));
$urlPath = parse_url($rawPath, PHP_URL_PATH);
$fileExt = strtolower(pathinfo(is_string($urlPath) && $urlPath !== '' ? $urlPath : $rawPath, PATHINFO_EXTENSION));
if ($fileExt === 'jpeg') {
    $fileExt = 'jpg';
}
$isPdf = $fileExt === 'pdf';

$directUrl = trim((string)$directUrl);
$downloadUrl = $fileUrl($book);
$pdfSources = array_values(array_unique(array_filter([$directUrl, $downloadUrl])));
$backUrl = $menuUrl('index.php?action=copybook_print_list');
$title = trim((string)($book['title'] ?? '')) ?: '字帖';
$inWeChat = $isMp || stripos((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'MicroMessenger') !== false;

portal_layout_header($title);
if ($isMp) {
    // 小程序 web-view 内调 wx.miniProgram 需要 JSSDK
    echo '<script src="https://res.wx.qq.com/open/js/jweixin-1.6.0.js"></script>';
}
?>
<style>
.cbv-wrap{display:flex;flex-direction:column;height:calc(100vh - 150px);background:#eef1f6;}
.cbv-bar{display:flex;align-items:center;gap:10px;padding:10px 14px;background:#fff;border-bottom:1px solid #eef2f7;flex:none;}
.cbv-bar a,.cbv-bar span{display:flex;align-items:center;justify-content:center;text-decoration:none;}
.cbv-back{width:32px;height:32px;border-radius:9px;background:#f1f5f9;color:#334155;font-size:14px;flex:none;}
.cbv-title{flex:1;min-width:0;font-size:15px;font-weight:600;color:#1e293b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.cbv-dl{width:32px;height:32px;border-radius:9px;background:var(--xk-primary-soft,#eef4ff);color:var(--xk-link-blue,#2563eb);font-size:14px;flex:none;border:0;cursor:pointer;font-family:inherit;}
.cbv-scroll{flex:1 1 auto;min-height:0;overflow:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;background:#eef1f6;}
.cbv-doc{box-sizing:border-box;padding:10px 10px 0;width:100%;}
.cbv-page{position:relative;overflow:hidden;margin:0 auto 10px;max-width:820px;background:#fff;border-radius:6px;box-shadow:0 2px 10px rgba(15,23,42,.08);}
.cbv-doc.is-zoomed .cbv-page{max-width:none;}
.cbv-page canvas{position:absolute;inset:0;width:100%;height:100%;opacity:0;transition:opacity .18s ease;}
.cbv-page.is-ready canvas{opacity:1;}
.cbv-img-wrap{box-sizing:border-box;padding:10px;width:100%;}
.cbv-img-wrap img{display:block;width:100%;height:auto;border-radius:8px;background:#fff;box-shadow:0 2px 10px rgba(15,23,42,.08);}
.cbv-status{flex:none;padding:8px 14px;text-align:center;font-size:12px;line-height:1.6;color:#8494a8;background:#fff;border-top:1px solid #eef2f7;}
.cbv-status.is-err{color:#dc2626;}
.cbv-err{padding:40px 16px;text-align:center;font-size:14px;line-height:1.9;color:#64748b;}
.cbv-err a{color:var(--xk-link-blue,#2563eb);text-decoration:none;}
@media (max-width:480px){.cbv-doc{padding:8px 8px 0;}.cbv-page{border-radius:4px;margin-bottom:8px;}}
</style>

<div class="cbv-wrap">
    <div class="cbv-bar">
        <a class="cbv-back" href="<?= e($backUrl) ?>"><i class="fa-solid fa-chevron-left"></i></a>
        <div class="cbv-title"><?= e($title) ?></div>
        <?php if ($isMp): ?>
        <button type="button" class="cbv-dl" id="cbvDl" data-fallback="<?= e($downloadUrl) ?>" onclick="cbvDownload()" title="下载到手机"><i class="fa-solid fa-download"></i></button>
        <?php elseif (!$inWeChat): ?>
        <a class="cbv-dl" href="<?= e($downloadUrl) ?>" title="下载原文件"><i class="fa-solid fa-download"></i></a>
        <?php endif; ?>
    </div>

    <div class="cbv-scroll" id="cbvScroll">
        <?php if ($isPdf): ?>
        <div class="cbv-doc" id="cbvContent"></div>
        <?php else: ?>
        <div id="cbvContent">
            <div class="cbv-img-wrap">
                <img src="<?= e($directUrl) ?>" alt="<?= e($title) ?>" data-fallback="<?= e($downloadUrl) ?>"
                     onerror="this.onerror=null;this.src=this.getAttribute('data-fallback');">
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="cbv-status" id="cbvStatus"><?= $isPdf ? '正在加载字帖…' : '双指放大 · 双击还原 · 长按保存到相册' ?></div>
</div>

<script>
(function () {
    var scroll = document.getElementById('cbvScroll');
    var content = document.getElementById('cbvContent');
    if (!scroll || !content) return;

    // 本页自成滚动区：去掉模板给「固定底栏」预留的底部留白，否则页面会被多撑出一屏的空白
    document.body.style.setProperty('padding-bottom', '0', 'important');
    var mainEl = document.querySelector('main.content') || document.querySelector('main');
    if (mainEl) {
        mainEl.style.setProperty('padding-bottom', '0', 'important');
        mainEl.style.setProperty('min-height', 'auto', 'important');
    }

    function fit() {
        var wrap = document.querySelector('.cbv-wrap');
        if (!wrap) return;
        var top = wrap.getBoundingClientRect().top + (window.pageYOffset || document.documentElement.scrollTop || 0);
        var footer = document.querySelector('.footer-nav');
        var fh = footer ? footer.getBoundingClientRect().height : 0;
        var h = Math.round(window.innerHeight - top - fh);
        if (h < 240) h = 240;
        wrap.style.height = h + 'px';
    }
    fit();
    window.addEventListener('resize', fit);
    window.addEventListener('orientationchange', function () { setTimeout(fit, 250); });
    window.addEventListener('load', fit);

    // ---- 双指缩放 ----
    var MIN = 1, MAX = 4.5;
    var zoom = 1, startDist = 0, startZoom = 1, anchor = null;

    function dist(t) {
        var dx = t[0].clientX - t[1].clientX;
        var dy = t[0].clientY - t[1].clientY;
        return Math.sqrt(dx * dx + dy * dy);
    }
    function mid(t) {
        return { x: (t[0].clientX + t[1].clientX) / 2, y: (t[0].clientY + t[1].clientY) / 2 };
    }
    function setZoom(z) {
        zoom = z;
        content.style.width = (z * 100) + '%';
        if (z > 1.02) {
            content.classList.add('is-zoomed');
        } else {
            content.classList.remove('is-zoomed');
        }
    }

    scroll.addEventListener('touchstart', function (e) {
        if (e.touches.length !== 2) return;
        var rect = scroll.getBoundingClientRect();
        var m = mid(e.touches);
        startDist = dist(e.touches);
        startZoom = zoom;
        anchor = {
            x: (m.x - rect.left) + scroll.scrollLeft,
            y: (m.y - rect.top) + scroll.scrollTop
        };
    }, { passive: true });

    scroll.addEventListener('touchmove', function (e) {
        if (e.touches.length !== 2 || !startDist || !anchor) return;
        e.preventDefault();
        var z = startZoom * (dist(e.touches) / startDist);
        z = Math.min(MAX, Math.max(MIN, z));
        var rect = scroll.getBoundingClientRect();
        var m = mid(e.touches);
        setZoom(z);
        scroll.scrollLeft = anchor.x * (z / startZoom) - (m.x - rect.left);
        scroll.scrollTop = anchor.y * (z / startZoom) - (m.y - rect.top);
    }, { passive: false });

    var endTimer = null;
    function afterZoom() {
        clearTimeout(endTimer);
        endTimer = setTimeout(function () {
            if (typeof window.__cbvOnZoomEnd === 'function') window.__cbvOnZoomEnd(zoom);
        }, 160);
    }
    function finish() {
        if (!startDist) return;
        startDist = 0;
        anchor = null;
        if (zoom <= 1.02) {
            setZoom(1);
        }
        afterZoom();
    }
    scroll.addEventListener('touchend', function (e) {
        if (e.touches.length < 2) finish();
    }, { passive: true });
    scroll.addEventListener('touchcancel', finish, { passive: true });

    // 双击：放大到 2.5 倍（以点击处为中心）／再双击还原
    var lastTap = 0, lastX = 0, lastY = 0, tapScroll = null;
    function zoomAround(z, px, py) {
        var prev = zoom;
        var rect = scroll.getBoundingClientRect();
        var cx = (px - rect.left) + scroll.scrollLeft;
        var cy = (py - rect.top) + scroll.scrollTop;
        setZoom(z);
        scroll.scrollLeft = cx * (z / prev) - (px - rect.left);
        scroll.scrollTop = cy * (z / prev) - (py - rect.top);
        afterZoom();
    }
    scroll.addEventListener('touchstart', function (e) {
        if (e.touches.length !== 1) return;
        tapScroll = { x: scroll.scrollLeft, y: scroll.scrollTop };
    }, { passive: true });
    scroll.addEventListener('touchend', function (e) {
        if (e.touches.length || e.changedTouches.length !== 1 || !tapScroll) return;
        var t = e.changedTouches[0];
        if (Math.abs(scroll.scrollLeft - tapScroll.x) > 12 || Math.abs(scroll.scrollTop - tapScroll.y) > 12) {
            lastTap = 0;
            return;
        }
        var now = Date.now();
        if (now - lastTap < 300 && Math.abs(t.clientX - lastX) < 40 && Math.abs(t.clientY - lastY) < 40) {
            zoomAround(zoom > 1.05 ? 1 : 2.5, t.clientX, t.clientY);
            lastTap = 0;
        } else {
            lastTap = now;
            lastX = t.clientX;
            lastY = t.clientY;
        }
    }, { passive: true });

    // iOS 会把手势吞给系统去缩放，这里一并拦下
    ['gesturestart', 'gesturechange', 'gestureend'].forEach(function (name) {
        document.addEventListener(name, function (e) { e.preventDefault(); }, { passive: false });
    });
})();
</script>

<?php if ($isPdf): ?>
<script src="/assets/portal/js/vendor/pdfjs/pdf.min.js"></script>
<script>
(function () {
    var PDF_SOURCES = <?= json_encode($pdfSources, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var WORKER_URL = '/assets/portal/js/vendor/pdfjs/pdf.worker.min.js';
    var wrap = document.getElementById('cbvContent');
    var statusEl = document.getElementById('cbvStatus');
    if (!wrap) return;

    function status(text, isErr) {
        if (!statusEl) return;
        statusEl.textContent = text;
        statusEl.className = 'cbv-status' + (isErr ? ' is-err' : '');
    }

    function fail(msg) {
        wrap.innerHTML = '<div class="cbv-err">字帖加载失败' + (msg ? '（' + msg + '）' : '') +
            '<br><a href="' + PDF_SOURCES[0] + '">点此重试</a></div>';
        status('如仍无法查看，请点右上角「···」在浏览器中打开', true);
    }

    if (typeof pdfjsLib === 'undefined') {
        fail('预览组件未加载');
        return;
    }
    pdfjsLib.GlobalWorkerOptions.workerSrc = WORKER_URL;

    var dpr = Math.min(window.devicePixelRatio || 1, 2);
    var pdfDoc = null;
    var holders = [];
    var pending = {};
    var observer = null;

    function renderPage(num) {
        if (!pdfDoc || pending[num] || !holders[num - 1]) return;
        var holder = holders[num - 1];
        var width = Math.round(holder.clientWidth || wrap.clientWidth || 320);
        if (holder.getAttribute('data-w') === String(width)) return;
        pending[num] = true;
        holder.classList.remove('is-ready');
        pdfDoc.getPage(num).then(function (page) {
            var canvas = holder.querySelector('canvas');
            var ctx = canvas.getContext('2d');
            var base = page.getViewport({ scale: 1 });
            var scale = (width / base.width) * dpr;
            var viewport = page.getViewport({ scale: scale });
            canvas.width = Math.floor(viewport.width);
            canvas.height = Math.floor(viewport.height);
            return page.render({ canvasContext: ctx, viewport: viewport }).promise;
        }).then(function () {
            pending[num] = false;
            holder.setAttribute('data-w', String(width));
            holder.classList.add('is-ready');
        }).catch(function () {
            pending[num] = false;
        });
    }

    window.__cbvOnZoomEnd = function () {
        holders.forEach(function (holder, i) {
            var rect = holder.getBoundingClientRect();
            if (rect.bottom > -300 && rect.top < window.innerHeight + 300) {
                pending[i + 1] = false;
                renderPage(i + 1);
            }
        });
    };

    function build(doc) {
        pdfDoc = doc;
        var total = doc.numPages;
        status('共 ' + total + ' 页 · 双指放大 / 双击还原');
        doc.getPage(1).then(function (first) {
            var base = first.getViewport({ scale: 1 });
            var ratio = base.height / base.width;
            if (window.IntersectionObserver) {
                observer = new IntersectionObserver(function (entries) {
                    entries.forEach(function (en) {
                        if (en.isIntersecting) {
                            renderPage(Number(en.target.getAttribute('data-page')));
                        }
                    });
                }, { rootMargin: '700px 0px' });
            }
            for (var i = 1; i <= total; i++) {
                var div = document.createElement('div');
                div.className = 'cbv-page';
                div.style.paddingTop = (ratio * 100) + '%';
                div.setAttribute('data-page', i);
                div.appendChild(document.createElement('canvas'));
                wrap.appendChild(div);
                holders.push(div);
                if (observer) {
                    observer.observe(div);
                }
            }
            if (!observer) {
                for (var j = 1; j <= Math.min(total, 2); j++) renderPage(j);
            }
        }).catch(function () {
            fail('读取页数失败');
        });
    }

    function load() {
        var idx = 0;
        function next(err) {
            if (idx >= PDF_SOURCES.length) {
                fail(err && err.message ? err.message : '');
                return;
            }
            var url = PDF_SOURCES[idx++];
            if (window.fetch) {
                fetch(url, { credentials: 'same-origin' })
                    .then(function (r) {
                        if (!r.ok) throw new Error('HTTP ' + r.status);
                        return r.arrayBuffer();
                    })
                    .then(function (buf) {
                        return pdfjsLib.getDocument({ data: new Uint8Array(buf) }).promise;
                    })
                    .then(build)
                    .catch(next);
            } else {
                pdfjsLib.getDocument({ url: url, withCredentials: true }).promise
                    .then(build)
                    .catch(next);
            }
        }
        next();
    }

    load();
})();
</script>
<?php endif; ?>

<?php if ($isMp): ?>
<script>
// 小程序内下载：换一次性票据 → 跳原生页 pages/filedl（wx.downloadFile + wx.openDocument）
(function () {
    var btn = document.getElementById('cbvDl');
    var csrf = <?= json_encode($csrfToken, JSON_UNESCAPED_UNICODE) ?>;
    var ticketUrl = <?= json_encode(TenantResolver::url('mp/copybook/filesave-ticket'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var busy = false;

    window.cbvDownload = function () {
        if (busy) return;
        var api = null;
        try { if (typeof wx !== 'undefined' && wx.miniProgram) api = wx.miniProgram; } catch (e) {}
        if (!api) {
            window.location.href = btn ? btn.getAttribute('data-fallback') : '';
            return;
        }
        busy = true;
        if (btn) btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

        var xhr = new XMLHttpRequest();
        xhr.open('POST', ticketUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.setRequestHeader('X-CSRF-Token', csrf);
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) return;
            busy = false;
            if (btn) btn.innerHTML = '<i class="fa-solid fa-download"></i>';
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
        xhr.send('id=' + encodeURIComponent(<?= (int)($book['id'] ?? 0) ?>));
    };
})();
</script>
<?php endif; ?>

<?php portal_layout_footer($activePage); ?>
