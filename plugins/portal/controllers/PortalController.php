<?php
declare(strict_types=1);

namespace Plugin\portal\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\mp\MpWebView;
use Plugin\portal\PortalPlugin;
use Plugin\portal\PortalService;

/**
 * 学生门户（P10a，迁移自旧 pages/home.php + pages/logout.php + pages/index.php）：
 *  - home：banner 轮播 / 班级通知（跑马灯+列表弹窗）/ 四宫格快捷入口 / 精选公开课 / 校园动态；
 *  - logout：清 user 身份；ajax 返回 JSON；mp web-view 内渲染返回原生的桥接页；
 *    非 mp 跳新登录页。
 */
final class PortalController
{
    public function home(Request $req): never
    {
        MpWebView::remember($req);
        TenantResolver::requireActive();

        $tenantAnd = TenantResolver::id() > 0 ? ' AND tenant_id = ' . TenantResolver::id() : '';

        $banners = [];
        $news = [];
        $videos = [];
        $allClassNotices = [];
        try {
            $banners = Db::select(
                "SELECT * FROM banners WHERE status = 1{$tenantAnd} ORDER BY sort_order ASC, id DESC"
            );
        } catch (\Throwable $e) {
            $banners = [];
        }
        try {
            $news = Db::select(
                "SELECT * FROM news WHERE status = 1{$tenantAnd} ORDER BY is_top DESC, published_at DESC LIMIT 5"
            );
        } catch (\Throwable $e) {
            $news = [];
        }
        try {
            $videos = Db::select(
                "SELECT * FROM public_videos WHERE status = 1{$tenantAnd} ORDER BY sort_order ASC, id DESC LIMIT 6"
            );
        } catch (\Throwable $e) {
            $videos = [];
        }
        try {
            // 门户首页为对外公开页：仅展示总校广播（历史 campus_id=0 与本租户总校发的通知）
            $headId = \Plugin\system\CampusScope::writeCampus();
            $noticeCampus = " AND (campus_id = 0 OR campus_id = {$headId})";
            $allClassNotices = Db::select(
                "SELECT id, title, content, created_at FROM class_notices WHERE status = 1{$tenantAnd}{$noticeCampus} ORDER BY is_top DESC, created_at DESC"
            ) ?: [];
        } catch (\Throwable $e) {
            $allClassNotices = [];
        }
        $classNotices = array_slice($allClassNotices, 0, 5);

        // 头条 + 去重列表（旧 home.php L222-236 逻辑）
        $newsCarousel = array_values(array_filter($news, fn($n) => !empty($n['cover_image'])));
        if (!$newsCarousel) {
            $newsCarousel = $news;
        }
        $newsCarousel = array_slice($newsCarousel, 0, 5);
        $newsFeature = $newsCarousel[0] ?? ($news[0] ?? null);
        $newsList = [];
        $seenIds = [];
        if ($newsFeature) {
            $seenIds[(int)$newsFeature['id']] = true;
        }
        foreach ($news as $n) {
            $nid = (int)$n['id'];
            if (isset($seenIds[$nid])) {
                continue;
            }
            $seenIds[$nid] = true;
            $newsList[] = $n;
        }
        $newsList = array_slice($newsList, 0, 4);

        $isLoggedIn = Auth::isUserLoggedIn() && (int)Session::get('role') === 1;
        $isStaff = Auth::isUserLoggedIn() && in_array((int)Session::get('role'), [2, 3], true);

        Response::html(view('portal::home', [
            'pageTitle' => '首页',
            'bodyClass' => 'page-home-student',
            'extraCssFile' => '/assets/portal/css/home-student.css?v=20261211ab',
            'banners' => $banners,
            'news' => $news,
            'newsCarousel' => $newsCarousel,
            'newsFeature' => $newsFeature,
            'newsList' => $newsList,
            'videos' => $videos,
            'classNotices' => $classNotices,
            'allClassNotices' => $allClassNotices,
            'isLoggedIn' => $isLoggedIn,
            'isStaff' => $isStaff,
        ]));
    }

    public function logout(Request $req): never
    {
        Auth::logout();          // 仅清普通用户身份（多身份共存，同旧 logout()）
        MpWebView::clear();      // 清 web-view 标记（旧 logout.php L19-21）

        if ($req->query('ajax') || str_contains((string)($req->server['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo '{"ok":true}';
            exit;
        }

        if (MpWebView::isMp() && !$req->query('_mp_exit')) {
            // mp web-view 内：渲染返回原生登录页的桥接页（旧 renderMiniProgramNativeLoginBridge）
            self::mpLogoutBridge();
        }
        Response::redirect(Auth::loginUrl());
    }

    /** 返回小程序原生的桥接页（旧 bootstrap.php renderMiniProgramNativeLoginBridge 等价精简版） */
    private static function mpLogoutBridge(): never
    {
        $slug = TenantResolver::slug();
        $mpUrl = '/pages/home/home?logged_out=1' . ($slug !== '' ? '&tenant=' . rawurlencode($slug) : '');
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $urlJson = json_encode($mpUrl, JSON_UNESCAPED_UNICODE);
        $slugJson = json_encode($slug, JSON_UNESCAPED_UNICODE);
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>返回登录</title>'
            . '<script src="https://res.wx.qq.com/open/js/jweixin-1.6.0.js"></script>'
            . '<style>body{margin:0;font-family:"Microsoft YaHei",sans-serif;background:#4e73df;color:#fff;'
            . 'min-height:100vh;display:flex;align-items:center;justify-content:center;text-align:center;padding:24px}'
            . '.box{max-width:320px}.t{font-size:18px;font-weight:700;margin-bottom:10px}'
            . '.s{opacity:.9;font-size:14px;line-height:1.6;margin-bottom:22px}'
            . 'button{border:none;background:#fff;color:#4e73df;font-size:16px;font-weight:700;'
            . 'padding:14px 28px;border-radius:10px;width:100%;margin-top:8px}'
            . '.err{margin-top:14px;font-size:12px;opacity:.85;word-break:break-all}</style></head><body><div class="box">'
            . '<div class="t">正在返回登录…</div>'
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
}
