<?php
/** GET 表单回归（bb_r3_getforms）：模拟浏览器提交（action query 被丢弃，仅表单字段生效），
 *  验证 6 个筛选/搜索表单的 _r 路由经 hidden 字段提交后不丢路由（2026-12-16 手机「查询」404）。 */
declare(strict_types=1);
require __DIR__ . '/bb_r2_lib.php';

$BB_FAILS = 0;
$tag = 'getforms';
$adm = bb_mkuser('gf', 3);
$a = bb_login($adm['username']);
// points 管理页被套餐开关挡住：临时为测试套餐开启（脚本退出自清）
bb_enable_plan_features([10]); // features.id=10 → points.manage

$cases = [
    'student/idle'   => 'student/idle',
    'student'        => 'student',
    'student/trash'  => 'student/trash',
    'homework'       => 'homework',
    'points'         => 'points',
    'news'           => 'news',
];

foreach ($cases as $page => $wantRoute) {
    // 回收站搜索框仅 total>0 或有搜索词时渲染：源页带 search=x（注意是 & 不是 ?，避免双 ? 断链）
    $suffix = $page === 'student/trash' ? '&search=x' : '';
    [$code, $html] = bb_http($a['jar'], BB_BASE . '/v2.php?_r=' . rawurlencode($page) . $suffix);
    if ($code !== 200) {
        echo "  ✗ 源页 {$page} -> {$code}\n";
        $BB_FAILS++;
        continue;
    }
    if (!preg_match('/<form[^>]*method="get"[^>]*action="([^"]*)"[^>]*>(.*?)<\/form>/is', $html, $m)) {
        echo "  ✗ 源页 {$page} 无 GET 表单\n";
        $BB_FAILS++;
        continue;
    }
    $action = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    $form = $m[2];
    // action 不得再携带 query（GET 提交时必丢，属历史根因）
    if (str_contains($action, '?')) {
        echo "  ✗ {$page} 的 GET form action 仍带 query: {$action}\n";
        $BB_FAILS++;
    }
    preg_match_all('/<input[^>]*type="hidden"[^>]*name="([^"]+)"[^>]*value="([^"]*)"/i', $form, $hm, PREG_SET_ORDER);
    $fields = [];
    foreach ($hm as $one) {
        $fields[html_entity_decode($one[1], ENT_QUOTES, 'UTF-8')] = html_entity_decode($one[2], ENT_QUOTES, 'UTF-8');
    }
    if (($fields['_r'] ?? '') !== $wantRoute) {
        echo "  ✗ {$page} hidden _r=" . ($fields['_r'] ?? '(无)') . " 期望 {$wantRoute}\n";
        $BB_FAILS++;
        continue;
    }
    // 浏览器只提交表单字段：action 去 query 后重拼（相对 action 补站点前缀）
    $submitUrl = (str_starts_with($action, '/') ? BB_BASE : '') . $action . '?' . http_build_query($fields);
    [$code2, $body2] = bb_http($a['jar'], $submitUrl);
    $notFound = str_contains($body2, '404未找到路由');
    if ($code2 !== 200 || $notFound) {
        echo "  ✗ {$page} 提交 GET 表单 -> {$code2}" . ($notFound ? ' (404未找到路由)' : '') . "\n";
        $BB_FAILS++;
    } else {
        echo "  ✓ {$page} GET 表单提交 200，hidden _r={$wantRoute}\n";
    }
}

// 裸 /v2.php 兜底（GET 表单 query 全丢时的最后安全网）
[$code3] = bb_http($a['jar'], BB_BASE . '/v2.php');
if ($code3 !== 302) {
    echo "  ✗ 裸 /v2.php -> {$code3}（期望 302 首页）\n";
    $BB_FAILS++;
} else {
    echo "  ✓ 裸 /v2.php -> 302 首页兜底\n";
}

echo $BB_FAILS === 0 ? "\n[{$tag}] ALL PASS\n" : "\n[{$tag}] FAILS: {$BB_FAILS}\n";
exit($BB_FAILS === 0 ? 0 : 1);
