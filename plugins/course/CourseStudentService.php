<?php
declare(strict_types=1);

namespace Plugin\course;

use App\Auth\Session;
use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 学生端课程数据服务（P10b 迁移自旧 modules/functions.php + modules/class_time_capacity.php）：
 * 课时拆分、待审核购买申请、上课时段容量校验、调课申请与站内通知。
 * SQL 与旧版逐条一致（tenantAnd = 旧 sqlTenantAnd）。
 */
final class CourseStudentService
{
    private const ROLE_ADMIN = 3;
    private const RECORD_TYPE_DEDUCT = 1;
    private const RECORD_TYPE_RECHARGE = 2;
    private const MSG_TYPE_SYSTEM = 3;
    private const MSG_TYPE_RECHARGE = 6;
    private const DAYS = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];

    private static function tenantAnd(string $alias = ''): string
    {
        $tid = TenantResolver::id();
        return $tid > 0 ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'tenant_id = ' . $tid : '';
    }

    // ---- 展示 helper（对齐旧版格式） ----

    public static function money(float|int|string $amount): string
    {
        return number_format((float)$amount);
    }

    public static function hours(float|int|string $hours): string
    {
        return number_format((float)$hours, 0, '.', '');
    }

    public static function date(?string $datetime, string $format = 'Y-m-d H:i'): string
    {
        if ($datetime === null || $datetime === '' || $datetime === '0000-00-00 00:00:00') {
            return '-';
        }
        $ts = strtotime($datetime);
        return $ts ? date($format, $ts) : '-';
    }

    /** 旧 setFlashMessage / getFlashMessage（同 session 键，跨新旧框架互通） */
    public static function flashSet(string $type, string $message): void
    {
        Session::set('flash', ['type' => $type, 'message' => $message]);
    }

    public static function flashGet(): ?array
    {
        $flash = Session::get('flash');
        if ($flash === null) {
            return null;
        }
        Session::forget('flash');
        return is_array($flash) ? $flash : null;
    }

    // ---- 课时拆分（旧 getStudentHourBreakdown 全量复刻） ----

    public static function hourBreakdown(int $studentId): array
    {
        $ts = self::tenantAnd();
        $giftCond = "(remark LIKE '%赠送课时%' OR remark LIKE '%推荐奖励%')";
        $notGiftCond = "(remark IS NULL OR (remark NOT LIKE '%赠送课时%' AND remark NOT LIKE '%推荐奖励%'))";

        $mainPurchased = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ? AND {$notGiftCond}{$ts}",
            [$studentId, self::RECORD_TYPE_RECHARGE]
        );
        $giftPurchased = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ? AND {$giftCond}{$ts}",
            [$studentId, self::RECORD_TYPE_RECHARGE]
        );
        $giftCancelled = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ? AND remark LIKE '取消赠课 #%'{$ts}",
            [$studentId, self::RECORD_TYPE_DEDUCT]
        );
        $used = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ? AND (remark IS NULL OR (remark NOT LIKE '取消赠课 #%' AND remark NOT LIKE '%退费%')){$ts}",
            [$studentId, self::RECORD_TYPE_DEDUCT]
        );
        $otherConsume = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ? AND remark LIKE '%退费%'{$ts}",
            [$studentId, self::RECORD_TYPE_DEDUCT]
        );

        $giftPool = max(0.0, $giftPurchased - $giftCancelled);
        $mainPool = max(0.0, $mainPurchased);
        $consume = max(0.0, $used + $otherConsume);
        $takeMain = min($consume, $mainPool);
        $takeGift = min(max(0.0, $consume - $mainPool), $giftPool);

        return [
            'total' => max(0.0, $mainPool - $takeMain) + max(0.0, $giftPool - $takeGift),
            'main' => max(0.0, $mainPool - $takeMain),
            'gift' => max(0.0, $giftPool - $takeGift),
            'used' => $used,
            'main_purchased' => $mainPurchased,
            'gift_purchased' => $giftPurchased,
            'gift_cancelled' => $giftCancelled,
        ];
    }

    /** 待审核购课/续费申请（旧 my_courses.php L127-173 去重逻辑） */
    public static function pendingPurchases(int $studentId): array
    {
        $ts = self::tenantAnd();
        $msgs = Db::select(
            "SELECT id, title, extra_data, created_at FROM messages
             WHERE sender_id = ? AND msg_type = ? AND extra_data IS NOT NULL AND extra_data <> ''{$ts}
             ORDER BY created_at DESC, id DESC",
            [$studentId, self::MSG_TYPE_RECHARGE]
        );
        $out = [];
        $seen = [];
        foreach ($msgs as $msg) {
            $ed = json_decode((string)$msg['extra_data'], true);
            if (!is_array($ed)) {
                continue;
            }
            $courseName = trim((string)($ed['course_name'] ?? ''));
            $hours = (int)($ed['hours'] ?? $ed['lessons'] ?? 0);
            if ($courseName === '' || $hours <= 0) {
                continue;
            }
            $isRenewal = isset($ed['type']) && $ed['type'] === 'renewal';
            $requestId = trim((string)($ed['purchase_request_id'] ?? ''));
            $key = $requestId !== ''
                ? 'req:' . $requestId
                : 'legacy:' . (int)($ed['course_id'] ?? 0) . ':' . $hours . ':' . ($isRenewal ? 'r' : 'c') . ':' . substr((string)$msg['created_at'], 0, 16);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unitPrice = (float)($ed['price'] ?? 0);
            $amount = isset($ed['amount'])
                ? (float)$ed['amount']
                : ($isRenewal ? $unitPrice : round($hours * $unitPrice, 2));
            $out[] = [
                'course_id' => (int)($ed['course_id'] ?? 0),
                'course_name' => $courseName,
                'renewal_name' => (string)($ed['renewal_name'] ?? ''),
                'is_renewal' => $isRenewal,
                'hours' => $hours,
                'amount' => $amount,
                'remark' => trim((string)($ed['remark'] ?? '')),
                'created_at' => (string)$msg['created_at'],
            ];
        }
        return $out;
    }

    // ---- 上课时段（旧 class_time_capacity.php 学生端用到的子集） ----

    /** '["31","39"]' / '31,39' / null → [31,39] */
    public static function timeIds($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($value)) {
            return [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $value), static fn(int $id) => $id > 0)));
        sort($ids);
        return $ids;
    }

    /** 时段 ID → 「周一 16:30-18:00、周六 10:30-12:00」 */
    public static function timeLabel($value): string
    {
        $ids = self::timeIds($value);
        if ($ids === []) {
            return '未设置';
        }
        $rows = self::timeRows($ids);
        if ($rows === []) {
            return '未设置';
        }
        $labels = [];
        foreach ($rows as $row) {
            $labels[] = self::slotLabel($row);
        }
        return implode('、', $labels);
    }

    /** 课程详情已生效时间（旧 my_course_detail 仅显示星期+开始时间） */
    public static function timeStartLabel($value): string
    {
        $ids = self::timeIds($value);
        if ($ids === []) {
            return '';
        }
        $labels = [];
        foreach (self::timeRows($ids) as $row) {
            $day = self::DAYS[(int)($row['day_of_week'] ?? 0)] ?? '';
            $labels[] = trim($day . ' ' . substr((string)($row['start_time'] ?? ''), 0, 5));
        }
        return implode('、', $labels);
    }

    private static function timeRows(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        return Db::select(
            "SELECT id, day_of_week, start_time, end_time, label FROM class_times WHERE id IN ({$ph})" . self::tenantAnd() . ' ORDER BY day_of_week, start_time',
            $ids
        );
    }

    private static function slotLabel(array $ct): string
    {
        $day = self::DAYS[(int)($ct['day_of_week'] ?? 0)] ?? '';
        $start = substr((string)($ct['start_time'] ?? ''), 0, 5);
        $end = substr((string)($ct['end_time'] ?? ''), 0, 5);
        $base = trim($day . ' ' . $start . ($end !== '' ? '-' . $end : ''));
        $label = trim((string)($ct['label'] ?? ''));
        return $label !== '' ? $label . ' · ' . $base : $base;
    }

    /** 已占用人数：同一课程 + 老师 + 时段（可排除当前学生） */
    private static function countInSlot(int $courseId, int $teacherId, int $timeId, ?int $excludeStudentId): int
    {
        $rows = Db::select(
            "SELECT student_id, class_time FROM student_courses
             WHERE course_id = ? AND teacher_id = ? AND class_time IS NOT NULL AND class_time != '' AND class_time != '[]' AND class_time != 'null'" . self::tenantAnd(),
            [$courseId, $teacherId]
        );
        $count = 0;
        foreach ($rows as $row) {
            $sid = (int)($row['student_id'] ?? 0);
            if ($excludeStudentId !== null && $sid === $excludeStudentId) {
                continue;
            }
            $ids = json_decode((string)$row['class_time'], true);
            if (is_array($ids) && in_array($timeId, array_map('intval', $ids), true)) {
                $count++;
            }
        }
        return $count;
    }

    /** 批量时段容量（max=0 不限） */
    public static function slotCapacityMap(int $courseId, int $teacherId, array $timeRows, ?int $excludeStudentId): array
    {
        $map = [];
        foreach ($timeRows as $ct) {
            $id = (int)($ct['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $max = max(0, (int)($ct['max_students'] ?? 50));
            $used = ($courseId > 0 && $teacherId > 0) ? self::countInSlot($courseId, $teacherId, $id, $excludeStudentId) : 0;
            $map[$id] = [
                'max' => $max,
                'used' => $used,
                'left' => $max > 0 ? max(0, $max - $used) : null,
                'full' => $max > 0 && $used >= $max,
            ];
        }
        return $map;
    }

    /** 提交时校验容量：通过返回 null，失败返回错误文案 */
    public static function validateSlotCapacity(int $courseId, int $teacherId, array $timeIds, ?int $excludeStudentId): ?string
    {
        if ($courseId <= 0 || $teacherId <= 0) {
            return null;
        }
        $timeIds = self::timeIds($timeIds);
        if ($timeIds === []) {
            return null;
        }
        $slots = [];
        foreach (self::timeRows($timeIds) as $row) {
            $slots[(int)$row['id']] = $row;
        }
        foreach ($timeIds as $tid) {
            if (!isset($slots[$tid])) {
                continue;
            }
            $max = max(0, (int)($slots[$tid]['max_students'] ?? 50));
            if ($max <= 0) {
                continue;
            }
            if (self::countInSlot($courseId, $teacherId, $tid, $excludeStudentId) >= $max) {
                $label = self::slotLabel($slots[$tid]);
                return "「{$label}」该老师本课程已满（{$max}人），请选择其他时间段";
            }
        }
        return null;
    }

    /** 系统设置：学生调课是否需要管理端确认（默认需要） */
    public static function needApproval(): bool
    {
        try {
            $row = Db::first(
                "SELECT setting_value FROM system_settings WHERE setting_key = ?" . self::tenantAnd() . ' LIMIT 1',
                ['class_time_change_need_approval']
            );
            return trim((string)($row['setting_value'] ?? '')) !== '0';
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** 本机构管理员 ID（去重通知收件人） */
    public static function adminIds(): array
    {
        $rows = Db::select(
            "SELECT id FROM users WHERE role = ? AND status = 1 AND deleted_at IS NULL" . self::tenantAnd(),
            [self::ROLE_ADMIN]
        );
        return array_values(array_unique(array_filter(array_map('intval', array_column($rows, 'id')))));
    }

    /** 站内系统消息（旧 pushClassTimeNotice） */
    public static function pushNotice(int $receiverId, int $senderId, string $title, string $content, ?array $extraData = null): void
    {
        if ($receiverId <= 0) {
            return;
        }
        $data = [
            'receiver_id' => $receiverId,
            'sender_id' => $senderId,
            'title' => $title,
            'content' => $content,
            'msg_type' => self::MSG_TYPE_SYSTEM,
            'is_read' => 0,
            'tenant_id' => TenantResolver::id(),
            'created_at' => date('Y-m-d H:i:s'),
        ];
        if ($extraData !== null) {
            $data['extra_data'] = json_encode($extraData, JSON_UNESCAPED_UNICODE);
        }
        Db::insert('messages', $data);
    }
}
