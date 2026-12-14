<?php
/** 黑R2-2 黑盒：checkin 任务创建边界 / 重复打卡 / 补卡开关 / 跨租户隔离。自建 bb_r2_ 数据自清。 */
declare(strict_types=1);
require __DIR__ . '/bb_r2_lib.php';

use App\Core\Db;

$BB_FAILS = 0;
bb_enable_plan_features([8, 9]);
$adm = bb_mkuser('cadm', 3);
$tea = bb_mkuser('ctea', 2);
$stu = bb_mkuser('cstu', 1);
$aSess = bb_login($adm['username']);
$tSess = bb_login($tea['username']);
$sSess = bb_login($stu['username']);
$sid = $stu['id'];
$tag = 'checkin';

$tokA = bb_csrf($aSess['jar'], BB_BASE . '/v2.php?_r=checkin');
$hdrA = ['X-CSRF-Token: ' . $tokA];
$create = BB_BASE . '/v2.php?_r=checkin%2Fcreate';
$today = date('Y-m-d');
$yest = date('Y-m-d', strtotime('-1 day'));

// ---- 任务创建边界 ----
[$code, $body] = bb_http($aSess['jar'], $create, [
    'title' => 'bb_r2倒置任务', 'days' => '7', 'start_date' => $today, 'end_date' => $yest,
    'participants' => (string)$sid,
], $hdrA);
bb_check($code === 200 && str_contains($body, '结束日期不能早于开始日期'), "C1 日期倒置 → 表单报错（{$code}）");

[$code, $body] = bb_http($aSess['jar'], $create, [
    'title' => 'bb_r2无人任务', 'days' => '7', 'start_date' => $today, 'end_date' => $today,
    'participants' => '',
], $hdrA);
bb_check($code === 200 && str_contains($body, '请至少选择一名参与学生'), "C2 无参与学生 → 表单报错（{$code}）");

[$code, $body] = bb_http($aSess['jar'], $create, [
    'title' => str_repeat('标', 150), 'days' => '7', 'start_date' => $today, 'end_date' => $today,
    'participants' => (string)$sid,
], $hdrA);
echo "  [i] 超长标题(150字)响应码={$code}\n";
if ($code === 500) {
    bb_check(false, 'C3 任务标题 150 字（>varchar100）→ 500 未处理数据库异常');
}
$tidLong = 0;
if ($code === 302) {
    $tidLong = (int)Db::scalar('SELECT id FROM checkin_tasks WHERE tenant_id=1 ORDER BY id DESC LIMIT 1');
    bb_reg('checkin_tasks', $tidLong);
    bb_reg('checkin_records', 0);
}

// 正常任务：昨天~今天，允许补卡（默认1）
[$code] = bb_http($aSess['jar'], $create, [
    'title' => 'bb_r2任务A', 'days' => '7', 'start_date' => $yest, 'end_date' => $today,
    'participants' => (string)$sid,
], $hdrA);
$tid = (int)Db::scalar("SELECT id FROM checkin_tasks WHERE title='bb_r2任务A' AND tenant_id=1");
bb_check($tid > 0, "前置：任务A创建（id={$tid}）");
bb_reg('checkin_tasks', $tid);

$chkin = BB_BASE . '/v2.php?_r=checkin%2Fcheckin%2F' . $tid;
$tokS = bb_csrf($sSess['jar'], BB_BASE . '/v2.php?_r=auth/login');
$hdrS = ['X-CSRF-Token: ' . $tokS];

// 边界：内容为空 / 日期非法 / 期外
[$code, $body] = bb_http($sSess['jar'], $chkin, ['checkin_date' => $today, 'content' => '  '], $hdrS);
bb_check($code === 200 && str_contains($body, '打卡内容不能为空'), "C4 空内容 → 拦截（{$code}）");
[$code, $body] = bb_http($sSess['jar'], $chkin, ['checkin_date' => '2026-13-40', 'content' => 'x'], $hdrS);
// 2026-12-14 批次2 后打卡走 CheckinService::addRecord（对齐旧 checkin_record 必填图+区间校验）；
// 非法日历日（13月40日）过正则后被区间校验拦截，checkdate 统一校验属批次3 F11（黑R2-6 共同缺陷）
bb_check($code === 200 && (str_contains($body, '打卡日期格式不正确') || str_contains($body, '打卡日期必须在任务期内')), "C5 非法日期 → 拦截（{$code}）");
[$code, $body] = bb_http($sSess['jar'], $chkin, ['checkin_date' => '2030-01-01', 'content' => 'x'], $hdrS);
bb_check($code === 200 && str_contains($body, '打卡日期必须在任务期内'), "C6 期外日期 → 拦截（{$code}）");

// 正常打卡今天（旧 checkin_record.php:176 必填至少1张图，service 对齐；带 image_path）
[$code] = bb_http($sSess['jar'], $chkin, ['checkin_date' => $today, 'content' => 'bb_r2今日打卡', 'image_path' => 'https://example.test/bb_r2_a.jpg'], $hdrS);
$rec1 = (int)Db::scalar('SELECT id FROM checkin_records WHERE task_id=? AND student_id=? AND checkin_date=?', [$tid, $sid, $today]);
bb_check($code === 302 && $rec1 > 0, "C7 正常打卡成功（record={$rec1}）");
bb_reg('checkin_records', $rec1);

