<?php
/**
 * 学员编辑页校区下拉回归（2026-12-16）
 * 验证：①下拉渲染校区名+总校标注 ②当前校区选中 ③保存回写 campus_id 不变 ④停用校区兜底项
 */
require_once __DIR__ . '/bb_r2_lib.php';
$BB_FAILS = 0;

$adm = bb_login(bb_mkuser('csel', 3)['username']);

// demo 租户建两个校区（总校 + 分校）
$headId = (int)App\Core\Db::insert('tenant_campuses', [
    'tenant_id' => 1, 'name' => 'CSEL总部', 'code' => 'csel_hq_' . random_int(100, 999),
    'is_head' => 1, 'status' => 1, 'sort_order' => 0, 'class_time_max_students' => 50,
    'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
]);
bb_reg('tenant_campuses', $headId);
$branchId = (int)App\Core\Db::insert('tenant_campuses', [
    'tenant_id' => 1, 'name' => 'CSEL分校', 'code' => 'csel_br_' . random_int(100, 999),
    'is_head' => 0, 'status' => 1, 'sort_order' => 1, 'class_time_max_students' => 50,
    'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
]);
bb_reg('tenant_campuses', $branchId);

// 建一名归属总校的学员
$stu = bb_mkuser('cselstu', 1);
App\Core\Db::execute('UPDATE users SET campus_id = ? WHERE id = ?', [$headId, $stu['id']]);

/** 抓新增页 select 的 <option> 列表 */
$optionsOf = static function (string $url) use ($adm): array {
    [$code, $html] = bb_http($adm['jar'], $url);
    if ($code !== 200) return ['code' => $code, 'opts' => []];
    preg_match('#<select class="se-select" name="campus_id">(.*?)</select>#s', $html, $m);
    preg_match_all('#<option value="(\d+)"([^>]*)>(.*?)</option>#s', $m[1] ?? '', $mm, PREG_SET_ORDER);
    $opts = [];
    foreach ($mm as $o) {
        $opts[] = [
            'value' => (int)$o[1],
            'selected' => str_contains($o[2], 'selected'),
            'text' => trim(strip_tags($o[3])),
        ];
    }
    return ['code' => $code, 'opts' => $opts, 'html' => $html];
};

// ① 新增页：两个校区都在，显示名称，总校带标注
$addUrl = BB_BASE . '/v2.php?_r=' . rawurlencode('student/create');
$add = $optionsOf($addUrl);
bb_check($add['code'] === 200, '新增页 200');
$texts = array_column($add['opts'], 'text');
bb_check(in_array('CSEL总部（总校）', $texts, true), '新增页显示总校名+总校标注（实际：' . implode('|', $texts) . '）');
bb_check(!in_array('演示机构（总校）（总校）', $texts, true), '校区名已含「总校」时不重复追加标注');
bb_check(in_array('CSEL分校', $texts, true), '新增页显示分校名');

// ② 编辑页：该学员归属总校 → 总校项 selected
$editUrl = BB_BASE . '/v2.php?_r=' . rawurlencode('student/edit/' . $stu['id']);
$edit = $optionsOf($editUrl);
bb_check($edit['code'] === 200, '编辑页 200');
$selected = array_values(array_filter($edit['opts'], static fn ($o) => $o['selected']));
bb_check(count($selected) === 1 && $selected[0]['value'] === $headId,
    '编辑页总校项被选中（期望 id=' . $headId . '，实际 ' . ($selected[0]['value'] ?? 'none') . '）');

// ③ 保存回写：POST 提交分校 campus_id，DB 应更新
$editHtml = $edit['html'] ?? '';
preg_match('/name="_csrf" value="([0-9a-f]+)"/', $editHtml, $cm);
$token = $cm[1] ?? '';
if ($token === '') {
    [$c, $h] = bb_http($adm['jar'], BB_BASE . '/v2.php?_r=auth%2Flogin&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $h, $cm);
    $token = $cm[1] ?? '';
}
[$saveCode] = bb_http($adm['jar'], $editUrl, [
    '_csrf' => $token, 'username' => $stu['username'], 'real_name' => 'CSEL改名',
    'phone' => '13800000000', 'campus_id' => (string)$branchId,
]);
$row = App\Core\Db::first('SELECT campus_id, real_name FROM users WHERE id = ?', [$stu['id']]);
bb_check($saveCode === 302, '编辑提交 302 跳转（实际 ' . $saveCode . '）');
bb_check((int)($row['campus_id'] ?? -1) === $branchId,
    '保存后 campus_id 回写分校（期望 ' . $branchId . '，实际 ' . ($row['campus_id'] ?? 'none') . '）');

// ④ 停用原校区后编辑：应补「原校区（已停用）」项且仍选中，避免被静默改掉
App\Core\Db::execute('UPDATE tenant_campuses SET status = 0 WHERE id = ?', [$branchId]);
$after = $optionsOf($editUrl);
$afterTexts = array_column($after['opts'], 'text');
bb_check(in_array('原校区（已停用）', $afterTexts, true), '停用原校区后补「已停用」兜底项');
$sel2 = array_values(array_filter($after['opts'], static fn ($o) => $o['selected']));
bb_check(count($sel2) === 1 && $sel2[0]['value'] === $branchId, '已停用项仍被选中（campus_id 不丢）');

bb_summary('bb_r3_campusselect');
