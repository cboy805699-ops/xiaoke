<?php
declare(strict_types=1);

namespace Plugin\checkin;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 签到核销服务层（P11d）。
 * 口径来源：旧站 pages/checkin_student_records.php、checkin_task_student.php、
 * checkin_record.php、checkin_task_detail.php（C7：等价迁移，不擅自加固/修正）。
 */
final class CheckinService
{
    public const MSG_TYPE_CHECKIN = 5; // 旧 MSG_TYPE_CHECKIN（消息明细/提醒用）
    public const POINTS_TYPE = 'checkin';

    public static function tid(): int
    {
        return TenantResolver::id();
    }

    /** 旧 tenantAnd('')：带前导 AND */
    public static function tenantAnd(string $alias = ''): string
    {
        $tid = self::tid();
        return $tid > 0 ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'tenant_id = ' . $tid : '';
    }

    public static function findTask(int $id): ?array
    {
        return Db::first('SELECT * FROM checkin_tasks WHERE id = ? AND tenant_id = ?', [$id, self::tid()]);
    }

    public static function findRecord(int $id): ?array
    {
        return Db::first(
            'SELECT r.*, u.real_name AS student_name FROM checkin_records r
             LEFT JOIN users u ON u.id = r.student_id
             WHERE r.id = ? AND r.tenant_id = ?',
            [$id, self::tid()]
        );
    }

    public static function participants(array $task): array
    {
        $decoded = json_decode((string)($task['participant_students'] ?? ''), true);
        return is_array($decoded) ? array_values(array_map('intval', $decoded)) : [];
    }

