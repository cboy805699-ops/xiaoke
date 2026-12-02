<?php
declare(strict_types=1);

namespace Plugin\portal;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * P10d 公开页数据服务：公开视频列表 / 课程展示 / 师资力量 / 公开视频播放。
 *
 * 迁移自旧 pages/public_course_list.php、course_show.php、teacher_show.php、
 * pages/public_video_play.php。页面公开访问（无登录守卫），但每条 SQL 都
 * 显式带 tenant_id = ? 条件（与 P10a news/portal 一致），不使用 tenantAnd()
 * 那种「tenant 为 0 时省略条件」的写法。
 */
final class PublicPageService
{
    private const PER_PAGE = 12;

    /** 公开视频列表：status=1 + 租户过滤，sort_order ASC, id DESC，每页 12 条 */
    public static function publicVideos(int $page): array
    {
        $page = max(1, $page);
        $perPage = self::PER_PAGE;
        $offset = ($page - 1) * $perPage;
        $tid = TenantResolver::id();

        $total = (int)Db::scalar(
            'SELECT COUNT(*) FROM public_videos WHERE status = 1 AND tenant_id = ?',
            [$tid]
        );
        $videos = Db::select(
            'SELECT * FROM public_videos WHERE status = 1 AND tenant_id = ?'
            . ' ORDER BY sort_order ASC, id DESC LIMIT ' . $offset . ', ' . $perPage,
            [$tid]
        );

        return ['total' => $total, 'videos' => $videos, 'page' => $page, 'perPage' => $perPage];
    }

    /** 课程展示：courses 无 cover_image 字段，SELECT 列表绝不能包含它 */
    public static function courses(int $page): array
    {
        $page = max(1, $page);
        $perPage = self::PER_PAGE;
        $offset = ($page - 1) * $perPage;
        $tid = TenantResolver::id();

        $total = (int)Db::scalar(
            'SELECT COUNT(*) FROM courses c WHERE c.status = 1 AND c.tenant_id = ?',
            [$tid]
        );
        $courses = Db::select(
            'SELECT c.id, c.name, c.description, c.price, c.duration, u.real_name AS teacher_name'
            . ' FROM courses c'
            . ' LEFT JOIN users u ON c.teacher_id = u.id'
            . ' WHERE c.status = 1 AND c.tenant_id = ?'
            . ' ORDER BY c.created_at DESC LIMIT ' . $offset . ', ' . $perPage,
            [$tid]
        );

        return ['total' => $total, 'courses' => $courses, 'page' => $page, 'perPage' => $perPage];
    }

    /** 师资力量：role=2（教师）+ status=1 + 租户过滤 */
    public static function teachers(int $page): array
    {
        $page = max(1, $page);
        $perPage = self::PER_PAGE;
        $offset = ($page - 1) * $perPage;
        $tid = TenantResolver::id();

        $total = (int)Db::scalar(
            'SELECT COUNT(*) FROM users WHERE role = 2 AND status = 1 AND tenant_id = ?',
            [$tid]
        );
        $teachers = Db::select(
            'SELECT id, real_name, avatar, phone FROM users'
            . ' WHERE role = 2 AND status = 1 AND tenant_id = ?'
            . ' ORDER BY created_at DESC LIMIT ' . $offset . ', ' . $perPage,
            [$tid]
        );

        return ['total' => $total, 'teachers' => $teachers, 'page' => $page, 'perPage' => $perPage];
    }

    /**
     * 公开视频播放：命中且 status=1 时先原子自增 view_count，再重新读取展示值，
     * 避免旧版「读→写」在并发下丢失计数。无记录返回 null（由控制器渲染 404）。
     */
    public static function publicVideo(int $id): ?array
    {
        $tid = TenantResolver::id();
        $where = 'id = ? AND status = 1 AND tenant_id = ?';
        $video = Db::first('SELECT * FROM public_videos WHERE ' . $where, [$id, $tid]);
        if ($video === null) {
            return null;
        }
        Db::execute(
            'UPDATE public_videos SET view_count = view_count + 1 WHERE id = ? AND tenant_id = ?',
            [$id, $tid]
        );
        return Db::first('SELECT * FROM public_videos WHERE ' . $where, [$id, $tid]) ?? $video;
    }
}
