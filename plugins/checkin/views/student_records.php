<?php
/**
 * 学生打卡记录（R3-4c 视觉还原 · 旧 pages/checkin_student_records.php:204-649 record-card 时间线结构）。
 * 契约不变：点评 POST /student-records/{student_id}?task_id=（record_id/rating/score/comment + CSRF，
 * 副作用链在 CheckinService::review）；图片多图（image_path/2/3）+ 双击画廊；休息日/未打卡占位。
 * 差异备案：积分副作用与微信订阅由 CheckinService::review 承担（旧页面内联逻辑的服务化等价）。
 *
 * @var array $task @var array $student @var array $rows @var int $total_score @var array $dates @var array $have @var array $errors
 */
use App\Tenant\TenantResolver;
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* 页级 CSS：旧 css/pages/checkin_student_records.css 拷贝至 pages/（品牌色 token 化） */
admin_layout_header('打卡详情', '教务', '', false, '/assets/portal/css/pages/checkin_student_records.css?v=pages-1');
$e = 'htmlspecialchars';

$restDates = \Plugin\checkin\CheckinService::restDates($task);

/* 时间线：最新在前（旧 :172-199 口径），缺卡与休息日占位 */
$latestTs = 0;
foreach ($rows as $r) {
    $ts = strtotime((string)$r['checkin_date']);
    if ($ts > $latestTs) {
        $latestTs = $ts;
    }
}
if ($latestTs === 0) {
    $latestTs = min(strtotime((string)$task['end_date']), strtotime(date('Y-m-d')));
}
$startTs = strtotime((string)$task['start_date']);
if ($latestTs < $startTs) {
    $latestTs = $startTs;
}
$timeline = [];
for ($ts = $latestTs; $ts >= $startTs; $ts -= 86400) {
    $d = date('Y-m-d', $ts);
    $timeline[$d] = $have[$d] ?? null;
}
$formAction = TenantResolver::url('checkin/student-records/' . (int)$student['id'], ['task_id' => $task['id']]);
?>
<!-- 页面标题 -->
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-list"></i>
            学生打卡记录
        </div>
        <div class="page-title-actions">
            <a href="<?= $e(TenantResolver::url('checkin/detail/' . $task['id'])) ?>" class="page-title-btn">
                <i class="fa-solid fa-arrow-left"></i> 返回
            </a>
        </div>
    </div>
</div>

