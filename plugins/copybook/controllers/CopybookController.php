<?php
declare(strict_types=1);

namespace Plugin\copybook\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/** 字帖与字库管理：教务端 CRUD + 学生端列表/田字格预览。 */
final class CopybookController
{
    private function url(string $path = ''): string
    {
        return TenantResolver::url('copybook' . ($path === '' ? '' : '/' . $path));
    }

    public function index(Request $req): never
    {
        $rows = Db::select(
            'SELECT b.*, c.name AS category_name FROM copybooks b
             LEFT JOIN copybook_categories c ON c.id = b.category_id
             WHERE b.tenant_id = ? ORDER BY b.status DESC, b.sort_order DESC, b.id DESC',
            [TenantResolver::id()]
        );
        Response::html(view('copybook::list', ['rows' => $rows]));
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
        $book = $this->find($id);
        if ($book === null) {
            Response::notFound('字帖不存在');
        }
        $this->form($book, $req, []);
    }

    public function update(Request $req, string $id): never
    {
        $book = $this->find($id);
        if ($book === null) {
            Response::notFound('字帖不存在');
        }
        $this->save($book, $req);
    }

    public function delete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM copybooks WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url());
    }

    public function toggle(Request $req, string $id): never
    {
        $book = $this->find($id);
        if ($book === null) {
            Response::notFound('字帖不存在');
        }
        Db::update(
            'copybooks',
            ['status' => (int)$book['status'] === 1 ? 0 : 1],
            'id = ? AND tenant_id = ?',
            [(int)$id, TenantResolver::id()]
        );
        Response::redirect($this->url());
    }

    public function categories(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $cats = Db::select('SELECT * FROM copybook_categories WHERE tenant_id = ? ORDER BY sort_order, id', [$tenantId]);
        foreach ($cats as &$cat) {
            $cat['chars'] = array_column(Db::select(
                'SELECT id, hanzi FROM copybook_char_library WHERE category_id = ? AND tenant_id = ? ORDER BY sort_order, id',
                [(int)$cat['id'], $tenantId]
            ), 'hanzi', 'id');
        }
        unset($cat);
        Response::html(view('copybook::categories', ['categories' => $cats]));
    }

    public function addChar(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $hanzi = trim((string)$req->input('hanzi', ''));
        $categoryId = (int)$req->input('category_id', 0);
        $chars = preg_split('//u', $hanzi, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $added = 0;
        foreach ($chars as $char) {
            if (!preg_match('/^[\x{4e00}-\x{9fff}]$/u', $char)) {
                continue;
            }
            $exists = Db::scalar(
                'SELECT COUNT(*) FROM copybook_char_library WHERE category_id = ? AND hanzi = ? AND tenant_id = ?',
                [$categoryId, $char, $tenantId]
            );
            if ($exists) {
                continue;
            }
            $next = (int)Db::scalar(
                'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM copybook_char_library WHERE category_id = ? AND tenant_id = ?',
                [$categoryId, $tenantId]
            );
            Db::insert('copybook_char_library', [
                'category_id' => $categoryId,
                'hanzi' => $char,
                'sort_order' => $next,
                'tenant_id' => $tenantId,
            ]);
            $added++;
        }
        Response::redirect($this->url('categories'));
    }

    public function deleteChar(Request $req, string $id): never
    {
        Db::execute('DELETE FROM copybook_char_library WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url('categories'));
    }

    public function printList(Request $req): never
    {
        $rows = Db::select(
            'SELECT b.*, c.name AS category_name FROM copybooks b
             LEFT JOIN copybook_categories c ON c.id = b.category_id
             WHERE b.tenant_id = ? AND b.status = 1 ORDER BY b.sort_order, b.id',
            [TenantResolver::id()]
        );
        Response::html(view('copybook::print_list', ['rows' => $rows]));
    }

    public function preview(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $book = Db::first(
            'SELECT * FROM copybooks WHERE id = ? AND tenant_id = ? AND status = 1',
            [(int)$id, $tenantId]
        );
        if ($book === null) {
            Response::notFound('字帖不存在或未启用');
        }
        $text = preg_replace('/\s+/u', '', (string)$book['content']) ?? '';
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $cols = max(2, min(12, (int)$book['cols']));
        $rows = max(1, min(8, (int)$book['rows_per_char']));
        Response::html(view('copybook::preview', [
            'book' => $book,
            'chars' => $chars,
            'cols' => $cols,
            'rows' => $rows,
        ]));
    }

    private function find(string $id): ?array
    {
        return Db::first('SELECT * FROM copybooks WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
    }

    private function form(?array $book, Request $req, array $errors): never
    {
        Response::html(view('copybook::form', [
            'book' => $book,
            'errors' => $errors,
            'values' => [
                'title' => (string)$req->input('title', $book['title'] ?? ''),
                'category_id' => (int)$req->input('category_id', $book['category_id'] ?? 0),
                'preset_char' => (string)$req->input('preset_char', $book['preset_char'] ?? ''),
                'content' => (string)$req->input('content', $book['content'] ?? ''),
                'cols' => (int)$req->input('cols', $book['cols'] ?? 10),
                'rows_per_char' => (int)$req->input('rows_per_char', $book['rows_per_char'] ?? 2),
                'sort_order' => (int)$req->input('sort_order', $book['sort_order'] ?? 0),
                'status' => (int)$req->input('status', $book['status'] ?? 1),
            ],
            'categories' => Db::select(
                'SELECT id, name FROM copybook_categories WHERE tenant_id = ? ORDER BY sort_order, id',
                [TenantResolver::id()]
            ),
            'action' => $this->url($book === null ? 'create' : 'edit/' . $book['id']),
        ]));
    }

    private function save(?array $book, Request $req): never
    {
        $tenantId = TenantResolver::id();
        $title = trim((string)$req->input('title', ''));
        $content = preg_replace('/\s+/u', '', (string)$req->input('content', '')) ?? '';
        $errors = [];
        if ($title === '') {
            $errors[] = '字帖名称不能为空';
        }
        if ($content === '') {
            $errors[] = '练习文字不能为空';
        }
        if ((string)$req->input('preset_char', '') === '') {
            $errors[] = '请填写首字示范';
        }
        if ($errors !== []) {
            $this->form($book, $req, $errors);
        }
        $data = [
            'title' => $title,
            'category_id' => (int)$req->input('category_id', 0),
            'preset_char' => trim((string)$req->input('preset_char', '')),
            'content' => $content,
            'cols' => max(2, min(12, (int)$req->input('cols', 10))),
            'rows_per_char' => max(1, min(8, (int)$req->input('rows_per_char', 2))),
            'sort_order' => (int)$req->input('sort_order', 0),
            'status' => (int)$req->input('status', 1) === 0 ? 0 : 1,
        ];
        if ($book === null) {
            Db::insert('copybooks', $data + [
                'type' => 1,
                'creator_id' => Auth::user()['id'],
                'tenant_id' => $tenantId,
            ]);
        } else {
            Db::update('copybooks', $data, 'id = ? AND tenant_id = ?', [(int)$book['id'], $tenantId]);
        }
        Response::redirect($this->url());
    }
}
