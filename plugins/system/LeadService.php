<?php
/**
 * 招生漏斗（2026-12-17 运营报表 P1-6）：
 *  - 来源字典 lead_sources（租户级，模式同 CategoryService）：预置 地推/转介绍/线上/自然到店（仅当空时）；
 *  - 学员挂 source_id（users 加列，ensureSchema 幂等补列，存量学员 0=未登记）；
 *  - 漏斗三段：登记（学员）→ 报课（有 student_courses）→ 消课（有 type=1 消课记录，排除口径同全站）；
 *  - 转化率 = 报课数 ÷ 登记数 / 消课数 ÷ 登记数；来源删除受引用保护。
 */
declare(strict_types=1);

namespace Plugin\system;

use App\Core\Db;

final class LeadService
{
    private const SEEDS = ['地推', '转介绍', '线上', '自然到店'];

    // ================= schema =================

    public static function ensureSchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            Db::pdo()->exec(
                "CREATE TABLE IF NOT EXISTS `lead_sources` (
                  `id` int UNSIGNED NOT NULL,
                  `tenant_id` int UNSIGNED NOT NULL COMMENT '租户',
                  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '来源名称',
                  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1启用 0停用',
                  `sort_order` int NOT NULL DEFAULT '0',
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='招生来源字典'"
            );
            Db::pdo()->exec(
                "ALTER TABLE `lead_sources`
                 ADD PRIMARY KEY (`id`),
                 ADD UNIQUE KEY `uk_tenant_name` (`tenant_id`,`name`),
                 ADD KEY `idx_tenant` (`tenant_id`)"
            );
            Db::pdo()->exec(
                "ALTER TABLE `lead_sources`
                 MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT"
            );
        } catch (\Throwable $e) {
            // 表已存在等场景忽略
        }
        // users.source_id 幂等补列（存量学员 0=未登记）
        try {
            $col = Db::pdo()->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'source_id'"
            )->fetchColumn();
            if ((int)$col === 0) {
                Db::pdo()->exec(
                    "ALTER TABLE `users` ADD COLUMN `source_id` int UNSIGNED NOT NULL DEFAULT 0 COMMENT '招生来源 lead_sources.id' AFTER `category_id`"
                );
            }
        } catch (\Throwable $e) {
            // 列已存在等场景忽略
        }
        self::seedIfEmpty();
    }

    private static function seedIfEmpty(): void
    {
        $tid = SystemService::tid();
        $n = (int)Db::scalar('SELECT COUNT(*) FROM lead_sources WHERE tenant_id = ?', [$tid]);
        if ($n > 0) {
            return;
        }
        foreach (self::SEEDS as $i => $name) {
            Db::execute(
                'INSERT INTO lead_sources (tenant_id, name, sort_order) VALUES (?, ?, ?)',
                [$tid, $name, $i]
            );
        }
    }

    // ================= 来源字典 =================

    /** 本租户启用来源（报表下拉与漏斗行序） */
    public static function sources(): array
    {
        self::ensureSchema();
        return Db::select(
            'SELECT id, name FROM lead_sources WHERE tenant_id = ? AND status = 1 ORDER BY sort_order ASC, id ASC',
            [SystemService::tid()]
        );
    }

    /** 保存来源（name 新增 / id 更新）；返回错误信息，''=成功 */
    public static function saveSource(string $name, int $id = 0): string
    {
        self::ensureSchema();
        $name = trim($name);
        if ($name === '') {
            return '来源名称不能为空';
        }
        if (mb_strlen($name) > 20) {
            return '来源名称最多 20 字';
        }
        $tid = SystemService::tid();
        if ($id > 0) {
            Db::execute('UPDATE lead_sources SET name = ? WHERE id = ? AND tenant_id = ?', [$name, $id, $tid]);
            return '';
        }
        $dup = Db::first('SELECT id FROM lead_sources WHERE tenant_id = ? AND name = ?', [$tid, $name]);
        if ($dup) {
            return '来源名称已存在';
        }
        Db::execute('INSERT INTO lead_sources (tenant_id, name) VALUES (?, ?)', [$tid, $name]);
        return '';
    }

    /** 删除来源：有学员引用时拒绝（返回错误信息，''=成功） */
    public static function deleteSource(int $id): string
    {
        self::ensureSchema();
        $tid = SystemService::tid();
        $n = (int)Db::scalar(
            'SELECT COUNT(*) FROM users WHERE role = 1 AND source_id = ? AND deleted_at IS NULL' . SystemService::tenantAnd(''),
            [$id]
        );
        if ($n > 0) {
            return "该来源仍有 {$n} 名学员引用，请先改学员来源";
        }
        Db::execute('DELETE FROM lead_sources WHERE id = ? AND tenant_id = ?', [$id, $tid]);
        return '';
    }

    // ================= 漏斗 =================

    /**
     * 漏斗统计：$month 为空 = 累计（全部历史）；否则按学员 users.created_at 落月过滤。
     * 每来源：登记（学员）/报课（有 sc）/消课（有有效 type=1 记录）+ 转化率；未登记来源单独一行。
     */
    public static function funnel(string $month = ''): array
    {
        self::ensureSchema();
        $tid = SystemService::tid();
        // 空串 = 累计（与 '__all__' 等价）；其余归一化到合法 Y-m
        $all = $month === '' || $month === '__all__';
        $month = self::normalizeMonth($month);
        if ($all) {
            $month = '__all__';
        }
        $monthStart = $all ? '' : $month . '-01';
        $monthEnd = $all ? '' : date('Y-m-t 23:59:59', strtotime($monthStart));

        // 学员范围（与 idle/churnLayers 同源）：role=1、未删、排除 wx_
        $userWhere = 'u.role = 1 AND u.deleted_at IS NULL
            AND (u.username IS NULL OR u.username = \'\' OR LEFT(u.username, 3) <> \'wx_\')'
            . SystemService::tenantAnd('u');
        $userArgs = [];
        if (!$all) {
            $userWhere .= ' AND u.created_at BETWEEN ? AND ?';
            $userArgs = [$monthStart, $monthEnd];
        }

        $rows = Db::select(
            "SELECT u.id, u.source_id,
                    (sc.student_id IS NOT NULL) AS enrolled,
                    (cr.student_id IS NOT NULL) AS attended
             FROM users u
             LEFT JOIN student_courses sc ON sc.student_id = u.id AND sc.tenant_id = u.tenant_id
             LEFT JOIN course_records cr ON cr.student_id = u.id AND cr.record_type = 1
                AND (cr.remark IS NULL OR (cr.remark NOT LIKE '取消赠课 #%' AND cr.remark NOT LIKE '%退费%'))
                AND cr.tenant_id = u.tenant_id
             WHERE {$userWhere}
             GROUP BY u.id, u.source_id",
            $userArgs
        );

        // 名称映射取全部来源（含停用）：停用来源的历史学员仍按原名归属，不误归「未登记」
        $sources = [];
        foreach (
            Db::select(
                'SELECT id, name FROM lead_sources WHERE tenant_id = ? ORDER BY sort_order ASC, id ASC',
                [$tid]
            ) as $s
        ) {
            $sources[(int)$s['id']] = (string)$s['name'];
        }

        $stat = [];
        foreach ($sources as $sid => $name) {
            $stat[$sid] = ['id' => $sid, 'name' => $name, 'leads' => 0, 'enrolled' => 0, 'attended' => 0];
        }
        $stat[0] = ['id' => 0, 'name' => '未登记来源', 'leads' => 0, 'enrolled' => 0, 'attended' => 0];
        foreach ($rows as $r) {
            $sid = isset($sources[(int)$r['source_id']]) ? (int)$r['source_id'] : 0;
            $stat[$sid]['leads']++;
            if ((int)$r['enrolled'] === 1) {
                $stat[$sid]['enrolled']++;
            }
            if ((int)$r['attended'] === 1) {
                $stat[$sid]['attended']++;
            }
        }

        $out = array_values(array_filter($stat, static fn($s) => $s['leads'] > 0 || $s['id'] > 0));
        foreach ($out as &$s) {
            $s['enroll_rate'] = $s['leads'] > 0 ? round($s['enrolled'] / $s['leads'] * 100, 1) : null;
            $s['attend_rate'] = $s['leads'] > 0 ? round($s['attended'] / $s['leads'] * 100, 1) : null;
        }
        unset($s);
        usort($out, static fn($a, $b) => $b['leads'] <=> $a['leads']);

        $tLeads = count($rows);
        $tEnrolled = 0;
        $tAttended = 0;
        foreach ($rows as $r) {
            $tEnrolled += (int)$r['enrolled'];
            $tAttended += (int)$r['attended'];
        }
        return [
            'month' => $all ? '__all__' : $month,
            'rows' => $out,
            'totals' => [
                'leads' => $tLeads,
                'enrolled' => $tEnrolled,
                'attended' => $tAttended,
                'enroll_rate' => $tLeads > 0 ? round($tEnrolled / $tLeads * 100, 1) : null,
                'attend_rate' => $tLeads > 0 ? round($tAttended / $tLeads * 100, 1) : null,
            ],
        ];
    }

    /** 月份参数规范化：__all__ 表示累计，其余 Y-m 回退当月 */
    public static function normalizeMonth(string $month): string
    {
        if ($month === '__all__') {
            return '__all__';
        }
        if (preg_match('/^\d{4}-\d{2}$/', $month) && $month <= date('Y-m')) {
            return $month;
        }
        return date('Y-m');
    }
}
