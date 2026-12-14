<?php
/** walk_cleanup：删除全站走查临时账号（qa_walk_ 前缀）及其消息。 */
declare(strict_types=1);
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456');
$ids = $pdo->query("SELECT id FROM users WHERE username LIKE 'qa_walk_%'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($ids as $id) {
    $pdo->prepare('DELETE FROM messages WHERE receiver_id = ?')->execute([(int)$id]);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([(int)$id]);
}
echo 'cleaned ' . count($ids);
