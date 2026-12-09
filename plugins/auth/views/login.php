<?php
/**
 * 登录页（R2-E0 · 按旧 pages/login.php + css/pages/login.css 整页视觉还原）。
 * 结构对齐旧版：全屏 bg-icons（15 个随机文具图标 JS 动画）→ login-box（logo-icon
 * 有 logo 用 img、否则 fa-graduation-cap；机构名标题；slogan 照旧版硬编码
 * 「规范书写，传承文化」）→ 表单（label 账号/密码、placeholder 请输入账号/请输入密码、
 * login-btn）→ form-footer（还没有账号？立即注册）。
 * 控制器逻辑不动：$csrfErr 提示、$error 文案、推广员回落、$registerUrl、$formAction；
 * title 沿用「登录 - 机构名」（$pageTitle=登录 + $siteName）。
 * 小程序 web-view 分支（旧页首 L10-14：web-view 内直接回原生登录页，?h5=1 例外）
 * 落在本视图层（新控制器未处理该分支，职责同旧版在视图首）。
 *
 * 变量：$pageTitle, $siteName, $error, $username, $csrfErr, $csrfField, $formAction, $registerUrl
 */
use App\Tenant\TenantResolver;
use Plugin\mp\MpWebView;

// 小程序 web-view 内：不展示本页（无微信登录），直接回原生登录页；?h5=1 时允许看账号密码登录
if (MpWebView::isMp() && empty($_GET['h5'])) {
    // 等价旧 renderMiniProgramNativeLoginBridge('', '', '正在打开登录页…')
    $slug = TenantResolver::slug();
    $mpUrl = '/pages/home/home?logged_out=1' . ($slug !== '' ? '&tenant=' . rawurlencode($slug) : '');
    $h5Login = TenantResolver::url('auth/login', array_filter(['tenant' => $slug, 'h5' => 1]));
    if (!MpWebView::isMp()) {
        // 非小程序 UA（如普通浏览器残留）：直接跳 h5 登录（旧 bootstrap.php L443-457）
        if (!headers_sent()) {
            header('Location: ' . $h5Login);
            exit;
        }
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta http-equiv="refresh" content="0;url='
            . e($h5Login) . '"></head><body></body></html>';
        exit;
    }
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    $urlJson = json_encode($mpUrl, JSON_UNESCAPED_UNICODE);
    $slugJson = json_encode($slug, JSON_UNESCAPED_UNICODE);
    // 官方要求：web-view 内调用 wx.miniProgram 需引入 JSSDK（>=1.3.2）
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>返回登录</title>'
        . '<script src="https://res.wx.qq.com/open/js/jweixin-1.6.0.js"></script>'
        . '<style>body{margin:0;font-family:"Microsoft YaHei",sans-serif;background:var(--xk-primary,#4e73df);color:#fff;'
        . 'min-height:100vh;display:flex;align-items:center;justify-content:center;text-align:center;padding:24px}'
        . '.box{max-width:320px}.t{font-size:18px;font-weight:700;margin-bottom:10px}'
        . '.s{opacity:.9;font-size:14px;line-height:1.6;margin-bottom:22px}'
        . 'button{border:none;background:#fff;color:var(--xk-primary,#4e73df);font-size:16px;font-weight:700;'
        . 'padding:14px 28px;border-radius:10px;width:100%;margin-top:8px}'
        . '.err{margin-top:14px;font-size:12px;opacity:.85;word-break:break-all}</style></head><body><div class="box">'
        . '<div class="t" id="tip">正在打开登录页…</div>'
        . '<div class="s">正在返回小程序登录页，请稍候…</div>'
        . '<button type="button" id="go">返回登录</button>'
        . '<div class="err" id="err"></div>'
        . '</div><script>(function(){'
        . 'var u=' . $urlJson . ',slug=' . $slugJson . ';'
        . 'var errEl=document.getElementById("err"),done=false,tries=0;'
        . 'function showErr(m){if(errEl)errEl.textContent=m||"";}'
        . 'function mp(){try{if(typeof wx!=="undefined"&&wx.miniProgram)return wx.miniProgram;}catch(e){}return null;}'
        . 'function jump(){'
        . 'if(done)return;'
        . 'tries++;'
        . 'var api=mp();'
        . 'if(!api){showErr(tries<20?"正在连接小程序…":"请点击下方按钮重试，或点右上角关闭后重开");return;}'
        . 'showErr("");'
        . 'try{api.postMessage({data:{type:"logout",tenant:slug}});}catch(e0){}'
        . 'function ok(){done=true;showErr("");}'
        . 'function failMsg(e){showErr((e&&e.errMsg)||"跳转失败，请再点一次");}'
        . 'try{api.reLaunch({url:u,success:ok,fail:function(e1){'
        . 'try{api.redirectTo({url:u,success:ok,fail:function(e2){'
        . 'try{api.navigateBack({delta:10,success:ok,fail:function(e3){failMsg(e3||e2||e1);}});}catch(e4){failMsg(e2||e1);}'
        . '}});}catch(e5){failMsg(e1);}'
        . '}});}catch(e6){showErr(String(e6&&e6.message||e6));}'
        . '}'
        . 'document.getElementById("go").onclick=function(){done=false;tries=0;jump();'
        . 'var n=0;var t=setInterval(function(){if(done||++n>15){clearInterval(t);return;}jump();},200);};'
        . 'function boot(){jump();}'
        . 'if(typeof WeixinJSBridge!=="undefined"){boot();}'
        . 'else{document.addEventListener("WeixinJSBridgeReady",boot,false);}'
        . 'var n0=0;var t0=setInterval(function(){if(done||++n0>25){clearInterval(t0);return;}jump();},200);'
        . '})();</script></body></html>';
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($pageTitle) ?> - <?= e($siteName) ?></title>
    <link rel="stylesheet" href="/assets/portal/css/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/assets/portal/css/pages/login.css?v=pages-1">
</head>
<body>
    <div class="bg-icons" id="bgIcons"></div>
    <div class="login-box">
        <div class="login-header">
            <div class="logo-icon">
                <?php $siteLogo = \Plugin\portal\PortalService::siteLogo(); /* 旧 getSiteLogoUrl() 等价 */ ?>
                <?php if ($siteLogo !== ''): ?>
                <img src="<?= e($siteLogo) ?>" alt="">
                <?php else: ?>
                <i class="fa-solid fa-graduation-cap"></i>
                <?php endif; ?>
            </div>
            <div class="login-title"><?= e($siteName) ?></div>
            <div class="slogan-text">规范书写，传承文化</div>
        </div>
        <div class="login-form">
            <?php if ($csrfErr): ?>
            <div class="error-msg">安全校验失败，请刷新后重试</div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
            <div class="error-msg"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="POST" action="<?= e($formAction) ?>">
                <?= $csrfField /*Csrf::field() 输出的隐藏域，含转义后的 token*/ ?>
                <div class="form-item">
                    <label for="username">账号</label>
                    <input type="text" id="username" name="username" placeholder="请输入账号" required autocomplete="username" value="<?= e($username) ?>">
                </div>
                <div class="form-item">
                    <label for="password">密码</label>
                    <input type="password" id="password" name="password" placeholder="请输入密码" required autocomplete="current-password">
                </div>
                <button type="submit" class="login-btn">登录</button>
            </form>
            <div class="form-footer">
                <span>还没有账号？</span>
                <a href="<?= e($registerUrl) ?>">立即注册</a>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var icons = ['fa-pencil','fa-pen','fa-pen-fancy','fa-feather','fa-feather-pointed','fa-book','fa-book-open','fa-scroll','fa-file-lines','fa-graduation-cap'];
        var bgIcons = document.getElementById('bgIcons');
        if (!bgIcons) return;
        for (var i = 0; i < 15; i++) {
            var icon = document.createElement('i');
            icon.className = 'fa-solid ' + icons[Math.floor(Math.random() * icons.length)] + ' bg-icon';
            icon.style.left = Math.random() * 100 + '%';
            icon.style.top = Math.random() * 100 + '%';
            icon.style.fontSize = (20 + Math.random() * 30) + 'px';
            icon.style.color = 'rgba(255,255,255,' + (0.05 + Math.random() * 0.1) + ')';
            icon.style.animationDelay = (Math.random() * 5) + 's';
            icon.style.animationDuration = (10 + Math.random() * 10) + 's';
            bgIcons.appendChild(icon);
        }
    })();
    </script>
</body>
</html>
