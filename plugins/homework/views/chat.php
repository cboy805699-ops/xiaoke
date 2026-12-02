<?php
/**
 * 作业对话（P10e，迁移自旧 pages/homework_chat.php）：
 * 保留 hc-* 类复用 assets/portal/css/pages/homework_chat.css，
 * 媒体发送改为填写直传 URL（新框架无 upload_file 路由），
 * 小程序录音走 mp/homework/record-ticket 票据 + wx.miniProgram.navigateTo 回跳。
 */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';

portal_layout_header('作业详情', '', '/assets/portal/css/pages/homework_chat.css?v=chat-1');

$sid = (int)$sid;
$uid = (int)($uid ?? 0);
$isMpEnv = !empty($isMp);
$studentId = (int)($submission['student_id'] ?? 0);
$status = (int)($submission['status'] ?? 0);
$editUrl = TenantResolver::url('homework/edit/' . $sid);
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-pen-to-square"></i>作业详情</div>
        <div class="page-title-actions">
            <?php if ($isStudent && $status !== 1): ?>
            <a href="<?= e($editUrl) ?>" class="page-title-btn outline"><i class="fa-solid fa-edit"></i>修改作业</a>
            <?php endif; ?>
            <a href="<?= e($backUrl) ?>" class="page-title-btn outline"><i class="fa-solid fa-arrow-left"></i>返回</a>
        </div>
    </div>
</div>

