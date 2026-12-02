<?php
declare(strict_types=1);

namespace Plugin\copybook;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 学生端字帖文件/网格服务：P10e 迁移自旧 buildCopybookGridRows / paginateCopybookGrid
 * 与 pages/copybook_download.php 的裸输出逻辑。
 */
final class CopybookFileService
{
    public static function active(int $id, bool $activeOnly): ?array
    {
        $sql = 'SELECT * FROM copybooks WHERE id = ? AND tenant_id = ?'
            . ($activeOnly ? ' AND status = 1' : '') . ' LIMIT 1';
        return Db::first($sql, [$id, TenantResolver::id()]);
    }

    public static function listActive(): array
    {
        return Db::select(
            'SELECT id,title,preset_char,cols,rows_per_char,category_id,type,file_path,sort_order '
            . 'FROM copybooks WHERE status = 1 AND tenant_id = ? ORDER BY sort_order, id',
            [TenantResolver::id()]
        );
    }

    public static function isFileType(array $book): bool
    {
        return (int)($book['type'] ?? 1) === 2 && trim((string)($book['file_path'] ?? '')) !== '';
    }

    public static function fileUrl(array $book, int $page = 1, string $format = 'png'): string
    {
        return TenantResolver::url('copybook/download/' . (int)($book['id'] ?? 0), [
            'page' => $page,
            'format' => $format,
        ]);
    }

    public static function directUrl(array $book): string
    {
        $path = trim(str_replace('\\', '/', (string)($book['file_path'] ?? '')));
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        if (stripos($path, 'uploads/') === 0) {
            return '/' . ltrim($path, '/');
        }
        return '';
    }

    /** 逐字生成田字格行：每字首行带 guide 示范，其余 rows_per_char-1 行为空练习行 */
    public static function gridRows(array $book): array
    {
        $cols = max(2, min(12, (int)($book['cols'] ?? 10)));
        $rowsPerChar = max(1, min(8, (int)($book['rows_per_char'] ?? 2)));
        $text = preg_replace('/\s+/u', '', (string)($book['content'] ?? '')) ?? '';
        if ($text === '') {
            $text = preg_replace('/\s+/u', '', (string)($book['preset_char'] ?? '')) ?? '';
        }
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $rows = [];
        foreach ($chars as $char) {
            for ($i = 0; $i < $rowsPerChar; $i++) {
                $guide = $i === 0;
                $rows[] = [
                    'char' => $guide ? $char : '',
                    'cols' => $cols,
                    'guide' => $guide,
                ];
            }
        }
        return $rows;
    }

    public static function paginate(array $rows, int $perPage = 13): array
    {
        if ($rows === []) {
            return [];
        }
        return array_chunk($rows, max(1, $perPage));
    }

    /** 裸输出文件；所有分支末尾 exit，避免框架继续渲染 */
    public static function download(array $book, int $page, string $format): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $baseName = preg_replace('/[^\p{L}\p{N}\-_]+/u', '_', (string)($book['title'] ?? '')) ?? '';
        if ($baseName === '') {
            $baseName = '字帖';
        }
        $isMp = \Plugin\mp\MpWebView::isMp();

        if (self::isFileType($book)) {
            $path = trim(str_replace('\\', '/', (string)$book['file_path']));
            if (preg_match('#^https?://#i', $path)) {
                self::downloadRemote($path, $baseName, $isMp);
            } else {
                self::downloadLocal($path, $baseName, $isMp);
            }
            exit;
        }

        // 田字格字帖：复用旧导出函数（只读引用旧项目服务）
        \Plugin\mp\MpPlugin::bootLegacyServices();
        require_once 'D:/xiaoke/modules/copybook_export.php';