<div class="record-list">
    <?php if ($errors !== []): ?>
    <div class="xk-flash error"><?= $e(implode('；', $errors)) ?></div>
    <?php endif; ?>

    <!-- 学生信息卡片 -->
    <div class="record-card student-info-card">
        <div class="student-header">
            <div class="student-avatar"><?= $e(mb_substr((string)$student['real_name'], 0, 1)) ?></div>
            <div class="student-name"><?= $e($student['real_name']) ?></div>
            <?php if ($total_score > 0): ?>
            <div class="student-score"><i class="fa-solid fa-star"></i> 累计 <?= (int)$total_score ?> 分</div>
            <?php endif; ?>
            <div class="student-progress"><i class="fa-solid fa-calendar-check"></i> 打卡进度: <?= count($rows) ?>/<?= (int)$task['days'] ?></div>
        </div>
    </div>

    <div class="record-card">
        <div class="record-header">
            <div class="record-title">打卡记录</div>
        </div>

        <?php foreach ($timeline as $date => $record): ?>
        <?php $isRest = in_array($date, $restDates, true); ?>
        <div class="checkin-item <?= $record ? 'checked' : ($isRest ? 'rest' : 'unchecked') ?>">
            <div class="checkin-date-box">
                <span class="date-day"><?= date('d', strtotime($date)) ?></span>
                <span class="date-month"><?= date('m月', strtotime($date)) ?></span>
            </div>
            <div class="checkin-content-box">
                <?php if ($record): ?>
                <div class="record-images">
                    <?php foreach (['image_path', 'image_path2', 'image_path3'] as $col): ?>
                    <?php if (!empty($record[$col])): ?>
                    <img src="<?= $e($record[$col]) ?>" class="record-image" onclick="showImage(this); event.stopPropagation();">
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php if (!empty($record['content'])): ?>
                <p class="record-text"><?= $e($record['content']) ?></p>
                <?php endif; ?>
                <?php if ((int)($record['is_makeup'] ?? 0) === 1): ?>
                <span class="makeup-badge"><i class="fa-solid fa-clock-rotate-left"></i> 补卡</span>
                <?php endif; ?>

                <div class="rating-section">
                    <?php if (!empty($record['rating'])): ?>
                    <div class="rating-display rating-<?= (int)$record['rating'] ?>">
                        <?php if ((int)$record['rating'] === 3): ?>
                        <i class="fa-solid fa-star"></i> 优秀
                        <?php elseif ((int)$record['rating'] === 2): ?>
                        <i class="fa-solid fa-thumbs-up"></i> 好
                        <?php else: ?>
                        <i class="fa-solid fa-hand"></i> 再接再厉
                        <?php endif; ?>
                        <?php if ((int)($record['score'] ?? 0) > 0): ?>
                        <span class="score-badge"><i class="fa-solid fa-star"></i> <?= (int)$record['score'] ?>分</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($record['comment'])): ?>
                    <div class="comment-display"><i class="fa-solid fa-comment"></i> 点评: <?= $e($record['comment']) ?></div>
                    <?php endif; ?>
                    <button type="button" class="action-btn small" onclick="showEditCommentForm(<?= (int)$record['id'] ?>, <?= (int)$record['rating'] ?>, <?= (int)($record['score'] ?? 0) ?>, '<?= $e((string)($record['comment'] ?? '')) ?>')">修改点评</button>
                    <?php else: ?>
                    <button type="button" class="action-btn" onclick="showCommentForm(<?= (int)$record['id'] ?>)">点评</button>
                    <?php endif; ?>
                </div>

                <div class="comment-form" id="comment-form-<?= (int)$record['id'] ?>" style="display: none;">
                    <form method="POST" action="<?= $e($formAction) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="record_id" value="<?= (int)$record['id'] ?>">
                        <div class="form-group">
                            <label>评级</label>
                            <div class="rating-select">
                                <label class="rating-option">
                                    <input type="radio" name="rating" value="1" id="rating-1-<?= (int)$record['id'] ?>">
                                    <span><i class="fa-solid fa-hand"></i> 再接再厉</span>
                                </label>
                                <label class="rating-option">
                                    <input type="radio" name="rating" value="2" id="rating-2-<?= (int)$record['id'] ?>">
                                    <span><i class="fa-solid fa-thumbs-up"></i> 好</span>
                                </label>
                                <label class="rating-option">
                                    <input type="radio" name="rating" value="3" id="rating-3-<?= (int)$record['id'] ?>" checked>
                                    <span><i class="fa-solid fa-star"></i> 优秀</span>
                                </label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="score-<?= (int)$record['id'] ?>">打分（0-100分）</label>
                            <input type="number" name="score" id="score-<?= (int)$record['id'] ?>" value="10" min="0" max="100">
                        </div>
                        <div class="form-group">
                            <label for="comment-<?= (int)$record['id'] ?>">点评内容（选填）</label>
                            <textarea name="comment" id="comment-<?= (int)$record['id'] ?>" placeholder="点评内容" rows="2"></textarea>
                        </div>
                        <button type="submit" class="action-btn primary">提交点评</button>
                        <button type="button" class="action-btn" onclick="hideCommentForm(<?= (int)$record['id'] ?>)">取消</button>
                    </form>
                </div>
                <?php else: ?>
                <?php if ($isRest): ?>
                <div class="no-record rest"><i class="fa-solid fa-mug-hot"></i> 休息日</div>
                <?php else: ?>
                <div class="no-record"><i class="fa-solid fa-calendar-xmark"></i> 未打卡</div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
function showCommentForm(recordId) {
    var form = document.getElementById('comment-form-' + recordId);
    form.style.display = 'block';
}

function hideCommentForm(recordId) {
    var form = document.getElementById('comment-form-' + recordId);
    form.style.display = 'none';
}

