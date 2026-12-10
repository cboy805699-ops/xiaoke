<?php
/**
 * DF-004 共享富文本资源模板（system 插件共享视图；迁移自旧 templates/kindeditor_assets.php:1-265）。
 * 任何租户端富文本页（news/edit、后续 page_content_manage/campus_poster 等）均可复用：
 *   echo view('system::kindeditor_assets', ['editorFieldId'=>'content','editorFormId'=>'news-form']);
 * 变量：$editorFieldId（默认 content）、$editorFormId（默认空）、$editorHeight（默认 360px）、
 *       $editorAssetsBase（静态资源根，默认 /assets/portal/kindeditor/）、
 *       $editorUploadHelper（直传助手，默认 /assets/portal/js/upload-helper.js?v=5）。
 * 框架对齐：旧 appUrl('kindeditor_upload') → TenantResolver::url('system/upload/kindeditor')；
 *           旧 csrfToken() → meta[name=csrf-token]（由 App\Core\Csrf::token() 输出）；
 *           无租户/站点硬编码，资源与端点全部经框架解析。
 */
use App\Core\Csrf;
use App\Tenant\TenantResolver;

$editorFieldId = $editorFieldId ?? 'content';
$editorFormId = $editorFormId ?? '';
$editorHeight = $editorHeight ?? '360px';
$editorAssetsBase = $editorAssetsBase ?? '/assets/portal/kindeditor/';
$editorUploadHelper = $editorUploadHelper ?? '/assets/portal/js/upload-helper.js?v=5';
$uploadJson = TenantResolver::url('system/upload/kindeditor');
?>
<link rel="stylesheet" href="<?= e($editorAssetsBase) ?>themes/default/default.css">
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<style>
#<?= e($editorFieldId) ?> {
    width: 100%;
    height: <?= e($editorHeight) ?>;
    visibility: hidden;
}
.form-item .ke-container,
.ke-container {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}
.ke-toolbar .ke-outline {
    cursor: pointer;
}
.ke-edit iframe {
    background: #fff;
}

