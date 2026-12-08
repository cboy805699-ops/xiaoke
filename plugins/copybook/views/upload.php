<?php
/**
 * 上传字帖（旧 pages/copybook_upload.php 158 行整页复刻 · PARITY-R1 §3.3 批次 C）。
 * 结构对齐旧版：页头（返回）→ 上传卡：字帖名称*（maxlength=100）、文件选择（隐藏 input
 * accept 动态切换：「手机文件（PDF）」/「手机相册（图片）」双按钮；小程序 web-view 内追加
 * 「微信文件选 PDF（推荐）」按钮走 mp_copybook_ticket 票据 → wx.miniProgram.navigateTo
 * pdfpick 原生页 → 回跳刷新）、文件名回显、未选文件 alert、tip 文案两条原文。
 * 写操作 POST+CSRF；上传走旧 createCopybookFromUpload（bootLegacyServices 只读复用）。
 * 与旧版一致：本页不引入 jweixin 脚本（wx.miniProgram 由 web-view 环境提供，缺失时 alert）。
 *
 * @var string $error @var string $titleValue @var bool $isMp
 * @var string $mpBackUrl @var string $ticketUrl @var string $tenantSlug @var string $listUrl
 */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

// 票据 JS 读取 meta[name="csrf-token"]（与旧版一致；置于 body 顶部便于检索）
if ($isMp) {
    echo '<meta name="csrf-token" content="' . e(Csrf::token()) . '">';
}
?>
<style>
.cbu-card{background:var(--xk-card-bg,#fff);border-radius:16px;padding:18px 16px;margin-top:12px;border:1px solid var(--xk-border,#e5e7eb)}
.cbu-field{margin-bottom:14px}
.cbu-label{display:block;font-size:13px;color:#64748b;margin-bottom:6px}
.cbu-input{width:100%;height:42px;padding:0 12px;border:1px solid #e3e6ea;border-radius:8px;font-size:14px;box-sizing:border-box;font-family:inherit;background:#fafbfc}
.cbu-input:focus{outline:none;border-color:var(--xk-primary,#4e73df)}
.cbu-picker{display:flex;gap:10px}
.cbu-pick-btn{flex:1;padding:11px 8px;border:1px solid var(--xk-primary,#4e73df);border-radius:8px;background:#eef2ff;color:var(--xk-primary,#4e73df);font-size:13px;font-weight:700;cursor:pointer;font-family:inherit}
.cbu-pick-btn:active{background:#dfe7ff}
.cbu-pick-btn.mp{background:var(--xk-primary,#4e73df);color:#fff;border-color:var(--xk-primary,#4e73df);flex:1.6}
.cbu-pick-btn.mp:active{background:#3f61c4}
.cbu-pick-btn.mp[disabled]{opacity:.6}
.cbu-filename{margin-top:8px;padding:8px 10px;border:1px dashed #d7dce3;border-radius:8px;background:#f8fafc;font-size:12px;color:#475569;word-break:break-all}
.cbu-tip{margin-top:12px;font-size:12px;color:#94a3b8;line-height:1.6}
.cbu-error{margin-bottom:12px;padding:10px 12px;border-radius:8px;background:#fee;color:#f56c6c;font-size:13px}
.cbu-submit{width:100%;padding:12px;border:none;border-radius:8px;background:linear-gradient(135deg,#4e73df,#224abe);color:#fff;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit}
</style>

<div class="xk-page-head">
  <h1><i class="fa-solid fa-file-arrow-up" style="color:var(--xk-primary,#2563eb)"></i>上传字帖</h1>
  <div class="xk-page-actions">
    <a href="<?= e($listUrl) ?>" class="xk-btn xk-btn-ghost xk-btn-sm"><i class="fa-solid fa-arrow-left"></i> 返回</a>
  </div>
</div>

<div class="cbu-card">
  <?php if ($error !== ''): ?>
  <div class="cbu-error"><?= e($error) ?></div>
  <?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="cbu-form">
    <?= Csrf::field() ?>
    <div class="cbu-field">
      <label for="cbTitle">字帖名称 *</label>
      <input type="text" id="cbTitle" name="title" value="<?= e($titleValue) ?>" placeholder="例如：硬笔楷书基础教程" maxlength="100" required>
    </div>
    <div class="cbu-field">
      <label>字帖文件 *（PDF / JPG / PNG，PDF 最大 50MB，图片最大 20MB）</label>
      <input type="file" name="file" id="copybookFileInput" accept="application/pdf,.pdf" style="display:none;">
      <div class="cbu-picker">
        <?php if ($isMp && $mpBackUrl !== ''): ?>
        <button type="button" class="cbu-pick-btn mp" id="copybookMpPickBtn"><i class="fa-solid fa-file-pdf"></i> 微信文件选 PDF（推荐）</button>
        <?php endif; ?>
        <button type="button" class="cbu-pick-btn" onclick="pickCopybookFile('pdf')"><i class="fa-solid fa-folder-open"></i> 手机文件（PDF）</button>
        <button type="button" class="cbu-pick-btn" onclick="pickCopybookFile('image')"><i class="fa-solid fa-image"></i> 手机相册（图片）</button>
      </div>
      <div class="cbu-filename" id="copybookFileName">未选择文件</div>
      <?php if ($isMp && $mpBackUrl !== ''): ?>
      <div class="cbu-tip">小程序内推荐点「微信文件选 PDF」：直接列出微信里收到过的 PDF 文件，点选即传。若 PDF 存在手机文件管理里（如浏览器下载的），用「手机文件」按钮浏览选择。</div>
      <?php else: ?>
      <div class="cbu-tip">PDF 从「手机文件」选取（文件管理 / 文档），图片从「手机相册」选取。</div>
      <?php endif; ?>
    </div>
    <button type="submit" class="cbu-submit"><i class="fa-solid fa-cloud-arrow-up"></i> 上传字帖</button>
  </form>
  <div class="cbu-tip">上传后学生端字帖列表即可看到，学生点击可直接下载原文件。</div>
</div>

<script>
// 手机上「图片+PDF 混合 accept」会被微信内核直接带进相册选择器，拿不到文件入口；
// 拆成两个入口，点击时再给隐藏 input 设置对应的 accept，分别调起文件管理器 / 相册
function pickCopybookFile(kind) {
    var input = document.getElementById('copybookFileInput');
    if (!input) return;
    input.accept = kind === 'pdf' ? 'application/pdf,.pdf' : 'image/jpeg,image/png,.jpg,.jpeg,.png';
    input.click();
}
(function () {
    var input = document.getElementById('copybookFileInput');
    var nameEl = document.getElementById('copybookFileName');
    var form = document.querySelector('.cbu-form');
    if (input && nameEl) {
        input.addEventListener('change', function () {
            nameEl.textContent = (input.files && input.files.length) ? input.files[0].name : '未选择文件';
        });
    }
    if (form && input) {
        form.addEventListener('submit', function (e) {
            if (!input.files || !input.files.length) {
                e.preventDefault();
                alert('请先选择字帖文件：PDF 用「手机文件」，图片用「手机相册」');
            }
        });
    }
})();

// 小程序内「微信文件选 PDF」：签发一次性票据 → 跳原生选 PDF 页 → 上传成功后自动返回并刷新
(function () {
    var mpBtn = document.getElementById('copybookMpPickBtn');
    if (!mpBtn) return;
    var meta = document.querySelector('meta[name="csrf-token"]');
    var csrf = meta ? meta.getAttribute('content') : '';
    var ticketUrl = <?= json_encode($ticketUrl, JSON_UNESCAPED_UNICODE) ?>;
    var tenant = <?= json_encode($tenantSlug, JSON_UNESCAPED_UNICODE) ?>;
    var backUrl = <?= json_encode($mpBackUrl, JSON_UNESCAPED_UNICODE) ?>;

    mpBtn.addEventListener('click', function () {
        if (mpBtn.disabled) return;
        var titleInput = document.querySelector('.cbu-form input[name="title"]');
        var title = titleInput ? titleInput.value.replace(/^\s+|\s+$/g, '') : '';
        if (!title) {
            alert('请先填写字帖名称，再从微信选择 PDF');
            if (titleInput) titleInput.focus();
            return;
        }
        mpBtn.disabled = true;
        var body = new URLSearchParams();
        body.set('title', title);
        fetch(ticketUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf },
            body: body.toString()
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                mpBtn.disabled = false;
                if (!res || !res.success) {
                    alert((res && res.message) ? res.message : '发起失败，请稍后重试');
                    return;
                }
                if (typeof wx === 'undefined' || !wx.miniProgram || !wx.miniProgram.navigateTo) {
                    alert('请在小程序内使用此功能');
                    return;
                }
                var mpUrl = '/pages/pdfpick/pdfpick?ticket=' + encodeURIComponent(res.ticket)
                    + '&tenant=' + encodeURIComponent(tenant)
                    + '&back=' + encodeURIComponent(backUrl);
                wx.miniProgram.navigateTo({ url: mpUrl });
            })
            .catch(function () {
                mpBtn.disabled = false;
                alert('网络异常，请重试');
            });
    });
})();
</script>
<?php admin_layout_footer(); ?>
