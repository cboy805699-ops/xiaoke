<?php
declare(strict_types=1);

namespace Plugin\student\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;
use Plugin\portal\MessageService;
use Plugin\student\StudentHourService;

/**
 * 学员课时/财务域：选课开课 / 赠课 / 退费 / 到期提醒。
 * （旧 student_select_course / student_gift_hours / student_refund / student_send_reminder）
 */
final class StudentHoursController
{
    private function url(string $path, array $params = []): string
    {
        return TenantResolver::url('student' . $path, $params);
    }

    private function student(int $id): ?array
    {
        return Db::first(
            'SELECT * FROM users WHERE id = ? AND role = 1 AND tenant_id = ?',
            [$id, TenantResolver::id()]
        );
    }

    // ---------- 线下选课开课（旧 student_select_course.php） ----------

    public function selectCourse(Request $req): never
    {
        $tid = TenantResolver::id();
        $studentId = (int)$req->query('student_id', (int)$req->input('student_id', 0));
        $student = $this->student($studentId);
        if ($student === null) {
            StudentHourService::flashSet('error', '学生不存在');
            Response::redirect(TenantResolver::url('student'));
        }

        $error = '';
        if ($req->method === 'POST') {
            $courseId = (int)$req->input('course_id', 0);
            $hours = (float)$req->input('hours', 0);
            $amount = round((float)$req->input('amount', 0), 2);
            $materialFee = (float)$req->input('material_fee', 0);
            $teacherId = (int)$req->input('teacher_id', 0);
            if ($amount < 0) {
                $amount = 0;
            }

            if ($courseId <= 0) {
                $error = '请选择课程';
            } elseif ($hours <= 0) {
                $error = '请输入课时数';
            } elseif ($teacherId <= 0) {
                $error = '请选择授课老师';
            } else {
                $course = Db::first(
                    'SELECT * FROM courses WHERE id = ? AND status = 1 AND tenant_id = ?',
                    [$courseId, $tid]
                );
                if (!$course) {
                    $error = '课程不存在';
                } else {
                    $calculatedAmount = round(max(0, (float)$course['price'] * $hours + $materialFee), 2);
                    // 应付只作参考；入账、通知和成功提示都用校区填写的实付金额（旧版同款备注协议）
                    $remark = '购买课程：' . $course['name'];
                    if ($materialFee > 0) {
                        $remark .= '（含教材费¥' . number_format($materialFee, 2) . '）';
                    }
                    if (abs($amount - $calculatedAmount) > 0.009) {
                        $remark .= '（应付¥' . number_format($calculatedAmount, 2) . '，实付¥' . number_format($amount, 2) . '）';
                    }

                    $operatorId = (int)(Auth::user()['id'] ?? 0);
                    $result = MessageService::grantCourseHours([
                        'student_id'      => $studentId,
                        'course_id'       => $courseId,
                        'hours'           => $hours,
                        'amount'          => $amount,
                        'teacher_id'      => $teacherId,
                        'operator_id'     => $operatorId,
                        'remark'          => $remark,
                        'course_name'     => (string)$course['name'],
                        'notify_student'  => true,
                        'notify_teacher'  => true,
                    ]);
                    if (empty($result['ok'])) {
                        $error = (string)($result['message'] ?? '开课失败');
                    } else {
                        // 旧 grantCourseHours 的 promote_wx_guest=true：微信访客转正式（本批显式补上）
                        try {
                            \MiniProgramService::promoteWxGuestToFormalIfNeeded($studentId);
                        } catch (\Throwable $e) {
                            // 转正失败不影响开课结果（与旧版容错一致）
                        }
                        StudentHourService::flashSet('success', '学生 ' . $student['real_name'] . ' 线下开课成功！课程：'
                            . $course['name'] . '，' . $hours . '节课，实际金额 ¥' . number_format($amount, 2));
                        Response::redirect($this->url('/detail/' . $studentId));
                    }
                }
            }
        }

        $courses = Db::select(
            'SELECT c.*, u.real_name AS teacher_name FROM courses c
             LEFT JOIN users u ON c.teacher_id = u.id
             WHERE c.status = 1 AND c.tenant_id = ? ORDER BY c.name',
            [$tid]
        );
        $teachers = Db::select(
            'SELECT id, real_name FROM users WHERE role = 2 AND status = 1 AND tenant_id = ? ORDER BY real_name',
            [$tid]
        );

        Response::html(view('student::select_course', [
            'student' => $student,
            'stats'   => CourseStudentService::hourBreakdown($studentId),
            'courses' => $courses,
            'teachers' => $teachers,
            'error'   => $error,
            'csrfField' => \App\Core\Csrf::field(),
            'backUrl' => $this->url('/detail/' . $studentId),
        ]));
    }

    // ---------- 赠课（旧 student_gift_hours.php） ----------

