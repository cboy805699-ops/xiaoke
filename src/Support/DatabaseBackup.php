<?php
/**
 * 平台数据库完整备份（迁移自旧 modules/DatabaseBackup.php，等价重写）：
 * 纯 PHP 导出全库结构与数据（.sql），不依赖 mysqldump。
 * 差异：
 *   - 基于 App\Core\Db::pdo()（与旧站共用连接）；
 *   - 备份目录落新框架 data/backups（D:/xiaoke1/data/backups，旧站为 xiaoke/data/backups）；
 *   - DB_NAME/DB_HOST 常量由旧 modules/config.php 提供（App::boot 已加载）。
 */
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;

final class DatabaseBackup
{
    public static function backupDir(): string
    {
        // src/Support/ → 项目根 D:/xiaoke1
        $dir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $guard = $dir . '/.htaccess';
        if (!is_file($guard)) {
            @file_put_contents($guard, "Require all denied\nDeny from all\n");
        }
        $index = $dir . '/index.html';
        if (!is_file($index)) {
            @file_put_contents($index, '');
        }
        return $dir;
    }

    /** @return array{success:bool,message?:string,filename?:string,path?:string,size?:int} */
    public static function createFullBackup(): array
    {
        try {
            $pdo = Db::pdo();
            $dbName = defined('DB_NAME') ? (string)DB_NAME : 'unknown';
            $ts = date('YmdHis');
            $filename = 'xiaoke_' . $ts . '_backup.sql';
            $path = self::backupDir() . DIRECTORY_SEPARATOR . $filename;

            $fh = fopen($path, 'wb');
            if ($fh === false) {
                return ['success' => false, 'message' => '无法写入备份目录，请检查 data/backups 权限'];
            }

            self::writeHeader($fh, $dbName);
            $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                self::dumpTable($pdo, $fh, (string)$table);
            }
            fwrite($fh, "\nSET FOREIGN_KEY_CHECKS=1;\n");
            fwrite($fh, '-- Dump completed at ' . date('Y-m-d H:i:s') . "\n");
            fclose($fh);

            $size = (int)@filesize($path);
            self::pruneOldBackups(20);

            return [
                'success' => true,
                'filename' => $filename,
                'path' => $path,
                'size' => $size,
                'message' => '备份成功：' . $filename . '（' . self::formatSize($size) . '）',
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '备份失败：' . $e->getMessage()];
        }
    }

    /** @return list<array{filename:string,size:int,mtime:int,mtime_text:string}> */
    public static function listBackups(int $limit = 20): array
    {
        $dir = self::backupDir();
        $files = glob($dir . DIRECTORY_SEPARATOR . 'xiaoke_*_backup.sql') ?: [];
        usort($files, static function ($a, $b) {
            return filemtime($b) <=> filemtime($a);
        });
        $out = [];
        foreach (array_slice($files, 0, $limit) as $f) {
            $out[] = [
                'filename' => basename($f),
                'size' => (int)@filesize($f),
                'mtime' => (int)@filemtime($f),
                'mtime_text' => date('Y-m-d H:i:s', (int)@filemtime($f)),
            ];
        }
        return $out;
    }

    public static function resolveBackupPath(string $filename): ?string
    {
        $filename = basename($filename);
        if (!preg_match('/^xiaoke_\d{14}_backup\.sql$/', $filename)) {
            return null;
        }
        $path = self::backupDir() . DIRECTORY_SEPARATOR . $filename;
        return is_file($path) ? $path : null;
    }

    public static function formatSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1048576, 2) . ' MB';
    }

    private static function writeHeader($fh, string $dbName): void
    {
        $host = defined('DB_HOST') ? (string)DB_HOST : 'localhost';
        fwrite($fh, "-- Xiaoke full database backup\n");
        fwrite($fh, "-- Host: {$host}    Database: {$dbName}\n");
        fwrite($fh, '-- Generated: ' . date('Y-m-d H:i:s') . "\n");
        fwrite($fh, "-- ------------------------------------------------------\n\n");
        fwrite($fh, "SET NAMES utf8mb4;\n");
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n");
        fwrite($fh, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
    }

    private static function dumpTable(\PDO $pdo, $fh, string $table): void
    {
        fwrite($fh, "--\n-- Table structure for `{$table}`\n--\n\n");
        fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;\n");
        $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(\PDO::FETCH_NUM);
        if (!empty($create[1])) {
            fwrite($fh, $create[1] . ";\n\n");
        }

        fwrite($fh, "--\n-- Dumping data for `{$table}`\n--\n\n");
        $stmt = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '`', \PDO::FETCH_ASSOC);
        $rows = 0;
        $batch = [];
        $columns = null;

        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            if ($columns === null) {
                $columns = array_keys($row);
            }
            $vals = [];
            foreach ($columns as $col) {
                $v = $row[$col];
                if ($v === null) {
                    $vals[] = 'NULL';
                } else {
                    $vals[] = $pdo->quote((string)$v);
                }
            }
            $batch[] = '(' . implode(',', $vals) . ')';
            $rows++;
            if (count($batch) >= 50) {
                self::flushInsert($fh, $table, $columns, $batch);
                $batch = [];
            }
        }
        if (!empty($batch) && $columns !== null) {
            self::flushInsert($fh, $table, $columns, $batch);
        }
        fwrite($fh, "-- {$rows} rows\n\n");
    }

    private static function flushInsert($fh, string $table, array $columns, array $batch): void
    {
        $cols = '`' . implode('`,`', array_map(static function ($c) {
            return str_replace('`', '``', $c);
        }, $columns)) . '`';
        fwrite($fh, 'INSERT INTO `' . str_replace('`', '``', $table) . '` (' . $cols . ") VALUES\n");
        fwrite($fh, implode(",\n", $batch) . ";\n\n");
    }

    private static function pruneOldBackups(int $keep): void
    {
        $files = glob(self::backupDir() . DIRECTORY_SEPARATOR . 'xiaoke_*_backup.sql') ?: [];
        usort($files, static function ($a, $b) {
            return filemtime($b) <=> filemtime($a);
        });
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }
}
