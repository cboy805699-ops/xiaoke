<?php
/**
 * 全体学员校区下拉显示正确性批量核验（2026-12-16）
 * 以数据库 campus_id 为真值，逐学员抓编辑页下拉选中项 value 比对，
 * 并核对选项文本是否为对应校区名（含停用/跨租户兜底）。
 */
require_once __DIR__ . '/bb_r2_lib.php';
$BB_FAILS = 0;

/** 各租户临时管理员登录 */
$loginFor = static function (int $tid, string $slug): array {
    $u = 'campall_' . $tid . '_' . substr((string)microtime(true), -6);
    $id = (int)App\Core\Db::insert('users', [
        'username' => $u, 'password' => password_hash('bb_r2_pass', PASSWORD_DEFAULT),
        'real_name' => 'CAMPALL', 'role' => 3, 'tenant_id' => $tid, 'status' => 1,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $jar = sys_get_temp_dir() . '/campall_' . md5($u) . '.txt';
    @unlink($jar);
    [, $h] = bb_http($jar, BB_BASE . '/v2.php?_r=auth%2Flogin&tenant=' . $slug);
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $h, $m);
    bb_http($jar, BB_BASE . '/v2.php?_r=auth%2Flogin&tenant=' . $slug, [
        '_csrf' => $m[1] ?? '', 'username' => $u, 'password' => 'bb_r2_pass',
    ]);
    return ['id' => $id, 'jar' => $jar, 'slug' => $slug];
};

/** 抓编辑页校区 select 选中项 */
$selectedOf = static function (string $jar, int $sid, string $slug): array {
    $url = BB_BASE . '/v2.php?_r=' . rawurlencode('student/edit/' . $sid) . '&tenant=' . $slug;
    [$code, $html] = bb_http($jar, $url);
    if ($code !== 200) return ['code' => $code, 'value' => null, 'text' => '', 'html' => ''];
    preg_match('#<select class="se-select" name="campus_id">(.*?)</select>#s', $html, $m);
    preg_match_all('#<option value="(\d+)"([^>]*)>(.*?)</option>#s', $m[1] ?? '', $mm, PREG_SET_ORDER);
    foreach ($mm as $o) {
        if (str_contains($o[2], 'selected')) {
            return ['code' => $code, 'value' => (int)$o[1], 'text' => trim(strip_tags($o[3]))];
        }
    }
    return ['code' => $code, 'value' => null, 'text' => '无选中项'];
};

$tenants = [
    ['tid' => 1, 'slug' => 'demo'],
    ['tid' => 8, 'slug' => 'u15333300772'],
    ['tid' => 9, 'slug' => 'u13785082027'],
];

$grandTotal = 0;
$grandBad = 0;
foreach ($tenants as $t) {
    $students = App\Core\Db::select(
        'SELECT id, real_name, campus_id FROM users WHERE tenant_id = ? AND role = 1 AND status != -1 ORDER BY id',
        [$t['tid']]
    );
    // 校区名映射（本租户，含停用）
    $campusMap = [];
    foreach (App\Core\Db::select('SELECT id, name, is_head, status FROM tenant_campuses WHERE tenant_id = ?', [$t['tid']]) as $c) {
        $campusMap[(int)$c['id']] = $c;
    }

    $sess = $loginFor($t['tid'], $t['slug']);
    $bad = [];
    $checked = 0;
    foreach ($students as $s) {
        $sid = (int)$s['id'];
        $want = (int)$s['campus_id'];
        $got = $selectedOf($sess['jar'], $sid, $t['slug']);
        $checked++;
        // 断言 1：页面选中值 == DB campus_id
        if ($got['code'] !== 200 || $got['value'] !== $want) {
            $bad[] = sprintf('%s(id=%d) DB=%s 页面=%s(code=%d)', $s['real_name'], $sid, $want, var_export($got['value'], true), $got['code']);
            continue;
        }
        // 断言 2：显示文本应对应校区名；停用/不存在则应为「原校区（已停用）」；0 为「总校（默认）」
        $c = $campusMap[$want] ?? null;
        $wantText = $c === null
            ? ($want > 0 ? '原校区（已停用）' : '总校（默认）')
            : $c['name'] . (((int)$c['is_head'] === 1 && !str_contains($c['name'], '总校')) ? '（总校）' : '');
        if ($got['text'] !== $wantText) {
            $bad[] = sprintf('%s(id=%d) 文本期望「%s」实际「%s」', $s['real_name'], $sid, $wantText, $got['text']);
        }
    }
    App\Core\Db::execute('DELETE FROM users WHERE id = ?', [$sess['id']]);
    @unlink($sess['jar']);

    $grandTotal += $checked;
    $grandBad += count($bad);
    bb_check($bad === [], "t{$t['tid']}({$t['slug']}) {$checked} 名学员校区显示正确" . ($bad ? ' —— 异常：' . implode('; ', array_slice($bad, 0, 10)) : ''));
}

echo "\n总计核验 {$grandTotal} 名学员，异常 {$grandBad} 例\n";
bb_summary('bb_r3_campus_all');
