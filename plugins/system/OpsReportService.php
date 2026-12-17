<?php
declare(strict_types=1);

namespace Plugin\system;

use App\Core\Db;

/**
 * 运营报表服务（2026-12-16，运营总监评估 Top3 落地）：
 *  - daily()/week()：经营日报/周报一屏（新增学生/消课/实收退款佣金/净现金流/新增报课/续费笔数 + 环比）
 *  - prepaidLiability()：预收负债（已收未消课时 × 课程充值加权单价）
 *
 * 口径约定（评估报告 §四与风险提示）：
 *  - course_records.created_at 即业务日期（补录会把 created_at 写成补录目标日），统计直接按它分组；
 *  - 消课口径与 attendanceStats 一致：record_type=1 且排除「取消赠课 #」「含退费」备注；
 *  - 新增学生：users.role=1，排除 wx_ 访客与已删除（deleted_at IS NOT NULL）；
 *  - 余额/负债一律重放 course_records（充 type=2 加、消 type=1 减、退 type=3 减），
 *    不信任 users.total_lessons 拆分（赠课扣减会直接改写该字段）。
 */
final class OpsReportService
{
    /** 消课有效记录条件（与 CourseRecordService::attendanceStats 实上口径一致） */
    private const CONSUMED_COND = "(remark IS NULL OR (remark NOT LIKE '取消赠课 #%' AND remark NOT LIKE '%退费%'))";

    /** 单日经营简报（$date 为业务日期 Y-m-d） */
    public static function daily(string $date): array
    {
        $dayStart = $date . ' 00:00:00';
        $dayEnd = $date . ' 23:59:59';

        $newStudents = (int)Db::scalar(
            'SELECT COUNT(*) FROM users u WHERE u.role = 1 AND u.deleted_at IS NULL'
            . " AND (u.username IS NULL OR u.username = '' OR LEFT(u.username, 3) <> 'wx_')"
            . ' AND u.created_at BETWEEN ? AND ?' . SystemService::tenantAnd('u') . CampusScope::and('u'),
            [$dayStart, $dayEnd]
        );

        $lessons = (float)Db::scalar(
            'SELECT COALESCE(SUM(cr.hours), 0) FROM course_records cr
             WHERE cr.record_type = 1 AND cr.created_at BETWEEN ? AND ? AND ' . self::CONSUMED_COND
            . SystemService::tenantAnd('cr') . CampusScope::and('cr'),
            [$dayStart, $dayEnd]
        );
        $lessonCount = (int)Db::scalar(
            'SELECT COUNT(*) FROM course_records cr
             WHERE cr.record_type = 1 AND cr.created_at BETWEEN ? AND ? AND ' . self::CONSUMED_COND
            . SystemService::tenantAnd('cr') . CampusScope::and('cr'),
            [$dayStart, $dayEnd]
        );

        $recharge = (float)Db::scalar(
            'SELECT COALESCE(SUM(cr.amount), 0) FROM course_records cr
             WHERE cr.record_type = 2 AND cr.created_at BETWEEN ? AND ?'
            . " AND DATE(cr.created_at) > ?" . SystemService::tenantAnd('cr') . CampusScope::and('cr'),
            [$dayStart, $dayEnd, SystemService::migrationCutoff()]
        );
        $materialFee = (float)Db::scalar(
            'SELECT COALESCE(SUM(cr.material_fee), 0) FROM course_records cr
             WHERE cr.record_type = 2 AND cr.created_at BETWEEN ? AND ?'
            . " AND DATE(cr.created_at) > ?" . SystemService::tenantAnd('cr') . CampusScope::and('cr'),
            [$dayStart, $dayEnd, SystemService::migrationCutoff()]
        );
        $refund = (float)Db::scalar(
            'SELECT COALESCE(SUM(cr.amount), 0) FROM course_records cr
             WHERE cr.record_type = 3 AND cr.created_at BETWEEN ? AND ?' . SystemService::tenantAnd('cr') . CampusScope::and('cr'),
            [$dayStart, $dayEnd]
        );
        $commission = (float)Db::scalar(
            'SELECT COALESCE(SUM(c.amount), 0) FROM commissions c
             WHERE c.created_at BETWEEN ? AND ?' . SystemService::tenantAnd('c'),
            [$dayStart, $dayEnd]
        );

        $newEnroll = (int)Db::scalar(
            'SELECT COUNT(*) FROM student_courses sc WHERE sc.created_at BETWEEN ? AND ?'
            . SystemService::tenantAnd('sc') . CampusScope::and('sc'),
            [$dayStart, $dayEnd]
        );

        // 续费笔数：当日充值且该学员在 90 天前已有报课记录（老生续费口径）
        $renewCount = (int)Db::scalar(
            'SELECT COUNT(*) FROM course_records cr
             WHERE cr.record_type = 2 AND cr.created_at BETWEEN ? AND ?'
            . SystemService::tenantAnd('cr') . CampusScope::and('cr')
            . ' AND EXISTS (SELECT 1 FROM student_courses sc
                            WHERE sc.student_id = cr.student_id AND sc.tenant_id = cr.tenant_id
                              AND sc.created_at <= DATE_SUB(?, INTERVAL 90 DAY))',
            [$dayStart, $dayEnd, $date]
        );

