<?php
/**
 * P7 佣金插件（referral）测试夹具——幂等，可重复执行。
 *
 * 造数：p7cadmin(教务) / p7cstu(推荐人,有推荐码) / p7cref(被推荐人) + 推广人 p7cpromoter +
 *       一条 referrals(referrer=学生, status=1 待结算) + commission_settings(role_type=1 固定 ¥50) +
 *       推广人名下一条 referrals(promoter, status=1)。
 * 输出：P7CADMIN / P7CSTU / P7CPROM 三组会话 cookie（P7CPROM 为推广人独立会话）。
 *
 * 三个踩坑点（与 p6/p7 夹具一致）：
 *   1. session_save_path 必须指向旧项目 data/sessions（新旧站共用会话）；
 *   2. 会话名必须读旧 .env 的 SESSION_NAME；
 *   3. 会话操作前不能有任何输出，否则 session_id() 静默失效 → 全程 ob_start 包裹。
 */
declare(strict_types=1);

ob_start();

$legacy = getenv('XIAOKE_LEGACY_ROOT') ?: 'D:/xiaoke';
$env = parse_ini_file($legacy . '/.env', false);
$sessionName = (string)($env['SESSION_NAME'] ?? 'school_system_dev6');

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$T = 1; // demo 租户

// ---- 清理上次夹具数据（幂等）----
$old = $pdo->query("SELECT id FROM users WHERE username IN ('p7cadmin','p7cstu','p7cref')")->fetchAll(PDO::FETCH_COLUMN);
$oldIds = array_map('intval', $old);
$promoterId = (int)($pdo->query("SELECT id FROM promoters WHERE username='p7cpromoter' AND tenant_id={$T}")->fetchColumn() ?: 0);
foreach (['referrals' => ['referrer_id', 'referee_id', 'promoter_id'], 'commissions' => ['referrer_id'], 'course_records' => ['student_id']] as $table => $cols) {
    foreach ($cols as $col) {
        if ($oldIds) {
            $in = implode(',', $oldIds);
            $pdo->exec("DELETE FROM {$table} WHERE {$col} IN ({$in})");
        }
        if ($promoterId > 0 && in_array($col, ['promoter_id', 'student_id'], true)) {
            $pdo->exec("DELETE FROM {$table} WHERE {$col} = {$promoterId}");
        }
    }
}
if ($oldIds) {
    $in = implode(',', $oldIds);
    $pdo->exec("DELETE FROM messages WHERE receiver_id IN ({$in})");
    $pdo->exec("DELETE FROM commission_withdrawals WHERE user_id IN ({$in})");
    $pdo->exec("DELETE FROM student_courses WHERE student_id IN ({$in})");
    $pdo->exec("DELETE FROM users WHERE id IN ({$in})");
}
if ($promoterId > 0) {
    $pdo->exec("DELETE FROM promoter_commissions WHERE promoter_id = {$promoterId}");
    $pdo->exec("DELETE FROM promoters WHERE id = {$promoterId}");
}
$pdo->exec("DELETE FROM commission_settings WHERE role_type = 1 AND tenant_id = {$T}");

function p7cMakeUser(PDO $pdo, int $tenantId, string $username, string $realName, int $role, string $referralCode = ''): int
{
    $pdo->prepare("INSERT INTO users (username, password, real_name, role, status, tenant_id, referral_code, commission_balance, total_lessons, created_at)
                   VALUES (?, ?, ?, ?, 1, ?, ?, 0, 0, NOW())")
        ->execute([$username, password_hash('p7cpass', PASSWORD_DEFAULT), $realName, $role, $tenantId, $referralCode]);
    return (int)$pdo->lastInsertId();
}

// ---- 造数 ----
$adminId = p7cMakeUser($pdo, $T, 'p7cadmin', 'P7C教务', 3);
$stuId = p7cMakeUser($pdo, $T, 'p7cstu', 'P7C推荐人', 1, 'P7CSTU01');
$refId = p7cMakeUser($pdo, $T, 'p7cref', 'P7C被推荐人', 1);

$pdo->prepare("INSERT INTO promoters (tenant_id, name, phone, username, password, code, commission_type, commission_value, commission_lessons, total_referrals, paid_referrals, total_commission, total_lessons, status, created_at)
               VALUES (?, 'P7C推广员', '13800000777', 'p7cpromoter', ?, 'P7CPROM', 1, 30.00, 0, 0, 0, 0, 0, 1, NOW())")
    ->execute([$T, password_hash('p7cpass', PASSWORD_DEFAULT)]);
$promoterId = (int)$pdo->lastInsertId();

// 学生推荐关系（待结算）+ 推广人推荐关系（待结算）
$pdo->prepare("INSERT INTO referrals (referrer_id, referrer_type, referrer_role, referee_id, referral_code, status, amount, tenant_id, created_at)
               VALUES (?, 1, 1, ?, 'P7CSTU01', 1, 0, ?, NOW())")
    ->execute([$stuId, $refId, $T]);
$pdo->prepare("INSERT INTO referrals (referrer_id, referrer_type, referrer_role, referee_id, referral_code, status, amount, promoter_id, tenant_id, created_at)
               VALUES (0, 2, 1, ?, 'P7CPROM', 1, 0, ?, ?, NOW())")
    ->execute([$refId, $promoterId, $T]);

// 佣金规则：学生推荐固定 ¥50
$pdo->prepare("INSERT INTO commission_settings (role_type, commission_type, commission_value, commission_lessons, tenant_id)
               VALUES (1, 1, 50.00, 0, ?)")->execute([$T]);

// 推荐人余额与报名课程（验证课时挂课 + 提现）
$pdo->exec("UPDATE users SET commission_balance = 80.00 WHERE id = {$stuId}");
$pdo->prepare("INSERT INTO student_courses (student_id, course_id, tenant_id) VALUES (?, 0, ?)")->execute([$stuId, $T]);

// ---- 三组会话 ----
$savePath = $legacy . '/data/sessions';
session_save_path($savePath);
session_name($sessionName);

function p7cStartSessionFor(PDO $pdo, int $userId, int $tenantId, string $slug): string
{
    session_id(str_repeat('p7c', 10) . bin2hex(random_bytes(4)) . $userId);
    session_start();
    $_SESSION['user_id'] = $userId;
    $_SESSION['username'] = '';
    $_SESSION['real_name'] = '';
    $_SESSION['role'] = (int)$pdo->query("SELECT role FROM users WHERE id={$userId}")->fetchColumn();
    $_SESSION['tenant_id'] = $tenantId;
    $_SESSION['tenant_slug'] = $slug;
    session_write_close();
    return session_id();
}

function p7cStartPromoterSession(int $promoterId, int $tenantId, string $slug): string
{
    session_id('p7cprom' . bin2hex(random_bytes(12)));
    session_start();
    $_SESSION['promoter_id'] = $promoterId;
    $_SESSION['promoter_username'] = 'p7cpromoter';
    $_SESSION['tenant_id'] = $tenantId;
    $_SESSION['tenant_slug'] = $slug;
    session_write_close();
    return session_id();
}

$adminSid = p7cStartSessionFor($pdo, $adminId, $T, 'demo');
$stuSid = p7cStartSessionFor($pdo, $stuId, $T, 'demo');
$promSid = p7cStartPromoterSession($promoterId, $T, 'demo');

ob_end_clean();
echo "P7CADMIN={$adminSid}\nP7CSTU={$stuSid}\nP7CPROM={$promSid}\n";
echo "tenant_id={$T} admin={$adminId} stu={$stuId} ref={$refId} promoter={$promoterId}\n";
