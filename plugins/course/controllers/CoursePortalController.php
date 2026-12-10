<?php
declare(strict_types=1);

namespace Plugin\course\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService as S;
use Plugin\portal\PortalPlugin;

/**
 * 学生端课程域（P10b）：我的课程 / 课程详情 / 选课列表 / 选择课程 / 修改上课时间。
 * 与旧 pages/{my_courses,my_course_detail,course_list,select_course_time,edit_class_time}.php 逐页对齐。
 */
final class CoursePortalController
{
    private const RECORD_TYPE_DEDUCT = 1;
    private const RECORD_TYPE_RECHARGE = 2;
    private const RECORD_TYPE_REFUND = 3;
    private const MSG_TYPE_RECHARGE = 6;

    private function url(string $path, array $params = []): string
    {
        return TenantResolver::url('course/' . $path, $params);
    }

    private function home(): string
    {
        return TenantResolver::url('portal/home');
    }

    private function legacy(string $action, array $params = []): string
    {
        $href = 'index.php?action=' . rawurlencode($action);
        foreach ($params as $k => $v) {
            $href .= '&' . $k . '=' . rawurlencode((string)$v);
        }
        return PortalPlugin::menuUrl($href);
    }

    private function tenantAnd(string $alias = ''): string
    {
        $tid = TenantResolver::id();
        return $tid > 0 ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'tenant_id = ' . $tid : '';
    }

    /** 旧 sqlScopeAnd = 租户 + 当前校区（session campus_id>0 才过滤） */
    private function scopeAnd(string $alias = 'c'): string
    {
        $sql = $this->tenantAnd($alias);
        $cid = (int)Session::get('campus_id', 0);
        return $cid > 0 ? $sql . " AND {$alias}.campus_id = {$cid}" : $sql;
    }

    /** 兼容旧版自动补列（表列已存在时零开销） */
    private function ensureSchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            foreach ([
                ['student_courses', 'pending_class_time', 'TEXT NULL'],
                ['student_courses', 'pending_class_time_at', 'DATETIME NULL'],
            ] as [$table, $column, $definition]) {
                $exists = Db::scalar("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
                if (!$exists) {
                    Db::execute("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
                }
            }
            if (!Db::scalar("SHOW COLUMNS FROM `class_times` LIKE 'max_students'")) {
                Db::execute("ALTER TABLE `class_times` ADD COLUMN `max_students` INT NOT NULL DEFAULT 50 COMMENT '同一课程+老师下该时段可容纳学生数，0为不限' AFTER status");
            }
        } catch (\Throwable $e) {
            // 无建表权限时静默（与旧版一致）
        }
    }

    private function requireStudent(): void
    {
        if ((int)Session::get('role', 0) !== 1) {
            // 旧版 my_courses.php:6-9 / my_course_detail.php 非 isStudent() → redirect('index')=管理宫格；
            // 原先重定向 portal/home 会与学员首页撞车（底栏「我的课程」「首页」落同址的体感来源）
            Response::redirect(TenantResolver::url('portal/admin-home'));
        }
    }

    // ================= 我的课程 =================