    public function giftHours(Request $req): never
    {
        $tid = TenantResolver::id();
        $studentId = (int)$req->query('id', (int)$req->input('id', 0));
        $student = $this->student($studentId);
        if ($student === null) {
            StudentHourService::flashSet('error', '学生不存在');
            Response::redirect(TenantResolver::url('student'));
        }
        $operatorId = (int)(Auth::user()['id'] ?? 0);
        $error = '';

        if ($req->method === 'POST') {
            $formAction = (string)$req->input('form_action', '');
            if ($formAction === 'cancel') {
                $result = StudentHourService::cancelGift($studentId, (int)$req->input('gift_id', 0));
                StudentHourService::flashSet($result['ok'] ? 'success' : 'error', $result['message']);
                Response::redirect($this->url('/gift-hours', ['id' => $studentId]));
            } elseif ($formAction === 'gift') {
                $courseId = (int)$req->input('course_id', 0);
                $hours = (float)$req->input('hours', 0);
                $remark = trim((string)$req->input('remark', ''));
                $confirmed = (string)$req->input('confirm_gift', '') === '1';

                $course = Db::first(
                    'SELECT c.id, c.name, c.teacher_id, u.real_name AS teacher_name
                     FROM student_courses sc
                     JOIN courses c ON c.id = sc.course_id
                     LEFT JOIN users u ON c.teacher_id = u.id
                     WHERE sc.student_id = ? AND sc.course_id = ? AND sc.tenant_id = ? LIMIT 1',
                    [$studentId, $courseId, $tid]
                );
                if (!$course) {
                    $course = Db::first(
                        'SELECT c.id, c.name, c.teacher_id, u.real_name AS teacher_name
                         FROM courses c LEFT JOIN users u ON c.teacher_id = u.id
                         WHERE c.id = ? AND c.status = 1 AND c.tenant_id = ? LIMIT 1',
                        [$courseId, $tid]
                    );
                }

                if ($courseId <= 0 || !$course) {
                    $error = '请选择要赠送的课程';
                } elseif ($hours <= 0) {
                    $error = '请输入有效的课时数';
                } elseif ($hours > 999) {
                    $error = '单次赠送课时不能超过999节';
                } elseif (!$confirmed) {
                    $error = '请先确认赠送课时数后再提交';
                } else {
                    $fullRemark = '赠送课时';
                    if ($remark !== '') {
                        $fullRemark .= '：' . $remark;
                    }
                    $teacherId = (int)($course['teacher_id'] ?? 0);
                    $courseName = (string)($course['name'] ?? '课程');
                    $result = MessageService::grantCourseHours([
                        'student_id'      => $studentId,
                        'course_id'       => $courseId,
                        'hours'           => $hours,
                        'amount'          => 0,
                        'teacher_id'      => $teacherId,
                        'operator_id'     => $operatorId,
                        'remark'          => $fullRemark,
                        'course_name'     => $courseName,
                        'notify_student'  => false,
                        'notify_teacher'  => false,
                    ]);
                    if (empty($result['ok'])) {
                        $error = (string)($result['message'] ?? '赠课失败');
                    } else {
                        // 旧版赠课页自行写入两条消息（文案与旧版逐字一致）
                        Db::insert('messages', [
                            'receiver_id' => $studentId,
                            'sender_id'   => $operatorId,
                            'title'       => '赠送课时',
                            'content'     => '管理员为您赠送了课程【' . $courseName . '】' . CourseStudentService::hours($hours) . ' 节课时。'
                                . ($remark !== '' ? '备注：' . $remark : ''),
                            'msg_type'    => StudentHourService::MSG_TYPE_RECHARGE,
                            'is_read'     => 0,
                            'tenant_id'   => $tid,
                            'created_at'  => date('Y-m-d H:i:s'),
                        ]);
                        if ($teacherId > 0 && $teacherId !== $operatorId) {
                            Db::insert('messages', [
                                'receiver_id' => $teacherId,
                                'sender_id'   => $operatorId,
                                'title'       => '学生获赠课时',
                                'content'     => '学生【' . $student['real_name'] . '】获赠课程【' . $courseName . '】'
                                    . CourseStudentService::hours($hours) . ' 节，请查看。',
                                'msg_type'    => StudentHourService::MSG_TYPE_NEW_STUDENT,
                                'is_read'     => 0,
                                'tenant_id'   => $tid,
                                'created_at'  => date('Y-m-d H:i:s'),
                            ]);
                        }
                        try {
                            \MiniProgramService::promoteWxGuestToFormalIfNeeded($studentId);
                        } catch (\Throwable $e) {
                        }
                        StudentHourService::flashSet('success', '已为学生 ' . $student['real_name'] . ' 赠送【' . $courseName . '】'
                            . CourseStudentService::hours($hours) . ' 节课时'
                            . ($teacherId > 0 && !empty($course['teacher_name']) ? '，已关联老师 ' . $course['teacher_name'] : ''));
                        Response::redirect($this->url('/gift-hours', ['id' => $studentId]));
                    }
                }
            }
        }

        $courses = Db::select(
            'SELECT c.id, c.name, c.teacher_id, u.real_name AS teacher_name FROM courses c
             LEFT JOIN users u ON c.teacher_id = u.id
             WHERE c.status = 1 AND c.tenant_id = ? ORDER BY c.name',
            [$tid]
        );
        $giftRecords = Db::select(
            "SELECT * FROM course_records
             WHERE student_id = ? AND record_type = ? AND remark LIKE '赠送课时%' AND tenant_id = ?
             ORDER BY created_at DESC, id DESC LIMIT 30",
            [$studentId, StudentHourService::RECORD_TYPE_RECHARGE, $tid]
        );
        $giftIds = array_map(static fn ($r) => (int)$r['id'], $giftRecords);
        $cancelledGifts = StudentHourService::cancelledGiftMap($studentId, $giftIds);

        Response::html(view('student::gift_hours', [
            'student'        => $student,
            'stats'          => CourseStudentService::hourBreakdown($studentId),
            'courses'        => $courses,
            'giftRecords'    => $giftRecords,
            'cancelledGifts' => $cancelledGifts,
            'error'          => $error,
            'flash'          => StudentHourService::flashGet(),
            'csrfField'      => \App\Core\Csrf::field(),
            'backUrl'        => $this->url('/detail/' . $studentId),
        ]));
    }

