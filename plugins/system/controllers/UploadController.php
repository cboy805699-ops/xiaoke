<?php
declare(strict_types=1);

namespace Plugin\system\controllers;

use App\Auth\Auth;
use App\Core\Request;
use App\Core\Response;
use Plugin\system\SystemService as S;

/** 统一上传端点（P11f · F2 后半，迁移自旧 kindeditor_upload/upload_file/upload_ticket）。 */
final class UploadController
{
    /** KindEditor：{error:0,url} / {error:1,message}，HTTP 恒 200 */
    public function kindeditor(Request $req): never
    {
        if (!$req->isPost()) {
            Response::json(['error' => 1, 'message' => '请求方法错误']);
        }
        Response::json(S::kindeditorUpload($_FILES['imgFile'] ?? []));
    }

    /** 通用文件上传：未登录 401 JSON；post_max_size 提示；单/多文件 */
    public function file(Request $req): never
    {
        if (!Auth::isUserLoggedIn()) {
            Response::json(['success' => false, 'message' => '登录已过期，请刷新页面重新登录'], 401);
        }
        if (!$req->isPost()) {
            Response::json(['success' => false, 'message' => '请求方法错误']);
        }
        $contentLength = (int)($req->server['CONTENT_LENGTH'] ?? 0);
        if (empty($_FILES) && $contentLength > 0) {
            Response::json([
                'success' => false,
                'message' => '上传失败：文件可能超过服务器限制（post_max_size=' . ini_get('post_max_size')
                    . '，upload_max_filesize=' . ini_get('upload_max_filesize')
                    . '）。手机照片/视频较大时请压缩后上传，或联系管理员调大 PHP 配置。',
            ]);
        }
        Response::json(S::uploadFiles($_FILES));
    }

    /** 七牛直传票据：未登录 401、非 POST 405 */
    public function ticket(Request $req): never
    {
        if (!Auth::isUserLoggedIn()) {
            Response::json(['success' => false, 'message' => '登录已过期，请刷新页面重新登录'], 401);
        }
        if (!$req->isPost()) {
            Response::json(['success' => false, 'message' => '请求方法错误'], 405);
        }
        Response::json(S::uploadTicket(
            (string)$req->input('subdir', ''),
            (string)$req->input('ext', ''),
            (string)$req->input('filename', '')
        ));
    }
}
