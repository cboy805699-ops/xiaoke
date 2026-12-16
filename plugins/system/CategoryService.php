<?php
/**
 * 学科类别字典（2026-12-16 用户规划：多行业/多类别机构——书法/美术/音乐等）。
 *
 * 口径（与用户确认）：
 *  - 「多行业」由租户承载（一租户=一机构）；机构内多学科用本字典，老师与课程各挂一个类别（单选）；
 *  - category_id=0 表示未分类（存量数据兼容，筛选提供「未分类」项）；
 *  - 删除受引用保护：仍有老师或课程引用时拒绝删除（提示先改归类）。
 *
 * 建表：ensureSchema() 幂等（模式同 PlatformSettings::ensureTable，static $done + information_schema 列检查）；
 * 首次进入类别管理或老师/课程表单时触发；预置书法/美术/音乐（仅当该租户无任何类别时）。
 */
declare(strict_types=1);

namespace Plugin\system;

use App\Core\Db;
use App\Tenant\TenantResolver;

final class CategoryService
{
    private const SEEDS = ['书法', '美术', '音乐'];

    public static function tid(): int
    {
        return TenantResolver::id();
    }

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
                "CREATE TABLE IF NOT EXISTS `categories` (
                  `id` int UNSIGNED NOT NULL,
                  `tenant_id` int UNSIGNED NOT NULL COMMENT '租户',
                  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '类别名称',
                  `status` tinyint NOT NULL DEFAULT '1' COMMENT '1启用 0停用',
                  `sort_order` int NOT NULL DEFAULT '0',
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='学科类别字典'"
            );
            Db::pdo()->exec(
                "ALTER TABLE `categories`
                 ADD PRIMARY KEY (`id`),
                 ADD UNIQUE KEY `uk_tenant_name` (`tenant_id`,`name`),
                 ADD KEY `idx_tenant` (`tenant_id`)"
            );
            Db::pdo()->exec(
                "ALTER TABLE `categories`
                 MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT"
            );
        } catch (\Throwable $e) {
            // 已存在（PK/索引重复）忽略
        }
        foreach (['users' => '老师任教类别', 'courses' => '课程归属类别'] as $table => $comment) {
            try {
                if (!self::tableHasColumn($table, 'category_id')) {
                    Db::pdo()->exec(
                        "ALTER TABLE `{$table}`
                         ADD COLUMN `category_id` int UNSIGNED NOT NULL DEFAULT '0' COMMENT '{$comment}，0=未分类'"
                    );
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }
        self::seedDefaults();
    }

    private static function tableHasColumn(string $table, string $column): bool
    {
        $row = Db::first(
            'SELECT COUNT(*) AS n FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
        return (int)($row['n'] ?? 0) > 0;
    }

    /** 预置书法/美术/音乐：仅当该租户尚无任何类别（新租户或存量机构首启） */
    public static function seedDefaults(): void
    {
        try {
            $n = (int)Db::scalar('SELECT COUNT(*) FROM categories WHERE tenant_id = ?', [self::tid()]);
            if ($n > 0) {
                return;
            }
            foreach (self::SEEDS as $i => $name) {
                Db::insert('categories', [
                    'tenant_id' => self::tid(),
                    'name' => $name,
                    'status' => 1,
                    'sort_order' => ($i + 1) * 10,
                ]);
            }
        } catch (\Throwable $e) {
            // ignore（表未就绪等）
        }
    }

    // ================= 查询 =================

    /** 全量（管理页用，含停用） */
    public static function all(): array
    {
        self::ensureSchema();
        return Db::select(
            'SELECT * FROM categories WHERE tenant_id = ? ORDER BY sort_order, id',
            [self::tid()]
        );
    }

    /** 仅启用（表单下拉用） */
    public static function active(): array
    {
        self::ensureSchema();
        return Db::select(
            'SELECT id, name FROM categories WHERE tenant_id = ? AND status = 1 ORDER BY sort_order, id',
            [self::tid()]
        );
    }

    /** id=>name 映射（列表回显；含停用，历史数据仍可显示名） */
    public static function map(): array
    {
        $map = [];
        foreach (self::all() as $c) {
            $map[(int)$c['id']] = (string)$c['name'];
        }
        return $map;
    }

    /** 各类别引用计数（管理页展示）：category_id => ['teachers'=>n,'courses'=>n] */
    public static function usageCount(): array
    {
        self::ensureSchema();
        $usage = [];
        $t = self::tid();
        foreach (
            Db::select('SELECT category_id, COUNT(*) AS n FROM users WHERE tenant_id = ? AND role = 2 GROUP BY category_id', [$t]) as $r
        ) {
            $usage[(int)$r['category_id']]['teachers'] = (int)$r['n'];
        }
        foreach (
            Db::select('SELECT category_id, COUNT(*) AS n FROM courses WHERE tenant_id = ? GROUP BY category_id', [$t]) as $r
        ) {
            $usage[(int)$r['category_id']]['courses'] = (int)$r['n'];
        }
        return $usage;
    }

    public static function get(int $id): ?array
    {
        return Db::first('SELECT * FROM categories WHERE id = ? AND tenant_id = ?', [$id, self::tid()]);
    }

    // ================= 写操作 =================

    /** 新增/编辑（旧 campusSave 同风格）：返回错误文案（''=成功） */
    public static function save(array $post, int $id): string
    {
        self::ensureSchema();
        $name = trim((string)($post['name'] ?? ''));
        $status = !empty($post['status']) ? 1 : 0;
        $sort = (int)($post['sort_order'] ?? 0);
        if ($name === '') {
            return '请填写类别名称';
        }
        if (mb_strlen($name) > 50) {
            return '类别名称不能超过50字';
        }
        $dup = Db::first(
            'SELECT id FROM categories WHERE tenant_id = ? AND name = ? AND id != ? LIMIT 1',
            [self::tid(), $name, $id]
        );
        if ($dup) {
            return '类别名称已存在';
        }
        if ($id > 0) {
            if (self::get($id) === null) {
                return '类别不存在或无权操作';
            }
            Db::update('categories', ['name' => $name, 'status' => $status, 'sort_order' => $sort], 'id = ? AND tenant_id = ?', [$id, self::tid()]);
            return '';
        }
        Db::insert('categories', [
            'tenant_id' => self::tid(),
            'name' => $name,
            'status' => $status,
            'sort_order' => $sort,
        ]);
        return '';
    }

    /** 删除：引用校验（老师/课程仍引用则拒绝）；返回错误文案（''=成功） */
    public static function delete(int $id): string
    {
        self::ensureSchema();
        if (self::get($id) === null) {
            return '类别不存在或无权操作';
        }
        $usedTeachers = (int)Db::scalar('SELECT COUNT(*) FROM users WHERE category_id = ? AND tenant_id = ?', [$id, self::tid()]);
        $usedCourses = (int)Db::scalar('SELECT COUNT(*) FROM courses WHERE category_id = ? AND tenant_id = ?', [$id, self::tid()]);
        if ($usedTeachers > 0 || $usedCourses > 0) {
            return "仍有 {$usedTeachers} 位老师 / {$usedCourses} 门课程使用该类别，请先改归类再删除";
        }
        Db::execute('DELETE FROM categories WHERE id = ? AND tenant_id = ?', [$id, self::tid()]);
        return '';
    }
}
