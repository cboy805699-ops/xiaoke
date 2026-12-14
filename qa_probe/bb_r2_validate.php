<?php
/** 批次3 黑盒探针：F11 超长/非法日历日统一校验 + F13 menus 写操作租户过滤。自建数据 shutdown 自清。
 * 对应 PM 裁定：F11（save 层 mb_strlen + checkdate）、F13（menus toggle/update/delete/sort 补 tenant_id）。 */
declare(strict_types=1);
require __DIR__ . '/bb_r2_lib.php';

use App\Core\Db;

$BB_FAILS = 0;
bb_enable_plan_features([8, 9, 10, 11, 15]); // checkin / points / booking
$adm = bb_mkuser('vadm', 3);
$aSess = bb_login($adm['username']);
$tag = 'validate';

$tokA = bb_csrf($aSess['jar'], BB_BASE . '/v2.php?_r=checkin');
$hdrA = ['X-CSRF-Token: ' . $tokA];
$today = date('Y-m-d');

// ================= F11 超长 / 非法日历日 =================

// V1 points 商品名 120 字（varchar(100)）→ 表单错误回显，非 500
[$code, $body] = bb_http($aSess['jar'], BB_BASE . '/v2.php?_r=points%2Fproducts%2Fcreate', [
    'name' => str_repeat('长', 120), 'points' => '10', 'stock' => '2', 'status' => '1',
], $hdrA);
bb_check($code === 200 && str_contains($body, '商品名称不能超过100字'), "V1 商品名120字 → 表单错误（{$code}）");

// V2 checkin 任务标题 120 字（varchar(100)）→ 表单错误
[$code, $body] = bb_http($aSess['jar'], BB_BASE . '/v2.php?_r=checkin%2Fcreate', [
    'title' => str_repeat('标', 120), 'days' => '7', 'start_date' => $today, 'end_date' => $today,
    'participants' => (string)$adm['id'],
], $hdrA);
bb_check($code === 200 && str_contains($body, '任务标题不能超过100字'), "V2 任务标题120字 → 表单错误（{$code}）");

// V3 非法日历日 2026-02-30（合法格式）→ 「请填写有效的起止日期」
[$code, $body] = bb_http($aSess['jar'], BB_BASE . '/v2.php?_r=checkin%2Fcreate', [
    'title' => 'bb_r2非法日历日', 'days' => '7', 'start_date' => '2026-02-30', 'end_date' => '2026-03-30',
    'participants' => (string)$adm['id'],
], $hdrA);
bb_check($code === 200 && str_contains($body, '请填写有效的起止日期'), "V3 start=2026-02-30 → checkdate 拦截（{$code}）");

// V4 booking field_name 60 字（varchar(50)）→ 表单错误
[$code, $body] = bb_http($aSess['jar'], BB_BASE . '/v2.php?_r=booking%2Ffields%2Fcreate', [
    'field_name' => 'f' . str_repeat('a', 59), 'field_label' => 'bb_r2超长字段名',
    'field_type' => 'text', 'is_required' => '0', 'sort_order' => '0', 'status' => '1',
], $hdrA);
bb_check($code === 200 && str_contains($body, '字段名称不能超过50字'), "V4 field_name 60字 → 表单错误（{$code}）");

// V5 menus add 名称 60 字（varchar(50)）→ 错误 flash，不落库
$menusPost = BB_BASE . '/v2.php?_r=system%2Fmenus';
$menuCntBefore = (int)Db::scalar('SELECT COUNT(*) FROM menus WHERE tenant_id=1');
[$code] = bb_http($aSess['jar'], $menusPost, [
    'action' => 'add', 'name' => str_repeat('菜', 60), 'url' => 'index.php?action=home',
    'icon' => '', 'sort_order' => '99', 'role_type' => '1', 'post_tab' => 'student',
], $hdrA);
$menuCntAfter = (int)Db::scalar('SELECT COUNT(*) FROM menus WHERE tenant_id=1');
bb_check($code === 302 && $menuCntAfter === $menuCntBefore, "V5 菜单名60字 → 拦截不落库（{$code}，{$menuCntBefore}→{$menuCntAfter}）");

