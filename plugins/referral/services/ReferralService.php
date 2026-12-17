<?php
declare(strict_types=1);

namespace Plugin\referral\services;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 推荐佣金结算引擎（迁移自旧 modules/referral_helper.php，业务规则逐条对照）：
 *   - 结算入口 processReferralCommission：被推荐人「首次缴费」时触发，
 *     referrals 状态 1(已注册) → 2(已缴费) 单向门，每个被推荐人只结算一次；
 *   - 推广人推荐（referrals.promoter_id>0）→ promoter_commissions + promoters 累计（线下核销）；
 *   - 学生/老师推荐（referrals.referrer_id>0）→ commissions + users.commission_balance/total_lessons，
 *     课时奖励同时写 course_records（record_type=2 充值，备注「推荐奖励课时」）+ 站内信；
 *   - 佣金类型：1 固定金额（元）、2 按比例（%）、3 课时奖励（节）。
 *
 * 与旧版的两处刻意差异（文档 CHANGES-P7 已记录）：
 *   - 旧版 processStudentCommission 查 commission_settings 未拼租户条件（fetch 不自动限租户，
 *     多租户下可能取到他租户规则，属旧版疏漏），此处补 tenant_id 条件；
 *   - 旧版依赖 db 层 insert/update 自动附加 tenant_id，此处显式传参，落库结果一致。
 */
final class ReferralService
{
    /** 佣金类型（旧 COMMISSION_TYPE_*，modules/config.php:166-168） */
    public const TYPE_FIXED = 1;
    public const TYPE_PERCENT = 2;
    public const TYPE_LESSONS = 3;

    /** 推荐关系状态（旧 REFERRAL_STATUS_*） */
    public const REF_REGISTERED = 1;
    public const REF_PAID = 2;

    public const MSG_TYPE_RECHARGE = 6;   // 旧 MSG_TYPE_RECHARGE
    public const RECORD_TYPE_RECHARGE = 2; // 旧 RECORD_TYPE_RECHARGE

    /**
     * 佣金结算总入口：被推荐人缴费成功后调用（旧 processReferralCommission）。
     * 只处理 status=1（已注册未缴费）的推荐关系；无记录直接返回。
     */
    public static function processReferralCommission(int $studentId, float $amount, int $tenantId): void
    {
        $referral = Db::first(
            'SELECT * FROM referrals WHERE referee_id = ? AND status = ?',
            [$studentId, self::REF_REGISTERED]
        );
        if ($referral === null) {
            return;
        }

        Db::update(
            'referrals',
            ['status' => self::REF_PAID, 'amount' => $amount],
            'id = ? AND tenant_id = ?',
            [(int)$referral['id'], $tenantId]
        );

        if (!empty($referral['promoter_id'])) {
            self::processPromoterCommission((int)$referral['promoter_id'], (int)$referral['id'], $amount, $tenantId);
        } elseif (!empty($referral['referrer_id'])) {
            self::processStudentCommission((int)$referral['referrer_id'], (int)$referral['id'], $amount, (int)$referral['referrer_role'], $tenantId);
        }
    }

    /** 推广人佣金（旧 processPromoterCommission）：规则存在 promoters 表内嵌字段 */
    private static function processPromoterCommission(int $promoterId, int $referralId, float $amount, int $tenantId): void
    {
        $promoter = Db::first('SELECT * FROM promoters WHERE id = ?', [$promoterId]);
        if ($promoter === null) {
            return;
        }

        $commissionAmount = 0.0;
        $commissionLessons = 0;
        switch ((int)$promoter['commission_type']) {
            case self::TYPE_FIXED:
                $commissionAmount = (float)$promoter['commission_value'];
                break;
            case self::TYPE_PERCENT:
                $commissionAmount = $amount * (float)$promoter['commission_value'] / 100;
                break;
            case self::TYPE_LESSONS:
                $commissionLessons = (int)$promoter['commission_lessons'];
                break;
        }

        Db::insert('promoter_commissions', [
            'promoter_id' => $promoterId,
            'referral_id' => $referralId,
            'amount' => $commissionAmount,
            'lessons' => $commissionLessons,
            'type' => (int)$promoter['commission_type'],
            'status' => 1,
            'settled_at' => date('Y-m-d H:i:s'),
            'tenant_id' => $tenantId,
        ]);

        if ($commissionAmount > 0) {
            Db::execute(
                'UPDATE promoters SET total_commission = total_commission + ?, paid_referrals = paid_referrals + 1 WHERE id = ? AND tenant_id = ?',
                [$commissionAmount, $promoterId, $tenantId]
            );
        }
        if ($commissionLessons > 0) {
            Db::execute(
                'UPDATE promoters SET total_lessons = total_lessons + ?, paid_referrals = paid_referrals + 1 WHERE id = ? AND tenant_id = ?',
                [$commissionLessons, $promoterId, $tenantId]
            );
        }
        if ($commissionAmount == 0 && $commissionLessons == 0) {
            Db::execute(
                'UPDATE promoters SET paid_referrals = paid_referrals + 1 WHERE id = ? AND tenant_id = ?',
                [$promoterId, $tenantId]
            );
        }
    }

