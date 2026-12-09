<?php
/**
 * 皮肤预设注册表（skin 插件）。
 *
 * token 数据来源：docs/SKIN-PROPOSALS.md 两轮 6 套（A~F）+ default（现蓝紫基线，不注入）。
 * 每套完整覆盖 admin.css :root 全部 --xk-* 变量（28 个基础 token + 品牌衍生/分类色 token）；
 * default 为空数组表示不注入（走 admin.css :root 原值）。
 * --xk-tone-*（宫格色条四分类色）与 --xk-grad-copy-*（字帖卡装饰渐变）、--xk-teal*（行内主操作绿）、
 * --xk-success-soft/-text、--xk-soft-ring、--xk-msg-ring 为固定语义/装饰色，各套注入相同值，不随主色换。
 */
declare(strict_types=1);

namespace Plugin\skin;

final class Skins
{
    public const SETTING_KEY = 'ui_skin';

    /** @var array<string,array{label:string,desc:string,tokens:array<string,string>}> */
    private const PRESETS = [
        'default' => [
            'label' => '默认蓝紫',
            'desc' => '现版本蓝紫渐变基线（不注入覆盖）',
            'tokens' => [],
        ],
        'a' => [
            'label' => 'A 清泉蓝',
            'desc' => '专业教务向 · 单一亮蓝微渐变（参考 Vant）',
            'tokens' => [
                '--xk-primary' => '#1989fa',
                '--xk-primary-hover' => '#0f7ce8',
                '--xk-primary-active' => '#0b66c2',
                '--xk-primary-soft' => '#e8f3ff',
                '--xk-grad' => 'linear-gradient(90deg, #1989fa 0%, #2f6bf6 55%, #4a5bf0 100%)',
                '--xk-grad-soft' => 'linear-gradient(135deg, #e8f3ff 0%, #eef0ff 100%)',
                '--xk-grad-hero' => 'linear-gradient(135deg, #1989fa 0%, #2f6bf6 55%, #4a5bf0 100%)',
                '--xk-bg' => '#f7f8fa',
                '--xk-surface' => '#ffffff',
                '--xk-border' => '#ebedf0',
                '--xk-border-strong' => '#dcdee3',
                '--xk-text' => '#323233',
                '--xk-text-2' => '#646566',
                '--xk-text-3' => '#969799',
                '--xk-muted' => '#646566',
                '--xk-success' => '#07c160',
                '--xk-warning' => '#ff976a',
                '--xk-danger' => '#ee0a24',
                '--xk-info' => '#1989fa',
                '--xk-radius' => '12px',
                '--xk-radius-sm' => '8px',
                '--xk-title-radius' => '8px',
                '--xk-title-font' => '17px',
                '--xk-title-icon' => '18px',
                '--xk-header-h' => '56px',
                '--xk-footer-h' => '62px',
                '--xk-shadow' => '0 4px 16px rgba(50, 50, 51, .06)',
                '--xk-shadow-pop' => '0 18px 48px rgba(29, 33, 41, .16)',
                '--xk-btn-hover' => '#0b66c2',
                '--xk-brand-deep' => '#09509c',
                '--xk-link-blue' => '#1989fa',
                '--xk-header-shadow' => '0 4px 18px rgba(25, 137, 250, .28)',
                '--xk-msg-ring' => '0 0 0 2px rgba(11, 95, 255, .45)',
                '--xk-focus-ring' => '0 0 0 3px rgba(25, 137, 250, .12)',
                '--xk-focus-border' => '#9fd4fc',
                '--xk-icon-glow' => '0 4px 10px rgba(25, 137, 250, .12)',
                '--xk-icon-blue' => '#1989fa',
                '--xk-hover-soft' => '#e8f3ff',
                '--xk-hover-border' => '#bcdcff',
                '--xk-soft-border' => '#c8e2fd',
                '--xk-member-border' => '#bfe0fd',
                '--xk-teal' => '#0f766e',
                '--xk-teal-deep' => '#0d5f58',
                '--xk-teal-light' => '#0d9488',
                '--xk-success-deep' => '#059a4c',
                '--xk-success-glow' => '0 4px 12px rgba(7, 193, 96, .3)',
                '--xk-success-soft' => '#d1fae5',
                '--xk-success-text' => '#065f46',
                '--xk-soft-ring' => 'rgba(78, 115, 223, 0.08)',
                '--xk-grad-copy-a' => '#667eea',
                '--xk-grad-copy-b' => '#764ba2',
                '--xk-tone-blue' => '#4e73df',
                '--xk-tone-green' => '#1cc88a',
                '--xk-tone-purple' => '#8b5cf6',
                '--xk-tone-red' => '#f97316',
            ],
        ],
        'b' => [
            'label' => 'B 活力橙',
            'desc' => '少儿/体培向 · 高饱和运动橙',
            'tokens' => [
                '--xk-primary' => '#ea580c',
                '--xk-primary-hover' => '#f97316',
                '--xk-primary-active' => '#c2410c',
                '--xk-primary-soft' => '#fff1e6',
                '--xk-grad' => 'linear-gradient(90deg, #fb923c 0%, #f97316 45%, #ea580c 100%)',
                '--xk-grad-soft' => 'linear-gradient(135deg, #fff1e6 0%, #ffedd5 100%)',
                '--xk-grad-hero' => 'linear-gradient(135deg, #f97316 0%, #ea580c 60%, #c2410c 100%)',
                '--xk-bg' => '#faf8f5',
                '--xk-surface' => '#ffffff',
                '--xk-border' => '#eee6dc',
                '--xk-border-strong' => '#ddd2c4',
                '--xk-text' => '#292524',
                '--xk-text-2' => '#78716c',
                '--xk-text-3' => '#a8a29e',
                '--xk-muted' => '#78716c',
                '--xk-success' => '#16a34a',
                '--xk-warning' => '#ca8a04',
                '--xk-danger' => '#dc2626',
                '--xk-info' => '#0369a1',
                '--xk-radius' => '16px',
                '--xk-radius-sm' => '12px',
                '--xk-title-radius' => '12px',
                '--xk-title-font' => '17px',
                '--xk-title-icon' => '18px',
                '--xk-header-h' => '56px',
                '--xk-footer-h' => '62px',
                '--xk-shadow' => '0 4px 16px rgba(41, 37, 36, .07)',
                '--xk-shadow-pop' => '0 18px 48px rgba(41, 37, 36, .18)',
                '--xk-btn-hover' => '#c2410c',
                '--xk-brand-deep' => '#9a3412',
                '--xk-link-blue' => '#ea580c',
                '--xk-header-shadow' => '0 4px 18px rgba(234, 88, 12, .28)',
                '--xk-msg-ring' => '0 0 0 2px rgba(11, 95, 255, .45)',
                '--xk-focus-ring' => '0 0 0 3px rgba(234, 88, 12, .12)',
                '--xk-focus-border' => '#fdba8c',
                '--xk-icon-glow' => '0 4px 10px rgba(234, 88, 12, .12)',
                '--xk-icon-blue' => '#ea580c',
                '--xk-hover-soft' => '#fff1e6',
                '--xk-hover-border' => '#ffd0ae',
                '--xk-soft-border' => '#ffd9ba',
                '--xk-member-border' => '#ffcf9e',
                '--xk-teal' => '#0f766e',
                '--xk-teal-deep' => '#0d5f58',
                '--xk-teal-light' => '#0d9488',
                '--xk-success-deep' => '#12813b',
                '--xk-success-glow' => '0 4px 12px rgba(22, 163, 74, .3)',
                '--xk-success-soft' => '#d1fae5',
                '--xk-success-text' => '#065f46',
                '--xk-soft-ring' => 'rgba(78, 115, 223, 0.08)',
                '--xk-grad-copy-a' => '#667eea',
                '--xk-grad-copy-b' => '#764ba2',
                '--xk-tone-blue' => '#4e73df',
                '--xk-tone-green' => '#1cc88a',
                '--xk-tone-purple' => '#8b5cf6',
                '--xk-tone-red' => '#f97316',
            ],
        ],
        'c' => [
            'label' => 'C 深邃紫',
            'desc' => '高端感 · 降饱和深紫罗兰',
            'tokens' => [
                '--xk-primary' => '#6d28d9',
                '--xk-primary-hover' => '#7c3aed',
                '--xk-primary-active' => '#5b21b6',
                '--xk-primary-soft' => '#f3eefe',
                '--xk-grad' => 'linear-gradient(90deg, #4c1d95 0%, #6d28d9 55%, #7c3aed 100%)',
                '--xk-grad-soft' => 'linear-gradient(135deg, #f3eefe 0%, #eef2ff 100%)',
                '--xk-grad-hero' => 'linear-gradient(135deg, #4c1d95 0%, #6d28d9 50%, #7c3aed 100%)',
                '--xk-bg' => '#f5f4f9',
                '--xk-surface' => '#ffffff',
                '--xk-border' => '#e7e5f0',
                '--xk-border-strong' => '#dbd8e8',
                '--xk-text' => '#221c35',
                '--xk-text-2' => '#6f6a85',
                '--xk-text-3' => '#8d89a3',
                '--xk-muted' => '#6f6a85',
                '--xk-success' => '#059669',
                '--xk-warning' => '#d97706',
                '--xk-danger' => '#dc2626',
                '--xk-info' => '#4f46e5',
                '--xk-radius' => '14px',
                '--xk-radius-sm' => '10px',
                '--xk-title-radius' => '10px',
                '--xk-title-font' => '17px',
                '--xk-title-icon' => '18px',
                '--xk-header-h' => '56px',
                '--xk-footer-h' => '62px',
                '--xk-shadow' => '0 4px 16px rgba(34, 28, 53, .08)',
                '--xk-shadow-pop' => '0 18px 48px rgba(34, 28, 53, .20)',
                '--xk-btn-hover' => '#5b21b6',
                '--xk-brand-deep' => '#4c1d95',
                '--xk-link-blue' => '#6d28d9',
                '--xk-header-shadow' => '0 4px 18px rgba(109, 40, 217, .28)',
                '--xk-msg-ring' => '0 0 0 2px rgba(11, 95, 255, .45)',
                '--xk-focus-ring' => '0 0 0 3px rgba(109, 40, 217, .12)',
                '--xk-focus-border' => '#c4b5fd',
                '--xk-icon-glow' => '0 4px 10px rgba(109, 40, 217, .12)',
                '--xk-icon-blue' => '#6d28d9',
                '--xk-hover-soft' => '#f3eefe',
                '--xk-hover-border' => '#ddd0f8',
                '--xk-soft-border' => '#e2d6fa',
                '--xk-member-border' => '#d8c6f9',
                '--xk-teal' => '#0f766e',
                '--xk-teal-deep' => '#0d5f58',
                '--xk-teal-light' => '#0d9488',
                '--xk-success-deep' => '#047a55',
                '--xk-success-glow' => '0 4px 12px rgba(5, 150, 105, .3)',
                '--xk-success-soft' => '#d1fae5',
                '--xk-success-text' => '#065f46',
                '--xk-soft-ring' => 'rgba(78, 115, 223, 0.08)',
                '--xk-grad-copy-a' => '#667eea',
                '--xk-grad-copy-b' => '#764ba2',
                '--xk-tone-blue' => '#4e73df',
                '--xk-tone-green' => '#1cc88a',
                '--xk-tone-purple' => '#8b5cf6',
                '--xk-tone-red' => '#f97316',
            ],
        ],
        'd' => [
            'label' => 'D 青禾绿',
            'desc' => '微信绿系 · 正绿渐变 + 白卡',
            'tokens' => [
                '--xk-primary' => '#069a55',
                '--xk-primary-hover' => '#058a4b',
                '--xk-primary-active' => '#047a42',
                '--xk-primary-soft' => '#e6f7ee',
                '--xk-grad' => 'linear-gradient(90deg, #047a42 0%, #069a55 55%, #07c160 100%)',
                '--xk-grad-soft' => 'linear-gradient(135deg, #e6f7ee 0%, #eefaf3 100%)',
                '--xk-grad-hero' => 'linear-gradient(135deg, #047a42 0%, #069a55 50%, #07c160 100%)',
                '--xk-bg' => '#f4f8f5',
                '--xk-surface' => '#ffffff',
                '--xk-border' => '#e4ece6',
                '--xk-border-strong' => '#d6e0d8',
                '--xk-text' => '#1f2a24',
                '--xk-text-2' => '#5f6f66',
                '--xk-text-3' => '#8b968e',
                '--xk-muted' => '#5f6f66',
                '--xk-success' => '#07c160',
                '--xk-warning' => '#d97706',
                '--xk-danger' => '#dc2626',
                '--xk-info' => '#0e7490',
                '--xk-radius' => '14px',
                '--xk-radius-sm' => '10px',
                '--xk-title-radius' => '10px',
                '--xk-title-font' => '17px',
                '--xk-title-icon' => '18px',
                '--xk-header-h' => '56px',
                '--xk-footer-h' => '62px',
                '--xk-shadow' => '0 4px 16px rgba(31, 42, 36, .07)',
                '--xk-shadow-pop' => '0 18px 48px rgba(31, 42, 36, .18)',
                '--xk-btn-hover' => '#047a42',
                '--xk-brand-deep' => '#035f34',
                '--xk-link-blue' => '#069a55',
                '--xk-header-shadow' => '0 4px 18px rgba(6, 154, 85, .28)',
                '--xk-msg-ring' => '0 0 0 2px rgba(11, 95, 255, .45)',
                '--xk-focus-ring' => '0 0 0 3px rgba(6, 154, 85, .12)',
                '--xk-focus-border' => '#86e3b1',
                '--xk-icon-glow' => '0 4px 10px rgba(6, 154, 85, .12)',
                '--xk-icon-blue' => '#069a55',
                '--xk-hover-soft' => '#e6f7ee',
                '--xk-hover-border' => '#b5e8ca',
                '--xk-soft-border' => '#c0ecd0',
                '--xk-member-border' => '#aae4c2',
                '--xk-teal' => '#0f766e',
                '--xk-teal-deep' => '#0d5f58',
                '--xk-teal-light' => '#0d9488',
                '--xk-success-deep' => '#059a4c',
                '--xk-success-glow' => '0 4px 12px rgba(7, 193, 96, .3)',
                '--xk-success-soft' => '#d1fae5',
                '--xk-success-text' => '#065f46',
                '--xk-soft-ring' => 'rgba(78, 115, 223, 0.08)',
                '--xk-grad-copy-a' => '#667eea',
                '--xk-grad-copy-b' => '#764ba2',
                '--xk-tone-blue' => '#4e73df',
                '--xk-tone-green' => '#1cc88a',
                '--xk-tone-purple' => '#8b5cf6',
                '--xk-tone-red' => '#f97316',
            ],
        ],
        'e' => [
            'label' => 'E 翡翠青',
            'desc' => 'teal 系 · 清爽专业国际范',
            'tokens' => [
                '--xk-primary' => '#0d9488',
                '--xk-primary-hover' => '#0b8378',
                '--xk-primary-active' => '#0f766e',
                '--xk-primary-soft' => '#e4f5f2',
                '--xk-grad' => 'linear-gradient(90deg, #115e59 0%, #0d9488 55%, #14b8a6 100%)',
                '--xk-grad-soft' => 'linear-gradient(135deg, #e4f5f2 0%, #e9f5f8 100%)',
                '--xk-grad-hero' => 'linear-gradient(135deg, #115e59 0%, #0d9488 50%, #14b8a6 100%)',
                '--xk-bg' => '#f2f7f6',
                '--xk-surface' => '#ffffff',
                '--xk-border' => '#e0eae8',
                '--xk-border-strong' => '#d1dedb',
                '--xk-text' => '#15302b',
                '--xk-text-2' => '#5c7370',
                '--xk-text-3' => '#8ba19c',
                '--xk-muted' => '#5c7370',
                '--xk-success' => '#16a34a',
                '--xk-warning' => '#d97706',
                '--xk-danger' => '#dc2626',
                '--xk-info' => '#0369a1',
                '--xk-radius' => '14px',
                '--xk-radius-sm' => '10px',
                '--xk-title-radius' => '10px',
                '--xk-title-font' => '17px',
                '--xk-title-icon' => '18px',
                '--xk-header-h' => '56px',
                '--xk-footer-h' => '62px',
                '--xk-shadow' => '0 4px 16px rgba(21, 48, 43, .08)',
                '--xk-shadow-pop' => '0 18px 48px rgba(21, 48, 43, .20)',
                '--xk-btn-hover' => '#0f766e',
                '--xk-brand-deep' => '#115e59',
                '--xk-link-blue' => '#0d9488',
                '--xk-header-shadow' => '0 4px 18px rgba(13, 148, 136, .28)',
                '--xk-msg-ring' => '0 0 0 2px rgba(11, 95, 255, .45)',
                '--xk-focus-ring' => '0 0 0 3px rgba(13, 148, 136, .12)',
                '--xk-focus-border' => '#7fd8cf',
                '--xk-icon-glow' => '0 4px 10px rgba(13, 148, 136, .12)',
                '--xk-icon-blue' => '#0d9488',
                '--xk-hover-soft' => '#e4f5f2',
                '--xk-hover-border' => '#b2e3dc',
                '--xk-soft-border' => '#bfe9e3',
                '--xk-member-border' => '#a8e2da',
                '--xk-teal' => '#0f766e',
                '--xk-teal-deep' => '#0d5f58',
                '--xk-teal-light' => '#0d9488',
                '--xk-success-deep' => '#12813b',
                '--xk-success-glow' => '0 4px 12px rgba(22, 163, 74, .3)',
                '--xk-success-soft' => '#d1fae5',
                '--xk-success-text' => '#065f46',
                '--xk-soft-ring' => 'rgba(78, 115, 223, 0.08)',
                '--xk-grad-copy-a' => '#667eea',
                '--xk-grad-copy-b' => '#764ba2',
                '--xk-tone-blue' => '#4e73df',
                '--xk-tone-green' => '#1cc88a',
                '--xk-tone-purple' => '#8b5cf6',
                '--xk-tone-red' => '#f97316',
            ],
        ],
        'f' => [
            'label' => 'F 湖光青',
            'desc' => 'cyan→emerald 渐变 · 最具教育感（默认皮肤）',
            'tokens' => [
                '--xk-primary' => '#0891b2',
                '--xk-primary-hover' => '#0783a2',
                '--xk-primary-active' => '#0e7490',
                '--xk-primary-soft' => '#e3f4fa',
                '--xk-grad' => 'linear-gradient(90deg, #0891b2 0%, #0d9488 52%, #10b981 100%)',
                '--xk-grad-soft' => 'linear-gradient(135deg, #e3f4fa 0%, #e4f8f0 100%)',
                '--xk-grad-hero' => 'linear-gradient(135deg, #0891b2 0%, #0d9488 50%, #10b981 100%)',
                '--xk-bg' => '#f2f7f8',
                '--xk-surface' => '#ffffff',
                '--xk-border' => '#dfeaec',
                '--xk-border-strong' => '#cfdde2',
                '--xk-text' => '#13262b',
                '--xk-text-2' => '#5b7078',
                '--xk-text-3' => '#8ba0a8',
                '--xk-muted' => '#5b7078',
                '--xk-success' => '#16a34a',
                '--xk-warning' => '#ca8a04',
                '--xk-danger' => '#dc2626',
                '--xk-info' => '#0284c7',
                '--xk-radius' => '14px',
                '--xk-radius-sm' => '10px',
                '--xk-title-radius' => '10px',
                '--xk-title-font' => '17px',
                '--xk-title-icon' => '18px',
                '--xk-header-h' => '56px',
                '--xk-footer-h' => '62px',
                '--xk-shadow' => '0 4px 16px rgba(19, 38, 43, .08)',
                '--xk-shadow-pop' => '0 18px 48px rgba(19, 38, 43, .20)',
                '--xk-btn-hover' => '#0e7490',
                '--xk-brand-deep' => '#155e75',
                '--xk-link-blue' => '#0891b2',
                '--xk-header-shadow' => '0 4px 18px rgba(8, 145, 178, .28)',
                '--xk-msg-ring' => '0 0 0 2px rgba(11, 95, 255, .45)',
                '--xk-focus-ring' => '0 0 0 3px rgba(8, 145, 178, .12)',
                '--xk-focus-border' => '#7fd4e8',
                '--xk-icon-glow' => '0 4px 10px rgba(8, 145, 178, .12)',
                '--xk-icon-blue' => '#0891b2',
                '--xk-hover-soft' => '#e3f4fa',
                '--xk-hover-border' => '#b5e2ee',
                '--xk-soft-border' => '#c2e8f2',
                '--xk-member-border' => '#abdfef',
                '--xk-teal' => '#0f766e',
                '--xk-teal-deep' => '#0d5f58',
                '--xk-teal-light' => '#0d9488',
                '--xk-success-deep' => '#12813b',
                '--xk-success-glow' => '0 4px 12px rgba(22, 163, 74, .3)',
                '--xk-success-soft' => '#d1fae5',
                '--xk-success-text' => '#065f46',
                '--xk-soft-ring' => 'rgba(78, 115, 223, 0.08)',
                '--xk-grad-copy-a' => '#667eea',
                '--xk-grad-copy-b' => '#764ba2',
                '--xk-tone-blue' => '#4e73df',
                '--xk-tone-green' => '#1cc88a',
                '--xk-tone-purple' => '#8b5cf6',
                '--xk-tone-red' => '#f97316',
            ],
        ],
    ];

