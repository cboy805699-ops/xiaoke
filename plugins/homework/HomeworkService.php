<?php
declare(strict_types=1);

namespace Plugin\homework;

use App\Core\Db;
use App\Tenant\TenantResolver;

/** 作业教务服务层（P11d）：状态别名兼容 + 统计卡 + 级联删除。 */
final class HomeworkService
{
    public static function tid(): int
    {
        return TenantResolver::id();
    }

    public static function tenantAnd(string $alias = ''): string
    {
        $tid = self::tid();
        return $tid > 0 ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'tenant_id = ' . $tid : '';
    }

    /** 旧 homework_manage 的 pending/reviewed → 新 0/1 状态别名（P11d 兼容） */
    public static function normalizeStatus(string $status): ?int
    {
        return match ($status) {
            'pending', '0' => 0,
            'reviewed', '1' => 1,
            default => null,
        };
    }

    /** 统计卡：total/pending/reviewed（旧 homework_manage.php:82-93 按行累加口径，改为 SQL 聚合等价） */
    public static function stats(int $courseId, int $teacherId): array
    {
        $where = 'hs.tenant_id = ?';
        $params = [self::tid()];
        if ($courseId > 0) {
            $where .= ' AND hs.course_id = ?';
            $params[] = $courseId;
        }
        if ($teacherId > 0) {
            $where .= ' AND EXISTS (SELECT 1 FROM courses c
                        WHERE c.id = hs.course_id AND c.teacher_id = ? AND c.tenant_id = hs.tenant_id)';
            $params[] = $teacherId;
        }
        // 多校区（阶段5）：管理员统计与列表同口径（campus_id）；老师不参与校区模型
        if (\Plugin\system\CampusScope::isAdminView()) {
            $where .= \Plugin\system\CampusScope::and('hs');
        }
        $row = Db::first(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN hs.status = 0 THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN hs.status = 1 THEN 1 ELSE 0 END) AS reviewed
             FROM homework_submissions hs WHERE {$where}",
            $params
        );
        return [
            'total' => (int)($row['total'] ?? 0),
            'pending' => (int)($row['pending'] ?? 0),
            'reviewed' => (int)($row['reviewed'] ?? 0),
        ];
    }

    /**
     * 级联删除（旧 homework_manage POST delete_submission）：
     * reviews → student_points → messages(extra_data LIKE) → submissions。
     * 教师越权校验 course_id 是否在本师课程内。
     */
    public static function deleteSubmission(int $submissionId, int $teacherId): bool
    {
        $sub = Db::first(
            'SELECT * FROM homework_submissions WHERE id = ? AND tenant_id = ?',
            [$submissionId, self::tid()]
        );
        if ($sub === null) {
            return false;
        }
        if ($teacherId > 0) {
            $own = (int)Db::scalar(
                'SELECT COUNT(*) FROM courses WHERE id = ? AND teacher_id = ? AND tenant_id = ?',
                [(int)$sub['course_id'], $teacherId, self::tid()]
            );
            if ($own === 0) {
                return false;
            }
        }
        $tenantId = self::tid();
        Db::transaction(function () use ($submissionId, $tenantId): void {
            Db::execute('DELETE FROM homework_reviews WHERE submission_id = ? AND tenant_id = ?', [$submissionId, $tenantId]);
            Db::execute(
                'DELETE FROM student_points WHERE type = ? AND reference_id = ? AND tenant_id = ?',
                ['homework', $submissionId, $tenantId]
            );
            // 2026-12-14 PM 裁定 F9（白R2-10）：JSON_EXTRACT 精确匹配防前缀误删（如删 #2 误删 #21/#200），LIKE 兜底（同 CheckinService::review 先例）
            Db::execute(
                'DELETE FROM messages WHERE tenant_id = ? AND (JSON_EXTRACT(extra_data, "$.submission_id") = ? OR extra_data LIKE ?)',
                [$tenantId, $submissionId, '%"submission_id":' . $submissionId . '%']
            );
            Db::execute('DELETE FROM homework_submissions WHERE id = ? AND tenant_id = ?', [$submissionId, $tenantId]);
        });
        return true;
    }
}
