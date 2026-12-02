<?php
declare(strict_types=1);

namespace Plugin\portal;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 课程视频数据服务（P10d 迁移自旧 pages/video_list.php / video_play.php）：
 * 列表（学生按已购课程过滤 + 个人进度）、详情、购课校验、进度读写。
 * SQL 逐条对齐旧版，tenant 过滤统一走 P10dService::tenantAnd()（= sqlTenantAnd）。
 */
final class VideoService
{
    /** 列表：学生仅看未关联课程或已购课程的视频，老师/管理员看全部 */
    public static function list(int $uid, bool $isStudent, int $page): array
    {
        $page = max(1, $page);
        $perPage = 15;
        $offset = ($page - 1) * $perPage;

        $tenantV = P10dService::tenantAnd('v.');
        $tenantSc = P10dService::tenantAnd('sc.');
        $tenantVp = P10dService::tenantAnd('vp.');

        $where = 'v.status = 1' . $tenantV;
        $params = [];
        if ($isStudent) {
            $where .= ' AND (v.course_id IS NULL OR v.course_id = 0 OR EXISTS (
                SELECT 1 FROM student_courses sc
                WHERE sc.student_id = :student_id AND sc.course_id = v.course_id' . $tenantSc . '
            ))';
            $params['student_id'] = $uid;
        }

        $total = (int)Db::scalar("SELECT COUNT(*) FROM videos v WHERE {$where}", $params);

        // 两个子查询用不同占位符，避免 PDO 原生预处理下同名参数被覆盖
        $params['user_id'] = $uid;
        $params['user_id2'] = $uid;
        $videos = Db::select(
            "SELECT v.*, c.name AS course_name,
                    (SELECT progress FROM video_progress vp WHERE vp.video_id = v.id AND vp.student_id = :user_id{$tenantVp}) AS progress,
                    (SELECT is_completed FROM video_progress vp WHERE vp.video_id = v.id AND vp.student_id = :user_id2{$tenantVp}) AS is_completed
             FROM videos v
             LEFT JOIN courses c ON v.course_id = c.id
             WHERE {$where}
             ORDER BY v.created_at DESC
             LIMIT {$offset}, {$perPage}",
            $params
        );

        return ['total' => $total, 'videos' => $videos, 'page' => $page, 'perPage' => $perPage];
    }

    /** 详情：状态正常 + 租户内的视频，含课程名；无则返回 null */
    public static function detail(int $id, int $studentId): ?array
    {
        return Db::first(
            'SELECT v.*, c.name AS course_name FROM videos v'
                . ' LEFT JOIN courses c ON v.course_id = c.id'
                . ' WHERE v.id = ? AND v.status = 1' . P10dService::tenantAnd('v.')
                . ' LIMIT 1',
            [$id]
        );
    }

    /** 学生是否已购买该课程 */
    public static function purchased(int $studentId, int $courseId): bool
    {
        $row = Db::first(
            'SELECT id FROM student_courses WHERE student_id = ? AND course_id = ?'
                . P10dService::tenantAnd() . ' LIMIT 1',
            [$studentId, $courseId]
        );
        return $row !== null;
    }

    /** 读取指定视频在该学生名下的进度行 */
    public static function progress(int $videoId, int $studentId): ?array
    {
        return Db::first(
            'SELECT * FROM video_progress WHERE video_id = ? AND student_id = ?'
                . P10dService::tenantAnd() . ' LIMIT 1',
            [$videoId, $studentId]
        );
    }

    /** 写入/更新播放进度（5 秒上报与播放完成共用） */
    public static function saveProgress(int $videoId, int $studentId, int $seconds, int $completed): void
    {
        $row = self::progress($videoId, $studentId);
        if ($row !== null) {
            Db::execute(
                'UPDATE video_progress SET progress = ?, is_completed = ?, last_watch_time = NOW()'
                    . ' WHERE id = ?' . P10dService::tenantAnd(),
                [$seconds, $completed, (int)$row['id']]
            );
            return;
        }
        Db::insert('video_progress', [
            'video_id' => $videoId,
            'student_id' => $studentId,
            'progress' => $seconds,
            'is_completed' => $completed,
            'tenant_id' => TenantResolver::id(),
        ]);
    }
}
