<?php
declare(strict_types=1);

namespace Plugin\banner\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/** 轮播管理：列表（排序/显隐）、CRUD。 */
final class BannerController
{
    public function index(Request $req): never
    {
        $rows = Db::select(
            'SELECT * FROM banners WHERE tenant_id = ? ORDER BY sort_order ASC, id DESC',
            [TenantResolver::id()]
        );
        Response::html(view('banner::list', ['rows' => $rows]));
    }

    public function create(Request $req): never
    {
        $this->form(null, $req, []);
    }

    public function store(Request $req): never
    {
        $this->save(null, $req);
    }

    public function edit(Request $req, string $id): never
    {
        // ACTION_MAP（banner_edit→banner/edit/{id}）在旧版「添加轮播图」入口（无 id）下
        // 会得到字面 {id}/0：等价旧版 banner_edit?id=0 走创建，不 404（DF-005，同 copybook_edit 先例）
        $item = (int)$id > 0 ? $this->find($id) : null;
        if ((int)$id > 0 && $item === null) {
            Response::notFound('轮播不存在');
        }
        $this->form($item, $req, []);
    }

    public function update(Request $req, string $id): never
    {
        $item = $this->find($id);
        if ($item === null) {
            Response::notFound('轮播不存在');
        }
        $this->save($item, $req);
    }

    public function delete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM banners WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url());
    }

    public function toggle(Request $req, string $id): never
    {
        $item = $this->find($id);
        if ($item !== null) {
            Db::update('banners', ['status' => (int)$item['status'] ? 0 : 1], 'id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        }
        Response::redirect($this->url());
    }

    /** 行内调整排序值（与旧版列表页直接提交 sort_order 一致） */
    public function sort(Request $req, string $id): never
    {
        $item = $this->find($id);
        if ($item !== null) {
            Db::update(
                'banners',
                ['sort_order' => max(0, (int)$req->input('sort_order', 0))],
                'id = ? AND tenant_id = ?',
                [(int)$id, TenantResolver::id()]
            );
        }
        Response::redirect($this->url());
    }

    private function find(string $id): ?array
    {
        return Db::first('SELECT * FROM banners WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
    }

    private function form(?array $item, Request $req, array $errors): never
    {
        Response::html(view('banner::form', [
            'item' => $item,
            'errors' => $errors,
            'values' => [
                'title' => (string)$req->input('title', $item['title'] ?? ''),
                'description' => (string)$req->input('description', $item['description'] ?? ''),
                'image_path' => (string)$req->input('image_path', $item['image_path'] ?? ''),
                'link_url' => (string)$req->input('link_url', $item['link_url'] ?? ''),
                'sort_order' => (int)$req->input('sort_order', (int)($item['sort_order'] ?? 0)),
                'status' => (int)$req->input('status', (int)($item['status'] ?? 1)),
            ],
            'action' => $this->url($item === null ? 'create' : 'edit/' . $item['id']),
        ]));
    }

    private function save(?array $item, Request $req): never
    {
        $v = static fn(string $key) => trim((string)$req->input($key, ''));
        // F2（P11e）：图片上传（等价旧 banner_edit uploadFile($_FILES['image'],'banners')）——先于校验
        $imagePath = $v('image_path');
        if (!empty($_FILES['image']['name'])) {
            $uploaded = \Plugin\portal\ContentAdminService::upload($_FILES['image'], 'banners');
            if (!empty($uploaded['success'])) {
                $imagePath = (string)$uploaded['path'];
            }
        }
        $errors = [];
        if ($v('title') === '') {
            $errors[] = '轮播标题不能为空';
        }
        // F11 补点（白R3-3）：落库前超长校验（banners.title varchar(100)）
        if ($err = \App\Core\Validate::maxLen($v('title'), 100, '轮播标题')) {
            $errors[] = $err;
        }
        if ($imagePath === '') {
            $errors[] = '轮播图片不能为空';
        }
        $linkUrl = $v('link_url');
        if ($linkUrl !== '' && !preg_match('#^(https?://|/)#i', $linkUrl)) {
            $errors[] = '跳转链接必须是 http(s) 地址或站内路径（/ 开头）';
        }
        if ($errors !== []) {
            $this->form($item, $req, $errors);
        }
        $data = [
            'title' => $v('title'),
            'description' => $v('description'),
            'image_path' => $imagePath,
            'link_url' => $linkUrl,
            'sort_order' => max(0, (int)$req->input('sort_order', 0)),
            'status' => (int)$req->input('status', 1) === 0 ? 0 : 1,
        ];
        if ($item === null) {
            $data['tenant_id'] = TenantResolver::id();
            Db::insert('banners', $data);
        } else {
            Db::update('banners', $data, 'id = ? AND tenant_id = ?', [(int)$item['id'], TenantResolver::id()]);
        }
        Response::redirect($this->url());
    }

    private function url(string $path = ''): string
    {
        return TenantResolver::url('/banner' . ($path !== '' ? '/' . $path : ''));
    }
}
