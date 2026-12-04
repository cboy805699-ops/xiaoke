/**
 * 直传助手：前端压缩 + 七牛直传（服务器只签凭证，文件不再绕服务器一圈）
 * 图片走压缩直传；视频/音频浏览器无法可靠转码，走原样直传（体积不变，但不再占用服务器带宽）。
 *
 * 用法一（简单表单，文件 input 与隐藏 URL 字段一一对应）：
 *   <input type="file" name="image1" data-xk-url-name="image_url1">                    图片：压缩直传
 *   <input type="file" name="images[]" multiple data-xk-url-name="image_urls[]">       多选图片：逐张压缩直传
 *   <input type="file" name="video"  data-xk-url-name="video_url" data-xk-raw="1">     视频/音频：原样直传
 *   XkUpload.enhanceForm(form, 'checkin');
 * 提交时逐个直传；全部成功 → 写入隐藏 URL 字段、禁用文件 input 后提交；
 * 任一环节失败 → 自动回退为普通表单提交（文件走服务器中转，与旧行为一致）。
 *
 * 用法二（自定义文件列表，如作业页）：
 *   XkUpload.uploadImage(file, 'homework', onProgress) → Promise<{url}>   图片（压缩）
 *   XkUpload.uploadMedia(file, 'homework', onProgress) → Promise<{url}>   视频/音频（原样）
 */
