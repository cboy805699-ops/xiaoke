<?php
/**
 * 教务后台统一布局骨架（P11f · 决策 G5）。
 * 新页直接调用 admin_layout_header/footer/flash；旧 P3–P6 简版页通过
 * student_admin_* 兼容别名（见 plugins/student/views/_layout.php）平滑接入。
 * 仅统一视觉与导航，页面行为契约不变。
 */

/** 统一导航条（供保留原内联样式的旧简版页注入；不输出 html/head/body） */
function admin_layout_nav(string $group = '教务'): void
{
    $e = 'htmlspecialchars';
    $nav = [
        '教务' => [
            ['学生管理', \App\Tenant\TenantResolver::url('student')],
            ['课程管理', \App\Tenant\TenantResolver::url('course')],
            ['消课记录', \App\Tenant\TenantResolver::url('course/records')],
            ['上课时间', \App\Tenant\TenantResolver::url('course/class-times')],
        ],
        '系统' => [
            ['系统设置', \App\Tenant\TenantResolver::url('system/settings')],
            ['菜单管理', \App\Tenant\TenantResolver::url('system/menus')],
            ['老师管理', \App\Tenant\TenantResolver::url('system/teachers')],
            ['收入统计', \App\Tenant\TenantResolver::url('system/income')],
            ['订阅消息', \App\Tenant\TenantResolver::url('system/subscribe')],
            ['校区管理', \App\Tenant\TenantResolver::url('system/campus')],
        ],
        '内容' => [
            ['轮播管理', \App\Tenant\TenantResolver::url('banner')],
            ['新闻管理', \App\Tenant\TenantResolver::url('news')],
            ['海报背景', \App\Tenant\TenantResolver::url('portal/poster-bg')],
            ['招生海报', \App\Tenant\TenantResolver::url('portal/campus-poster')],
            ['班级通知', \App\Tenant\TenantResolver::url('portal/notices')],
            ['单页管理', \App\Tenant\TenantResolver::url('portal/pages')],
            ['公开课程', \App\Tenant\TenantResolver::url('portal/videos')],
        ],
    ];
    echo '<header style="background:#111827;color:#fff;padding:10px 18px;display:flex;gap:18px;align-items:center;flex-wrap:wrap;margin:-32px -16px 20px">'
        . '<b style="color:#fff;margin-right:14px">销课云 · ' . $e($group) . '</b>';
    foreach ($nav as $g => $items) {
        echo '<span style="color:#9ca3af">' . $e($g) . '：</span>';
        foreach ($items as $item) {
            echo '<a href="' . $e($item[1]) . '" style="color:#d1d5db;text-decoration:none;font-size:13px;margin-right:12px">' . $e($item[0]) . '</a>';
        }
    }
    echo '</header>';
}

if (!function_exists('admin_layout_header')) {
    function admin_layout_header(string $title, string $group = '教务', string $backUrl = ''): void
    {
        $e = 'htmlspecialchars';
        $nav = [
            '教务' => [
                ['学生管理', \App\Tenant\TenantResolver::url('student')],
                ['课程管理', \App\Tenant\TenantResolver::url('course')],
                ['消课记录', \App\Tenant\TenantResolver::url('course/records')],
                ['上课时间', \App\Tenant\TenantResolver::url('course/class-times')],
            ],
            '系统' => [
                ['系统设置', \App\Tenant\TenantResolver::url('system/settings')],
                ['菜单管理', \App\Tenant\TenantResolver::url('system/menus')],
                ['老师管理', \App\Tenant\TenantResolver::url('system/teachers')],
                ['收入统计', \App\Tenant\TenantResolver::url('system/income')],
                ['订阅消息', \App\Tenant\TenantResolver::url('system/subscribe')],
                ['校区管理', \App\Tenant\TenantResolver::url('system/campus')],
            ],
            '内容' => [
                ['轮播管理', \App\Tenant\TenantResolver::url('banner')],
                ['新闻管理', \App\Tenant\TenantResolver::url('news')],
                ['海报背景', \App\Tenant\TenantResolver::url('portal/poster-bg')],
                ['招生海报', \App\Tenant\TenantResolver::url('portal/campus-poster')],
                ['班级通知', \App\Tenant\TenantResolver::url('portal/notices')],
                ['单页管理', \App\Tenant\TenantResolver::url('portal/pages')],
                ['公开课程', \App\Tenant\TenantResolver::url('portal/videos')],
            ],
        ];
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $e($title) . ' · 销课云 v2</title>'
            . '<style>'
            . '*{box-sizing:border-box}body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}'
            . 'header{background:#111827;color:#fff;padding:10px 18px;display:flex;gap:18px;align-items:center;flex-wrap:wrap}'
            . 'header a{color:#d1d5db;text-decoration:none;font-size:13px;margin-right:12px}header a:hover{color:#fff}'
            . 'header b{color:#fff;margin-right:14px}.wrap{max-width:1120px;margin:26px auto;padding:0 16px}'
            . 'h1{font-size:22px;margin:0 0 18px;display:flex;align-items:center;gap:12px}'
            . '.tag{display:inline-block;padding:1px 7px;border-radius:10px;background:#eef2ff;color:#3730a3;font-size:12px}'
            . '.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}'
            . 'table{width:100%;border-collapse:collapse;background:#fff}'
            . 'th,td{padding:9px 10px;border-bottom:1px solid #eee;text-align:left;vertical-align:top}'
            . 'th{background:#fafafa;color:#555}'
            . 'input,select,textarea,button{font:inherit;padding:6px 10px;border:1px solid #d1d5db;border-radius:5px;background:#fff}'
            . 'textarea{min-height:90px;width:100%}'
            . 'button{cursor:pointer;background:#2563eb;border-color:#2563eb;color:#fff}'
            . 'button.gray{background:#6b7280;border-color:#6b7280}button.danger{background:#dc2626;border-color:#dc2626}'
            . 'a{color:#2563eb;text-decoration:none}.flash{padding:10px 14px;border-radius:6px;margin-bottom:14px}'
            . '.flash.success{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}'
            . '.flash.error{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}'
            . '.muted{color:#888}.num{font-variant-numeric:tabular-nums}.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:10px}'
            . '.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}'
            . '.stat{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px}.stat b{font-size:20px;display:block}'
            . '@media print{header,.no-print{display:none}.wrap{margin:0;padding:0}}'
            . '</style></head><body>'
            . '<header><b>销课云 · ' . $e($group) . '</b>';
        foreach ($nav as $g => $items) {
            echo '<span>' . $e($g) . '：</span>';
            foreach ($items as $item) {
                echo '<a href="' . $e($item[1]) . '">' . $e($item[0]) . '</a>';
            }
        }
        echo '</header><div class="wrap">'
            . '<h1>' . $e($title) . ' <span class="tag">' . $e($group) . '</span>'
            . ($backUrl !== '' ? '<a href="' . $e($backUrl) . '" style="font-size:13px;font-weight:400">← 返回</a>' : '')
            . '</h1>';
    }

    function admin_layout_footer(): void
    {
        echo '</div></body></html>';
    }

    /** 渲染 flash（与旧 setFlashMessage/getFlashMessage 同 session 键） */
    function admin_layout_flash(?array $flash): void
    {
        if ($flash === null) {
            return;
        }
        $cls = ($flash['type'] ?? '') === 'success' ? 'success' : 'error';
        echo '<div class="flash ' . $cls . '">'
            . htmlspecialchars((string)($flash['message'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>';
    }
}
