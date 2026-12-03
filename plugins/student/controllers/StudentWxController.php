<?php
declare(strict_types=1);

namespace Plugin\student\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\student\StudentHourService;

/**
 * 微信绑定审核 / 微信访客管理（旧 student_wx_bind / student_wx_guests）。
 * 业务全部走只读引用的旧 \MiniProgramService（MpPlugin 已加载），页面只做编排。
 */
final class StudentWxController
{
    private function url(string $path, array $params = []): string
    {
        return TenantResolver::url('student' . $path, $params);
    }

    private function formalStudents(int $tid): array
    {
        return Db::select(
            "SELECT id, username, real_name, phone FROM users
             WHERE role = 1 AND status = 1 AND deleted_at IS NULL AND tenant_id = ?
               AND (username IS NULL OR LEFT(username, 3) <> 'wx_')
             ORDER BY id DESC LIMIT 200",
            [$tid]
        );
    }

    // ---------- 微信绑定审核（旧 student_wx_bind.php） ----------

    public function wxBind(Request $req): never
    {
        $tid = TenantResolver::id();
        $adminId = (int)(Auth::user()['id'] ?? 0);
        try {
            \MiniProgramService::ensureWxBindTable();
            \MiniProgramService::ensureMpOpenidColumn();
        } catch (\Throwable $e) {
            // DDL 兜底失败不阻塞列表（与旧版一致）
        }

        $error = '';
        if ($req->method === 'POST') {
            $op = (string)$req->input('op', '');
            $requestId = (int)$req->input('request_id', 0);
            if ($op === 'approve') {
                $targetId = (int)$req->input('target_student_id', 0) ?: null;
                $result = \MiniProgramService::approveBindRequest($requestId, $adminId, $targetId);
            } elseif ($op === 'reject') {
                $result = \MiniProgramService::rejectBindRequest($requestId, $adminId, trim((string)$req->input('admin_note', '')));
            } else {
                $result = ['ok' => false, 'message' => '未知操作'];
            }
            if (!empty($result['ok'])) {
                StudentHourService::flashSet('success', (string)($result['message'] ?? '操作成功'));
                Response::redirect($this->url('/wx-bind'));
            }
            $error = (string)($result['message'] ?? '操作失败');
        }

        $pending = \MiniProgramService::listPendingBindRequests($tid, 80);
        $wxGuestCount = 0;
        try {
            $wxGuestCount = count(\MiniProgramService::listWxGuests($tid, '', 200));
        } catch (\Throwable $e) {
            $wxGuestCount = 0;
        }

        Response::html(view('student::wx_bind', [
            'pending'      => $pending,
            'students'     => $this->formalStudents($tid),
            'wxGuestCount' => $wxGuestCount,
            'error'        => $error,
            'flash'        => StudentHourService::flashGet(),
            'csrfField'    => \App\Core\Csrf::field(),
        ]));
    }

    // ---------- 微信访客管理（旧 student_wx_guests.php） ----------

    public function wxGuests(Request $req): never
    {
        $tid = TenantResolver::id();
        $adminId = (int)(Auth::user()['id'] ?? 0);
        try {
            \MiniProgramService::ensureMpOpenidColumn();
        } catch (\Throwable $e) {
        }

        $keyword = trim((string)$req->query('q', ''));
        $bindGuestId = (int)$req->query('bind', 0);
        $error = '';
        if ($req->method === 'POST') {
            $op = (string)$req->input('op', '');
            $guestId = (int)$req->input('guest_id', 0);
            if ($op === 'delete') {
                $result = \MiniProgramService::deleteWxGuest($guestId, $tid);
            } elseif ($op === 'bind') {
                $result = \MiniProgramService::bindGuestToStudent($guestId, (int)$req->input('target_student_id', 0), $adminId);
            } elseif ($op === 'promote_recharge') {
                $ok = \MiniProgramService::promoteWxGuestToFormalIfNeeded($guestId);
                if ($ok) {
                    // 转正成功后跳充值页（P11c 已迁至 /course/recharge，不再回落旧站）
                    StudentHourService::flashSet('success', '已转正式学员，请继续充值');
                    Response::redirect(TenantResolver::url('course/recharge', ['student_id' => $guestId]));
                }
                $result = ['ok' => false, 'message' => '转正失败'];
            } else {
                $result = ['ok' => false, 'message' => '无效操作'];
            }
            if (!empty($result['ok'])) {
                StudentHourService::flashSet('success', (string)($result['message'] ?? '操作成功'));
                Response::redirect($this->url('/wx-guests', $keyword !== '' ? ['q' => $keyword] : []));
            }
            $error = (string)($result['message'] ?? '操作失败');
        }

        $guests = \MiniProgramService::listWxGuests($tid, $keyword, 100);

        Response::html(view('student::wx_guests', [
            'guests'    => $guests,
            'students'  => $this->formalStudents($tid),
            'keyword'   => $keyword,
            'bindGuestId' => $bindGuestId,
            'error'     => $error,
            'flash'     => StudentHourService::flashGet(),
            'csrfField' => \App\Core\Csrf::field(),
        ]));
    }
}
