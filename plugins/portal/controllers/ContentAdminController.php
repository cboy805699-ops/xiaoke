<?php

declare(strict_types=1);

namespace Plugin\portal\controllers;

use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\portal\ContentAdminService as C;

/**
 * 内容运营域管理端控制器（P11e，等价旧 poster_bg_list/edit、campus_poster、
 * notice_list、page_content_manage、public_video_list/edit 共 7 页 8 action）。
 * 守卫：requireRole(3)（旧 requireRole([ROLE_ADMIN])）+ FeatureGate 旧功能码（F4）。
 */
final class ContentAdminController
{
    private function url(string $path, array $params = []): string
    {
        return TenantResolver::url($path, $params);
    }

    private function flash(): ?array
    {
        $flash = C::flashGet();

        return is_array($flash) && !empty($flash['message']) ? $flash : null;
    }

    /* ================= 海报背景列表（旧 poster_bg_list） ================= */

    public function posterBgList(Request $req): never
    {
        if ($req->method === 'POST') {
            $action = (string)$req->input('action', '');
            $id = (int)$req->input('id', 0);
            if ($action === 'delete') {
                C::posterBackgroundDelete($id);
            } elseif ($action === 'toggle') {
                C::posterBackgroundToggle($id, (int)$req->input('status', 0));
            }
            Response::redirect($this->url('portal/poster-bg'));
        }

        Response::html(view('portal::content/poster_bg_list', [
            'backgrounds' => C::posterBackgrounds(false),
            'editUrl' => $this->url('portal/poster-bg/edit'),
            'listUrl' => $this->url('portal/poster-bg'),
        ]));
    }

    /* ================= 海报背景编辑（旧 poster_bg_edit） ================= */

    public function posterBgEdit(Request $req, string $id = ''): never
    {
        $bgId = (int)$id;
        $background = C::posterBackgroundFind($bgId);
        $error = '';

        if ($req->method === 'POST') {
            $error = C::posterBackgroundSave(
                $req->all(),
                $_FILES['image'] ?? [],
                $bgId
            );
            if ($error === '') {
                Response::redirect($this->url('portal/poster-bg'));
            }
        }

        Response::html(view('portal::content/poster_bg_edit', [
            'bgId' => $bgId,
            'background' => $background,
            'error' => $error,
            'imageUrl' => $background ? C::posterBackgroundPublicUrl((string)$background['image_path'], (string)($background['title'] ?? '')) : '',
            'listUrl' => $this->url('portal/poster-bg'),
            'formUrl' => $this->url($bgId > 0 ? 'portal/poster-bg/edit/' . $bgId : 'portal/poster-bg/edit'),
        ]));
    }

    /* ================= 招生海报设计器（旧 campus_poster） ================= */

    public function campusPoster(Request $req): never
    {
        $tenant = TenantResolver::current();
        $tenantOrgName = (string)($tenant['name'] ?? ($tenant['site_name'] ?? ''));
        $posterBackgrounds = C::posterBackgrounds(true);
        $presets = C::posterPresets();
        $error = '';
        $success = '';

        $design = C::posterDesignLoad($tenantOrgName);

        if ($req->method === 'POST') {
            $presetId = trim((string)$req->input('presetId', 'tutoring-spring'));
            $orgName = trim((string)$req->input('orgName', ''));
            $title = trim((string)$req->input('title', ''));
            $subtitle = trim((string)$req->input('subtitle', ''));
            $intro = trim((string)$req->input('intro', ''));
            $ctaText = trim((string)$req->input('ctaText', '预约体验课'));
            $logoUrl = trim((string)$req->input('logoUrl', ''));
            $bg = trim((string)$req->input('background', ''));
            $layoutJson = trim((string)$req->input('layoutJson', ''));
            $applyPresetLayout = trim((string)$req->input('applyPresetLayout', '')) === '1';
            $courses = $req->input('courses', []);
            if (!is_array($courses)) {
                $courses = [$courses];
            }

            if ($title === '') {
                $error = '请填写主标题';
            } elseif (!isset($presets[$presetId])) {
                $error = '请选择有效版式';
            } else {
                $logoDefault = defined('SITE_LOGO_URL') ? (string)SITE_LOGO_URL : '';
                $bgUrl = C::posterBackgroundMatchUrl($bg, $posterBackgrounds);

                $design = C::posterDesignNormalize([
                    'presetId' => $presetId,
                    'backgroundUrl' => $bgUrl,
                    'content' => [
                        'logoUrl' => $logoUrl !== '' ? $logoUrl : $logoDefault,
                        'orgName' => $orgName !== '' ? $orgName : $tenantOrgName,
                        'title' => $title,
                        'subtitle' => $subtitle,
                        'courses' => $courses,
                        'intro' => $intro,
                        'ctaText' => $ctaText !== '' ? $ctaText : '预约体验课',
                    ],
                    'layout' => $design['layout'],
                ], $tenantOrgName);

                if ($applyPresetLayout) {
                    if (function_exists('applyPosterPresetLayout')) {
                        $design = \applyPosterPresetLayout($design, $presetId);
                    }
                } elseif ($layoutJson !== '') {
                    $decoded = json_decode($layoutJson, true);
                    if (is_array($decoded)) {
                        $design['layout']['items'] = array_merge($design['layout']['items'], $decoded);
                        $design = C::posterDesignNormalize($design, $tenantOrgName);
                    }
                }

                C::posterDesignSave($design);
                C::flashSet('success', '招生海报已保存，学生推广海报将同步文案与版式');
                Response::redirect($this->url('portal/campus-poster'));
            }
        }

        $flash = $this->flash();
        if ($flash && ($flash['type'] ?? '') === 'success') {
            $success = (string)$flash['message'];
        }

        // 背景下拉的 stored/public 映射与当前选中值（等价旧 campusBgUrlMap 逻辑）
        $bgStoredSelected = '';
        $campusBgUrlMap = [];
        $bgUrl = (string)($design['backgroundUrl'] ?? '');
        foreach ($posterBackgrounds as $bgRow) {
            $stored = C::canonicalizeUploadStoredPathForDb((string)($bgRow['image_path'] ?? ''));
            $publicUrl = (string)($bgRow['image_url'] ?? C::posterBackgroundPublicUrl($stored, (string)($bgRow['title'] ?? '')));
            $publicUrl = preg_replace('#^/+(https?://)#i', '$1', $publicUrl) ?: $publicUrl;
            if ($stored !== '') {
                $campusBgUrlMap[$stored] = $publicUrl;
            }
            if ($bgUrl !== '' && ($publicUrl === $bgUrl || $stored === $bgUrl)) {
                $bgStoredSelected = $stored;
            }
        }

        Response::html(view('portal::content/campus_poster', [
            'design' => $design,
            'presets' => $presets,
            'presetLayouts' => C::posterPresetLayouts(),
            'posterBackgrounds' => $posterBackgrounds,
            'campusBgUrlMap' => $campusBgUrlMap,
            'bgStoredSelected' => $bgStoredSelected,
            'error' => $error,
            'success' => $success,
            'orgName' => $tenantOrgName,
            'bgListUrl' => $this->url('portal/poster-bg'),
            'formUrl' => $this->url('portal/campus-poster'),
        ]));
    }

