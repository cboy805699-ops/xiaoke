<?php
/**
 * 创建/编辑字帖（旧 pages/copybook_edit.php 逐项复刻 · PARITY-R1 §3.1 批次 C）。
 * 结构对齐旧版：页头保存按钮（form=copybookForm）→ 提示条（A4 竖版/田字格 1.6cm/楷书/
 * 页眉「每日一练」+登录二维码，原文）→ 基本信息卡（分类下拉、名称、首字示范楷体预览
 * +maxlength=2+hint、练习文字楷体 textarea +「从字库填入」+确认覆盖弹窗+自动填首字
 * +「管理字库」链接+汉字计数）→ 排版设置卡（每行 2-12、每字行数 1-8、排序、A4 只读
 * 「210 × 297 mm」）→ 发布设置卡（启用/停用 radio+hint）→ 底部返回列表+提交。
 * JS 交互逐个保留：首字预览 / 汉字计数 / 从字库填入（空字库 alert + 覆盖 confirm + 自动填首字）。
 *
 * @var ?array $book @var array $errors @var array $values @var array $categories
 * @var array $libraryTexts @var string $action
 */
use App\Auth\Session;
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$flash = Session::get('flash');
if ($flash !== null) {
    Session::forget('flash');
}

$isEdit = $book !== null;
// 旧版选中分类：POST 回显 > 已有字帖 > 创建时 ?category_id > 第一个分类（copybook_edit.php:72-75）
$selectedCategoryId = (int)$values['category_id'];
if ($selectedCategoryId <= 0 && $categories !== []) {
    $selectedCategoryId = (int)$categories[0]['id'];
}
$presetCharValue = (string)$values['preset_char'];
$contentValue = (string)$values['content'];
$contentLen = mb_strlen(preg_replace('/\s+/u', '', $contentValue) ?? '', 'UTF-8');
$statusOn = (int)$values['status'] !== 0;
?>
<style>
/* 旧 css/pages/copybook.css 编辑页结构语义的 xk- 令牌等价实现（页面内 scoped） */
.cbe-tip{display:flex;align-items:flex-start;gap:10px;padding:12px 14px;margin-top:14px;border-radius:12px;background:linear-gradient(135deg,#f8faff 0%,#eef2ff 100%);border:1px solid rgba(78,115,223,.12);font-size:13px;color:#5a6b8c;line-height:1.6}
.cbe-tip i{color:var(--xk-primary,#4e73df);margin-top:2px;flex-shrink:0}
.cbe-card{background:var(--xk-card-bg,#fff);border-radius:16px;padding:18px 16px;margin-top:12px;border:1px solid var(--xk-border,#e5e7eb)}
.cbe-card-head{display:flex;align-items:center;gap:8px;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid var(--xk-border,#f0f2f7);font-size:15px;font-weight:600;color:var(--xk-text,#333)}
.cbe-card-head i{width:28px;height:28px;border-radius:8px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:12px}
.cbe-field{margin-bottom:16px}
.cbe-field:last-child{margin-bottom:0}
.cbe-label{display:block;margin-bottom:8px;font-size:13px;font-weight:500;color:var(--xk-text,#555)}
.cbe-label .req{color:#e74a3b;margin-left:2px}
.cbe-input,.cbe-textarea,.cbe-select{width:100%;box-sizing:border-box;border:1px solid #e4e8f0;border-radius:10px;padding:0 14px;font-size:14px;color:var(--xk-text,#333);background:#fafbfc;outline:none;font-family:inherit;transition:border-color .15s,background .15s,box-shadow .15s}
.cbe-input,.cbe-select{height:44px}
.cbe-textarea{min-height:120px;padding:12px 14px;line-height:1.8;resize:vertical}
.cbe-input:focus,.cbe-textarea:focus,.cbe-select:focus{border-color:var(--xk-primary,#4e73df);background:#fff;box-shadow:0 0 0 3px rgba(78,115,223,.1)}
.cbe-kaiti{font-family:'KaiTi','楷体','STKaiti',serif}
.cbe-hint{margin-top:6px;font-size:12px;color:var(--xk-muted,#999);line-height:1.5}
.cbe-input.readonly{color:var(--xk-muted,#999);font-weight:400;background:#f3f5f9;cursor:default}
.cbe-preset-row{display:flex;align-items:stretch;gap:12px}
.cbe-preset-preview{flex-shrink:0;width:72px;height:72px;border:1px solid #333;border-radius:4px;position:relative;background:#fff;display:flex;align-items:center;justify-content:center}
.cbe-preset-preview::before,.cbe-preset-preview::after{content:'';position:absolute;background:#bbb;pointer-events:none}
.cbe-preset-preview::before{top:50%;left:8%;right:8%;height:1px;transform:translateY(-50%)}
.cbe-preset-preview::after{left:50%;top:8%;bottom:8%;width:1px;transform:translateX(-50%)}
.cbe-preset-char{position:relative;z-index:1;font-family:'KaiTi','楷体','STKaiti',serif;font-size:36px;color:#222;line-height:1}
.cbe-preset-char.is-placeholder{color:#ccc;font-size:28px}
.cbe-preset-input-wrap{flex:1;min-width:0}
.cbe-preset-input-wrap .cbe-input{height:72px;font-size:28px;text-align:center}
.cbe-toolbar{display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap}
.cbe-action-btn{display:inline-flex;align-items:center;justify-content:center;padding:7px 14px;background:#f4f6fb;color:#555;border:none;border-radius:8px;font-size:13px;cursor:pointer;text-decoration:none;transition:background .15s,color .15s}
.cbe-action-btn:hover{background:var(--xk-primary,#4e73df);color:#fff}
.cbe-content-wrap{position:relative}
.cbe-content-wrap .cbe-textarea{min-height:140px;font-size:20px}
.cbe-char-count{margin-top:6px;text-align:right;font-size:12px;color:#aaa}
.cbe-settings-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}
.cbe-settings-grid .cbe-field{margin-bottom:0}
.cbe-settings-grid .cbe-input{text-align:center;font-weight:600;color:var(--xk-primary,#4e73df)}
.cbe-status-group{display:flex;gap:10px}
.cbe-status-option{flex:1;position:relative}
.cbe-status-option input{position:absolute;opacity:0;pointer-events:none}
.cbe-status-option label{display:flex;flex-direction:column;align-items:center;gap:4px;padding:14px 10px;border:2px solid #e8ecf4;border-radius:12px;background:#fafbfc;cursor:pointer;transition:border-color .15s,background .15s}
.cbe-status-option label i{font-size:18px;color:#999}
.cbe-status-option label span{font-size:13px;font-weight:500;color:#666}
.cbe-status-option input:checked + label{border-color:var(--xk-primary,#4e73df);background:#f0f4ff}
.cbe-status-option input:checked + label i,.cbe-status-option input:checked + label span{color:var(--xk-primary,#4e73df)}
.cbe-footer{display:flex;gap:10px;margin-top:4px}
.cbe-footer .xk-btn{flex:1;justify-content:center}
@media (max-width:480px){.cbe-settings-grid{grid-template-columns:1fr}.cbe-preset-row{flex-direction:column;align-items:center}.cbe-preset-input-wrap,.cbe-preset-input-wrap .cbe-input{width:100%}}
</style>

<div class="xk-page-head">
  <h1><i class="fa-solid fa-pen-fancy" style="color:var(--xk-primary,#2563eb)"></i><?= $isEdit ? '编辑字帖' : '创建字帖' ?></h1>
  <div class="xk-page-actions">
    <button type="submit" form="copybookForm" class="xk-btn xk-btn-primary xk-btn-sm"><i class="fa-solid fa-floppy-disk"></i> 保存</button>
  </div>
</div>

<?php admin_layout_flash($flash); ?>
<?php if ($errors !== []): ?>
<div class="xk-flash error" style="margin-top:14px"><?php foreach ($errors as $err): ?><div><i class="fa-solid fa-circle-exclamation"></i> <?= e($err) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" id="copybookForm">
  <?= Csrf::field() ?>
  <div class="cbe-tip">
    <i class="fa-solid fa-circle-info"></i>
    <div>A4 竖版字帖，田字格 1.6cm、楷书。页眉左侧「每日一练」与系统名称，右侧登录二维码；支持打印与下载 A4 图片。</div>
  </div>

  <div class="cbe-card">
    <div class="cbe-card-head"><i class="fa-solid fa-file-lines"></i> 基本信息</div>

    <div class="cbe-field">
      <label class="cbe-label" for="categorySelect">字帖分类 <span class="req">*</span></label>
      <select class="cbe-select" name="category_id" id="categorySelect" required>
        <?php foreach ($categories as $cat): ?>
        <option value="<?= (int)$cat['id'] ?>" <?= $selectedCategoryId === (int)$cat['id'] ? 'selected' : '' ?>><?= e((string)$cat['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="cbe-hint">选择初级 / 中级 / 高级，便于分类管理与一键生成</div>
    </div>

    <div class="cbe-field">
      <label class="cbe-label" for="titleInput">字帖名称 <span class="req">*</span></label>
      <input type="text" class="cbe-input" name="title" id="titleInput"
             value="<?= e((string)$values['title']) ?>"
             placeholder="如：一年级生字练习" required>
    </div>

    <div class="cbe-field">
      <label class="cbe-label" for="presetCharInput">首字示范 <span class="req">*</span></label>
      <div class="cbe-preset-row">
        <div class="cbe-preset-preview" aria-hidden="true">
          <span class="cbe-preset-char cbe-kaiti<?= $presetCharValue === '' ? ' is-placeholder' : '' ?>"
                id="presetPreviewChar"><?= $presetCharValue !== '' ? e($presetCharValue) : '字' ?></span>
        </div>
        <div class="cbe-preset-input-wrap">
          <input type="text" class="cbe-input cbe-kaiti" name="preset_char"
                 id="presetCharInput" value="<?= e($presetCharValue) ?>"
                 placeholder="永" maxlength="2" required autocomplete="off">
          <div class="cbe-hint">用于字帖列表封面展示，填写一个汉字即可</div>
        </div>
      </div>
    </div>

    <div class="cbe-field">
      <label class="cbe-label" for="contentInput">练习文字 <span class="req">*</span></label>
      <div class="cbe-toolbar">
        <button type="button" class="cbe-action-btn" id="fillFromLibraryBtn"><i class="fa-solid fa-book"></i> 从字库填入</button>
        <a class="cbe-action-btn" href="<?= e(TenantResolver::url('copybook/categories', $selectedCategoryId > 0 ? ['category_id' => $selectedCategoryId] : [])) ?>">管理字库</a>
      </div>
      <div class="cbe-content-wrap">
        <textarea class="cbe-textarea cbe-kaiti" name="content" id="contentInput"
                  rows="4" placeholder="天地人日月水火木金土" required><?= e($contentValue) ?></textarea>
        <div class="cbe-char-count"><span id="contentCharCount"><?= $contentLen ?></span> 字</div>
      </div>
      <div class="cbe-hint">每个字生成多行田字格，首格为楷书示范，其余为空格</div>
    </div>
  </div>

  <div class="cbe-card">
    <div class="cbe-card-head"><i class="fa-solid fa-table-cells"></i> 排版设置</div>
    <div class="cbe-settings-grid">
      <div class="cbe-field">
        <label class="cbe-label" for="colsInput">每行格数</label>
        <input type="number" class="cbe-input" id="colsInput" name="cols"
               value="<?= (int)$values['cols'] ?>" min="2" max="12">
        <div class="cbe-hint">建议 8–12 格</div>
      </div>
      <div class="cbe-field">
        <label class="cbe-label" for="rowsInput">每字练习行数</label>
        <input type="number" class="cbe-input" id="rowsInput" name="rows_per_char"
               value="<?= (int)$values['rows_per_char'] ?>" min="1" max="8">
        <div class="cbe-hint">每个字占几行</div>
      </div>
      <div class="cbe-field">
        <label class="cbe-label" for="sortInput">排序</label>
        <input type="number" class="cbe-input" id="sortInput" name="sort_order"
               value="<?= (int)$values['sort_order'] ?>">
        <div class="cbe-hint">数字越小越靠前</div>
      </div>
      <div class="cbe-field">
        <label class="cbe-label" for="a4Input">A4 规格</label>
        <input type="text" class="cbe-input readonly" id="a4Input" value="210 × 297 mm" readonly>
        <div class="cbe-hint">竖版自动分页</div>
      </div>
    </div>
  </div>

  <div class="cbe-card">
    <div class="cbe-card-head"><i class="fa-solid fa-toggle-on"></i> 发布设置</div>
    <div class="cbe-status-group">
      <div class="cbe-status-option">
        <input type="radio" name="status" id="statusOn" value="1"<?= $statusOn ? ' checked' : '' ?>>
        <label for="statusOn"><i class="fa-solid fa-eye"></i><span>启用</span></label>
      </div>
      <div class="cbe-status-option">
        <input type="radio" name="status" id="statusOff" value="0"<?= !$statusOn ? ' checked' : '' ?>>
        <label for="statusOff"><i class="fa-solid fa-eye-slash"></i><span>停用</span></label>
      </div>
    </div>
    <div class="cbe-hint" style="margin-top:12px">启用后会员可在个人中心「字帖打印」中查看</div>
  </div>

  <div class="cbe-footer">
    <a href="<?= e(TenantResolver::url('copybook')) ?>" class="xk-btn xk-btn-ghost"><i class="fa-solid fa-arrow-left"></i> 返回列表</a>
    <button type="submit" class="xk-btn xk-btn-primary"><i class="fa-solid fa-check"></i> <?= $isEdit ? '保存修改' : '创建字帖' ?></button>
  </div>
</form>

<script>
(function () {
    var presetInput = document.getElementById('presetCharInput');
    var presetPreview = document.getElementById('presetPreviewChar');
    var contentInput = document.getElementById('contentInput');
    var contentCount = document.getElementById('contentCharCount');
    var categorySelect = document.getElementById('categorySelect');
    var fillBtn = document.getElementById('fillFromLibraryBtn');
    var libraryTexts = <?= json_encode($libraryTexts, JSON_UNESCAPED_UNICODE) ?>;

    function firstHanChar(text) {
        var chars = Array.from(text || '');
        for (var i = 0; i < chars.length; i++) {
            if (/[\u4e00-\u9fff]/.test(chars[i])) {
                return chars[i];
            }
        }
        return '';
    }

    function updatePresetPreview() {
        var ch = firstHanChar(presetInput.value);
        if (ch) {
            presetPreview.textContent = ch;
            presetPreview.classList.remove('is-placeholder');
        } else {
            presetPreview.textContent = '字';
            presetPreview.classList.add('is-placeholder');
        }
    }

    function countHanChars(text) {
        return Array.from(text || '').filter(function (ch) {
            return /[\u4e00-\u9fff]/.test(ch);
        }).length;
    }

    function updateContentCount() {
        contentCount.textContent = countHanChars(contentInput.value);
    }

    if (presetInput) {
        presetInput.addEventListener('input', updatePresetPreview);
        updatePresetPreview();
    }
    if (contentInput) {
        contentInput.addEventListener('input', updateContentCount);
        updateContentCount();
    }

    if (fillBtn && categorySelect && contentInput) {
        fillBtn.addEventListener('click', function () {
            var cid = categorySelect.value;
            var text = libraryTexts[cid] || libraryTexts[parseInt(cid, 10)] || '';
            if (!text) {
                alert('该分类字库为空，请先到「字库管理」添加汉字');
                return;
            }
            if (contentInput.value && !confirm('将用字库内容覆盖当前练习文字，确定吗？')) {
                return;
            }
            contentInput.value = text;
            updateContentCount();
            if (presetInput && !presetInput.value) {
                presetInput.value = text.charAt(0);
                updatePresetPreview();
            }
        });
    }
})();
</script>
<?php admin_layout_footer(); ?>
