<?php
declare(strict_types=1);

namespace Plugin\mc;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 人工核销（manual checkin）服务层（P11d）。
 * 口径来源：旧站 modules/manual_checkin.php + pages/mc_list.php / mc_edit.php /
 * mc_view.php / mc_ajax.php（C7 等价迁移；D7 无功能码，仅角色守卫）。
 */
final class McService
{
    public const MSG_TYPE_CHECKIN = 5;   // 旧 MSG_TYPE_CHECKIN
    public const POINTS_TYPE = 'manual_checkin';
    public const STATUS_ACTIVE = 1;
    public const STATUS_ENDED = 2;       // D3：mc 独立沿用旧值 2，checkin_tasks 仍用 0

    public static function tid(): int
    {
        return TenantResolver::id();
    }

    public static function tenantAnd(string $alias = ''): string
    {
        $tid = self::tid();
        return $tid > 0 ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'tenant_id = ' . $tid : '';
    }

    /**
     * D2 启动兜底：兼容未跑静态 schema 迁移的存量租户。
     * 用 CREATE TABLE IF NOT EXISTS + SHOW COLUMNS 补列；不覆盖存量数据。
     */
    public static function ensureTables(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $pdo = Db::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS mc_tasks (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id INT UNSIGNED NOT NULL DEFAULT 0,
            campus_id INT UNSIGNED NOT NULL DEFAULT 0,
            name VARCHAR(100) NOT NULL DEFAULT "",
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            rest_dates TEXT NULL,
            day_score DECIMAL(5,1) NOT NULL DEFAULT 1.0,
            remark VARCHAR(500) NOT NULL DEFAULT "",
            status TINYINT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ended_at DATETIME NULL,
            notify_student TINYINT NOT NULL DEFAULT 1,
            KEY idx_tenant (tenant_id), KEY idx_status (tenant_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS mc_members (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id INT UNSIGNED NOT NULL DEFAULT 0,
            task_id INT UNSIGNED NOT NULL,
            student_id INT UNSIGNED NOT NULL DEFAULT 0,
            name VARCHAR(50) NOT NULL DEFAULT "",
            sort TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_task_student (task_id, student_id),
            KEY idx_tenant (tenant_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS mc_records (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tenant_id INT UNSIGNED NOT NULL DEFAULT 0,
            task_id INT UNSIGNED NOT NULL,
            member_id INT UNSIGNED NOT NULL,
            record_date DATE NOT NULL,
            score DECIMAL(5,1) NOT NULL DEFAULT 1.0,
            is_makeup TINYINT NOT NULL DEFAULT 0,
            remark VARCHAR(255) NOT NULL DEFAULT "",
            created_by INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_member_date (member_id, record_date),
            KEY idx_task (task_id), KEY idx_tenant (tenant_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // 存量补列
        $cols = array_column($pdo->query('SHOW COLUMNS FROM mc_tasks')->fetchAll(\PDO::FETCH_ASSOC), 'Field');
        if (!in_array('notify_student', $cols, true)) {
            try { $pdo->exec('ALTER TABLE mc_tasks ADD COLUMN notify_student TINYINT NOT NULL DEFAULT 1'); } catch (\Throwable $e) {}
        }
        if (!in_array('ended_at', $cols, true)) {
            try { $pdo->exec('ALTER TABLE mc_tasks ADD COLUMN ended_at DATETIME NULL'); } catch (\Throwable $e) {}
        }
    }

    // ==================== 任务 ====================

    public static function tasks(): array
    {
        self::ensureTables();
        return Db::select(
            'SELECT t.*,
                    (SELECT COUNT(*) FROM mc_members m WHERE m.task_id = t.id AND m.tenant_id = t.tenant_id) AS member_count,
                    (SELECT COUNT(*) FROM mc_records r WHERE r.task_id = t.id AND r.tenant_id = t.tenant_id) AS record_count
             FROM mc_tasks t WHERE t.tenant_id = ?'
            . (\Plugin\system\CampusScope::isAdminView() ? \Plugin\system\CampusScope::and('t') : '')
            . ' ORDER BY t.status ASC, t.id DESC',
            [self::tid()]
        );
    }

    public static function task(int $id): ?array
    {
        self::ensureTables();
        return Db::first('SELECT * FROM mc_tasks WHERE id = ? AND tenant_id = ?', [$id, self::tid()]);
    }

    /** 新建/编辑任务：day_score / rest_dates / notify_student */
    public static function saveTask(?int $id, array $post, int $operatorId): array
    {
        self::ensureTables();
        $name = trim((string)($post['name'] ?? ''));
        $start = (string)($post['start_date'] ?? '');
        $end = (string)($post['end_date'] ?? '');
        $errors = [];
        if ($name === '') {
            $errors[] = '任务名称不能为空';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            $errors[] = '请填写有效的起止日期';
        } elseif ($end < $start) {
            $errors[] = '结束日期不能早于开始日期';
        }
        if ($errors !== []) {
            return ['errors' => $errors];
        }
        // 旧 mc_edit.php:24 已 max(0,round())；旧 L41 <0 分支不可达，不迁移
        $dayScore = max(0.0, round((float)($post['day_score'] ?? 1)));
        $restRaw = $post['rest_dates'] ?? [];
        $rest = is_array($restRaw) ? array_values(array_map('strval', $restRaw)) : [];
        $data = [
            'name'           => $name,
            'start_date'     => $start,
            'end_date'       => $end,
            'rest_dates'     => json_encode($rest, JSON_UNESCAPED_UNICODE),
            'day_score'      => $dayScore,
            'remark'         => trim((string)($post['remark'] ?? '')),
            'notify_student' => !empty($post['notify_student']) ? 1 : 0,
        ];
        if ($id === null || $id <= 0) {
            $newId = Db::insert('mc_tasks', $data + [
                'tenant_id' => self::tid(),
                // 多校区（阶段5 写入侧）：任务归属操作者校区（分校管理员→本校；总校/未绑→总校）
                'campus_id' => \Plugin\system\CampusScope::writeCampus(),
                'status' => self::STATUS_ACTIVE,
                'created_by' => $operatorId,
            ]);
            return ['task_id' => $newId];
        }
        Db::update('mc_tasks', $data, 'id = ? AND tenant_id = ?', [$id, self::tid()]);
        return ['task_id' => $id];
    }

    /** 旧 mc_list.php:36-50 的 POST do=end（非 ajax end_task） */
    public static function endTask(int $id): void
    {
        self::ensureTables();
        Db::update('mc_tasks', ['status' => self::STATUS_ENDED, 'ended_at' => date('Y-m-d H:i:s')],
            'id = ? AND tenant_id = ?', [$id, self::tid()]);
    }

    // ==================== 成员 ====================

    public static function members(int $taskId): array
    {
        self::ensureTables();
        return Db::select(
            'SELECT m.* FROM mc_members m WHERE m.task_id = ? AND m.tenant_id = ? ORDER BY m.sort ASC, m.id ASC',
            [$taskId, self::tid()]
        );
    }

    /** 保存成员名单：先删旧再加（UNIQUE(task_id,student_id) 由 upsert 规避 1062） */
    public static function saveMembers(int $taskId, array $students): void
    {
        self::ensureTables();
        $tenantId = self::tid();
        $task = self::task($taskId);
        if ($task === null) {
            return;
        }
        $kept = [];
        $sort = 0;
        foreach ($students as $entry) {
            $sid = is_array($entry) ? (int)($entry['student_id'] ?? 0) : (int)$entry;
            if ($sid <= 0) {
                continue;
            }
            $name = is_array($entry) ? (string)($entry['name'] ?? '') : '';
            $exists = Db::first(
                'SELECT id FROM mc_members WHERE task_id = ? AND student_id = ? AND tenant_id = ?',
                [$taskId, $sid, $tenantId]
            );
            if ($exists) {
                Db::update('mc_members', ['sort' => $sort], 'id = ? AND tenant_id = ?', [(int)$exists['id'], $tenantId]);
            } else {
                $u = Db::first('SELECT real_name FROM users WHERE id = ? AND tenant_id = ?', [$sid, $tenantId]);
                Db::insert('mc_members', [
                    'tenant_id' => $tenantId, 'task_id' => $taskId, 'student_id' => $sid,
                    'name' => $name !== '' ? $name : (string)($u['real_name'] ?? ''),
                    'sort' => $sort,
                ]);
            }
            $kept[] = $sid;
            $sort++;
        }
        // 旧 mc_edit：删未勾选成员前先清该成员的积分与核销记录（避免孤儿积分）
        $notIn = $kept !== []
            ? ' AND student_id NOT IN (' . implode(',', array_fill(0, count($kept), '?')) . ')'
            : '';
        $removed = Db::select(
            'SELECT id FROM mc_members WHERE task_id = ? AND tenant_id = ?' . $notIn,
            array_merge([$taskId, $tenantId], $kept)
        );
        foreach ($removed as $m) {
            $mid = (int)$m['id'];
            $recIds = array_map('intval', array_column(
                Db::select('SELECT id FROM mc_records WHERE member_id = ? AND tenant_id = ?', [$mid, $tenantId]),
                'id'
            ));
            if ($recIds !== []) {
                $ph = implode(',', array_fill(0, count($recIds), '?'));
                Db::execute(
                    "DELETE FROM student_points WHERE type = ? AND reference_id IN ({$ph}) AND tenant_id = ?",
                    array_merge([self::POINTS_TYPE], $recIds, [$tenantId])
                );
            }
            Db::execute('DELETE FROM mc_records WHERE member_id = ? AND tenant_id = ?', [$mid, $tenantId]);
        }
        if ($kept !== []) {
            $ph = implode(',', array_fill(0, count($kept), '?'));
            Db::execute(
                "DELETE FROM mc_members WHERE task_id = ? AND tenant_id = ? AND student_id NOT IN ({$ph})",
                array_merge([$taskId, $tenantId], $kept)
            );
        } else {
            Db::execute('DELETE FROM mc_members WHERE task_id = ? AND tenant_id = ?', [$taskId, $tenantId]);
        }
    }

    // ==================== 统计口径（旧 manual_checkin.php） ====================

    public static function restDates(array $task): array
    {
        $decoded = json_decode((string)($task['rest_dates'] ?? ''), true);
        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    /** 旧 mcRequiredDays：区间天数 − 休息日数 */
    public static function requiredDays(array $task): int
    {
        $start = (string)($task['start_date'] ?? '');
        $end = (string)($task['end_date'] ?? '');
        if ($start === '' || $end === '' || $end < $start) {
            return 0;
        }
        $rest = self::restDates($task);
        $days = 0;
        for ($ts = strtotime($start); $ts <= strtotime($end); $ts += 86400) {
            if (!in_array(date('Y-m-d', $ts), $rest, true)) {
                $days++;
            }
        }
        return $days;
    }

    /**
     * 旧 mcMemberStats：返回 {days, makeup, total, miss}
     * miss = 今天（含）之前应打卡但未记录的非休息日
     */
    public static function memberStats(array $task, int $memberId): array
    {
        $rows = Db::select(
            'SELECT record_date, is_makeup, score FROM mc_records
             WHERE member_id = ? AND task_id = ? AND tenant_id = ? ORDER BY record_date',
            [$memberId, (int)$task['id'], self::tid()]
        );
        $days = count($rows);
        $makeup = 0;
        $total = 0.0;
        $have = [];
        foreach ($rows as $r) {
            if ((int)($r['is_makeup'] ?? 0) === 1) {
                $makeup++;
            }
            $total += (float)($r['score'] ?? 0);
            $have[(string)$r['record_date']] = true;
        }
        $start = (string)($task['start_date'] ?? '');
        $today = date('Y-m-d');
        $end = min((string)($task['end_date'] ?? $today), $today);
        $rest = self::restDates($task);
        $miss = 0;
        if ($start !== '' && $end >= $start) {
            for ($ts = strtotime($start); $ts <= strtotime($end); $ts += 86400) {
                $d = date('Y-m-d', $ts);
                if (!isset($have[$d]) && !in_array($d, $rest, true)) {
                    $miss++;
                }
            }
        }
        return ['days' => $days, 'makeup' => $makeup, 'total' => $total, 'miss' => $miss];
    }

    // ==================== 积分同步（旧 mcSyncPointsForRecord） ====================

    /** 清旧积分 → 按新分重插 → notify_student 开时发站内信 */
    public static function syncPointsForRecord(array $member, array $task, int $recordId, string $date, float $score, bool $notify, int $senderId): void
    {
        $sid = (int)($member['student_id'] ?? 0);
        if ($sid <= 0) {
            return;
        }
        $tenantId = self::tid();
        Db::execute(
            'DELETE FROM student_points WHERE student_id = ? AND type = ? AND reference_id = ? AND tenant_id = ?',
            [$sid, self::POINTS_TYPE, $recordId, $tenantId]
        );
        if ($score <= 0) {
            return;
        }
        Db::insert('student_points', [
            'student_id'   => $sid,
            'points'       => $score,
            'type'         => self::POINTS_TYPE,
            'reference_id' => $recordId,
            'description'  => '打卡辅助：' . ($task['name'] ?? '') . ' (' . $date . ')',
            'created_at'   => date('Y-m-d H:i:s'),
            'tenant_id'    => $tenantId,
        ]);
        if ($notify && !empty($task['notify_student'])) {
            Db::insert('messages', [
                'sender_id'   => $senderId > 0 ? $senderId : null,
                'receiver_id' => $sid,
                'title'       => '打卡辅助记分',
                'content'     => '您的打卡【' . ($task['name'] ?? '') . '】(' . $date . ')获得了 ' . $score . ' 积分',
                'msg_type'    => self::MSG_TYPE_CHECKIN,
                'is_read'     => 0,
                'created_at'  => date('Y-m-d H:i:s'),
                'extra_data'  => json_encode([
                    'type' => 'manual_checkin', 'task_id' => (int)($task['id'] ?? 0), 'record_id' => $recordId,
                ], JSON_UNESCAPED_UNICODE),
                'tenant_id'   => $tenantId,
            ]);
        }
    }

    /** 旧 mcDeletePointsByMemberIds：按 member 列表联删积分 */
    public static function deletePointsByMemberIds(array $memberIds): void
    {
        $memberIds = array_values(array_filter(array_map('intval', $memberIds), static fn($v) => $v > 0));
        if ($memberIds === []) {
            return;
        }
        $ph = implode(',', array_fill(0, count($memberIds), '?'));
        Db::execute(
            "DELETE sp FROM student_points sp
             INNER JOIN mc_records r ON sp.type = 'manual_checkin' AND sp.reference_id = r.id
             WHERE r.member_id IN ({$ph})" . self::tenantAnd('r'),
            $memberIds
        );
    }

    // ==================== mc_ajax 四契约 ====================

    /**
     * 统一 JSON 出口（旧 mcJson）。
     * @return array{success:bool, message?:string, record?:array, notify?:int}
     */
    public static function ajax(string $act, int $taskId, array $post, int $operatorId): array
    {
        self::ensureTables();
        $task = self::task($taskId);
        if ($task === null) {
            return ['success' => false, 'message' => '任务不存在'];
        }
        switch ($act) {
            case 'save_record':
                return self::ajaxSaveRecord($task, $post, $operatorId);
            case 'clear_record':
                return self::ajaxClearRecord($task, $post);
            case 'toggle_notify':
                $notify = !empty($post['notify']) ? 1 : 0;
                Db::update('mc_tasks', ['notify_student' => $notify], 'id = ? AND tenant_id = ?', [$taskId, self::tid()]);
                return ['success' => true, 'notify' => $notify];
            case 'end_task':
                Db::update('mc_tasks', ['status' => self::STATUS_ENDED, 'ended_at' => date('Y-m-d H:i:s')],
                    'id = ? AND tenant_id = ?', [$taskId, self::tid()]);
                return ['success' => true];
            default:
                return ['success' => false, 'message' => '未知操作'];
        }
    }

    /** 旧 save_record 契约逐字 */
    private static function ajaxSaveRecord(array $task, array $post, int $operatorId): array
    {
        $memberId = (int)($post['member_id'] ?? 0);
        $date = (string)($post['date'] ?? '');
        $score = max(0, (int)round((float)($post['score'] ?? 0)));
        $makeup = !empty($post['makeup']) ? 1 : 0;
        if ($score < 0 || $score > 999) {
            return ['success' => false, 'message' => '分值不正确'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['success' => false, 'message' => '日期不正确'];
        }
        if ($date > date('Y-m-d')) {
            return ['success' => false, 'message' => '不能记录未来日期'];
        }
        $member = Db::first(
            'SELECT * FROM mc_members WHERE id = ? AND task_id = ? AND tenant_id = ?',
            [$memberId, (int)$task['id'], self::tid()]
        );
        if ($member === null) {
            return ['success' => false, 'message' => '成员不存在'];
        }
        if (in_array($date, self::restDates($task), true)) {
            return ['success' => false, 'message' => '该日是休息日，不需要打卡'];
        }
        if ($date < date('Y-m-d')) {
            $makeup = 1;
        }
        $tenantId = self::tid();
        $existing = Db::first(
            'SELECT id FROM mc_records WHERE member_id = ? AND record_date = ? AND tenant_id = ?',
            [$memberId, $date, $tenantId]
        );
        if ($existing) {
            $recordId = (int)$existing['id'];
            Db::update('mc_records', [
                'score' => $score, 'is_makeup' => $makeup, 'created_by' => $operatorId,
            ], 'id = ? AND tenant_id = ?', [$recordId, $tenantId]);
        } else {
            $recordId = Db::insert('mc_records', [
                'tenant_id' => $tenantId, 'task_id' => (int)$task['id'], 'member_id' => $memberId,
                'record_date' => $date, 'score' => $score, 'is_makeup' => $makeup, 'created_by' => $operatorId,
            ]);
        }
        self::syncPointsForRecord($member, $task, $recordId, $date, (float)$score, true, $operatorId);
        return ['success' => true, 'record' => [
            'member_id' => $memberId, 'record_date' => $date, 'score' => $score, 'is_makeup' => $makeup,
        ]];
    }

    /** 旧 clear_record 契约逐字 */
    private static function ajaxClearRecord(array $task, array $post): array
    {
        $memberId = (int)($post['member_id'] ?? 0);
        $date = (string)($post['date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['success' => false, 'message' => '日期不正确'];
        }
        $tenantId = self::tid();
        $rows = Db::select(
            'SELECT r.id, m.student_id FROM mc_records r
             INNER JOIN mc_members m ON r.member_id = m.id
             WHERE r.member_id = ? AND r.record_date = ? AND m.task_id = ? AND r.tenant_id = ?',
            [$memberId, $date, (int)$task['id'], $tenantId]
        );
        foreach ($rows as $row) {
            Db::execute(
                'DELETE FROM student_points WHERE student_id = ? AND type = ? AND reference_id = ? AND tenant_id = ?',
                [(int)$row['student_id'], self::POINTS_TYPE, (int)$row['id'], $tenantId]
            );
        }
        Db::execute(
            'DELETE r FROM mc_records r INNER JOIN mc_members m ON r.member_id = m.id
             WHERE r.member_id = ? AND r.record_date = ? AND m.task_id = ? AND r.tenant_id = ?',
            [$memberId, $date, (int)$task['id'], $tenantId]
        );
        return ['success' => true];
    }

    /** mc_view 记分表格：成员 × 日期矩阵 + 统计 */
    public static function sheet(int $taskId): array
    {
        self::ensureTables();
        $task = self::task($taskId);
        if ($task === null) {
            return ['task' => null, 'dates' => [], 'members' => [], 'records' => [], 'stats' => []];
        }
        $start = (string)$task['start_date'];
        $end = (string)$task['end_date'];
        $rest = self::restDates($task);
        $dates = [];
        if ($start !== '' && $end >= $start) {
            for ($ts = strtotime($start); $ts <= strtotime($end); $ts += 86400) {
                $d = date('Y-m-d', $ts);
                if (!in_array($d, $rest, true)) {
                    $dates[] = $d;
                }
            }
        }
        $members = self::members($taskId);
        $records = Db::select(
            'SELECT r.* FROM mc_records r WHERE r.task_id = ? AND r.tenant_id = ?',
            [$taskId, self::tid()]
        );
        $map = [];
        foreach ($records as $r) {
            $map[(int)$r['member_id']][(string)$r['record_date']] = $r;
        }
        $stats = [];
        foreach ($members as $m) {
            $stats[(int)$m['id']] = self::memberStats($task, (int)$m['id']);
        }
        return ['task' => $task, 'dates' => $dates, 'members' => $members, 'records' => $map, 'stats' => $stats];
    }
}