<div class="hc-page">
    <div class="hc-info-bar">
        <div class="hc-info-left">
            <div class="hc-student-name"><?= e((string)($submission['student_name'] ?? '')) ?></div>
            <div class="hc-course-name"><?= e((string)($submission['course_name'] ?? '')) ?></div>
        </div>
        <div class="hc-info-tags">
            <span class="hc-tag <?= $status === 0 ? 'pending' : 'done' ?>"><?= $status === 0 ? '待点评' : '已点评' ?></span>
        </div>
    </div>

    <div class="hc-chat-wrap">
        <div class="hc-messages" id="chatMessages">
            <?php foreach ($messages as $msg): ?>
            <?php
            $mtype = (int)($msg['message_type'] ?? 0);
            $msgPoints = (int)($msg['points'] ?? 0);
            $reviewId = (int)($msg['review_id'] ?? 0);
            $isMine = $reviewId > 0
                ? ((int)($msg['reviewer_id'] ?? 0) === $uid)
                : ($studentId === $uid);
            $msgAttrs = $reviewId > 0
                ? ' data-review="' . $reviewId . '" data-mine="' . ($isMine ? '1' : '0') . '" data-mtype="' . $mtype . '" data-points="' . $msgPoints . '"'
                : ' data-sub="' . $sid . '" data-mine="' . ($isMine ? '1' : '0') . '"';
            ?>
            <div class="hc-msg <?= ($msg['type'] ?? 'student') === 'teacher' ? 'teacher' : 'student' ?>">
                <div class="hc-avatar"><?= e(mb_substr((string)($msg['user_name'] ?? ''), 0, 1)) ?></div>
                <div class="hc-body">
                    <div class="hc-name"><?= e((string)($msg['user_name'] ?? '')) ?></div>
                    <div class="hc-bubble"<?= $msgAttrs ?>>
                        <?php if (!empty($msg['images']) && is_array($msg['images'])): ?>
                        <div class="hc-images">
                            <?php foreach ($msg['images'] as $img): ?>
                            <img src="<?= e((string)$img) ?>" onclick="previewImage(this.src)" alt="">
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($msg['videos']) && is_array($msg['videos'])): ?>
                        <div class="hc-media-grid">
                            <?php foreach ($msg['videos'] as $vid): ?>
                            <div class="hc-video-tile" onclick="openMediaModal('video', this.querySelector('video').getAttribute('src'))">
                                <video src="<?= e((string)$vid) ?>" preload="metadata" muted></video>
                                <span class="hc-video-play"><i class="fa-solid fa-play"></i></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($mtype === 2): ?>
                        <img src="<?= e((string)($msg['file_path'] ?? '')) ?>" onclick="previewImage(this.src)" alt="">
                        <?php elseif ($mtype === 3): ?>
                        <div class="hc-video-tile" onclick="openMediaModal('video', this.querySelector('video').getAttribute('src'))">
                            <video src="<?= e((string)($msg['file_path'] ?? '')) ?>" preload="metadata" muted></video>
                            <span class="hc-video-play"><i class="fa-solid fa-play"></i></span>
                        </div>
                        <?php elseif ($mtype === 4): ?>
                        <audio src="<?= e((string)($msg['file_path'] ?? '')) ?>" controls></audio>
                        <?php endif; ?>
                        <?php if (!empty($msg['content'])): ?>
                        <div class="hc-text"><?= e((string)$msg['content']) ?></div>
                        <?php endif; ?>
                        <?php if ($msgPoints > 0): ?>
                        <div class="hc-points"><i class="fa-solid fa-star"></i> +<?= $msgPoints ?> 积分</div>
                        <?php endif; ?>
                    </div>
                    <div class="hc-time"><?= e((string)($msg['time'] ?? '')) ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="hc-input-panel">
        <div class="hc-toolbar">
            <?php if ($isTeacher): ?>
                <?php if ($pointsAwarded > 0): ?>
                <span class="hc-points-given"><i class="fa-solid fa-star"></i> 已奖励 <?= $pointsAwarded ?> 积分</span>
                <?php else: ?>
                <button type="button" class="hc-tool-btn" onclick="showPointsModal()"><i class="fa-solid fa-star"></i> 积分</button>
                <?php endif; ?>
            <?php endif; ?>
            <button type="button" class="hc-tool-btn" onclick="sendMediaByUrl(2, '图片直传 URL')"><i class="fa-solid fa-image"></i> 图片</button>
            <button type="button" class="hc-tool-btn" onclick="sendMediaByUrl(3, '视频直传 URL')"><i class="fa-solid fa-video"></i> 视频</button>
            <button type="button" class="hc-tool-btn" onclick="sendMediaByUrl(4, '音频直传 URL')"><i class="fa-solid fa-music"></i> 音频</button>
            <button type="button" class="hc-tool-btn" onclick="onRecordBtnClick()"><i class="fa-solid fa-microphone"></i> 录音</button>
        </div>
        <div class="hc-input-row">
            <input type="text" id="messageInput" placeholder="<?= $isTeacher ? '输入点评内容...' : '输入回复内容...' ?>" onkeypress="handleKeyPress(event)">
            <button type="button" class="hc-send-btn" onclick="sendTextMessage()">发送</button>
        </div>
        <div class="hc-voice-wrap">
            <button type="button" class="hc-voice-btn" id="voiceBtn" onclick="onRecordBtnClick()">
                <i class="fa-solid fa-microphone"></i> <span id="voiceBtnText"><?= $isMpEnv ? '点击 录音' : '请在小程序内使用' ?></span>
            </button>
            <p class="hc-voice-tip" id="voiceTip">图片/视频/音频可填七牛或本站直传 URL；录音需在小程序的原生录音页完成。</p>
        </div>
    </div>
</div>

<!-- 录音跳转提示（小程序环境） -->
<div class="modal-overlay" id="recordingOverlay" style="display:none;">
    <div class="modal hc-recording-box">
        <div class="hc-recording-icon"><i class="fa-solid fa-microphone"></i></div>
        <div id="recordingText">正在跳转录音…</div>
        <div class="hc-recording-time" id="recordingTime">00:00</div>
    </div>
</div>

