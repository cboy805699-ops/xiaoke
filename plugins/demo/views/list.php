<?php
/**
 * @var array<int, array<string, mixed>> $notes
 * @var callable $e
 */
$e = fn($v) => \App\Core\View::e($v);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<title>示例插件 · 销课云</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
    body{font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;max-width:640px;margin:40px auto;padding:0 16px;color:#333}
    h1{font-size:20px} .tip{color:#888;font-size:13px}
    form{display:flex;gap:8px;margin:16px 0}
    input[type=text]{flex:1;padding:8px 10px;border:1px solid #ccc;border-radius:6px}
    button{padding:8px 16px;border:0;border-radius:6px;background:var(--xk-link-blue,#2563eb);color:#fff;cursor:pointer}
    table{width:100%;border-collapse:collapse;font-size:14px}
    td,th{padding:8px 6px;border-bottom:1px solid #eee;text-align:left}
    a.del{color:#dc2626;text-decoration:none}
</style>
</head>
<body>
<h1>◆ 示例插件运行正常</h1>
<p class="tip">这就是插件样板：路由、菜单、视图、数据表全部自包含。新功能照 plugins/demo 目录复制即可。</p>

<form method="post" action="/demo/add">
    <input type="text" name="content" placeholder="写点什么，回车添加" required>
    <button type="submit">添加</button>
</form>

<table>
    <tr><th>内容</th><th>时间</th><th></th></tr>
    <?php if (!$notes): ?>
    <tr><td colspan="3" class="tip">暂无数据（插件 install() 已自动建表）</td></tr>
    <?php endif; ?>
    <?php foreach ($notes as $n): ?>
    <tr>
        <td><?= $e($n['content']) ?></td>
        <td class="tip"><?= $e($n['created_at']) ?></td>
        <td><a class="del" href="/demo/delete/<?= (int)$n['id'] ?>?_csrf=<?= urlencode(\App\Core\Csrf::token()) ?>">删除</a></td>
    </tr>
    <?php endforeach; ?>
</table>
</body>
</html>
