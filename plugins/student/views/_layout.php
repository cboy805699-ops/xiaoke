<?php
/** 学员管理后台统一布局（P11b 起新教务页接入；P11f 收尾时统一翻新 P3–P6 旧简版页） */

if (!function_exists('student_admin_header')) {
    function student_admin_header(string $title, string $backUrl = ''): void
    {
        $e = 'htmlspecialchars';
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $e($title) . ' · 销课云 v2</title>'
            . '<style>'
            . 'body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}'
            . '.wrap{max-width:1100px;margin:32px auto;padding:0 16px}'
            . 'h1{font-size:22px;margin:0 0 20px;display:flex;align-items:center;gap:12px}'
            . '.tag{display:inline-block;padding:1px 7px;border-radius:10px;background:#eef2ff;color:#3730a3;font-size:12px}'
            . '.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}'
            . 'table{width:100%;border-collapse:collapse;background:#fff}'
            . 'th,td{padding:9px 10px;border-bottom:1px solid #eee;text-align:left}'
            . 'th{background:#fafafa;color:#555}'
            . 'input,select,textarea,button{font:inherit;padding:6px 10px;border:1px solid #d1d5db;border-radius:5px;background:#fff}'
            . 'button{cursor:pointer;background:#2563eb;border-color:#2563eb;color:#fff}'
            . 'button.gray{background:#6b7280;border-color:#6b7280}'
            . 'button.danger{background:#dc2626;border-color:#dc2626}'
            . 'a{color:#2563eb;text-decoration:none}'
            . '.flash{padding:10px 14px;border-radius:6px;margin-bottom:14px}'
            . '.flash.success{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}'
            . '.flash.error{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}'
            . '.muted{color:#888}.num{font-variant-numeric:tabular-nums}'
            . '</style></head><body><div class="wrap">'
            . '<h1>' . $e($title) . ' <span class="tag">student</span>'
            . ($backUrl !== '' ? '<a href="' . $e($backUrl) . '" style="font-size:13px;font-weight:400">← 返回</a>' : '')
            . '</h1>';
    }

    function student_admin_footer(): void
    {
        echo '</div></body></html>';
    }

    /** 渲染 flash 消息（旧 setFlashMessage 语义） */
    function student_admin_flash(?array $flash): void
    {
        if ($flash === null) {
            return;
        }
        $cls = ($flash['type'] ?? '') === 'success' ? 'success' : 'error';
        echo '<div class="flash ' . $cls . '">' . htmlspecialchars((string)$flash['message'], ENT_QUOTES, 'UTF-8') . '</div>';
    }
}