<!-- 积分弹窗 -->
<div class="modal-overlay" id="pointsModal" onclick="hidePointsModal(event)" style="display:none;">
    <div class="modal" onclick="event.stopPropagation()">
        <div class="modal-header">
            <span class="modal-title">奖励积分</span>
            <button type="button" class="modal-close" onclick="hidePointsModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div class="hc-points-grid" id="pointsGrid">
                <?php foreach ($pointsPresets as $preset): ?>
                <button type="button" onclick="sendPoints(<?= (int)$preset ?>)">+<?= (int)$preset ?> 分</button>
                <?php endforeach; ?>
            </div>
            <div class="hc-custom-points">
                <input type="number" id="customPoints" min="1" max="100" placeholder="自定义积分">
                <button type="button" class="hc-send-btn" style="width:100%;" onclick="sendCustomPoints()">确定</button>
            </div>
        </div>
    </div>
</div>

<!-- 媒体放大预览（图片/视频通用） -->
<div class="modal-overlay" id="mediaModal" style="display:none;" onclick="hideMediaModal(event)">
    <button type="button" class="hc-media-close" onclick="hideMediaModal()" aria-label="关闭">&times;</button>
    <div class="hc-media-body" onclick="event.stopPropagation()">
        <img id="mediaImg" src="" alt="" style="display:none;">
        <video id="mediaVideo" src="" controls playsinline style="display:none;"></video>
    </div>
</div>

<!-- 长按消息操作面板（撤回/删除/修改积分/删除附件） -->
<div class="modal-overlay sheet-bottom" id="msgActionSheet" onclick="hideMsgActionSheet(event)" style="display:none;">
    <div class="hc-action-sheet" onclick="event.stopPropagation()">
        <button type="button" id="msgActRecall" onclick="xkMsgAction('recall')">撤回</button>
        <button type="button" id="msgActDelete" class="danger" onclick="xkMsgAction('delete')">删除</button>
        <button type="button" id="msgActPoints" onclick="showPointsEditModal()">修改积分</button>
        <button type="button" class="cancel" onclick="hideMsgActionSheet()">取消</button>
    </div>
</div>

<!-- 修改积分弹窗 -->
<div class="modal-overlay" id="pointsEditModal" onclick="hidePointsEditModal(event)" style="display:none;">
    <div class="modal" onclick="event.stopPropagation()">
        <div class="modal-header">
            <span class="modal-title">修改积分</span>
            <button type="button" class="modal-close" onclick="hidePointsEditModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div class="hc-custom-points" style="margin-top:0;">
                <input type="number" id="editPointsInput" min="1" max="100" placeholder="新的积分值（1-100）">
                <button type="button" class="hc-send-btn" style="width:100%;" onclick="submitPointsEdit()">确定</button>
            </div>
        </div>
    </div>
</div>

<script>
var XK_IS_MP = <?= $isMpEnv ? 'true' : 'false' ?> || /miniProgram/i.test(navigator.userAgent);
var XK_SID = <?= $sid ?>;
var XK_TENANT_SLUG = <?= json_encode((string)$tenantSlug, JSON_UNESCAPED_UNICODE) ?>;
var XK_IS_TEACHER = <?= $isTeacher ? 'true' : 'false' ?>;
var XK_CSRF = <?= json_encode((string)$csrfToken) ?>;
var XK_SELF_URL = <?= json_encode((string)$selfUrl) ?>;
var XK_RECORD_TICKET_URL = <?= json_encode((string)$recordTicketUrl) ?>;
var XK_POINTS_PRESETS = <?= json_encode($pointsPresets) ?>;

// UA 判定为 mp 但布局未注入 jweixin 时补一次（wx.miniProgram 需要此 SDK）
if (XK_IS_MP && typeof wx === 'undefined') {
    var jw = document.createElement('script');
    jw.src = 'https://res.wx.qq.com/open/js/jweixin-1.6.0.js';
    document.head.appendChild(jw);
}

function xkIsCsrfError(text) {
    return (text || '').indexOf('安全校验失败') !== -1;
}

