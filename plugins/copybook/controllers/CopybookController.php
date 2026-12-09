<?php
declare(strict_types=1);

namespace Plugin\copybook\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\mp\MpPlugin;
use Plugin\mp\MpWebView;

/** 字帖与字库管理：教务端 CRUD + 学生端列表/田字格预览。 */
final class CopybookController
{
    private function url(string $path = ''): string
    {
        return TenantResolver::url('copybook' . ($path === '' ? '' : '/' . $path));
    }

    public function index(Request $req): never
    {
        // R3-1 功能缺口补回：旧 copybook_list.php 每页 15 条 + renderPagination（functions.php），
        // 新版此前无分页。仅补 LIMIT/OFFSET 与总数查询，不改排序/字段/状态语义；
        // 分页参数走 GET 且 intval 白名单校验。
        $tenantId = TenantResolver::id();
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 15;
        $total = (int)Db::scalar('SELECT COUNT(*) FROM copybooks WHERE tenant_id = ?', [$tenantId]);
        $pages = max(1, (int)ceil($total / $perPage));
        if ($page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $perPage;
        $rows = Db::select(
            'SELECT b.*, c.name AS category_name FROM copybooks b
             LEFT JOIN copybook_categories c ON c.id = b.category_id
             WHERE b.tenant_id = ? ORDER BY b.status DESC, b.sort_order DESC, b.id DESC
             LIMIT ' . $offset . ', ' . $perPage,
            [$tenantId]
        );
        Response::html(view('copybook::list', [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'perPage' => $perPage,
        ]));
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
        // ACTION_MAP（copybook_edit→copybook/edit/{id}）在旧版「创建」入口（无 id）下
        // 会得到字面 {id}/0：等价旧版 copybook_edit?id=0 走创建，不 404（R1 §3.1 批次 C）
        $book = (int)$id > 0 ? $this->find($id) : null;
        if ((int)$id > 0 && $book === null) {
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
        // R1 §3.2 批次 C：对齐旧 copybook_char_library 结构（分类 Tab / 说明条 /
        // 添加汉字 / 字库预览+悬停删除 / 完整字串），active 分类由 category_id 指定
        $tenantId = TenantResolver::id();
        $cats = Db::select('SELECT * FROM copybook_categories WHERE tenant_id = ? ORDER BY sort_order, id', [$tenantId]);
        $activeId = (int)$req->query('category_id', 0);
        $active = null;
        foreach ($cats as $cat) {
            if ((int)$cat['id'] === $activeId) {
                $active = $cat;
                break;
            }
        }
        if ($active === null && $cats !== []) {
            $active = $cats[0];
            $activeId = (int)$active['id'];
        }

        $chars = [];
        $libraryText = '';
        if ($active !== null) {
            $rows = Db::select(
                'SELECT id, hanzi FROM copybook_char_library WHERE category_id = ? AND tenant_id = ? ORDER BY sort_order, id',
                [$activeId, $tenantId]
            );
            $chars = array_column($rows, 'hanzi', 'id');
            $libraryText = implode('', array_column($rows, 'hanzi'));
        }
        Response::html(view('copybook::categories', [
            'categories' => $cats,
            'active' => $active,
            'activeId' => $activeId,
            'chars' => $chars,
            'libraryText' => $libraryText,
        ]));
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
        // 旧版 flash：已添加 N 个汉字 / 没有新增汉字（可能已存在）（copybook_char_library.php:45）
        Session::set('flash', ['type' => 'success', 'message' => $added > 0 ? '已添加 ' . $added . ' 个汉字' : '没有新增汉字（可能已存在）']);
        Response::redirect($this->url('categories', $categoryId > 0 ? ['category_id' => $categoryId] : []));
    }

    public function deleteChar(Request $req, string $id): never
    {
        $deleted = Db::execute('DELETE FROM copybook_char_library WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        if ($deleted > 0) {
            Session::set('flash', ['type' => 'success', 'message' => '已删除']);
        }
        $categoryId = (int)$req->input('category_id', 0);
        Response::redirect($this->url('categories', $categoryId > 0 ? ['category_id' => $categoryId] : []));
    }

    /** 旧 clear_category（copybook_char_library.php:58-62）：清空该分类字库 */
    public function clearCategory(Request $req): never
    {
        $categoryId = (int)$req->input('category_id', 0);
        if ($categoryId > 0) {
            Db::execute(
                'DELETE FROM copybook_char_library WHERE category_id = ? AND tenant_id = ?',
                [$categoryId, TenantResolver::id()]
            );
            Session::set('flash', ['type' => 'success', 'message' => '已清空该分类字库']);
        }
        Response::redirect($this->url('categories', $categoryId > 0 ? ['category_id' => $categoryId] : []));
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
        $tenantId = TenantResolver::id();
        $categories = Db::select(
            'SELECT id, name FROM copybook_categories WHERE tenant_id = ? ORDER BY sort_order, id',
            [$tenantId]
        );
        // 字库文本（「从字库填入」JS 用；等价旧 getCopybookLibraryText）
        $libraryTexts = [];
        foreach ($categories as $cat) {
            $rows = Db::select(
                'SELECT hanzi FROM copybook_char_library WHERE category_id = ? AND tenant_id = ? ORDER BY sort_order, id',
                [(int)$cat['id'], $tenantId]
            );
            $libraryTexts[(int)$cat['id']] = implode('', array_column($rows, 'hanzi'));
        }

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
            'categories' => $categories,
            'libraryTexts' => $libraryTexts,
            'action' => $this->url($book === null ? 'create' : 'edit/' . $book['id']),
        ]));
    }

    private function save(?array $book, Request $req): never
    {
        $tenantId = TenantResolver::id();
        // 校验顺序与文案对齐旧 copybook_edit.php:19-47（批次 C · R1 §3.1）
        $title = trim((string)$req->input('title', ''));
        $categoryId = (int)$req->input('category_id', 0);
        $presetChar = mb_substr(
            preg_replace('/\s+/u', '', (string)$req->input('preset_char', '')) ?? '',
            0,
            1,
            'UTF-8'
        );
        $content = preg_replace('/\s+/u', '', (string)$req->input('content', '')) ?? '';
        $errors = [];
        if ($title === '') {
            $errors[] = '请输入字帖名称';
        } elseif ($categoryId <= 0) {
            $errors[] = '请选择字帖分类';
        } elseif ($presetChar === '') {
            $errors[] = '请设置首字示范（一个汉字）';
        } elseif ($content === '') {
            $errors[] = '请输入练习文字内容';
        }
        if ($errors !== []) {
            $this->form($book, $req, $errors);
        }
        $data = [
            'title' => $title,
            'category_id' => $categoryId,
            'preset_char' => $presetChar,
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
            Session::set('flash', ['type' => 'success', 'message' => '字帖已创建']);
        } else {
            Db::update('copybooks', $data, 'id = ? AND tenant_id = ?', [(int)$book['id'], $tenantId]);
            Session::set('flash', ['type' => 'success', 'message' => '字帖已更新']);
        }
        Response::redirect($this->url());
    }

    // ---- R1 §3.3 批次 C：上传字帖（旧 pages/copybook_upload.php 整页复刻）----

    public function upload(Request $req): never
    {
        $this->uploadForm($req, '');
    }

    public function storeUpload(Request $req): never
    {
        $title = trim((string)$req->input('title', ''));
        // 旧 createCopybookFromUpload（functions.php:1125）只读复用：
        // 经 bootLegacyServices 载入旧函数（含 uploadFile('copybook') 落盘与 type=2 写库）
        MpPlugin::bootLegacyServices();
        $result = \createCopybookFromUpload($title, $_FILES['file'] ?? []);
        if (!empty($result['success'])) {
            Session::set('flash', ['type' => 'success', 'message' => (string)($result['message'] ?? '上传成功')]);
            Response::redirect($this->url());
        }
        $this->uploadForm($req, (string)($result['message'] ?? '上传失败'));
    }

    private function uploadForm(Request $req, string $error): never
    {
        $isMp = MpWebView::isMp($req);
        $mpBackUrl = '';
        if ($isMp) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = (string)($_SERVER['HTTP_HOST'] ?? '');
            if ($host !== '') {
                $slug = TenantResolver::slug();
                $mpBackUrl = $scheme . '://' . $host . TenantResolver::url('copybook', $slug !== '' ? ['tenant' => $slug] : []);
            }
        }
        Response::html(view('copybook::upload', [
            'error' => $error,
            'titleValue' => (string)$req->input('title', ''),
            'isMp' => $isMp,
            'mpBackUrl' => $mpBackUrl,
            'ticketUrl' => TenantResolver::url('mp/copybook/ticket'),
            'tenantSlug' => TenantResolver::slug(),
            'listUrl' => $this->url(),
        ]));
    }
}
