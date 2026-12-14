<?php
/** PM 三轮修复验证探针（白R3-1/3/4 落地后回归）：
 * P1 白R3-1：demo Host + ?tenant=u13785082027（t9）→ h5LoginUrl 前缀应取 t9 配置而非 demo 的（修复前串配置）
 * P2 白R3-4：checkin 打卡 image_path 传数组 → 正常解析不产生 "Array"
 * P3 白R3-3 抽查：course name 101 字 → 表单错误（101 上限 100）
 * 数据 shutdown 自清。
 */
declare(strict_types=1);
require __DIR__ . '/bb_r2_lib.php';

use App\Core\Db;

$BB_FAILS = 0;
$tag = 'pm-r3';
bb_enable_plan_features([8, 9]);

// ---- P1 白R3-1：跨租户 H5 前缀归属 ----
$t9 = 'u13785082027';
$t9id = (int)Db::scalar('SELECT id FROM tenants WHERE slug=?', [$t9]);
$old1 = (string)(Db::first("SELECT setting_value FROM system_settings WHERE setting_key='mp_h5_base_url' AND tenant_id=?", [1])['setting_value'] ?? '');
$old9 = (string)(Db::first("SELECT setting_value FROM system_settings WHERE setting_key='mp_h5_base_url' AND tenant_id=?", [$t9id])['setting_value'] ?? '');
Db::execute("DELETE FROM system_settings WHERE setting_key='mp_h5_base_url' AND tenant_id IN (1,?)", [$t9id]);
Db::execute("INSERT INTO system_settings (setting_key,setting_value,tenant_id) VALUES ('mp_h5_base_url','https://base-demo.example.com',1)", );
Db::execute("INSERT INTO system_settings (setting_key,setting_value,tenant_id) VALUES ('mp_h5_base_url','https://base-t9.example.com',?)", [$t9id]);

// 模拟 A 域名(demo 解析)上下文访问 t9 的公开 tenant/info
$ch = curl_init(BB_BASE . '/v2.php?_r=mp%2Ftenant%2Finfo&tenant=' . $t9);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: 127.0.0.1:8910']]);
$body = (string)curl_exec($ch);
curl_close($ch);
$d = json_decode($body, true);
bb_check(str_starts_with((string)($d['h5LoginUrl'] ?? ''), 'https://base-t9.example.com/index.php?app=tenant&tenant=' . $t9),
    "P1 t9 payload 用 t9 前缀（h5={$d['h5LoginUrl']}）");
// 还原
Db::execute("DELETE FROM system_settings WHERE setting_key='mp_h5_base_url' AND tenant_id IN (1,?)", [$t9id]);
if ($old1 !== '') { Db::execute("INSERT INTO system_settings (setting_key,setting_value,tenant_id) VALUES ('mp_h5_base_url',?,1)", [$old1]); }
if ($old9 !== '') { Db::execute("INSERT INTO system_settings (setting_key,setting_value,tenant_id) VALUES ('mp_h5_base_url',?,?)", [$old9, $t9id]); }

// ---- P2 白R3-4：image_path 数组入参 ----
$adm = bb_mkuser('padm', 3);
$stu = bb_mkuser('pstu', 1);
$aSess = bb_login($adm['username']);
$sSess = bb_login($stu['username']);
$tokA = bb_csrf($aSess['jar'], BB_BASE . '/v2.php?_r=checkin');
$hdrA = ['X-CSRF-Token: ' . $tokA];
$today = date('Y-m-d');
// 建任务（登记自清）
[$code] = bb_http($aSess['jar'], BB_BASE . '/v2.php?_r=checkin%2Fcreate', [
    'title' => 'bb_r3数组图任务', 'days' => '7', 'start_date' => $today, 'end_date' => $today,
    'participants' => (string)$stu['id'],
], $hdrA);
$taskId = (int)Db::scalar("SELECT id FROM checkin_tasks WHERE title='bb_r3数组图任务' AND tenant_id=1 ORDER BY id DESC LIMIT 1");
bb_reg('checkin_tasks', $taskId);
bb_check($taskId > 0, "P2 前置：任务创建（id={$taskId}）");
// 学员打卡：image_path 以数组形式提交
$tokS = bb_csrf($sSess['jar'], BB_BASE . '/v2.php?_r=auth/login');
$hdrS = ['X-CSRF-Token: ' . $tokS];
$ch = curl_init(BB_BASE . '/v2.php?_r=checkin%2Fcheckin%2F' . $taskId);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $sSess['jar'], CURLOPT_COOKIEJAR => $sSess['jar'],
    CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query([
        'checkin_date' => $today, 'content' => 'bb_r3数组图打卡',
        'image_path' => ['/uploads/bb_r3_a.jpg', '/uploads/bb_r3_b.jpg'],
        '_csrf' => $tokS,
    ]),
]);
$resp = (string)curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
$rec = Db::first("SELECT id, image_path, image_path2, image_path3 FROM checkin_records WHERE task_id=? AND student_id=? ORDER BY id DESC LIMIT 1", [$taskId, $stu['id']]);
$all = $rec ? implode('|', [(string)$rec['image_path'], (string)$rec['image_path2'], (string)$rec['image_path3']]) : '';
$okImgs = str_contains($all, 'bb_r3_a.jpg') && str_contains($all, 'bb_r3_b.jpg') && !str_contains($all, 'Array');
if ($rec) { bb_reg('checkin_records', (int)$rec['id']); }
bb_check($code === 302 && $okImgs, "P2 数组 image_path 正常解析两张（code={$code}，img={$all}）");

// ---- P3 白R3-3 抽查：course name 101 字 ----
$adm2 = bb_mkuser('padm2', 3);
$a2 = bb_login($adm2['username']);
$tok2 = bb_csrf($a2['jar'], BB_BASE . '/v2.php?_r=course');
$hdr2 = ['X-CSRF-Token: ' . $tok2];
[$code, $body] = bb_http($a2['jar'], BB_BASE . '/v2.php?_r=course%2Fcreate', [
    'name' => str_repeat('课', 101), 'course_type' => '1', 'price' => '100',
    'total_lessons' => '10', 'duration' => '45', 'status' => '1',
], $hdr2);
bb_check($code === 200 && str_contains($body, '课程名称不能超过100字'), "P3 课程名101字 → 表单错误（{$code}）");

bb_summary($tag);
exit($BB_FAILS === 0 ? 0 : 1);
