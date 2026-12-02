<?php
declare(strict_types=1);

namespace Plugin\portal\controllers;

use App\Core\Request;
use App\Core\Response;
use Plugin\portal\P10dService;
use Plugin\portal\PortalPlugin;
use Plugin\portal\PortalService;
use Plugin\portal\PublicPageService as S;

/**
 * P10d 公开页控制器（迁移自旧 pages/public_course_list.php、course_show.php、
 * teacher_show.php、page_content.php、public_video_play.php）。
 *
 * 全部为无登录守卫的 GET，路由不挂 middleware、不挂 FeatureGate；
 * 数据层每条 SQL 显式 tenant_id = ? 过滤，分页链接走新路由路径。
 */
final class PublicPageController
{
    // ================= 公开视频列表 =================

    public function publicCourses(Request $req): void
    {
        $page = max(1, (int)$req->query('page', 1));
        $result = S::publicVideos($page);

        Response::html(view('portal::public_course_list', [
            'page' => $result['page'],
            'videos' => $result['videos'],
            'total' => $result['total'],
            'activePage' => '',
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'formatDate' => static fn(?string $d, string $f = 'Y-m-d H:i'): string => PortalService::formatDate($d, $f),
            'pagination' => static fn(int $total, int $page, string $path): string => P10dService::pagination($total, $page, 12, $path),
            'formatMoney' => static fn(float|int|string $v): string => P10dService::formatMoney($v),
        ]));
    }

    // ================= 课程展示 =================

    public function courseShow(Request $req): void
    {
        $page = max(1, (int)$req->query('page', 1));
        $result = S::courses($page);

        Response::html(view('portal::course_show', [
            'page' => $result['page'],
            'courses' => $result['courses'],
            'total' => $result['total'],
            'activePage' => '',
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'formatDate' => static fn(?string $d, string $f = 'Y-m-d H:i'): string => PortalService::formatDate($d, $f),
            'pagination' => static fn(int $total, int $page, string $path): string => P10dService::pagination($total, $page, 12, $path),
            'formatMoney' => static fn(float|int|string $v): string => P10dService::formatMoney($v),
        ]));
    }

    // ================= 师资力量 =================

    public function teacherShow(Request $req): void
    {
        $page = max(1, (int)$req->query('page', 1));
        $result = S::teachers($page);

        Response::html(view('portal::teacher_show', [
            'page' => $result['page'],
            'teachers' => $result['teachers'],
            'total' => $result['total'],
            'activePage' => '',
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'formatDate' => static fn(?string $d, string $f = 'Y-m-d H:i'): string => PortalService::formatDate($d, $f),
            'pagination' => static fn(int $total, int $page, string $path): string => P10dService::pagination($total, $page, 12, $path),
            'formatMoney' => static fn(float|int|string $v): string => P10dService::formatMoney($v),
            'avatarHtml' => static fn(?string $avatar, string $name, int $size = 64): string => P10dService::avatarHtml($avatar, $name, $size),
        ]));
    }

    // ================= 单页内容（路由 /public/page/{key}） =================

    public function pageContent(Request $req, string $key): void
    {
        $key = trim($key);
        if (!in_array($key, ['about', 'pricing', 'contact'], true)) {
            $key = 'about';
        }
        $titles = P10dService::pageTitles();
        $row = P10dService::pageContent($key);
        $title = (string)($row['title'] ?? ($titles[$key] ?? '单页内容'));
        // richContent 已做白名单清洗，视图内直接输出、不转义
        $content = P10dService::richContent((string)($row['content'] ?? ''));

        Response::html(view('portal::page_content', [
            'title' => $title,
            'content' => $content,
            'activePage' => '',
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'formatDate' => static fn(?string $d, string $f = 'Y-m-d H:i'): string => PortalService::formatDate($d, $f),
            'pagination' => static fn(int $total, int $page, string $path): string => P10dService::pagination($total, $page, 12, $path),
            'formatMoney' => static fn(float|int|string $v): string => P10dService::formatMoney($v),
        ]));
    }

    // ================= 公开视频播放 =================

    public function publicVideoPlay(Request $req, string $id): void
    {
        $video = S::publicVideo((int)$id);
        if ($video === null) {
            // 无 portal::notfound 视图，沿用框架的简单 404 输出（与 news 详情一致）
            Response::notFound('视频不存在或未发布');
        }

        Response::html(view('portal::public_video_play', [
            'video' => $video,
            'activePage' => '',
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'formatDate' => static fn(?string $d, string $f = 'Y-m-d H:i'): string => PortalService::formatDate($d, $f),
            'pagination' => static fn(int $total, int $page, string $path): string => P10dService::pagination($total, $page, 12, $path),
            'formatMoney' => static fn(float|int|string $v): string => P10dService::formatMoney($v),
        ]));
    }
}
