<?php
declare(strict_types=1);

namespace Plugin\copybook\controllers;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\copybook\CopybookFileService as FileService;
use Plugin\mp\MpPlugin;
use Plugin\mp\MpWebView;
use Plugin\portal\P10dService;
use Plugin\portal\PortalPlugin;
use Plugin\portal\PortalService;

/** 学生端字帖：打印列表 / 上传文件预览 / 田字格预览 / 下载（含小程序票据免会话）。 */
final class CopybookStudentController
{
    public function printList(Request $req): void
    {
        Response::html(view('copybook::print_list_h5', [
            'rows' => FileService::listActive(),
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'fileUrl' => static fn(array $book, int $page = 1, string $format = 'png'): string => FileService::fileUrl($book, $page, $format),
            'isStudent' => P10dService::isStudent(),
            'formatDate' => static fn(?string $date, string $format = 'Y-m-d H:i'): string => PortalService::formatDate($date, $format),
            'isMp' => MpWebView::isMp($req),
            'activePage' => 'user_center',
        ]));
    }

    public function view(Request $req, string $id): void
    {
        $book = FileService::active((int)$id, true);
        if ($book === null) {
            Response::notFound('字帖不存在或未启用');
        }
        if (!FileService::isFileType($book)) {
            Response::redirect(TenantResolver::url('copybook/preview/' . $id));
        }

        Response::html(view('copybook::view_h5', [
            'book' => $book,
            'directUrl' => FileService::directUrl($book),
            'fileUrl' => static fn(array $b, int $page = 1, string $format = 'png'): string => FileService::fileUrl($b, $page, $format),
            'isMp' => MpWebView::isMp($req),
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'csrfToken' => Csrf::token(),
            'tenantSlug' => TenantResolver::slug(),
            'activePage' => 'user_center',
        ]));
    }

    public function previewH5(Request $req, string $id): void
    {
        $book = FileService::active((int)$id, true);
        if ($book === null) {
            Response::notFound('字帖不存在或未启用');
        }
        $pages = FileService::paginate(FileService::gridRows($book));

        Response::html(view('copybook::preview_h5', [
            'book' => $book,
            'pages' => $pages,
            'pageCount' => count($pages),
            'downloadUrl' => TenantResolver::url('copybook/download/' . $id, ['format' => 'png']),
            'pdfUrl' => TenantResolver::url('copybook/download/' . $id, ['format' => 'pdf']),
            'isMp' => MpWebView::isMp($req),
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'csrfToken' => Csrf::token(),
            'tenantSlug' => TenantResolver::slug(),
            'activePage' => 'user_center',
        ]));
    }

    public function download(Request $req, string $id): void
    {
        // 小程序原生页 filedl 不带 H5 会话：凭一次性票据下载（兼容旧参数 save_ticket）
        $ticket = trim((string)($req->query('ticket', '') ?: $req->query('save_ticket', '')));
        if ($ticket !== '') {
            MpPlugin::bootLegacyServices();
            $payload = \MiniProgramService::consumeFileTicket($ticket);
            if (!$payload || (int)($payload['copybook_id'] ?? 0) !== (int)$id) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
                echo '下载凭证无效或已过期，请返回字帖页面重新操作';
                exit;
            }
        } else {
            Auth::requireUser($req);
        }

        $page = max(1, (int)$req->query('page', 1));
        $format = in_array($req->query('format'), ['pdf', 'png'], true) ? (string)$req->query('format') : 'png';

        $book = FileService::active((int)$id, true);
        if ($book === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo '字帖不存在';
            exit;
        }

        FileService::download($book, $page, $format);
    }
}