    public static function restDates(array $task): array
    {
        $decoded = json_decode((string)($task['rest_dates'] ?? ''), true);
        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    /** 教师越权校验：旧 checkin_student_records.php:41-50 的 EXISTS 口径 */
    public static function teacherCanView(int $studentId, int $teacherId): bool
    {
        if ($teacherId <= 0) {
            return false;
        }
        return (int)Db::scalar(
            'SELECT COUNT(*) FROM student_courses
             WHERE student_id = ? AND teacher_id = ? AND tenant_id = ?',
            [$studentId, $teacherId, self::tid()]
        ) > 0;
    }

    // ==================== 学生维度记录 + 缺卡矩阵 ====================

    /**
     * 旧 checkin_student_records：按 task_id + student_id 拉全部打卡记录。
     */
    public static function studentRecords(int $taskId, int $studentId): array
    {
        $rows = Db::select(
            'SELECT r.* FROM checkin_records r
             WHERE r.task_id = ? AND r.student_id = ?' . self::tenantAnd('r') . '
             ORDER BY r.checkin_date DESC',
            [$taskId, $studentId]
        );
        $totalScore = 0;
        foreach ($rows as &$row) {
            $totalScore += (int)($row['score'] ?? 0);
        }
        unset($row);
        return ['rows' => $rows, 'total_score' => $totalScore];
    }

    /**
     * 旧 allDates：从 start_date 倒推到「最新打卡日或 min(end_date, today)」。
     * 返回从结束日倒序（最新在前）的日期数组，供视图画缺卡矩阵。
     */
    public static function allDates(array $task, array $records): array
    {
        $start = (string)($task['start_date'] ?? '');
        if ($start === '') {
            return [];
        }
        $latest = '';
        foreach ($records as $r) {
            $d = (string)($r['checkin_date'] ?? '');
            if ($d !== '' && $d > $latest) {
                $latest = $d;
            }
        }
        $today = date('Y-m-d');
        $end = $latest !== '' ? $latest : (string)($task['end_date'] ?? $today);
        if ($end > $today) {
            $end = $today;
        }
        if ($end < $start) {
            return [];
        }
        $rest = self::restDates($task);
        $dates = [];
        for ($ts = strtotime($end); $ts >= strtotime($start); $ts -= 86400) {
            $d = date('Y-m-d', $ts);
            if (!in_array($d, $rest, true)) {
                $dates[] = $d;
            }
        }
        return $dates;
    }

    /** 旧 missedDates：区间内无记录且非休息日的日期 */
    public static function missedDates(array $task, array $records): array
    {
        $start = (string)($task['start_date'] ?? '');
        if ($start === '') {
            return [];
        }
        $have = [];
        foreach ($records as $r) {
            $have[(string)$r['checkin_date']] = true;
        }
        $today = date('Y-m-d');
        $end = min((string)($task['end_date'] ?? $today), $today);
        if ($end < $start) {
            return [];
        }
        $rest = self::restDates($task);
        $missed = [];
        for ($ts = strtotime($start); $ts < strtotime($end); $ts += 86400) {
            $d = date('Y-m-d', $ts);
            if (!isset($have[$d]) && !in_array($d, $rest, true)) {
                $missed[] = $d;
            }
        }
        return $missed;
    }

    // ==================== 点评副作用链 ====================

    /**
     * 旧 checkin_student_records POST 点评完整副作用链：
     * UPDATE 记录 → 清旧积分重插 → 打卡提醒消息已读 → 插点评站内信 → 微信订阅通知。
     * 校验在事务外（C7 等价语义）；写操作在事务内。
     */
    public static function review(int $recordId, int $rating, int $score, string $comment, int $operatorId): bool
    {
        $record = self::findRecord($recordId);
        if ($record === null) {
            return false;
        }
        $rating = max(1, min(3, $rating));
        $score = max(0, min(100, $score));
        $comment = trim($comment);
        $tenantId = self::tid();
        $task = self::findTask((int)$record['task_id']);
        $taskId = (int)($task['id'] ?? $record['task_id']);
        $studentId = (int)$record['student_id'];
        $checkinDate = (string)$record['checkin_date'];

        Db::transaction(function () use (
            $recordId, $rating, $score, $comment, $operatorId, $tenantId,
            $taskId, $studentId, $checkinDate
        ): void {
            Db::update('checkin_records', [
                'rating'     => $rating,
                'score'      => $score,
                'comment'    => $comment,
                'comment_by' => $operatorId,
                'comment_at' => date('Y-m-d H:i:s'),
            ], 'id = ? AND tenant_id = ?', [$recordId, $tenantId]);

            // 清掉同记录旧积分再按新分重插
            Db::execute(
                'DELETE FROM student_points WHERE student_id = ? AND type = ? AND reference_id = ? AND tenant_id = ?',
                [$studentId, self::POINTS_TYPE, $recordId, $tenantId]
            );
            if ($score > 0) {
                Db::insert('student_points', [
                    'student_id'   => $studentId,
                    'points'       => $score,
                    'type'         => self::POINTS_TYPE,
                    'reference_id' => $recordId,
                    'description'  => '打卡评分',
                    'created_at'   => date('Y-m-d H:i:s'),
                    'tenant_id'    => $tenantId,
                ]);
            }

            // 学生打卡提醒置已读：按 task_id + checkin_date 定位（旧 SQL JSON_EXTRACT + LIKE 降级口径）
            Db::execute(
                'UPDATE messages SET is_read = 1
                 WHERE receiver_id = ? AND title = ? AND tenant_id = ?
                   AND (JSON_EXTRACT(extra_data, "$.task_id") = ?
                        OR extra_data LIKE ?)',
                [$studentId, '学生打卡提醒', $tenantId, $taskId, '%"task_id":' . $taskId . '%']
            );

            Db::insert('messages', [
                'sender_id'   => $operatorId,
                'receiver_id' => $studentId,
                'title'       => '打卡点评',
                'content'     => '老师已点评您的打卡：' . $comment,
                'msg_type'    => self::MSG_TYPE_CHECKIN,
                'is_read'     => 0,
                'created_at'  => date('Y-m-d H:i:s'),
                'extra_data'  => json_encode([
                    'type' => 'checkin_review', 'task_id' => $taskId, 'record_id' => $recordId,
                ], JSON_UNESCAPED_UNICODE),
                'tenant_id'   => $tenantId,
            ]);
        });

        // 微信订阅消息：try 静默（同 P11c lowLessonNotify 先例）
        try {
            if (function_exists('SubscribeService') || class_exists('\\SubscribeService')) {
                \SubscribeService::notifyCheckinReview($recordId, $operatorId);
            }
        } catch (\Throwable $e) {
            // 订阅消息失败不阻塞主链
        }
        return true;
    }

    // ==================== 任务学生视图 ====================

    /** 旧 checkin_task_student：进行中/历史分组 + 我的打卡数 */
    public static function studentTasks(int $studentId): array
    {
        $tenantId = self::tid();
        $tasks = Db::select(
            'SELECT ct.*,
                    (SELECT COUNT(*) FROM checkin_records cr
                     WHERE cr.task_id = ct.id AND cr.student_id = ? AND cr.tenant_id = ct.tenant_id)
                     AS my_checkin_count
             FROM checkin_tasks ct WHERE ct.tenant_id = ?
             ORDER BY ct.end_date DESC, ct.created_at DESC',
            [$studentId, $tenantId]
        );
        $today = date('Y-m-d');
        $active = $history = [];
        foreach ($tasks as $task) {
            $joined = in_array($studentId, self::participants($task), true);
            $count = (int)($task['my_checkin_count'] ?? 0);
            if ((int)$task['status'] === 1 && $task['end_date'] >= $today && $joined) {
                $active[] = $task;
            } elseif ($count > 0) {
                $history[] = $task;
            }
        }
        // 进入页面时把打卡提醒置已读（旧启动即写）
        Db::execute(
            'UPDATE messages SET is_read = 1 WHERE receiver_id = ? AND msg_type = ? AND tenant_id = ?',
            [$studentId, self::MSG_TYPE_CHECKIN, $tenantId]
        );
        return ['active' => $active, 'history' => $history];
    }

    // ==================== 打卡三分支（add/edit/delete） ====================

    /** 旧 checkin_record POST add：校验 + 插入 + 通知管理员/教师 */
    public static function addRecord(int $taskId, int $studentId, string $date, string $content, array $images, bool $allowMakeup): array
    {
        $errors = [];
        $task = self::findTask($taskId);
        if ($task === null || !in_array($studentId, self::participants($task), true)) {
            return ['errors' => ['任务不存在或未参与']];
        }
        // 2026-12-14 PM 裁定白R2-6/黑R2-4：任务关闭/结束校验对齐旧 checkin_record.php:137-141（控制器接线 service 后由此统一拦截）
        if ((int)($task['status'] ?? 1) !== 1) {
            return ['errors' => ['该打卡任务已关闭，无法继续打卡']];
        }
        if ((string)$task['end_date'] < date('Y-m-d')) {
            return ['errors' => ['该打卡任务已结束，无法继续打卡']];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors[] = '日期不正确';
        } elseif ($date < $task['start_date'] || $date > $task['end_date']) {
            $errors[] = '打卡日期必须在任务期内';
        } elseif (in_array($date, self::restDates($task), true)) {
            $errors[] = '该日是休息日';
        }
        $isMakeup = $date < date('Y-m-d') ? 1 : 0;
        if ($isMakeup && !(bool)($task['allow_makeup'] ?? 1)) {
            $errors[] = '该任务不允许补卡';
        }
        if (trim($content) === '') {
            $errors[] = '打卡内容不能为空';
        }
        if (count(array_filter($images)) === 0) {
            $errors[] = '请至少上传一张图片';
        }
        $dup = (int)Db::scalar(
            'SELECT COUNT(*) FROM checkin_records WHERE task_id = ? AND student_id = ? AND checkin_date = ? AND tenant_id = ?',
            [$taskId, $studentId, $date, self::tid()]
        );
        if ($dup > 0) {
            $errors[] = '该日期已打卡';
        }
        if ($errors !== []) {
            return ['errors' => $errors];
        }
        $images = array_values(array_filter($images));
        $tenantId = self::tid();
        $recordId = Db::insert('checkin_records', [
            'task_id'      => $taskId,
            'student_id'   => $studentId,
            'checkin_date' => $date,
            'content'      => trim($content),
            'image_path'   => $images[0] ?? '',
            'image_path2'  => $images[1] ?? null,
            'image_path3'  => $images[2] ?? null,
            'is_makeup'    => $isMakeup,
            'tenant_id'    => $tenantId,
            'campus_id'    => 0,
        ]);
        self::notifyStaff((int)$recordId, $task, $studentId, $date);
        return ['record_id' => $recordId];
    }

    /** 旧 checkin_record：add 后向全体管理员/教师发「学生打卡提醒」 */
    private static function notifyStaff(int $recordId, array $task, int $studentId, string $date): void
    {
        $tenantId = self::tid();
        $student = Db::first('SELECT real_name FROM users WHERE id = ? AND tenant_id = ?', [$studentId, $tenantId]);
        $staff = Db::select(
            'SELECT id FROM users WHERE role IN (2, 3) AND status = 1 AND tenant_id = ?',
            [$tenantId]
        );
        $extra = json_encode([
            'type' => 'checkin_submit', 'task_id' => (int)$task['id'],
            'task_title' => $task['title'], 'student_id' => $studentId,
            'student_name' => $student['real_name'] ?? '', 'checkin_date' => $date,
        ], JSON_UNESCAPED_UNICODE);
        foreach ($staff as $s) {
            Db::insert('messages', [
                'sender_id'   => $studentId,
                'receiver_id' => (int)$s['id'],
                'title'       => '学生打卡提醒',
                'content'     => '学生 ' . ($student['real_name'] ?? '') . ' 提交了打卡：' . $task['title'],
                'msg_type'    => self::MSG_TYPE_CHECKIN,
                'is_read'     => 0,
                'created_at'  => date('Y-m-d H:i:s'),
                'extra_data'  => $extra,
                'tenant_id'   => $tenantId,
            ]);
        }
    }

    /** 旧 checkin_record POST edit */
    public static function editRecord(int $recordId, int $studentId, string $content, array $images): array
    {
        $record = Db::first(
            'SELECT * FROM checkin_records WHERE id = ? AND student_id = ? AND tenant_id = ?',
            [$recordId, $studentId, self::tid()]
        );
        if ($record === null) {
            return ['errors' => ['打卡记录不存在']];
        }
        if (trim($content) === '') {
            return ['errors' => ['打卡内容不能为空']];
        }
        $images = array_values(array_filter($images));
        if ($images === []) {
            return ['errors' => ['请至少上传一张图片']];
        }
        Db::update('checkin_records', [
            'content'     => trim($content),
            'image_path'  => $images[0] ?? '',
            'image_path2' => $images[1] ?? null,
            'image_path3' => $images[2] ?? null,
        ], 'id = ? AND tenant_id = ?', [$recordId, self::tid()]);
        return [];
    }

    /** 旧 checkin_record POST delete：连带清 student_points */
    public static function deleteRecord(int $recordId, int $studentId): bool
    {
        $record = Db::first(
            'SELECT id FROM checkin_records WHERE id = ? AND student_id = ? AND tenant_id = ?',
            [$recordId, $studentId, self::tid()]
        );
        if ($record === null) {
            return false;
        }
        $tenantId = self::tid();
        Db::execute(
            'DELETE FROM student_points WHERE student_id = ? AND type = ? AND reference_id = ? AND tenant_id = ?',
            [$studentId, self::POINTS_TYPE, $recordId, $tenantId]
        );
        Db::execute('DELETE FROM checkin_records WHERE id = ? AND tenant_id = ?', [$recordId, $tenantId]);
        return true;
    }

    // ==================== 对账聚合（checkin_task_detail） ====================

    /**
     * 旧 checkin_task_detail.php:145-165 十字段聚合。
     * GROUP BY cr.student_id ORDER BY checkin_count DESC；教师追加 student_courses EXISTS。
     */
    public static function reconciliation(int $taskId, int $teacherId, string $statDate): array
    {
        $tenantId = self::tid();
        $today = date('Y-m-d');
        $sql = "SELECT cr.student_id, u.real_name AS student_name,
                       COUNT(cr.id) AS checkin_count,
                       SUM(CASE WHEN cr.rating = 3 THEN 1 ELSE 0 END) AS excellent_count,
                       SUM(CASE WHEN cr.rating = 2 THEN 1 ELSE 0 END) AS good_count,
                       SUM(CASE WHEN cr.comment IS NOT NULL AND cr.comment <> '' THEN 1 ELSE 0 END) AS replied_count,
                       SUM(CASE WHEN cr.rating > 0 THEN 1 ELSE 0 END) AS rated_count,
                       SUM(CASE WHEN cr.rating = 0 OR cr.rating IS NULL THEN 1 ELSE 0 END) AS unrated_count,
                       SUM(CASE WHEN cr.checkin_date = ? THEN 1 ELSE 0 END) AS checked_today,
                       SUM(CASE WHEN cr.checkin_date = ? AND cr.rating > 0 THEN 1 ELSE 0 END) AS rated_today,
                       MAX(cr.created_at) AS last_checkin_at,
                       MAX(CASE WHEN cr.checkin_date = ? THEN cr.created_at ELSE NULL END) AS today_checkin_at
                FROM checkin_records cr
                LEFT JOIN users u ON cr.student_id = u.id
                WHERE cr.task_id = ?" . self::tenantAnd('cr') . ' AND u.status = 1';
        $params = [$today, $today, $today, $taskId];
        if ($teacherId > 0) {
            $sql .= ' AND EXISTS (SELECT 1 FROM student_courses sc
                      WHERE sc.student_id = cr.student_id AND sc.teacher_id = ? AND sc.tenant_id = cr.tenant_id)';
            $params[] = $teacherId;
        }
        $sql .= ' GROUP BY cr.student_id ORDER BY checkin_count DESC';
        return Db::select($sql, $params);
    }