    /* ================= 班级通知（旧 notice_list） ================= */

    public function noticeList(Request $req): never
    {
        $error = '';
        $success = '';

        if ($req->method === 'POST') {
            $action = (string)$req->input('action', '');
            $noticeId = (int)$req->input('notice_id', 0);

            if ($action === 'delete') {
                C::noticeDelete($noticeId);
            } elseif ($action === 'toggle_top') {
                C::noticeToggleTop($noticeId, (int)$req->input('is_top', 0));
            } elseif ($action === 'toggle_status') {
                C::noticeToggleStatus($noticeId, (int)$req->input('status', 0));
            } elseif ($action === 'save') {
                $err = C::noticeSave($req->all());
                if ($err !== '') {
                    $error = $err;
                }
            }
            if ($error === '') {
                Response::redirect($this->url('portal/notices'));
            }
        }

        $flash = $this->flash();
        if ($flash) {
            if (($flash['type'] ?? '') === 'error') {
                $error = (string)$flash['message'];
            } else {
                $success = (string)$flash['message'];
            }
        }

        Response::html(view('portal::content/notice_list', [
            'notices' => C::noticeList(),
            'error' => $error,
            'success' => $success,
            'formUrl' => $this->url('portal/notices'),
        ]));
    }

    /* ================= 单页内容（旧 page_content_manage） ================= */

    public function pageContentManage(Request $req): never
    {
        $error = '';
        $editKey = trim((string)$req->query('key', ''));
        $editPage = null;

        if ($editKey !== '') {
            $editPage = C::pageContentGet($editKey);
        }

        if ($req->method === 'POST') {
            $error = C::pageContentSave($req->all());
            if ($error === '') {
                Response::redirect($this->url('portal/pages'));
            }
        }

        Response::html(view('portal::content/page_content_manage', [
            'pageContents' => C::pageContents(),
            'editKey' => $editKey,
            'editPage' => $editPage,
            'defaultTitles' => C::pageDefaultTitles(),
            'error' => $error,
            'formUrl' => $this->url('portal/pages'),
            'listUrl' => $this->url('portal/pages'),
            'previewBase' => $this->url('portal/public/page'),
        ]));
    }

    /* ================= 公开视频列表（旧 public_video_list） ================= */

    public function videoList(Request $req): never
    {
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 15;

        if ($req->method === 'POST') {
            $action = (string)$req->input('action', '');
            $id = (int)$req->input('id', 0);
            if ($action === 'delete' && $id > 0) {
                C::videoDelete($id);
            } elseif ($action === 'toggle' && $id > 0) {
                C::videoToggle($id);
            }
            Response::redirect($this->url('portal/videos'));
        }

        $total = C::videoCount();
        $pages = (int)ceil($total / $perPage);

        Response::html(view('portal::content/video_list', [
            'videos' => C::videoPage($page, $perPage),
            'page' => $page,
            'pages' => $pages,
            'editUrl' => $this->url('portal/videos/edit'),
        ]));
    }

    /* ================= 公开视频编辑 + AJAX 上传（旧 public_video_edit） ================= */

    public function videoEdit(Request $req, string $id = ''): never
    {
        $videoId = (int)$id;
        $video = C::videoFind($videoId);
        $error = '';

        // AJAX 上传端点：multipart 字段 file → {success,path|message}（等价旧 ?ajax_upload=1）
        if ($req->method === 'POST' && $req->query('ajax_upload') !== null) {
            Response::json(C::videoAjaxUpload($_FILES['file'] ?? null));
        }

        if ($req->method === 'POST') {
            $result = C::videoSave($req->all(), $videoId);
            if ($result['error'] === '') {
                Response::redirect($this->url('portal/videos'));
            }
            $error = (string)$result['error'];
            $video = $result['video'];
        }

        Response::html(view('portal::content/video_edit', [
            'videoId' => $videoId,
            'video' => $video,
            'error' => $error,
            'listUrl' => $this->url('portal/videos'),
            'formUrl' => $this->url($videoId > 0 ? 'portal/videos/edit/' . $videoId : 'portal/videos/edit'),
            'uploadUrl' => $this->url('portal/videos/edit', ['ajax_upload' => 1]),
        ]));
    }
}
