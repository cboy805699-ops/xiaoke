<?php
declare(strict_types=1);

namespace Plugin\portal\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService as CourseS;
use Plugin\portal\P10dService;
use Plugin\portal\PortalPlugin;
use Plugin\portal\PortalService;
use Plugin\portal\VideoService as S;

/**
 * 课程视频（P10d 迁移自旧 pages/video_list.php / video_play.php）：
 * 列表任意已登录角色可看（学生按已购课程过滤）；播放页仅学生，
 * POST 上报进度经 Csrf::middleware() 校验后返回 JSON。
 */
final class VideoController
{
    /** 视频列表：GET 仅渲染 */
    public function list(Request $req): void
    {
        Auth::requireUser($req);

        $uid = (int)Session::get('user_id', 0);
        $page = max(1, (int)$req->query('page', 1));
        $result = S::list($uid, P10dService::isStudent(), $page);

        Response::html(view('portal::video_list', [
            'videos' => $result['videos'],
            'total' => $result['total'],
            'page' => $result['page'],
            'perPage' => $result['perPage'],
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'formatDate' => static fn(?string $d, string $f = 'Y-m-d H:i'): string => PortalService::formatDate($d, $f),
            'activePage' => '',
        ]));
    }

    /** 播放页：GET 渲染；POST 写入进度并返回 {"success":true} */
    public function play(Request $req, string $id): void
    {
        // requireRole 返回中间件闭包，控制器内直接以当前请求调用，避免绕过角色校验
        Auth::requireRole(1)($req);

        $studentId = (int)Session::get('user_id', 0);
        $videoId = (int)$id;
        $listUrl = PortalPlugin::menuUrl('index.php?action=video_list');

        if ($videoId <= 0) {
            CourseS::flashSet('error', '参数错误');
            Response::redirect($listUrl);
        }

        $video = S::detail($videoId, $studentId);
        if ($video === null) {
            CourseS::flashSet('error', '视频不存在或已被删除');
            Response::redirect($listUrl);
        }

        // 学生只能播放已购买课程的视频（未关联课程的视频放行）
        if (!empty($video['course_id']) && !S::purchased($studentId, (int)$video['course_id'])) {
            CourseS::flashSet('error', '您未购买该课程，无法观看视频');
            Response::redirect($listUrl);
        }

        $progress = S::progress($videoId, $studentId);

        if ($req->isPost()) {
            S::saveProgress(
                $videoId,
                $studentId,
                (int)$req->input('current_time', 0),
                (int)$req->input('is_completed', 0)
            );
            Response::json(['success' => true]);
        }

        Response::html(view('portal::video_play', [
            'video' => $video,
            'progress' => $progress,
            'playUrl' => TenantResolver::url('portal/video/play/' . $videoId),
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'formatDate' => static fn(?string $d, string $f = 'Y-m-d H:i'): string => PortalService::formatDate($d, $f),
            'csrfToken' => Csrf::token(),
        ]));
    }
}
