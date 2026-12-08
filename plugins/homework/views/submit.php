<?php
/**
 * 提交作业（学员简版 · R2-E0 设计系统 + E1-F1 旧版功能还原）。
 * 上传链路、预览删除、直传校验、通知与完成卡按旧 pages/homework_submit.php 补回；
 * 保留新版增量的「文字说明」与按课程粒度的当日拦截。
 *
 * @var array $courses @var array $errors @var array|null $todaySubmission
 * @var int $postedCourseId @var string $postedContent
 */
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;

$errors = $errors ?? [];
$todaySubmission = $todaySubmission ?? null;
$postedCourseId = (int)($postedCourseId ?? 0);
$postedContent = (string)($postedContent ?? '');

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('上传作业', '学员', '', false, '/assets/portal/css/pages/homework_submit.css?v=pages-3');
$flash = CourseStudentService::flashGet();
?>
<div class="hw-page">
<div class="xk-page-head">
  <h1><i class="fa-solid fa-upload" style="color:var(--xk-primary)"></i>提交作业</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-sm xk-btn-ghost" href="<?= e(TenantResolver::url('homework/mine')) ?>"><i class="fa-solid fa-list"></i>作业列表</a>
  </div>
</div>
<?php admin_layout_flash($flash); ?>

<?php if ($todaySubmission !== null): ?>
<div class="xk-card">
  <div class="already-submitted">
    <div class="success-icon"><i class="fa-solid fa-check-circle"></i></div>
    <h3>今天已提交过作业</h3>
    <p>您今天已经提交过《<?= e((string)($todaySubmission['course_name'] ?? '')) ?>》的作业，如需修改请点击下方按钮。</p>
    <div class="action-buttons">
      <a class="xk-btn xk-btn-primary" href="<?= e(TenantResolver::url('homework/edit/' . (int)$todaySubmission['id'])) ?>"><i class="fa-solid fa-edit"></i>修改作业</a>
      <a class="xk-btn xk-btn-ghost" href="<?= e(TenantResolver::url('homework/mine')) ?>"><i class="fa-solid fa-list"></i>返回列表</a>
    </div>
    <a class="hw-more-link" href="<?= e(TenantResolver::url('homework/submit', ['new' => 1])) ?>">继续提交其他课程</a>
  </div>
</div>
<?php else: ?>
<div class="xk-card" style="max-width:620px">
<?php if ($errors !== []): ?>
  <div class="xk-flash error"><?php foreach ($errors as $x): ?><div><i class="fa-solid fa-circle-exclamation"></i> <?= e($x) ?></div><?php endforeach; ?></div>
<?php endif; ?>
<?php if ($courses === []): ?>
  <div class="xk-empty"><i class="fa-solid fa-book-open xk-empty-icon"></i>您还没有报名任何课程
    <a class="hw-empty-link" href="<?= e(TenantResolver::url('course/list')) ?>"><i class="fa-solid fa-book-open"></i>去选课</a>
  </div>
<?php else: ?>
  <div class="hw-card-title"><i class="fa-solid fa-upload"></i> 上传作业</div>
  <form id="submitForm" method="post" enctype="multipart/form-data" action="<?= e(TenantResolver::url('homework/submit')) ?>">
    <?= \App\Core\Csrf::field() ?>
    <div class="form-group">
      <label for="course_id"><i class="fa-solid fa-book"></i>选择课程 <span class="required">*</span></label>
      <select id="course_id" name="course_id" required>
        <option value="0">请选择课程</option>
<?php foreach ($courses as $c): ?>
        <option value="<?= (int)$c['id'] ?>"<?= $postedCourseId === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
