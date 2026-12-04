<?php
declare(strict_types=1);

namespace Plugin\portal;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * P10d 共享服务：头像预设（旧 modules/avatar_presets.php）、管理端常用入口目录
 * （旧 modules/functions.php getAdminQuickDock*）、单页富文本清洗（旧 renderRichContent）。
 * 供个人中心 / 视频 / 公开页控制器复用，避免各自复制。
 */
final class P10dService
{
    private const ROLE_STUDENT = 1;
    private const ROLE_TEACHER = 2;
    private const ROLE_ADMIN = 3;

    public static function tenantAnd(string $alias = ''): string
    {
        $tid = TenantResolver::id();
        return $tid > 0 ? " AND {$alias}tenant_id = " . $tid : '';
    }

    // ============ 头像预设 ============

    /** 50 种本地卡通预设（结构与旧 getAvatarPresets 一致） */
    public static function avatarPresets(): array
    {
        static $presets = null;
        if ($presets !== null) {
            return $presets;
        }
        $skins = ['#FFDBAC', '#F1C27D', '#E0AC69', '#C68642', '#8D5524'];
        $bgs = ['#B6E3F4', '#C0AEDE', '#D1D4F9', '#FFD5DC', '#FFDFBF', '#C1F2D5', '#FFEAA7', '#DFE6E9'];
        $hairColors = ['#2C1B18', '#4A312C', '#724133', '#A55728', '#B55239', '#D6B370', '#E8A020', '#5C4033'];
        $names = [
            'Leo', 'Mia', 'Charlie', 'Luna', 'Oliver', 'Emma', 'Noah', 'Ava', 'Liam', 'Sophia',
            'Mason', 'Bella', 'Ethan', 'Zoe', 'Lucas', 'Chloe', 'Jackson', 'Lily', 'Aiden', 'Nora',
            'Logan', 'Ruby', 'James', 'Ella', 'Henry', 'Mila', 'Alexander', 'Aria', 'Daniel', 'Grace',
            'Matthew', 'Hazel', 'Joseph', 'Ivy', 'David', 'Alice', 'Samuel', 'Violet', 'Carter', 'Stella',
            'Wyatt', 'Lucy', 'Jayden', 'Anna', 'John', 'Kate', 'Ryan', 'Rose', 'Owen', 'Jade',
        ];
        $presets = [];
        foreach ($names as $i => $name) {
            $id = str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT);
            $presets[$id] = [
                'id' => $id,
                'name' => $name,
                'skin' => $skins[$i % count($skins)],
                'bg' => $bgs[$i % count($bgs)],
                'hair' => $hairColors[$i % count($hairColors)],
                'style' => $i % 10,
                'accessory' => $i % 5,
            ];
        }
        return $presets;
    }

    public static function isPresetAvatar(?string $avatar): bool
    {
        return is_string($avatar) && preg_match('/^preset:\d{2}$/', $avatar) === 1;
    }

    public static function validatePresetAvatarId(string $id): bool
    {
        return isset(self::avatarPresets()[$id]);
    }

    public static function presetAvatarUrl(string $id): string
    {
        return '/images/avatars/' . $id . '.svg';
    }

    /** 头像 HTML（兼容 preset:NN、http/uploads/data、纯数字、首字母） */
    public static function avatarHtml(?string $avatar, string $name, int $size = 40, string $class = ''): string
    {
        $name = $name !== '' ? $name : 'U';
        $size = max(24, min(120, $size));
        $style = 'width:' . $size . 'px;height:' . $size . 'px;font-size:' . (int)round($size * 0.42) . 'px;';
        $cls = trim('user-avatar ' . $class);
        $a = trim((string)$avatar);
        if (self::isPresetAvatar($a)) {
            $url = self::presetAvatarUrl(substr($a, 7));
            return '<span class="' . e($cls) . ' user-avatar-img" style="' . $style . '"><img src="' . e($url) . '" alt="" loading="lazy"></span>';
        }
        if ($a !== '' && preg_match('#^(https?://|uploads/|data:image/)#i', $a)) {
            return '<span class="' . e($cls) . ' user-avatar-img" style="' . $style . '"><img src="' . e($a) . '" alt="" loading="lazy"></span>';
        }
        if ($a !== '' && ctype_digit($a)) {
            return '<span class="' . e($cls) . ' user-avatar-img" style="' . $style . '"><img src="' . e(self::presetAvatarUrl($a)) . '" alt="" loading="lazy"></span>';
        }
        return '<span class="' . e($cls) . ' user-avatar-initial" style="' . $style . '">' . e(mb_substr($name, 0, 1)) . '</span>';
    }

    /** 头像选择器单项（旧 renderAvatarPresetOption） */
    public static function avatarPresetOption(string $id, array $preset, bool $selected = false, int $size = 48): string
    {
        $sel = $selected ? ' is-selected' : '';
        $url = self::presetAvatarUrl($id);
        return '<label class="avatar-pick-item' . $sel . '" title="卡通头像 ' . (int)$id . '">'
            . '<input type="radio" name="avatar_preset" value="' . e($id) . '"' . ($selected ? ' checked' : '') . '>'
            . '<span class="avatar-pick-face" style="width:' . $size . 'px;height:' . $size . 'px;">'
            . '<img src="' . e($url) . '" alt="" loading="lazy" width="' . $size . '" height="' . $size . '">'
            . '</span></label>';
    }

    // ============ 管理端常用入口（dock）============

    /** 旧 getAdminQuickDockCatalog：action 白名单目录，链接交由 menuUrl 映射 */
    public static function adminDockCatalog(bool $isAdmin): array
    {
        $tones = ['a2', 'a1', 'a3', 'a4', 'a5', 'a8', 'a7', 'a6'];
        $items = [
            ['key' => 'student_list', 'name' => '学生列表', 'icon' => 'fa-solid fa-users', 'action' => 'student_list'],
            ['key' => 'student_wx_guests', 'name' => '微信访客', 'icon' => 'fa-solid fa-user-clock', 'action' => 'student_wx_guests', 'admin_only' => true],
            ['key' => 'student_wx_bind', 'name' => '微信绑定', 'icon' => 'fa-brands fa-weixin', 'action' => 'student_wx_bind', 'admin_only' => true],
            ['key' => 'course_list', 'name' => '课程管理', 'icon' => 'fa-solid fa-book', 'action' => 'course_list'],
            ['key' => 'class_time_list', 'name' => '上课时间', 'icon' => 'fa-solid fa-clock', 'action' => 'class_time_list'],
            ['key' => 'course_record_add', 'name' => '消课录入', 'icon' => 'fa-solid fa-edit', 'action' => 'course_record_add'],
            ['key' => 'course_recharge', 'name' => '学生充值', 'icon' => 'fa-solid fa-coins', 'action' => 'course_recharge'],
            ['key' => 'message_list', 'name' => '消息中心', 'icon' => 'fa-solid fa-envelope', 'action' => 'message_list'],
            ['key' => 'course_record', 'name' => '消课记录', 'icon' => 'fa-solid fa-chart-bar', 'action' => 'course_record'],
            ['key' => 'checkin_task_list', 'name' => '打卡任务', 'icon' => 'fa-solid fa-calendar-check', 'action' => 'checkin_task_list'],
            ['key' => 'mc_list', 'name' => '打卡辅助', 'icon' => 'fa-solid fa-clipboard-check', 'action' => 'mc_list'],
            ['key' => 'homework_manage', 'name' => '作业管理', 'icon' => 'fa-solid fa-tasks', 'action' => 'homework_manage'],
            ['key' => 'copybook_list', 'name' => '字帖生成', 'icon' => 'fa-solid fa-pen-fancy', 'action' => 'copybook_list', 'admin_only' => true],
            ['key' => 'points_list', 'name' => '积分管理', 'icon' => 'fa-solid fa-star', 'action' => 'points_list', 'admin_only' => true],
            ['key' => 'point_product_list', 'name' => '商品管理', 'icon' => 'fa-solid fa-gift', 'action' => 'point_product_list', 'admin_only' => true],
            ['key' => 'teacher_list', 'name' => '老师管理', 'icon' => 'fa-solid fa-user-tie', 'action' => 'teacher_list', 'admin_only' => true],
            ['key' => 'income_stats', 'name' => '收入统计', 'icon' => 'fa-solid fa-chart-line', 'action' => 'income_stats', 'admin_only' => true],
            ['key' => 'banner_list', 'name' => '轮播图', 'icon' => 'fa-solid fa-images', 'action' => 'banner_list', 'admin_only' => true],
            ['key' => 'news_list', 'name' => '新闻管理', 'icon' => 'fa-solid fa-newspaper', 'action' => 'news_list', 'admin_only' => true],
            ['key' => 'public_video_list', 'name' => '公开课程', 'icon' => 'fa-solid fa-video', 'action' => 'public_video_list', 'admin_only' => true],
            ['key' => 'page_content_manage', 'name' => '单页管理', 'icon' => 'fa-solid fa-file-lines', 'action' => 'page_content_manage', 'admin_only' => true],
            ['key' => 'menu_list', 'name' => '菜单管理', 'icon' => 'fa-solid fa-list', 'action' => 'menu_list', 'admin_only' => true],
            ['key' => 'system_settings', 'name' => '系统设置', 'icon' => 'fa-solid fa-gear', 'action' => 'system_settings', 'admin_only' => true],
            ['key' => 'subscribe_manage', 'name' => '订阅消息', 'icon' => 'fa-solid fa-bullhorn', 'action' => 'subscribe_manage', 'admin_only' => true],
            ['key' => 'campus_list', 'name' => '校区管理', 'icon' => 'fa-solid fa-location-dot', 'action' => 'campus_list', 'admin_only' => true],
            ['key' => 'notice_list', 'name' => '班级通知', 'icon' => 'fa-solid fa-bell', 'action' => 'notice_list'],
            ['key' => 'promoter_list', 'name' => '推广人管理', 'icon' => 'fa-solid fa-user-plus', 'action' => 'promoter_list', 'admin_only' => true],
            ['key' => 'commission_settings', 'name' => '佣金设置', 'icon' => 'fa-solid fa-money-bill', 'action' => 'commission_settings', 'admin_only' => true],
            ['key' => 'commission_withdraw_review', 'name' => '提现审核', 'icon' => 'fa-solid fa-clipboard-check', 'action' => 'commission_withdraw_review', 'admin_only' => true],
            ['key' => 'campus_poster', 'name' => '招生海报', 'icon' => 'fa-solid fa-scroll', 'action' => 'campus_poster', 'admin_only' => true],
            ['key' => 'poster_bg_list', 'name' => '海报背景', 'icon' => 'fa-solid fa-panorama', 'action' => 'poster_bg_list', 'admin_only' => true],
        ];
        $out = [];
        $i = 0;
        foreach ($items as $item) {
            if (!empty($item['admin_only']) && !$isAdmin) {
                continue;
            }
            if (!PortalPlugin::canAccessAction($item['action'])) {
                continue;
            }
            $item['ico'] = $tones[$i % count($tones)];
            $item['url'] = PortalPlugin::menuUrl('index.php?action=' . $item['action']);
            unset($item['admin_only']);
            $out[] = $item;
            $i++;
        }
        return $out;
    }

    public static function adminDockDefaultKeys(): array
    {
        return ['student_list', 'course_list', 'course_recharge', 'message_list', 'homework_manage', 'checkin_task_list'];
    }

    /** 旧 getAdminQuickDockItems：读 system_settings.user_center_admin_dock 并白名单过滤 */
    public static function adminDockItems(bool $isAdmin, int $max = 6): array
    {
        $catalog = self::adminDockCatalog($isAdmin);
        $byKey = [];
        foreach ($catalog as $item) {
            $byKey[$item['key']] = $item;
        }
        $keys = [];
        $tid = TenantResolver::id();
        try {
            $row = Db::first(
                "SELECT setting_value FROM system_settings WHERE setting_key = 'user_center_admin_dock'" . ($tid > 0 ? ' AND tenant_id = ' . $tid : '') . ' LIMIT 1'
            );
            $raw = (string)($row['setting_value'] ?? '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $k) {
                        $k = trim((string)$k);
                        if ($k !== '' && isset($byKey[$k])) {
                            $keys[] = $k;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        if ($keys === []) {
            foreach (self::adminDockDefaultKeys() as $k) {
                if (isset($byKey[$k])) {
                    $keys[] = $k;
                }
            }
        }
        foreach ($catalog as $item) {
            if (count($keys) >= $max) {
                break;
            }
            if (!in_array($item['key'], $keys, true)) {
                $keys[] = $item['key'];
            }
        }
        $items = [];
        $tones = ['a2', 'a1', 'a3', 'a4', 'a5', 'a8'];
        foreach (array_slice($keys, 0, $max) as $idx => $k) {
            $row = $byKey[$k];
            $row['ico'] = $tones[$idx % count($tones)];
            $items[] = $row;
        }
        return $items;
    }

    /** 保存 dock：白名单 + 去重 + 最多 6 + 至少 1；返回清洗后的 keys 或 null（失败） */
    public static function saveAdminDock(array $keys, bool $isAdmin): ?array
    {
        if (!$isAdmin) {
            return null;
        }
        $allowed = [];
        foreach (self::adminDockCatalog(true) as $item) {
            $allowed[$item['key']] = true;
        }
        $clean = [];
        foreach ($keys as $k) {
            $k = trim((string)$k);
            if ($k !== '' && isset($allowed[$k]) && !in_array($k, $clean, true)) {
                $clean[] = $k;
            }
            if (count($clean) >= 6) {
                break;
            }
        }
        if ($clean === []) {
            return null;
        }
        $tid = TenantResolver::id();
        try {
            $existing = Db::first(
                "SELECT id FROM system_settings WHERE setting_key = 'user_center_admin_dock'" . ($tid > 0 ? ' AND tenant_id = ' . $tid : '') . ' LIMIT 1'
            );
            $value = json_encode($clean, JSON_UNESCAPED_UNICODE);
            if ($existing) {
                Db::execute(
                    "UPDATE system_settings SET setting_value = ? WHERE id = ?",
                    [$value, (int)$existing['id']]
                );
            } else {
                Db::insert('system_settings', [
                    'setting_key' => 'user_center_admin_dock',
                    'setting_value' => $value,
                    'tenant_id' => $tid,
                ]);
            }
            return $clean;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ============ 单页内容 ============

    public static function pageTitles(): array
    {
        return ['about' => '关于我们', 'pricing' => '收费标准', 'contact' => '联系我们'];
    }

    /** 旧 PageContentHelper::getPage：demo 租户等缺数据时幂等补默认行 */
    public static function pageContent(string $key): ?array
    {
        $tid = TenantResolver::id();
        $cond = $tid > 0 ? ' AND tenant_id = ' . $tid : '';
        try {
            $row = Db::first("SELECT * FROM page_contents WHERE page_key = ?{$cond} LIMIT 1", [$key]);
            if ($row) {
                return $row;
            }
            // 兼容旧单租户数据：tenant_id=0 有内容则认领到当前租户
            if ($tid > 0) {
                $legacy = Db::first("SELECT * FROM page_contents WHERE page_key = ? AND tenant_id = 0 LIMIT 1", [$key]);
                if ($legacy) {
                    Db::execute('UPDATE page_contents SET tenant_id = ? WHERE id = ?', [$tid, (int)$legacy['id']]);
                    return $legacy;
                }
            }
            $titles = self::pageTitles();
            Db::insert('page_contents', [
                'page_key' => $key,
                'title' => $titles[$key] ?? '页面不存在',
                'content' => '暂无内容，请联系校区管理在「单页管理」中编辑。',
                'tenant_id' => $tid,
            ]);
            return Db::first("SELECT * FROM page_contents WHERE page_key = ?{$cond} LIMIT 1", [$key]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** 旧 renderRichContent：白名单富文本清洗 */
    public static function richContent(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }
        $html = (string)$html;
        $html = preg_replace('#<(script|iframe|object|embed|form|link|meta|svg|math)\b[^>]*>.*?</\1>#is', '', $html);
        $html = preg_replace('#<(script|iframe|object|embed|form|link|meta|svg|math|base)\b[^>]*/?>#is', '', $html);
        $html = preg_replace('#on\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#is', '', $html);
        $html = preg_replace('#javascript\s*:#i', '', $html);
        $html = preg_replace('#vbscript\s*:#i', '', $html);
        $html = preg_replace('#data\s*:#i', '', $html);
        $allowed = '<p><br><div><span><strong><b><em><i><u><s><ul><ol><li><h1><h2><h3><h4><h5><h6>'
            . '<table><thead><tbody><tr><th><td><blockquote><pre><code><hr><img><a>';
        $html = strip_tags($html, $allowed);
        $html = preg_replace_callback('#<(img|a)\b([^>]*)>#i', static function ($m): string {
            $tag = strtolower($m[1]);
            $attrs = $m[2];
            $keep = [];
            if ($tag === 'img') {
                if (preg_match('/\bsrc\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrs, $sm)) {
                    $src = $sm[2] !== '' ? $sm[2] : ($sm[3] !== '' ? $sm[3] : $sm[4]);
                    $src = trim(html_entity_decode($src, ENT_QUOTES, 'UTF-8'));
                    if (preg_match('#^(https?:)?//#i', $src) || preg_match('#^(/|uploads/)#i', $src)) {
                        $keep[] = 'src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"';
                    }
                }
                if (preg_match('/\balt\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $attrs, $am)) {
                    $alt = $am[2] !== '' ? $am[2] : $am[3];
                    $keep[] = 'alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '"';
                }
                $keep[] = 'style="max-width:100%;height:auto"';
                return '<img ' . implode(' ', $keep) . '>';
            }
            if (preg_match('/\bhref\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrs, $hm)) {
                $href = $hm[2] !== '' ? $hm[2] : ($hm[3] !== '' ? $hm[3] : $hm[4]);
                $href = trim(html_entity_decode($href, ENT_QUOTES, 'UTF-8'));
                if (preg_match('#^(https?:)?//#i', $href) || str_starts_with($href, '/') || str_starts_with($href, '#')) {
                    $keep[] = 'href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"';
                    $keep[] = 'rel="noopener noreferrer"';
                    $keep[] = 'target="_blank"';
                }
            }
            return empty($keep) ? '<a>' : '<a ' . implode(' ', $keep) . '>';
        }, $html);
        $html = preg_replace_callback('#<(p|div|span|strong|b|em|i|u|s|ul|ol|li|h[1-6]|table|thead|tbody|tr|th|td|blockquote|pre|code|hr)\b[^>]*>#i', static function ($m): string {
            return '<' . strtolower($m[1]) . '>';
        }, $html);
        if (!preg_match('/<(p|div|br|ul|ol|li|table|img|h[1-6]|span|strong|em|a)\b/i', $html)) {
            return nl2br(e($html));
        }
        return $html;
    }

    // ============ 通用展示 ============

    public static function formatMoney(float|int|string $amount): string
    {
        return number_format((float)$amount, 2, '.', ',');
    }

    public static function pagination(int $total, int $page, int $perPage, string $urlPath): string
    {
        $pages = max(1, (int)ceil($total / $perPage));
        if ($pages <= 1) {
            return '';
        }
        $html = '<div class="pagination">';
        $from = max(1, $page - 2);
        $to = min($pages, $page + 2);
        if ($page > 1) {
            $html .= '<a href="' . e(TenantResolver::url($urlPath, ['page' => $page - 1])) . '">上一页</a>';
        }
        for ($p = $from; $p <= $to; $p++) {
            $html .= $p === $page
                ? '<span class="current">' . $p . '</span>'
                : '<a href="' . e(TenantResolver::url($urlPath, ['page' => $p])) . '">' . $p . '</a>';
        }
        if ($page < $pages) {
            $html .= '<a href="' . e(TenantResolver::url($urlPath, ['page' => $page + 1])) . '">下一页</a>';
        }
        $html .= '<span class="page-info">' . $page . ' / ' . $pages . '</span></div>';
        return $html;
    }

    public static function isStudent(): bool
    {
        return Auth::isUserLoggedIn() && (int)Session::get('role', 0) === self::ROLE_STUDENT;
    }

    public static function isTeacher(): bool
    {
        return Auth::isUserLoggedIn() && (int)Session::get('role', 0) === self::ROLE_TEACHER;
    }

    public static function isAdmin(): bool
    {
        return Auth::isUserLoggedIn() && (int)Session::get('role', 0) === self::ROLE_ADMIN;
    }
}
