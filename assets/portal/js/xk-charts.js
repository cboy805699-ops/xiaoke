/**
 * xk-charts.js（2026-12-16 统计图表升级）：ECharts 风格库 + 切换器。
 *
 * 三套风格（页头右侧切换，localStorage 记忆，全站统计图一致）：
 *   fresh   清新渐变（默认）：浅色卡、渐变柱、渐变面积线
 *   dark    深空霓虹：深蓝玻璃卡、霓虹折线发光、半透明渐变柱
 *   minimal 极简线条：白卡、细线、低饱和灰蓝柱、几乎无网格
 */
window.XkCharts = (function () {
    var KEY = 'xk_chart_style';
    var STYLES = ['fresh', 'dark', 'minimal'];
    var META = {
        fresh:   { name: '清新', dot: '#4e73df' },
        dark:    { name: '深空', dot: '#22d3ee' },
        minimal: { name: '极简', dot: '#94a3b8' }
    };

    function current() {
        try {
            var v = localStorage.getItem(KEY);
            return STYLES.indexOf(v) >= 0 ? v : 'fresh';
        } catch (e) { return 'fresh'; }
    }
    function save(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }

    /** 风格 token（深空用固定深色盘，其余读主题变量回落默认） */
    function tokens(style) {
        var css = getComputedStyle(document.documentElement);
        var v = function (n, fb) { return (css.getPropertyValue(n) || '').trim() || fb; };
        if (style === 'dark') {
            return {
                dark: true,
                bg: 'linear-gradient(160deg,#171e2e 0%,#101624 100%)',
                text: '#e8edf7', muted: '#8b97ad', grid: 'rgba(148,163,184,0.14)',
                primary: '#5b8cff', primaryEnd: '#8fb0ff', primarySoft: 'rgba(91,140,255,0.45)',
                success: '#2ee6a8', successEnd: '#7ff0cf',
                danger: '#ff6b6b', dangerEnd: '#ff9e9e',
                warn: '#ffc86b', warnEnd: '#ffe0a3'
            };
        }
        if (style === 'minimal') {
            return {
                dark: false,
                bg: '', text: v('--xk-text', '#2c3e50'), muted: '#9aa4b2', grid: 'rgba(148,163,184,0.10)',
                primary: '#7c93d6', primaryEnd: '#aebfe8', primarySoft: 'rgba(124,147,214,0.22)',
                success: '#5fbf9a', successEnd: '#9adcc2',
                danger: '#dd8a8a', dangerEnd: '#eeb3b3',
                warn: '#dcc07e', warnEnd: '#ecdcb2'
            };
        }
        return {
            dark: false,
            bg: '', text: v('--xk-text', '#2c3e50'), muted: v('--xk-text-muted', '#8a94a6'),
            grid: 'rgba(130,140,160,0.14)',
            primary: v('--xk-primary', '#4e73df'), primaryEnd: v('--xk-primary-hover', '#7c97ea'),
            primarySoft: 'rgba(78,115,223,0.30)',
            success: v('--xk-success', '#1cc88a'), successEnd: '#6fe3bd',
            danger: v('--xk-danger', '#e74a3b'), dangerEnd: '#f39a90',
            warn: v('--xk-warning', '#f6c23e'), warnEnd: '#fbdc8e'
        };
    }

    /** 竖向线性渐变（柱） */
    function gradV(c1, c2) {
        return new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: c1 }, { offset: 1, color: c2 }]);
    }
    /** 面积渐变（线下方填充） */
    function gradArea(cTop, cBottom) {
        return new echarts.graphic.LinearGradient(0, 0, 0, 1, [
            { offset: 0, color: cTop }, { offset: 1, color: cBottom }
        ]);
    }

    function font() {
        return getComputedStyle(document.body).fontFamily || 'system-ui, sans-serif';
    }

    /** tooltip 公共片段 */
    function tooltip(t, money) {
        return {
            trigger: 'axis', axisPointer: { type: 'shadow', shadowStyle: { color: 'rgba(120,130,150,0.08)' } },
            backgroundColor: t.dark ? 'rgba(28,36,54,0.96)' : 'rgba(30,36,48,0.92)',
            borderWidth: 0, padding: [10, 14], cornerRadius: 10,
            textStyle: { color: '#fff', fontSize: 12 },
            extraCssText: 'box-shadow:0 6px 20px rgba(0,0,0,.25);',
            valueFormatter: money ? function (v) { return v == null ? '—' : '¥' + Number(v).toLocaleString('zh-CN', { maximumFractionDigits: 0 }); } : undefined
        };
    }
    function legend(t) {
        return {
            top: 0, icon: 'circle', itemWidth: 8, itemHeight: 8, itemGap: 18,
            textStyle: { color: t.muted, fontSize: 12 }
        };
    }
    function axisX(t, labels) {
        return {
            type: 'category', data: labels,
            axisLine: { lineStyle: { color: t.grid } }, axisTick: { show: false },
            axisLabel: { color: t.muted, fontSize: 11, hideOverlap: true },
            splitLine: { show: false }
        };
    }
    function axisY(t, money) {
        return {
            type: 'value', splitLine: { lineStyle: { color: t.grid } },
            axisLabel: { color: t.muted, fontSize: 11, formatter: money ? function (v2) { return v2 >= 10000 ? (v2 / 10000) + 'w' : v2; } : undefined }
        };
    }
    function grid() { return { left: 8, right: 16, top: 40, bottom: 4, containLabel: true }; }

    /** 切换器 UI（点状三按钮） */
    function mountSwitcher(container, onChange) {
        var cur = current();
        container.classList.add('xkc-switcher');
        var html = '';
        STYLES.forEach(function (s) {
            html += '<button type="button" class="xkc-sw' + (s === cur ? ' is-on' : '') + '" data-style="' + s + '" title="' + META[s].name + '风格">'
                + '<span class="xkc-sw-dot" style="background:' + META[s].dot + '"></span>' + META[s].name + '</button>';
        });
        container.innerHTML = html;
        container.addEventListener('click', function (e) {
            var btn = e.target.closest('.xkc-sw');
            if (!btn) return;
            save(btn.getAttribute('data-style'));
            container.querySelectorAll('.xkc-sw').forEach(function (b) { b.classList.toggle('is-on', b === btn); });
            onChange(current());
        });
    }

    return {
        STYLES: STYLES, META: META,
        current: current, tokens: tokens,
        gradV: gradV, gradArea: gradArea,
        font: font, tooltip: tooltip, legend: legend, axisX: axisX, axisY: axisY, grid: grid,
        mountSwitcher: mountSwitcher
    };
})();
