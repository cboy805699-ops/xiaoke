/**
 * xk-mobile-table.js —— 手机端记录表「单行精简」全局增强（≤720px 自动生效）
 *
 * 规则（2026-12-16 用户裁定：单行精简方案，全站记录表统一）：
 *  1. 给表格加 .xk-mfit 类，激活 admin.css 手机端紧凑规则（禁止换行/小字号/窄内边距）；
 *  2. 日期时间单元格自动缩短：当年记录「2026-11-05 22:14:52」→「11-05 22:14」，
 *     非当年保留完整时间；原始值存 data-orig，切回桌面端还原；
 *  3. <th data-mhide> 标记的列整列隐藏（如充值记录的「操作人」）。
 *
 * 退出方式（该表自管布局时不参与）：
 *  - 表上写 class="xk-mfit-off"；
 *  - 表内联 style 含 table-layout:fixed（如久未上课列表，自带列宽/两行钳制）。
 *
 * 由 admin_layout_footer() 全站注入，无需页面单独引入。
 */
(function () {
    'use strict';
    var mq = window.matchMedia('(max-width: 720px)');
    var DATETIME_RE = /^(\d{4})-(\d{2})-(\d{2})( \d{2}:\d{2})(:\d{2})?\s*$/;
    var YEAR = new Date().getFullYear();

    function eligible(table) {
        if (table.classList.contains('xk-mfit-off')) return false;
        var st = table.getAttribute('style') || '';
        return st.indexOf('table-layout') === -1;
    }

    function eachDataTable(fn) {
        var tables = document.querySelectorAll('table');
        for (var i = 0; i < tables.length; i++) {
            if (eligible(tables[i])) fn(tables[i]);
        }
    }

    /** 收集 data-mhide 列索引（按表头行），返回索引数组 */
    function hiddenIndexes(table) {
        var head = table.querySelector('thead tr') || table.querySelector('tr');
        if (!head) return [];
        var idx = [];
        var cells = head.children;
        for (var i = 0; i < cells.length; i++) {
            if (cells[i].hasAttribute('data-mhide')) idx.push(i);
        }
        return idx;
    }

    function apply() {
        eachDataTable(function (table) {
            if (table.classList.contains('xk-mfit')) return;
            table.classList.add('xk-mfit');

            // ① 日期时间缩短
            var cells = table.querySelectorAll('td, th');
            for (var i = 0; i < cells.length; i++) {
                var td = cells[i];
                if (td.children.length > 0) continue; // 仅纯文本单元格
                var text = (td.textContent || '').trim();
                var m = DATETIME_RE.exec(text);
                if (!m) continue;
                td.setAttribute('data-orig', text);
                // 当年：MM-DD HH:MM；非当年：完整保留
                td.textContent = (m[1] === String(YEAR)) ? (m[2] + '-' + m[3] + m[4]) : text;
            }

            // ② data-mhide 列整列隐藏
            var hid = hiddenIndexes(table);
            if (hid.length) {
                var rows = table.querySelectorAll('tr');
                for (var r = 0; r < rows.length; r++) {
                    var kids = rows[r].children;
                    for (var c = 0; c < hid.length; c++) {
                        if (kids[hid[c]]) kids[hid[c]].classList.add('xk-mhide-col');
                    }
                }
            }
        });
    }

    function restore() {
        eachDataTable(function (table) {
            if (!table.classList.contains('xk-mfit')) return;
            table.classList.remove('xk-mfit');
            var marked = table.querySelectorAll('[data-orig]');
            for (var i = 0; i < marked.length; i++) {
                marked[i].textContent = marked[i].getAttribute('data-orig');
                marked[i].removeAttribute('data-orig');
            }
            var hidCols = table.querySelectorAll('.xk-mhide-col');
            for (var j = 0; j < hidCols.length; j++) {
                hidCols[j].classList.remove('xk-mhide-col');
            }
        });
    }

    function sync() { mq.matches ? apply() : restore(); }

    // 初次执行（footer 脚本，DOM 已就绪）+ 断点切换
    sync();
    if (mq.addEventListener) {
        mq.addEventListener('change', sync);
    } else if (mq.addListener) {
        mq.addListener(sync); // 旧 Safari/Edge
    }
})();