    /**
     * 基准日 statDate：进行中且今天 >= start 时，从今天回溯跳过休息日并落在 [start,end]；
     * 否则 null（退回历史口径）。
     */
    public static function statDate(array $task): ?string
    {
        if ((int)$task['status'] !== 1) {
            return null;
        }
        $today = date('Y-m-d');
        $start = (string)$task['start_date'];
        $end = (string)$task['end_date'];
        if ($today < $start || $today > $end) {
            return null;
        }
        $rest = self::restDates($task);
        for ($ts = strtotime($today); $ts >= strtotime($start); $ts -= 86400) {
            $d = date('Y-m-d', $ts);
            if (!in_array($d, $rest, true)) {
                return $d;
            }
        }
        return null;
    }

    /** 名单合并：零值初始化 → participants 覆盖 → 兜底仅补未设名单老任务/名单内在读用户 */
    public static function mergeRoster(array $task, array $statRows): array
    {
        $tenantId = self::tid();
        $participants = self::participants($task);
        $byStudent = [];
        foreach ($statRows as $row) {
            $byStudent[(int)$row['student_id']] = $row;
        }
        $roster = [];
        if ($participants === []) {
            foreach ($byStudent as $sid => $row) {
                $roster[$sid] = $row;
            }
            return $roster;
        }
        foreach ($participants as $sid) {
            $roster[$sid] = $byStudent[$sid] ?? [
                'student_id' => $sid, 'checkin_count' => 0, 'excellent_count' => 0,
                'good_count' => 0, 'replied_count' => 0, 'rated_count' => 0,
                'unrated_count' => 0, 'checked_today' => 0, 'rated_today' => 0,
            ];
        }
        return $roster;
    }

