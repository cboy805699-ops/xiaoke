<?php
/**
 * 课程协同授课老师（2026-12-17 校长反馈「一课多师」）：
 *  - courses.teacher_id 保留为主讲老师（历史逻辑不变：通知默认老师/课程显示/学员归属参考）；
 *  - 协讲存 course_teachers 关联表，仅用于展示与表单回显；
 *  - 每节课实际授课归属仍以 course_records.teacher_id（消课录入时选择）为准，
 *    人效/消课排行天然按次统计，不受本表影响。
 *
 * 建表：ensureSchema() 幂等（模式同 CategoryService）。
 */
declare(strict_types=1);

namespace Plugin\course;

use App\Core\Db;

final class CourseTeacherService
{
    public static function ensureSchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            Db::pdo()->exec(
                "CREATE TABLE IF NOT EXISTS `course_teachers` (
                  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                  `tenant_id` int UNSIGNED NOT NULL COMMENT '租户',
                  `course_id` int UNSIGNED NOT NULL COMMENT '课程 courses.id',
                  `teacher_id` int UNSIGNED NOT NULL COMMENT '协讲老师 users.id',
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_course_teacher` (`tenant_id`,`course_id`,`teacher_id`),
                  KEY `idx_course` (`tenant_id`,`course_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='课程协讲老师'"
            );
        } catch (\Throwable $e) {
            // 表已存在等场景忽略（同 CategoryService 容错）
        }
    }

    /** 某课程的协讲老师（id+姓名，按写入顺序） */
    public static function coTeachers(int $courseId): array
    {
        self::ensureSchema();
        return Db::select(
            'SELECT ct.teacher_id AS id, u.real_name AS name
             FROM course_teachers ct
             LEFT JOIN users u ON u.id = ct.teacher_id
             WHERE ct.tenant_id = ? AND ct.course_id = ?
             ORDER BY ct.id ASC',
            [\Plugin\system\SystemService::tid(), $courseId]
        );
    }

    /** 批量：course_id => 协讲老师名数组（列表页用，避免 N+1） */
    public static function mapByCourse(array $courseIds): array
    {
        self::ensureSchema();
        $map = [];
        $ids = array_values(array_filter(array_map('intval', $courseIds)));
        if ($ids === []) {
            return $map;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Db::select(
            "SELECT ct.course_id, u.real_name AS name
             FROM course_teachers ct
             LEFT JOIN users u ON u.id = ct.teacher_id
             WHERE ct.tenant_id = ? AND ct.course_id IN ($in)
             ORDER BY ct.id ASC",
            array_merge([\Plugin\system\SystemService::tid()], $ids)
        );
        foreach ($rows as $r) {
            $map[(int)$r['course_id']][] = (string)($r['name'] ?? '');
        }
        return $map;
    }

    /**
     * 保存协讲名单（全量覆盖）：自动剔除主讲本人、非法 id、重复项。
     * 传空数组 = 清空协讲。
     */
    public static function saveCoTeachers(int $courseId, array $teacherIds, int $primaryTeacherId): void
    {
        self::ensureSchema();
        $tid = \Plugin\system\SystemService::tid();
        $seen = [];
        $keep = [];
        foreach ($teacherIds as $id) {
            $id = (int)$id;
            if ($id <= 0 || $id === $primaryTeacherId || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $keep[] = $id;
        }
        Db::transaction(function () use ($tid, $courseId, $keep) {
            Db::execute('DELETE FROM course_teachers WHERE tenant_id = ? AND course_id = ?', [$tid, $courseId]);
            foreach ($keep as $i => $teacherId) {
                Db::insert('course_teachers', [
                    'tenant_id' => $tid,
                    'course_id' => $courseId,
                    'teacher_id' => $teacherId,
                ]);
            }
        });
    }
}