// 重复打卡同一天
[$code, $body] = bb_http($sSess['jar'], $chkin, ['checkin_date' => $today, 'content' => 'bb_r2重复打卡', 'image_path' => 'https://example.test/bb_r2_a.jpg'], $hdrS);
bb_check($code === 200 && str_contains($body, '该日期已打卡'), "C8 重复打卡同日 → 拦截（{$code}）");
$cnt = (int)Db::scalar('SELECT COUNT(*) FROM checkin_records WHERE task_id=? AND student_id=? AND checkin_date=?', [$tid, $sid, $today]);
bb_check($cnt === 1, "C8b 确未产生第二条记录（实际 {$cnt}）");

// ---- 补卡开关（allow_makeup=0）后补昨日 ----
$tokT = bb_csrf($tSess['jar'], BB_BASE . '/v2.php?_r=checkin');
$hdrT = ['X-CSRF-Token: ' . $tokT];
// 老师非创建者切换补卡开关 → 应无效（守卫：管理员或创建者）
bb_http($tSess['jar'], BB_BASE . '/v2.php?_r=checkin%2Ftoggle-makeup%2F' . $tid, ['allow_makeup' => '0'], $hdrT);
$mk = (int)Db::scalar('SELECT allow_makeup FROM checkin_tasks WHERE id=?', [$tid]);
bb_check($mk === 1, "C9 非创建者老师切换补卡开关无效（allow_makeup 仍 {$mk}）");
// 管理员关闭补卡
bb_http($aSess['jar'], BB_BASE . '/v2.php?_r=checkin%2Ftoggle-makeup%2F' . $tid, ['allow_makeup' => '0'], $hdrA);
$mk = (int)Db::scalar('SELECT allow_makeup FROM checkin_tasks WHERE id=?', [$tid]);
bb_check($mk === 0, "C10 管理员关闭补卡生效（allow_makeup={$mk}）");
// 学员 H5 补昨日（allow_makeup=0）→ 旧版应拦「该任务不允许补卡」
[$code, $body] = bb_http($sSess['jar'], $chkin, ['checkin_date' => $yest, 'content' => 'bb_r2补卡测试', 'image_path' => 'https://example.test/bb_r2_c.jpg'], $hdrS);
$rec2 = (int)Db::scalar('SELECT id FROM checkin_records WHERE task_id=? AND student_id=? AND checkin_date=?', [$tid, $sid, $yest]);
if ($rec2 > 0) {
    bb_reg('checkin_records', $rec2);
    $im = (int)Db::scalar('SELECT is_makeup FROM checkin_records WHERE id=?', [$rec2]);
    bb_check(false, "C11 allow_makeup=0 时 H5 补卡仍成功（record={$rec2}，is_makeup={$im}）——旧版应拦「该任务不允许补卡」");
} else {
    bb_check($code === 200 && str_contains($body, '补卡'), "C11 allow_makeup=0 时补卡被拦（{$code}）");
}

// ---- 跨租户/越权 ----
// 造一条 tenant_id=999 的任务（自清）
$xid = (int)Db::insert('checkin_tasks', [
    'title' => 'bb_r2他租任务', 'days' => 7, 'start_date' => $yest, 'end_date' => $today,
    'creator_id' => 0, 'status' => 1, 'rest_dates' => '[]',
    'participant_students' => json_encode([$sid]), 'tenant_id' => 999, 'campus_id' => 0,
    'created_at' => date('Y-m-d H:i:s'),
]);
bb_reg('checkin_tasks', $xid);
[$code, $body] = bb_http($aSess['jar'], BB_BASE . '/v2.php?_r=checkin%2Fedit%2F' . $xid);
bb_check($code === 404, "C12 跨租户任务 edit → 404（实际 {$code}）");
[$code, $body] = bb_http($sSess['jar'], BB_BASE . '/v2.php?_r=checkin%2Fcheckin%2F' . $xid, ['checkin_date' => $today, 'content' => 'x'], $hdrS);
bb_check($code === 404, "C13 跨租户任务打卡 → 404（实际 {$code}）");

// 未参与学生
$stu2 = bb_mkuser('cstu2', 1);
$s2 = bb_login($stu2['username']);
$tokS2 = bb_csrf($s2['jar'], BB_BASE . '/v2.php?_r=auth/login');
[$code, $body] = bb_http($s2['jar'], $chkin, ['checkin_date' => $today, 'content' => 'x', 'image_path' => 'https://example.test/bb_r2_b.jpg'], ['X-CSRF-Token: ' . $tokS2]);
// 2026-12-14 批次2：未参与经 service 返回错误落打卡表单页（旧版为 flash+redirect，非 404）
bb_check($code === 200 && str_contains($body, '未参与'), "C14 未参与学员打卡 → 落页拦截（{$code}）");

// 学员访问点评接口（管理路由）
[$code, $body] = bb_http($sSess['jar'], BB_BASE . '/v2.php?_r=checkin%2Freview%2F' . $rec1, ['rating' => '3', 'score' => '10', 'comment' => 'x'], $hdrS);
bb_check($code === 403, "C15 学员直呼点评接口 → 403（实际 {$code}）");

bb_summary($tag);