    /** 学生/老师佣金（旧 processStudentCommission）：规则按推荐人角色取 commission_settings */
    private static function processStudentCommission(int $referrerId, int $referralId, float $amount, int $referrerRole, int $tenantId): void
    {
        $setting = Db::first(
            'SELECT * FROM commission_settings WHERE role_type = ? AND tenant_id = ?',
            [$referrerRole, $tenantId]
        );
        if ($setting === null) {
            return;
        }

        $commissionAmount = 0.0;
        $commissionLessons = 0;
        switch ((int)$setting['commission_type']) {
            case self::TYPE_FIXED:
                $commissionAmount = (float)$setting['commission_value'];
                break;
            case self::TYPE_PERCENT:
                $commissionAmount = $amount * (float)$setting['commission_value'] / 100;
                break;
            case self::TYPE_LESSONS:
                $commissionLessons = (int)($setting['commission_lessons'] ?? 0);
                break;
        }

        $referralInfo = Db::first(
            'SELECT r.referee_id, u.real_name FROM referrals r LEFT JOIN users u ON r.referee_id = u.id WHERE r.id = ?',
            [$referralId]
        );
        $refereeName = (string)($referralInfo['real_name'] ?? '新用户');

        Db::insert('commissions', [
            'referrer_id' => $referrerId,
            'referral_id' => $referralId,
            'amount' => $commissionAmount,
            'lessons' => $commissionLessons,
            'type' => (int)$setting['commission_type'],
            'status' => 1,
            'settled_at' => date('Y-m-d H:i:s'),
            'tenant_id' => $tenantId,
        ]);

        if ($commissionAmount > 0) {
            Db::execute(
                'UPDATE users SET commission_balance = commission_balance + ? WHERE id = ?',
                [$commissionAmount, $referrerId]
            );
            self::notify($referrerId, '推荐奖励',
                '您推荐的用户 ' . $refereeName . ' 已成功缴费，您获得 +¥' . number_format($commissionAmount) . ' 推荐奖励。',
                $tenantId);
        }

        if ($commissionLessons > 0) {
            Db::execute('UPDATE users SET total_lessons = total_lessons + ? WHERE id = ?', [$commissionLessons, $referrerId]);

            // 奖励课时挂到推荐人唯一报名的课程；报名了多个课或未报名时保持 0，避免挂错（与旧版一致）
            $rewardCourseId = 0;
            $enrolledCourses = Db::select(
                'SELECT DISTINCT sc.course_id FROM student_courses sc WHERE sc.student_id = ? AND sc.course_id > 0',
                [$referrerId]
            );
            if (count($enrolledCourses) === 1) {
                $rewardCourseId = (int)$enrolledCourses[0]['course_id'];
            }

            Db::insert('course_records', [
                'student_id' => $referrerId,
                'course_id' => $rewardCourseId,
                'teacher_id' => 0,
                'hours' => $commissionLessons,
                'amount' => 0,
                'record_type' => self::RECORD_TYPE_RECHARGE,
                'remark' => '推荐奖励课时',
                'tenant_id' => $tenantId,
                // 多校区隔离（阶段2 写入侧）：奖励课时归属推荐人所在校区
                'campus_id' => (int)(Db::scalar('SELECT campus_id FROM users WHERE id = ?', [$referrerId]) ?? 0) ?: \Plugin\system\CampusScope::writeCampus(),
            ]);

            self::notify($referrerId, '推荐奖励',
                '您推荐的用户 ' . $refereeName . ' 已成功缴费，您获得 +' . $commissionLessons . ' 节课时奖励。',
                $tenantId);
        }
    }

    /** 站内信（msg_type=6，旧版走 db 层自动附加 tenant_id，此处显式传） */
    private static function notify(int $receiverId, string $title, string $content, int $tenantId): void
    {
        Db::insert('messages', [
            'sender_id' => 0,
            'receiver_id' => $receiverId,
            'title' => $title,
            'content' => $content,
            'msg_type' => self::MSG_TYPE_RECHARGE,
            'is_read' => 0,
            'tenant_id' => $tenantId,
        ]);
    }

    /** 生成用户推荐码（旧 generateReferralCode，modules/functions.php:3498）：8 位大写，全局查重 */
    public static function generateReferralCode(int $userId): string
    {
        for ($i = 0; $i < 5; $i++) {
            $code = strtoupper(substr(md5((string)($userId . time() . uniqid('', true))), 0, 8));
            $exists = Db::scalar('SELECT COUNT(*) FROM users WHERE referral_code = ?', [$code]);
            if ((int)$exists === 0) {
                return $code;
            }
        }
        return strtoupper(substr(md5((string)uniqid('', true)), 0, 8));
    }

    /** 推荐注册链接（旧版逻辑：index.php?action=register&code=…，注册页仍走旧站） */
    public static function referralLink(string $code): string
    {
        return TenantResolver::legacyUrl('register', ['code' => $code]);
    }

    /** 推荐二维码外链（旧 getReferralQrImageUrl 同款 qrserver 服务） */
    public static function qrUrl(string $link, int $size = 280): string
    {
        return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . rawurlencode($link);
    }
}