window.XkUpload = (function () {
    'use strict';

    // 直传前先压缩：长边压到 1600px、JPEG 质量 0.82（打卡/作业图足够清晰，体积约降 80~90%）
    var MAX_DIM = 1600;
    var QUALITY = 0.82;
    // 超过该大小的原始图片才值得压缩；小于它直接原样直传，避免无谓的重编码
    var COMPRESS_MIN_BYTES = 300 * 1024;

    function extFromType(type) {
        var map = {
            'image/jpeg': 'jpg',
            'image/jpg': 'jpg',
            'image/pjpeg': 'jpg',
            'image/png': 'png',
            'image/webp': 'webp',
            'image/gif': 'gif',
            'image/heic': 'heic',
            'image/heif': 'heif'
        };
        return map[(type || '').toLowerCase()] || '';
    }

    // 视频/音频 MIME → 扩展名（与服务端 upload_ticket 白名单一致）
    var MEDIA_TYPE_EXT = {
        'video/mp4': 'mp4',
        'video/webm': 'webm',
        'video/ogg': 'ogg',
        'video/quicktime': 'mov',
        'video/x-msvideo': 'avi',
        'video/x-ms-wmv': 'wmv',
        'video/3gpp': '3gp',
        'video/3gpp2': '3gp',
        'video/x-m4v': 'm4v',
        'audio/mpeg': 'mp3',
        'audio/mp3': 'mp3',
        'audio/wav': 'wav',
        'audio/x-wav': 'wav',
        'audio/wave': 'wav',
        'audio/ogg': 'ogg',
        'audio/webm': 'webm',
        'audio/x-m4a': 'm4a',
        'audio/mp4': 'm4a',
        'audio/aac': 'aac'
    };
    var MEDIA_NAME_EXT = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'wmv', '3gp', 'm4v', 'mp3', 'wav', 'm4a', 'aac'];

    function isMediaFile(file) {
        var type = ((file && file.type) || '').toLowerCase();
        return type.indexOf('video/') === 0 || type.indexOf('audio/') === 0
            || MEDIA_TYPE_EXT[type] !== undefined;
    }

    /** 视频/音频取扩展名：先看 MIME，再看文件名后缀（录音 blob 无文件名时靠 MIME） */
    function mediaExtOf(file) {
        var type = ((file && file.type) || '').toLowerCase();
        if (MEDIA_TYPE_EXT[type]) return MEDIA_TYPE_EXT[type];
        var name = (file && file.name) || '';
        var dot = name.lastIndexOf('.');
        if (dot >= 0) {
            var ext = name.slice(dot + 1).toLowerCase();
            if (MEDIA_NAME_EXT.indexOf(ext) >= 0) return ext;
        }
        return '';
    }

    function isSupported() {
        return typeof fetch === 'function'
            && typeof FormData !== 'undefined'
            && typeof document !== 'undefined'
            && typeof document.createElement === 'function';
    }

    /**
     * 压缩图片。返回 Promise：
     *   - 压缩成功 → Blob（image/jpeg）
     *   - gif / 加密图 / 解码失败 / 压缩后反而更大 → 原文件原样返回
     */
    function compressImage(file) {
        if (!file || (file.type || '').indexOf('image/') !== 0) {
            return Promise.resolve(file);
        }
        var type = (file.type || '').toLowerCase();
        if (type === 'image/gif' || type === 'image/heic' || type === 'image/heif') {
            // gif 压缩会丢动画；heic 多数内核解不了，直接原图直传
            return Promise.resolve(file);
        }
        if (typeof file.size === 'number' && file.size < COMPRESS_MIN_BYTES) {
            return Promise.resolve(file);
        }
        return new Promise(function (resolve) {
            var objectUrl = '';
            try { objectUrl = URL.createObjectURL(file); } catch (e) { objectUrl = ''; }
            if (!objectUrl) { resolve(file); return; }

            var img = new Image();
            img.onload = function () {
                try {
                    var w = img.naturalWidth, h = img.naturalHeight;
                    var scale = Math.min(1, MAX_DIM / Math.max(w, h));
                    var cw = Math.max(1, Math.round(w * scale));
                    var ch = Math.max(1, Math.round(h * scale));
                    var canvas = document.createElement('canvas');
                    canvas.width = cw;
                    canvas.height = ch;
                    var ctx = canvas.getContext('2d');
                    // png 透明通道转 JPEG 会变黑底，先铺白
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, cw, ch);
                    ctx.drawImage(img, 0, 0, cw, ch);
                    canvas.toBlob(function (blob) {
                        URL.revokeObjectURL(objectUrl);
                        if (blob && blob.size > 0 && blob.size < file.size) {
                            resolve(blob);
                        } else {
                            resolve(file);
                        }
                    }, 'image/jpeg', QUALITY);
                } catch (e) {
                    URL.revokeObjectURL(objectUrl);
                    resolve(file);
                }
            };
            img.onerror = function () {
                URL.revokeObjectURL(objectUrl);
                resolve(file);
            };
            img.src = objectUrl;
        });
    }

    /** 向服务器要一张直传凭证；未启用七牛直传时 reject({fallback:true}) */
    function getTicket(subdir, ext) {
        var fd = new FormData();
        fd.append('subdir', subdir);
        fd.append('ext', ext);
        return fetch('/v2.php?_r=system/upload/ticket', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        }).then(function (resp) {
            if (!resp.ok) throw { fallback: true };
            return resp.json();
        }).then(function (data) {
            if (!data || !data.success) throw { message: (data && data.message) || '' };
            if (!data.direct) throw { fallback: true };
            return data;
        });
    }

    /** 直传七牛（XHR 以获得上传进度）；timeoutMs=0 表示不限时（大视频） */
    function qiniuUpload(ticket, blob, onProgress, timeoutMs) {
        return new Promise(function (resolve, reject) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', ticket.host);
            xhr.timeout = typeof timeoutMs === 'number' ? timeoutMs : 120000;
            if (xhr.upload && typeof onProgress === 'function') {
                xhr.upload.onprogress = function (e) {
                    if (e.lengthComputable) onProgress(e.loaded, e.total);
                };
            }
            xhr.onload = function () {
                var data = {};
                try { data = JSON.parse(xhr.responseText || '{}'); } catch (e) {}
                if (xhr.status >= 200 && xhr.status < 300 && data.key) {
                    resolve(ticket.url);
                } else {
                    reject({ message: data.error || ('上传失败（HTTP ' + xhr.status + '）') });
                }
            };
            xhr.onerror = function () { reject({ message: '网络错误，上传失败' }); };
            xhr.ontimeout = function () { reject({ message: '上传超时，请重试' }); };

            var fd = new FormData();
            fd.append('token', ticket.token);
            fd.append('key', ticket.key);
            var name = (ticket.key || '').split('/').pop() || 'image.jpg';
            fd.append('file', blob, name);
            xhr.send(fd);
        });
    }

    /**
     * 单张图片：取凭证 → 压缩 → 直传 → 返回最终 URL
     * 失败语义：未启用直传 → reject({fallback:true})；其余 → reject({message})
     */
    function uploadImage(file, subdir, onProgress) {
        if (!isSupported()) return Promise.reject({ fallback: true });
        var ext = extFromType(file && file.type);
        if (!ext) return Promise.reject({ message: '仅支持图片直传' });
        return getTicket(subdir, ext).then(function (ticket) {
            return compressImage(file).then(function (blob) {
                return qiniuUpload(ticket, blob, onProgress);
            });
        });
    }

    /**
     * 视频/音频：取凭证 → 原样直传（浏览器无法可靠转码，不做压缩）→ 返回最终 URL
     * 视频可能很大，不设客户端超时，由七牛侧超时兜底
     */
    function uploadMedia(file, subdir, onProgress) {
        if (!isSupported()) return Promise.reject({ fallback: true });
        var ext = mediaExtOf(file);
        if (!ext) return Promise.reject({ message: '不支持的视频/音频格式' });
        return getTicket(subdir, ext).then(function (ticket) {
            return qiniuUpload(ticket, file, onProgress, 0);
        });
    }

    /** 探测当前机构是否启用了七牛直传（true=可用，false=走服务器中转） */
    function isDirectAvailable(subdir) {
        if (!isSupported()) return Promise.resolve(false);
        return getTicket(subdir, 'jpg').then(function () { return true; }, function () {
            return false;
        });
    }

    function buttonBusy(btn, text) {
        if (!btn) return '';
        var old = btn.getAttribute('data-xk-old-text');
        if (old === null || old === undefined) {
            old = btn.textContent;
            btn.setAttribute('data-xk-old-text', old);
        }
        if (text !== null) {
            btn.disabled = true;
            btn.textContent = text;
        }
        return old;
    }

    function buttonReset(btn) {
        if (!btn) return;
        var old = btn.getAttribute('data-xk-old-text');
        if (old !== null && old !== undefined) btn.textContent = old;
        btn.removeAttribute('data-xk-old-text');
        btn.disabled = false;
    }

    /**
     * 表单增强：为表单内所有 data-xk-url-name 的文件 input 启用直传
     *   普通图片 input        → 压缩 + 直传
     *   data-xk-raw="1" input → 视频/音频原样直传
     * subdir：直传目录（checkin / homework / videos）
     */
    function enhanceForm(form, subdir) {
        if (!form || form.getAttribute('data-xk-enhanced') === '1') return;
        form.setAttribute('data-xk-enhanced', '1');

        // 按 input 类型生成进度文案
        function busyLabel(input, current, total) {
            var accept = (input.getAttribute('accept') || '').toLowerCase();
            var kind = '图片';
            if (input.hasAttribute('data-xk-raw')) {
                kind = accept.indexOf('audio') >= 0 ? '音频' : '视频';
            }
            return kind + '上传中' + (total > 1 ? ' ' + (current + 1) + '/' + total : '') + '…';
        }

        form.addEventListener('submit', function (e) {
            var inputs = Array.prototype.filter.call(
                form.querySelectorAll('input[type=file][data-xk-url-name]'),
                function (input) { return !input.disabled && input.files && input.files.length > 0; }
            );
            if (!inputs.length) return; // 没选新文件，走普通提交

            e.preventDefault();
            var submitBtn = form.querySelector('button[type=submit], input[type=submit]');
            if (!submitBtn && form.id) {
                // 提交按钮在表单外、用 form="id" 关联的页面（如新闻编辑页顶部的发布按钮）
                submitBtn = document.querySelector('button[form="' + form.id + '"], input[form="' + form.id + '"]');
            }

            // 多选 input 的所有文件都参与直传；隐藏字段名取 data-xk-url-name（多选请以 [] 结尾）
            var total = 0;
            inputs.forEach(function (input) { total += input.files.length; });
            buttonBusy(submitBtn, busyLabel(inputs[0], 0, total));

            var urls = [];
            var inputIdx = 0;
            var fileIdx = 0;
            var failed = false;

            // 串行逐个：进度清晰，也避免低配手机同时开多张 canvas 压缩卡顿
            function next() {
                if (failed) return;
                if (inputIdx >= inputs.length) {
                    finish();
                    return;
                }
                var input = inputs[inputIdx];
                if (fileIdx >= input.files.length) {
                    inputIdx++;
                    fileIdx = 0;
                    next();
                    return;
                }
                var file = input.files[fileIdx];
                buttonBusy(submitBtn, busyLabel(input, urls.length, total));
                var job = input.hasAttribute('data-xk-raw')
                    ? uploadMedia(file, subdir)
                    : uploadImage(file, subdir);
                job.then(function (url) {
                    urls.push({ field: input.getAttribute('data-xk-url-name'), url: url });
                    fileIdx++;
                    next();
                }).catch(function (err) {
                    failed = true;
                    if (err && err.fallback) {
                        // 未启用直传或直传不可用：保持文件原样，走服务器中转
                        form.submit();
                    } else {
                        // 直传失败：同样回退普通上传，宁可慢一点也不能丢文件
                        form.submit();
                    }
                });
            }

            function finish() {
                urls.forEach(function (item) {
                    var hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = item.field;
                    hidden.value = item.url;
                    form.appendChild(hidden);
                });
                inputs.forEach(function (input) { input.disabled = true; });
                buttonReset(submitBtn);
                form.submit();
            }

            next();
        });
    }

    return {
        compressImage: compressImage,
        uploadImage: uploadImage,
        uploadMedia: uploadMedia,
        isMediaFile: isMediaFile,
        isDirectAvailable: isDirectAvailable,
        enhanceForm: enhanceForm
    };
})();
