<?php

declare(strict_types=1);

namespace App\Core;

/**
 * F11：save 层统一校验助手（对应旧版落库 500 的共同缺陷）。
 *
 * 约定：
 *  - 长度校验用 mb_strlen（与 MySQL utf8mb4 字符数口径一致，非字节数）；
 *  - 日期校验 = 格式正则 + checkdate（拦截 2026-02-30 这类合法格式但非法日历日）；
 *  - 返回错误文案（null=通过），由各插件 save 收进 $errors 走既有表单回显链路，
 *    不在此处直接 Response，避免助手层耦合输出。
 */
final class Validate
{
    /**
     * 超长校验：超过 $max 字符返回「{$label}不能超过{$max}字」，否则 null。
     */
    public static function maxLen(string $value, int $max, string $label): ?string
    {
        return mb_strlen($value) > $max ? "{$label}不能超过{$max}字" : null;
    }

    /**
     * 日历日校验：YYYY-MM-DD 且 checkdate 通过返回 true。
     */
    public static function isDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }
}