function showEditCommentForm(recordId, rating, score, comment) {
    var form = document.getElementById('comment-form-' + recordId);

    document.getElementById('rating-1-' + recordId).checked = (rating == 1);
    document.getElementById('rating-2-' + recordId).checked = (rating == 2);
    document.getElementById('rating-3-' + recordId).checked = (rating == 3);

    document.getElementById('score-' + recordId).value = score;
    document.getElementById('comment-' + recordId).value = comment;

    form.style.display = 'block';
}

function showImage(el) {
    var container = el.closest('.record-images') || el.parentElement;
    var imgs = container ? Array.prototype.slice.call(container.querySelectorAll('img.record-image')) : [];
    if (!imgs.length) imgs = [el];
    xkGallery.imgs = imgs.map(function (i) { return i.getAttribute('src'); });
    xkGallery.idx = Math.max(0, xkGallery.imgs.indexOf(el.getAttribute('src')));
    openXkGallery();
}

var xkGallery = { imgs: [], idx: 0, modal: null };

function openXkGallery() {
    var modal = document.createElement('div');
    modal.className = 'image-modal xk-gallery';
    modal.innerHTML =
        '<button type="button" class="xk-gal-close">&times;</button>' +
        '<button type="button" class="xk-gal-nav xk-gal-prev">&#8249;</button>' +
        '<img src="" alt="">' +
        '<button type="button" class="xk-gal-nav xk-gal-next">&#8250;</button>' +
        '<div class="xk-gal-counter"></div>';
    document.body.appendChild(modal);
    xkGallery.modal = modal;
    modal.querySelector('.xk-gal-close').onclick = function (e) { e.stopPropagation(); closeXkGallery(); };
    modal.querySelector('.xk-gal-prev').onclick = function (e) { e.stopPropagation(); xkGalleryStep(-1); };
    modal.querySelector('.xk-gal-next').onclick = function (e) { e.stopPropagation(); xkGalleryStep(1); };
    document.addEventListener('keydown', xkGalleryKeydown);
    xkBindGalleryGestures(modal);
    updateXkGallery();
}