// 会话过期/重新登录后重新拉取页面取最新令牌
function xkRefreshCsrfToken(cb) {
    var xhr = new XMLHttpRequest();
    xhr.open('GET', window.location.href, true);
    xhr.withCredentials = true;
    xhr.onload = function () {
        try {
            var m = xhr.responseText.match(/meta\s+name="csrf-token"\s+content="([a-f0-9]{16,})"/);
            if (m && m[1]) {
                XK_CSRF = m[1];
                var tag = document.querySelector('meta[name="csrf-token"]');
                if (tag) tag.setAttribute('content', XK_CSRF);
            }
        } catch (e) {}
        if (cb) cb();
    };
    xhr.onerror = function () { if (cb) cb(); };
    xhr.send();
}

// 统一 POST：显式带 X-CSRF-Token（布局 fetch 注入之外再加一道保险）
function hcPost(url, body) {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-CSRF-Token': XK_CSRF
        },
        body: body
    }).then(function (r) { return r.text().then(function (t) { return { status: r.status, text: t }; }); });
}

function hcHandleResult(r, failTip) {
    if (r.status === 200) {
        try {
            var res = JSON.parse(r.text);
            if (res.success) { location.reload(); return; }
            alert(res.message || failTip);
        } catch (e) { alert(failTip); }
    } else if (r.status === 403 && xkIsCsrfError(r.text)) {
        xkRefreshCsrfToken(function () { alert('安全校验已更新，请重试'); });
    } else {
        alert(failTip);
    }
}

// 文字消息
function sendTextMessage() {
    var input = document.getElementById('messageInput');
    var content = input.value.trim();
    if (!content) return;
    input.value = '';
    sendMessage(1, content, '', 0);
}

function handleKeyPress(e) {
    if (e.key === 'Enter') { e.preventDefault(); sendTextMessage(); }
}

// 新框架没有 upload_file 路由：图片/视频/音频发送填已直传的 URL（七牛/本站 uploads/）
function sendMediaByUrl(type, label) {
    var url = window.prompt('请输入' + label + '\n（需为 http(s):// 开头，或本站 uploads/ 路径）', '');
    if (url === null) return;
    url = url.trim();
    if (!url) return;
    sendMessage(type, '', url, 0);
}

function sendMessage(type, content, filePath, points) {
    var body = 'message_type=' + type
        + '&content=' + encodeURIComponent(content || '')
        + '&file_path=' + encodeURIComponent(filePath || '')
        + '&points=' + (points || 0);
    hcPost(XK_SELF_URL, body).then(function (r) { hcHandleResult(r, '发送失败'); })
        .catch(function () { alert('网络错误，请重试'); });
}

