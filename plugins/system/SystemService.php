<?php
declare(strict_types=1);

namespace Plugin\system;

use App\Core\Db;
use App\Core\SiteUrl;
use App\Tenant\TenantResolver;

/**
 * 系统设置与杂项服务（P11f，迁移自旧 pages/{system_settings,tenant_qr,menu_list,
 * teacher_list,teacher_edit,income_stats,subscribe_manage*,campus_*}.php）。
 * 查询与写入口径逐条对齐旧版；旧 functions.php / SubscribeService / CampusService /
 * PlanLimits 经 MpPlugin::bootLegacyServices() 只读复用（同 P10c 先例）。
 */
final class SystemService
{
    private const ROLE_TEACHER = 2;
    private const ROLE_ADMIN = 3;

    public static function bootLegacy(): void
    {
        \Plugin\mp\MpPlugin::bootLegacyServices();
    }

    public static function tenantAnd(string $alias = ''): string
    {
        $tid = TenantResolver::id();
        return $tid > 0 ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'tenant_id = ' . $tid : '';
    }

    public static function tid(): int
    {
        return TenantResolver::id();
    }

    // ================= 系统设置 / 二维码 =================

    /** 旧 system_settings.php 三块取值：site_name / footer_copyright / logo / 登录链接 / 二维码 */
    public static function siteInfo(): array
    {
        self::bootLegacy();
        $siteName = (string)(Db::first(
            "SELECT setting_value FROM system_settings WHERE setting_key = 'site_name'" . self::tenantAnd()
        )['setting_value'] ?? (defined('SITE_NAME_DB') ? SITE_NAME_DB : '销课云'));
        $copyright = (string)(Db::first(
            "SELECT setting_value FROM system_settings WHERE setting_key = 'footer_copyright'" . self::tenantAnd()
        )['setting_value'] ?? $siteName);
        $logo = function_exists('loadSiteLogo') ? (string)loadSiteLogo() : '';
        $slug = TenantResolver::slug();
        $tenant = TenantResolver::current() ?? [];
        $mp = class_exists('MiniProgramService')
            ? \MiniProgramService::getTenantPayload($slug, false)
            : ['ok' => false];
        $mpConfigured = !empty($mp['mpConfigured']);
        $bust = substr(md5($logo), 0, 8);
        return [
            'site_name' => $siteName,
            'footer_copyright' => $copyright,
            'site_logo' => $logo,
            'tenant_name' => (string)($tenant['name'] ?? $siteName),
            'login_url' => self::siteLoginUrl($slug),
            'school_entry_url' => SiteUrl::baseUrl() . TenantResolver::url('portal/home', ['tenant' => $slug]),
            'qr_login_url' => TenantResolver::url('system/qr', ['type' => 'login', 'size' => 200, 'v' => $bust]),
            'qr_mp_url' => TenantResolver::url('system/qr', ['type' => 'mp', 'v' => $bust . ($mpConfigured ? '1' : '0')]),
            'mp_path' => (string)($mp['mpPath'] ?? ('/pages/entry/entry?tenant=' . rawurlencode($slug))),
            'mp_configured' => $mpConfigured,
            'mp_h5_base_url' => \Plugin\course\CourseRecordService::getSetting('mp_h5_base_url'),
        ];
    }

    /**
     * 黑D：小程序 H5 地址前缀（mp/tenant/info 返回的 h5LoginUrl 用）。
     * 留空 = 回落站点默认地址（SITE_URL）；填写形如 https://m.example.com 的对外地址。
     */
    public static function saveMpH5BaseUrl(string $url): string
    {
        self::bootLegacy();
        $url = trim($url);
        if ($url === '') {
            \Plugin\course\CourseRecordService::setSetting('mp_h5_base_url', '');
            return '';
        }
        if (!preg_match('#^https?://[^\s]+$#i', $url)) {
            return 'H5 地址须以 http:// 或 https:// 开头';
        }
        \Plugin\course\CourseRecordService::setSetting('mp_h5_base_url', rtrim($url, '/'));
        return '';
    }

    /** 旧 system_settings POST：返回错误文案（''=成功） */
    public static function saveSettings(string $siteName, string $copyright, bool $removeLogo, array $file): string
    {
        self::bootLegacy();
        if ($siteName === '') {
            return '网站名称不能为空';
        }
        \Plugin\course\CourseRecordService::setSetting('site_name', $siteName);
        \Plugin\course\CourseRecordService::setSetting('footer_copyright', $copyright);

        $current = function_exists('loadSiteLogo') ? (string)loadSiteLogo() : '';
        if ($removeLogo && $current !== '') {
            self::removeUploadedFile($current);
            \Plugin\course\CourseRecordService::setSetting('site_logo', '');
            $current = '';
        }

        if (!empty($file['name'])) {
            $result = \uploadFile($file, 'logo');
            if (!empty($result['success']) && !empty($result['path'])) {
                if ($current !== '' && $current !== $result['path']) {
                    self::removeUploadedFile($current);
                }
                \Plugin\course\CourseRecordService::setSetting('site_logo', (string)$result['path']);
                if (!empty($result['cloud_failed'])) {
                    return (string)($result['message'] ?? '云存储上传失败，已暂存本地');
                }
            } else {
                return (string)($result['message'] ?? 'LOGO 上传失败');
            }
        }
        return '';
    }

