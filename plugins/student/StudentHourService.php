<?php
declare(strict_types=1);

namespace Plugin\student;

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;

/**
 * 学员课时域服务（P11b 迁移自旧 modules/functions.php + pages/student_refund.php 等）。
 *
 * 收敛五处重复的 course_records 写法与 users.total_lessons 同步：
 *   - 赠课 / 取消赠课（旧 grantCourseHours / cancelAdminGiftHours）
 *   - 撤销充值（旧 revokeRechargeHours）
 *   - 退费结算（旧 pages/student_refund.php 两事务块）
 * remark 协议与旧版逐字一致（P11c 课时域 / P11d 核销域依赖）：
 *   购买课程：X（含教材费¥x）（应付¥y，实付¥z） / 赠送课时：… / 取消赠课 #<id>
 *   / 退费销课：… / 课程退费：… / 全部退费：…
 */
final class StudentHourService
{
    public const RECORD_TYPE_DEDUCT = 1;
    public const RECORD_TYPE_RECHARGE = 2;
    public const RECORD_TYPE_REFUND = 3;

    public const MSG_TYPE_SYSTEM = 3;
    public const MSG_TYPE_RECHARGE = 6;
    public const MSG_TYPE_NEW_STUDENT = 7;

    private const ROLE_STUDENT = 1;
    private const ROLE_TEACHER = 2;

    // ---------- flash（与旧 setFlashMessage/getFlashMessage 同 session 键，跨新旧互通） ----------

    public static function flashSet(string $type, string $message): void
    {
        \App\Auth\Session::set('flash', ['type' => $type, 'message' => $message]);
    }

    public static function flashGet(): ?array
    {
        $flash = \App\Auth\Session::get('flash');
        if ($flash === null) {
            return null;
        }
        \App\Auth\Session::forget('flash');
        return is_array($flash) ? $flash : null;
    }

    // ---------- 基础查询 ----------

    private static function tenantId(): int
    {
        return TenantResolver::id();
    }

    /** 旧 getStudentRemainingHours / getStudentTotalPurchased / getStudentTotalDeducted 合并版 */
    public static function hourStats(int $studentId): array
    {
        $tid = self::tenantId();
        $purchased = (float)Db::scalar(
            'SELECT COALESCE(SUM(hours),0) FROM course_records WHERE student_id=? AND record_type=? AND tenant_id=?',
            [$studentId, self::RECORD_TYPE_RECHARGE, $tid]
        );
        $deducted = (float)Db::scalar(
            'SELECT COALESCE(SUM(hours),0) FROM course_records WHERE student_id=? AND record_type=? AND tenant_id=?',
            [$studentId, self::RECORD_TYPE_DEDUCT, $tid]
        );
        return [
            'purchased' => $purchased,
            'deducted'  => $deducted,
            'remaining' => $purchased - $deducted,
        ];
    }

    /** 旧 getCourseRecords：课时流水（详情页展示用，新到旧排序） */
    public static function records(int $studentId, int $limit = 200): array
    {
        return Db::select(
            'SELECT cr.*, c.name AS course_name
             FROM course_records cr
             LEFT JOIN courses c ON c.id = cr.course_id
             WHERE cr.student_id = ? AND cr.tenant_id = ?
             ORDER BY cr.created_at DESC, cr.id DESC
             LIMIT ' . $limit,
            [$studentId, self::tenantId()]
        );
    }

    // ---------- remark 协议判定（旧 isAdminGiftRecord 等） ----------

    /** 管理员赠课记录：充值类型且备注以「赠送课时」开头 */
    public static function isGiftRecord(array $row): bool
    {
        return (int)($row['record_type'] ?? 0) === self::RECORD_TYPE_RECHARGE
            && str_starts_with((string)($row['remark'] ?? ''), '赠送课时');
    }

    /** 赠课池备注：含「赠送课时」或「推荐奖励」（旧 isGiftHoursRemark） */
    public static function isGiftLikeRemark(?string $remark): bool
    {
        $remark = (string)$remark;
        return $remark !== '' && (str_contains($remark, '赠送课时') || str_contains($remark, '推荐奖励'));
    }

    public static function giftCancelRemark(int $giftId): string
    {
        return '取消赠课 #' . $giftId;
    }