        return [
            'date' => $date,
            'new_students' => $newStudents,
            'lessons' => $lessons,
            'lesson_count' => $lessonCount,
            'recharge' => $recharge,
            'material_fee' => $materialFee,
            'refund' => $refund,
            'commission' => $commission,
            'net_cash' => $recharge - $refund - $commission,
            'new_enroll' => $newEnroll,
            'renew_count' => $renewCount,
        ];
    }

    /** 日报 + 前一日环比（diff 为 今日−昨日，pct 为百分比正负值，基数 0 时置 null） */
    public static function dailyWithTrend(string $date): array
    {
        $cur = self::daily($date);
        $prev = self::daily(date('Y-m-d', strtotime("$date -1 day")));
        $trend = [];
        foreach ($cur as $k => $v) {
            if (!is_numeric($v) || $k === 'date') {
                continue;
            }
            $pv = (float)($prev[$k] ?? 0);
            $diff = (float)$v - $pv;
            $trend[$k] = [
                'prev' => $pv,
                'diff' => $diff,
                'pct' => $pv > 0 ? round($diff / $pv * 100, 1) : null,
            ];
        }
        return ['cur' => $cur, 'prev' => $prev, 'trend' => $trend];
    }

    /** 近 N 天（含 $endDate）逐日序列，供迷你柱图/表格 */
    public static function lastDays(string $endDate, int $n = 7): array
    {
        $rows = [];
        for ($i = $n - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("$endDate -$i day"));
            $rows[] = self::daily($d);
        }
        return $rows;
    }

    /**
     * 预收负债（按课程加权单价法）：
     *  - 剩余课时 = Σ充(type2 hours) − Σ消(type1 hours，排除取消赠课/退费备注) − Σ退(type3 hours)
     *  - 加权单价 = Σ充(type2 amount) ÷ Σ充(type2 hours)；无充值课时回退 courses.price
     *  - 负债金额 = Σ(剩余课时 × 加权单价)；本月消耗 = 当月消课课时 × 加权单价
     */
    public static function prepaidLiability(): array
    {
        $recharged = [];
        foreach (Db::select(
            'SELECT cr.course_id, COALESCE(SUM(cr.hours),0) AS h, COALESCE(SUM(cr.amount),0) AS a
             FROM course_records cr WHERE cr.record_type = 2' . SystemService::tenantAnd('cr') . CampusScope::and('cr') . '
             GROUP BY cr.course_id',
            []
        ) as $r) {
            $recharged[(int)$r['course_id']] = ['h' => (float)$r['h'], 'a' => (float)$r['a']];
        }
        $consumedAll = [];
        $consumedMonth = [];
        foreach (Db::select(
            'SELECT cr.course_id,
                    COALESCE(SUM(CASE WHEN DATE(cr.created_at) <= ? THEN cr.hours ELSE 0 END), 0) AS h_all,
                    COALESCE(SUM(CASE WHEN DATE(cr.created_at) >= ? THEN cr.hours ELSE 0 END), 0) AS h_month
             FROM course_records cr
             WHERE cr.record_type = 1 AND ' . self::CONSUMED_COND . SystemService::tenantAnd('cr') . CampusScope::and('cr') . '
             GROUP BY cr.course_id',
            [date('Y-m-d'), date('Y-m-01')]
        ) as $r) {
            $consumedAll[(int)$r['course_id']] = (float)$r['h_all'];
            $consumedMonth[(int)$r['course_id']] = (float)$r['h_month'];
        }
        $refunded = [];
        foreach (Db::select(
            'SELECT cr.course_id, COALESCE(SUM(cr.hours),0) AS h
             FROM course_records cr WHERE cr.record_type = 3' . SystemService::tenantAnd('cr') . CampusScope::and('cr') . '
             GROUP BY cr.course_id',
            []
        ) as $r) {
            $refunded[(int)$r['course_id']] = (float)$r['h'];
        }
        $prices = [];
        foreach (Db::select(
            'SELECT id, name, price FROM courses WHERE 1=1' . SystemService::tenantAnd() . CampusScope::and(),
            []
        ) as $c) {
            $prices[(int)$c['id']] = ['name' => (string)$c['name'], 'price' => (float)$c['price']];
        }

        $items = [];
        $totalHours = 0.0;
        $totalAmount = 0.0;
        $monthConsumeAmount = 0.0;
        $courseIds = array_unique(array_merge(array_keys($recharged), array_keys($consumedAll), array_keys($refunded)));
        foreach ($courseIds as $cid) {
            $rh = $recharged[$cid]['h'] ?? 0.0;
            $ra = $recharged[$cid]['a'] ?? 0.0;
            $remain = $rh - ($consumedAll[$cid] ?? 0.0) - ($refunded[$cid] ?? 0.0);
            if (abs($remain) < 0.0001 && $rh <= 0) {
                continue; // 无任何充值且无余额的课程不进负债表
            }
            $unit = $rh > 0 ? $ra / $rh : ($prices[$cid]['price'] ?? 0.0);
            $amount = $remain * $unit;
            $mAmount = ($consumedMonth[$cid] ?? 0.0) * $unit;
            $items[] = [
                'course_id' => $cid,
                'course_name' => $prices[$cid]['name'] ?? ('已删课程#' . $cid),
                'remain_hours' => round($remain, 2),
                'unit_price' => round($unit, 2),
                'liability' => round($amount, 2),
                'month_consume' => round($mAmount, 2),
            ];
            $totalHours += $remain;
            $totalAmount += $amount;
            $monthConsumeAmount += $mAmount;
        }
        usort($items, static fn($a, $b) => $b['liability'] <=> $a['liability']);
        return [
            'total_hours' => round($totalHours, 2),
            'total_amount' => round($totalAmount, 2),
            'month_consume' => round($monthConsumeAmount, 2),
            'items' => $items,
        ];
    }

    /**
     * 学员活跃分层（2026-12-17 运营报表 P1，口径与 StudentController::idle 同源）：
     *  - 范围：本租户 role=1、未删除、排除 wx_ 访客、有报课记录（JOIN student_courses）的学员；
     *  - 未上天数 = 今天 − COALESCE(最近消课日, 最早报名日)（自然日差，与 idle DATEDIFF 一致）；
     *  - 分层：≤7 活跃 / 8~30 轻度沉睡 / 31~60 沉睡 / 61~90 高危 / >90 已流失；从未上课单独计。
     */
    public static function churnLayers(): array
    {
        $rows = Db::select(
            'SELECT u.id,
                    MIN(sc.created_at) AS first_enrolled_at,
                    MAX(cr.created_at) AS last_class_at
             FROM users u
             JOIN student_courses sc ON sc.student_id = u.id' . SystemService::tenantAnd('sc') . CampusScope::and('sc') . '
             LEFT JOIN course_records cr ON cr.student_id = u.id AND cr.record_type = 1' . SystemService::tenantAnd('cr') . CampusScope::and('cr') . '
             WHERE u.role = 1 AND u.status != -1 AND u.deleted_at IS NULL
               AND (u.username IS NULL OR u.username = \'\' OR LEFT(u.username, 3) <> \'wx_\')'
            . SystemService::tenantAnd('u') . CampusScope::and('u') . '
             GROUP BY u.id',
            []
        );

        $todayTs = strtotime(date('Y-m-d'));
        $never = 0;
        $buckets = ['active' => 0, 'soft' => 0, 'sleep' => 0, 'risk' => 0, 'lost' => 0];
        foreach ($rows as $r) {
            if ($r['last_class_at'] === null) {
                $never++;
                continue;
            }
            $days = (int)floor(($todayTs - strtotime(substr((string)$r['last_class_at'], 0, 10))) / 86400);
            if ($days <= 7) {
                $buckets['active']++;
            } elseif ($days <= 30) {
                $buckets['soft']++;
            } elseif ($days <= 60) {
                $buckets['sleep']++;
            } elseif ($days <= 90) {
                $buckets['risk']++;
            } else {
                $buckets['lost']++;
            }
        }

        return [
            'total' => count($rows),
            'never' => $never,
            'layers' => [
                ['key' => 'active', 'label' => '活跃', 'range' => '≤7天', 'count' => $buckets['active'], 'idle_days' => null],
                ['key' => 'soft', 'label' => '轻度沉睡', 'range' => '8~30天', 'count' => $buckets['soft'], 'idle_days' => 8],
                ['key' => 'sleep', 'label' => '沉睡', 'range' => '31~60天', 'count' => $buckets['sleep'], 'idle_days' => 31],
                ['key' => 'risk', 'label' => '高危', 'range' => '61~90天', 'count' => $buckets['risk'], 'idle_days' => 61],
                ['key' => 'lost', 'label' => '已流失', 'range' => '>90天', 'count' => $buckets['lost'], 'idle_days' => 91],
            ],
        ];
    }

    /**
     * 分校区对比（2026-12-17 阶段4，校长明确要求）：仅总校长视角（mayViewAll）返回数据。
     *  - 口径与 incomeStats/incomeTrends 一致：实收/退费按 DATE(created_at) 区间且迁移截止日前充值排除；
     *    课耗=type1 排除「取消赠课 #」「含退费」备注，金额=Σ(hours×价目价)；新增报名按 student_courses 区间；
     *  - 归组：campus_id 为 0/NULL 的历史行归本租户总校（写入侧阶段2 起总会落校区，0 仅存在于改造前数据）；
     *  - 分校视角调用返回空数组（视图层也以 mayViewAll 双重控制渲染）。
     *
     * @return array{head_id:int, rows:list<array{campus_id:int,name:string,new_enroll:int,recharge:float,refund:float,consume_hours:float,consume_amount:float,students:int}>, total:array}
     */
    public static function campusBreakdown(string $start, string $end): array
    {
        if (!CampusScope::mayViewAll()) {
            return ['head_id' => 0, 'rows' => [], 'total' => []];
        }
        // 单校区租户无对比意义：直接返回空（保持单校区现状零变化）
        $campusCount = (int)Db::scalar('SELECT COUNT(*) FROM tenant_campuses WHERE status = 1' . SystemService::tenantAnd());
        if ($campusCount <= 1) {
            return ['head_id' => 0, 'rows' => [], 'total' => []];
        }
        $headId = CampusScope::writeCampus();
        $cut = SystemService::migrationCutoff();

        // 充值(type2)/退费(type3) 按校区聚合
        $money = Db::select(
            'SELECT COALESCE(NULLIF(cr.campus_id, 0), ?) AS cid, cr.record_type AS t,
                    COALESCE(SUM(cr.amount), 0) AS amt
             FROM course_records cr
             WHERE cr.record_type IN (2, 3) AND DATE(cr.created_at) BETWEEN ? AND ?'
            . ($cut !== '' ? ' AND DATE(cr.created_at) > ?' : '')
            . SystemService::tenantAnd('cr') . CampusScope::and('cr') . '
             GROUP BY cid, t',
            array_merge([$headId, $start, $end], $cut !== '' ? [$cut] : [])
        );

        // 课耗(type1 有效记录)：课时/金额(×价目价)/人次/消课人数
        $consume = Db::select(
            'SELECT COALESCE(NULLIF(cr.campus_id, 0), ?) AS cid,
                    COALESCE(SUM(cr.hours), 0) AS h, COALESCE(SUM(cr.hours * c.price), 0) AS amt,
                    COUNT(*) AS n, COUNT(DISTINCT cr.student_id) AS stu
             FROM course_records cr
             LEFT JOIN courses c ON c.id = cr.course_id AND c.tenant_id = cr.tenant_id
             WHERE cr.record_type = 1 AND ' . self::CONSUMED_COND . '
               AND DATE(cr.created_at) BETWEEN ? AND ?'
            . SystemService::tenantAnd('cr') . CampusScope::and('cr') . '
             GROUP BY cid',
            [$headId, $start, $end]
        );

        // 新增报名（student_courses 随学生校区落库；DATE() 包裹避免 datetime 与日期上界比较漏当日记录）
        $enroll = Db::select(
            'SELECT COALESCE(NULLIF(sc.campus_id, 0), ?) AS cid, COUNT(*) AS n
             FROM student_courses sc
             WHERE DATE(sc.created_at) BETWEEN ? AND ?'
            . SystemService::tenantAnd('sc') . CampusScope::and('sc') . '
             GROUP BY cid',
            [$headId, $start, $end]
        );

        // 校区名映射（启用中）
        $names = [];
        foreach (Db::select('SELECT id, name FROM tenant_campuses WHERE status = 1' . SystemService::tenantAnd(), []) as $c) {
            $names[(int)$c['id']] = (string)$c['name'];
        }

        $rows = [];
        foreach ($money as $r) {
            $cid = (int)$r['cid'];
            $rows[$cid] ??= ['campus_id' => $cid, 'new_enroll' => 0, 'recharge' => 0.0, 'refund' => 0.0, 'consume_hours' => 0.0, 'consume_amount' => 0.0, 'students' => 0];
            if ((int)$r['t'] === 2) {
                $rows[$cid]['recharge'] = (float)$r['amt'];
            } else {
                $rows[$cid]['refund'] = (float)$r['amt'];
            }
        }
        foreach ($consume as $r) {
            $cid = (int)$r['cid'];
            $rows[$cid] ??= ['campus_id' => $cid, 'new_enroll' => 0, 'recharge' => 0.0, 'refund' => 0.0, 'consume_hours' => 0.0, 'consume_amount' => 0.0, 'students' => 0];
            $rows[$cid]['consume_hours'] = (float)$r['h'];
            $rows[$cid]['consume_amount'] = (float)$r['amt'];
            $rows[$cid]['students'] = (int)$r['stu'];
        }
        foreach ($enroll as $r) {
            $cid = (int)$r['cid'];
            $rows[$cid] ??= ['campus_id' => $cid, 'new_enroll' => 0, 'recharge' => 0.0, 'refund' => 0.0, 'consume_hours' => 0.0, 'consume_amount' => 0.0, 'students' => 0];
            $rows[$cid]['new_enroll'] = (int)$r['n'];
        }
        foreach ($rows as &$row) {
            $cid = $row['campus_id'];
            $row['name'] = $names[$cid] ?? ($cid > 0 ? '已删校区#' . $cid : '未分配');
        }
        unset($row);
        usort($rows, static function ($a, $b) use ($headId) {
            return [(int)$a['campus_id'] === $headId ? 0 : 1, (int)$a['campus_id']]
                <=> [(int)$b['campus_id'] === $headId ? 0 : 1, (int)$b['campus_id']];
        });

        $total = ['new_enroll' => 0, 'recharge' => 0.0, 'refund' => 0.0, 'consume_hours' => 0.0, 'consume_amount' => 0.0, 'students' => 0];
        foreach ($rows as $row) {
            foreach ($total as $k => $v) {
                $total[$k] += $row[$k];
            }
        }
        return ['head_id' => $headId, 'rows' => array_values($rows), 'total' => $total];
    }
}