    // ---------- 退费结算（旧 student_refund.php） ----------

    public function refund(Request $req): never
    {
        $studentId = (int)$req->query('id', (int)$req->input('id', 0));
        if ($studentId <= 0) {
            Response::redirect(TenantResolver::url('student'));
        }
        $student = $this->student($studentId);
        if ($student === null) {
            Response::redirect(TenantResolver::url('student'));
        }

        $error = '';
        if ($req->method === 'POST') {
            if ($req->input('refund_course') > 0) {
                $result = StudentHourService::refundCourse(
                    $studentId,
                    (int)$req->input('refund_course'),
                    (float)$req->input('refund_amount', 0),
                    trim((string)$req->input('remark', ''))
                );
            } elseif ($req->input('refund_all')) {
                $result = StudentHourService::refundAll(
                    $studentId,
                    (float)$req->input('refund_amount_all', 0),
                    trim((string)$req->input('remark_all', ''))
                );
            } else {
                $result = ['ok' => false, 'message' => '参数错误'];
            }
            StudentHourService::flashSet($result['ok'] ? 'success' : 'error', $result['message']);
            Response::redirect($this->url('/refund', ['id' => $studentId]));
        }

        $preview = StudentHourService::refundPreview($studentId);
        $student = $this->student($studentId) ?? $student;

        Response::html(view('student::refund', [
            'student'   => $student,
            'details'   => $preview['details'],
            'totalRefund' => $preview['totalRefund'],
            'totalRemaining' => $preview['totalRemaining'],
            'error'     => $error,
            'flash'     => StudentHourService::flashGet(),
            'csrfField' => \App\Core\Csrf::field(),
            'backUrl'   => $this->url('/detail/' . $studentId),
        ]));
    }

    // ---------- 到期/课时提醒（旧 student_send_reminder.php） ----------

    public function sendReminder(Request $req): never
    {
        $tid = TenantResolver::id();
        $studentId = (int)$req->query('id', (int)$req->input('id', 0));
        $student = $this->student($studentId);
        if ($student === null) {
            Response::redirect(TenantResolver::url('student'));
        }

        $error = '';
        $success = '';
        if ($req->method === 'POST') {
            $title = trim((string)$req->input('title', ''));
            $content = trim((string)$req->input('content', ''));
            if ($title === '' || $content === '') {
                $error = '标题和内容不能为空';
            } else {
                StudentHourService::sendReminder($studentId, $title, $content);
                $success = '提醒已发送';
            }
        }

        // 3 个月内到期课程（模板提示用，与旧版一致）
        $expiring = Db::select(
            "SELECT c.name, sc.valid_until FROM student_courses sc
             JOIN courses c ON c.id = sc.course_id
             WHERE sc.student_id = ? AND sc.tenant_id = ? AND sc.valid_until IS NOT NULL AND sc.valid_until != ''
               AND sc.valid_until <= DATE_ADD(NOW(), INTERVAL 3 MONTH)
             ORDER BY sc.valid_until",
            [$studentId, $tid]
        );
        $remaining = StudentHourService::hourStats($studentId)['remaining'];

        Response::html(view('student::send_reminder', [
            'student'  => $student,
            'expiring' => $expiring,
            'remaining' => $remaining,
            'error'    => $error,
            'success'  => $success,
            'csrfField' => \App\Core\Csrf::field(),
            'backUrl'  => $this->url('/detail/' . $studentId),
        ]));
    }
}