    /** 旧 notify_unchecked：基准日未打卡且 24h 内无 MSG_TYPE_CHECKIN 则发「打卡提醒」 */
    public static function notifyUnchecked(int $taskId, int $senderId): int
    {
        $task = self::findTask($taskId);
        if ($task === null) {
            return 0;
        }
        $statDate = self::statDate($task) ?? date('Y-m-d');
        $tenantId = self::tid();
        $rows = self::reconciliation($taskId, 0, $statDate);
        $sent = 0;
        foreach ($rows as $row) {
            if ((int)($row['checked_today'] ?? 0) > 0) {
                continue;
            }
            $sid = (int)$row['student_id'];
            $recent = (int)Db::scalar(
                'SELECT COUNT(*) FROM messages
                 WHERE receiver_id = ? AND msg_type = ? AND tenant_id = ?
                   AND created_at >= ?',
                [$sid, self::MSG_TYPE_CHECKIN, $tenantId, date('Y-m-d H:i:s', strtotime('-24 hours'))]
            );
            if ($recent > 0) {
                continue;
            }
            Db::insert('messages', [
                'sender_id'   => $senderId,
                'receiver_id' => $sid,
                'title'       => '打卡提醒',
                'content'     => '您今日的打卡【' . $task['title'] . '】还未完成，请及时打卡',
                'msg_type'    => self::MSG_TYPE_CHECKIN,
                'is_read'     => 0,
                'created_at'  => date('Y-m-d H:i:s'),
                'extra_data'  => json_encode(['type' => 'checkin_remind', 'task_id' => $taskId], JSON_UNESCAPED_UNICODE),
                'tenant_id'   => $tenantId,
            ]);
            $sent++;
        }
        return $sent;
    }
}
