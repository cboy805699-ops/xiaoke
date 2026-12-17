<?php

declare(strict_types=1);

namespace Plugin\portal;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 内容运营域管理服务（P11e）：
 * 海报背景 / 海报设计（campus_poster）/ 班级通知 / 单页内容 / 公开视频。
 *
 * 复用约定（同 P10c/P11c 先例）：旧站全局函数以 function_exists 防御式调用
 * （uploadFile / canonicalizeUploadStoredPathForDb / isValidUploadPath /
 *  normalizePosterDesign 等由旧 functions.php → poster_design.php 提供）。
 * 写操作租户口径按 F5 决策保持与旧站等价（insert 带 tenant_id，update/delete 不带）。
 */
final class ContentAdminService
{
    public const ROLE_ADMIN = 3;

    public const PAGE_KEYS = ['about', 'pricing', 'contact'];

    public static function tenantAnd(string $alias = ''): string
    {
        $col = $alias !== '' ? $alias . '.tenant_id' : 'tenant_id';

        return ' AND ' . $col . ' = ' . TenantResolver::id();
    }

    public static function tid(): int
    {
        return TenantResolver::id();
    }

    public static function flashSet(string $type, string $message): void
    {
        if (class_exists(\Plugin\course\CourseStudentService::class)
            && method_exists(\Plugin\course\CourseStudentService::class, 'flashSet')) {
            \Plugin\course\CourseStudentService::flashSet($type, $message);

            return;
        }
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    public static function flashGet(): ?array
    {
        if (class_exists(\Plugin\course\CourseStudentService::class)
            && method_exists(\Plugin\course\CourseStudentService::class, 'flashGet')) {
            return \Plugin\course\CourseStudentService::flashGet();
        }
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return is_array($flash) ? $flash : null;
    }

    /* ================= 海报背景（referral_poster_backgrounds） ================= */

    /** 等价旧 getReferralPosterBackgrounds：seed + 列表 + image_url 解析 */
    public static function posterBackgrounds(bool $activeOnly = true): array
    {
        self::seedPosterBackgrounds();
        $sql = 'SELECT * FROM referral_poster_backgrounds WHERE ' . ($activeOnly ? 'status = 1' : '1=1')
            . self::tenantAnd() . ' ORDER BY sort_order ASC, id DESC';
        $rows = Db::select($sql);
        foreach ($rows as &$row) {
            $row['image_url'] = self::posterBackgroundPublicUrl(
                (string)($row['image_path'] ?? ''),
                (string)($row['title'] ?? '')
            );
        }
        unset($row);

        return $rows;
    }

    /** 等价旧 seedCalligraphyPosterBackgroundsForCurrentTenant（失败静默） */
    public static function seedPosterBackgrounds(): void
    {
        if (function_exists('seedCalligraphyPosterBackgroundsForCurrentTenant')) {
            try {
                \seedCalligraphyPosterBackgroundsForCurrentTenant();
            } catch (\Throwable $e) {
                // 预设种子缺失不阻断页面
            }
        }
    }

    /** 等价旧 resolvePosterBackgroundPublicUrl（防御式；失败回退原路径） */
    public static function posterBackgroundPublicUrl(string $storedPath, string $title = ''): string
    {
        $storedPath = trim($storedPath);
        if ($storedPath === '') {
            return '';
        }
        $storedPath = preg_replace('#^/+(https?://)#i', '$1', $storedPath) ?: $storedPath;
        if (function_exists('resolvePosterBackgroundPublicUrl')) {
            try {
                $url = (string)\resolvePosterBackgroundPublicUrl($storedPath, $title);
                if ($url !== '') {
                    return $url;
                }
            } catch (\Throwable $e) {
                // 落到回退
            }
        }

        return $storedPath;
    }

    public static function posterBackgroundToggle(int $id, int $status): void
    {
        if ($id > 0) {
            Db::update('referral_poster_backgrounds', ['status' => $status], 'id = ?', [$id]);
        }
    }

    /** 等价旧 delete：先按 isValidUploadPath 校验并 unlink 图片再删行（旧写条件无租户，F5） */
    public static function posterBackgroundDelete(int $id): void
    {
        if ($id <= 0) {
            return;
        }
        $item = Db::first(
            'SELECT image_path FROM referral_poster_backgrounds WHERE id = ?' . self::tenantAnd(),
            [$id]
        );
        if ($item && !empty($item['image_path']) && self::isValidUploadPath((string)$item['image_path'])) {
            self::unlinkStored((string)$item['image_path']);
        }
        Db::execute('DELETE FROM referral_poster_backgrounds WHERE id = ?', [$id]);
        self::flashSet('success', '删除成功');
    }

    /**
     * 等价旧 poster_bg_edit POST：校验链与文案逐字；返回错误消息（''=成功已 flash+由控制器 redirect）。
     * @param array $post  title/sort_order/status
     * @param array $image $_FILES['image']（可为空数组）
     */
    public static function posterBackgroundSave(array $post, array $image, int $bgId): string
    {
        $background = null;
        if ($bgId > 0) {
            $background = Db::first(
                'SELECT * FROM referral_poster_backgrounds WHERE id = ?' . self::tenantAnd(),
                [$bgId]
            );
        }

        $title = trim((string)($post['title'] ?? ''));
        $sortOrder = (int)($post['sort_order'] ?? 0);
        $status = (int)($post['status'] ?? 1);

        if ($title === '') {
            return '请输入背景名称';
        }

        $imagePath = ($background && !empty($background['image_path'])) ? (string)$background['image_path'] : null;

        if (!empty($image['name'])) {
            $result = self::upload($image, 'poster_bg');
            if ($result['success']) {
                $imagePath = self::canonicalizeUploadStoredPathForDb((string)$result['path']);
            } else {
                return (string)$result['message'];
            }
        }

        if (empty($imagePath)) {
            return '请上传背景图片';
        }

        $data = [
            'title' => $title,
            'image_path' => $imagePath,
            'sort_order' => $sortOrder,
            'status' => $status,
        ];

        if ($bgId > 0) {
            Db::update('referral_poster_backgrounds', $data, 'id = ?', [$bgId]);
            self::flashSet('success', '更新成功');
        } else {
            Db::insert('referral_poster_backgrounds', $data + ['tenant_id' => self::tid()]);
            self::flashSet('success', '添加成功');
        }

        return '';
    }

    public static function posterBackgroundFind(int $bgId): ?array
    {
        if ($bgId <= 0) {
            return null;
        }

        return Db::first(
            'SELECT * FROM referral_poster_backgrounds WHERE id = ?' . self::tenantAnd(),
            [$bgId]
        ) ?: null;
    }

    /* ================= 海报设计（campus_poster → system_settings.poster_design） ================= */

    /** 等价旧 loadPosterDesign（tenant 维度经 system_settings 租户隔离） */
    public static function posterDesignLoad(string $fallbackName = ''): array
    {
        if (function_exists('loadPosterDesign')) {
            try {
                $design = \loadPosterDesign(null, $fallbackName);
                if (is_array($design)) {
                    return $design;
                }
            } catch (\Throwable $e) {
                // 落到本地默认
            }
        }

        return self::posterDesignNormalize([], $fallbackName);
    }

    public static function posterDesignSave(array $design): void
    {
        $normalized = self::posterDesignNormalize($design);
        self::setSetting('poster_design', json_encode($normalized, JSON_UNESCAPED_UNICODE));
    }

    public static function posterDesignNormalize(array $design, string $fallbackName = ''): array
    {
        if (function_exists('normalizePosterDesign')) {
            return \normalizePosterDesign($design, $fallbackName);
        }
        // 极端兜底：直接回传（理论上旧 functions.php 必然加载）
        return $design;
    }

    /** @return array<string,array<string,mixed>> 版式预设定义（供视图渲染预设卡与 JS 布局） */
    public static function posterPresets(): array
    {
        if (function_exists('getPosterPresetDefinitions')) {
            return (array)\getPosterPresetDefinitions();
        }

        return [];
    }

    /** @return array<string,array> 版式默认布局（注入前端 POSTER_PRESET_LAYOUTS） */
    public static function posterPresetLayouts(): array
    {
        if (!function_exists('getPosterDefaultLayoutItems')) {
            return [];
        }
        $layouts = [];
        foreach (array_keys(self::posterPresets()) as $pid) {
            $layouts[$pid] = \getPosterDefaultLayoutItems((string)$pid);
        }

        return $layouts;
    }

    /** 等价旧 campus_poster POST 的 background 匹配：stored/public/normalize 三态匹配取 public URL */
    public static function posterBackgroundMatchUrl(string $bg, array $backgrounds): string
    {
        if ($bg === '') {
            return '';
        }
        foreach ($backgrounds as $row) {
            $path = self::canonicalizeUploadStoredPathForDb((string)($row['image_path'] ?? ''));
            $public = (string)($row['image_url'] ?? self::posterBackgroundPublicUrl($path, (string)($row['title'] ?? '')));
            $public = preg_replace('#^/+(https?://)#i', '$1', $public) ?: $public;
            if ($bg === $path || $bg === $public) {
                return $public;
            }
        }

        return '';
    }

    public static function setSetting(string $key, string $value): void
    {
        if (class_exists(\Plugin\course\CourseRecordService::class)) {
            \Plugin\course\CourseRecordService::setSetting($key, $value);

            return;
        }
        $tenantId = self::tid();
        $exists = Db::scalar(
            'SELECT COUNT(*) FROM system_settings WHERE tenant_id = ? AND setting_key = ?',
            [$tenantId, $key]
        );
        if ($exists) {
            Db::update('system_settings', ['setting_value' => $value], 'tenant_id = ? AND setting_key = ?', [$tenantId, $key]);
        } else {
            Db::insert('system_settings', ['tenant_id' => $tenantId, 'setting_key' => $key, 'setting_value' => $value]);
        }
    }

    public static function getSetting(string $key, string $default = ''): string
    {
        if (class_exists(\Plugin\course\CourseRecordService::class)) {
            return \Plugin\course\CourseRecordService::getSetting($key, $default);
        }
        $v = Db::scalar(
            'SELECT setting_value FROM system_settings WHERE tenant_id = ? AND setting_key = ?',
            [self::tid(), $key]
        );

        return $v === null ? $default : (string)$v;
    }

    /* ================= 班级通知（class_notices / notice_reads） ================= */

    /** 等价旧 notice_list 列表：read_count + total_students（学生数统计带租户，catch 回退）；分校只看本校通知 */
    public static function noticeList(): array
    {
        $ts = self::tenantAnd();
        $tn = self::tenantAnd('n');
        $cn = \Plugin\system\CampusScope::and('n');
        try {
            return Db::select(
                "SELECT n.*,
                        (SELECT COUNT(*) FROM notice_reads WHERE notice_id = n.id{$ts}) AS read_count,
                        (SELECT COUNT(*) FROM users WHERE role = 1 AND status = 1{$ts}) AS total_students
                 FROM class_notices n
                 WHERE 1=1{$tn}{$cn}
                 ORDER BY n.is_top DESC, n.created_at DESC"
            );
        } catch (\Throwable $e) {
            return Db::select(
                "SELECT n.*, 0 AS read_count,
                        (SELECT COUNT(*) FROM users WHERE role = 1 AND status = 1{$ts}) AS total_students
                 FROM class_notices n
                 WHERE 1=1{$tn}{$cn}
                 ORDER BY n.is_top DESC, n.created_at DESC"
            );
        }
    }

    public static function noticeSave(array $post): string
    {
        $noticeId = (int)($post['notice_id'] ?? 0);
        $title = trim((string)($post['title'] ?? ''));
        $content = trim((string)($post['content'] ?? ''));
        $status = isset($post['status']) ? 1 : 0;
        $isTop = isset($post['is_top']) ? 1 : 0;

        if ($title === '' || $content === '') {
            return '请填写通知标题和内容';
        }

        if ($noticeId > 0) {
            \Plugin\system\CampusScope::guard('class_notices', $noticeId);
            Db::update('class_notices', [
                'title' => $title,
                'content' => $content,
                'status' => $status,
                'is_top' => $isTop,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$noticeId]);
            self::flashSet('success', '通知已更新');
        } else {
            Db::insert('class_notices', [
                'title' => $title,
                'content' => $content,
                'status' => $status,
                'is_top' => $isTop,
                'created_at' => date('Y-m-d H:i:s'),
                'tenant_id' => self::tid(),
                'campus_id' => \Plugin\system\CampusScope::writeCampus(),
            ]);
            self::flashSet('success', '通知已发布');
        }

        return '';
    }

    public static function noticeDelete(int $noticeId): void
    {
        if ($noticeId <= 0) {
            return;
        }
        \Plugin\system\CampusScope::guard('class_notices', $noticeId);
        Db::execute('DELETE FROM class_notices WHERE id = ?', [$noticeId]);
        Db::execute('DELETE FROM notice_reads WHERE notice_id = ?', [$noticeId]);
        self::flashSet('success', '通知已删除');
    }

    public static function noticeToggleTop(int $noticeId, int $isTop): void
    {
        if ($noticeId <= 0) {
            return;
        }
        \Plugin\system\CampusScope::guard('class_notices', $noticeId);
        Db::update('class_notices', ['is_top' => $isTop], 'id = ?', [$noticeId]);
        self::flashSet('success', $isTop ? '已置顶' : '已取消置顶');
    }

    public static function noticeToggleStatus(int $noticeId, int $status): void
    {
        if ($noticeId <= 0) {
            return;
        }
        \Plugin\system\CampusScope::guard('class_notices', $noticeId);
        Db::update('class_notices', ['status' => $status], 'id = ?', [$noticeId]);
        self::flashSet('success', $status ? '通知已启用' : '通知已禁用');
    }

    /* ================= 单页内容（page_contents） ================= */

    /** @return array<int,array> FIELD(page_key,'about','pricing','contact') 排序（等价旧列表） */
    public static function pageContents(): array
    {
        return Db::select(
            "SELECT * FROM page_contents WHERE 1=1" . self::tenantAnd()
            . " ORDER BY FIELD(page_key, 'about', 'pricing', 'contact')"
        );
    }

    public static function pageContentGet(string $key): ?array
    {
        if (!in_array($key, self::PAGE_KEYS, true)) {
            return null;
        }
        if (class_exists(\PageContentHelper::class)) {
            try {
                \PageContentHelper::ensureTableAndDefaults();

                return \PageContentHelper::getPage($key) ?: null;
            } catch (\Throwable $e) {
                // 落到本地查询
            }
        }
        $row = Db::first('SELECT * FROM page_contents WHERE page_key = ?' . self::tenantAnd(), [$key]);

        return $row ?: null;
    }

    /** @return array<string,string> key => 标题（默认三页标题，等价 PageContentHelper::defaultTitles） */
    public static function pageDefaultTitles(): array
    {
        if (class_exists(\PageContentHelper::class)) {
            try {
                return (array)\PageContentHelper::defaultTitles();
            } catch (\Throwable $e) {
            }
        }

        return ['about' => '关于我们', 'pricing' => '收费标准', 'contact' => '联系我们'];
    }

    /** 等价旧 POST：白名单/标题/富内容校验；旧更新条件无租户（F5）。返回错误消息。 */
    public static function pageContentSave(array $post): string
    {
        $pageKey = trim((string)($post['page_key'] ?? ''));
        $title = trim((string)($post['title'] ?? ''));
        $content = (string)($post['content'] ?? '');

        if ($pageKey === '' || !in_array($pageKey, self::PAGE_KEYS, true)) {
            return '无效的页面标识';
        }
        if ($title === '') {
            return '请输入页面标题';
        }
        if (self::isRichContentEmpty($content)) {
            return '请输入页面内容';
        }

        Db::update('page_contents', [
            'title' => $title,
            'content' => $content,
        ], 'page_key = ?', [$pageKey]);

        self::flashSet('success', '更新成功');

        return '';
    }

    /** 等价旧 isRichContentEmpty */
    public static function isRichContentEmpty(?string $html): bool
    {
        if (function_exists('isRichContentEmpty')) {
            return (bool)\isRichContentEmpty($html);
        }
        if ($html === null || $html === '') {
            return true;
        }
        $text = html_entity_decode($html, ENT_QUOTES, 'UTF-8');
        $text = strip_tags($text);
        $text = str_replace(["\xc2\xa0", '&nbsp;', '&#160;'], '', $text);
        $text = (string)preg_replace('/\s+/u', '', $text);

        return $text === '';
    }

    /* ================= 公开视频（public_videos） ================= */

    public static function videoCount(): int
    {
        return (int)Db::scalar('SELECT COUNT(*) FROM public_videos WHERE 1=1' . self::tenantAnd());
    }

    public static function videoPage(int $page, int $perPage = 15): array
    {
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        return Db::select(
            'SELECT * FROM public_videos WHERE 1=1' . self::tenantAnd()
            . " ORDER BY sort_order ASC, id DESC LIMIT {$offset}, {$perPage}"
        );
    }

    public static function videoFind(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return Db::first('SELECT * FROM public_videos WHERE id = ?' . self::tenantAnd(), [$id]) ?: null;
    }

    /** 等价旧 delete：清 video_path 与 cover_image 文件再删行（旧写条件无租户，F5） */
    public static function videoDelete(int $id): void
    {
        $video = self::videoFind($id);
        if ($video) {
            foreach (['video_path', 'cover_image'] as $field) {
                if (!empty($video[$field]) && self::isValidUploadPath((string)$video[$field])) {
                    self::unlinkStored((string)$video[$field]);
                }
            }
        }
        Db::execute('DELETE FROM public_videos WHERE id = ?', [$id]);
        self::flashSet('success', '删除成功');
    }

    public static function videoToggle(int $id): void
    {
        $video = self::videoFind($id);
        if ($video) {
            Db::update('public_videos', ['status' => (int)$video['status'] ? 0 : 1], 'id = ?', [$id]);
        }
    }

    /**
     * 等价旧 public_video_edit POST 校验链（文案逐字）；返回 ['error' => string, 'video' => ?array]。
     * video 是已查出的旧行（编辑时），供保留原路径。
     */
    public static function videoSave(array $post, int $videoId): array
    {
        $video = self::videoFind($videoId);
        $title = trim((string)($post['title'] ?? ''));
        if ($title === '') {
            return ['error' => '请输入标题', 'video' => $video];
        }

        $coverImage = $video['cover_image'] ?? null;
        $videoPath = $video['video_path'] ?? null;

        $uploadedVideo = trim((string)($post['uploaded_video_path'] ?? ''));
        $uploadedCover = trim((string)($post['uploaded_cover_path'] ?? ''));

        if ($uploadedVideo !== '' && (self::isValidUploadPath($uploadedVideo) || self::isValidExternalUrl($uploadedVideo))) {
            $videoPath = $uploadedVideo;
        }
        if ($uploadedCover !== '' && (self::isValidUploadPath($uploadedCover) || self::isValidExternalUrl($uploadedCover))) {
            $coverImage = $uploadedCover;
        }

        if (empty($videoPath)) {
            $manualVideoPath = trim((string)($post['video_path'] ?? ''));
            if (self::isValidUploadPath($manualVideoPath) || self::isValidExternalUrl($manualVideoPath)) {
                $videoPath = $manualVideoPath;
            }
        }

        if (empty($videoPath)) {
            return ['error' => '请上传视频或输入合法的视频链接', 'video' => $video];
        }
        if (!empty($coverImage) && !self::isValidUploadPath((string)$coverImage) && !self::isValidExternalUrl((string)$coverImage)) {
            return ['error' => '封面图片路径不合法', 'video' => $video];
        }

        $data = [
            'title' => $title,
            'description' => trim((string)($post['description'] ?? '')),
            'cover_image' => $coverImage,
            'video_path' => $videoPath,
            'duration' => (int)($post['duration'] ?? 0),
            'sort_order' => (int)($post['sort_order'] ?? 0),
            'status' => (int)($post['status'] ?? 1),
        ];

        if ($videoId > 0) {
            Db::update('public_videos', $data, 'id = ?', [$videoId]);
            self::flashSet('success', '更新成功');
        } else {
            Db::insert('public_videos', $data + ['tenant_id' => self::tid()]);
            self::flashSet('success', '添加成功');
        }

        return ['error' => '', 'video' => $video];
    }

    /**
     * 等价旧 public_video_edit?ajax_upload=1：multipart 字段 file → {success,path|message}。
     * 返回 JSON 数组（控制器统一 Response::json 输出）。
     */
    public static function videoAjaxUpload(?array $file): array
    {
        header('Content-Type: application/json');

        if (empty($file)) {
            return ['success' => false, 'message' => '没有收到文件，可能是文件太大或网络问题'];
        }

        $code = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($code > 0) {
            $errors = [
                1 => '文件大小超过服务器限制(upload_max_filesize)',
                2 => '文件大小超过表单限制',
                3 => '文件只有部分被上传',
                4 => '没有文件被上传',
                6 => '找不到临时文件夹',
                7 => '文件写入失败',
                8 => 'PHP扩展停止了文件上传',
            ];

            return ['success' => false, 'message' => $errors[$code] ?? ('上传错误代码: ' . $code)];
        }

        $result = self::upload($file, 'videos');
        if ($result['success']) {
            return ['success' => true, 'path' => $result['path']];
        }

        return ['success' => false, 'message' => (string)($result['message'] ?? '上传失败')];
    }

    /* ================= 公共小工具 ================= */

    /** 等价旧 uploadFile（防御式） */
    public static function upload(array $file, string $slot): array
    {
        if (function_exists('uploadFile')) {
            return (array)\uploadFile($file, $slot);
        }

        return ['success' => false, 'message' => '上传组件不可用'];
    }

    public static function isValidUploadPath(string $path): bool
    {
        if (function_exists('isValidUploadPath')) {
            return (bool)\isValidUploadPath($path);
        }
        // 回退分支对齐旧 isValidUploadPath 语义：非空、无路径遍历、无反斜杠、必须 uploads/ 开头
        $path = trim($path);

        return $path !== ''
            && !str_contains($path, '..')
            && !str_contains($path, '\\')
            && str_starts_with($path, 'uploads/');
    }

    public static function isValidExternalUrl(string $url): bool
    {
        if (function_exists('isValidExternalUrl')) {
            return (bool)\isValidExternalUrl($url);
        }

        return preg_match('/^https?:\/\//i', trim($url)) === 1;
    }

    public static function canonicalizeUploadStoredPathForDb(string $path): string
    {
        if (function_exists('canonicalizeUploadStoredPathForDb')) {
            return (string)\canonicalizeUploadStoredPathForDb($path);
        }
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        return ltrim(str_replace('\\', '/', $path), '/');
    }

    /** 等价旧 unlink 分支：UPLOAD_PATH + substr(path, strlen('uploads/')) */
    public static function unlinkStored(string $storedPath): void
    {
        if (!function_exists('UPLOAD_PATH') && !defined('UPLOAD_PATH')) {
            return;
        }
        $file = UPLOAD_PATH . substr($storedPath, strlen('uploads/'));
        if (file_exists($file)) {
            @unlink($file);
        }
    }
}
