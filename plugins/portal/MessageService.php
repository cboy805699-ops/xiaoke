<?php
declare(strict_types=1);

namespace Plugin\portal;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 消息域数据服务（P10c 迁移自旧 modules/functions.php + pages/message_*.php + pages/notice_*.php）：
 * 未读统计、列表/删除/已读、购买申请幂等锁与线下加课时（旧 grantCourseHours）、
 * 班级通知已读回执。SQL 与旧版逐条一致（tenantAnd = 旧 sqlTenantAnd）。
 */
final class MessageService
{
    public const MSG_TYPE_CLASS = 1;
    public const MSG_TYPE_HOMEWORK = 2;
    public const MSG_TYPE_SYSTEM = 3;
    public const MSG_TYPE_CHECKIN = 5;
    public const MSG_TYPE_RECHARGE = 6;
    public const MSG_TYPE_NEW_STUDENT = 7;
    public const MSG_TYPE_EXCHANGE = 8;

    private const ROLE_STUDENT = 1;
    private const ROLE_TEACHER = 2;
    private const ROLE_ADMIN = 3;
    private const RECORD_TYPE_RECHARGE = 2;

    private static function tenantAnd(string $alias = ''): string
    {
        $tid = TenantResolver::id();
        return $tid > 0 ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'tenant_id = ' . $tid : '';
    }

    // ---- 未读统计（旧 getUnreadMessageCount / getPendingPurchaseMessageCount / isPendingPurchaseMessage） ----

    public static function invalidateUnreadCache(): void
    {
        Session::forget('unread_message_count');
    }

    public static function unreadCount(int $uid): int
    {
        if ($uid <= 0) {
            return 0;
        }
        return (int)Db::scalar(
            "SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND (is_read = 0 OR (msg_type = ? AND extra_data IS NOT NULL AND extra_data <> ''))" . self::tenantAnd(),
            [$uid, self::MSG_TYPE_RECHARGE]
        );
    }