<?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="content"><i class="fa-solid fa-pen-to-square"></i>文字说明</label>
      <textarea id="content" name="content" rows="5"><?= e($postedContent) ?></textarea>
      <small class="form-hint">文字说明与图片/视频至少填写一项</small>
    </div>
    <div class="form-group">
      <label><i class="fa-solid fa-cloud-arrow-up"></i>上传图片 / 视频</label>
      <div class="upload-btn-row">
        <button type="button" class="upload-btn" id="btnPickImages"><i class="fa-solid fa-image"></i><span>图片</span></button>
        <button type="button" class="upload-btn" id="btnPickVideos"><i class="fa-solid fa-video"></i><span>视频</span></button>
      </div>
      <input type="file" name="images[]" id="imagesInput" accept="image/*" multiple hidden>
      <input type="file" name="videos[]" id="videosInput" accept="video/*" multiple hidden>
      <small class="form-hint"><i class="fa-solid fa-info-circle"></i>可上传多张图片和多个视频，上传后可在下方删除（各最多 20 个）</small>
      <div class="upload-list" id="uploadList"></div>
    </div>
    <button type="submit" class="xk-btn xk-btn-primary hw-submit"><i class="fa-solid fa-paper-plane"></i>提交作业</button>
  </form>
<?php endif; ?>
</div>
<?php endif; ?>
</div>