@media (max-width: 768px) {
    .ke-dialog {
        position: fixed !important;
        left: 8px !important;
        right: 8px !important;
        top: 50% !important;
        transform: translateY(-50%) !important;
        width: calc(100vw - 16px) !important;
        max-width: calc(100vw - 16px) !important;
        box-sizing: border-box;
    }
    .ke-dialog-content,
    .ke-dialog-body,
    .ke-dialog-footer {
        width: 100% !important;
        box-sizing: border-box;
    }
    .ke-dialog-body {
        overflow-x: hidden;
        overflow-y: auto;
        max-height: 65vh;
    }
    .ke-dialog-body > div {
        padding: 12px !important;
        box-sizing: border-box;
    }
    .ke-dialog-row label {
        display: block !important;
        width: auto !important;
        margin: 0 0 6px !important;
    }
    .ke-dialog-row .ke-input-text {
        display: block !important;
        width: 100% !important;
        max-width: 100% !important;
        box-sizing: border-box;
        margin: 0 0 8px !important;
    }
    .ke-dialog-row .ke-upload-button,
    .ke-dialog-row .ke-upload-area {
        display: block !important;
        width: 100% !important;
        box-sizing: border-box;
    }
    .ke-dialog-row .ke-button-common {
        width: 100%;
        box-sizing: border-box;
        text-align: center;
    }
}
</style>
<script charset="utf-8" src="<?= e($editorAssetsBase) ?>kindeditor-all-min.js"></script>
<script charset="utf-8" src="<?= e($editorAssetsBase) ?>lang/zh-CN.js"></script>
<script charset="utf-8" src="<?= e($editorUploadHelper) ?>"></script>
<script>
(function() {
    var fieldId = <?= json_encode($editorFieldId, JSON_UNESCAPED_UNICODE) ?>;
    var formId = <?= json_encode($editorFormId, JSON_UNESCAPED_UNICODE) ?>;
    var editorHeight = <?= json_encode($editorHeight, JSON_UNESCAPED_UNICODE) ?>;
    var uploadJson = <?= json_encode($uploadJson, JSON_UNESCAPED_UNICODE) ?>;
    var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    /**
     * 接管工具栏「图片」按钮：图片压缩后直传七牛（服务器只签凭证）；
     * 未启用直传时压缩后仍走 kindeditor_upload 服务器中转，与旧行为一致。
     */
    function setupEditorImageUpload(editor, relayUrl, csrf) {
        if (!editor || !editor.container || !window.XkUpload) return;
        var status = document.createElement('div');
        status.style.cssText = 'position:absolute;right:10px;top:34px;z-index:99;display:none;'
            + 'background:#fffbe6;border:1px solid #f0d060;border-radius:4px;padding:4px 10px;'
            + 'font-size:12px;color:#8a6d00;box-shadow:0 1px 4px rgba(0,0,0,.15);';
        if (!editor.container.style.position) {
            editor.container.style.position = 'relative';
        }
        editor.container.appendChild(status);
        function show(t) { status.textContent = t; status.style.display = 'block'; }
        function hide() { status.style.display = 'none'; }

        var picker = document.createElement('input');
        picker.type = 'file';
        picker.accept = 'image/*';
        picker.style.display = 'none';
        document.body.appendChild(picker);
        var busy = false;

        picker.addEventListener('change', function () {
            var file = picker.files && picker.files[0];
            picker.value = '';
            if (!file || busy) return;
            if ((file.type || '').indexOf('image/') !== 0) { alert('请选择图片文件'); return; }
            busy = true;
            show('图片处理中…');

            var insert = function (url) {
                hide();
                busy = false;
                editor.focus();
                editor.insertHtml('<img src="' + url + '" data-ke-src="' + url + '" style="max-width:100%;">');
            };
            var fail = function (msg) {
                hide();
                busy = false;
                alert(msg || '图片上传失败，请重试');
            };

            XkUpload.uploadImage(file, 'editor', function (loaded, total) {
                show('图片上传中 ' + Math.min(99, Math.round(loaded * 100 / Math.max(1, total))) + '%');
            }).then(insert).catch(function (err) {
                if (err && err.fallback) {
                    // 未启用七牛直传：压缩后走服务器中转（kindeditor_upload），与旧行为一致
                    show('图片上传中…');
                    XkUpload.compressImage(file).then(function (blob) {
                        var payload = (blob && blob !== file) ? blob : file;
                        var ext = payload !== file ? 'jpg' : (((file.name || '').split('.').pop() || 'jpg').toLowerCase());
                        var fd = new FormData();
                        fd.append('imgFile', payload, 'image.' + ext);
                        if (csrf) fd.append('_csrf', csrf);
                        return fetch(relayUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function (r) { return r.json(); })
                            .then(function (d) {
                                if (d && d.error === 0 && d.url) return d.url;
                                throw new Error((d && d.message) || '上传失败');
                            });
                    }).then(insert).catch(function (e2) {
                        fail((e2 && e2.message) || '');
                    });
                } else {
                    fail((err && err.message) || '');
                }
            });
        });

        // capture 阶段拦截：KindEditor 的按钮 click 委托绑在工具栏容器上，先于它触发即可完全接管
        editor.container.addEventListener('click', function (e) {
            var t = e.target;
            while (t && t !== editor.container && t.nodeType === 1) {
                if (t.getAttribute && t.getAttribute('data-name') === 'image') {
                    e.preventDefault();
                    e.stopPropagation();
                    if (!busy) picker.click();
                    return;
                }
                t = t.parentNode;
            }
        }, true);
    }

    function activateEditor(editor) {
        if (!editor || !editor.edit) {
            return;
        }
        editor.edit.design(true);
        editor.designMode = true;
        if (editor.toolbar) {
            editor.toolbar.disableAll(false);
        }
        if (typeof editor.updateState === 'function') {
            editor.updateState();
        }
    }

    KindEditor.ready(function(K) {
        var field = document.getElementById(fieldId);
        if (!field) {
            return;
        }

        var extraParams = {};
        if (csrfToken) {
            extraParams._csrf = csrfToken;
        }

        window.kindEditor = K.create('#' + fieldId, {
            width: '100%',
            height: editorHeight,
            resizeType: 1,
            themeType: 'default',
            langType: 'zh-CN',
            basePath: <?= json_encode($editorAssetsBase, JSON_UNESCAPED_UNICODE) ?>,
            themesPath: <?= json_encode($editorAssetsBase . 'themes/', JSON_UNESCAPED_UNICODE) ?>,
            langPath: <?= json_encode($editorAssetsBase . 'lang/', JSON_UNESCAPED_UNICODE) ?>,
            pluginsPath: <?= json_encode($editorAssetsBase . 'plugins/', JSON_UNESCAPED_UNICODE) ?>,
            loadStyleMode: false,
            pasteType: 2,
            designMode: true,
            filterMode: false,
            allowFlashUpload: false,
            allowMediaUpload: false,
            allowFileManager: false,
            allowImageRemote: false,
            uploadJson: uploadJson,
            extraFileUploadParams: extraParams,
            items: [
                'undo', 'redo', '|',
                'bold', 'italic', 'underline', 'removeformat', '|',
                'forecolor', 'hilitecolor', '/',
                'justifyleft', 'justifycenter', 'justifyright', '|',
                'insertorderedlist', 'insertunorderedlist', '|',
                'image', 'link', 'unlink'
            ],
            afterCreate: function() {
                activateEditor(this);
            },
            afterBlur: function() {
                this.sync();
            }
        });

        if (window.kindEditor) {
            activateEditor(window.kindEditor);
            setTimeout(function() {
                activateEditor(window.kindEditor);
            }, 0);
            setupEditorImageUpload(window.kindEditor, uploadJson, csrfToken);
        }

        if (formId) {
            var editorForm = document.getElementById(formId);
            if (editorForm) {
                editorForm.addEventListener('submit', function() {
                    if (window.kindEditor) {
                        window.kindEditor.sync();
                    }
                });
            }
        }
    });
})();
</script>
