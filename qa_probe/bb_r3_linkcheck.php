<?php
/** 全站链接体检 v2（bb_r3_linkcheck）：只测 <a href> 的 GET 链接（保留完整 query），
 *  seed 从 admin-home 实取 + 固定高频页；页面级 404 与断链分别报告。 */
declare(strict_types=1);
require __DIR__ . '/bb_r2_lib.php';

$BB_FAILS = 0;
$tag = 'linkcheck';

$adm = bb_mkuser('lk2', 3);
$a = bb_login($adm['username']);

$seeds = ['portal/admin-home', 'student', 'student/idle', 'course', 'checkin', 'mc',
    'homework', 'copybook', 'points', 'points/products', 'system/teachers',
    'system/income', 'banner', 'news', 'portal/videos', 'portal/pages',
    'system/menus', 'system/settings', 'system/subscribe', 'system/campus',
    'portal/notices', 'referral/promoters', 'referral/commissions', 'referral/withdraw',
    'portal/campus-poster', 'portal/poster-bg', 'portal/message/list'];

$pages = [];
$links = [];   // 完整相对query串 => 来源页
$queue = $seeds;
$seen = [];

while ($queue && count($pages) < 80) {
    $r = array_shift($queue);
    if (isset($seen[$r])) continue;
    $seen[$r] = true;
    // 爬取环排除：logout（访问即登出污染会话）、*/delete/*（动作型删除端点），
    //  2026-12-14 定位：之前误判 message/list 为毒链接，实为 seed 顺序恰排在 logout 前一页
    if (preg_match('#^(portal/logout$|.*/delete/.*)#', $r)) continue;
    [$code, $html] = bb_http($a['jar'], BB_BASE . '/v2.php?_r=' . str_replace('/', '%2F', $r));
    $pages[$r] = $code;
    if ($code !== 200) continue;
    // 只取 <a> 标签的 href（form action 是 POST 端点，跳过）
    if (preg_match_all('/<a[^>]+href="([^"]*_r=[^"]*)"/', $html, $m)) {
        foreach ($m[1] as $href) {
            $q = parse_url($href, PHP_URL_QUERY) ?: '';
            if ($q === '' || !preg_match('/_r=/', $q)) continue;
            $r2 = $q;
            if (!isset($links[$r2]) && !isset($seen[$r2])) {
                $links[$r2] = $r;
                $queue[] = preg_replace('/^_r=/', '', rawurldecode($q));
            }
        }
    }
}

$bad = [];
// 体检排除项：登出链接会话破坏型（爬虫点它=主动登出，后续页全 302、hour-backup 类无守卫页 403，
//  2026-12-14 定位：之前误判 message/list 为毒链接，实为 seed 顺序恰排在 logout 前一页）；
//  news/view/{draft} 草稿预览 404 为旧版同口径归档项。
$excluded = ['portal/logout'];
$known = ['_r=news%2Fview%2F157'];
// 动作型链接排除：logout（会话破坏）、delete 路径（GET+CSRF 删除端点，真实 UI 由 confirm 触发）
$isActionLink = static function (string $rDecoded): bool {
    if ($rDecoded === 'portal/logout') return true;
    return (bool)preg_match('#/delete/#', $rDecoded);
};
foreach ($links as $q => $from) {
    $rDecoded = preg_replace('/^_r=/', '', rawurldecode($q));
    if ($isActionLink($rDecoded)) {
        continue;
    }
    [$code] = bb_http($a['jar'], BB_BASE . '/v2.php?' . $q);
    // 高频连发偶发 403（session 文件锁竞争伪影）：失败重试一次再定论
    if (($code !== 200 && $code !== 302)) {
        [$code2] = bb_http($a['jar'], BB_BASE . '/v2.php?' . $q);
        $code = $code2;
    }
    if ($code !== 200 && $code !== 302) {
        if (in_array($q, $known, true)) {
            echo "  ~ 已知归档 ?{$q} ({$code}) 来自 {$from}\n";
            continue;
        }
        $bad[] = [$q, $code, $from];
    }
}

echo "访问页面 " . count($pages) . "，<a> 链接 " . count($links) . " 个\n";
foreach ($pages as $p => $c) {
    if ($c !== 200 && $c !== 302) { echo "  ✗ 页面 {$p} -> {$c}\n"; $BB_FAILS++; }
}
foreach ($bad as [$q, $c, $from]) { echo "  ✗ 断链 ?{$q} ({$c}) 来自 {$from}\n"; $BB_FAILS++; }
echo $BB_FAILS === 0 ? "\n[{$tag}] ALL PASS\n" : "\n[{$tag}] FAILS: {$BB_FAILS}\n";
exit($BB_FAILS === 0 ? 0 : 1);