/* 画廊手势（旧 checkin_student_records.php:387-572 逐字移植）：捏合缩放/拖动/双击/滚轮 */
function xkBindGalleryGestures(modal) {
    var img = modal.querySelector('img');
    var scale = 1, tx = 0, ty = 0;
    var mode = '';
    var pinchDist0 = 0, scale0 = 1, midX = 0, midY = 0;
    var panX = 0, panY = 0, panTx = 0, panTy = 0, panMoved = false;
    var tapX = 0, tapY = 0, tapMoved = false, tapTime = 0, tapLastX = 0, tapLastY = 0;
    var lastTouchEnd = 0;
    var closeTimer = null;

    function apply() { img.style.transform = 'translate(' + tx + 'px, ' + ty + 'px) scale(' + scale + ')'; }
    function withTransition(fn) {
        img.style.transition = 'transform 0.18s ease';
        fn();
        setTimeout(function () { img.style.transition = ''; }, 200);
    }
    function resetZoom() { scale = 1; tx = 0; ty = 0; withTransition(apply); }
    function resetZoomSilent() { scale = 1; tx = 0; ty = 0; img.style.transition = ''; img.style.transform = ''; }
    xkGallery.resetZoom = resetZoomSilent;
    function clampScale(s) { return Math.max(1, Math.min(5, s)); }
    function clampPan() {
        var maxX = Math.max(0, (img.offsetWidth * scale - window.innerWidth) / 2);
        var maxY = Math.max(0, (img.offsetHeight * scale - window.innerHeight) / 2);
        tx = Math.max(-maxX, Math.min(maxX, tx));
        ty = Math.max(-maxY, Math.min(maxY, ty));
    }
    function dist(t1, t2) {
        var dx = t2.clientX - t1.clientX, dy = t2.clientY - t1.clientY;
        return Math.sqrt(dx * dx + dy * dy);
    }
    function zoomAt(ax, ay, newScale) {
        newScale = clampScale(newScale);
        var cx = window.innerWidth / 2, cy = window.innerHeight / 2;
        tx += (ax - cx) * (scale - newScale);
        ty += (ay - cy) * (scale - newScale);
        scale = newScale;
        clampPan();
        apply();
    }
    function cancelClose() { if (closeTimer) { clearTimeout(closeTimer); closeTimer = null; } }

    modal.addEventListener('touchstart', function (e) {
        lastTouchEnd = Date.now();
        if (e.target.closest && e.target.closest('button')) { mode = 'button'; return; }
        if (e.touches.length === 2) {
            cancelClose();
            mode = 'pinch';
            pinchDist0 = dist(e.touches[0], e.touches[1]);
            scale0 = scale;
            midX = (e.touches[0].clientX + e.touches[1].clientX) / 2;
            midY = (e.touches[0].clientY + e.touches[1].clientY) / 2;
            e.preventDefault();
        } else if (e.touches.length === 1) {
            tapX = e.touches[0].clientX;
            tapY = e.touches[0].clientY;
            tapMoved = false;
            if (scale > 1) {
                mode = 'pan';
                panX = tapX; panY = tapY; panTx = tx; panTy = ty;
                panMoved = false;
            } else {
                mode = 'tap';
            }
        }
    }, { passive: false });

    modal.addEventListener('touchmove', function (e) {
        if (mode === 'pinch' && e.touches.length === 2) {
            var d = dist(e.touches[0], e.touches[1]);
            if (pinchDist0 > 0) zoomAt(midX, midY, scale0 * d / pinchDist0);
            e.preventDefault();
        } else if (mode === 'pan' && e.touches.length >= 1) {
            if (Math.abs(e.touches[0].clientX - panX) > 10 || Math.abs(e.touches[0].clientY - panY) > 10) panMoved = true;
            tx = panTx + (e.touches[0].clientX - panX);
            ty = panTy + (e.touches[0].clientY - panY);
            clampPan();
            apply();
            e.preventDefault();
        } else if (mode === 'tap' && e.touches.length >= 1) {
            if (Math.abs(e.touches[0].clientX - tapX) > 10 || Math.abs(e.touches[0].clientY - tapY) > 10) tapMoved = true;
        }
    }, { passive: false });

    modal.addEventListener('touchend', function (e) {
        lastTouchEnd = Date.now();
        if (mode === 'pinch') {
            if (e.touches.length < 2) {
                if (scale <= 1.02) {
                    resetZoom();
                    mode = '';
                } else if (e.touches.length === 1) {
                    mode = 'pan';
                } else {
                    mode = '';
                }
                if (e.touches.length === 1) {
                    panX = e.touches[0].clientX;
                    panY = e.touches[0].clientY;
                    panTx = tx; panTy = ty;
                }
            }
        } else if (mode === 'pan') {
            if (e.touches.length === 0) {
                if (!panMoved) {
                    var nowP = Date.now();
                    var tP = e.changedTouches[0];
                    var isDoubleP = (nowP - tapTime < 300) && Math.abs(tP.clientX - tapLastX) < 40 && Math.abs(tP.clientY - tapLastY) < 40;
                    if (isDoubleP) {
                        if (scale > 1) resetZoom();
                        tapTime = 0;
                    } else {
                        tapTime = nowP;
                    }
                    tapLastX = tP.clientX;
                    tapLastY = tP.clientY;
                }
                mode = '';
            }
        } else if (mode === 'tap') {
            if (e.touches.length === 0 && !tapMoved) {
                var now = Date.now();
                var t = e.changedTouches[0];
                var dx = t.clientX - tapX, dy = t.clientY - tapY;
                var isDouble = (now - tapTime < 300) && Math.abs(t.clientX - tapLastX) < 40 && Math.abs(t.clientY - tapLastY) < 40;
                if (isDouble) {
                    cancelClose();
                    if (scale > 1) resetZoom();
                    else zoomAt(t.clientX, t.clientY, 2.5);
                    tapTime = 0;
                } else if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) && xkGallery.imgs.length > 1) {
                    cancelClose();
                    xkGalleryStep(dx < 0 ? 1 : -1);
                    tapTime = 0;
                } else {
                    cancelClose();
                    closeTimer = setTimeout(function () { closeTimer = null; closeXkGallery(); }, 300);
                    tapTime = now;
                }
                tapLastX = t.clientX;
                tapLastY = t.clientY;
            }
            mode = '';
        } else if (mode === 'button') {
            mode = '';
        }
    });

    modal.addEventListener('click', function (e) {
        if (Date.now() - lastTouchEnd < 600) return;
        if (e.target === modal) closeXkGallery();
    });

    modal.addEventListener('wheel', function (e) {
        e.preventDefault();
        var factor = e.deltaY < 0 ? 1.15 : 1 / 1.15;
        zoomAt(e.clientX, e.clientY, scale * factor);
    }, { passive: false });
    modal.addEventListener('mousedown', function (e) {
        if (scale <= 1 || (e.target.closest && e.target.closest('button'))) return;
        mode = 'drag';
        panX = e.clientX; panY = e.clientY;
        panTx = tx; panTy = ty;
        e.preventDefault();
    });
    window.addEventListener('mousemove', function (e) {
        if (mode !== 'drag') return;
        tx = panTx + (e.clientX - panX);
        ty = panTy + (e.clientY - panY);
        clampPan();
        apply();
    });
    window.addEventListener('mouseup', function () { if (mode === 'drag') mode = ''; });
    modal.addEventListener('dblclick', function (e) {
        if (Date.now() - lastTouchEnd < 600) return;
        if (e.target.closest && e.target.closest('button')) return;
        if (scale > 1) resetZoom();
        else zoomAt(e.clientX, e.clientY, 2.5);
    });
}

