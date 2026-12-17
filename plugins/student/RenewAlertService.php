<?php
declare(strict_types=1);

namespace Plugin\student;

use App\Core\Db;

/**
 * 续费预警服务（2026-12-16 运营总监评估 P0-2）。
 *
 * 双口径（阈值可传参）：
 *  A 低余额：课程维度余额 ≤ hoursThreshold（默认 5 次）；
 *  B 快耗尽：余额 ÷ 周均消课（近 28 天消课 ÷ 4）≤ weeksThreshold（默认 2 周）。
 *
 * 口径：余额一律重放 course_records（充 type=2 加、消 type=1 减、退 type=3 减），
 * 不拆 users.total_lessons（赠课扣减会改写该字段）；消课排除「取消赠课 #」「含退费」备注。
 */
final class RenewAlertService
{
    private const CONSUMED_COND = "(remark IS NULL OR (remark NOT LIKE '取消赠课 #%' AND remark NOT LIKE '%退费%'))";

    public const DEFAULT_BALANCE = 5;
    public const DEFAULT_WEEKS = 2;

    /**
     * 租户级预警阈值（system_settings KV 持久化，2026-12-17 校长需求「阈值自己填」）。
     * 未配置或缺省回落 5 次 / 2 周（与旧默认一致）。预设档与自定义输入统一走 saveThresholds。
     */
    public static function thresholds(): array
    {
        $b = (int)\Plugin\course\CourseRecordService::getSetting('renew_alert_balance', '');
        $w = (int)\Plugin\course\CourseRecordService::getSetting('renew_alert_weeks', '');
        return [
            'balance' => $b > 0 ? $b : self::DEFAULT_BALANCE,
            'weeks' => $w > 0 ? $w : self::DEFAULT_WEEKS,
        ];
    }

    /** 保存预警阈值：余额 1~99 次、窗口 1~12 周；返回错误文案，''=成功（0 会被读取端回落默认值，故不允许） */
    public static function saveThresholds(int $balance, int $weeks): string
    {
        if ($balance < 1 || $balance > 99) {
            return '余额阈值应在 1~99 次';
        }
        if ($weeks < 1 || $weeks > 12) {
            return '耗尽窗口应在 1~12 周';
        }
        \Plugin\course\CourseRecordService::setSetting('renew_alert_balance', (string)$balance);
        \Plugin\course\CourseRecordService::setSetting('renew_alert_weeks', (string)$weeks);
        return '';
    }

    /** @return array{rows:array,balance_threshold:float,weeks_threshold:float} */
    public static function alerts(float $hoursThreshold = 5.0, float $weeksThreshold = 2.0): array
    {
        // ① 课程维度余额（一次聚合重放）
        $balances = [];
        foreach (Db::select(
            'SELECT cr.student_id, cr.course_id,
                    COALESCE(SUM(CASE cr.record_type
                        WHEN 2 THEN cr.hours
                        WHEN 3 THEN -cr.hours
                        ELSE -cr.hours END), 0) AS bal
             FROM course_records cr
             WHERE cr.record_type IN (1, 2, 3)' . \Plugin\system\SystemService::tenantAnd('cr')
            . \Plugin\system\CampusScope::and('cr') . '
             GROUP BY cr.student_id, cr.course_id',
            []
        ) as $r) {
            $balances[(int)$r['student_id'] . '_' . (int)$r['course_id']] = (float)$r['bal'];
        }

        // ② 近 28 天周均消课（分母基数，防“一周上 1 次”误报快耗尽）
        $weekly = [];
        foreach (Db::select(
            'SELECT cr.student_id, cr.course_id, COALESCE(SUM(cr.hours), 0) AS h
             FROM course_records cr
             WHERE cr.record_type = 1 AND ' . self::CONSUMED_COND . '
               AND cr.created_at >= DATE_SUB(NOW(), INTERVAL 28 DAY)'
            . \Plugin\system\SystemService::tenantAnd('cr')
            . \Plugin\system\CampusScope::and('cr') . '
             GROUP BY cr.student_id, cr.course_id',
            []
        ) as $r) {
            $weekly[(int)$r['student_id'] . '_' . (int)$r['course_id']] = (float)$r['h'] / 4.0;
        }

        // ③ 学员与课程名（仅正式学员）
        $students = [];
        foreach (Db::select(
            "SELECT u.id, u.real_name, u.phone FROM users u
             WHERE u.role = 1 AND u.deleted_at IS NULL
               AND (u.username IS NULL OR u.username = '' OR LEFT(u.username, 3) <> 'wx_')"
            . \Plugin\system\SystemService::tenantAnd('u')
            . \Plugin\system\CampusScope::and('u'),
            []
        ) as $u) {
            $students[(int)$u['id']] = $u;
        }
        $courses = [];
        foreach (Db::select(
            'SELECT id, name FROM courses WHERE 1=1' . \Plugin\system\SystemService::tenantAnd()
            . \Plugin\system\CampusScope::and(),
            []
        ) as $c) {
            $courses[(int)$c['id']] = (string)$c['name'];
        }

        $rows = [];
        foreach ($balances as $key => $bal) {
            [$sid, $cid] = array_map('intval', explode('_', $key));
            if (!isset($students[$sid])) {
                continue;
            }
            $avg = $weekly[$key] ?? 0.0;
            $weeksLeft = $avg > 0 ? $bal / $avg : null;
            $low = $bal <= $hoursThreshold;
            $fast = $weeksLeft !== null && $weeksLeft <= $weeksThreshold;
            if (!$low && !$fast) {
                continue;
            }
            $rows[] = [
                'student_id' => $sid,
                'student_name' => (string)$students[$sid]['real_name'],
                'phone' => (string)($students[$sid]['phone'] ?? ''),
                'course_id' => $cid,
                'course_name' => $courses[$cid] ?? ('已删课程#' . $cid),
                'balance' => round($bal, 2),
                'weekly_avg' => round($avg, 2),
                'weeks_left' => $weeksLeft !== null ? round($weeksLeft, 1) : null,
                'est_date' => $weeksLeft !== null && $weeksLeft > 0
                    ? date('Y-m-d', (int)round(time() + $weeksLeft * 7 * 86400))
                    : '',
                'depleted' => $bal <= 0,
                'reason' => $bal <= 0 ? '已耗尽' : ($low && $fast ? '低余额·快耗尽' : ($low ? '低余额' : '快耗尽')),
            ];
        }
        usort($rows, static function ($a, $b) {
            // 已耗尽 → 快耗尽(按剩余周升序) → 低余额(按余额升序)
            if ($a['depleted'] !== $b['depleted']) {
                return $a['depleted'] ? -1 : 1;
            }
            $aw = $a['weeks_left'] ?? 99.0;
            $bw = $b['weeks_left'] ?? 99.0;
            if ($aw !== $bw) {
                return $aw <=> $bw;
            }
            return $a['balance'] <=> $b['balance'];
        });
        return [
            'rows' => $rows,
            'balance_threshold' => $hoursThreshold,
            'weeks_threshold' => $weeksThreshold,
        ];
    }
}