    /** 仅删除 uploads/ 内文件（旧口径 str_starts_with 'uploads/'） */
    public static function removeUploadedFile(string $path): void
    {
        if (!str_starts_with($path, 'uploads/')) {
            return;
        }
        $base = rtrim((string)(defined('UPLOAD_PATH') ? UPLOAD_PATH : ''), '/\\');
        if ($base === '') {
            return;
        }
        $abs = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, substr($path, strlen('uploads/')));
        if (is_file($abs)) {
            @unlink($abs);
        }
    }

    /** 机构登录链接：按当前请求域名动态拼新框架 auth/login，不再读旧站 SITE_URL 内网地址 */
    public static function siteLoginUrl(string $slug): string
    {
        return SiteUrl::baseUrl() . TenantResolver::url('auth/login', ['tenant' => $slug]);
    }

    /** 旧 tenant_qr.php：PNG 字节（''=需回退公共二维码） */
    public static function qrPng(string $type, int $size): string
    {
        self::bootLegacy();
        $slug = TenantResolver::slug();
        if ($type === 'mp') {
            return function_exists('buildTenantMpQrPng') ? (string)buildTenantMpQrPng($slug) : '';
        }
        // 登录码必须编码新框架登录地址；旧 buildTenantLoginQrPng 编码 getCopybookLoginUrl()
        // （旧站 SITE_URL，常为内网 IP），学员扫码会落到已下线的旧入口。
        return self::loginQrPng($size, $slug);
    }

    /** 以新框架登录链接生成 PNG，沿用旧版磁盘缓存 / LOGO 叠加口径 */
    private static function loginQrPng(int $size, string $slug): string
    {
        $size = max(80, min(512, $size));
        $loginUrl = self::siteLoginUrl($slug);
        $logo = function_exists('loadSiteLogo') ? (string)loadSiteLogo() : '';
        $key = 'new_t' . TenantResolver::id() . '_login_' . $size . '_' . substr(md5($loginUrl . '|' . $logo), 0, 16);
        $cached = function_exists('readTenantQrCache') ? readTenantQrCache($key) : null;
        if ($cached !== null && $cached !== '') {
            return $cached;
        }
        $api = 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size
            . '&margin=6&data=' . rawurlencode($loginUrl);
        $bin = function_exists('fetchBinaryUrl') ? fetchBinaryUrl($api, 4) : null;
        if ($bin === null || $bin === '') {
            return '';
        }
        if ($logo !== '' && function_exists('overlayLogoOnQrPng')) {
            $composed = overlayLogoOnQrPng($bin, $logo, 0.34);
            if ($composed !== null) {
                $bin = $composed;
            }
        }
        if (function_exists('writeTenantQrCache')) {
            writeTenantQrCache($key, $bin);
        }
        return $bin;
    }

    /** 二维码服务不可达时的公共二维码回退，同样指向新框架登录地址 */
    public static function qrFallbackUrl(int $size): string
    {
        $size = max(80, min(256, $size));
        return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size
            . '&margin=6&data=' . rawurlencode(self::siteLoginUrl(TenantResolver::slug()));
    }

    // ================= 菜单管理 =================

    public static function menus(int $roleType): array
    {
        return Db::select(
            'SELECT * FROM menus WHERE role_type = ?' . self::tenantAnd() . ' ORDER BY sort_order ASC, id ASC',
            [$roleType]
        );
    }

    public static function menuOptions(int $roleType): array
    {
        self::bootLegacy();
        return function_exists('getMenuLinkOptions') ? (array)getMenuLinkOptions($roleType) : [];
    }

    public const DEFAULT_MENUS = [
        'student' => [
            ['name' => '首页', 'icon' => 'fa-solid fa-home', 'url' => 'index.php?action=home', 'sort_order' => 1],
            ['name' => '我的课程', 'icon' => 'fa-solid fa-book', 'url' => 'index.php?action=my_courses', 'sort_order' => 2],
            ['name' => '作业提交', 'icon' => 'fa-solid fa-pen', 'url' => 'index.php?action=homework_list', 'sort_order' => 3],
            ['name' => '打卡任务', 'icon' => 'fa-solid fa-calendar-check', 'url' => 'index.php?action=checkin_task_student', 'sort_order' => 4],
            ['name' => '我的', 'icon' => 'fa-solid fa-user', 'url' => 'index.php?action=user_center', 'sort_order' => 5],
        ],
        'admin' => [
            ['name' => '首页', 'icon' => 'fa-solid fa-home', 'url' => 'index.php?action=home', 'sort_order' => 1],
            ['name' => '学生', 'icon' => 'fa-solid fa-users', 'url' => 'index.php?action=student_list', 'sort_order' => 2],
            ['name' => '课程', 'icon' => 'fa-solid fa-book', 'url' => 'index.php?action=course_list', 'sort_order' => 3],
            ['name' => '消息', 'icon' => 'fa-solid fa-comments', 'url' => 'index.php?action=message_list', 'sort_order' => 4],
            ['name' => '我的', 'icon' => 'fa-solid fa-user', 'url' => 'index.php?action=user_center', 'sort_order' => 5],
        ],
    ];

    /** 旧 menu_list 六子操作：返回错误文案（''=成功，需由控制器 flash+redirect） */
    public static function menuAction(string $action, array $post): string
    {
        self::bootLegacy();
        $id = (int)($post['id'] ?? 0);
        switch ($action) {
            case 'toggle':
                if ($id > 0) {
                    // F13：菜单写操作限定本租户（tenant_id=0 平台菜单归平台上下文管理）
                    Db::update('menus', ['is_visible' => (int)($post['is_visible'] ?? 0)], 'id = ? AND tenant_id = ?', [$id, self::tid()]);
                    return '';
                }
                break;
            case 'add':
                $name = trim((string)($post['name'] ?? ''));
                $url = trim((string)($post['url'] ?? ''));
                if ($name === '' || $url === '') {
                    return '请填写菜单名称和链接';
                }
                // F11：落库前超长校验（menus.name varchar(50) / url varchar(100)）
                if ($err = \App\Core\Validate::maxLen($name, 50, '菜单名称')) {
                    return $err;
                }
                if ($err = \App\Core\Validate::maxLen($url, 100, '菜单链接')) {
                    return $err;
                }
                if (!function_exists('isValidMenuUrl') || !\isValidMenuUrl($url)) {
                    return '链接格式不合法，仅允许 index.php?action=... 或 http/https 链接';
                }
                Db::insert('menus', [
                    'name' => $name,
                    'icon' => trim((string)($post['icon'] ?? '')),
                    'url' => $url,
                    'sort_order' => (int)($post['sort_order'] ?? 0),
                    'role_type' => (int)($post['role_type'] ?? 1),
                    'is_visible' => 1,
                    'tenant_id' => self::tid(),
                ]);
                return '';
            case 'update':
                if ($id <= 0 || trim((string)($post['name'] ?? '')) === '') {
                    return '';
                }
                $url = trim((string)($post['url'] ?? ''));
                // F11：落库前超长校验（menus.name varchar(50) / url varchar(100)）
                if ($err = \App\Core\Validate::maxLen(trim((string)$post['name']), 50, '菜单名称')) {
                    return $err;
                }
                if ($err = \App\Core\Validate::maxLen($url, 100, '菜单链接')) {
                    return $err;
                }
                if (!function_exists('isValidMenuUrl') || !\isValidMenuUrl($url)) {
                    return '链接格式不合法，仅允许 index.php?action=... 或 http/https 链接';
                }
                // F13：菜单写操作限定本租户
                Db::update('menus', [
                    'name' => trim((string)$post['name']),
                    'icon' => trim((string)($post['icon'] ?? '')),
                    'url' => $url,
                    'role_type' => (int)($post['role_type'] ?? 1),
                ], 'id = ? AND tenant_id = ?', [$id, self::tid()]);
                return '';
            case 'delete':
                if ($id > 0) {
                    // F13：菜单写操作限定本租户
                    Db::execute('DELETE FROM menus WHERE id = ? AND tenant_id = ?', [$id, self::tid()]);
                    return '';
                }
                break;
            case 'sort':
                foreach ((array)($post['sort_orders'] ?? []) as $menuId => $order) {
                    // F13：菜单写操作限定本租户
                    Db::update('menus', ['sort_order' => (int)$order], 'id = ? AND tenant_id = ?', [(int)$menuId, self::tid()]);
                }
                return '';
            case 'restore_default':
                $tab = (string)($post['tab'] ?? 'student');
                foreach (self::DEFAULT_MENUS[$tab] ?? [] as $item) {
                    Db::insert('menus', $item + [
                        'role_type' => $tab === 'admin' ? 2 : 1,
                        'is_visible' => 1,
                        'tenant_id' => self::tid(),
                    ]);
                }
                return '';
        }
        return '操作无效';
    }

    public static function menuSuccessMessage(string $action): string
    {
        return match ($action) {
            'toggle' => '菜单状态已更新',
            'add' => '菜单添加成功',
            'update' => '菜单已更新',
            'delete' => '菜单已删除',
            'sort' => '排序已更新',
            'restore_default' => '已恢复默认菜单',
            default => '',
        };
    }

    // ================= 教师管理 =================

    public static function teachers(string $search, int $page, int $categoryId = -1): array
    {
        \Plugin\system\CategoryService::ensureSchema(); // 兜底：users.category_id 列存在（幂等）
        $page = max(1, $page);
        $perPage = 15;
        $offset = ($page - 1) * $perPage;
        $where = 'WHERE role = ?' . self::tenantAnd();
        // 多校区隔离（阶段2）：分校校长只看本校老师；总校（campus=0）不加条件
        $where .= CampusScope::and();
        $params = [self::ROLE_TEACHER];
        if ($search !== '') {
            $where .= ' AND (real_name LIKE ? OR phone LIKE ? OR username LIKE ?)';
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }
        // 2026-12-16 类别筛选：-1=全部；0=未分类；>0=指定类别（含停用类别的历史归属）
        if ($categoryId >= 0) {
            $where .= ' AND category_id = ?';
            $params[] = $categoryId;
        }
        $total = (int)Db::scalar("SELECT COUNT(*) FROM users {$where}", $params);
        $rows = Db::select(
            "SELECT id, username, real_name, phone, email, status, created_at, category_id FROM users {$where} ORDER BY created_at DESC LIMIT {$offset}, {$perPage}",
            $params
        );
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $perPage))];
    }

    public static function teacher(int $id): ?array
    {
        return Db::first(
            'SELECT * FROM users WHERE id = ? AND role = ?' . self::tenantAnd(),
            [$id, self::ROLE_TEACHER]
        );
    }

    public static function teacherDelete(int $id): void
    {
        $teacher = Db::first(
            'SELECT id FROM users WHERE id = ? AND role = ?' . self::tenantAnd(),
            [$id, self::ROLE_TEACHER]
        );
        if ($teacher) {
            Db::execute('DELETE FROM users WHERE id = ?', [$id]);
        }
    }

    /** 旧 teacher_edit POST：返回错误文案（''=成功） */
    public static function teacherSave(array $post, int $id, ?array $teacher): string
    {
        self::bootLegacy();
        $username = trim((string)($post['username'] ?? ''));
        $password = (string)($post['password'] ?? '');
        $confirm = (string)($post['password_confirm'] ?? '');
        $realName = trim((string)($post['real_name'] ?? ''));
        $phone = trim((string)($post['phone'] ?? ''));
        $email = trim((string)($post['email'] ?? ''));
        $status = (int)($post['status'] ?? 1);
        // 2026-12-16 任教类别（单选）：0=未分类；非0必须是本租户存在的类别（停用类别也允许保留/选择历史归属）
        $categoryId = (int)($post['category_id'] ?? 0);
        if ($categoryId < 0) {
            $categoryId = 0;
        }
        if ($categoryId > 0 && \Plugin\system\CategoryService::get($categoryId) === null) {
            return '所选类别不存在';
        }

        if ($username === '' && $id <= 0) {
            return '请输入用户名';
        }
        if ($realName === '') {
            return '请输入真实姓名';
        }
        // F11 补点（白R3-3）：落库前超长校验（users.real_name/username varchar(50)）
        if ($err = \App\Core\Validate::maxLen($realName, 50, '真实姓名')) {
            return $err;
        }
        if ($username !== '' && ($err = \App\Core\Validate::maxLen($username, 50, '用户名'))) {
            return $err;
        }
        if ($password !== '' && $password !== $confirm) {
            return '两次输入的密码不一致';
        }
        if ($phone !== '' && !preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return '请输入正确的手机号';
        }
        $exists = false;
        if ($id <= 0 && $username !== '') {
            $exists = Db::first('SELECT id FROM users WHERE username = ?' . self::tenantAnd(), [$username]) !== null;
        }
        if ($exists) {
            return '用户名已存在';
        }

        if ($id > 0) {
            $willActivate = $status === 1 && (int)($teacher['status'] ?? 0) !== 1;
            if ($willActivate && !\PlanLimits::canCreateTeacher()) {
                return \PlanLimits::teacherLimitMessage();
            }
            $data = [
                'real_name' => $realName,
                'phone' => $phone !== '' ? $phone : null,
                'email' => $email !== '' ? $email : null,
                'status' => $status,
                'category_id' => $categoryId,
            ];
            if ($password !== '') {
                $data['password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            Db::update('users', $data, 'id = ?', [$id]);
            return '';
        }

        if ($password === '') {
            return '请输入密码';
        }
        if ($status === 1 && !\PlanLimits::canCreateTeacher()) {
            return \PlanLimits::teacherLimitMessage();
        }
        Db::insert('users', [
            'username' => $username,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'real_name' => $realName,
            'phone' => $phone !== '' ? $phone : null,
            'email' => $email !== '' ? $email : null,
            'role' => self::ROLE_TEACHER,
            'status' => $status,
            'category_id' => $categoryId,
            'tenant_id' => self::tid(),
            // 多校区隔离（阶段2 写入侧）：新老师归属当前校区（总校视图=总校 ID）
            'campus_id' => CampusScope::writeCampus(),
        ]);
        return '';
    }

    // ================= 收支统计 =================

    /** 旧 income_stats.php：日期钳制 + 充值/退费/推荐佣金 + 净收入 */
    /** 历史迁移截止日（含）：该日及之前的充值视为迁移存量，从经营口径（实收/趋势/日报）排除；
     *  预收负债与学员余额重放不受影响。''=不排除（2026-12-16 校长反馈 12W 之谜） */
    public static function migrationCutoff(): string
    {
        $d = \Plugin\course\CourseRecordService::getSetting('migration_cutoff_date');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '';
    }

    /** 保存迁移截止日；''=清除。返回错误文案（''=成功） */
    public static function saveMigrationCutoff(string $date): string
    {
        self::bootLegacy();
        $date = trim($date);
        if ($date === '') {
            \Plugin\course\CourseRecordService::setSetting('migration_cutoff_date', '');
            return '';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
            return '迁移截止日格式应为 YYYY-MM-DD，留空表示不排除';
        }
        \Plugin\course\CourseRecordService::setSetting('migration_cutoff_date', $date);
        return '';
    }

    public static function incomeStats(string $start, string $end, int $courseId): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            $start = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            $end = date('Y-m-d');
        }
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }
        $courseAnd = $courseId > 0 ? ' AND cr.course_id = ' . $courseId : '';
        $base = 'cr.record_type = ? AND DATE(cr.created_at) BETWEEN ? AND ?' . self::tenantAnd('cr') . CampusScope::and('cr') . $courseAnd;
        // 迁移截止日（含）之前的充值从经营口径排除（2026-12-16）
        $cutoff = self::migrationCutoff();
        $cutSql = $cutoff !== '' ? ' AND DATE(cr.created_at) > ?' : '';
        $cutParams = $cutoff !== '' ? [$cutoff] : [];
        $recharges = Db::select(
            "SELECT cr.*, s.real_name AS student_name, c.name AS course_name, u.real_name AS operator_name
             FROM course_records cr
             LEFT JOIN users s ON cr.student_id = s.id
             LEFT JOIN courses c ON cr.course_id = c.id
             LEFT JOIN users u ON cr.teacher_id = u.id
             WHERE {$base}{$cutSql} ORDER BY cr.created_at DESC",
            array_merge([\Plugin\course\CourseRecordService::RECORD_TYPE_RECHARGE, $start, $end], $cutParams)
        );
        $refunds = Db::select(
            "SELECT cr.*, s.real_name AS student_name, c.name AS course_name
             FROM course_records cr
             LEFT JOIN users s ON cr.student_id = s.id
             LEFT JOIN courses c ON cr.course_id = c.id
             WHERE {$base} ORDER BY cr.created_at DESC",
            [\Plugin\course\CourseRecordService::RECORD_TYPE_REFUND, $start, $end]
        );
        $commissions = Db::select(
            'SELECT c.*, u.real_name AS referrer_name, ? AS type_name FROM commissions c'
            . ' LEFT JOIN users u ON c.referrer_id = u.id'
            . ' WHERE DATE(c.created_at) BETWEEN ? AND ?' . self::tenantAnd('c')
            . ' ORDER BY c.created_at DESC',
            ['推荐佣金', $start, $end]
        );
        $sum = static fn(array $rows): float => array_sum(array_map(
            static fn($r) => (float)($r['amount'] ?? 0), $rows
        ));
        $totalAmount = $sum($recharges);
        $totalRefund = $sum($refunds);
        $totalCommission = $sum($commissions);
        $courses = Db::select('SELECT id, name FROM courses WHERE status = 1' . self::tenantAnd() . CampusScope::and() . ' ORDER BY name');
        // 迁移充值金额（区间内、截止日及以前），供页面标注「已排除历史迁移」
        $migrationAmount = 0.0;
        if ($cutoff !== '') {
            $migrationAmount = (float)Db::scalar(
                'SELECT COALESCE(SUM(cr.amount), 0) FROM course_records cr WHERE cr.record_type = ?'
                . " AND DATE(cr.created_at) BETWEEN ? AND ? AND DATE(cr.created_at) <= ?" . self::tenantAnd('cr') . CampusScope::and('cr') . $courseAnd,
                [\Plugin\course\CourseRecordService::RECORD_TYPE_RECHARGE, $start, $end, $cutoff]
            );
        }
        return [
            'start' => $start, 'end' => $end, 'course_id' => $courseId,
            'migration_cutoff' => $cutoff, 'migration_amount' => $migrationAmount,
            'recharges' => $recharges, 'refunds' => $refunds, 'commissions' => $commissions,
            'total_amount' => $totalAmount, 'total_hours' => array_sum(array_map(
                static fn($r) => (float)($r['hours'] ?? 0), $recharges)),
            'total_refund' => $totalRefund, 'total_commission' => $totalCommission,
            'net_income' => $totalAmount - $totalCommission - $totalRefund,
            'courses' => $courses,
        ];
    }

    /**
     * 收支趋势（2026-12-16 用户需求：月度对比 + 年度对比图）。
     *
     * 口径与 incomeStats 一致：净收入 = 实收 − 佣金 − 退费；course_id 筛选作用于实收/退费
     * （佣金表无课程维度，同 incomeStats 不筛）；月度为近 12 个月（含当月，当月截至今天），
     * 年度为有记录以来全部年份。仅统计已发生区间（当月/当年未结束部分不虚计支出侧）。
     *
     * @return array{months: list<array{ym:string,recharge:float,refund:float,commission:float,net:float}>, years: list<array{y:string,recharge:float,refund:float,commission:float,net:float}>}
     */
    public static function incomeTrends(int $courseId): array
    {
        $courseAnd = $courseId > 0 ? ' AND cr.course_id = ' . $courseId : '';
        $today = date('Y-m-d');

        // 一次分组查询取全量历史（年度=真历年汇总；月/季在 PHP 侧取近窗）
        $migCut = self::migrationCutoff();
        $cutSql = $migCut !== '' ? ' AND DATE(cr.created_at) > ?' : '';
        $rec = Db::select(
            "SELECT DATE_FORMAT(cr.created_at, '%Y-%m') AS ym, DATE_FORMAT(cr.created_at, '%Y') AS y,
                    COALESCE(SUM(cr.amount), 0) AS total
             FROM course_records cr
             WHERE cr.record_type = ? AND DATE(cr.created_at) <= ?{$cutSql}"
            . self::tenantAnd('cr') . CampusScope::and('cr') . $courseAnd . '
             GROUP BY ym, y',
            array_merge([\Plugin\course\CourseRecordService::RECORD_TYPE_RECHARGE, $today],
                $migCut !== '' ? [$migCut] : [])
        );
        $ref = Db::select(
            "SELECT DATE_FORMAT(cr.created_at, '%Y-%m') AS ym, DATE_FORMAT(cr.created_at, '%Y') AS y,
                    COALESCE(SUM(cr.amount), 0) AS total
             FROM course_records cr
             WHERE cr.record_type = ? AND DATE(cr.created_at) <= ?"
            . self::tenantAnd('cr') . CampusScope::and('cr') . $courseAnd . '
             GROUP BY ym, y',
            [\Plugin\course\CourseRecordService::RECORD_TYPE_REFUND, $today]
        );
        $com = Db::select(
            "SELECT DATE_FORMAT(c.created_at, '%Y-%m') AS ym, DATE_FORMAT(c.created_at, '%Y') AS y,
                    COALESCE(SUM(c.amount), 0) AS total
             FROM commissions c
             WHERE DATE(c.created_at) <= ?" . self::tenantAnd('c') . '
             GROUP BY ym, y',
            [$today]
        );
        // 课耗金额（2026-12-16 运营总监调整）：有效消课 × 课程价目价（估算口径，非负债加权单价）
        $con = Db::select(
            "SELECT DATE_FORMAT(cr.created_at, '%Y-%m') AS ym, DATE_FORMAT(cr.created_at, '%Y') AS y,
                    COALESCE(SUM(cr.hours * c.price), 0) AS total
             FROM course_records cr
             LEFT JOIN courses c ON c.id = cr.course_id AND c.tenant_id = cr.tenant_id
             WHERE cr.record_type = ? AND cr.course_id > 0 AND DATE(cr.created_at) <= ?
               AND (cr.remark IS NULL OR (cr.remark NOT LIKE '取消赠课 #%' AND cr.remark NOT LIKE '%退费%'))"
            . self::tenantAnd('cr') . CampusScope::and('cr') . $courseAnd . '
             GROUP BY ym, y',
            [\Plugin\course\CourseRecordService::RECORD_TYPE_DEDUCT, $today]
        );
        $pick = static function (array $rows): array {
            $m = [];
            $y = [];
            foreach ($rows as $r) {
                $m[(string)$r['ym']] = (float)$r['total'];
                $y[(string)$r['y']] = (float)$r['total'];
            }
            return [$m, $y];
        };
        [$recM, $recY] = $pick($rec);
        [$refM, $refY] = $pick($ref);
        [$comM, $comY] = $pick($com);
        [$conM, $conY] = $pick($con);

        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months"));
            $recharge = $recM[$ym] ?? 0.0;
            $refund = $refM[$ym] ?? 0.0;
            $commission = $comM[$ym] ?? 0.0;
            $months[] = [
                'ym' => $ym,
                'recharge' => $recharge,
                'refund' => $refund,
                'commission' => $commission,
                'consume' => $conM[$ym] ?? 0.0,
                'net' => $recharge - $refund - $commission,
            ];
        }

        // 季度：近 8 个季度（含当前季度），按月映射聚合
        $qAgg = [];
        for ($i = 23; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months"));
            $qk = substr($ym, 0, 4) . 'Q' . (int)ceil((int)substr($ym, 5, 2) / 3);
            if (!isset($qAgg[$qk])) {
                $qAgg[$qk] = ['recharge' => 0.0, 'refund' => 0.0, 'commission' => 0.0, 'consume' => 0.0];
            }
            $qAgg[$qk]['recharge'] += $recM[$ym] ?? 0.0;
            $qAgg[$qk]['refund'] += $refM[$ym] ?? 0.0;
            $qAgg[$qk]['commission'] += $comM[$ym] ?? 0.0;
            $qAgg[$qk]['consume'] += $conM[$ym] ?? 0.0;
        }
        $qKeys = array_slice(array_keys($qAgg), -8);
        $quarters = [];
        foreach ($qKeys as $qk) {
            $recharge = $qAgg[$qk]['recharge'];
            $refund = $qAgg[$qk]['refund'];
            $commission = $qAgg[$qk]['commission'];
            $quarters[] = [
                'qk' => $qk,
                'recharge' => $recharge,
                'refund' => $refund,
                'commission' => $commission,
                'consume' => $qAgg[$qk]['consume'],
                'net' => $recharge - $refund - $commission,
            ];
        }

        // 年度：从最早记录年份到当前年（无记录时至少返回当年）
        $minY = (int)date('Y');
        foreach ([$recY, $refY, $comY, $conY] as $map) {
            foreach (array_keys($map) as $y) {
                if (ctype_digit((string)$y) && (int)$y > 2000 && (int)$y < $minY) {
                    $minY = (int)$y;
                }
            }
        }
        $years = [];
        for ($y = $minY; $y <= (int)date('Y'); $y++) {
            $k = (string)$y;
            $recharge = $recY[$k] ?? 0.0;
            $refund = $refY[$k] ?? 0.0;
            $commission = $comY[$k] ?? 0.0;
            $years[] = [
                'y' => $k,
                'recharge' => $recharge,
                'refund' => $refund,
                'commission' => $commission,
                'consume' => $conY[$k] ?? 0.0,
                'net' => $recharge - $refund - $commission,
            ];
        }
        return ['months' => $months, 'quarters' => $quarters, 'years' => $years];
    }

    // ================= 订阅消息管理 =================

    public static function subscribeData(int $days): array
    {
        self::bootLegacy();
        $days = max(1, min(90, $days));
        $tid = self::tid();
        $defs = \SubscribeService::templateDefs();
        $keys = \SubscribeService::templateKeys();
        $config = \SubscribeService::loadConfig($tid);
        $lessonRows = \SubscribeService::recentLessonRecords(30);
        $payRows = \SubscribeService::expiringStudents($days);
        $logs = \SubscribeService::recentLogs(30);
        $quotas = \SubscribeService::quotaMap($tid, array_merge(
            array_column($lessonRows, 'student_id'), array_column($payRows, 'student_id')
        ));
        return [
            'defs' => $defs, 'keys' => $keys, 'config' => $config,
            'lesson_rows' => $lessonRows, 'pay_rows' => $payRows, 'logs' => $logs,
            'quotas' => $quotas, 'days' => $days,
            'tenant_name' => (string)(TenantResolver::current()['name'] ?? ''),
        ];
    }

    public static function subscribeSaveConfig(array $post): void
    {
        self::bootLegacy();
        $defs = \SubscribeService::templateDefs();
        $keys = \SubscribeService::templateKeys();
        $postCfg = (array)($post['cfg'] ?? []);
        $cfg = [];
        foreach ($keys as $key) {
            $postFields = (array)($postCfg[$key]['fields'] ?? []);
            $fields = [];
            foreach ($defs[$key]['slots'] as $slot => $info) {
                $v = trim((string)($postFields[$slot] ?? ''));
                $fields[$slot] = $v !== '' ? $v : $info['default'];
            }
            $cfg[$key] = [
                'enabled' => !empty($postCfg[$key]['enabled']) ? 1 : 0,
                'tpl_id' => trim((string)($postCfg[$key]['tpl_id'] ?? '')),
                'fields' => $fields,
            ];
        }
        \SubscribeService::saveConfig($cfg);
    }

    /** 旧 subscribe_manage_batch_ajax：kind=lesson|pay，返回 results */
    public static function subscribeBatch(string $kind, array $ids): array
    {
        self::bootLegacy();
        $ids = array_values(array_filter(array_map('intval', $ids)));
        $ids = array_slice($ids, 0, 50);
        if (!in_array($kind, ['lesson', 'pay'], true) || !$ids) {
            return ['success' => false, 'message' => '参数无效'];
        }
        $tid = self::tid();
        if ($tid <= 0) {
            return ['success' => false, 'message' => '机构会话已失效'];
        }
        $rows = $kind === 'lesson' ? \SubscribeService::loadLessonRows($ids) : \SubscribeService::loadCourseRows($ids);
        if (!$rows) {
            return ['success' => true, 'results' => []];
        }
        $hoursText = static function ($hours): string {
            $hours = (float)$hours;
            if ($hours <= 0) {
                return '0';
            }
            return rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.');
        };
        $results = [];
        foreach ($rows as $row) {
            if ($kind === 'lesson') {
                $note = trim((string)($row['remark'] ?? ''));
                if ($note === '') {
                    $note = '本次课程已完成消课';
                }
                $slotValues = [
                    'student' => (string)($row['student_name'] ?? ''),
                    'course' => (string)($row['course_name'] ?? '') !== '' ? (string)$row['course_name'] : '课程',
                    'time' => !empty($row['created_at']) ? date('Y年m月d日 H:i', strtotime((string)$row['created_at'])) : date('Y年m月d日 H:i'),
                    'lessons' => $hoursText($row['hours'] ?? 0),
                    'remain' => $hoursText($row['remain_lessons'] ?? 0),
                    'note' => $note,
                ];
                $logTitle = '消课提醒';
                $templateKey = \SubscribeService::KEY_LESSON;
                $rowId = (int)($row['record_id'] ?? 0);
                $studentName = (string)($row['student_name'] ?? '');
            } else {
                $remain = (float)($row['total_lessons'] ?? 0) - (float)($row['used_lessons'] ?? 0);
                if ($remain < 0) {
                    $remain = 0;
                }
                $expired = !empty($row['valid_until']) && (string)$row['valid_until'] < date('Y-m-d');
                $slotValues = [
                    'student' => (string)($row['real_name'] ?? ''),
                    'expire' => !empty($row['valid_until']) ? date('Y年m月d日', strtotime((string)$row['valid_until'])) : '',
                    'lessons' => $hoursText($remain),
                    'note' => $expired ? '课时包已到期，请及时续费' : '课时包即将到期，请及时续费',
                ];
                $logTitle = '缴费到期提醒';
                $templateKey = \SubscribeService::KEY_PAY;
                $rowId = (int)($row['id'] ?? 0);
                $studentName = (string)($row['real_name'] ?? '');
            }
            $res = \SubscribeService::sendToStudent($tid, [
                'id' => (int)($row['student_id'] ?? 0), 'real_name' => $studentName,
                'mp_openid' => (string)($row['mp_openid'] ?? ''),
            ], $templateKey, $slotValues, $logTitle);
            $results[] = [
                'id' => $rowId, 'student' => $studentName,
                'ok' => !empty($res['ok']), 'message' => (string)($res['message'] ?? ''),
            ];
        }
        return ['success' => true, 'results' => $results];
    }

    // ================= 校区管理 =================

    public static function campusData(): array
    {
        self::bootLegacy();
        $tid = self::tid();
        return [
            'campuses' => \CampusService::getCampuses($tid, false),
            'head_id' => \CampusService::ensureDefaultCampus($tid),
            'limits' => \CampusService::getBranchLimits($tid),
            'can_add' => \CampusService::canCreateBranch($tid),
            'admins' => Db::select(
                'SELECT id, campus_id, real_name, phone FROM users WHERE role = ? AND status = 1'
                . self::tenantAnd() . ' ORDER BY id',
                [self::ROLE_ADMIN]
            ),
        ];
    }

    public static function campus(int $id): ?array
    {
        self::bootLegacy();
        return \CampusService::getCampusById($id, self::tid());
    }

    public static function campusAdmins(int $id): array
    {
        self::bootLegacy();
        try {
            return Db::select(
                'SELECT id, username, real_name, phone, status FROM users WHERE role = ? AND campus_id = ?'
                . self::tenantAnd() . ' ORDER BY status DESC, id ASC',
                [self::ROLE_ADMIN, $id]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** 旧 campus_edit 主保存：返回错误文案（''=成功） */
    public static function campusSave(array $post, int $id): string
    {
        self::bootLegacy();
        $name = trim((string)($post['name'] ?? ''));
        $code = trim((string)($post['code'] ?? ''));
        $max = max(0, (int)($post['class_time_max_students'] ?? 50));
        if ($name === '') {
            return '请填写校区名称';
        }
        if ($code === '') {
            $code = \CampusService::generateCampusCode($name, self::tid());
        } else {
            $code = trim(preg_replace('/[^a-z0-9-]/i', '-', strtolower($code)), '-');
        }
        $dup = Db::first(
            'SELECT id FROM tenant_campuses WHERE tenant_id = ? AND code = ? AND id != ? LIMIT 1',
            [self::tid(), $code, $id]
        );
        if ($dup) {
            return '校区标识已存在，请换一个';
        }
        if ($id <= 0 && !\CampusService::canCreateBranch()) {
            $info = \CampusService::getBranchLimits();
            return empty($info['allow_branches'])
                ? '当前套餐不允许开设分校，请联系平台升级套餐'
                : '分校数量已达上限（' . (int)$info['max_branches'] . ' 个），无法继续创建';
        }
        $payload = [
            'name' => $name, 'code' => $code,
            'address' => trim((string)($post['address'] ?? '')),
            'phone' => trim((string)($post['phone'] ?? '')),
            'status' => !empty($post['status']) ? 1 : 0,
            'sort_order' => (int)($post['sort_order'] ?? 0),
            'class_time_max_students' => $max,
        ];
        if ($id > 0) {
            $campus = self::campus($id);
            // 2026-12-14 PM 裁定白R2-4：归属校验（campus() 已按 tid 过滤，null=不存在或跨租户）+ UPDATE 补 tenant_id 条件（对齐旧 campus_edit 更新前校验口径）
            if ($campus === null) {
                return '校区不存在或无权操作';
            }
            if ((int)($campus['is_head'] ?? 0) === 1) {
                unset($payload['code']);
            }
            Db::update('tenant_campuses', $payload, 'id = ? AND tenant_id = ?', [$id, self::tid()]);
            if (function_exists('syncClassTimesMaxStudentsFromCampus')) {
                \syncClassTimesMaxStudentsFromCampus($max);
            }
        } else {
            $payload['tenant_id'] = self::tid();
            $payload['is_head'] = 0;
            Db::insert('tenant_campuses', $payload);
        }
        return '';
    }

    public static function campusCreateAdmin(array $post, int $campusId, int $operatorId): string
    {
        self::bootLegacy();
        // 2026-12-14 PM 裁定 F7（白R2-5）：仅总校/机构管理员（未绑定校区）可增删校区管理员（对齐旧 campus_edit.php:26/68 canManageCampusAdmins）
        if (!\CampusService::adminMayViewAllCampuses($operatorId)) {
            return '仅机构管理员可增删校区管理员';
        }
        $username = trim((string)($post['admin_username'] ?? ''));
        $real = trim((string)($post['admin_real_name'] ?? ''));
        $phone = trim((string)($post['admin_phone'] ?? ''));
        $pass = (string)($post['admin_password'] ?? '');
        if ($username === '') {
            return '请填写管理员登录账号';
        }
        if ($real === '') {
            return '请填写管理员姓名';
        }
        if (mb_strlen($pass) < 6) {
            return '初始密码至少 6 位';
        }
        if ($phone !== '' && !preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return '请输入正确的手机号';
        }
        if (Db::first('SELECT id FROM users WHERE username = ? AND tenant_id = ? LIMIT 1', [$username, self::tid()])) {
            return '该登录账号已被使用，请换一个';
        }
        // F8（白R2-8）：补 tenant_id + created_at（旧版由 db()->insert 自动注入，新版 Db::insert 不补，此前产生孤儿账号）
        Db::insert('users', [
            'username' => $username, 'password' => password_hash($pass, PASSWORD_DEFAULT),
            'real_name' => $real, 'phone' => $phone !== '' ? $phone : null,
            'role' => self::ROLE_ADMIN, 'status' => 1, 'campus_id' => $campusId,
            'tenant_id' => self::tid(), 'created_at' => date('Y-m-d H:i:s'),
        ]);
        return '';
    }

    public static function campusToggleAdmin(int $adminUserId, int $campusId, int $currentUserId): string
    {
        self::bootLegacy();
        // F7（白R2-5）：同 create_admin 门控（对齐旧 campus_edit.php:68）
        if (!\CampusService::adminMayViewAllCampuses($currentUserId)) {
            return '仅机构管理员可停用/启用校区管理员';
        }
        $target = Db::first(
            'SELECT id, status FROM users WHERE id = ? AND role = ? AND campus_id = ? AND tenant_id = ? LIMIT 1',
            [$adminUserId, self::ROLE_ADMIN, $campusId, self::tid()]
        );
        if (!$target || (int)$target['id'] === $currentUserId) {
            return '校区管理员不存在或不能停用当前登录账号';
        }
        $to = (int)$target['status'] === 1 ? 0 : 1;
        Db::update('users', ['status' => $to], 'id = ?', [(int)$target['id']]);
        return $to === 0 ? '已停用该校区管理员' : '已启用该校区管理员';
    }

    /**
     * 当前管理员可切换的校区列表（阶段1 / 2026-12-17）。
     * 总校管理员（绑定总校或未绑定）→ 全部校区；分校管理员 → 仅本校。
     * 不依赖旧站全局函数，供顶部切换器渲染与 switch 动作鉴权共用。
     * @return array<int,array{id:int,name:string,is_head:int}>
     */
    public static function switchableCampuses(): array
    {
        $uid = (int)(\App\Auth\Session::get('user_id', 0));
        $user = Db::first(
            'SELECT role, campus_id FROM users WHERE id = ? AND tenant_id = ? LIMIT 1',
            [$uid, self::tid()]
        );
        $bound = (int)($user['campus_id'] ?? 0);
        $mayAll = self::adminMayViewAll($uid, $bound);
        if ($mayAll) {
            $rows = Db::select(
                'SELECT id, name, is_head FROM tenant_campuses WHERE tenant_id = ? AND status = 1 ORDER BY is_head DESC, id ASC',
                [self::tid()]
            );
        } else {
            $rows = Db::select(
                'SELECT id, name, is_head FROM tenant_campuses WHERE tenant_id = ? AND status = 1 AND id = ? LIMIT 1',
                [self::tid(), $bound]
            );
        }
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int)$r['id'],
                'name' => (string)$r['name'],
                'is_head' => (int)($r['is_head'] ?? 0),
            ];
        }
        return $out;
    }

    /** 是否可看全部校区：未绑定(0)=是；绑定总校(is_head=1)=是；绑定分校=否 */
    public static function adminMayViewAll(int $uid, int $bound = -1): bool
    {
        if ($uid <= 0) {
            return false;
        }
        if ($bound < 0) {
            $row = Db::first('SELECT campus_id FROM users WHERE id = ? AND tenant_id = ? LIMIT 1', [$uid, self::tid()]);
            $bound = (int)($row['campus_id'] ?? 0);
        }
        if ($bound <= 0) {
            return true; // 历史未绑定管理员 → 视同总校长
        }
        $campus = Db::first(
            'SELECT is_head FROM tenant_campuses WHERE id = ? AND tenant_id = ? AND status = 1 LIMIT 1',
            [$bound, self::tid()]
        );
        return $campus !== null && (int)($campus['is_head'] ?? 0) === 1;
    }

    public static function campusSwitch(int $campusId): bool
    {
        // 阶段1 服务端鉴权（2026-12-17）：目标校区须在可切换列表内。
        // 总校长可切 0（全部）或列表内任意校区；分校校长只能切绑定的本校。
        $list = self::switchableCampuses();
        $allowed = [];
        foreach ($list as $c) {
            $allowed[] = (int)$c['id'];
        }
        if (self::adminMayViewAll((int)(\App\Auth\Session::get('user_id', 0)))) {
            $allowed[] = 0; // 全部校区仅总校长可切
        }
        if (!in_array($campusId, $allowed, true)) {
            return false;
        }
        self::bootLegacy();
        return \CampusService::switchCampus($campusId);
    }

    public static function campusLabel(): string
    {
        self::bootLegacy();
        return \CampusService::getCurrentCampusLabel();
    }

    // ================= 统一上传端点（F2 后半） =================

    /** KindEditor：POST imgFile → {error:0,url} / {error:1,message} */
    public static function kindeditorUpload(array $file): array
    {
        self::bootLegacy();
        if (empty($file) || !is_array($file)) {
            return ['error' => 1, 'message' => '请选择图片'];
        }
        $result = \uploadFile($file, 'editor');
        if (empty($result['success'])) {
            return ['error' => 1, 'message' => (string)($result['message'] ?? '上传失败')];
        }
        return ['error' => 0, 'url' => (string)$result['path']];
    }

    /** 通用文件上传：POST files 单/多 → {success,files,errors?} */
    public static function uploadFiles(array $files): array
    {
        self::bootLegacy();
        if (empty($files['files'])) {
            return ['success' => false, 'message' => '没有收到上传文件，请重试'];
        }
        $f = $files['files'];
        if (!is_array($f['name'])) {
            if ((int)($f['error'] ?? -1) !== UPLOAD_ERR_OK) {
                return ['success' => false, 'message' => function_exists('translateUploadError')
                    ? \translateUploadError((int)$f['error']) : '上传失败'];
            }
            $result = \uploadFile($f, 'homework');
            if (empty($result['success'])) {
                return ['success' => false, 'message' => (string)($result['message'] ?? '上传失败')];
            }
            return ['success' => true, 'files' => [['name' => $f['name'], 'path' => $result['path']]]];
        }
        $uploaded = [];
        $errors = [];
        $count = count($f['name']);
        for ($i = 0; $i < $count; $i++) {
            if ((int)($f['error'][$i] ?? -1) !== UPLOAD_ERR_OK) {
                $errors[] = function_exists('translateUploadError')
                    ? \translateUploadError((int)$f['error'][$i]) : '上传失败';
                continue;
            }
            $result = \uploadFile([
                'name' => $f['name'][$i], 'type' => $f['type'][$i],
                'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i],
            ], 'homework');
            if (!empty($result['success'])) {
                $uploaded[] = ['name' => $f['name'][$i], 'path' => $result['path']];
            } else {
                $errors[] = (string)($result['message'] ?? '上传失败');
            }
        }
        if ($uploaded) {
            return ['success' => true, 'files' => $uploaded, 'errors' => $errors];
        }
        return ['success' => false, 'message' => implode('；', $errors) ?: '上传失败'];
    }

    /** 七牛直传票据：未配置/配置不全 → {success:true,direct:false} */
    public static function uploadTicket(string $subdir, string $ext, string $filename = ''): array
    {
        self::bootLegacy();
        $allowedSubdirs = ['checkin', 'homework', 'videos', 'news', 'editor'];
        $allowedExts = [
            'jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif',
            'mp4', 'webm', 'ogg', 'mov', 'avi', 'wmv', '3gp', 'm4v',
            'mp3', 'wav', 'm4a', 'aac',
        ];
        if (!in_array($subdir, $allowedSubdirs, true)) {
            return ['success' => false, 'message' => '不支持的上传目录'];
        }
        $ext = strtolower(trim($ext));
        if ($ext === '' && $filename !== '') {
            $dot = strrpos($filename, '.');
            if ($dot !== false) {
                $ext = strtolower(substr($filename, $dot + 1));
            }
        }
        if (!in_array($ext, $allowedExts, true)) {
            return ['success' => false, 'message' => '不支持的文件格式'];
        }
        $settings = \getUploadSettings();
        if ((string)($settings['storage_type'] ?? '') !== (string)(defined('STORAGE_TYPE_QINIU') ? STORAGE_TYPE_QINIU : 'qiniu')) {
            return ['success' => true, 'direct' => false];
        }
        $ak = trim((string)($settings['qiniu_access_key'] ?? ''));
        $sk = function_exists('decryptString') ? (string)\decryptString($settings['qiniu_secret_key'] ?? '') : '';
        $bucket = trim((string)($settings['qiniu_bucket'] ?? ''));
        $domain = rtrim(trim((string)($settings['qiniu_domain'] ?? '')), '/');
        $region = trim((string)($settings['qiniu_region'] ?? 'z0')) ?: 'z0';
        if ($ak === '' || $sk === '' || $bucket === '' || $domain === '') {
            return ['success' => true, 'direct' => false];
        }
        if (!preg_match('#^https?://#i', $domain)) {
            $domain = 'https://' . $domain;
        }
        $key = \buildDirectUploadKey($subdir, $ext);
        $media = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'wmv', '3gp', 'm4v', 'mp3', 'wav', 'm4a', 'aac'];
        $token = \buildQiniuUploadToken($ak, $sk, $bucket, $key, 600, [
            'insertOnly' => 1,
            'fsizeLimit' => in_array($ext, $media, true) ? (int)MAX_VIDEO_SIZE : (int)MAX_FILE_SIZE,
        ]);
        return [
            'success' => true, 'direct' => true, 'token' => $token, 'key' => $key,
            'host' => \qiniuUploadHost($region), 'url' => $domain . '/' . $key,
        ];
    }
}
