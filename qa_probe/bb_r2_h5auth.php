<?php
/** 黑D+黑E 黑盒探针：
 * D1 未配置 mp_h5_base_url → tenant/info 回落站点默认（h5LoginUrl 含 SITE_URL 前缀）
 * D2 配置后 → h5LoginUrl 前缀为配置地址（含正确 tenant 参数），shutdown 还原
 * E1 requireRole 无权限 → 统一 403 页（主文案 + 状态码）
 * E2 未登录访问受守卫页 → 302 跳登录页
 */
declare(strict_types=1);
require __DIR__ . '/bb_r2_lib.php';

use App\Core\Db;

$BB_FAILS = 0;
$tag = 'h5-auth';

$slug = 'demo';
$tid = (int)Db::scalar('SELECT id FROM tenants WHERE slug=?', [$slug]);

// ---- 黑D ----
$old = (string)(Db::first("SELECT setting_value FROM system_settings WHERE setting_key='mp_h5_base_url' AND tenant_id=?", [$tid])['setting_value'] ?? '');
Db::execute("DELETE FROM system_settings WHERE setting_key='mp_h5_base_url' AND tenant_id=?", [$tid]);

[$code, $body] = bb_http('', BB_BASE . '/v2.php?_r=mp%2Ftenant%2Finfo&tenant=' . $slug);
$d1 = json_decode($body, true);
$siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
bb_check($code === 200 && ($d1['ok'] ?? false) === true && str_contains((string)($d1['h5LoginUrl'] ?? ''), $siteUrl),
    "D1 未配置回落站点默认（h5={$d1['h5LoginUrl']}）");

Db::execute("INSERT INTO system_settings (setting_key, setting_value, tenant_id) VALUES ('mp_h5_base_url', 'https://m.example.com', ?)", [$tid]);
[$code, $body] = bb_http('', BB_BASE . '/v2.php?_r=mp%2Ftenant%2Finfo&tenant=' . $slug);
$d2 = json_decode($body, true);
bb_check($code === 200 && str_starts_with((string)($d2['h5LoginUrl'] ?? ''), 'https://m.example.com/index.php?app=tenant&tenant=' . $slug . '&action=login'),
    "D2 配置后前缀生效（h5={$d2['h5LoginUrl']}）");
// 还原
if ($old !== '') {
    Db::execute("INSERT INTO system_settings (setting_key, setting_value, tenant_id) VALUES ('mp_h5_base_url', ?, ?)", [$old, $tid]);
} else {
    Db::execute("DELETE FROM system_settings WHERE setting_key='mp_h5_base_url' AND tenant_id=?", [$tid]);
}

// ---- 黑E E1：requireRole 403 统一页（用学员身份访问管理页）----
$stu = bb_mkuser('estu', 1);
$sSess = bb_login($stu['username']);
[$code, $body] = bb_http($sSess['jar'], BB_BASE . '/v2.php?_r=system%2Fsettings');
bb_check($code === 403 && str_contains($body, '您没有访问该页面的权限'),
    "E1 无权限 → 统一 403 页（{$code}）");

// ---- 黑E E2：未登录访问受守卫页 → 302 登录 ----
$jar = sys_get_temp_dir() . '/bb_r2_e2_anon.txt';
@unlink($jar);
$ch = curl_init(BB_BASE . '/v2.php?_r=system%2Fsettings');
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_HEADER => true]);
$resp = (string)curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$loc = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
curl_close($ch);
bb_check($code === 302 && str_contains(str_replace('%2F', '/', $loc), 'auth/login'), "E2 未登录 → 302 登录页（{$code}，Location={$loc}）");

bb_summary($tag);
exit($BB_FAILS === 0 ? 0 : 1);