    public static function pendingCount(int $uid): int
    {
        if ($uid <= 0) {
            return 0;
        }
        try {
            return (int)Db::scalar(
                "SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND msg_type = ? AND extra_data IS NOT NULL AND extra_data <> ''" . self::tenantAnd(),
                [$uid, self::MSG_TYPE_RECHARGE]
            );
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function isPending(array $msg): bool
    {
        if ((int)($msg['msg_type'] ?? 0) !== self::MSG_TYPE_RECHARGE) {
            return false;
        }
        $extra = trim((string)($msg['extra_data'] ?? ''));
        return $extra !== '' && $extra !== 'null' && $extra !== '[]';
    }

    // ---- 消息列表（旧 pages/message_list.php L13-151） ----

    public static function messageTypes(): array
    {
        return [
            0 => '全部',
            self::MSG_TYPE_CLASS => '上课提醒',
            self::MSG_TYPE_HOMEWORK => '作业通知',
            self::MSG_TYPE_RECHARGE => '充值通知',
            self::MSG_TYPE_CHECKIN => '打卡提醒',
            self::MSG_TYPE_NEW_STUDENT => '新学生注册',
            self::MSG_TYPE_EXCHANGE => '商品兑换',
        ];
    }

    public static function typeIcon(int $type): array
    {
        $map = [
            0 => ['fa-solid fa-layer-group', 'c0'],
            self::MSG_TYPE_CLASS => ['fa-solid fa-calendar-day', 'c1'],
            self::MSG_TYPE_HOMEWORK => ['fa-solid fa-clipboard-check', 'c2'],
            self::MSG_TYPE_RECHARGE => ['fa-solid fa-coins', 'c3'],
            self::MSG_TYPE_CHECKIN => ['fa-solid fa-circle-check', 'c4'],
            self::MSG_TYPE_NEW_STUDENT => ['fa-solid fa-user-plus', 'c5'],
            self::MSG_TYPE_EXCHANGE => ['fa-solid fa-gift', 'c6'],
        ];
        return $map[$type] ?? ['fa-solid fa-bell', 'c0'];
    }

    /** 列表摘要：去日期、压缩标点、截断 42 字（旧 message_list.php L234-245） */
    public static function preview(string $content): string
    {
        $preview = trim(preg_replace('/\s+/u', ' ', $content) ?? '');
        $preview = preg_replace('/完成了打卡任务/u', '完成打卡', $preview) ?? $preview;
        $preview = preg_replace('/[，,]?\s*日期[:：]?\s*\d{4}[-.\/年]\d{1,2}[-.\/月]\d{1,2}日?/u', '', $preview) ?? $preview;
        $preview = preg_replace('/[，,。.、；;]+\s*(?=[（(])/u', '', $preview) ?? $preview;
        $preview = preg_replace('/[，,。.、；;]{2,}/u', '，', $preview) ?? $preview;
        $preview = preg_replace('/\s*[，,。.、；;]+$/u', '', $preview) ?? $preview;
        $preview = trim(preg_replace('/\s+/u', ' ', $preview) ?? '');
        return mb_strlen($preview) > 42 ? mb_substr($preview, 0, 42) . '…' : $preview;
    }

    public static function list(int $uid, int $type, int $page, int $perPage = 10): array
    {
        $where = 'receiver_id = ?';
        $params = [$uid];
        if ($type > 0) {
            $where .= ' AND msg_type = ?';
            $params[] = $type;
        }
        $total = (int)Db::scalar("SELECT COUNT(*) FROM messages WHERE {$where}" . self::tenantAnd(), $params);
        $offset = ($page - 1) * $perPage;
        $rows = Db::select(
            "SELECT m.*, u.real_name AS sender_name FROM messages m LEFT JOIN users u ON m.sender_id = u.id WHERE {$where}" . self::tenantAnd('m') . " ORDER BY m.is_read ASC, m.created_at DESC LIMIT {$offset}, {$perPage}",
            $params
        );
        return ['total' => $total, 'rows' => $rows, 'page' => $page, 'perPage' => $perPage];
    }

    public static function unreadCounts(int $uid): array
    {
        $out = [];
        foreach (array_keys(self::messageTypes()) as $type) {
            if ($type === 0) {
                continue;
            }
            if ($type === self::MSG_TYPE_RECHARGE) {
                $count = (int)Db::scalar(
                    "SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND msg_type = ? AND (is_read = 0 OR (extra_data IS NOT NULL AND extra_data <> ''))" . self::tenantAnd(),
                    [$uid, $type]
                );
            } else {
                $count = (int)Db::scalar(
                    "SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND msg_type = ? AND is_read = 0" . self::tenantAnd(),
                    [$uid, $type]
                );
            }
            if ($count > 0) {
                $out[$type] = $count;
            }
        }
        return $out;
    }

    /** 当前分类下可删除条数（保留「待确认购买」提醒） */
    public static function deletableCount(int $uid, int $type): int
    {
        $where = 'receiver_id = ? AND NOT (msg_type = ? AND extra_data IS NOT NULL AND extra_data <> \'\')' . self::tenantAnd();
        $params = [$uid, self::MSG_TYPE_RECHARGE];
        if ($type > 0) {
            $where .= ' AND msg_type = ?';
            $params[] = $type;
        }
        return (int)Db::scalar("SELECT COUNT(*) FROM messages WHERE {$where}", $params);
    }

    public static function markAllRead(int $uid, int $type): int
    {
        $where = 'receiver_id = ? AND is_read = 0';
        $params = [$uid];
        if ($type > 0) {
            $where .= ' AND msg_type = ?';
            $params[] = $type;
        }
        $n = Db::execute("UPDATE messages SET is_read = 1 WHERE {$where}", $params);
        self::invalidateUnreadCache();
        return $n;
    }

    public static function deleteAll(int $uid, int $type): int
    {
        $where = 'receiver_id = ? AND NOT (msg_type = ? AND extra_data IS NOT NULL AND extra_data <> \'\')' . self::tenantAnd();
        $params = [$uid, self::MSG_TYPE_RECHARGE];
        if ($type > 0) {
            $where .= ' AND msg_type = ?';
            $params[] = $type;
        }
        $n = Db::execute("DELETE FROM messages WHERE {$where}", $params);
        self::invalidateUnreadCache();
        return $n;
    }

    public static function deleteOne(int $uid, int $id): ?array
    {
        $owned = Db::first('SELECT id, is_read FROM messages WHERE id = ? AND receiver_id = ?' . self::tenantAnd(), [$id, $uid]);
        if (!$owned) {
            return null;
        }
        Db::execute('DELETE FROM messages WHERE id = ? AND receiver_id = ?', [$id, $uid]);
        if (empty($owned['is_read'])) {
            self::invalidateUnreadCache();
        }
        return $owned;
    }

    // ---- 消息详情（旧 pages/message_detail.php） ----

    public static function findForUser(int $id, int $uid): ?array
    {
        return Db::first('SELECT * FROM messages WHERE id = ? AND receiver_id = ?' . self::tenantAnd(), [$id, $uid]);
    }

    public static function markRead(int $id): void
    {
        Db::execute('UPDATE messages SET is_read = 1 WHERE id = ?', [$id]);
        self::invalidateUnreadCache();
    }

    public static function isStaff(): bool
    {
        return Auth::isUserLoggedIn() && in_array((int)Session::get('role', 0), [self::ROLE_TEACHER, self::ROLE_ADMIN], true);
    }

    public static function isAdmin(): bool
    {
        return Auth::isUserLoggedIn() && (int)Session::get('role', 0) === self::ROLE_ADMIN;
    }

    /** 调课申请记录（旧 message_detail.php L32-53，列已由 P10b 保证存在） */
    public static function classTimeRequest(array $extra, string $title, int $senderId): ?array
    {
        $isReq = ($extra['type'] ?? '') === 'class_time_request' || str_starts_with($title, '调课申请待确认');
        if (!$isReq || !self::isStaff()) {
            return null;
        }
        $sql = "SELECT sc.id, sc.class_time, sc.pending_class_time, sc.pending_class_time_at,
                       u.real_name AS student_name, c.name AS course_name
                FROM student_courses sc
                LEFT JOIN users u ON u.id = sc.student_id
                LEFT JOIN courses c ON c.id = sc.course_id WHERE ";
        $scId = (int)($extra['student_course_id'] ?? 0);
        if ($scId > 0) {
            return Db::first($sql . 'sc.id = ?' . self::tenantAnd('sc'), [$scId]);
        }
        return Db::first(
            $sql . 'sc.student_id = ? AND sc.pending_class_time IS NOT NULL' . self::tenantAnd('sc')
                . ' ORDER BY sc.pending_class_time_at DESC LIMIT 1',
            [$senderId]
        );
    }

    /** 旧 classTimeIdsLabel 等价：复用 P10b 已迁移的时段标签服务 */
    public static function timeLabel(mixed $value): string
    {
        return \Plugin\course\CourseStudentService::timeLabel($value);
    }

    /** 购买申请幂等锁：作废同一申请的全部待确认消息（旧 message_detail.php L100-129 / L189-217） */
    public static function claimPurchaseMessages(array $extra, int $messageId): array
    {
        $studentId = (int)($extra['student_id'] ?? 0);
        $courseId = (int)($extra['course_id'] ?? 0);
        $hours = (int)($extra['hours'] ?? $extra['lessons'] ?? 0);
        $requestId = trim((string)($extra['purchase_request_id'] ?? ''));
        $rows = Db::select(
            'SELECT id, extra_data FROM messages WHERE msg_type = ? AND extra_data IS NOT NULL AND extra_data <> \'\'' . self::tenantAnd(),
            [self::MSG_TYPE_RECHARGE]
        );
        $ids = [];
        foreach ($rows as $row) {
            $ed = json_decode((string)$row['extra_data'], true);
            if (!is_array($ed)) {
                continue;
            }
            $same = $requestId !== ''
                ? (string)($ed['purchase_request_id'] ?? '') === $requestId
                : ((int)($ed['student_id'] ?? 0) === $studentId
                    && (int)($ed['course_id'] ?? 0) === $courseId
                    && (int)($ed['hours'] ?? $ed['lessons'] ?? 0) === $hours
                    && ($ed['type'] ?? '') === ($extra['type'] ?? ''));
            if ($same) {
                $ids[] = (int)$row['id'];
            }
        }
        return in_array($messageId, $ids, true) ? $ids : [];
    }

    public static function claimClear(array $ids): void
    {
        foreach ($ids as $id) {
            Db::execute('UPDATE messages SET extra_data = NULL, is_read = 1 WHERE id = ?', [$id]);
        }
        self::invalidateUnreadCache();
    }

    /** 线下确认购买：旧 grantCourseHours() 的学生端可用子集（含推荐佣金结算） */
    public static function grantCourseHours(array $opts): array
    {
        $studentId = (int)($opts['student_id'] ?? 0);
        $courseId = (int)($opts['course_id'] ?? 0);
        $hours = (float)($opts['hours'] ?? 0);
        $amount = (float)($opts['amount'] ?? 0);
        $teacherId = (int)($opts['teacher_id'] ?? 0);
        $operatorId = (int)($opts['operator_id'] ?? 0);
        $remark = trim((string)($opts['remark'] ?? ''));
        $courseName = trim((string)($opts['course_name'] ?? ''));
        $notifyStudent = !array_key_exists('notify_student', $opts) || !empty($opts['notify_student']);
        $notifyTeacher = !array_key_exists('notify_teacher', $opts) || !empty($opts['notify_teacher']);
        $tenantId = TenantResolver::id();

        if ($studentId <= 0 || $courseId <= 0 || $hours <= 0) {
            return ['ok' => false, 'message' => '加课时参数不完整'];
        }
        if ($operatorId <= 0) {
            return ['ok' => false, 'message' => '缺少操作人'];
        }
        $student = Db::first('SELECT id, real_name, total_lessons, campus_id FROM users WHERE id = ? AND role = ?' . self::tenantAnd(), [$studentId, self::ROLE_STUDENT]);
        if (!$student) {
            return ['ok' => false, 'message' => '学生不存在'];
        }
        $course = Db::first('SELECT id, name, teacher_id FROM courses WHERE id = ?' . self::tenantAnd(), [$courseId]);
        if (!$course) {
            return ['ok' => false, 'message' => '课程不存在'];
        }
        if ($courseName === '') {
            $courseName = (string)$course['name'];
        }
        if ($teacherId <= 0) {
            $teacherId = (int)($course['teacher_id'] ?? 0);
        }
        if ($remark === '') {
            $remark = '购买课程：' . $courseName;
        }
        $now = date('Y-m-d H:i:s');
        $recordTeacherId = $teacherId > 0 ? $teacherId : $operatorId;

        try {
            Db::transaction(function () use (
                $studentId, $courseId, $hours, $amount, $teacherId, $operatorId, $remark,
                $courseName, $notifyStudent, $notifyTeacher, $tenantId, $now, $recordTeacherId,
                $student, $course
            ): void {
                Db::execute('UPDATE users SET total_lessons = ? WHERE id = ?', [(float)$student['total_lessons'] + $hours, $studentId]);
                Db::insert('course_records', [
                    'student_id' => $studentId,
                    'course_id' => $courseId,
                    'teacher_id' => $recordTeacherId,
                    'record_type' => self::RECORD_TYPE_RECHARGE,
                    'hours' => $hours,
                    'amount' => $amount,
                    'remark' => $remark,
                    'tenant_id' => $tenantId,
                    // 多校区隔离（阶段2 写入侧）：充值记录随学生校区（阶段3 收入统计按校区）
                    'campus_id' => (int)($student['campus_id'] ?? 0) ?: \Plugin\system\CampusScope::writeCampus(),
                    'created_at' => $now,
                ]);
                $existing = Db::first('SELECT id, teacher_id FROM student_courses WHERE student_id = ? AND course_id = ?' . self::tenantAnd(), [$studentId, $courseId]);
                if (!$existing) {
                    Db::insert('student_courses', [
                        'student_id' => $studentId,
                        'course_id' => $courseId,
                        'teacher_id' => $teacherId,
                        'tenant_id' => $tenantId,
                        // 多校区隔离（阶段2 写入侧）：报课关系随学生校区
                        'campus_id' => (int)($student['campus_id'] ?? 0) ?: \Plugin\system\CampusScope::writeCampus(),
                    ]);
                } elseif ($teacherId > 0 && (empty($existing['teacher_id']) || (int)$existing['teacher_id'] !== $teacherId)) {
                    Db::execute('UPDATE student_courses SET teacher_id = ? WHERE id = ?', [$teacherId, (int)$existing['id']]);
                }
                if ($notifyTeacher && $teacherId > 0 && $teacherId !== $operatorId) {
                    Db::insert('messages', [
                        'receiver_id' => $teacherId,
                        'sender_id' => $operatorId,
                        'title' => '您有新学生',
                        'content' => '学生【' . $student['real_name'] . '】已购买课程【' . $courseName . '】，共' . $hours . '节课，请查看。',
                        'msg_type' => self::MSG_TYPE_NEW_STUDENT,
                        'is_read' => 0,
                        'tenant_id' => $tenantId,
                        'created_at' => $now,
                    ]);
                }
                if ($notifyStudent) {
                    Db::insert('messages', [
                        'receiver_id' => $studentId,
                        'sender_id' => $operatorId,
                        'title' => '课程购买成功',
                        'content' => '您已成功购买课程【' . $courseName . '】，共' . $hours . '节课'
                            . ($amount > 0 ? '，实付金额¥' . number_format($amount) : '') . '。',
                        'msg_type' => self::MSG_TYPE_RECHARGE,
                        'is_read' => 0,
                        'extra_data' => null,
                        'tenant_id' => $tenantId,
                        'created_at' => $now,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '确认失败：' . $e->getMessage()];
        }

        // 旧 grantCourseHours 的推荐佣金结算（新框架已有等价服务）
        if ($amount > 0) {
            try {
                \Plugin\referral\services\ReferralService::processReferralCommission($studentId, $amount, $tenantId);
            } catch (\Throwable $e) {
                // 旧版 processReferralCommission 内部已容错；此处同样不影响加课时结果
            }
        }
        return ['ok' => true, 'message' => '课时已到账', 'student_name' => (string)$student['real_name'], 'course_name' => $courseName];
    }

    /** 课程默认老师（旧 message_detail.php L96-98） */
    public static function courseTeacher(int $courseId): int
    {
        $row = Db::first('SELECT teacher_id FROM courses WHERE id = ?' . self::tenantAnd(), [$courseId]);
        return (int)($row['teacher_id'] ?? 0);
    }

    /** 管理员拒绝购买申请：通知学生（旧 message_detail.php L219-236） */
    public static function rejectNotice(array $extra, int $operatorId, string $reason): void
    {
        $studentId = (int)($extra['student_id'] ?? 0);
        $hours = (int)($extra['hours'] ?? $extra['lessons'] ?? 0);
        $isRenewal = ($extra['type'] ?? '') === 'renewal';
        $label = $isRenewal
            ? (string)($extra['renewal_name'] ?? $extra['course_name'] ?? '课程')
            : (string)($extra['course_name'] ?? '课程');
        $content = '您申请购买的【' . $label . '】（' . $hours . ' 节）已被校区管理拒绝。';
        $content .= $reason !== '' ? '原因：' . $reason : '如有疑问请联系老师或管理员。';
        Db::insert('messages', [
            'receiver_id' => $studentId,
            'sender_id' => $operatorId,
            'title' => $isRenewal ? '续费包申请未通过' : '购课申请未通过',
            'content' => $content,
            'msg_type' => self::MSG_TYPE_RECHARGE,
            'is_read' => 0,
            'extra_data' => null,
            'tenant_id' => TenantResolver::id(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** 续费包确认成功通知（旧 message_detail.php L153-164） */
    public static function renewalNotice(array $extra, int $operatorId): void
    {
        Db::insert('messages', [
            'receiver_id' => (int)($extra['student_id'] ?? 0),
            'sender_id' => $operatorId,
            'title' => '续费包购买成功',
            'content' => '您申请购买的续费包【' . (string)($extra['renewal_name'] ?? '') . '】已确认，课程【'
                . (string)($extra['course_name'] ?? '') . '】增加' . (int)($extra['hours'] ?? $extra['lessons'] ?? 0) . '节课。',
            'msg_type' => self::MSG_TYPE_RECHARGE,
            'is_read' => 0,
            'extra_data' => null,
            'tenant_id' => TenantResolver::id(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // ---- 班级通知（旧 pages/notice_student.php + pages/notice_popup.php） ----

    public static function hasRecharge(int $studentId): bool
    {
        return (int)Db::scalar(
            'SELECT COUNT(*) FROM course_records WHERE student_id = ? AND record_type = ?' . self::tenantAnd(),
            [$studentId, self::RECORD_TYPE_RECHARGE]
        ) > 0;
    }

    /** 学生可见通知口径：本校 + 本租户总校广播 + 历史 campus_id=0 广播 */
    private static function noticeCampusAnd(string $alias, int $studentId): string
    {
        $cu = (int)Db::scalar('SELECT campus_id FROM users WHERE id = ?', [$studentId]);
        // 总校广播（总校长发布落 is_head 总校 ID）须送达全部分校学生；此处直接查总校，
        // 不经 CampusScope::writeCampus()（其在分校会话下返回本校，语义不同）
        $tid = TenantResolver::id();
        $head = (int)Db::scalar('SELECT id FROM tenant_campuses WHERE is_head = 1 AND status = 1'
            . ($tid > 0 ? ' AND tenant_id = ' . $tid : '') . ' LIMIT 1');
        $ors = "{$alias}.campus_id = 0 OR {$alias}.campus_id = {$cu}";
        if ($head > 0 && $head !== $cu) {
            $ors .= " OR {$alias}.campus_id = {$head}";
        }
        return " AND ({$ors})";
    }

    public static function notices(int $studentId): array
    {
        if (!self::hasRecharge($studentId)) {
            return [];
        }
        $cn = self::noticeCampusAnd('n', $studentId);
        return Db::select(
            "SELECT n.*, CASE WHEN r.id IS NOT NULL THEN 1 ELSE 0 END AS is_read, r.read_at
             FROM class_notices n
             LEFT JOIN notice_reads r ON n.id = r.notice_id AND r.student_id = ?
             WHERE n.status = 1" . self::tenantAnd('n') . "{$cn} ORDER BY n.is_top DESC, n.created_at DESC",
            [$studentId]
        );
    }

    public static function unreadNotices(int $studentId): array
    {
        if (!self::hasRecharge($studentId)) {
            return [];
        }
        $cn = self::noticeCampusAnd('n', $studentId);
        $rows = Db::select(
            "SELECT n.* FROM class_notices n WHERE n.status = 1 AND n.is_top = 1" . self::tenantAnd('n') . "{$cn}"
                . " AND NOT EXISTS (SELECT 1 FROM notice_reads nr WHERE nr.notice_id = n.id AND nr.student_id = ?" . self::tenantAnd('nr') . ")"
                . " ORDER BY n.created_at DESC",
            [$studentId]
        );
        // 旧版对 JSON 输出做 HTML 转义（防前端误用 innerHTML）
        foreach ($rows as $i => $row) {
            $rows[$i]['title'] = e((string)($row['title'] ?? ''));
            $rows[$i]['content'] = e((string)($row['content'] ?? ''));
        }
        return $rows;
    }

    public static function markNoticeRead(int $studentId, int $noticeId): void
    {
        if ($noticeId <= 0) {
            return;
        }
        $exists = Db::first(
            'SELECT id FROM notice_reads WHERE notice_id = ? AND student_id = ?' . self::tenantAnd(),
            [$noticeId, $studentId]
        );
        if (!$exists) {
            Db::insert('notice_reads', [
                'notice_id' => $noticeId,
                'student_id' => $studentId,
                'read_at' => date('Y-m-d H:i:s'),
                'tenant_id' => TenantResolver::id(),
            ]);
        }
    }
}