    /** 全部预设（含 default）：key => {label, desc, tokens} */
    public static function all(): array
    {
        return self::PRESETS;
    }

    /** 合法皮肤 key 白名单（不含 default 的可持久化集合 = 全部 key） */
    public static function keys(): array
    {
        return array_keys(self::PRESETS);
    }

    public static function label(string $key): string
    {
        return self::PRESETS[$key]['label'] ?? $key;
    }

    /** 当前生效皮肤 key：system_settings.ui_skin，白名单外（含缺失）一律 default */
    public static function currentKey(): string
    {
        $raw = '';
        try {
            if (class_exists(\Plugin\course\CourseRecordService::class)) {
                $raw = \Plugin\course\CourseRecordService::getSetting(self::SETTING_KEY, 'default');
            }
        } catch (\Throwable) {
            return 'default';
        }
        return isset(self::PRESETS[$raw]) ? $raw : 'default';
    }

    /** 某套皮肤的 :root 覆盖 CSS（default / 未知 key 返回 ''） */
    public static function css(string $key): string
    {
        $tokens = self::PRESETS[$key]['tokens'] ?? [];
        if ($tokens === []) {
            return '';
        }
        $pairs = [];
        foreach ($tokens as $name => $value) {
            // 双白名单：token 名与值均为服务端常量，仍做字符级净化防意外
            if (!preg_match('/^--xk-[a-z0-9-]+$/', (string)$name)) {
                continue;
            }
            $clean = preg_match('/^[#A-Za-z0-9 ,.%()\/-]+$/', (string)$value) ? (string)$value : '';
            if ($clean !== '') {
                $pairs[] = $name . ':' . $clean;
            }
        }
        return $pairs === [] ? '' : ':root{' . implode(';', $pairs) . '}';
    }

    /** 样式注入标签：default / 非法值返回 ''（不注入） */
    public static function styleTag(): string
    {
        $key = self::currentKey();
        if ($key === 'default') {
            return '';
        }
        $css = self::css($key);
        return $css !== '' ? '<style id="xk-skin">' . $css . '</style>' : '';
    }
}
