<?php
declare(strict_types=1);

namespace Plugin\portal\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService as CourseS;
use Plugin\portal\MessageService as S;
use Plugin\portal\PortalPlugin;
use Plugin\portal\PortalService;

/**
 * 学生门户消息域（P10c，迁移自旧 pages/message_list.php / message_detail.php /
 * notice_student.php / notice_popup.php + renderFooter 的未读班级通知弹窗）。
 */
final class MessageController
{
    private function url(string $path, array $params = []): string
    {
        return TenantResolver::url('portal/' . $path, $params);
    }

    private function legacy(string $action, array $params = []): string
    {
        $href = 'index.php?action=' . rawurlencode($action);
        foreach ($params as $k => $v) {
            $href .= '&' . $k . '=' . rawurlencode((string)$v);
        }
        return PortalPlugin::menuUrl($href);
    }

    private function fail(string $message, string $path, array $params = []): never
    {
        CourseS::flashSet('error', $message);
        Response::redirect($this->url($path, $params));
    }

    private function ok(string $message, string $path, array $params = []): never
    {
        CourseS::flashSet('success', $message);
        Response::redirect($this->url($path, $params));
    }

    // ================= 消息列表 =================

    public function list(Request $req): never
    {
        $uid = (int)Session::get('user_id', 0);
        $type = (int)$req->query('type', 0);
        $page = max(1, (int)$req->query('page', 1));

        if ($req->isPost()) {
            if ($req->input('mark_all_read')) {
                S::markAllRead($uid, $type);
                $this->ok('已全部标记为已读', 'message/list', ['type' => $type]);
            }
            if ($req->input('delete_all')) {
                $count = S::deletableCount($uid, $type);
                if ($count <= 0) {
                    $this->fail('没有可删除的消息', 'message/list', ['type' => $type]);
                }
                S::deleteAll($uid, $type);
                $this->ok('已删除 ' . $count . ' 条消息', 'message/list', ['type' => $type]);
            }
            if ($req->input('delete_message') !== null) {
                $id = (int)$req->input('delete_message', 0);
                if ($id <= 0) {
                    $this->fail('参数错误', 'message/list', ['type' => $type, 'page' => $page]);
                }
                if (!S::deleteOne($uid, $id)) {
                    $this->fail('消息不存在或无权删除', 'message/list', ['type' => $type, 'page' => $page]);
                }
                $this->ok('消息已删除', 'message/list', ['type' => $type, 'page' => $page]);
            }
        }

        $result = S::list($uid, $type, $page, 10);
        $totalPages = max(1, (int)ceil($result['total'] / 10));
        $page = min($page, $totalPages);
        if ($page !== $result['page']) {
            $result = S::list($uid, $type, $page, 10);
        }
        $types = S::messageTypes();
        $deletableCount = S::deletableCount($uid, $type);
        $scopeLabel = $type > 0 ? ('「' . ($types[$type] ?? '') . '」分类下') : '全部';
        $deleteConfirm = ($type > 0
            ? '确定删除' . $scopeLabel . '的 ' . $deletableCount . ' 条消息吗？'
            : '确定删除全部 ' . $deletableCount . ' 条消息吗？')
            . '删除后无法恢复（「待确认」的购买提醒会保留）。';

        Response::html(view('portal::message_list', [
            'pageTitle' => '消息通知',
            'bodyClass' => 'page-list page-messages',
            'extraCssFile' => '/assets/portal/css/list-pages.css?v=20261211ab',
            'flash' => CourseS::flashGet(),
            'messages' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'totalPages' => $totalPages,
            'msgType' => $type,
            'msgTypes' => $types,
            'unreadCounts' => S::unreadCounts($uid),
            'totalUnread' => S::unreadCount($uid),
            'pendingPurchaseCount' => S::pendingCount($uid),
            'deletableCount' => $deletableCount,
            'deleteConfirm' => $deleteConfirm,
            'listUrl' => $this->url('message/list'),
            'detailUrl' => $this->url('message/detail'),
        ]));
    }

    // ================= 消息详情 =================

    public function detail(Request $req, string $id): never
    {
        $messageId = (int)$id;
        $uid = (int)Session::get('user_id', 0);
        if ($messageId <= 0) {
            $this->fail('参数错误', 'message/list');
        }
        $message = S::findForUser($messageId, $uid);
        if (!$message) {
            $this->fail('消息不存在或已被删除', 'message/list');
        }
        $extra = !empty($message['extra_data']) ? json_decode((string)$message['extra_data'], true) : null;
        if (!is_array($extra)) {
            $extra = null;
        }

        if ($req->isPost() && $extra) {
            if ($req->input('confirm_purchase')) {
                $this->confirmPurchase($req, $messageId, $uid, $extra);
            }
            if ($req->input('reject_purchase')) {
                $this->rejectPurchase($req, $messageId, $uid, $extra);
            }
        }

        if ((int)($message['is_read'] ?? 0) === 0) {
            S::markRead($messageId);
            $message['is_read'] = 1;
        }

        $request = S::classTimeRequest($extra ?? [], (string)$message['title'], (int)($message['sender_id'] ?? 0));
        $iconMap = [
            S::MSG_TYPE_CLASS => ['fa-solid fa-calendar', 'icon-class'],
            S::MSG_TYPE_HOMEWORK => ['fa-solid fa-clipboard-check', 'icon-homework'],
            S::MSG_TYPE_RECHARGE => ['fa-solid fa-coins', 'icon-recharge'],
            S::MSG_TYPE_CHECKIN => ['fa-solid fa-check-circle', 'icon-checkin'],
            S::MSG_TYPE_NEW_STUDENT => ['fa-solid fa-user-plus', 'icon-new'],
            S::MSG_TYPE_EXCHANGE => ['fa-solid fa-gift', 'icon-exchange'],
        ];
        [$iconClass, $iconBg] = $iconMap[(int)$message['msg_type']] ?? ['fa-solid fa-bell', 'icon-system'];

        Response::html(view('portal::message_detail', [
            'pageTitle' => '消息详情',
            'bodyClass' => '',
            'extraCssFile' => '/assets/portal/css/pages/message_detail.css?v=pages-2',
            'flash' => CourseS::flashGet(),
            'message' => $message,
            'extra' => $extra,
            'iconClass' => $iconClass,
            'iconBg' => $iconBg,
            'isAdmin' => S::isAdmin(),
            'isStaff' => S::isStaff(),
            'isStudent' => Auth::isUserLoggedIn() && (int)Session::get('role', 0) === 1,
            'classRequest' => $request,
            'classPending' => $request && !empty($request['pending_class_time_at']),
            'listUrl' => $this->legacy('message_list'),
            'timeLabel' => static fn($v): string => S::timeLabel($v),
            'formatDate' => static fn(?string $d, string $f = 'Y-m-d H:i'): string => PortalService::formatDate($d, $f),
            'legacyUrl' => static fn(string $action, array $p = []): string => PortalPlugin::menuUrl(
                'index.php?action=' . rawurlencode($action)
                    . (($q = http_build_query($p)) !== '' ? '&' . $q : '')
            ),
        ]));
    }