function updateXkGallery() {
    var modal = xkGallery.modal;
    if (!modal) return;
    var img = modal.querySelector('img');
    if (xkGallery.resetZoom) xkGallery.resetZoom();
    img.src = xkGallery.imgs[xkGallery.idx];
    var single = xkGallery.imgs.length < 2;
    modal.querySelector('.xk-gal-prev').style.display = single ? 'none' : 'flex';
    modal.querySelector('.xk-gal-next').style.display = single ? 'none' : 'flex';
    modal.querySelector('.xk-gal-counter').textContent = single ? '' : (xkGallery.idx + 1) + ' / ' + xkGallery.imgs.length;
}

function xkGalleryStep(delta) {
    var n = xkGallery.imgs.length;
    if (!n) return;
    xkGallery.idx = (xkGallery.idx + delta + n) % n;
    updateXkGallery();
}

function xkGalleryKeydown(e) {
    if (e.key === 'ArrowLeft') xkGalleryStep(-1);
    else if (e.key === 'ArrowRight') xkGalleryStep(1);
    else if (e.key === 'Escape') closeXkGallery();
}

function closeXkGallery() {
    if (xkGallery.resetZoom) xkGallery.resetZoom();
    document.removeEventListener('keydown', xkGalleryKeydown);
    if (xkGallery.modal && xkGallery.modal.parentNode) {
        xkGallery.modal.parentNode.removeChild(xkGallery.modal);
    }
    xkGallery.modal = null;
}

/* 缩略图双击/双触打开大图（旧 :609-648 移植） */
(function () {
    var lastTouchEnd = 0;
    document.addEventListener('touchend', function () { lastTouchEnd = Date.now(); }, true);

    function openOnDouble(el) {
        var lastTap = 0, lastX = 0, lastY = 0, opened = 0, multi = false;
        el.addEventListener('touchstart', function (e) {
            if (e.touches.length > 1) multi = true;
        }, { passive: true });
        el.addEventListener('touchend', function (e) {
            var t = e.changedTouches && e.changedTouches[0];
            if (!t) return;
            var now = Date.now();
            if (multi) { multi = false; lastTap = 0; return; }
            if (now - opened < 800) return;
            var isDouble = (now - lastTap < 350) && Math.abs(t.clientX - lastX) < 40 && Math.abs(t.clientY - lastY) < 40;
            if (isDouble) {
                lastTap = 0;
                opened = now;
                e.preventDefault();
                showImage(el);
            } else {
                lastTap = now;
                lastX = t.clientX;
                lastY = t.clientY;
            }
        }, { passive: false });
        el.addEventListener('dblclick', function (e) {
            var now = Date.now();
            if (now - lastTouchEnd < 800) return;
            if (now - opened < 800) return;
            opened = now;
            e.preventDefault();
            showImage(el);
        });
    }

    var imgs = document.querySelectorAll('img.record-image');
    for (var i = 0; i < imgs.length; i++) openOnDouble(imgs[i]);
})();
</script>

<?php admin_layout_footer(); ?>
