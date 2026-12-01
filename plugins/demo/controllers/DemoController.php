<?php
declare(strict_types=1);

namespace Plugin\demo\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;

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
}
