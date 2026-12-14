<?php /** @var array|null $item @var array $errors @var array $values @var string $action */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 pages/news_edit.php form-card 表单视觉回退；
   样式取旧 css/pages/news_edit.css 的 token 化等价实现（页内 scoped，先例 copybook/views/form.php）；
   字段契约不变。DF-004：正文 textarea 挂载 system 插件共享 KindEditor 模板（见本文件末尾）。 */
admin_layout_header($item === null ? '新建新闻' : '编辑新闻', '教务', TenantResolver::url('/news'), false);
$e = 'htmlspecialchars';
?>
<style>
/* 旧 css/pages/news_edit.css token 化等价实现（剔除 .header/.save-btn 顶栏块） */
.form-card { background: var(--xk-surface); margin: 0 0 15px; border-radius: var(--xk-radius-sm); padding: 20px; box-shadow: var(--xk-shadow); border: 1px solid var(--xk-border); }
.form-title { font-size: 15px; font-weight: bold; color: var(--xk-text); margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid var(--xk-border); }
.form-item { margin-bottom: 15px; }
.form-label { display: block; margin-bottom: 8px; font-size: 13px; color: var(--xk-text-2); }
.form-input, .form-textarea, .form-select { width: 100%; border: 1px solid var(--xk-border); border-radius: 8px; padding: 0 12px; font-size: 14px; outline: none; background: var(--xk-surface); color: var(--xk-text); box-sizing: border-box; }
.form-input { height: 42px; }
.form-textarea { min-height: 150px; padding: 12px; resize: vertical; line-height: 1.6; }
.form-select { height: 42px; }
.form-input:focus, .form-textarea:focus, .form-select:focus { border-color: var(--xk-primary); box-shadow: var(--xk-focus-ring); }
.upload-area { border: 2px dashed var(--xk-border); border-radius: 8px; padding: 20px; text-align: center; cursor: pointer; transition: all 0.3s; }
.upload-area:hover { border-color: var(--xk-primary); background: #f8f9fa; }
.upload-icon { font-size: 40px; color: var(--xk-primary); margin-bottom: 10px; }
.upload-text { font-size: 13px; color: var(--xk-text-3); }
.current-image { margin-bottom: 10px; text-align: center; }
.preview-image { max-width: 100%; max-height: 150px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
.news-form-actions { display: grid; grid-template-columns: 1fr 1.4fr; gap: 10px; margin-top: 8px; padding-top: 16px; border-top: 1px solid #f1f5f9; }
.news-btn-back, .news-btn-save { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 44px; border-radius: 8px; font-size: 14px; font-weight: 700; text-decoration: none; cursor: pointer; box-sizing: border-box; }
.news-btn-back { background: var(--xk-surface); color: var(--xk-text-2); border: 1px solid var(--xk-border); }
.news-btn-save { border: 0; background: var(--xk-teal); color: #fff; }
.news-btn-save:active { background: var(--xk-teal-light); }
</style>

<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-pen-to-square"></i><?= $item === null ? '新建新闻' : '编辑新闻' ?></div>
        <div class="page-title-actions">
            <a href="<?= $e(TenantResolver::url('/news')) ?>" class="xk-link-btn"><i class="fa-solid fa-arrow-left"></i> 返回</a>
        </div>
    </div>
</div>

<?php foreach ($errors as $msg): ?>
<div class="flash error"><?= $e($msg) ?></div>
<?php endforeach; ?>

<div class="form-card">
    <div class="form-title">新闻信息</div>
    <form id="news-form" method="post" action="<?= $e($action) ?>" enctype="multipart/form-data">
        <?= \App\Core\Csrf::field() ?>
        <div class="form-item">
            <label class="form-label">标题 *</label>
            <input type="text" class="form-input" name="title" value="<?= $e($values['title']) ?>" placeholder="请输入新闻标题" required>
        </div>
        <div class="form-item">
            <label class="form-label">摘要</label>
            <textarea class="form-textarea" name="summary" rows="2" style="min-height:70px"><?= $e($values['summary']) ?></textarea>
        </div>
        <div class="form-item">
            <label class="form-label">内容 *</label>
            <textarea id="content" class="form-textarea" name="content" rows="10"><?= $e($values['content']) ?></textarea>
        </div>
        <div class="form-item">
            <label class="form-label">封面图 URL</label>
            <input type="text" class="form-input" name="cover_image" value="<?= $e($values['cover_image']) ?>" placeholder="https://... 或 /uploads/...">
        </div>
        <div class="form-item">
            <label class="form-label">或上传封面图（优先于 URL）</label>
            <div class="upload-area" onclick="this.querySelector('input[type=file]').click()">
                <i class="fa-solid fa-image upload-icon"></i>
                <div class="upload-text">点击上传封面图</div>
                <input type="file" name="cover_image" accept="image/*" style="display:none">
            </div>
        </div>
        <div class="form-item">
            <label class="form-label">作者</label>
            <input type="text" class="form-input" name="author" value="<?= $e($values['author']) ?>" placeholder="请输入作者">
        </div>
        <div class="form-item">
            <label class="form-label">状态</label>
            <select class="form-select" name="status">
                <option value="1" <?= $values['status'] === 1 ? 'selected' : '' ?>>发布</option>
                <option value="0" <?= $values['status'] === 0 ? 'selected' : '' ?>>草稿</option>
            </select>
        </div>
        <div class="news-form-actions">
            <a href="<?= $e(TenantResolver::url('/news')) ?>" class="news-btn-back">取消</a>
            <button type="submit" class="news-btn-save"><i class="fa-solid fa-save"></i> 保存</button>
        </div>
    </form>
</div>
<?php
/* DF-004：复用 system 插件共享 KindEditor 资源（旧 templates/kindeditor_assets.php 移植）；
   资源路径/上传端点/CSRF 均由模板经 TenantResolver::url + Csrf::token 解析，无硬编码租户。 */
echo view('system::kindeditor_assets', [
    'editorFieldId' => 'content',
    'editorFormId' => 'news-form',
]);
admin_layout_footer();
?>
