<?php
/**
 * 学生修改当天作业（P10e，迁移自旧 pages/homework_edit.php）：
 * 表单结构与 hc/form-* 类保持旧站一致；新框架无 upload_file 路由，
 * 图片/视频改为填写已直传的 URL（每行一个），不再走文件上传。
 */
require __DIR__ . '/../../portal/views/_layout.php';

portal_layout_header('修改作业', '', '/assets/portal/css/pages/homework_edit.css?v=edit-1');

$oldImages = json_decode((string)($submission['images'] ?? ''), true);
$oldImages = is_array($oldImages) ? $oldImages : [];
$oldVideos = json_decode((string)($submission['videos'] ?? ''), true);
$oldVideos = is_array($oldVideos) ? $oldVideos : [];
$listUrl = $menuUrl('index.php?action=homework_list');
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-edit"></i>编辑作业</div>
        <div class="page-title-actions">
            <a href="<?= e($listUrl) ?>" class="page-title-btn outline"><i class="fa-solid fa-arrow-left"></i>返回</a>
            <button class="page-title-btn green" type="submit" form="homeworkForm"><i class="fa-solid fa-save"></i>保存</button>
        </div>
    </div>
</div>

<div class="form-card">
    <div class="form-title">作业信息</div>
    <?php foreach ($errors as $error): ?>
    <div class="error-msg"><?= e((string)$error) ?></div>
    <?php endforeach; ?>

    <form method="POST" action="<?= e($action) ?>" id="homeworkForm">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

        <div class="form-item">
            <label class="form-label">选择课程 *</label>
            <select class="form-select" name="course_id" required>
                <option value="">请选择课程</option>
                <?php foreach ($courses as $cid => $cname): ?>
                <option value="<?= (int)$cid ?>"<?= (int)($submission['course_id'] ?? 0) === (int)$cid ? ' selected' : '' ?>><?= e($cname) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-item">
            <label class="form-label">文字说明</label>
            <textarea class="form-textarea" name="content" placeholder="请描述您的作业内容..."><?= e((string)($submission['content'] ?? '')) ?></textarea>
        </div>

        <div class="form-item">
            <label class="form-label">图片 URL（每行一个，最多 20 个）</label>
            <?php if ($oldImages): ?>
            <div class="existing-images">
                <div class="existing-images-title">已上传的图片：</div>
                <div class="image-grid">
                    <?php foreach ($oldImages as $img): ?>
                    <img src="<?= e((string)$img) ?>" onclick="previewImage(this.src)" class="image-thumb">
                    <?php endforeach; ?>
                </div>
                <div class="form-hint">提交新 URL 将替换原有图片</div>
            </div>
            <?php endif; ?>
            <textarea class="form-input" name="images" rows="4" placeholder="https://... 或 uploads/...（每行一个）"><?= e(implode("\n", array_map('strval', $oldImages))) ?></textarea>
            <div class="form-hint">支持 http(s) 直传链接或本站 uploads/ 路径，每行一个；新框架不提供文件上传入口。</div>
        </div>

        <div class="form-item">
            <label class="form-label">视频 URL（每行一个）</label>
            <?php if ($oldVideos): ?>
            <div class="existing-images">
                <div class="existing-images-title">已上传的视频：</div>
                <?php foreach ($oldVideos as $vid): ?>
                <video src="<?= e((string)$vid) ?>" controls class="video-thumb"></video>
                <?php endforeach; ?>
                <div class="form-hint">提交新 URL 将替换原有视频</div>
            </div>
            <?php endif; ?>
            <textarea class="form-input" name="videos" rows="3" placeholder="https://... 或 uploads/...（每行一个）"><?= e(implode("\n", array_map('strval', $oldVideos))) ?></textarea>
            <div class="form-hint">支持 http(s) 直传链接或本站 uploads/ 路径，每行一个。</div>
        </div>
    </form>
</div>

<!-- 图片预览 -->
<div class="modal-overlay" id="imagePreviewOverlay" onclick="hideImagePreview()">
    <div class="modal-content">
        <img id="previewImage" src="">
    </div>
</div>

<script>
function previewImage(src) {
    document.getElementById('previewImage').src = src;
    document.getElementById('imagePreviewOverlay').style.display = 'flex';
}
function hideImagePreview() {
    document.getElementById('imagePreviewOverlay').style.display = 'none';
}
</script>

<?php portal_layout_footer('homework'); ?>
