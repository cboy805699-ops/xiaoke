<?php
declare(strict_types=1);

namespace Plugin\portal;

use App\Core\Db;

/**
 * 个人中心数据服务（P10d，迁移自旧 pages/user_center.php L54-115 的统计部分）。
 * 微信访客/绑定状态按决策移除；所有查询复用 P10dService::tenantAnd() 做租户隔离。
 */
final class UserCenterService
{
    private const RECORD_TYPE_RECHARGE = 2;

    /** 学生个人中心统计：用户行、剩余/购买/赠送课时、未读消息、待提交作业 */
    public static function studentStats(int $uid): array
    {
        $tenantAnd = P10dService::tenantAnd();
        $user = Db::first(
            "SELECT * FROM users WHERE id = ?{$tenantAnd} LIMIT 1",
            [$uid]
        ) ?? [];

        $remaining = PortalService::remainingHours($uid);

        // 购买课时只统计付费充值：排除「赠送课时」「推荐奖励」备注，避免重复计算
        $purchased = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records"
            . " WHERE student_id = ? AND record_type = ?"
            . " AND (remark IS NULL OR (remark NOT LIKE '%赠送课时%' AND remark NOT LIKE '%推荐奖励%'))"
            . $tenantAnd,
            [$uid, self::RECORD_TYPE_RECHARGE]
        );

        // 赠送课时 = 赠送课时 + 推荐奖励课时
        $gift = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records"
            . " WHERE student_id = ? AND record_type = ? AND remark LIKE '%赠送课时%'"
            . $tenantAnd,
            [$uid, self::RECORD_TYPE_RECHARGE]
        ) + (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records"
            . " WHERE student_id = ? AND record_type = ? AND remark LIKE '%推荐奖励%'"
            . $tenantAnd,
            [$uid, self::RECORD_TYPE_RECHARGE]
        );

        $unread = (int)Db::scalar(
            "SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0" . $tenantAnd,
            [$uid]
        );

        $pendingHomework = (int)Db::scalar(
            "SELECT COUNT(*) FROM homework_submissions WHERE student_id = ? AND status = 0" . $tenantAnd,
            [$uid]
        );

        return [
            'user' => $user,
            'remaining' => $remaining,
            'purchased' => $purchased,
            'gift' => $gift,
            'unread' => $unread,
            'pendingHomework' => $pendingHomework,
        ];
    }

    /** 身份文案：学生 / 老师 / 管理员 */
    public static function roleLabel(): string
    {
        if (P10dService::isStudent()) {
            return '学生';
        }
        if (P10dService::isTeacher()) {
            return '老师';
        }
        return '管理员';
    }
}
