<?php
declare(strict_types=1);

namespace Plugin\homework\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService as CourseS;
use Plugin\homework\HomeworkChatService as S;
use Plugin\mp\MpWebView;
use Plugin\portal\P10dService;
use Plugin\portal\PortalPlugin;

/** 作业对话（P10e）：学生/教师共用详情页 + 学生当天作业修改页。 */
final class HomeworkChatController
{
    /** 无权访问：沿用 portal 布局的简单提示页（旧 homework_chat.php L42-58） */
    private function denied(): never
    {
        require_once __DIR__ . '/../../portal/views/_layout.php';
        ob_start();
        portal_layout_header('无权访问');
        echo '<div style="display:flex;align-items:center;justify-content:center;height:calc(100vh - 60px);background:#f5f5f5;">'
            . '<div style="background:#fff;border-radius:12px;padding:30px;text-align:center;width:90%;max-width:320px;box-shadow:0 2px 10px rgba(0,0,0,0.1);">'
            . '<div style="font-size:48px;color:#e74c3c;margin-bottom:15px;"><i class="fa-solid fa-exclamation-circle"></i></div>'
            . '<h3 style="margin:0 0 15px 0;font-size:18px;color:#333;">无权访问</h3>'
            . '<p style="margin:0 0 20px 0;color:#666;font-size:14px;">您没有权限查看此作业，该作业不属于您的课程。</p>'
            . '<button type="button" onclick="window.location.href=\'' . e(PortalPlugin::menuUrl('index.php?action=homework_manage')) . '\'" '
            . 'style="width:100%;padding:12px;background:#667eea;color:#fff;border:none;border-radius:8px;font-size:16px;cursor:pointer;">返回作业管理</button>'
            . '</div></div>';
        portal_layout_footer('homework');
        Response::html((string)ob_get_clean());
    }

    private function menuUrl(string $href): string
    {
        return PortalPlugin::menuUrl($href);
    }

    /** GET 渲染对话；POST（op / 点评回复）统一 JSON 响应 */
    public function chat(Request $req, string $id): void
    {
        Auth::requireUser($req);
        $sid = (int)$id;
        $uid = (int)Session::get('user_id', 0);
        $isStudent = P10dService::isStudent();
        $isTeacher = !$isStudent;
        $backUrl = $isStudent
            ? $this->menuUrl('index.php?action=homework_list')
            : $this->menuUrl('index.php?action=homework_manage');

        $submission = S::submission($sid);
        if (!$submission) {
            CourseS::flashSet('error', '作业不存在');
            Response::redirect($backUrl);
        }

        $teacherId = (int)($submission['teacher_id'] ?? 0);
        $authorized = $isStudent
            ? (int)($submission['student_id'] ?? 0) === $uid
            : ($teacherId > 0 && $teacherId === $uid);
        if (!$authorized) {
            $this->denied();
            return;
        }

        if ($req->isPost()) {
            $op = trim((string)$req->input('op', ''));
            if ($op !== '') {
                Response::json(S::op(
                    $sid,
                    (int)$req->input('review_id', 0),
                    $op,
                    $uid,
                    $isTeacher,
                    $submission,
                    $req->post
                ));
            }
            Response::json(S::sendMessage(
                $sid,
                $uid,
                (int)$req->input('message_type', 1),
                (string)$req->input('content', ''),
                (string)$req->input('file_path', ''),
                $isTeacher ? (int)$req->input('points', 0) : 0,
                $isTeacher,
                $submission
            ));
        }

        Response::html(view('homework::chat', [
            'submission' => $submission,
            'messages' => S::messages($sid, $submission),
            'isStudent' => $isStudent,
            'isTeacher' => $isTeacher,
            'isMp' => MpWebView::isMp(),
            'uid' => $uid,
            'sid' => $sid,
            'tenantSlug' => TenantResolver::slug(),
            'csrfToken' => Csrf::token(),
            'selfUrl' => TenantResolver::url('homework/chat/' . $sid),
            'backUrl' => $backUrl,
            'pointsPresets' => [5, 10, 15, 20],
            'pointsAwarded' => S::pointsAwarded($sid, (int)($submission['student_id'] ?? 0)),
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'activePage' => 'homework',
            'recordTicketUrl' => TenantResolver::url('mp/homework/record-ticket'),
        ]));
    }

    /** images/videos 输入：JSON 字符串数组、逗号分隔或每行一个 URL */
    private static function parseMedia(mixed $raw): array
    {
        if (is_array($raw)) {
            $values = $raw;
        } elseif (is_string($raw)) {
            $raw = trim($raw);
            if ($raw === '') {
                return [];
            }
            if ($raw[0] === '[') {
                $decoded = json_decode($raw, true);
                $values = is_array($decoded) ? $decoded : [$raw];
            } else {
                $values = preg_split('/[\r\n,]+/u', $raw) ?: [];
            }
        } else {
            return [];
        }
        $out = [];
        foreach ($values as $v) {
            if (!is_scalar($v)) {
                continue;
            }
            $v = trim((string)$v);
            if ($v !== '') {
                $out[] = $v;
            }
        }
        return $out;
    }

    /** 学生修改当天作业：本人 + 当天 + 未点评，课程须为已购课程 */
    public function edit(Request $req, string $id): void
    {
        Auth::requireUser($req);
        $sid = (int)$id;
        $uid = (int)Session::get('user_id', 0);
        $listUrl = $this->menuUrl('index.php?action=homework_list');

        $submission = S::submission($sid);
        if (!$submission || (int)($submission['student_id'] ?? 0) !== $uid) {
            CourseS::flashSet('error', '作业不存在');
            Response::redirect($listUrl);
        }
        if (strpos((string)($submission['submitted_at'] ?? ''), date('Y-m-d')) !== 0) {
            CourseS::flashSet('error', '只能修改当天提交的作业');
            Response::redirect($listUrl);
        }
        if ((int)($submission['status'] ?? 0) === 1) {
            CourseS::flashSet('error', '已点评的作业不能修改');
            Response::redirect($listUrl);
        }

        $courses = S::myCourses($uid);
        $errors = [];
        if ($req->isPost()) {
            $courseId = (int)$req->input('course_id', 0);
            $content = trim((string)$req->input('content', ''));
            $images = self::parseMedia($req->input('images', []));
            $videos = self::parseMedia($req->input('videos', []));

            if ($courseId <= 0) {
                $errors[] = '请选择课程';
            } elseif (!isset($courses[$courseId])) {
                $errors[] = '您未购买该课程，无法修改作业';
            }

            $oldImages = json_decode((string)($submission['images'] ?? ''), true);
            $oldVideos = json_decode((string)($submission['videos'] ?? ''), true);
            $hasOld = (is_array($oldImages) && $oldImages !== []) || (is_array($oldVideos) && $oldVideos !== []);
            if ($errors === [] && $content === '' && $images === [] && $videos === [] && !$hasOld) {
                $errors[] = '请填写作业内容或上传图片/视频';
            }

            if ($errors === []) {
                S::updateSubmission($sid, $uid, $courseId, $content, $images, $videos);
                CourseS::flashSet('success', '作业修改成功');
                Response::redirect($listUrl);
            }
        }

        Response::html(view('homework::edit', [
            'submission' => $submission,
            'courses' => $courses,
            'errors' => $errors,
            'action' => TenantResolver::url('homework/edit/' . $sid),
            'csrfToken' => Csrf::token(),
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'activePage' => 'homework',
        ]));
    }
}