    public function myCourses(Request $req): never
    {
        $this->requireStudent();
        $this->ensureSchema();
        $uid = (int)Session::get('user_id', 0);

        $refunds = Db::select(
            "SELECT DISTINCT course_id FROM course_records WHERE student_id = ? AND record_type = ? AND course_id > 0" . $this->tenantAnd(),
            [$uid, self::RECORD_TYPE_REFUND]
        );
        $refundedIds = array_map('intval', array_column($refunds, 'course_id'));

        $hours = S::hourBreakdown($uid);
        $balance = (float)Db::scalar('SELECT balance FROM users WHERE id = ?' . $this->tenantAnd(), [$uid]);

        $rows = Db::select(
            "SELECT sc.course_id, sc.class_time, sc.teacher_id, c.name AS course_name, c.description, c.price
             FROM student_courses sc LEFT JOIN courses c ON sc.course_id = c.id
             WHERE sc.student_id = ? AND c.status = 1" . $this->tenantAnd('sc'),
            [$uid]
        );

        $stats = [];
        $times = [];
        $teachers = [];
        foreach ($rows as $row) {
            $courseId = (int)$row['course_id'];
            if (in_array($courseId, $refundedIds, true)) {
                continue;
            }
            $stats[$courseId] = [
                'course_id' => $courseId,
                'course_name' => (string)$row['course_name'],
                'description' => (string)$row['description'],
                'price' => (float)$row['price'],
                'total_purchased' => 0.0,
                'total_amount' => 0.0,
            ];
            $times[$courseId] = (string)$row['class_time'];
            $teacherId = (int)($row['teacher_id'] ?? 0);
            if ($teacherId > 0) {
                $teacher = Db::first('SELECT real_name FROM users WHERE id = ?' . $this->tenantAnd(), [$teacherId]);
                if ($teacher) {
                    $teachers[$courseId] = (string)$teacher['real_name'];
                }
            }
        }
        foreach ($stats as $courseId => &$course) {
            $sum = Db::first(
                "SELECT COALESCE(SUM(hours), 0) AS total, COALESCE(SUM(amount), 0) AS amount
                 FROM course_records WHERE student_id = ? AND course_id = ? AND record_type = ?" . $this->tenantAnd(),
                [$uid, $courseId, self::RECORD_TYPE_RECHARGE]
            );
            $course['total_purchased'] = (float)($sum['total'] ?? 0);
            $course['total_amount'] = (float)($sum['amount'] ?? 0);
        }
        unset($course);

        $classTimeNames = [];
        foreach (Db::select('SELECT id, day_of_week, start_time, end_time FROM class_times WHERE status = 1' . $this->tenantAnd()) as $ct) {
            $days = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];
            $classTimeNames[(int)$ct['id']] = ($days[(int)$ct['day_of_week']] ?? '')
                . ' ' . substr((string)$ct['start_time'], 0, 5) . '-' . substr((string)$ct['end_time'], 0, 5);
        }

        $activeTask = null;
        foreach (Db::select('SELECT id, participant_students FROM checkin_tasks WHERE status = 1 AND end_date >= CURDATE()' . $this->tenantAnd()) as $task) {
            $participants = json_decode((string)$task['participant_students'], true) ?: [];
            if (in_array($uid, $participants, false)) {
                $activeTask = $task;
                break;
            }
        }

        $needReminder = false;
        $reasons = [];
        if ($hours['total'] <= 3 && $hours['total'] > 0) {
            $needReminder = true;
            $reasons[] = '您的剩余课时仅剩 <strong>' . (int)$hours['total'] . '</strong> 节';
        }
        $expiring = Db::select(
            "SELECT c.name, sc.valid_until FROM student_courses sc LEFT JOIN courses c ON sc.course_id = c.id
             WHERE sc.student_id = ? AND sc.valid_until IS NOT NULL AND sc.valid_until <= ?" . $this->tenantAnd('sc') . ' ORDER BY sc.valid_until ASC',
            [$uid, date('Y-m-d', strtotime('+3 months'))]
        );
        foreach ($expiring as $ec) {
            $needReminder = true;
            $reasons[] = '课程 <strong>' . e($ec['name']) . '</strong> 将于 ' . $ec['valid_until'] . ' 到期';
        }

