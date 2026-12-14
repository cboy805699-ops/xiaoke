<?php
declare(strict_types=1);

namespace Plugin\news\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\news\CommentService;

/** 新闻管理：教务端 CRUD/置顶，学生端浏览。 */
final class NewsController
{
    public function index(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $where = 'tenant_id = ?';
        $params = [$tenantId];
        $kw = trim((string)$req->query('q', ''));
        if ($kw !== '') {
            $where .= ' AND title LIKE ?';
            $params[] = '%' . $kw . '%';
        }
        $page = $req->page();
        $perPage = 15;
        $total = (int)Db::scalar("SELECT COUNT(*) FROM news WHERE {$where}", $params);
        $rows = Db::select(
            "SELECT * FROM news WHERE {$where} ORDER BY is_top DESC, created_at DESC LIMIT "
            . (($page - 1) * $perPage) . ", {$perPage}",
            $params
        );
        Response::html(view('news::list', [
            'rows' => $rows,
            'q' => $kw,
            'page' => $page,
            'pages' => (int)ceil($total / $perPage),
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
        // ACTION_MAP（news_edit→news/edit/{id}）在旧版「发布」入口（无 id）下
        // 会得到字面 {id}/0：等价旧版 news_edit?id=0 走创建，不 404（DF-005，同 copybook_edit 先例）
        $item = (int)$id > 0 ? $this->find($id) : null;
        if ((int)$id > 0 && $item === null) {
            Response::notFound('新闻不存在');
        }
        $this->form($item, $req, []);
    }

    public function update(Request $req, string $id): never
    {
        $item = $this->find($id);
        if ($item === null) {
            Response::notFound('新闻不存在');
        }
        $this->save($item, $req);
    }

    public function delete(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        Db::transaction(function () use ($id, $tenantId): void {
            // news_comment_reactions 通过 comment_id 关联评论（无 news_id 列），先删评论的点赞
            Db::execute(
                'DELETE FROM news_comment_reactions WHERE tenant_id = ? AND comment_id IN
                 (SELECT id FROM news_comments WHERE news_id = ? AND tenant_id = ?)',
                [$tenantId, (int)$id, $tenantId]
            );
            Db::execute('DELETE FROM news_reactions WHERE news_id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
            Db::execute('DELETE FROM news_comments WHERE news_id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
            Db::execute('DELETE FROM news WHERE id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        });
        Response::redirect($this->url());
    }

    /**
     * 评论/互动 AJAX 三契约（P11e，等价旧 news_comment_ajax）：
     * GET|POST action_type=list|post|article_react；统一 JSON 出口。
     */
    public function commentAjax(Request $req): never
    {
        $actionType = (string)($req->input('action_type', '') ?: $req->query('action_type', 'list'));
        $newsId = (int)($req->input('news_id', 0) ?: $req->query('news_id', 0));
        $user = Auth::user();

        $payload = match ($actionType) {
            'list' => CommentService::list($newsId),
            'post' => CommentService::post($newsId, (string)$req->input('content', ''), $user),
            'article_react' => CommentService::react($newsId, (string)$req->input('reaction_type', ''), $user),
            default => ['success' => false, 'message' => '未知操作'],
        };
        Response::json($payload);
    }

    public function toggleTop(Request $req, string $id): never
    {        $item = $this->find($id);
        if ($item !== null) {
            Db::update('news', ['is_top' => (int)$item['is_top'] ? 0 : 1], 'id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        }
        Response::redirect($this->url());
    }

    public function portal(Request $req): never
    {
        $page = $req->page();
        $perPage = 15;
        $tenantId = TenantResolver::id();
        $total = (int)Db::scalar('SELECT COUNT(*) FROM news WHERE tenant_id = ? AND status = 1', [$tenantId]);
        $rows = Db::select(
            'SELECT id, title, summary, cover_image, author, view_count, like_count, flower_count, published_at, created_at
             FROM news WHERE tenant_id = ? AND status = 1 ORDER BY is_top DESC, published_at DESC, id DESC LIMIT '
            . (($page - 1) * $perPage) . ", {$perPage}",
            [$tenantId]
        );
        Response::html(view('news::portal', ['rows' => $rows, 'page' => $page, 'pages' => (int)ceil($total / $perPage)]));
    }

    public function view(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $item = Db::first(
            'SELECT * FROM news WHERE id = ? AND tenant_id = ? AND status = 1',
            [(int)$id, $tenantId]
        );
        if ($item === null) {
            Response::notFound('新闻不存在或未发布');
        }
        // 浏览量 +1（与旧版详情页一致）
        Db::execute('UPDATE news SET view_count = view_count + 1 WHERE id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        $comments = Db::select(
            'SELECT nickname, content, like_count, flower_count, created_at FROM news_comments
             WHERE news_id = ? AND tenant_id = ? ORDER BY created_at DESC, id DESC LIMIT 50',
            [(int)$id, $tenantId]
        );
        Response::html(view('news::detail', ['item' => $item, 'comments' => $comments]));
    }

    private function find(string $id): ?array
    {
        return Db::first('SELECT * FROM news WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
    }

    private function form(?array $item, Request $req, array $errors): never
    {
        Response::html(view('news::form', [
            'item' => $item,
            'errors' => $errors,
            'values' => [
                'title' => (string)$req->input('title', $item['title'] ?? ''),
                'summary' => (string)$req->input('summary', $item['summary'] ?? ''),
                'content' => (string)$req->input('content', $item['content'] ?? ''),
                'cover_image' => (string)$req->input('cover_image', $item['cover_image'] ?? ''),
                'author' => (string)$req->input('author', $item['author'] ?? ''),
                'status' => (int)$req->input('status', (int)($item['status'] ?? 1)),
            ],
            'action' => $this->url($item === null ? 'create' : 'edit/' . $item['id']),
        ]));
    }

    private function save(?array $item, Request $req): never
    {
        $v = static fn(string $key) => trim((string)$req->input($key, ''));
        $errors = [];
        if ($v('title') === '') {
            $errors[] = '新闻标题不能为空';
        }
        // F11 补点（白R3-3）：落库前超长校验（news.title varchar(200)）
        if ($err = \App\Core\Validate::maxLen($v('title'), 200, '新闻标题')) {
            $errors[] = $err;
        }
        if ($v('content') === '') {
            $errors[] = '新闻内容不能为空';
        }
        $status = (int)$req->input('status', 1) === 0 ? 0 : 1;
        if ($errors !== []) {
            $this->form($item, $req, $errors);
        }
        // F2（P11e）：封面图上传——直传 URL 优先，$_FILES 回退服务器中转（等价旧 news_edit）
        $coverImage = $v('cover_image');
        if (function_exists('validateDirectUploadUrl')) {
            $directCover = \validateDirectUploadUrl(trim((string)$req->input('cover_image_url', '')), 'news');
            if ($directCover !== '') {
                $coverImage = $directCover;
            }
        }
        if (!empty($_FILES['cover_image']['name'])) {
            $uploaded = \Plugin\portal\ContentAdminService::upload($_FILES['cover_image'], 'news');
            if (!empty($uploaded['success'])) {
                $coverImage = (string)$uploaded['path'];
            }
        }
        $data = [
            'title' => $v('title'),
            'summary' => $v('summary'),
            'content' => (string)$req->input('content', ''),
            'cover_image' => $coverImage,
            'author' => $v('author'),
            'status' => $status,
        ];
        // 首次由草稿转发布时记录发布时间（与旧版一致）
        if ($status === 1 && $item !== null && empty($item['published_at'])) {
            $data['published_at'] = date('Y-m-d H:i:s');
        }
        if ($item === null) {
            if ($status === 1) {
                $data['published_at'] = date('Y-m-d H:i:s');
            }
            $data['tenant_id'] = TenantResolver::id();
            Db::insert('news', $data);
        } else {
            Db::update('news', $data, 'id = ? AND tenant_id = ?', [(int)$item['id'], TenantResolver::id()]);
        }
        Response::redirect($this->url());
    }

    private function url(string $path = ''): string
    {
        return \App\Tenant\TenantResolver::url('/news' . ($path !== '' ? '/' . $path : ''));
    }
}
