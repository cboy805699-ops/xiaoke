<?php
declare(strict_types=1);

namespace Plugin\student\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;
use Plugin\student\StudentHourService;

/**
 * 学员排课域：修改授课老师与上课时段 / 按课程设置 / 学程时效 / 分配老师。
 * （旧 student_edit_schedule / student_course_time / student_set_validity / assign_teachers）
 */
final class StudentScheduleController
{
    private const DAYS = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];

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

    private function availableTimes(int $tid): array
    {
        return Db::select(
            'SELECT id, day_of_week, start_time, end_time, max_students, label FROM class_times
             WHERE status = 1 AND tenant_id = ? ORDER BY day_of_week, start_time',
            [$tid]
        );
    }

    /** 旧 ensureClassTimesMaxStudentsColumn 等价（幂等 DDL，P10b 已落过，此处兜底） */
    private function ensureMaxStudentsColumn(int $tid): void
    {
        try {
            $db = (string)Db::scalar('SELECT DATABASE()');
            $exists = Db::scalar(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'class_times' AND COLUMN_NAME = 'max_students'",
                [$db]
            );
            if (!(int)$exists) {
                Db::execute("ALTER TABLE `class_times` ADD COLUMN `max_students` INT NOT NULL DEFAULT 50
                    COMMENT '同一课程+老师下该时段可容纳学生数，0为不限' AFTER `status`");
            }
        } catch (\Throwable $e) {
            // DDL 兜底失败不阻塞页面（与旧版容错一致）
        }
    }

    // ---------- 修改排课（旧 student_edit_schedule.php） ----------

    public function editSchedule(Request $req): never
    {
        $tid = TenantResolver::id();
        $studentId = (int)$req->query('student_id', 0);
        $student = $this->student($studentId);
        if ($student === null) {
            StudentHourService::flashSet('error', '学生不存在');
            Response::redirect(TenantResolver::url('student'));
        }
        $this->ensureMaxStudentsColumn($tid);

        // AJAX 端点（旧 ajax_get_schedule=1）：当前老师/已选时段/时段容量
        if ((int)$req->query('ajax_get_schedule', 0) === 1) {
            $courseId = (int)$req->query('course_id', 0);
            $schedule = Db::first(
                'SELECT teacher_id, class_time FROM student_courses
                 WHERE student_id = ? AND course_id = ? AND tenant_id = ?',
                [$studentId, $courseId, $tid]
            );
            $result = ['teacher_id' => 0, 'class_time' => [], 'slot_capacity' => []];
            if ($schedule) {
                $result['teacher_id'] = (int)$schedule['teacher_id'];
                $decoded = CourseStudentService::timeIds($schedule['class_time'] ?? null);
                $result['class_time'] = $decoded;
            }
            $capTeacherId = (int)$req->query('cap_teacher_id', 0);
            if ($capTeacherId <= 0 && $schedule) {
                $capTeacherId = (int)$schedule['teacher_id'];
            }
            if ($courseId > 0 && $capTeacherId > 0) {
                $result['slot_capacity'] = CourseStudentService::slotCapacityMap(
                    $courseId,
                    $capTeacherId,
                    $this->availableTimes($tid),
                    $studentId
                );
            }
            Response::json($result);
        }

        $error = '';
        $success = '';
        if ($req->method === 'POST') {
            $courseId = (int)$req->input('course_id', 0);
            $teacherId = (int)$req->input('teacher_id', 0);
            $timeIds = CourseStudentService::timeIds($req->input('class_time', []));

            if ($courseId <= 0) {
                $error = '请选择课程';
            } elseif ($teacherId <= 0) {
                $error = '请先选择授课老师';
            } elseif ($timeIds !== [] && ($capErr = CourseStudentService::validateSlotCapacity($courseId, $teacherId, $timeIds, $studentId)) !== null) {
                $error = $capErr;
            } else {
                // 必须已购买（course_records 有充值记录）才能绑定上课时间
                $purchased = Db::first(
                    'SELECT id FROM course_records
                     WHERE student_id = ? AND course_id = ? AND record_type = ? AND tenant_id = ? LIMIT 1',
                    [$studentId, $courseId, StudentHourService::RECORD_TYPE_RECHARGE, $tid]
                );
                if (!$purchased) {
                    $error = '该学生未购买此课程，不能绑定上课时间';
                } else {
                    $existing = Db::first(
                        'SELECT id FROM student_courses WHERE student_id = ? AND course_id = ? AND tenant_id = ?',
                        [$studentId, $courseId, $tid]
                    );
                    $classTimeJson = $timeIds !== [] ? json_encode($timeIds, JSON_UNESCAPED_UNICODE) : null;
                    if ($existing) {
                        Db::execute(
                            'UPDATE student_courses SET teacher_id = ?, class_time = ? WHERE id = ?',
                            [$teacherId, $classTimeJson, (int)$existing['id']]
                        );
                    } else {
                        Db::insert('student_courses', [
                            'student_id' => $studentId,
                            'course_id'  => $courseId,
                            'teacher_id' => $teacherId,
                            'class_time' => $classTimeJson,
                            'tenant_id'  => $tid,
                            // 多校区隔离（阶段2 写入侧）：报课关系随学生校区
                            'campus_id'  => (int)($student['campus_id'] ?? 0),
                        ]);
                    }
                    $success = '上课时间修改成功';
                }
            }
        }

        $studentCourses = Db::select(
            'SELECT sc.*, c.name AS course_name, u.real_name AS teacher_name
             FROM student_courses sc
             LEFT JOIN courses c ON sc.course_id = c.id
             LEFT JOIN users u ON sc.teacher_id = u.id
             WHERE sc.student_id = ? AND sc.tenant_id = ?',
            [$studentId, $tid]
        );
        $teachers = Db::select(
            'SELECT id, real_name FROM users WHERE role = 2 AND status = 1 AND tenant_id = ? ORDER BY real_name',
            [$tid]
        );

        Response::html(view('student::edit_schedule', [
            'student'   => $student,
            'courses'   => $studentCourses,
            'times'     => $this->availableTimes($tid),
            'days'      => self::DAYS,
            'teachers'  => $teachers,
            'error'     => $error,
            'success'   => $success,
            'csrfField' => \App\Core\Csrf::field(),
            'ajaxUrl'   => $this->url('/edit-schedule', ['student_id' => $studentId, 'ajax_get_schedule' => 1]),
            'backUrl'   => $this->url('/detail/' . $studentId),
        ]));
    }

    // ---------- 按课程设置上课时间（旧 student_course_time.php；仅 UPDATE 不 INSERT） ----------

    public function courseTime(Request $req): never
    {
        $tid = TenantResolver::id();
        $studentId = (int)$req->query('student_id', (int)$req->input('student_id', 0));
        $courseId = (int)$req->query('course_id', 0);
        $student = $this->student($studentId);
        if ($student === null) {
            StudentHourService::flashSet('error', '学生不存在或已被删除');
            Response::redirect(TenantResolver::url('student'));
        }
        $this->ensureMaxStudentsColumn($tid);

        if ($req->method === 'POST') {
            $postedCourseId = (int)$req->input('course_id', 0);
            $timeIds = CourseStudentService::timeIds($req->input('class_time', []));
            $teacherId = (int)$req->input('teacher_id', 0) ?: null;
            $redirectBack = static function () use ($studentId, $postedCourseId): never {
                Response::redirect(TenantResolver::url('student/course-time', array_filter([
                    'student_id' => $studentId,
                    'course_id'  => $postedCourseId ?: null,
                ], static fn ($v) => $v !== null)));
            };

            if ($postedCourseId <= 0) {
                StudentHourService::flashSet('error', '请选择课程');
                $redirectBack();
            }
            if (!$teacherId) {
                StudentHourService::flashSet('error', '请先选择授课老师');
                $redirectBack();
            }
            if ($timeIds !== [] && ($capErr = CourseStudentService::validateSlotCapacity($postedCourseId, (int)$teacherId, $timeIds, $studentId)) !== null) {
                StudentHourService::flashSet('error', $capErr);
                $redirectBack();
            }
            // 只更新已存在行（无已购记录的课程不出现在列表，与旧版一致）
            $existing = Db::first(
                'SELECT id FROM student_courses WHERE student_id = ? AND course_id = ? AND tenant_id = ?',
                [$studentId, $postedCourseId, $tid]
            );
            if ($existing) {
                $classTimeJson = $timeIds !== [] ? json_encode($timeIds, JSON_UNESCAPED_UNICODE) : null;
                Db::execute(
                    'UPDATE student_courses SET class_time = ?, teacher_id = ? WHERE id = ?',
                    [$classTimeJson, $teacherId, (int)$existing['id']]
                );
                StudentHourService::flashSet('success', '上课时间和授课老师已更新');
            }
            $redirectBack();
        }

        $courseRows = Db::select(
            'SELECT sc.course_id, sc.class_time, sc.teacher_id, c.name AS course_name
             FROM student_courses sc
             LEFT JOIN courses c ON sc.course_id = c.id
             WHERE sc.student_id = ? AND sc.tenant_id = ? AND c.status = 1',
            [$studentId, $tid]
        );
        $courses = [];
        foreach ($courseRows as $row) {
            $courses[(int)$row['course_id']] = [
                'name'       => (string)$row['course_name'],
                'times'      => CourseStudentService::timeIds($row['class_time'] ?? null),
                'teacher_id' => (int)$row['teacher_id'],
            ];
        }
        $selected = $courses[$courseId] ?? null;
        $slotCapacityMap = [];
        if ($courseId > 0 && $selected !== null && ($selected['teacher_id'] ?? 0) > 0) {
            $slotCapacityMap = CourseStudentService::slotCapacityMap(
                $courseId,
                (int)$selected['teacher_id'],
                $this->availableTimes($tid),
                $studentId
            );
        }
        $teachers = Db::select(
            'SELECT id, real_name FROM users WHERE role = 2 AND status = 1 AND tenant_id = ? ORDER BY real_name',
            [$tid]
        );

        Response::html(view('student::course_time', [
            'student'    => $student,
            'courses'    => $courses,
            'courseId'   => $courseId,
            'selected'   => $selected,
            'slotCapacityMap' => $slotCapacityMap,
            'times'      => $this->availableTimes($tid),
            'days'       => self::DAYS,
            'teachers'   => $teachers,
            'csrfField'  => \App\Core\Csrf::field(),
            'backUrl'    => TenantResolver::url('student/edit/' . $studentId),
        ]));
    }

    // ---------- 学程时效（旧 student_set_validity.php） ----------

    public function setValidity(Request $req): never
    {
        $tid = TenantResolver::id();
        $studentId = (int)$req->query('student_id', (int)$req->input('student_id', 0));
        $courseId = (int)$req->query('course_id', (int)$req->input('course_id', 0));
        $student = $this->student($studentId);
        if ($student === null) {
            Response::redirect(TenantResolver::url('student'));
        }

        $error = '';
        $success = '';
        if ($req->method === 'POST') {
            $validFrom = trim((string)$req->input('valid_from', '')) ?: null;
            $validUntil = trim((string)$req->input('valid_until', '')) ?: null;
            if ($validFrom !== null && !strtotime($validFrom)) {
                $error = '生效日期格式不正确';
            } elseif ($validUntil !== null && !strtotime($validUntil)) {
                $error = '失效日期格式不正确';
            } elseif ($validFrom !== null && $validUntil !== null && $validFrom > $validUntil) {
                $error = '生效日期不能晚于失效日期';
            } else {
                Db::execute(
                    'UPDATE student_courses SET valid_from = ?, valid_until = ? WHERE student_id = ? AND course_id = ? AND tenant_id = ?',
                    [$validFrom, $validUntil, $studentId, $courseId, $tid]
                );
                $success = '学程时效设置成功';
            }
        }

        $row = Db::first(
            'SELECT sc.*, c.name AS course_name FROM student_courses sc
             LEFT JOIN courses c ON c.id = sc.course_id
             WHERE sc.student_id = ? AND sc.course_id = ? AND sc.tenant_id = ?',
            [$studentId, $courseId, $tid]
        );

        Response::html(view('student::set_validity', [
            'student'  => $student,
            'row'      => $row,
            'courseId' => $courseId,
            'error'    => $error,
            'success'  => $success,
            'csrfField' => \App\Core\Csrf::field(),
            'backUrl'  => $this->url('/detail/' . $studentId),
        ]));
    }

    // ---------- 分配老师（旧 assign_teachers.php，round-robin） ----------

    public function assignTeachers(Request $req): never
    {
        $tid = TenantResolver::id();
        $message = '';
        $results = [];
        if ($req->method === 'POST') {
            $r = StudentHourService::assignTeachers();
            $message = $r['message'];
            $results = $r['results'];
        }

        $stats = Db::select(
            'SELECT u.real_name, COUNT(s.id) AS student_count
             FROM users u
             LEFT JOIN users s ON s.teacher_id = u.id AND s.role = 1
             WHERE u.role = 2 AND u.status = 1 AND u.tenant_id = ?
             GROUP BY u.id ORDER BY u.real_name',
            [$tid]
        );

        Response::html(view('student::assign_teachers', [
            'message'  => $message,
            'results'  => $results,
            'stats'    => $stats,
            'csrfField' => \App\Core\Csrf::field(),
            'backUrl'  => TenantResolver::url('student'),
        ]));
    }
}