<!-- 图片压缩直传 + 视频原样直传；未启用云存储或上传失败时回退服务器中转 -->
<script src="/assets/portal/js/upload-helper.js?v=5"></script>
<script>
(function () {
    var imagesInput = document.getElementById('imagesInput');
    var videosInput = document.getElementById('videosInput');
    var uploadList = document.getElementById('uploadList');
    var submitForm = document.getElementById('submitForm');
    if (!imagesInput || !videosInput || !uploadList || !submitForm) return;

    var pendingImages = [];
    var pendingVideos = [];
    var supportsDataTransfer = (typeof DataTransfer !== 'undefined');
    var MAX_FILES = 20;

    function syncInput(input, files) {
        if (!supportsDataTransfer) return;
        try {
            var dt = new DataTransfer();
            for (var i = 0; i < files.length; i++) dt.items.add(files[i]);
            input.files = dt.files;
        } catch (e) { /* 个别内核不支持时降级：仅能整批重选 */ }
    }

    function formatSize(size) {
        if (size >= 1024 * 1024) return (size / 1024 / 1024).toFixed(1) + 'MB';
        return Math.max(1, Math.round(size / 1024)) + 'KB';
    }

    function renderList() {
        uploadList.innerHTML = '';
        pendingImages.forEach(function (item, idx) { uploadList.appendChild(buildItem('image', item, idx)); });
        pendingVideos.forEach(function (item, idx) { uploadList.appendChild(buildItem('video', item, idx)); });
        uploadList.style.display = (pendingImages.length + pendingVideos.length) > 0 ? 'block' : 'none';
    }

    function buildItem(kind, item, idx) {
        var row = document.createElement('div');
        row.className = 'upload-item';
        if (kind === 'image' && item.url) {
            var thumb = document.createElement('img');
            thumb.className = 'upload-thumb';
            thumb.src = item.url;
            row.appendChild(thumb);
        } else {
            var icon = document.createElement('span');
            icon.className = 'upload-icon';
            icon.innerHTML = '<i class="fa-solid ' + (kind === 'video' ? 'fa-film' : 'fa-image') + '"></i>';
            row.appendChild(icon);
        }
        var info = document.createElement('div');
        info.className = 'upload-info';
        var name = document.createElement('div');
        name.className = 'upload-name';
        name.textContent = item.file.name || (kind === 'video' ? '视频' : '图片');
        var size = document.createElement('div');
        size.className = 'upload-size';
        size.textContent = formatSize(item.file.size || 0);
        info.appendChild(name);
        info.appendChild(size);
        row.appendChild(info);
        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'upload-delete';
        del.innerHTML = '<i class="fa-solid fa-trash-can"></i>';
        del.setAttribute('aria-label', '删除');
        del.addEventListener('click', function () {
            if (kind === 'image') {
                pendingImages.splice(idx, 1);
                if (item.url) URL.revokeObjectURL(item.url);
                syncInput(imagesInput, pendingImages.map(function (x) { return x.file; }));
            } else {
                pendingVideos.splice(idx, 1);
                syncInput(videosInput, pendingVideos.map(function (x) { return x.file; }));
            }
            renderList();
        });
        row.appendChild(del);
        return row;
    }

    function acceptFiles(input, kind) {
        var target = (kind === 'image') ? pendingImages : pendingVideos;
        var room = Math.max(0, MAX_FILES - target.length);
        var incoming = Array.prototype.slice.call(input.files || []).slice(0, room);
        if (!incoming.length) return;
        incoming.forEach(function (f) {
            var item = { file: f, url: '' };
            if (kind === 'image' && typeof URL !== 'undefined' && URL.createObjectURL) {
                try { item.url = URL.createObjectURL(f); } catch (e) {}
            }
            target.push(item);
        });
        if (supportsDataTransfer) {
            input.value = '';
            syncInput(input, target.map(function (x) { return x.file; }));
        }
        renderList();
    }

    document.getElementById('btnPickImages').addEventListener('click', function () { imagesInput.click(); });
    document.getElementById('btnPickVideos').addEventListener('click', function () { videosInput.click(); });
    imagesInput.addEventListener('change', function () { acceptFiles(imagesInput, 'image'); });
    videosInput.addEventListener('change', function () { acceptFiles(videosInput, 'video'); });

    var submitBtn = submitForm.querySelector('button[type=submit]');
    var contentField = document.getElementById('content');

    submitForm.addEventListener('submit', function (e) {
        var hasText = !!(contentField && contentField.value.trim() !== '');
        if (!pendingImages.length && !pendingVideos.length && !hasText) {
            e.preventDefault();
            alert('请先选择要上传的图片或视频');
            return;
        }
        if (!window.XkUpload) return; // 直传脚本不可用：文件原样走服务器中转

        e.preventDefault();
        if (submitBtn) submitBtn.disabled = true;
        var imageUrls = [];
        var videoUrls = [];
        var step = 0;

        function resetBtn() {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i>提交作业';
            }
        }
        function fallback() { resetBtn(); submitForm.submit(); }
        function finish() {
            imageUrls.forEach(function (u) {
                var hidden = document.createElement('input');
                hidden.type = 'hidden'; hidden.name = 'image_urls[]'; hidden.value = u;
                submitForm.appendChild(hidden);
            });
            videoUrls.forEach(function (u) {
                var hidden = document.createElement('input');
                hidden.type = 'hidden'; hidden.name = 'video_urls[]'; hidden.value = u;
                submitForm.appendChild(hidden);
            });
            imagesInput.disabled = true;
            videosInput.disabled = true;
            resetBtn();
            submitForm.submit();
        }
        function uploadOne() {
            if (step === 0) {
                if (imageUrls.length >= pendingImages.length) { step = 1; uploadOne(); return; }
                if (submitBtn) submitBtn.textContent = '图片上传中 ' + (imageUrls.length + 1) + '/' + pendingImages.length + '…';
                XkUpload.uploadImage(pendingImages[imageUrls.length].file, 'homework').then(function (url) {
                    imageUrls.push(url); uploadOne();
                }).catch(fallback);
            } else {
                if (videoUrls.length >= pendingVideos.length) { finish(); return; }
                if (submitBtn) submitBtn.textContent = '视频上传中 ' + (videoUrls.length + 1) + '/' + pendingVideos.length + '…';
                XkUpload.uploadMedia(pendingVideos[videoUrls.length].file, 'homework').then(function (url) {
                    videoUrls.push(url); uploadOne();
                }).catch(fallback);
            }
        }
        uploadOne();
    });
})();
</script>

<?php admin_layout_student_footer_nav(); echo '</div></body></html>';
