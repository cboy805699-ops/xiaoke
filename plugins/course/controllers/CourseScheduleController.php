<?php
declare(strict_types=1);

namespace Plugin\course\controllers;

use App\Auth\Session;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseRecordService as R;
use Plugin\course\CourseStudentService as S;

/**
 * 上课时间管理（P11c，迁移自旧 pages/class_time_list.php）：
 * 时段增删/启停、学生调课确认开关、调课待审批、时段人数弹窗。
 * 写操作与查询口径逐条对齐旧版（删除沿用 class_time LIKE 模糊判断，决策 C3）。
 */
final class CourseScheduleController
{
    private const DAYS = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];

    private function url(): string
    {
        return TenantResolver::url('course/class-times');
    }

    private function home(): string
    {
        return TenantResolver::url('portal/home');
    }

    public function index(Request $req): never
    {
        R::ensureMaxStudentsColumn();
        R::ensureLabelColumn();
        R::ensurePendingColumns();

        $uid = (int)Session::get('user_id', 0);
        $error = '';
        $campusDefaultMax = R::campusDefaultMax();

        if ($req->isPost()) {
            $action = (string)$req->input('action', '');

            if ($action === 'add') {
                $dayOfWeek = (int)$req->input('day_of_week', 0);
                $startTime = trim((string)$req->input('start_time', ''));
                $endTime = trim((string)$req->input('end_time', ''));
                // 时段名称（可选）：区分同一时间的多个班（如 美术/音乐/书法）
                $label = mb_substr(trim((string)$req->input('label', '')), 0, 50);
                // 新建时段沿用校区默认容纳人数（校区管理可改）
                $maxStudents = R::campusDefaultMax();

                if ($dayOfWeek < 1 || $dayOfWeek > 7) {
                    $error = '请选择星期几';
                } elseif ($startTime === '' || $endTime === '') {
                    $error = '请输入开始和结束时间';
                } elseif ($startTime >= $endTime) {
                    $error = '结束时间必须晚于开始时间';
                } else {
                    Db::insert('class_times', [
                        'day_of_week' => $dayOfWeek,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                        'max_students' => $maxStudents,
                        'label' => $label,
                        'status' => 1,
                        'tenant_id' => R::tid(),
                    ]);
                    S::flashSet('success', '上课时间添加成功');
                    Response::redirect($this->url());
                }
            } elseif ($action === 'delete') {
                $id = (int)$req->input('id', 0);
                if ($id > 0) {
                    $inUse = (int)Db::scalar(
                        'SELECT COUNT(*) FROM student_courses WHERE class_time LIKE ?' . R::tenantAnd(),
                        ['%' . $id . '%']
                    );
                    if ($inUse > 0) {
                        $error = '该时间段已被学生使用，无法删除';
                    } else {
                        Db::execute('DELETE FROM class_times WHERE id = ?' . R::tenantAnd(''), [$id]);
                        S::flashSet('success', '上课时间已删除');
                        Response::redirect($this->url());
                    }
                }
            } elseif ($action === 'toggle') {
                $id = (int)$req->input('id', 0);
                $status = (int)$req->input('status', 0);
                if ($id > 0) {
                    Db::execute(
                        'UPDATE class_times SET status = ? WHERE id = ?' . R::tenantAnd(''),
                        [$status, $id]
                    );
                    S::flashSet('success', '状态已更新');
                    Response::redirect($this->url());
                }
            } elseif ($action === 'set_change_rule') {
                // 开关型：勾选=需要确认，未勾选=不需要确认（checkbox 未勾选时不提交）
                $needApproval = $req->input('need_approval') ? '1' : '0';
                R::setSetting('class_time_change_need_approval', $needApproval);
                // 开关切换即保存：前端异步提交，返回 JSON 不跳转
                if ($req->input('ajax')) {
                    Response::json(['ok' => true, 'need_approval' => $needApproval]);
                }
                S::flashSet('success', $needApproval === '0'
                    ? '已关闭「需要确认」：学生修改上课时间后立即生效，你和授课老师都会收到通知'
                    : '已开启「需要确认」：学生提交调课申请，你通过后才生效');
                Response::redirect($this->url());
            } elseif ($action === 'approve' || $action === 'reject') {
                $scId = (int)$req->input('student_course_id', 0);
                $row = $scId > 0 ? Db::first(
                    'SELECT sc.id, sc.student_id, sc.course_id, sc.teacher_id, sc.class_time, sc.pending_class_time,
                            u.real_name AS student_name, c.name AS course_name, c.teacher_id AS course_teacher_id
                     FROM student_courses sc
                     LEFT JOIN users u ON u.id = sc.student_id
                     LEFT JOIN courses c ON c.id = sc.course_id
                     WHERE sc.id = ?' . R::tenantAnd('sc'),
                    [$scId]
                ) : null;

                if (!$row) {
                    $error = '调课申请不存在或已处理';
                } else {
                    $newIds = S::timeIds($row['pending_class_time']);
                    $courseName = trim((string)$row['course_name']) ?: '课程';
                    $adminId = $uid;

                    if ($action === 'approve') {
                        $ok = true;
                        if ($newIds !== []) {
                            $placeholders = implode(',', array_fill(0, count($newIds), '?'));
                            $enabledRows = Db::select(
                                "SELECT id FROM class_times WHERE status = 1 AND id IN ({$placeholders})" . R::tenantAnd(),
                                $newIds
                            );
                            if (count($enabledRows) !== count($newIds)) {
                                $error = '申请中包含已关闭的时段，请让学生重新选择';
                                $ok = false;
                            }
                        }
                        if ($ok) {
                            $teacherId = (int)$row['teacher_id'] ?: (int)$row['course_teacher_id'];
                            $capErr = S::validateSlotCapacity((int)$row['course_id'], $teacherId, $newIds, (int)$row['student_id']);
                            if ($capErr !== null) {
                                $error = $capErr;
                                $ok = false;
                            }
                        }
                        if ($ok) {
                            Db::execute(
                                'UPDATE student_courses SET class_time = ?, pending_class_time = NULL, pending_class_time_at = NULL WHERE id = ?',
                                [$newIds !== [] ? json_encode($newIds, JSON_UNESCAPED_UNICODE) : null, $scId]
                            );
                            S::pushNotice((int)$row['student_id'], $adminId, '调课申请已通过',
                                '课程【' . $courseName . '】的上课时间已调整为：' . S::timeLabel($newIds));
                            S::flashSet('success', '已通过，学生上课时间已更新');
                            Response::redirect($this->url());
                        }
                    } else {
                        Db::execute(
                            'UPDATE student_courses SET pending_class_time = NULL, pending_class_time_at = NULL WHERE id = ?',
                            [$scId]
                        );
                        S::pushNotice((int)$row['student_id'], $adminId, '调课申请未通过',
                            '课程【' . $courseName . '】的调课申请未通过，上课时间保持不变。如需调整请重新提交。');
                        S::flashSet('success', '已拒绝该调课申请');
                        Response::redirect($this->url());
                    }
                }
            }
        }

        $classTimes = Db::select('SELECT * FROM class_times WHERE 1=1' . R::tenantAnd() . ' ORDER BY day_of_week, start_time');
        $groupedTimes = [];
        foreach ($classTimes as $ct) {
            $groupedTimes[(int)$ct['day_of_week']][] = $ct;
        }

        $pendingRequests = Db::select(
            'SELECT sc.id, sc.class_time, sc.pending_class_time, sc.pending_class_time_at,
                    u.real_name AS student_name, c.name AS course_name
             FROM student_courses sc
             LEFT JOIN users u ON u.id = sc.student_id
             LEFT JOIN courses c ON c.id = sc.course_id
             WHERE sc.pending_class_time IS NOT NULL' . R::tenantAnd('sc') . '
             ORDER BY sc.pending_class_time_at ASC, sc.id ASC'
        );

        $slotStudentsMap = R::slotStudentsMap();
        $slotStudentsJson = [];
        foreach ($slotStudentsMap as $slotId => $list) {
            foreach ($list as &$item) {
                $item['detail_url'] = TenantResolver::url('student/detail/' . (int)$item['student_id']);
            }
            unset($item);
            $slotStudentsJson[(string)$slotId] = $list;
        }

        Response::html(view('course::class_times', [
            'error' => $error,
            'flash' => S::flashGet(),
            'days' => self::DAYS,
            'campusDefaultMax' => $campusDefaultMax,
            'needApproval' => S::needApproval(),
            'groupedTimes' => $groupedTimes,
            'pendingRequests' => $pendingRequests,
            'slotStudentsJson' => $slotStudentsJson,
            'actionUrl' => $this->url(),
        ]));
    }
}
