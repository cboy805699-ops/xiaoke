<?php
declare(strict_types=1);

namespace Plugin\portal;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;

/**
 * 学生门户数据服务（迁移自旧 modules/functions.php 相关 helper + CampusService 展示逻辑）。
 * 全部 SQL 与旧版逐条一致（tenant 过滤 = sqlTenantAnd 等价：TENANT_ID>0 时追加 AND tenant_id）。
 */
final class PortalService
{
    private const ROLE_STUDENT = 1;
    private const RECORD_TYPE_DEDUCT = 1;
    private const RECORD_TYPE_RECHARGE = 2;
    private const MSG_TYPE_RECHARGE = 6;

    private static function tenantAnd(string $tableAlias = ''): string
    {
        $tid = \App\Tenant\TenantResolver::id();
        return $tid > 0 ? " AND {$tableAlias}tenant_id = " . $tid : '';
    }

    // ---- 站点信息（旧 loadSiteName / loadSiteLogo） ----

    public static function siteName(): string
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $tid = \App\Tenant\TenantResolver::id();
            if ($tid > 0) {
                $row = Db::first("SELECT setting_value FROM system_settings WHERE setting_key = 'site_name' AND tenant_id = ? LIMIT 1", [$tid]);
                if ($row && !empty($row['setting_value'])) {
                    return $cache = (string)$row['setting_value'];
                }
            }
        } catch (\Throwable $e) {
        }
        return $cache = (string)(defined('SITE_NAME') ? SITE_NAME : '销课云');
    }

    public static function siteLogo(): string
    {
        static $cache = [];
        $tid = \App\Tenant\TenantResolver::id();
        $key = (string)$tid;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        try {
            if ($tid <= 0) {
                return $cache[$key] = '';
            }
            $row = Db::first("SELECT setting_value FROM system_settings WHERE setting_key = 'site_logo' AND tenant_id = ? LIMIT 1", [$tid]);
            $path = trim((string)($row['setting_value'] ?? ''));
            if ($path === '') {
                return $cache[$key] = '';
            }
            if (preg_match('#^https?://#i', $path)) {
                return $cache[$key] = $path;
            }
            $path = ltrim(str_replace('\\', '/', $path), '/');
            return str_starts_with($path, 'uploads/') ? $path : '';
        } catch (\Throwable $e) {
            return $cache[$key] = '';
        }
    }

    // ---- 学生统计（旧 getStudentRemainingHours / getStudentTotalPoints / getUnreadMessageCount） ----

    public static function remainingHours(int $studentId): float
    {
        $ts = self::tenantAnd();
        $purchased = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ?{$ts}",
            [$studentId, self::RECORD_TYPE_RECHARGE]
        );
        $deducted = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ?{$ts}",
            [$studentId, self::RECORD_TYPE_DEDUCT]
        );
        return $purchased - $deducted;
    }

    public static function totalPoints(int $studentId): int
    {
        return (int)Db::scalar(
            "SELECT COALESCE(SUM(points), 0) FROM student_points WHERE student_id = ?" . self::tenantAnd(),
            [$studentId]
        );
    }

    public static function unreadMessageCount(): int
    {
        if (!Auth::isUserLoggedIn()) {
            return 0;
        }
        $uid = (int)Session::get('user_id');
        return (int)Db::scalar(
            "SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND (is_read = 0 OR (msg_type = ? AND extra_data IS NOT NULL AND extra_data <> ''))" . self::tenantAnd(),
            [$uid, self::MSG_TYPE_RECHARGE]
        );
    }

    // ---- 顶栏数据（旧 getStudentNavData） ----

    public static function navData(): array
    {
        $isLoggedIn = Auth::isUserLoggedIn();
        $data = [
            'user' => $isLoggedIn ? [
                'id' => (int)Session::get('user_id'),
                'username' => (string)Session::get('username', ''),
                'real_name' => (string)Session::get('real_name', ''),
                'avatar' => Session::get('avatar'),
            ] : null,
            'unreadCount' => 0,
            'recentMessages' => [],
            'remaining' => 0,
            'points' => 0,
            // 已登录即为登录态（学生/老师/管理员）；旧版 isStudent() 限定导致管理员门户显示"登录"按钮
            'isLoggedIn' => $isLoggedIn,
            'isStudent' => $isLoggedIn && (int)Session::get('role') === self::ROLE_STUDENT,
        ];
        if (!$data['isStudent']) {
            // 剩余课时/消息是学员专属数据，非学员不查询
            return $data;
        }
        $uid = (int)Session::get('user_id');
        $data['unreadCount'] = self::unreadMessageCount();
        $data['remaining'] = self::remainingHours($uid);
        $data['points'] = self::totalPoints($uid);
        try {
            $data['recentMessages'] = Db::select(
                "SELECT id, title, content, is_read, created_at FROM messages WHERE receiver_id = ?" . self::tenantAnd() . " ORDER BY created_at DESC LIMIT 3",
                [$uid]
            );
        } catch (\Throwable $e) {
            $data['recentMessages'] = [];
        }
        return $data;
    }

    /** 顶栏校区名（旧 CampusService::getLoginCampusDisplay 等价，只读展示） */
    public static function campusDisplay(): ?array
    {
        if (!Auth::isUserLoggedIn()) {
            return null;
        }
        $cid = (int)Session::get('campus_id', 0);
        $isAdmin = (int)Session::get('role') === 3;
        if ($cid <= 0 && $isAdmin) {
            // 阶段1 多校区（2026-12-17）：总校长 session=0 看全部，但单校区机构应照常显示
            // 真实校区名（保持现状），只有多校区才显示「全部校区」。
            try {
                $tid = \App\Tenant\TenantResolver::id();
                $rows = Db::select(
                    'SELECT id, name, is_head FROM tenant_campuses WHERE status = 1'
                    . ($tid > 0 ? ' AND tenant_id = ' . $tid : '')
                    . ' ORDER BY is_head DESC, id ASC'
                );
                if (count($rows) === 1) {
                    return [
                        'id' => (int)$rows[0]['id'],
                        'name' => (string)$rows[0]['name'],
                        'is_head' => (int)($rows[0]['is_head'] ?? 0),
                    ];
                }
            } catch (\Throwable $e) {
                // 查询失败落回「全部校区」
            }
            return ['id' => 0, 'name' => '全部校区', 'is_head' => 0];
        }
        if ($cid <= 0) {
            try {
                $cid = (int)Db::scalar('SELECT campus_id FROM users WHERE id = ?', [(int)Session::get('user_id')]);
            } catch (\Throwable $e) {
                return null;
            }
        }
        if ($cid <= 0) {
            return null;
        }
        try {
            $campus = Db::first('SELECT name, is_head FROM tenant_campuses WHERE id = ?', [$cid]);
        } catch (\Throwable $e) {
            return null;
        }
        return $campus ? ['id' => $cid, 'name' => (string)$campus['name'], 'is_head' => (int)$campus['is_head']] : null;
    }

    /** 默认底栏项（取自 system 插件 DEFAULT_MENUS；仅表空兜底，单一数据源） */
    private static function pluginDefaultMenus(string $tab): array
    {
        $rows = \Plugin\system\SystemService::DEFAULT_MENUS[$tab] ?? [];
        return array_map(static fn(array $m): array => [
            'name' => $m['name'], 'icon' => $m['icon'], 'url' => $m['url'],
        ], $rows);
    }

    // ---- 底栏菜单（旧 getStudentFooterMenus + tenantMenuUrl + FeatureGate 过滤） ----

    public static function footerMenus(): array
    {
        // 默认菜单唯一数据源：system 插件 DEFAULT_MENUS（菜单管理页「恢复默认」同源），
        // 仅在 menus 表为空时启用；有表数据完全按表（菜单管理可控），不在本文件重复硬编码。
        $fallback = self::pluginDefaultMenus('student');
        try {
            $menus = Db::select(
                "SELECT * FROM menus WHERE is_visible = 1 AND role_type = 1" . self::tenantAnd() . " ORDER BY sort_order ASC, id ASC"
            );
        } catch (\Throwable $e) {
            $menus = [];
        }
        if (!$menus) {
            $menus = $fallback;
        }
        $items = self::buildFooterItems($menus, false, true);
        return self::fitFooterSlots($items, $fallback, false);
    }

    /**
     * 底栏菜单项统一转换：URL 映射、功能码过滤、管理端 key/icon 修正。
     * $checkGate=false 用于补齐标准项——导航本身不执行功能，权限由目标页守卫。
     */
    private static function buildFooterItems(array $menus, bool $admin, bool $checkGate = true): array
    {
        $out = [];
        foreach ($menus as $m) {
            $rawUrl = (string)($m['url'] ?? '');
            // E1 修复：action 须取自映射前的原始 URL——对齐旧 filterMenusByFeatureAccess
            // 按 menus.url 的 strpos 判定（旧 saas tenantMenuUrl 重写后仍保留 action= 查询）。
            // 此前从映射后 URL 提取，_r 路由无 action=，致功能码过滤失效 + 管理端
            // index→admin-home 归并分支永不命中。
            $action = '';
            if (preg_match('/[?&]action=([^&]+)/', $rawUrl, $mm)) {
                $action = urldecode($mm[1]);
            }
            $url = PortalPlugin::menuUrl($rawUrl);
            if ($checkGate && $action !== '' && !PortalPlugin::canAccessAction($action)) {
                continue;
            }
            $name = (string)($m['name'] ?? '');
            $key = (string)($m['key'] ?? '');
            $icon = trim((string)($m['icon'] ?: 'fa-solid fa-circle'));
            // 旧库存 fa4 写法（fa fa-home），FA6 需换成 fa-solid 别名
            if (str_starts_with($icon, 'fa ')) {
                $icon = 'fa-solid ' . substr($icon, 3);
            }
            if ($admin) {
                if ($key === 'home' || $name === '首页') {
                    // 用户最终裁定（2026-12-11）：portal/home 才是首页（两端共用门户），
                    // portal/admin-home 只是管理页面；管理端底栏「首页」指门户（旧 :3019 同源）
                    $url = \App\Tenant\TenantResolver::url('portal/home');
                    $key = 'home';
                } elseif ($action === 'index') {
                    // 旧 menus 里「功能管理」指向 index（管理首页），新框架落 portal/admin-home
                    $url = \App\Tenant\TenantResolver::url('portal/admin-home');
                    $key = 'home';
                }
                $out[] = ['name' => $name, 'icon' => $icon, 'url' => $url, 'key' => $key];
            } else {
                $out[] = ['name' => $name, 'icon' => $icon, 'url' => $url];
            }
        }
        return $out;
    }

    /**
     * 固定 5 槽位：重名/重链去重、超出截断。
     * E1 补丁（用户报「菜单管理改不动全部底栏项」）：去掉「不足 5 槽用 fallback 补齐」——
     * 旧 getStudentFooterMenus/getAdminFooterMenus（modules/functions.php:3062/3007）均为
     * 表有数据只用表数据（4 项显示 4 项），表空才用内置 5 项；补位项不在 menus 表，
     * 菜单管理页无法管理，破坏受控性。$fallback 参数保留仅为兼容调用点。
     */
    private static function fitFooterSlots(array $items, array $fallback, bool $admin): array
    {
        $seenName = [];
        $seenUrl = [];
        $out = [];
        $add = static function (array $item) use (&$seenName, &$seenUrl, &$out): void {
            if (count($out) >= 5 || isset($seenName[$item['name']]) || isset($seenUrl[$item['url']])) {
                return;
            }
            $seenName[$item['name']] = true;
            $seenUrl[$item['url']] = true;
            $out[] = $item;
        };
        foreach ($items as $item) {
            $add($item);
        }
        return $out;
    }

    /** 从底栏菜单 URL 提取旧 action（新路由经 ACTION_MAP 反查），供两端高亮共用 */
    public static function footerMenuAction(string $url): string
    {
        if (preg_match('/[?&]action=([^&]+)/', $url, $m)) {
            return urldecode($m[1]);
        }
        // E1 修复（QA-R1 E0-b）：_r 值含编码斜杠（如 portal%2Fhome），旧正则 [a-z0-9/-]
        // 遇 % 截断只取到「portal」，ACTION_MAP 反查恒失配 → 底栏高亮在真实 DB 菜单源下恒不命中。
        // 改为整段捕获（[^&]+）后再 urldecode，与 PHP 自动解码后的 $_GET['_r'] 同源。
        if (preg_match('~[?&]_r=([^&]+)~', $url, $m)) {
            $route = rtrim(urldecode($m[1]), '/');
            // 管理宫格（portal/admin-home）归并旧 action=index（旧 pages/index.php）；
            // 与底栏「首页」项（action=home）不同源 → 宫格页底栏不高亮（旧 pages/index.php:1194 显式置空）
            if ($route === 'portal/admin-home') {
                return 'index';
            }
            // 管理端课程管理规范路由是 course（与 action=course_list 同源），
            // 补此归并后菜单 URL 直接存新路由也能正确高亮。
            if ($route === 'course') {
                return 'course_list';
            }
            foreach (PortalPlugin::ACTION_MAP as $action => $path) {
                if (rtrim(preg_replace('/\{[^}]+\}/', '', (string)$path), '/') === $route) {
                    return $action;
                }
            }
        }
        return '';
    }

    /** 管理员/老师底栏（旧 getAdminFooterMenus：menus.role_type=2 + 功能码过滤） */
    public static function adminFooterMenus(): array
    {
        // 同 footerMenus：默认项统一来自 system 插件 DEFAULT_MENUS
        $fallback = self::pluginDefaultMenus('admin');
        try {
            $menus = Db::select(
                "SELECT * FROM menus WHERE is_visible = 1 AND role_type = 2" . self::tenantAnd() . ' ORDER BY sort_order ASC, id ASC'
            );
        } catch (\Throwable $e) {
            $menus = [];
        }
        if (!$menus) {
            $menus = $fallback;
        }
        $items = self::buildFooterItems($menus, true, true);
        return self::fitFooterSlots($items, $fallback, true);
    }

    // ---- 展示 helper（旧 formatDate / formatHours / renderUserAvatar 等价） ----

    public static function formatDate(?string $datetime, string $format = 'Y-m-d H:i'): string
    {
        if ($datetime === null || $datetime === '') {
            return '';
        }
        $ts = strtotime($datetime);
        return $ts ? date($format, $ts) : '';
    }

    public static function formatHours(float|int|string $hours): string
    {
        $h = (float)$hours;
        return $h == (int)$h ? (string)(int)$h : rtrim(rtrim(number_format($h, 1, '.', ''), '0'), '.');
    }

    /** 头像渲染（旧 renderUserAvatar 简化等价）：http/uploads/data → 图片；纯数字 → 旧站卡通头像 SVG；否则首字母 */
    public static function avatarHtml(?string $avatar, string $name, int $size = 32): string
    {
        $name = $name !== '' ? $name : 'U';
        $style = 'width:' . $size . 'px;height:' . $size . 'px;font-size:' . (int)round($size * 0.42) . 'px;';
        $a = trim((string)$avatar);
        if ($a !== '' && (preg_match('#^(https?://|uploads/|data:image/)#i', $a))) {
            return '<span class="user-avatar user-avatar-img" style="' . $style . '"><img src="' . e($a) . '" alt="" loading="lazy"></span>';
        }
        if ($a !== '' && ctype_digit($a)) {
            return '<span class="user-avatar user-avatar-img" style="' . $style . '"><img src="/images/avatars/' . (int)$a . '.svg" alt="" loading="lazy"></span>';
        }
        return '<span class="user-avatar user-avatar-initial" style="' . $style . '">' . e(mb_substr($name, 0, 1)) . '</span>';
    }

    /** 外链合法性（旧 isValidExternalUrl 等价）：http(s) 绝对链或站内路径 */
    public static function isValidExternalUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }
        return (bool)preg_match('~^(https?://|/|index\.php)~i', $url);
    }
}