// ================= F13 menus 写操作租户过滤 =================

// 前置：插入 tenant_id=9 的菜单（模拟他租户行）
$t9id = (int)Db::insert('menus', [
    'name' => 'bb_r2他租户菜单', 'icon' => '', 'url' => 'index.php?action=home',
    'sort_order' => 99, 'role_type' => 1, 'is_visible' => 1, 'tenant_id' => 9,
    'created_at' => date('Y-m-d H:i:s'),
]);
bb_reg('menus', $t9id);

// M1 他租户菜单 toggle → demo 管理员操作不生效
[$code] = bb_http($aSess['jar'], $menusPost, [
    'action' => 'toggle', 'id' => (string)$t9id, 'is_visible' => '0', 'post_tab' => 'student',
], $hdrA);
$vis = (int)Db::scalar('SELECT is_visible FROM menus WHERE id=?', [$t9id]);
bb_check($code === 302 && $vis === 1, "M1 他租户(t9)菜单 toggle 不生效（is_visible={$vis}）");

// M2 他租户菜单 update → 名称不变
[$code] = bb_http($aSess['jar'], $menusPost, [
    'action' => 'update', 'id' => (string)$t9id, 'name' => 'bb_r2被改名', 'url' => 'index.php?action=home',
    'icon' => '', 'role_type' => '1', 'post_tab' => 'student',
], $hdrA);
$name = (string)Db::scalar('SELECT name FROM menus WHERE id=?', [$t9id]);
bb_check($code === 302 && $name === 'bb_r2他租户菜单', "M2 他租户菜单 update 不生效（name={$name}）");

// M3 他租户菜单 sort → sort_order 不变
[$code] = bb_http($aSess['jar'], $menusPost, [
    'action' => 'sort', 'sort_orders' => [(string)$t9id => '77'], 'post_tab' => 'student',
], $hdrA);
$sort = (int)Db::scalar('SELECT sort_order FROM menus WHERE id=?', [$t9id]);
bb_check($code === 302 && $sort === 99, "M3 他租户菜单 sort 不生效（sort_order={$sort}）");

// M4 他租户菜单 delete → 行仍在
[$code] = bb_http($aSess['jar'], $menusPost, [
    'action' => 'delete', 'id' => (string)$t9id, 'post_tab' => 'student',
], $hdrA);
$still = (int)Db::scalar('SELECT COUNT(*) FROM menus WHERE id=?', [$t9id]);
bb_check($code === 302 && $still === 1, "M4 他租户菜单 delete 不生效（仍在={$still}）");

// M5 正向对照：本租户(t1)菜单 toggle 生效
$t1id = (int)Db::insert('menus', [
    'name' => 'bb_r2本租户菜单', 'icon' => '', 'url' => 'index.php?action=home',
    'sort_order' => 98, 'role_type' => 1, 'is_visible' => 1, 'tenant_id' => 1,
    'created_at' => date('Y-m-d H:i:s'),
]);
bb_reg('menus', $t1id);
[$code] = bb_http($aSess['jar'], $menusPost, [
    'action' => 'toggle', 'id' => (string)$t1id, 'is_visible' => '0', 'post_tab' => 'student',
], $hdrA);
$vis1 = (int)Db::scalar('SELECT is_visible FROM menus WHERE id=?', [$t1id]);
bb_check($code === 302 && $vis1 === 0, "M5 本租户(t1)菜单 toggle 正常生效（is_visible={$vis1}）");

// 清理 t9 探针行（bb_reg 只按 id 清，此处手动兜底）
Db::execute('DELETE FROM menus WHERE id=?', [$t9id]);

bb_summary($tag);
exit($BB_FAILS === 0 ? 0 : 1);