    public static function isGiftCancelRecord(array $row): bool
    {
        return (int)($row['record_type'] ?? 0) === self::RECORD_TYPE_DEDUCT
            && str_starts_with((string)($row['remark'] ?? ''), '取消赠课 #');
    }

    /** 旧 getCancelledGiftMap：gift 记录 id => true */
    public static function cancelledGiftMap(int $studentId, array $giftIds): array
    {
        $giftIds = array_values(array_unique(array_filter(array_map('intval', $giftIds))));
        if ($giftIds === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($giftIds), '?'));
        $remarks = array_map(static fn ($id) => self::giftCancelRemark($id), $giftIds);
        $rows = Db::select(
            "SELECT remark FROM course_records
             WHERE student_id = ? AND record_type = ? AND tenant_id = ? AND remark IN ({$ph})",
            array_merge([$studentId, self::RECORD_TYPE_DEDUCT, self::tenantId()], $remarks)
        );
        $map = [];
        foreach ($rows as $row) {
            if (preg_match('/取消赠课 #(\d+)/', (string)($row['remark'] ?? ''), $m)) {
                $map[(int)$m[1]] = true;
            }
        }
        return $map;
    }

    // ---------- 取消赠课（旧 cancelAdminGiftHours，事务） ----------

    public static function cancelGift(int $studentId, int $giftId): array
    {
        $tid = self::tenantId();
        $student = Db::first(
            'SELECT * FROM users WHERE id = ? AND role = ? AND tenant_id = ?',
            [$studentId, self::ROLE_STUDENT, $tid]
        );
        if (!$student) {
            return ['ok' => false, 'message' => '学生不存在'];
        }
        $gift = $giftId > 0 ? Db::first(
            'SELECT * FROM course_records WHERE id = ? AND student_id = ? AND tenant_id = ?',
            [$giftId, $studentId, $tid]
        ) : null;
        if (!$gift || !self::isGiftRecord($gift)) {
            return ['ok' => false, 'message' => '赠课记录不存在或不可取消'];
        }
        $already = Db::first(
            'SELECT id FROM course_records WHERE student_id = ? AND record_type = ? AND remark = ? AND tenant_id = ? LIMIT 1',
            [$studentId, self::RECORD_TYPE_DEDUCT, self::giftCancelRemark($giftId), $tid]
        );
        if ($already) {
            return ['ok' => false, 'message' => '该笔赠课已取消，请勿重复操作'];
        }
        $giftHours = (float)$gift['hours'];
        if ($giftHours <= 0) {
            return ['ok' => false, 'message' => '赠课课时无效，无法取消'];
        }
        // 赠课已被消耗就不能再取消（口径与旧版一致：hourBreakdown 的 gift 池）
        $giftRemaining = (float)(CourseStudentService::hourBreakdown($studentId)['gift'] ?? 0);
        if ($giftRemaining + 1e-9 < $giftHours) {
            return ['ok' => false, 'message' => '该笔赠课的课时已消耗（赠课剩余 ' . CourseStudentService::hours($giftRemaining) . ' 节），无法取消'];
        }

        try {
            Db::transaction(function () use ($studentId, $giftId, $gift, $giftHours, $tid, $student): void {
                $newTotal = max(0, (float)$student['total_lessons'] - $giftHours);
                Db::execute('UPDATE users SET total_lessons = ? WHERE id = ?', [$newTotal, $studentId]);
                Db::insert('course_records', [
                    'student_id' => $studentId,
                    'course_id'  => (int)($gift['course_id'] ?? 0),
                    'teacher_id' => (int)($gift['teacher_id'] ?? 0),
                    'record_type' => self::RECORD_TYPE_DEDUCT,
                    'hours'      => $giftHours,
                    'amount'     => 0,
                    'remark'     => self::giftCancelRemark($giftId),
                    'tenant_id'  => $tid,
                    // 多校区隔离（阶段2 写入侧）：记录归属学生所在校区
                    'campus_id'  => (int)($student['campus_id'] ?? 0),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                $courseName = '';
                $giftCourseId = (int)($gift['course_id'] ?? 0);
                if ($giftCourseId > 0) {
                    $c = Db::first('SELECT name FROM courses WHERE id = ? AND tenant_id = ?', [$giftCourseId, $tid]);
                    $courseName = (string)($c['name'] ?? '');
                }
                Db::insert('messages', [
                    'receiver_id' => $studentId,
                    'sender_id'   => 0,
                    'title'       => '取消赠课',
                    'content'     => '管理员取消了 ' . CourseStudentService::hours($giftHours) . ' 节赠送课时'
                        . ($courseName !== '' ? '（课程：' . $courseName . '）' : '') . '。',
                    'msg_type'    => self::MSG_TYPE_SYSTEM,
                    'is_read'     => 0,
                    'tenant_id'   => $tid,
                    'created_at'  => date('Y-m-d H:i:s'),
                ]);
            });
            return ['ok' => true, 'message' => '已取消赠课 ' . CourseStudentService::hours($giftHours) . ' 节，可重新赠送'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '取消赠课失败: ' . $e->getMessage()];
        }
    }

    // ---------- 撤销充值（旧 revokeRechargeHours，事务） ----------

    public static function revokeRecharge(int $studentId, int $recordId): array
    {
        $tid = self::tenantId();
        $record = $recordId > 0 ? Db::first(
            'SELECT * FROM course_records WHERE id = ? AND student_id = ? AND tenant_id = ? LIMIT 1',
            [$recordId, $studentId, $tid]
        ) : null;
        if (!$record) {
            return ['ok' => false, 'message' => '充值记录不存在'];
        }
        if ((int)($record['record_type'] ?? 0) !== self::RECORD_TYPE_RECHARGE) {
            return ['ok' => false, 'message' => '只能撤销充值记录'];
        }
        $remark = (string)($record['remark'] ?? '');
        if (self::isGiftLikeRemark($remark)) {
            return ['ok' => false, 'message' => '赠课类记录请使用「取消赠课」，不能按充值撤销'];
        }
        $hours = (float)$record['hours'];
        $courseId = (int)($record['course_id'] ?? 0);
        if ($studentId <= 0 || $hours <= 0) {
            return ['ok' => false, 'message' => '充值数据无效'];
        }
        $student = Db::first(
            'SELECT id, real_name FROM users WHERE id = ? AND role = ? AND tenant_id = ? LIMIT 1',
            [$studentId, self::ROLE_STUDENT, $tid]
        );
        if (!$student) {
            return ['ok' => false, 'message' => '学生不存在'];
        }

        // 首笔实付充值已产生推荐佣金时先拦截（旧版同款校验）
        try {
            $paidReferral = Db::first(
                'SELECT id FROM referrals WHERE referee_id = ? AND status = 2 LIMIT 1',
                [$studentId]
            );
            if ($paidReferral && (float)($record['amount'] ?? 0) > 0) {
                $firstPaid = Db::first(
                    'SELECT id FROM course_records WHERE student_id = ? AND record_type = ? AND amount > 0
                     ORDER BY created_at ASC, id ASC LIMIT 1',
                    [$studentId, self::RECORD_TYPE_RECHARGE]
                );
                if ($firstPaid && (int)$firstPaid['id'] === $recordId) {
                    return ['ok' => false, 'message' => '该充值已产生推荐佣金，请先在推荐管理中处理佣金后再撤销'];
                }
            }
        } catch (\Throwable $e) {
            // 推荐表异常时不拦截撤销（与旧版一致）
        }

        // 撤销后余额不能为负：先按课程口径（含赠课池，口径与退费一致），再按学生总口径
        $courseWhere = $courseId > 0 ? ' AND course_id = ' . $courseId : '';
        $coursePool = (float)Db::scalar(
            'SELECT COALESCE(SUM(hours),0) FROM course_records WHERE student_id=? AND record_type=? AND tenant_id=?' . $courseWhere,
            [$studentId, self::RECORD_TYPE_RECHARGE, $tid]
        );
        $courseDeducted = (float)Db::scalar(
            'SELECT COALESCE(SUM(hours),0) FROM course_records WHERE student_id=? AND record_type=? AND tenant_id=?' . $courseWhere,
            [$studentId, self::RECORD_TYPE_DEDUCT, $tid]
        );
        if (round($coursePool - $hours - $courseDeducted, 2) < 0) {
            return ['ok' => false, 'message' => '该充值的课时已被消耗，无法直接撤销，请通过学生退费处理'];
        }
        $allPool = (float)Db::scalar(
            'SELECT COALESCE(SUM(hours),0) FROM course_records WHERE student_id=? AND record_type=? AND tenant_id=?',
            [$studentId, self::RECORD_TYPE_RECHARGE, $tid]
        );
        $allDeducted = (float)Db::scalar(
            'SELECT COALESCE(SUM(hours),0) FROM course_records WHERE student_id=? AND record_type=? AND tenant_id=?',
            [$studentId, self::RECORD_TYPE_DEDUCT, $tid]
        );
        if (round($allPool - $hours - $allDeducted, 2) < 0) {
            return ['ok' => false, 'message' => '撤销后学生剩余课时不足（已有消课记录），请通过学生退费处理'];
        }

        $courseName = '课时充值';
        if ($courseId > 0) {
            $c = Db::first('SELECT name FROM courses WHERE id = ? AND tenant_id = ? LIMIT 1', [$courseId, $tid]);
            $courseName = (string)($c['name'] ?? '课程');
        }

        try {
            Db::transaction(function () use ($studentId, $recordId, $hours, $courseId, $courseName, $tid): void {
                $locked = Db::first('SELECT total_lessons FROM users WHERE id = ? AND tenant_id = ? FOR UPDATE', [$studentId, $tid]);
                $newTotal = max(0, (float)($locked['total_lessons'] ?? 0) - $hours);
                Db::execute('UPDATE users SET total_lessons = ? WHERE id = ?', [$newTotal, $studentId]);
                Db::execute('DELETE FROM course_records WHERE id = ?', [$recordId]);
                // 该课程已无任何课时记录时，一并移除学生-课程关联（旧版同款）
                if ($courseId > 0) {
                    $left = Db::first(
                        'SELECT id FROM course_records WHERE student_id = ? AND course_id = ? AND tenant_id = ? LIMIT 1',
                        [$studentId, $courseId, $tid]
                    );
                    if (!$left) {
                        Db::execute('DELETE FROM student_courses WHERE student_id = ? AND course_id = ? AND tenant_id = ?', [$studentId, $courseId, $tid]);
                    }
                }
                $remaining = self::hourStats($studentId)['remaining'];
                Db::insert('messages', [
                    'receiver_id' => $studentId,
                    'sender_id'   => 0,
                    'title'       => '充值已撤销',
                    'content'     => '您课程【' . $courseName . '】的一笔 ' . CourseStudentService::hours($hours)
                        . ' 节充值已被管理员撤销，课时已扣回。当前剩余 ' . CourseStudentService::hours($remaining) . ' 节。',
                    'msg_type'    => self::MSG_TYPE_SYSTEM,
                    'is_read'     => 0,
                    'tenant_id'   => $tid,
                    'created_at'  => date('Y-m-d H:i:s'),
                ]);
            });
            return ['ok' => true, 'message' => '已撤销充值 ' . CourseStudentService::hours($hours) . ' 节'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '撤销充值失败: ' . $e->getMessage()];
        }
    }

    // ---------- 退费结算（旧 pages/student_refund.php） ----------

    /**
     * 退费试算（与旧版逐式复刻）：
     * 可退 = 实付合计 − 课时单价 × 已消主课课时（不含取消赠课/退费清课）；教材费不退；
     * 课时单价 = (实付合计 − 教材费) / 购买课时；赠课清零不退钱。
     * @return array{details:list<array>, totalRefund:float, totalRemaining:float}
     */
    public static function refundPreview(int $studentId): array
    {
        $tid = self::tenantId();
        $purchaseRecords = Db::select(
            "SELECT cr.course_id, c.name AS course_name, c.price AS course_price,
                    cr.hours, cr.amount, cr.remark
             FROM course_records cr
             LEFT JOIN courses c ON cr.course_id = c.id
             WHERE cr.student_id = ? AND cr.record_type = ? AND cr.course_id > 0 AND cr.tenant_id = ?
               AND (cr.remark IS NULL OR (cr.remark NOT LIKE '%赠送课时%' AND cr.remark NOT LIKE '%推荐奖励%'))
             ORDER BY c.name",
            [$studentId, self::RECORD_TYPE_RECHARGE, $tid]
        );

        $purchaseMap = [];
        foreach ($purchaseRecords as $pr) {
            $cid = (int)$pr['course_id'];
            if (!isset($purchaseMap[$cid])) {
                $purchaseMap[$cid] = [
                    'course_name'  => (string)$pr['course_name'],
                    'course_price' => (float)$pr['course_price'],
                    'total_hours'  => 0.0,
                    'total_amount' => 0.0,
                    'material_fee' => 0.0,
                ];
            }
            $purchaseMap[$cid]['total_hours'] += (float)$pr['hours'];
            $purchaseMap[$cid]['total_amount'] += (float)$pr['amount'];
            if (preg_match('/含教材费¥\s*([\d,]+(?:\.\d+)?)/u', (string)$pr['remark'], $m)) {
                $purchaseMap[$cid]['material_fee'] += (float)str_replace(',', '', $m[1]);
            }
        }

        $courseDeductions = Db::select(
            "SELECT course_id, SUM(hours) AS deducted_hours,
                    COALESCE(SUM(CASE WHEN (remark IS NULL OR (remark NOT LIKE '取消赠课 #%' AND remark NOT LIKE '%退费%')) THEN hours ELSE 0 END), 0) AS lesson_hours,
                    COALESCE(SUM(CASE WHEN remark LIKE '%退费%' THEN hours ELSE 0 END), 0) AS refund_cleared_hours
             FROM course_records
             WHERE student_id = ? AND record_type = ? AND tenant_id = ?
             GROUP BY course_id",
            [$studentId, self::RECORD_TYPE_DEDUCT, $tid]
        );
        $deductionMap = $lessonMap = $clearedMap = [];
        foreach ($courseDeductions as $cd) {
            $cid = (int)$cd['course_id'];
            $deductionMap[$cid] = (float)$cd['deducted_hours'];
            $lessonMap[$cid] = (float)$cd['lesson_hours'];
            $clearedMap[$cid] = (float)$cd['refund_cleared_hours'];
        }

        $giftRows = Db::select(
            "SELECT course_id, SUM(hours) AS gift_hours
             FROM course_records
             WHERE student_id = ? AND record_type = ? AND tenant_id = ?
               AND (remark LIKE '%赠送课时%' OR remark LIKE '%推荐奖励%')
             GROUP BY course_id",
            [$studentId, self::RECORD_TYPE_RECHARGE, $tid]
        );
        $giftMap = [];
        foreach ($giftRows as $gr) {
            $giftMap[(int)$gr['course_id']] = (float)$gr['gift_hours'];
        }

        $details = [];
        $totalRefund = 0.0;
        $totalRemaining = 0.0;
        foreach ($purchaseMap as $courseId => $p) {
            $totalHours = $p['total_hours'];
            $totalAmount = round($p['total_amount'], 2);
            $materialFee = round($p['material_fee'], 2);
            $allDeducted = $deductionMap[$courseId] ?? 0.0;
            $lessonConsumed = $lessonMap[$courseId] ?? 0.0;
            $refundCleared = $clearedMap[$courseId] ?? 0.0;
            $giftHours = $giftMap[$courseId] ?? 0.0;
            $remainingHours = round(max(0, $totalHours + $giftHours - $allDeducted), 2);

            if ($totalHours > 0 && $totalAmount > 0) {
                $lessonPool = max(0, $totalAmount - $materialFee);
                $unitPrice = $lessonPool / $totalHours;
                $refundableHours = max(0, $totalHours - $lessonConsumed - $refundCleared);
                $courseRefund = round($unitPrice * $refundableHours, 2);
            } else {
                $unitPrice = max(0, $p['course_price']);
                $refundableHours = max(0, $totalHours - $lessonConsumed - $refundCleared);
                $courseRefund = 0.0;
            }

            if ($totalHours > 0 || $remainingHours > 0) {
                $details[] = [
                    'course_id'       => $courseId,
                    'course_name'     => $p['course_name'] ?: '未知课程',
                    'total_hours'     => $totalHours,
                    'total_amount'    => $totalAmount,
                    'material_fee'    => $materialFee,
                    'deducted_hours'  => $allDeducted,
                    'lesson_consumed' => $lessonConsumed,
                    'gift_hours'      => $giftHours,
                    'remaining_hours' => $remainingHours,
                    'refundable_hours' => $refundableHours,
                    'unit_price'      => $unitPrice,
                    'refund_amount'   => $courseRefund,
                ];
                $totalRefund += $courseRefund;
                $totalRemaining += $remainingHours;
            }
        }
        return ['details' => $details, 'totalRefund' => $totalRefund, 'totalRemaining' => $totalRemaining];
    }

    /** 单课退费（事务；remark 文案与旧版逐字一致） */
    public static function refundCourse(int $studentId, int $courseId, float $amount, string $remark): array
    {
        $tid = self::tenantId();
        $student = Db::first(
            'SELECT * FROM users WHERE id = ? AND role = ? AND tenant_id = ?',
            [$studentId, self::ROLE_STUDENT, $tid]
        );
        if (!$student) {
            return ['ok' => false, 'message' => '学生不存在'];
        }
        $preview = self::refundPreview($studentId);
        $target = null;
        foreach ($preview['details'] as $rd) {
            if ((int)$rd['course_id'] === $courseId) {
                $target = $rd;
                break;
            }
        }
        if ($target === null) {
            return ['ok' => false, 'message' => '课程不存在或无剩余课时'];
        }
        if ((int)$student['status'] === 0) {
            return ['ok' => false, 'message' => '该学生已被禁用'];
        }
        if ($amount < 0) {
            return ['ok' => false, 'message' => '退费金额不能为负数'];
        }
        if ($amount > $target['refund_amount']) {
            return ['ok' => false, 'message' => '退费金额不能超过应退金额上限 ¥' . number_format($target['refund_amount'])];
        }
        $remaining = (float)$target['remaining_hours'];
        try {
            Db::transaction(function () use ($studentId, $courseId, $amount, $remark, $target, $remaining, $tid, $student): void {
                if ($remaining > 0) {
                    Db::insert('course_records', [
                        'student_id' => $studentId,
                        'course_id'  => $courseId,
                        'teacher_id' => 0,
                        'record_type' => self::RECORD_TYPE_DEDUCT,
                        'hours'      => $remaining,
                        'amount'     => 0,
                        'remark'     => '退费销课：退课程【' . $target['course_name'] . '】，清空剩余 ' . $remaining . ' 课时',
                        'tenant_id'  => $tid,
                        // 多校区隔离（阶段2 写入侧）：记录归属学生所在校区
                        'campus_id'  => (int)($student['campus_id'] ?? 0),
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }
                Db::insert('course_records', [
                    'student_id' => $studentId,
                    'course_id'  => $courseId,
                    'teacher_id' => 0,
                    'record_type' => self::RECORD_TYPE_REFUND,
                    'hours'      => 0,
                    'amount'     => $amount,
                    'remark'     => '课程退费：' . $target['course_name'] . ($remark !== '' ? ' - ' . $remark : '') . '，退回金额 ¥' . number_format($amount),
                    'tenant_id'  => $tid,
                    'campus_id'  => (int)($student['campus_id'] ?? 0),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                Db::execute('DELETE FROM student_courses WHERE student_id = ? AND course_id = ?', [$studentId, $courseId]);
                if ($remaining > 0) {
                    $cur = (float)Db::scalar('SELECT total_lessons FROM users WHERE id = ? AND tenant_id = ?', [$studentId, $tid]);
                    Db::execute('UPDATE users SET total_lessons = ? WHERE id = ?', [max(0, $cur - $remaining), $studentId]);
                }
                Db::insert('messages', [
                    'receiver_id' => $studentId,
                    'sender_id'   => 0,
                    'title'       => '课程退费通知',
                    'content'     => '您已退课程【' . $target['course_name'] . '】' . ($amount > 0 ? '，退费金额 ¥' . number_format($amount) : '') . '。',
                    'msg_type'    => self::MSG_TYPE_SYSTEM,
                    'is_read'     => 0,
                    'tenant_id'   => $tid,
                    'created_at'  => date('Y-m-d H:i:s'),
                ]);
            });
            return ['ok' => true, 'message' => '已成功退课程【' . $target['course_name'] . '】，退费 ¥' . number_format($amount)];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '退费失败: ' . $e->getMessage()];
        }
    }

    /** 全部退费（事务；清剩余、禁用账户） */
    public static function refundAll(int $studentId, float $amount, string $remark): array
    {
        $tid = self::tenantId();
        $student = Db::first(
            'SELECT * FROM users WHERE id = ? AND role = ? AND tenant_id = ?',
            [$studentId, self::ROLE_STUDENT, $tid]
        );
        if (!$student) {
            return ['ok' => false, 'message' => '学生不存在'];
        }
        $preview = self::refundPreview($studentId);
        if ($amount < 0) {
            return ['ok' => false, 'message' => '退费金额不能为负数'];
        }
        if ($amount > $preview['totalRefund']) {
            return ['ok' => false, 'message' => '退费金额不能超过应退金额上限 ¥' . number_format($preview['totalRefund'])];
        }
        if ((int)$student['status'] === 0) {
            return ['ok' => false, 'message' => '该学生已被禁用，无需重复退费'];
        }
        $totalRemaining = $preview['totalRemaining'];
        try {
            Db::transaction(function () use ($studentId, $amount, $remark, $totalRemaining, $tid, $student): void {
                if ($totalRemaining > 0) {
                    Db::insert('course_records', [
                        'student_id' => $studentId,
                        'course_id'  => 0,
                        'teacher_id' => 0,
                        'record_type' => self::RECORD_TYPE_DEDUCT,
                        'hours'      => $totalRemaining,
                        'amount'     => 0,
                        'remark'     => '退费销课：学生退费，清空剩余 ' . $totalRemaining . ' 课时',
                        'tenant_id'  => $tid,
                        // 多校区隔离（阶段2 写入侧）：记录归属学生所在校区
                        'campus_id'  => (int)($student['campus_id'] ?? 0),
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    Db::execute('UPDATE users SET total_lessons = 0 WHERE id = ?', [$studentId]);
                }
                Db::insert('course_records', [
                    'student_id' => $studentId,
                    'course_id'  => 0,
                    'teacher_id' => 0,
                    'record_type' => self::RECORD_TYPE_REFUND,
                    'hours'      => 0,
                    'amount'     => $amount,
                    'remark'     => '全部退费：' . ($remark !== '' ? $remark : '学生退费') . '，退回金额 ¥' . number_format($amount),
                    'tenant_id'  => $tid,
                    'campus_id'  => (int)($student['campus_id'] ?? 0),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                Db::execute('UPDATE users SET status = 0 WHERE id = ?', [$studentId]);
                Db::insert('messages', [
                    'receiver_id' => $studentId,
                    'sender_id'   => 0,
                    'title'       => '退费通知',
                    'content'     => '您的账户已办理退费' . ($amount > 0 ? '，退费金额 ¥' . number_format($amount) : '') . '。账户已被禁用，如有疑问请联系管理员。',
                    'msg_type'    => self::MSG_TYPE_SYSTEM,
                    'is_read'     => 0,
                    'tenant_id'   => $tid,
                    'created_at'  => date('Y-m-d H:i:s'),
                ]);
            });
            return ['ok' => true, 'message' => '已成功为学生 ' . $student['real_name'] . ' 办理全部退费 ¥' . number_format($amount) . '，账户已禁用'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '退费失败: ' . $e->getMessage()];
        }
    }

    // ---------- 套餐人数限额（旧 PlanLimits 学生席等价） ----------

    /** 与旧 PlanLimits::canCreateStudent 一致：max>=9999 视为不限 */
    public static function canRestoreStudent(): bool
    {
        $tid = self::tenantId();
        if ($tid <= 0) {
            return false;
        }
        $tenant = Db::first('SELECT max_students FROM tenants WHERE id = ?', [$tid]);
        $max = (int)($tenant['max_students'] ?? 50);
        if ($max >= 9999) {
            return true;
        }
        $current = (int)Db::scalar(
            'SELECT COUNT(*) FROM users WHERE tenant_id = ? AND role = ? AND status = 1',
            [$tid, self::ROLE_STUDENT]
        );
        return $current < $max;
    }

    public static function studentLimitMessage(): string
    {
        $tid = self::tenantId();
        $tenant = $tid > 0 ? Db::first('SELECT max_students FROM tenants WHERE id = ?', [$tid]) : null;
        $max = (int)($tenant['max_students'] ?? 50);
        $current = (int)Db::scalar(
            'SELECT COUNT(*) FROM users WHERE tenant_id = ? AND role = ? AND status = 1',
            [$tid, self::ROLE_STUDENT]
        );
        return '学生人数已达套餐上限（' . $current . '/' . $max . '），请升级套餐或停用闲置账号后再添加';
    }

    // ---------- 回收站批量操作（旧 student_trash / student_destroy，保持旧删表范围） ----------

    /** 清空回收站：逐学员删 9 张关联表后整体删 users（旧版无事务、最终删 users 不带租户条件，等价保留） */
    public static function emptyTrash(): int
    {
        $tid = self::tenantId();
        $rows = Db::select(
            'SELECT id FROM users WHERE role = ? AND status = -1 AND tenant_id = ?',
            [self::ROLE_STUDENT, $tid]
        );
        foreach ($rows as $row) {
            $sid = (int)$row['id'];
            Db::execute('DELETE FROM student_courses WHERE student_id = ?', [$sid]);
            Db::execute('DELETE FROM course_records WHERE student_id = ?', [$sid]);
            Db::execute('DELETE FROM messages WHERE receiver_id = ? OR sender_id = ?', [$sid, $sid]);
            Db::execute('DELETE FROM homework_submissions WHERE student_id = ?', [$sid]);
            Db::execute('DELETE FROM student_points WHERE student_id = ?', [$sid]);
            Db::execute('DELETE FROM video_progress WHERE student_id = ?', [$sid]);
            Db::execute('DELETE FROM checkin_records WHERE student_id = ?', [$sid]);
            Db::execute('DELETE FROM notice_reads WHERE student_id = ?', [$sid]);
            Db::execute('DELETE FROM referrals WHERE referee_id = ?', [$sid]);
        }
        Db::execute('DELETE FROM users WHERE role = ? AND status = -1', [self::ROLE_STUDENT]);
        return count($rows);
    }

    /** 彻底删除单个回收站学员（旧版只删 4 表，等价保留） */
    public static function destroyStudent(int $studentId): bool
    {
        $tid = self::tenantId();
        $student = Db::first(
            'SELECT id FROM users WHERE id = ? AND role = ? AND status = -1 AND tenant_id = ?',
            [$studentId, self::ROLE_STUDENT, $tid]
        );
        if (!$student) {
            return false;
        }
        Db::execute('DELETE FROM student_courses WHERE student_id = ?', [$studentId]);
        Db::execute('DELETE FROM course_records WHERE student_id = ?', [$studentId]);
        Db::execute('DELETE FROM messages WHERE receiver_id = ?', [$studentId]);
        Db::execute('DELETE FROM users WHERE id = ?', [$studentId]);
        return true;
    }

    // ---------- 分配老师（旧 assign_teachers round-robin，新增事务包裹） ----------

    /** @return array{message:string, results:list<array{student:string,teacher:string}>} */
    public static function assignTeachers(): array
    {
        $tid = self::tenantId();
        $teachers = Db::select(
            'SELECT id, real_name FROM users WHERE role = ? AND status = 1 AND tenant_id = ?',
            [self::ROLE_TEACHER, $tid]
        );
        $students = Db::select(
            'SELECT id, real_name FROM users WHERE role = ? AND status = 1 AND (teacher_id IS NULL OR teacher_id = 0) AND tenant_id = ?',
            [self::ROLE_STUDENT, $tid]
        );
        $results = [];
        if (count($teachers) < 1) {
            return ['message' => '没有可用的老师', 'results' => $results];
        }
        if ($students === []) {
            return ['message' => '没有学生需要分配', 'results' => $results];
        }
        $teacherIds = array_map(static fn ($t) => (int)$t['id'], $teachers);
        $teacherNames = [];
        foreach ($teachers as $t) {
            $teacherNames[(int)$t['id']] = (string)$t['real_name'];
        }
        $count = count($teacherIds);
        Db::transaction(function () use ($students, $teacherIds, $teacherNames, $count, &$results): void {
            foreach ($students as $i => $student) {
                $teacherId = $teacherIds[$i % $count];
                Db::execute('UPDATE users SET teacher_id = ? WHERE id = ?', [$teacherId, (int)$student['id']]);
                Db::execute('UPDATE student_courses SET teacher_id = ? WHERE student_id = ?', [$teacherId, (int)$student['id']]);
                $results[] = ['student' => (string)$student['real_name'], 'teacher' => $teacherNames[$teacherId]];
            }
        });
        return ['message' => '分配完成！共分配 ' . count($results) . ' 个学生', 'results' => $results];
    }

    // ---------- 站内提醒（旧 student_send_reminder） ----------

    public static function sendReminder(int $studentId, string $title, string $content): void
    {
        Db::insert('messages', [
            'receiver_id' => $studentId,
            'sender_id'   => 0,
            'title'       => $title,
            'content'     => $content,
            'msg_type'    => self::MSG_TYPE_SYSTEM,
            'is_read'     => 0,
            'tenant_id'   => self::tenantId(),
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }
}
