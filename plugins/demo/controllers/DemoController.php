<?php
declare(strict_types=1);

namespace Plugin\demo\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Auth\Auth;
use App\Tenant\TenantResolver;

class DemoController
{
    public function index(Request $req): never
    {
        $notes = Db::select('SELECT * FROM `plugin_demo_notes` ORDER BY `id` DESC LIMIT 50');
        Response::view(view('demo::list', ['notes' => $notes]));
    }

    public function add(Request $req): never
    {
        $content = trim((string)$req->input('content', ''));
        if ($content !== '') {
            Db::insert('plugin_demo_notes', ['content' => $content]);
        }
        Response::redirect('/demo');
    }

    public function delete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM `plugin_demo_notes` WHERE `id` = ?', [(int)$id]);
        Response::redirect('/demo');
    }

    /** 守卫示例：登录后可见 */
    public function protected(Request $req): never
    {
        $user = Auth::user();
        Response::jsonOk([
            'message' => '已登录',
            'user' => ['id' => $user['id'], 'username' => $user['username'], 'role' => $user['role']],
            'tenant' => ['id' => TenantResolver::id(), 'slug' => TenantResolver::slug()],
        ]);
    }

    /** 守卫示例：教务角色可见 */
    public function admin(Request $req): never
    {
        Response::jsonOk(['message' => '教务专属内容', 'role' => Auth::user()['role']]);
    }
}
