<?php
/**
 * 登录页（迁移自旧 pages/login.php，执行去微信登录决策：仅账号密码方式）。
 * 变量：$pageTitle, $siteName（旧 loadSiteName：当前机构名）, $error, $username, $csrfErr, $csrfField, $formAction, $registerUrl
 */
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> - <?= e($siteName) ?></title>
</head>
<body style="margin:0;font-family:'Microsoft YaHei',sans-serif;background:#f4f6f9;color:#2e3a4d;min-height:100vh;display:flex;flex-direction:column;">
<div style="text-align:center;padding:40px 0 8px;">
    <div style="font-size:26px;font-weight:bold;color:#1cc88a;text-decoration:none;"><?= e($siteName) ?></div>
    <div style="font-size:13px;color:#6b7a8c;margin-top:4px;">教培机构课程销售与教务管理系统</div>
</div>
<div style="flex:1;display:flex;align-items:flex-start;justify-content:center;padding:24px 16px;">
    <div style="width:100%;max-width:380px;background:#fff;border:1px solid #e3e8ee;border-radius:10px;padding:32px 28px;box-sizing:border-box;">
        <h1 style="margin:0 0 22px;font-size:20px;text-align:center;">账号登录</h1>

        <?php if ($csrfErr): ?>
        <div style="background:#fdf6e3;border:1px solid #f6c23e;border-radius:6px;padding:10px 14px;color:#8a6d1a;font-size:13px;margin-bottom:16px;">
            安全校验失败，请刷新后重试
        </div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
        <div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:6px;padding:10px 14px;color:#c0392b;font-size:13px;margin-bottom:16px;">
            <?= e($error) ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="<?= e($formAction) ?>">
            <?= $csrfField /*Csrf::field() 输出的隐藏域，含转义后的 token*/ ?>
            <div style="margin-bottom:16px;">
                <label for="username" style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">用户名</label>
                <input type="text" id="username" name="username" required autocomplete="username" value="<?= e($username) ?>"
                       style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
            </div>
            <div style="margin-bottom:20px;">
                <label for="password" style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">密码</label>
                <input type="password" id="password" name="password" required autocomplete="current-password"
                       style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
            </div>
            <button type="submit"
                    style="width:100%;background:#1cc88a;color:#fff;border:none;padding:11px;border-radius:6px;font-size:15px;font-weight:bold;cursor:pointer;">登 录</button>
        </form>

        <p style="text-align:center;font-size:13px;color:#6b7a8c;margin:18px 0 0;">
            还没有账号？<a href="<?= e($registerUrl) ?>" style="color:#1cc88a;text-decoration:none;">立即注册</a>
        </p>
    </div>
</div>
<div style="text-align:center;padding:16px 0;font-size:12px;color:#9aa8b6;">
    © 销课云 · 登录即代表同意机构服务协议
</div>
</body>
</html>