        Response::html(view('course::student_my_courses', [
            'hours' => $hours,
            'balance' => $balance,
            'stats' => array_values($stats),
            'times' => $times,
            'teachers' => $teachers,
            'classTimeNames' => $classTimeNames,
            'activeTask' => $activeTask,
            'needReminder' => $needReminder,
            'reasons' => $reasons,
            'pending' => S::pendingPurchases($uid),
            'flash' => S::flashGet(),
        ]));
    }

    // ================= 课程详情 =================

    public function myCourseDetail(Request $req, string $id): never
    {
        $this->requireStudent();
        $this->ensureSchema();
        $uid = (int)Session::get('user_id', 0);
        $courseId = (int)$id;
        if ($courseId <= 0) {
            S::flashSet('error', '参数错误');
            Response::redirect($this->url('mine'));
        }
        $course = Db::first(
            'SELECT c.*, u.real_name AS teacher_name FROM courses c LEFT JOIN users u ON c.teacher_id = u.id WHERE c.id = ?' . $this->tenantAnd('c'),
            [$courseId]
        );
        if (!$course) {
            S::flashSet('error', '课程不存在或已被删除');
            Response::redirect($this->url('mine'));
        }
        $purchased = Db::first(
            'SELECT id FROM student_courses WHERE student_id = ? AND course_id = ?' . $this->tenantAnd() . ' LIMIT 1',
            [$uid, $courseId]
        );
        if (!$purchased) {
            S::flashSet('error', '您未购买该课程');
            Response::redirect($this->url('mine'));
        }

        $studentCourse = Db::first(
            'SELECT class_time, pending_class_time, pending_class_time_at FROM student_courses WHERE student_id = ? AND course_id = ?' . $this->tenantAnd(),
            [$uid, $courseId]
        );
        $pendingDisplay = !empty($studentCourse['pending_class_time_at'])
            ? S::timeLabel($studentCourse['pending_class_time'])
            : '';
        $timeDisplay = S::timeStartLabel($studentCourse['class_time'] ?? null);

        $where = 'cr.student_id = ? AND cr.course_id = ? AND cr.record_type = ?' . $this->tenantAnd('cr');
        $purchaseRows = Db::select(
            "SELECT cr.*, u.real_name AS operator_name FROM course_records cr LEFT JOIN users u ON cr.teacher_id = u.id WHERE {$where} ORDER BY cr.created_at DESC",
            [$uid, $courseId, self::RECORD_TYPE_RECHARGE]
        );
        $deductRows = Db::select(
            "SELECT cr.*, u.real_name AS operator_name FROM course_records cr LEFT JOIN users u ON cr.teacher_id = u.id WHERE {$where} ORDER BY cr.created_at DESC LIMIT 20",
            [$uid, $courseId, self::RECORD_TYPE_DEDUCT]
        );
        $totalPurchased = (float)Db::scalar(
            'SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND course_id = ? AND record_type = ?' . $this->tenantAnd(),
            [$uid, $courseId, self::RECORD_TYPE_RECHARGE]
        );
        $totalDeducted = (float)Db::scalar(
            'SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND course_id = ? AND record_type = ?' . $this->tenantAnd(),
            [$uid, $courseId, self::RECORD_TYPE_DEDUCT]
        );
        $totalAmount = 0.0;
        foreach ($purchaseRows as $row) {
            $totalAmount += (float)$row['amount'];
        }

        Response::html(view('course::student_my_course_detail', [
            'course' => $course,
            'timeDisplay' => $timeDisplay,
            'pendingDisplay' => $pendingDisplay,
            'purchaseRows' => $purchaseRows,
            'deductRows' => $deductRows,
            'totalPurchased' => $totalPurchased,
            'totalDeducted' => $totalDeducted,
            'totalAmount' => $totalAmount,
            'remaining' => $totalPurchased - $totalDeducted,
            'editTimeUrl' => $this->url('time/edit/' . $courseId),
            'messageUrl' => $this->legacy('message_list'),
            'flash' => S::flashGet(),
        ]));
    }

    // ================= 课程列表 / 购课申请 =================

    public function courseList(Request $req): never
    {
        // 旧 course_list.php 同页双角色：管理员/老师走管理端课程管理（course 根路由），
        // 学员才走本页购买课程。直接访问 /course/list 的机构用户统一回规范路由，
        // 避免管理端内容挂学员底栏；学员链接不受影响。
        $role = (int)Session::get('role', 0);
        if ($role === 2 || $role === 3) {
            Response::redirect(TenantResolver::url('course'));
        }
        if ($req->isPost()) {
            $this->apply($req);
        }
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 15;
        $tab = (string)$req->query('tab', 'course');
        $isStudent = (int)Session::get('role', 0) === 1;
        $isAdmin = (int)Session::get('role', 0) === 3;
        $isTeacher = (int)Session::get('role', 0) === 2;
        $scope = $this->scopeAnd('c');

        $courses = Db::select(
            "SELECT c.*, u.real_name AS teacher_name, tc.name AS campus_name, tc.is_head AS campus_is_head
             FROM courses c LEFT JOIN users u ON c.teacher_id = u.id
             LEFT JOIN tenant_campuses tc ON tc.id = c.campus_id AND tc.tenant_id = c.tenant_id
             WHERE c.status = 1{$scope} ORDER BY c.created_at DESC LIMIT " . (($page - 1) * $perPage) . ", {$perPage}"
        );
        $total = (int)Db::scalar("SELECT COUNT(*) FROM courses c WHERE c.status = 1{$scope}");
        $packages = Db::select(
            'SELECT rp.*, c.name AS course_name FROM renewal_packages rp LEFT JOIN courses c ON rp.course_id = c.id WHERE rp.status = 1' . $this->tenantAnd('rp') . ' ORDER BY rp.created_at DESC'
        );
        // DIFF 批次 B（DF-001）：主路径走新路由（/course/create、/course/renewal/edit 无 id=创建语义）；
        // legacy()/menuUrl 仍保留作兜底。
        $addUrl = $tab === 'renewal' ? $this->url('renewal/edit') : $this->url('create');

        Response::html(view('course::student_course_list', [
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'totalPages' => (int)ceil($total / $perPage),
            'tab' => $tab,
            'courses' => $courses,
            'packages' => $packages,
            'isStudent' => $isStudent,
            'isTeacher' => $isTeacher,
            'isAdmin' => $isAdmin,
            'addUrl' => $addUrl,
            'listUrl' => $this->url('list'),
            'flash' => S::flashGet(),
            'paginationUrl' => $this->url('list'),
        ]));
    }

    private function apply(Request $req): never
    {
        $this->requireStudent();
        $uid = (int)Session::get('user_id', 0);
        $name = trim((string)Session::get('real_name', ''));

        if ($req->input('apply_course')) {
            $courseId = (int)$req->input('course_id', 0);
            $hours = (int)$req->input('hours', 0);
            $remark = trim((string)$req->input('remark', ''));
            if ($courseId > 0 && $hours > 0) {
                $course = Db::first('SELECT * FROM courses WHERE id = ? AND status = 1' . $this->tenantAnd(), [$courseId]);
                if ($course) {
                    $admins = S::adminIds();
                    if ($admins === []) {
                        S::flashSet('error', '暂无校区管理账号接收购买申请，请联系机构管理员');
                        Response::redirect($this->url('list', ['tab' => 'course']));
                    }
                    $extra = [
                        'purchase_request_id' => bin2hex(random_bytes(8)),
                        'student_id' => $uid,
                        'student_name' => $name,
                        'course_id' => $courseId,
                        'course_name' => (string)$course['name'],
                        'hours' => $hours,
                        'unit_price' => (float)$course['price'],
                        'price' => (float)$course['price'],
                        'amount' => round((float)$course['price'] * $hours, 2),
                        'teacher_id' => (int)($course['teacher_id'] ?? 0),
                        'remark' => $remark,
                    ];
                    foreach ($admins as $adminId) {
                        Db::insert('messages', [
                            'receiver_id' => $adminId,
                            'sender_id' => $uid,
                            'title' => '课程购买申请',
                            'content' => '学生【' . $name . '】申请购买课程【' . $course['name'] . '】，' . $hours . '节课' . ($remark !== '' ? '，备注：' . $remark : ''),
                            'msg_type' => self::MSG_TYPE_RECHARGE,
                            'is_read' => 0,
                            'tenant_id' => TenantResolver::id(),
                            'extra_data' => json_encode($extra, JSON_UNESCAPED_UNICODE),
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                    S::flashSet('success', '购买申请已提交，请等待校区管理确认');
                    Response::redirect($this->url('list', ['tab' => 'course']));
                }
            }
        }

        if ($req->input('apply_renewal')) {
            $renewalId = (int)$req->input('renewal_id', 0);
            $courseId = (int)$req->input('course_id', 0);
            $remark = trim((string)$req->input('remark', ''));
            if ($renewalId > 0 && $courseId > 0) {
                $pkg = Db::first(
                    'SELECT rp.*, c.name AS course_name FROM renewal_packages rp LEFT JOIN courses c ON rp.course_id = c.id WHERE rp.id = ? AND rp.status = 1' . $this->tenantAnd('rp'),
                    [$renewalId]
                );
                if ($pkg) {
                    $admins = S::adminIds();
                    if ($admins === []) {
                        S::flashSet('error', '暂无校区管理账号接收购买申请，请联系机构管理员');
                        Response::redirect($this->url('list', ['tab' => 'renewal']));
                    }
                    $course = Db::first('SELECT teacher_id FROM courses WHERE id = ?' . $this->tenantAnd(), [$courseId]);
                    $extra = [
                        'purchase_request_id' => bin2hex(random_bytes(8)),
                        'type' => 'renewal',
                        'student_id' => $uid,
                        'student_name' => $name,
                        'renewal_id' => $renewalId,
                        'renewal_name' => (string)$pkg['name'],
                        'course_id' => $courseId,
                        'course_name' => (string)$pkg['course_name'],
                        'lessons' => (int)$pkg['lessons'],
                        'hours' => (int)$pkg['lessons'],
                        'price' => (float)$pkg['price'],
                        'amount' => (float)$pkg['price'],
                        'teacher_id' => (int)($course['teacher_id'] ?? 0),
                        'remark' => $remark,
                    ];
                    foreach ($admins as $adminId) {
                        Db::insert('messages', [
                            'receiver_id' => $adminId,
                            'sender_id' => $uid,
                            'title' => '续费包购买申请',
                            'content' => '学生【' . $name . '】申请购买续费包【' . $pkg['name'] . '】，课程【' . $pkg['course_name'] . '】，' . (int)$pkg['lessons'] . '课时，价格¥' . $pkg['price'] . ($remark !== '' ? '，备注：' . $remark : ''),
                            'msg_type' => self::MSG_TYPE_RECHARGE,
                            'is_read' => 0,
                            'tenant_id' => TenantResolver::id(),
                            'extra_data' => json_encode($extra, JSON_UNESCAPED_UNICODE),
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                    S::flashSet('success', '续费包购买申请已提交，请等待校区管理确认');
                    Response::redirect($this->url('list', ['tab' => 'renewal']));
                }
            }
        }
        Response::redirect($this->url('list'));
    }

    // ================= 选择课程 =================

    public function selectTime(Request $req): never
    {
        $uid = (int)Session::get('user_id', 0);
        $rows = Db::select(
            'SELECT cr.course_id, cr.hours, cr.amount, c.name AS course_name, u.real_name AS teacher_name
             FROM course_records cr LEFT JOIN courses c ON cr.course_id = c.id LEFT JOIN users u ON c.teacher_id = u.id
             WHERE cr.student_id = ? AND cr.record_type = ?' . $this->tenantAnd('cr') . ' ORDER BY cr.created_at DESC',
            [$uid, self::RECORD_TYPE_RECHARGE]
        );
        $stats = [];
        foreach ($rows as $row) {
            $cid = (int)$row['course_id'];
            if (!isset($stats[$cid])) {
                $stats[$cid] = [
                    'course_id' => $cid,
                    'course_name' => (string)$row['course_name'],
                    'teacher_name' => (string)$row['teacher_name'],
                    'total_purchased' => 0.0,
                ];
            }
            $stats[$cid]['total_purchased'] += (float)$row['hours'];
        }
        $stats = array_values($stats);
        if (count($stats) <= 1) {
            if ($stats !== []) {
                Response::redirect($this->url('time/edit/' . $stats[0]['course_id']));
            }
            $only = Db::first('SELECT course_id FROM student_courses WHERE student_id = ?' . $this->tenantAnd() . ' LIMIT 1', [$uid]);
            if ($only) {
                Response::redirect($this->url('time/edit/' . (int)$only['course_id']));
            }
            S::flashSet('error', '您还没有已购课程，暂不需要修改上课时间');
            Response::redirect($this->url('mine'));
        }

        Response::html(view('course::student_select_course_time', [
            'courses' => $stats,
            'backUrl' => $this->url('mine'),
        ]));
    }

    // ================= 修改上课时间 =================

    public function editTime(Request $req, string $id): never
    {
        $this->ensureSchema();
        $uid = (int)Session::get('user_id', 0);
        $courseId = (int)$id;
        $detailUrl = $this->url('mine/' . $courseId);
        if ($courseId <= 0) {
            S::flashSet('error', '参数错误');
            Response::redirect($this->url('mine'));
        }
        $course = Db::first(
            'SELECT c.id, c.name, c.teacher_id, u.real_name AS teacher_name FROM courses c LEFT JOIN users u ON c.teacher_id = u.id WHERE c.id = ?' . $this->tenantAnd('c'),
            [$courseId]
        );
        if (!$course) {
            S::flashSet('error', '课程不存在或已被删除');
            Response::redirect($this->url('mine'));
        }
        $studentCourse = Db::first(
            'SELECT id, class_time, teacher_id, pending_class_time, pending_class_time_at FROM student_courses WHERE student_id = ? AND course_id = ?' . $this->tenantAnd(),
            [$uid, $courseId]
        );
        if (!$studentCourse) {
            S::flashSet('error', '您未购买该课程');
            Response::redirect($this->url('mine'));
        }

        $teacherIdForCap = (int)($studentCourse['teacher_id'] ?? 0) ?: (int)($course['teacher_id'] ?? 0);
        $available = Db::select('SELECT id, day_of_week, start_time, end_time, max_students FROM class_times WHERE status = 1' . $this->tenantAnd() . ' ORDER BY day_of_week, start_time');
        $needApproval = S::needApproval();

        if ($req->isPost()) {
            $postedCourseId = (int)$req->input('course_id', 0);
            $posted = $req->input('class_time', []);
            if (!is_array($posted)) {
                $posted = [];
            }
            $postedIds = S::timeIds($posted);
            if ($postedCourseId !== $courseId) {
                S::flashSet('error', '参数异常');
                Response::redirect($detailUrl);
            }

            $oldIds = S::timeIds($studentCourse['class_time']);
            $allowedRows = [];
            if ($postedIds !== []) {
                $ph = implode(',', array_fill(0, count($postedIds), '?'));
                $allowedRows = Db::select(
                    "SELECT id FROM class_times WHERE status = 1 AND id IN ({$ph})" . $this->tenantAnd(),
                    $postedIds
                );
            }
            $allowedIds = array_values(array_map('intval', array_column($allowedRows, 'id')));
            sort($allowedIds);

            $capErr = S::validateSlotCapacity($courseId, $teacherIdForCap, $allowedIds, $uid);
            if ($capErr !== null) {
                S::flashSet('error', $capErr);
                Response::redirect($this->url('time/edit/' . $courseId));
            }
            if ($allowedIds === $oldIds) {
                S::flashSet('error', '上课时间没有变化，无需提交');
                Response::redirect($detailUrl);
            }

            $studentName = trim((string)Session::get('real_name', '')) ?: '学生';
            $courseName = (string)$course['name'];
            $newJson = $allowedIds !== [] ? json_encode($allowedIds, JSON_UNESCAPED_UNICODE) : null;

            if ($needApproval) {
                Db::update('student_courses', [
                    'pending_class_time' => json_encode($allowedIds, JSON_UNESCAPED_UNICODE),
                    'pending_class_time_at' => date('Y-m-d H:i:s'),
                ], 'id = ?', [(int)$studentCourse['id']]);
                $notice = '学生【' . $studentName . '】申请调整课程【' . $courseName . '】的上课时间。'
                    . "\n原时间：" . S::timeLabel($studentCourse['class_time'])
                    . "\n申请时间：" . S::timeLabel($allowedIds)
                    . "\n请到「上课时间管理 → 调课待确认」处理。";
                foreach (S::adminIds() as $adminId) {
                    S::pushNotice($adminId, $uid, '调课申请待确认', $notice, [
                        'type' => 'class_time_request',
                        'student_course_id' => (int)$studentCourse['id'],
                        'student_id' => $uid,
                        'course_id' => $courseId,
                    ]);
                }
                S::flashSet('success', '调课申请已提交，管理员确认后生效');
            } else {
                Db::update('student_courses', ['class_time' => $newJson], 'id = ?', [(int)$studentCourse['id']]);
                $receiverIds = [];
                if ($teacherIdForCap > 0 && $teacherIdForCap !== $uid) {
                    $receiverIds[] = $teacherIdForCap;
                }
                foreach (S::adminIds() as $adminId) {
                    $receiverIds[] = $adminId;
                }
                $receiverIds = array_values(array_unique(array_filter($receiverIds, static fn(int $rid) => $rid > 0 && $rid !== $uid)));
                $noticeText = '学生【' . $studentName . '】已将课程【' . $courseName . '】的上课时间改为：'
                    . S::timeLabel($allowedIds)
                    . "\n原时间：" . S::timeLabel($studentCourse['class_time'])
                    . "\n新时间：" . S::timeLabel($allowedIds)
                    . "\n当前规则为「不需要确认」，已直接生效。";
                foreach ($receiverIds as $receiverId) {
                    S::pushNotice($receiverId, $uid, '学生更改上课时间', $noticeText, [
                        'type' => 'class_time_changed',
                        'student_course_id' => (int)$studentCourse['id'],
                        'student_id' => $uid,
                        'course_id' => $courseId,
                    ]);
                }
                S::flashSet('success', '上课时间已更新');
            }
            Response::redirect($detailUrl);
        }

        $grouped = [];
        foreach ($available as $ct) {
            $grouped[(int)$ct['day_of_week']][] = $ct;
        }
        $selected = S::timeIds($studentCourse['class_time']);
        $pendingIds = S::timeIds($studentCourse['pending_class_time'] ?? null);
        $pendingAt = trim((string)($studentCourse['pending_class_time_at'] ?? ''));
        if ($pendingIds !== []) {
            $selected = $pendingIds;
        }
        $selectedDays = [];
        foreach ($available as $ct) {
            if (in_array((int)$ct['id'], $selected, true)) {
                $selectedDays[(int)$ct['day_of_week']] = true;
            }
        }

        Response::html(view('course::student_edit_class_time', [
            'course' => $course,
            'days' => [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'],
            'grouped' => $grouped,
            'capacity' => S::slotCapacityMap($courseId, $teacherIdForCap, $available, $uid),
            'selected' => $selected,
            'selectedDays' => $selectedDays,
            'pendingIds' => $pendingIds,
            'pendingAt' => $pendingAt,
            'oldLabel' => S::timeLabel($studentCourse['class_time']),
            'needApproval' => $needApproval,
            'actionUrl' => $this->url('time/edit/' . $courseId),
            'cancelUrl' => $detailUrl,
        ]));
    }
}
