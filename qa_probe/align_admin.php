<?php
/** align_admin.php：create 建临时测量管理员（用户名写临时文件）；clean 清理 */
declare(strict_types=1);
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456');
$mode = $argv[1] ?? 'create';
if ($mode === 'create') {
    $u = 'ui_align_adm_' . substr((string)microtime(true), -6);
    $pdo->prepare('INSERT INTO users (username,password,real_name,role,tenant_id,status,created_at) VALUES (?,?,?,?,1,1,NOW())')
        ->execute([$u, password_hash('align_pass_123', PASSWORD_DEFAULT), '对齐测量', 3]);
    file_put_contents(sys_get_temp_dir() . '/ui_align_user.txt', $u);
    echo $u;
} else {
    $ids = [];
    foreach ($pdo->query("SELECT id FROM users WHERE username LIKE 'ui_align_adm_%'") as $r) {
        $ids[] = (int)$r['id'];
    }
    if ($ids) {
        $in = implode(',', $ids);
        try {
            $pdo->exec("DELETE FROM messages WHERE receiver_id IN ({$in})");
        } catch (Throwable $e) {
        }
        $pdo->exec("DELETE FROM users WHERE id IN ({$in})");
    }
    @unlink(sys_get_temp_dir() . '/ui_align_user.txt');
    echo 'cleaned ' . count($ids);
}