        $pages = self::paginate(self::gridRows($book));
        try {
            if ($format === 'pdf') {
                outputCopybookPdf($book, $pages, $baseName . '.pdf');
            } else {
                if ($pages === [] || $page > count($pages)) {
                    http_response_code(404);
                    header('Content-Type: text/plain; charset=utf-8');
                    echo '页面不存在';
                    exit;
                }
                $suffix = count($pages) > 1 ? '_第' . $page . '页' : '';
                outputCopybookPagePng($book, $pages[$page - 1], $page, $baseName . $suffix . '.png');
            }
        } catch (\Throwable $e) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo '导出失败：' . $e->getMessage();
        }
        exit;
    }

    /** 云端文件：HEAD 探测后分块转发 */
    private static function downloadRemote(string $url, string $baseName, bool $isMp): void
    {
        $urlPath = parse_url($url, PHP_URL_PATH);
        $ext = strtolower(pathinfo(is_string($urlPath) && $urlPath !== '' ? $urlPath : $url, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        $downloadName = self::downloadName($baseName, $ext);

        if (!function_exists('curl_init')) {
            self::notFound();
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $len = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD_T);
        if ($len <= 0) {
            $len = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        }
        $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($code < 200 || $code >= 300) {
            self::notFound();
        }

        $contentType = $type !== '' ? (strtok($type, ';') ?: '') : '';
        if (!preg_match('#^image/#i', (string)$contentType)
            && strcasecmp((string)$contentType, 'application/pdf') !== 0) {
            $contentType = self::mimeType($ext) ?: ($contentType ?: 'application/octet-stream');
        }

        header('Content-Type: ' . $contentType);
        self::dispositionHeader($downloadName, $isMp);
        if ($len > 0) {
            header('Content-Length: ' . $len);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk): int {
                echo $chunk;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        curl_close($ch);
    }

    /** 本地文件：新旧框架 uploads 双根探测 + 目录穿越防护 */
    private static function downloadLocal(string $path, string $baseName, bool $isMp): void
    {
        $raw = ltrim(str_replace('\\', '/', $path), '/');
        $relList = [$raw];
        if (stripos($raw, 'uploads/') === 0) {
            $relList[] = substr($raw, strlen('uploads/'));
        }
        $tenantId = TenantResolver::id();
        if ($tenantId > 0) {
            foreach (array_slice($relList, 0, count($relList)) as $rel) {
                if (!preg_match('#^' . $tenantId . '/#', $rel)) {
                    $relList[] = $tenantId . '/' . $rel;
                }
            }
        }

        $abs = '';
        foreach (['D:/xiaoke1/uploads', 'D:/xiaoke/uploads'] as $root) {
            $rootReal = realpath($root);
            if ($rootReal === false) {
                continue;
            }
            $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/') . '/';
            foreach ($relList as $rel) {
                $real = realpath($rootReal . $rel);
                if ($real === false) {
                    continue;
                }
                $real = str_replace('\\', '/', $real);
                if (str_starts_with($real, $rootReal) && is_file($real) && is_readable($real)) {
                    $abs = $real;
                    break 2;
                }
            }
        }
        if ($abs === '') {
            self::notFound();
        }

        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        header('Content-Type: ' . (self::mimeType($ext) ?: 'application/octet-stream'));
        self::dispositionHeader(self::downloadName($baseName, $ext), $isMp);
        header('Content-Length: ' . filesize($abs));
        readfile($abs);
    }

    private static function mimeType(string $ext): string
    {
        return match ($ext) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => 'application/octet-stream',
        };
    }

    private static function downloadName(string $baseName, string $ext): string
    {
        if ($ext !== '' && strtolower((string)pathinfo($baseName, PATHINFO_EXTENSION)) !== $ext) {
            return $baseName . '.' . $ext;
        }
        return $baseName;
    }

    private static function dispositionHeader(string $name, bool $isMp): void
    {
        header('Content-Disposition: ' . ($isMp ? 'inline' : 'attachment')
            . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Cache-Control: no-store');
    }

    private static function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo '文件不存在';
        exit;
    }
}
