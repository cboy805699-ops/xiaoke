<?php
/**
 * 久未上课查询：阈值过滤精度回归（2026-12-16）
 * 旧 bug：HAVING last IS NULL 对「从未上课」无条件放行，填 96 天时混入 41/91 天的学员。
 * 修复：统一 COALESCE(last_class_at, first_enrolled_at) < NOW()-days。
 *
 * 在 demo 租户自造 4 名可控学员（探针结束自清），避免依赖 t9 真实数据：
 *   A 报名 97 天、从不上课   → days=96 应出现
 *   B 报名 95 天、从不上课   → days=96 不应出现，days=90 应出现
 *   C 报名 50 天、从不上课   → days=40 应出现，days=90 不应出现
 *   D 报名 95 天、92 天前消课 → days=90 应出现（按最近上课 92 天），days=96 不应出现
 */
require_once __DIR__ . '/bb_r2_lib.php';
$BB_FAILS = 0; // bb_r2_lib 未初始化该全局，探针显式置零以正确汇总

$prefix = 'bb_r3idle_' . substr((string)microtime(true), -6) . '_';
$adm = bb_login(bb_mkuser('idleadm', 3)['username']);

/** 自造学员：报名 N 天前；可选消课 M 天前 */
$mk = static function (string $tag, int $enrollDaysAgo, ?int $classDaysAgo = null) use ($prefix): int {
    $uid = (int)App\Core\Db::insert('users', [
        'username'   => $prefix . $tag,
        'password'   => password_hash('bb_r2_pass', PASSWORD_DEFAULT),
        'real_name'  => 'IDLE_' . $tag,
        'role'       => 1,
        'tenant_id'  => 1,
        'status'     => 1,
        'created_at' => date('Y-m-d H:i:s', strtotime("-{$enrollDaysAgo} days")),
    ]);
    bb_reg('users', $uid);
    $cid = (int)App\Core\Db::insert('student_courses', [
        'student_id' => $uid, 'course_id' => 12, 'tenant_id' => 1,
        'created_at' => date('Y-m-d H:i:s', strtotime("-{$enrollDaysAgo} days")),
    ]);
    bb_reg('student_courses', $cid);
    if ($classDaysAgo !== null) {
        $rid = (int)App\Core\Db::insert('course_records', [
            'student_id' => $uid, 'course_id' => 12, 'teacher_id' => 44,
            'hours' => 1, 'amount' => 100, 'record_type' => 1, 'tenant_id' => 1,
            'created_at' => date('Y-m-d H:i:s', strtotime("-{$classDaysAgo} days")),
        ]);
        bb_reg('course_records', $rid);
    }
    return $uid;
};

$idA = $mk('A97', 97);
$idB = $mk('B95', 95);
$idC = $mk('C50', 50);
$idD = $mk('D92', 95, 92);

/** 按姓名精确抓取页面里该学员并显示的天数 */
$fetch = static function (int $days, string $name) use ($adm): ?int {
    $url = BB_BASE . '/v2.php?_r=' . rawurlencode('student/idle')
        . '&days=' . $days . '&search=' . rawurlencode($name);
    [$code, $html] = bb_http($adm['jar'], $url);
    if ($code !== 200) return -1;
    if (!preg_match('/报名已\s*(\d+)\s*天|(\d+)\s*天没来/u', $html, $m)) return null;
    return (int)($m[1] !== '' ? $m[1] : $m[2]);
};

foreach ([
    ['A97', 96, 97, '报名97天从未上课 → days=96 显示97天'],
    ['A97', 90, 97, '报名97天从未上课 → days=90 显示97天'],
    ['B95', 96, null, '报名95天从未上课 → days=96 不出现'],
    ['B95', 90, 95, '报名95天从未上课 → days=90 显示95天'],
    ['C50', 90, null, '报名50天从未上课 → days=90 不出现'],
    ['C50', 40, 50, '报名50天从未上课 → days=40 显示50天'],
    ['D92', 96, null, '92天前消课 → days=96 不出现（按上课时间而非报名）'],
    ['D92', 90, 92, '92天前消课 → days=90 显示92天'],
] as [$tag, $days, $want, $msg]) {
    $got = $fetch($days, 'IDLE_' . $tag);
    bb_check($got === $want, $msg . '（期望 ' . var_export($want, true) . '，实测 ' . var_export($got, true) . '）');
}

bb_summary('bb_r3_idle');
