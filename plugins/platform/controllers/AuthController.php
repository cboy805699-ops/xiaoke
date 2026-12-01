<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;

/** 平台超管登录 / 登出（迁移自旧 platform/pages/admin/login.php + logout.php） */
final class AuthController
{
    public function form(Request $req): never
    {
        $error = '';
        if ($req->method === 'POST') {
            $result = Auth::platformAdminLogin(trim((string)$req->input('username', '')), (string)$req->input('password', ''));
            if (!empty($result['success'])) {
                Response::redirect('/v2.php?_r=platform/index');
            }
            $error = (string)($result['message'] ?? '登录失败');
        } elseif (Auth::platformAdmin()) {
            Response::redirect('/v2.php?_r=platform/index');
        }

        Response::html(view('platform::login', [
            'pageTitle' => '平台登录',
            'error' => $error,
            'csrfField' => Csrf::field(),
        ]));
    }

    public function logout(): never
    {
        Auth::clearPlatformAdmin();
        Response::redirect('/v2.php?_r=platform/login');
    }
}
