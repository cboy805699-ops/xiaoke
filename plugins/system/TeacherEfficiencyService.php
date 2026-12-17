<?php
/**
 * 老师课耗人效（2026-12-17 运营报表 P1-5）：
 *  - 成本按「老师 × 月份」手工登记月度汇总（工资/课时费等合并一笔），不做工资模块；
 *  - 人效 = 当月课耗金额 ÷ 当月成本（产出/投入），成本未登记或为 0 时不计率显示「—」；
 *  - 课耗口径与全站一致：course_records type=1 排除「取消赠课 #」「含退费」备注；
 *    课耗金额 = Σ(hours × courses.price)（价目价估算，同消课排行/头部金额口径）；
 *  - 未登记成本的老师也列出（成本 0），便于发现「只看产出不看投入」的盲区。
 *
 * 建表：ensureSchema() 幂等（模式同 CategoryService）。
 */
declare(strict_types=1);

namespace Plugin\system;

use App\Core\Db;

final class TeacherEfficiencyService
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
                "CREATE TABLE IF NOT EXISTS `teacher_costs` (
                  `id` int UNSIGNED NOT NULL,
                  `tenant_id` int UNSIGNED NOT NULL COMMENT '租户',
                  `teacher_id` int UNSIGNED NOT NULL COMMENT '老师 users.id',
                  `month` char(7) NOT NULL COMMENT '月份 Y-m',
                  `cost` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '当月成本（工资/课时费汇总）',
                  `note` varchar(255) NOT NULL DEFAULT '' COMMENT '备注',
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='老师月度成本'"
            );
            Db::pdo()->exec(
                "ALTER TABLE `teacher_costs`
                 ADD PRIMARY KEY (`id`),
                 ADD UNIQUE KEY `uk_teacher_month` (`tenant_id`,`teacher_id`,`month`),
                 ADD KEY `idx_tenant_month` (`tenant_id`,`month`)"
            );
            Db::pdo()->exec(
                "ALTER TABLE `teacher_costs`
                 MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT"
            );
        } catch (\Throwable $e) {
            // 表已存在等场景忽略（同 CategoryService 容错）
        }
    }

    /**
     * 账期起始日（租户级，system_settings KV）。1=自然月；如 6=每月 6 日~次月 5 日。
     * 限定 1~28，避开 29/30/31 在大小月的歧义；未配置=1（自然月，旧行为不变）。
     */
    public static function cycleDay(): int
    {
        $d = (int)\Plugin\course\CourseRecordService::getSetting('teacher_cost_cycle_day', '');
        return $d >= 1 && $d <= 28 ? $d : 1;
    }

    /** 保存账期起始日：1~28；返回错误文案，''=成功 */
    public static function saveCycleDay(int $day): string
    {
        if ($day < 1 || $day > 28) {
            return '账期起始日应在 1~28 号';
        }
        \Plugin\course\CourseRecordService::setSetting('teacher_cost_cycle_day', (string)$day);
        return '';
    }

    /**
     * 月份参数规范化：Y-m 合法且不晚于「当前账期」，否则回退当前账期。
     * 账期起始日非 1 时，当月 1~(day-1) 日属于上一账期（如 12-3 在 6 日起始口径下属于 11 月账期）。
     */
    public static function normalizeMonth(string $month): string
    {
        $day = self::cycleDay();
        $cur = (int)date('j') < $day ? date('Y-m', strtotime('first day of last month')) : date('Y-m');
        if (preg_match('/^\d{4}-\d{2}$/', $month) && $month <= $cur) {
            return $month;
        }
        return $cur;
    }

    /** 账期区间：[起始 'Y-m-d 00:00:00', 结束 'Y-m-d 23:59:59']（含首尾） */
    public static function monthRange(string $month): array
    {
        $month = self::normalizeMonth($month);
        $start = sprintf('%s-%02d', $month, self::cycleDay());
        $end = date('Y-m-d', strtotime($start . ' +1 month -1 day'));
        return [$start . ' 00:00:00', $end . ' 23:59:59'];
    }

    /** 人效报表：本租户启用老师 × 指定账期（消课/课耗金额/成本/人效） */
    public static function report(string $month): array
    {
        self::ensureSchema();
        // 成本仍以「账期月份 Y-m」为键；变动起始日只改取数区间，已登记成本不丢
        [$monthStart, $monthEnd] = self::monthRange($month);

        $teachers = Db::select(
            'SELECT u.id, u.real_name, u.campus_id FROM users u
             WHERE u.role = 2 AND u.status != -1 AND u.deleted_at IS NULL'
            . SystemService::tenantAnd('u') . CampusScope::and('u') . '
             ORDER BY u.id ASC',
            []
        );

        $lessons = [];
        $amounts = [];
        foreach (
            Db::select(
                'SELECT cr.teacher_id,
                        COALESCE(SUM(cr.hours), 0) AS h,
                        COALESCE(SUM(cr.hours * c.price), 0) AS a
                 FROM course_records cr
                 LEFT JOIN courses c ON c.id = cr.course_id AND c.tenant_id = cr.tenant_id
                 WHERE cr.record_type = 1
                   AND (cr.remark IS NULL OR (cr.remark NOT LIKE \'取消赠课 #%\' AND cr.remark NOT LIKE \'%退费%\'))
                   AND cr.created_at BETWEEN ? AND ?'
                . SystemService::tenantAnd('cr') . CampusScope::and('cr') . '
                 GROUP BY cr.teacher_id',
                [$monthStart, $monthEnd]
            ) as $r
        ) {
            $tid = (int)$r['teacher_id'];
            $lessons[$tid] = (float)$r['h'];
            $amounts[$tid] = (float)$r['a'];
        }

        $costs = [];
        foreach (
            Db::select(
                'SELECT teacher_id, cost FROM teacher_costs WHERE month = ?'
                . SystemService::tenantAnd() . '',
                [$month]
            ) as $r
        ) {
            $costs[(int)$r['teacher_id']] = (float)$r['cost'];
        }

        $rows = [];
        $sumLessons = 0.0;
        $sumAmount = 0.0;
        $sumCost = 0.0;
        // 分校区合计（阶段4，仅总校长视角有对比意义）：老师未绑定校区(campus_id=0)归本租户总校
        $headId = CampusScope::writeCampus();
        $campusAgg = [];
        foreach ($teachers as $t) {
            $tid = (int)$t['id'];
            $l = $lessons[$tid] ?? 0.0;
            $a = $amounts[$tid] ?? 0.0;
            $c = $costs[$tid] ?? 0.0;
            $sumLessons += $l;
            $sumAmount += $a;
            $sumCost += $c;
            $cid = (int)($t['campus_id'] ?? 0) ?: $headId;
            $campusAgg[$cid] ??= ['campus_id' => $cid, 'lessons' => 0.0, 'amount' => 0.0, 'cost' => 0.0, 'teachers' => 0];
            $campusAgg[$cid]['lessons'] += $l;
            $campusAgg[$cid]['amount'] += $a;
            $campusAgg[$cid]['cost'] += $c;
            $campusAgg[$cid]['teachers']++;
            $rows[] = [
                'teacher_id' => $tid,
                'teacher_name' => (string)$t['real_name'],
                'lessons' => $l,
                'amount' => $a,
                'cost' => $c,
                // 人效 = 课耗金额 ÷ 成本；未登记成本（0）不计率
                'ratio' => $c > 0 ? round($a / $c, 2) : null,
            ];
        }
        usort($rows, static fn($x, $y) => $y['amount'] <=> $x['amount']);
        // 校区名映射 + 排序（总校在前）
        $campusNames = [];
        foreach (Db::select('SELECT id, name FROM tenant_campuses WHERE status = 1' . SystemService::tenantAnd(), []) as $c) {
            $campusNames[(int)$c['id']] = (string)$c['name'];
        }
        $campusTotals = array_values($campusAgg);
        foreach ($campusTotals as &$ct) {
            $cid = (int)$ct['campus_id'];
            $ct['name'] = $campusNames[$cid] ?? ($cid > 0 ? '已删校区#' . $cid : '未分配');
        }
        unset($ct);
        usort($campusTotals, static function ($a, $b) use ($headId) {
            return [(int)$a['campus_id'] === $headId ? 0 : 1, (int)$a['campus_id']]
                <=> [(int)$b['campus_id'] === $headId ? 0 : 1, (int)$b['campus_id']];
        });
        return [
            'month' => $month,
            'rows' => $rows,
            'campus_totals' => $campusTotals,
            'totals' => [
                'lessons' => round($sumLessons, 2),
                'amount' => round($sumAmount, 2),
                'cost' => round($sumCost, 2),
                'ratio' => $sumCost > 0 ? round($sumAmount / $sumCost, 2) : null,
            ],
        ];
    }

    /** 登记老师月度成本（upsert） */
    public static function saveCost(int $teacherId, string $month, float $cost, string $note = ''): string
    {
        self::ensureSchema();
        if ($teacherId <= 0) {
            return '请选择老师';
        }
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            return '月份格式应为 Y-m';
        }
        if ($cost < 0) {
            return '成本不能为负数';
        }
        $tid = SystemService::tid();
        $exists = Db::first(
            'SELECT id FROM teacher_costs WHERE tenant_id = ? AND teacher_id = ? AND month = ?',
            [$tid, $teacherId, $month]
        );
        if ($exists) {
            Db::execute(
                'UPDATE teacher_costs SET cost = ?, note = ? WHERE id = ?',
                [$cost, $note, (int)$exists['id']]
            );
        } else {
            Db::execute(
                'INSERT INTO teacher_costs (tenant_id, teacher_id, month, cost, note) VALUES (?, ?, ?, ?, ?)',
                [$tid, $teacherId, $month, $cost, $note]
            );
        }
        return '';
    }

    /**
     * 撤销（删除）老师某账期的成本登记（2026-12-17 校长问「操作失误怎么回退」）：
     * 直接删行比填 0 覆盖更直观；报表对缺失行按未登记（成本 0、人效「—」）处理。
     */
    public static function deleteCost(int $teacherId, string $month): bool
    {
        self::ensureSchema();
        if ($teacherId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return false;
        }
        return Db::execute(
            'DELETE FROM teacher_costs WHERE tenant_id = ? AND teacher_id = ? AND month = ?',
            [SystemService::tid(), $teacherId, $month]
        ) > 0;
    }
}