// 积分弹窗
function showPointsModal() {
    var modal = document.getElementById('pointsModal');
    modal.classList.add('active');
    modal.style.display = 'flex';
}
function hidePointsModal(e) {
    if (e && e.target !== e.currentTarget) return;
    var modal = document.getElementById('pointsModal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.style.display = 'none';
}
function sendPoints(points) {
    hidePointsModal();
    sendMessage(5, '', '', points);
}
function sendCustomPoints() {
    var points = parseInt(document.getElementById('customPoints').value, 10) || 0;
    if (points < 1 || points > 100) { alert('积分需在 1-100 之间'); return; }
    sendPoints(points);
}

// 媒体放大预览
function openMediaModal(kind, src) {
    var modal = document.getElementById('mediaModal');
    var img = document.getElementById('mediaImg');
    var vid = document.getElementById('mediaVideo');
    if (!modal || !img || !vid) return;
    if (kind === 'video') {
        img.style.display = 'none';
        img.removeAttribute('src');
        vid.src = src;
        vid.style.display = 'block';
        try { vid.play(); } catch (e) {}
    } else {
        try { vid.pause(); } catch (e) {}
        vid.removeAttribute('src');
        vid.style.display = 'none';
        img.src = src;
        img.style.display = 'block';
    }
    modal.classList.add('active');
    modal.style.display = 'flex';
}
function hideMediaModal(e) {
    if (e && e.target !== e.currentTarget && !(e.target.classList && e.target.classList.contains('hc-media-close'))) return;
    var modal = document.getElementById('mediaModal');
    var vid = document.getElementById('mediaVideo');
    if (vid) {
        try { vid.pause(); } catch (e) {}
        vid.removeAttribute('src');
        vid.style.display = 'none';
    }
    var img = document.getElementById('mediaImg');
    if (img) { img.style.display = 'none'; img.removeAttribute('src'); }
    if (!modal) return;
    modal.classList.remove('active');
    modal.style.display = 'none';
}
function previewImage(src) { openMediaModal('image', src); }

// ===== 录音：小程序票据 → 原生录音页 → 回跳刷新 =====
function onRecordBtnClick() {
    if (XK_IS_MP) { mpStartRecord(); return; }
    alert('请在小程序内使用录音');
}

function mpStartRecord() {
    if (typeof wx === 'undefined' || !wx.miniProgram || !wx.miniProgram.navigateTo) {
        alert('小程序环境加载中，请稍后重试');
        return;
    }
    if (window.__xkMpRecordStarting) return; // 防连点
    window.__xkMpRecordStarting = true;
    var overlay = document.getElementById('recordingOverlay');
    if (overlay) overlay.style.display = 'flex';

    hcPost(XK_RECORD_TICKET_URL, 'submission_id=' + XK_SID)
        .then(function (r) {
            window.__xkMpRecordStarting = false;
            if (overlay) overlay.style.display = 'none';
            var res = null;
            try { res = JSON.parse(r.text); } catch (e) {}
            if (r.status === 200 && res && res.success && res.ticket) {
                window.__xkMpRecordPending = true;
                // 录音页据此回跳本页；去掉 _r 噪音，避免 back 参数被污染
                var backUrl = location.href.split('#')[0]
                    .replace(/([?&])_r=[^&]*/g, '$1')
                    .replace(/[?&]+$/, '');
                wx.miniProgram.navigateTo({
                    url: '/pages/record/record?ticket=' + encodeURIComponent(res.ticket)
                        + '&sid=' + XK_SID
                        + '&tenant=' + encodeURIComponent(XK_TENANT_SLUG)
                        + '&back=' + encodeURIComponent(backUrl)
                });
            } else {
                alert((res && res.message) || '无法发起录音，请刷新页面后重试');
            }
        })
        .catch(function () {
            window.__xkMpRecordStarting = false;
            if (overlay) overlay.style.display = 'none';
            alert('网络错误，请重试');
        });
}

window.addEventListener('pageshow', function () {
    if (window.__xkMpRecordPending) {
        window.__xkMpRecordPending = false;
        setTimeout(function () { location.reload(); }, 100);
    }
});

// ===== 长按消息：撤回 / 删除 / 修改积分 / 删除附件 =====
var xkActionReviewId = 0;
var xkActionMtype = 0;
var xkActionPoints = 0;
var xkActionMode = 'review';
var xkActionPath = '';
var xkPressTimer = null;
var xkPressStartY = 0;
var xkSuppressClick = false;

function xkBindPressTarget(el, onFire) {
    var startPress = function (y) {
        xkPressStartY = y;
        clearTimeout(xkPressTimer);
        xkPressTimer = setTimeout(function () {
            xkPressTimer = null;
            xkSuppressClick = true;
            onFire(el);
        }, 500);
    };
    var cancelPress = function () { clearTimeout(xkPressTimer); xkPressTimer = null; };
    el.addEventListener('pointerdown', function (e) {
        if (e.pointerType === 'mouse' && e.button !== 0) return;
        startPress(e.clientY);
    });
    el.addEventListener('pointermove', function (e) {
        if (xkPressTimer && Math.abs(e.clientY - xkPressStartY) > 10) cancelPress();
    });
    ['pointerup', 'pointerleave'].forEach(function (evt) { el.addEventListener(evt, cancelPress); });
    el.addEventListener('touchstart', function (e) { startPress(e.touches[0].clientY); }, { passive: true });
    el.addEventListener('touchmove', function (e) {
        if (xkPressTimer && Math.abs(e.touches[0].clientY - xkPressStartY) > 10) cancelPress();
    }, { passive: true });
    el.addEventListener('touchend', cancelPress);
    el.addEventListener('contextmenu', function (e) { e.preventDefault(); onFire(el); });
}

function xkBindMediaTap(el, onTap) {
    var startY = 0, startAt = 0, moved = false;
    el.addEventListener('touchstart', function (e) {
        e.preventDefault();
        startY = e.touches[0].clientY;
        startAt = Date.now();
        moved = false;
    }, { passive: false });
    el.addEventListener('touchmove', function (e) {
        if (Math.abs(e.touches[0].clientY - startY) > 10) moved = true;
    }, { passive: true });
    el.addEventListener('touchend', function () {
        if (!moved && Date.now() - startAt < 350) onTap(el);
    });
}

function xkBindMsgLongPress() {
    var bubbles = document.querySelectorAll('.hc-bubble[data-review]');
    for (var i = 0; i < bubbles.length; i++) xkBindPressTarget(bubbles[i], showMsgActionSheet);
    var subImgs = document.querySelectorAll('.hc-bubble[data-sub] img');
    var subTiles = document.querySelectorAll('.hc-bubble[data-sub] .hc-video-tile');
    for (var j = 0; j < subImgs.length; j++) {
        xkBindPressTarget(subImgs[j], showSubFileSheet);
        xkBindMediaTap(subImgs[j], function (el) { previewImage(el.getAttribute('src')); });
    }
    for (var k = 0; k < subTiles.length; k++) {
        xkBindPressTarget(subTiles[k], showSubFileSheet);
        xkBindMediaTap(subTiles[k], function (el) {
            var v = el.querySelector('video');
            if (v) openMediaModal('video', v.getAttribute('src'));
        });
    }
    var revImgs = document.querySelectorAll('.hc-bubble[data-review] img');
    var revTiles = document.querySelectorAll('.hc-bubble[data-review] .hc-video-tile');
    for (var m = 0; m < revImgs.length; m++) {
        xkBindMediaTap(revImgs[m], function (el) { previewImage(el.getAttribute('src')); });
    }
    for (var n = 0; n < revTiles.length; n++) {
        xkBindMediaTap(revTiles[n], function (el) {
            var v = el.querySelector('video');
            if (v) openMediaModal('video', v.getAttribute('src'));
        });
    }
    document.addEventListener('click', function (e) {
        if (xkSuppressClick) {
            xkSuppressClick = false;
            var wrap = document.getElementById('chatMessages');
            if (wrap && wrap.contains(e.target)) { e.stopPropagation(); e.preventDefault(); }
        }
    }, true);
}

function showMsgActionSheet(el) {
    xkActionMode = 'review';
    xkActionPath = '';
    xkActionReviewId = parseInt(el.getAttribute('data-review'), 10) || 0;
    xkActionMtype = parseInt(el.getAttribute('data-mtype'), 10) || 0;
    xkActionPoints = parseInt(el.getAttribute('data-points'), 10) || 0;
    var isMine = el.getAttribute('data-mine') === '1';
    var canRecall = isMine;
    var canDelete = !isMine && XK_IS_TEACHER;
    var canPoints = XK_IS_TEACHER && xkActionMtype === 5;
    if (!canRecall && !canDelete && !canPoints) return;
    var btnRecall = document.getElementById('msgActRecall');
    var btnDelete = document.getElementById('msgActDelete');
    btnRecall.innerText = '撤回';
    btnDelete.innerText = '删除';
    btnRecall.style.display = canRecall ? 'block' : 'none';
    btnDelete.style.display = canDelete ? 'block' : 'none';
    document.getElementById('msgActPoints').style.display = canPoints ? 'block' : 'none';
    var sheet = document.getElementById('msgActionSheet');
    sheet.classList.add('active');
    sheet.style.display = 'flex';
}

function showSubFileSheet(el) {
    xkActionMode = 'file';
    xkActionReviewId = 0;
    xkActionMtype = 0;
    xkActionPoints = 0;
    xkActionPath = el.tagName === 'IMG' ? (el.getAttribute('src') || '') : '';
    if (!xkActionPath) {
        var v = el.querySelector('video');
        xkActionPath = v ? (v.getAttribute('src') || '') : '';
    }
    if (!xkActionPath) return;
    var bubble = el.closest ? el.closest('.hc-bubble[data-mine]') : null;
    var isOwner = bubble ? bubble.getAttribute('data-mine') === '1' : false;
    var canRecall = isOwner;
    var canDelete = !isOwner && XK_IS_TEACHER;
    if (!canRecall && !canDelete) return;
    var btnRecall = document.getElementById('msgActRecall');
    var btnDelete = document.getElementById('msgActDelete');
    document.getElementById('msgActPoints').style.display = 'none';
    btnRecall.style.display = canRecall ? 'block' : 'none';
    btnDelete.style.display = canDelete ? 'block' : 'none';
    if (canRecall) btnRecall.innerText = '撤回';
    if (canDelete) btnDelete.innerText = '删除';
    var sheet = document.getElementById('msgActionSheet');
    sheet.classList.add('active');
    sheet.style.display = 'flex';
}

function hideMsgActionSheet(e) {
    if (e && e.target !== e.currentTarget) return;
    var sheet = document.getElementById('msgActionSheet');
    if (!sheet) return;
    sheet.classList.remove('active');
    sheet.style.display = 'none';
}

function xkMsgAction(op) {
    if (xkActionMode === 'file') {
        if (!xkActionPath) return;
        if (!confirm(op === 'recall' ? '确定撤回这个文件吗？' : '确定删除这个文件吗？')) return;
        var fileBody = 'op=remove_file&path=' + encodeURIComponent(xkActionPath);
        hideMsgActionSheet();
        hcPost(XK_SELF_URL, fileBody).then(function (r) { hcHandleResult(r, '操作失败'); })
            .catch(function () { alert('网络错误，请重试'); });
        return;
    }
    if (!xkActionReviewId) return;
    if (!confirm(op === 'recall' ? '确定撤回这条消息吗？' : '确定删除这条消息吗？')) return;
    hideMsgActionSheet();
    hcPost(XK_SELF_URL, 'op=' + op + '&review_id=' + xkActionReviewId)
        .then(function (r) { hcHandleResult(r, '操作失败'); })
        .catch(function () { alert('网络错误，请重试'); });
}

function showPointsEditModal() {
    hideMsgActionSheet();
    var modal = document.getElementById('pointsEditModal');
    var input = document.getElementById('editPointsInput');
    if (input) input.value = xkActionPoints > 0 ? xkActionPoints : '';
    modal.classList.add('active');
    modal.style.display = 'flex';
}
function hidePointsEditModal(e) {
    if (e && e.target !== e.currentTarget) return;
    var modal = document.getElementById('pointsEditModal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.style.display = 'none';
}
function submitPointsEdit() {
    var v = parseInt(document.getElementById('editPointsInput').value, 10) || 0;
    if (v < 1 || v > 100) { alert('积分需在 1-100 之间'); return; }
    if (!xkActionReviewId) return;
    hidePointsEditModal();
    hcPost(XK_SELF_URL, 'op=update_points&review_id=' + xkActionReviewId + '&points=' + v)
        .then(function (r) { hcHandleResult(r, '修改失败'); })
        .catch(function () { alert('网络错误，请重试'); });
}

document.addEventListener('DOMContentLoaded', function () {
    xkBindMsgLongPress();
    var container = document.getElementById('chatMessages');
    if (container) container.scrollTop = container.scrollHeight;
});
</script>

<?php portal_layout_footer('homework'); ?>