    private function confirmPurchase(Request $req, int $messageId, int $uid, array $extra): never
    {
        if (!S::isAdmin()) {
            $this->fail('仅校区管理可确认加课时', 'message/detail/' . $messageId);
        }
        $studentId = (int)($extra['student_id'] ?? 0);
        $courseId = (int)($extra['course_id'] ?? 0);
        $hours = (int)($extra['hours'] ?? $extra['lessons'] ?? 0);
        $isRenewal = ($extra['type'] ?? '') === 'renewal';
        $price = (float)($extra['price'] ?? 0);
        $amount = isset($extra['amount'])
            ? (float)$extra['amount']
            : ($isRenewal ? $price : round($hours * $price, 2));
        $teacherId = (int)($extra['teacher_id'] ?? 0);

        if ($studentId <= 0 || $courseId <= 0 || $hours <= 0) {
            $this->fail('购买申请数据不完整', 'message/detail/' . $messageId);
        }
        $teacherId = $teacherId > 0 ? $teacherId : S::courseTeacher($courseId);
        $claimed = S::claimPurchaseMessages($extra, $messageId);
        if (!$claimed) {
            $this->fail('该购买申请已确认过，请勿重复操作', 'message/detail/' . $messageId);
        }
        S::claimClear($claimed);

        $result = S::grantCourseHours([
            'student_id' => $studentId,
            'course_id' => $courseId,
            'hours' => $hours,
            'amount' => $amount,
            'teacher_id' => $teacherId,
            'operator_id' => $uid,
            'remark' => $isRenewal ? ('续费包购买：' . ($extra['renewal_name'] ?? '')) : '校区管理确认购买（线下）',
            'course_name' => (string)($extra['course_name'] ?? ''),
            'notify_student' => !$isRenewal,
            'notify_teacher' => true,
        ]);
        if (empty($result['ok'])) {
            $this->fail((string)($result['message'] ?? '确认失败'), 'message/detail/' . $messageId);
        }
        if ($isRenewal) {
            S::renewalNotice($extra, $uid);
        }
        $this->ok('已确认购买，课时已到账（线下）', 'message/detail/' . $messageId);
    }

    private function rejectPurchase(Request $req, int $messageId, int $uid, array $extra): never
    {
        if (!S::isAdmin()) {
            $this->fail('仅校区管理可拒绝加课时申请', 'message/detail/' . $messageId);
        }
        $studentId = (int)($extra['student_id'] ?? 0);
        $courseId = (int)($extra['course_id'] ?? 0);
        $hours = (int)($extra['hours'] ?? $extra['lessons'] ?? 0);
        if ($studentId <= 0 || $courseId <= 0 || $hours <= 0) {
            $this->fail('购买申请数据不完整', 'message/detail/' . $messageId);
        }
        $claimed = S::claimPurchaseMessages($extra, $messageId);
        if (!$claimed) {
            $this->fail('该购买申请已处理过，请勿重复操作', 'message/detail/' . $messageId);
        }
        S::claimClear($claimed);
        S::rejectNotice($extra, $uid, trim((string)$req->input('reject_reason', '')));
        $this->ok('已拒绝该购买申请，并通知学生', 'message/detail/' . $messageId);
    }

    // ================= 班级通知（学生） =================

    public function noticeStudent(Request $req): never
    {
        $uid = (int)Session::get('user_id', 0);
        Response::html(view('portal::notice_student', [
            'pageTitle' => '班级通知',
            'bodyClass' => '',
            'extraCssFile' => '/assets/portal/css/pages/notice_student.css?v=pages-2',
            'notices' => S::notices($uid),
            'hasRecharge' => S::hasRecharge($uid),
            'popupUrl' => $this->url('notice/popup'),
            'formatDate' => static fn(?string $d, string $f = 'm-d H:i'): string => PortalService::formatDate($d, $f),
        ]));
    }

    /** GET 读取未读置顶通知 / POST 写已读回执（旧 pages/notice_popup.php） */
    public function noticePopup(Request $req): never
    {
        $uid = (int)Session::get('user_id', 0);
        if ($req->isPost()) {
            S::markNoticeRead($uid, (int)$req->input('notice_id', 0));
            Response::json(['success' => true]);
        }
        $notices = S::unreadNotices($uid);
        Response::json(['has_unread' => !empty($notices), 'notices' => $notices]);
    }
}
