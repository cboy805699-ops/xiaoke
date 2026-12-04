(function (global) {
    'use strict';

    var POSTER_W = 794;
    var POSTER_H = 1123;

    function qs(sel, root) { return (root || document).querySelector(sel); }
    function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    function fitPosterPreview(wrapId) {
        var wrap = document.getElementById(wrapId || 'posterPreviewWrap');
        if (!wrap) return;
        var sheet = wrap.querySelector('.poster-sheet');
        if (!sheet) return;
        var scale = Math.min(1, wrap.clientWidth / POSTER_W);
        sheet.style.transform = 'scale(' + scale + ')';
        wrap.style.height = Math.ceil(POSTER_H * scale) + 'px';
    }

    function collectLayoutFromSheet(sheet) {
        var items = {};
        qsa('.poster-layer', sheet).forEach(function (el) {
            var key = el.getAttribute('data-key');
            if (!key) return;
            items[key] = {
                x: parseInt(el.style.left, 10) || 0,
                y: parseInt(el.style.top, 10) || 0,
                w: parseInt(el.style.width, 10) || 40,
                h: parseInt(el.style.height, 10) || 40,
                fontSize: parseInt(el.style.fontSize, 10) || 16,
                visible: el.style.visibility !== 'hidden'
            };
        });
        return items;
    }

    function syncTextsFromForm(sheet) {
        if (!sheet) return;
        var map = {
            orgName: 'fieldOrgName',
            title: 'fieldTitle',
            subtitle: 'fieldSubtitle',
            intro: 'fieldIntro',
            ctaText: 'fieldCta'
        };
        Object.keys(map).forEach(function (field) {
            var input = document.getElementById(map[field]);
            if (!input) return;
            var el = sheet.querySelector('[data-field="' + field + '"]');
            if (!el) return;
            if (field === 'ctaText') {
                var btn = el.querySelector('.poster-cta-btn');
                if (btn) btn.textContent = input.value || '预约体验课';
            } else {
                el.textContent = input.value || '';
            }
        });
        syncCoursesFromForm(sheet);
    }

    function syncCoursesFromForm(sheet) {
        var box = sheet.querySelector('.poster-courses-inner');
        if (!box) return;
        var inputs = qsa('#courseList input[name="courses[]"]');
        var vals = inputs.map(function (i) { return (i.value || '').trim(); }).filter(Boolean);
        if (!vals.length) vals = ['课程名称'];
        box.innerHTML = vals.map(function (v) {
            return '<span class="poster-course-chip">' + escapeHtml(v) + '</span>';
        }).join('');
    }

    function escapeHtml(s) {
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function syncBackground(sheet, url) {
        if (!sheet) return;
        var bg = sheet.querySelector('.poster-bg');
        if (!bg) return;
        var img = bg.querySelector('.poster-bg-img');
        url = (url || '').trim();
        if (url) {
            sheet.classList.add('has-bg');
            if (!img) {
                img = document.createElement('img');
                img.className = 'poster-bg-img';
                img.alt = '';
                img.referrerPolicy = 'no-referrer';
                img.crossOrigin = 'anonymous';
                bg.insertBefore(img, bg.firstChild);
            }
            img.crossOrigin = 'anonymous';
            img.src = url;
        } else {
            sheet.classList.remove('has-bg');
            if (img) img.remove();
        }
    }

    function bindEditor(sheet) {
        if (!sheet || !sheet.classList.contains('is-editable')) return;
        var active = null;
        var mode = null; // move | resize
        var startX = 0, startY = 0, orig = null;

        function clearActive() {
            qsa('.poster-layer.is-active', sheet).forEach(function (el) {
                el.classList.remove('is-active');
                var h = el.querySelector('.poster-resize-handle');
                if (h) h.remove();
            });
            active = null;
        }

        function activate(el) {
            clearActive();
            active = el;
            el.classList.add('is-active');
            var handle = document.createElement('div');
            handle.className = 'poster-resize-handle';
            el.appendChild(handle);
        }

        sheet.addEventListener('pointerdown', function (e) {
            var handle = e.target.closest('.poster-resize-handle');
            var layer = e.target.closest('.poster-layer');
            if (!layer || !sheet.contains(layer)) return;
            e.preventDefault();
            activate(layer);
            mode = handle ? 'resize' : 'move';
            startX = e.clientX;
            startY = e.clientY;
            orig = {
                x: parseInt(layer.style.left, 10) || 0,
                y: parseInt(layer.style.top, 10) || 0,
                w: parseInt(layer.style.width, 10) || 40,
                h: parseInt(layer.style.height, 10) || 40
            };
            layer.setPointerCapture(e.pointerId);
        });

        sheet.addEventListener('pointermove', function (e) {
            if (!active || !mode || !orig) return;
            var scale = getSheetScale(sheet);
            var dx = (e.clientX - startX) / scale;
            var dy = (e.clientY - startY) / scale;
            if (mode === 'move') {
                var nx = Math.max(0, Math.min(POSTER_W - orig.w, Math.round(orig.x + dx)));
                var ny = Math.max(0, Math.min(POSTER_H - orig.h, Math.round(orig.y + dy)));
                active.style.left = nx + 'px';
                active.style.top = ny + 'px';
            } else {
                var nw = Math.max(40, Math.min(POSTER_W - orig.x, Math.round(orig.w + dx)));
                var nh = Math.max(28, Math.min(POSTER_H - orig.y, Math.round(orig.h + dy)));
                active.style.width = nw + 'px';
                active.style.height = nh + 'px';
            }
        });

        sheet.addEventListener('pointerup', function () {
            mode = null;
            orig = null;
            writeLayoutHidden();
        });

        document.addEventListener('click', function (e) {
            if (!sheet.contains(e.target)) clearActive();
        });
    }

    function getSheetScale(sheet) {
        var t = sheet.style.transform || '';
        var m = t.match(/scale\(([\d.]+)\)/);
        return m ? parseFloat(m[1]) || 1 : 1;
    }

    function writeLayoutHidden() {
        var sheet = qs('#posterPreviewWrap .poster-sheet') || qs('.poster-sheet.is-editable');
        var input = document.getElementById('fieldLayoutJson');
        if (!sheet || !input) return;
        input.value = JSON.stringify(collectLayoutFromSheet(sheet));
    }

    function refreshAll() {
        qsa('.poster-sheet').forEach(function (sheet) {
            syncTextsFromForm(sheet);
            var bgSelect = document.getElementById('fieldBackground');
            var url = '';
            if (bgSelect) {
                var opt = bgSelect.options[bgSelect.selectedIndex];
                url = (opt && opt.getAttribute('data-url')) || bgSelect.value || '';
            }
            syncBackground(sheet, url);
        });
        writeLayoutHidden();
        fitPosterPreview();
    }

    function initCampusPosterEditor() {
        var sheet = qs('#posterPreviewWrap .poster-sheet');
        if (sheet) bindEditor(sheet);

        ['fieldOrgName', 'fieldTitle', 'fieldSubtitle', 'fieldIntro', 'fieldCta'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('input', refreshAll);
        });

        var courseList = document.getElementById('courseList');
        if (courseList) {
            courseList.addEventListener('input', refreshAll);
            courseList.addEventListener('click', function (e) {
                if (e.target && e.target.classList.contains('poster-course-remove')) {
                    var row = e.target.closest('.poster-course-row');
                    if (row && courseList.querySelectorAll('.poster-course-row').length > 1) {
                        row.remove();
                        refreshAll();
                    }
                }
            });
        }
        var addBtn = document.getElementById('addCourseBtn');
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                var row = document.createElement('div');
                row.className = 'poster-course-row';
                row.innerHTML = '<input type="text" name="courses[]" maxlength="40" placeholder="课程名称">' +
                    '<button type="button" class="poster-course-remove">删除</button>';
                courseList.appendChild(row);
                refreshAll();
            });
        }

        var bg = document.getElementById('fieldBackground');
        if (bg) bg.addEventListener('change', refreshAll);

        var form = document.getElementById('posterDesignForm');
        if (form) {
            form.addEventListener('submit', function () {
                writeLayoutHidden();
            });
        }

        refreshAll();
        window.addEventListener('resize', function () { fitPosterPreview(); });
    }

    global.PosterEditor = {
        fitPosterPreview: fitPosterPreview,
        refreshAll: refreshAll,
        collectLayoutFromSheet: collectLayoutFromSheet,
        initCampusPosterEditor: initCampusPosterEditor,
        syncBackground: syncBackground,
        writeLayoutHidden: writeLayoutHidden,
        POSTER_W: POSTER_W,
        POSTER_H: POSTER_H
    };
})(window);
