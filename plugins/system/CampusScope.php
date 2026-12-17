<?php
declare(strict_types=1);

namespace Plugin\system;

use App\Auth\Session;
use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 多校区数据隔离基座（阶段1 / 2026-12-17）。
 *
 * 设计约束：
 *   - 新框架内独立可测，不依赖旧站全局函数（isAdmin/getTenantId/db 等）；
 *   - 校区条件一律经此类，禁止在各查询里手写 campus_id = ?；
 *   - 总校（campus_id=0 或绑定总校的管理员）看全部 → and() 返回空串、无参数；
 *   - 现有各插件 tenantAnd() 保持不动，仅追加本类条件。
 *
 * 注意：SQL 片段中的校区 ID 用整数强转后直接内联（与 tenantAnd() 同风格），
 *       保证调用点无需同步维护 params 数组，避免漏参。
 */
final class CampusScope
{
    /** 当前会话校区 ID（0=全部校区/总校长视图） */
    public static function current(): int
    {
        return max(0, (int)Session::get('campus_id', 0));
    }

    /** 当前用户是否为「总校长视图」（campus=0 看全部） */
    public static function isAll(): bool
    {
        return self::current() === 0;
    }

    /** 是否可看全部校区（语义别名，供视图/服务判断） */
    public static function mayViewAll(): bool
    {
        return self::isAll();
    }

    /**
     * 当前会话是否为管理员视角（role=3）。
     * 多校区过滤只对管理员生效：老师（role=2）/学生（role=1）不参与校区模型，
     * homework/checkin/mc 等管理端为 role 2,3 共用，接入时须先经此判断。
     */
    public static function isAdminView(): bool
    {
        return (int)Session::get('role', 0) === 3;
    }

    /**
     * 追加校区条件（经指定学生列关联 users.campus_id，EXISTS 内联）。
     * 适用于无 campus_id 但带 student_id 列的表（homework_submissions 等）。
     */
    public static function whereStudentCol(string $alias, string $studentCol = 'student_id'): string
    {
        $cid = self::current();
        if ($cid <= 0) {
            return '';
        }
        return ' AND EXISTS (SELECT 1 FROM users cu WHERE cu.id = ' . $alias . '.' . $studentCol
            . ' AND cu.campus_id = ' . $cid . ')';
    }

    /**
     * 追加校区条件：总校返回空串；否则返回带前导 AND 的片段。
     * 用法：'SELECT ... FROM students WHERE 1=1' . CampusScope::and('s')
     */
    public static function and(string $alias = ''): string
    {
        $cid = self::current();
        if ($cid <= 0) {
            return '';
        }
        return ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'campus_id = ' . $cid;
    }

    /**
     * 学生关联过滤（不带 campus_id 的表经 user_id → users.campus_id）。
     * 用 EXISTS 避免改 JOIN 结构；alias 传主表别名。
     */
    public static function whereStudent(string $alias = ''): string
    {
        $cid = self::current();
        if ($cid <= 0) {
            return '';
        }
        $uid = ($alias !== '' ? $alias . '.' : '') . 'user_id';
        return ' AND EXISTS (SELECT 1 FROM users cu WHERE cu.id = ' . $uid
            . ' AND cu.campus_id = ' . $cid . ')';
    }

    /**
     * 写入时落库的校区 ID：
     *   - 分校视图（session>0）→ 本校 ID；
     *   - 总校视图（session=0）→ 本租户总校 ID（is_head=1，与历史数据归属一致，避免 0 造成分裂）；
     *   - 无总校记录时兜底 0。
     */
    public static function writeCampus(): int
    {
        static $headCache = [];
        $cid = self::current();
        if ($cid > 0) {
            return $cid;
        }
        $tid = TenantResolver::id();
        if (!array_key_exists($tid, $headCache)) {
            $row = null;
            try {
                $row = Db::first(
                    'SELECT id FROM tenant_campuses WHERE is_head = 1 AND status = 1'
                    . ($tid > 0 ? ' AND tenant_id = ' . $tid : '') . ' LIMIT 1'
                );
            } catch (\Throwable $e) {
                $row = null;
            }
            $headCache[$tid] = $row ? (int)$row['id'] : 0;
        }
        return $headCache[$tid];
    }

    /**
     * 防越权守卫：分校管理员(campus>0)访问跨校区记录时直接输出 403。
     * 总校(campus=0)与非管理员视角（老师/学生不参与校区模型）直接放行。
     * 在 edit/update/delete/export 入口开头调用：CampusScope::guard('users', $id)。
     */
    public static function guard(string $table, int $id, string $message = '无权访问其他校区的数据'): void
    {
        if (self::isAdminView() && !self::isAll() && !self::assertVisible($table, $id)) {
            \App\Core\Response::forbidden($message);
        }
    }

    /**
     * 防越权守卫（经学生列关联 users.campus_id 的表，如 homework_submissions）。
     * 仅管理员分校视角拦截；总校与老师/学生视角放行。
     */
    public static function guardViaStudent(string $table, int $id, string $studentCol = 'student_id', string $message = '无权访问其他校区的数据'): void
    {
        if (!self::isAdminView() || self::isAll() || $id <= 0) {
            return;
        }
        $allowed = ['homework_submissions', 'mc_records', 'student_points'];
        if (!in_array($table, $allowed, true)) {
            \App\Core\Response::forbidden($message);
        }
        $tid = TenantResolver::id();
        $tenantCond = $tid > 0 ? ' AND t.tenant_id = ' . $tid : '';
        $cid = self::current();
        $ok = Db::first(
            "SELECT t.id FROM {$table} t JOIN users cu ON cu.id = t.{$studentCol}"
            . " WHERE t.id = {$id} AND cu.campus_id = {$cid}{$tenantCond} LIMIT 1"
        ) !== null;
        if (!$ok) {
            \App\Core\Response::forbidden($message);
        }
    }

    /**
     * 记录是否在当前可见范围内（编辑/删除/导出防越权）。
     * @param string $table 白名单表名（防注入）
     * @param int $id 记录 ID
     * @return bool 不存在或跨校区均返回 false
     */
    public static function assertVisible(string $table, int $id): bool
    {
        // 仅列入直接带 campus_id 的表；经 user_id 关联的表（consumption_records 等）留待阶段3
        $allowed = [
            'users', 'courses', 'course_records', 'student_courses',
            'booking_records', 'homeworks', 'checkin_tasks', 'checkin_records',
            'homework_submissions', 'mc_tasks', 'class_notices', 'booking_form_fields',
        ];
        if (!in_array($table, $allowed, true) || $id <= 0) {
            return false;
        }
        $tid = TenantResolver::id();
        $tenantCond = $tid > 0 ? ' AND tenant_id = ' . $tid : '';
        if (self::isAll()) {
            // 总校仍需确认记录存在（含租户归属）
            return Db::first("SELECT id FROM {$table} WHERE id = {$id}{$tenantCond} LIMIT 1") !== null;
        }
        $cid = self::current();
        return Db::first("SELECT id FROM {$table} WHERE id = {$id} AND campus_id = {$cid}{$tenantCond} LIMIT 1") !== null;
    }
}
