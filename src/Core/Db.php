<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 数据访问：复用现有 modules/db.php 的 Database 单例（PDO），
 * 新框架不另建连接，保证与旧代码共用事务和连接。
 */
class Db
{
    private static ?\PDO $pdo = null;

    public static function boot(\PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function pdo(): \PDO
    {
        if (self::$pdo === null) {
            throw new \RuntimeException('Db 未初始化：请先调用 Db::boot()');
        }
        return self::$pdo;
    }

    /** @return array<int,array<string,mixed>> */
    public static function select(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string,mixed>|null */
    public static function first(string $sql, array $params = []): ?array
    {
        return self::select($sql, $params)[0] ?? null;
    }

    /** @return array<string,mixed> */
    public static function one(string $sql, array $params = []): array
    {
        $row = self::first($sql, $params);
        if ($row === null) {
            throw new \RuntimeException('记录不存在: ' . $sql);
        }
        return $row;
    }

    public static function scalar(string $sql, array $params = []): mixed
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /** @return int 受影响行数 */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES ('
            . implode(',', array_fill(0, count($cols), '?')) . ')';
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute(array_values($data));
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $sets = [];
        foreach (array_keys($data) as $col) {
            $sets[] = "`{$col}` = ?";
        }
        $sql = 'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        return self::execute($sql, [...array_values($data), ...$whereParams]);
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn($pdo);
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
