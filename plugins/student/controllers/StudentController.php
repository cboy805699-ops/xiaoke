<?php
declare(strict_types=1);

namespace Plugin\student\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;
use Plugin\student\RenewAlertService;
use Plugin\student\StudentHourService;

/**
 * 学员管理：列表 / 新增 / 编辑 / 软删除。
 * 所有查询都带 tenant_id 条件，插件之间不共享状态。
 */
final class StudentController
{
    private function url(string $path = '', array $params = []): string
    {
        return TenantResolver::url('student' . ($path === '' ? '' : '/' . $path), $params);
    }

    public function index(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $search = trim((string)$req->query('search', ''));
        $sort = (string)$req->query('sort', '');
        // 排序（旧 student_list：入学 / 课时↑ / 课时↓；remaining 为 SELECT 别名，MySQL 支持按别名排序）
        $orderBy = match ($sort) {
            'remaining_asc' => 'remaining ASC',
            'remaining_desc' => 'remaining DESC',
            default => 'u.created_at DESC',
        };
        $page = $req->page();
        $perPage = 15;
        $offset = ($page - 1) * $perPage;

        $where = 'u.role = 1 AND u.status != -1 AND u.tenant_id = ?';
        // 微信访客（wx_ 前缀）不进正式学员列表（旧 sqlExcludeWxGuest）
        $where .= " AND (u.username IS NULL OR u.username = '' OR LEFT(u.username, 3) <> 'wx_')";
        // 多校区隔离（阶段2）：分校校长只看本校学员；总校（campus=0）不加条件
        $where .= \Plugin\system\CampusScope::and('u');
        $whereArgs = [$tenantId];
        // 老师只看自己关联的学生（旧 isTeacher 过滤）
        $user = Auth::user();
        $isTeacher = $user !== null && (int)($user['role'] ?? 0) === 2;
        if ($isTeacher) {
            $where .= ' AND EXISTS (SELECT 1 FROM student_courses sc WHERE sc.student_id = u.id AND sc.teacher_id = ?)';
            $whereArgs[] = (int)($user['id'] ?? 0);
        }
        if ($search !== '') {
            $where .= ' AND (u.real_name LIKE ? OR u.phone LIKE ? OR u.username LIKE ?)';
            $like = '%' . $search . '%';
            array_push($whereArgs, $like, $like, $like);
        }

        $total = (int)Db::scalar("SELECT COUNT(*) FROM users u WHERE {$where}", $whereArgs);
        $rows = Db::select(
            "SELECT u.id, u.username, u.real_name, u.phone, u.status, u.created_at, u.new_viewed,
                    COALESCE(r.total, 0) - COALESCE(d.total, 0) AS remaining
             FROM users u
             LEFT JOIN (SELECT student_id, SUM(hours) AS total FROM course_records
                        WHERE record_type = 2 AND tenant_id = ? GROUP BY student_id) r ON r.student_id = u.id
             LEFT JOIN (SELECT student_id, SUM(hours) AS total FROM course_records
                        WHERE record_type = 1 AND tenant_id = ? GROUP BY student_id) d ON d.student_id = u.id
             WHERE {$where}
             ORDER BY {$orderBy}
             LIMIT {$offset}, {$perPage}",
            array_merge([$tenantId, $tenantId], $whereArgs)
        );

        // 一次性查出关联老师/课程，避免列表页 N+1 查询
        $teachers = [];
        $ids = array_column($rows, 'id');
        if ($ids !== []) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $rels = Db::select(
                "SELECT sc.student_id, u.real_name AS teacher_name, c.name AS course_name
                 FROM student_courses sc
                 LEFT JOIN users u ON u.id = sc.teacher_id
                 LEFT JOIN courses c ON c.id = sc.course_id
                 WHERE sc.student_id IN ({$ph}) AND sc.tenant_id = ?",
                [...$ids, $tenantId]
            );
            foreach ($rels as $rel) {
                $teachers[$rel['student_id']][] = $rel['teacher_name'] ?: $rel['course_name'];
            }
        }

        Response::html(view('student::list', [
            'rows'    => $rows,
            'teachers' => $teachers,
            'total'   => $total,
            'page'    => $page,
            'pages'   => max(1, (int)ceil($total / $perPage)),
            'search'  => $search,
            'sort'    => $sort,
            'isTeacher' => $isTeacher,
        ]));
    }

    /**
     * 久未上课查询（流失预警，2026-12-11 新增）。
     *
     * 口径（与用户确认）：
     *  - 「来上课」= course_records.record_type = 1（消课）；充值/退费不算；
     *  - 取学员「最近任意一次消课」MAX(created_at)，报多门课不按课程拆分；
     *  - 报了名但从没上过课的学员纳入并单独标注，天数按最早报名时间算；
     *  - 阈值 days 统一套用：上过课按最近消课、没上过课按最早报名，
     *    均以 COALESCE(last, enrolled) < NOW()-days 判定（2026-12-16 修复：
     *    旧口径 last IS NULL 无条件放行，致填 96 天时混入报名仅 41/91 天的学员）；
     *  - 范围沿用学员列表过滤：role=1、未删除、排除 wx_ 访客、老师只看关联学员。
     */
    public function idle(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $days = max(1, min(3650, (int)$req->query('days', 30)));
        $search = trim((string)$req->query('search', ''));

        $user = Auth::user();
        $isTeacher = $user !== null && (int)($user['role'] ?? 0) === 2;

        $where = "u.role = 1 AND u.status != -1 AND u.tenant_id = ?";
        $where .= " AND (u.username IS NULL OR u.username = '' OR LEFT(u.username, 3) <> 'wx_')";
        $where .= \Plugin\system\CampusScope::and('u');
        $args = [$tenantId];
        if ($isTeacher) {
            $where .= ' AND EXISTS (SELECT 1 FROM student_courses sct WHERE sct.student_id = u.id AND sct.teacher_id = ?)';
            $args[] = (int)($user['id'] ?? 0);
        }
        if ($search !== '') {
            $where .= ' AND (u.real_name LIKE ? OR u.phone LIKE ?)';
            $like = '%' . $search . '%';
            array_push($args, $like, $like);
        }

        // 内层：聚合出每名学员的最近消课时间与报名课程；外层：取联系方式 + 计算未上天数
        $inner = "SELECT u.id, u.real_name,
                     MIN(sc.created_at) AS first_enrolled_at,
                     MAX(cr.created_at) AS last_class_at,
                     GROUP_CONCAT(DISTINCT c.name SEPARATOR '、') AS course_names
                  FROM users u
                  JOIN student_courses sc ON sc.student_id = u.id AND sc.tenant_id = ?
                  LEFT JOIN course_records cr ON cr.student_id = u.id AND cr.record_type = 1 AND cr.tenant_id = ?
                  LEFT JOIN courses c ON c.id = sc.course_id AND c.tenant_id = ?
                  WHERE {$where}
                  GROUP BY u.id, u.real_name
                  HAVING COALESCE(last_class_at, first_enrolled_at) < DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        $innerArgs = [$tenantId, $tenantId, $tenantId, ...$args];

        $page = $req->page();
        $perPage = 15;
        $offset = ($page - 1) * $perPage;

        $total = (int)Db::scalar("SELECT COUNT(*) FROM ({$inner}) t", $innerArgs);
        $rows = Db::select(
            "SELECT t.id, t.real_name, t.first_enrolled_at, t.last_class_at, t.course_names,
                    u.phone,
                    CASE WHEN t.last_class_at IS NULL THEN 1 ELSE 0 END AS never_attended,
                    DATEDIFF(NOW(), COALESCE(t.last_class_at, t.first_enrolled_at)) AS days_away
             FROM ({$inner}) t
             JOIN users u ON u.id = t.id
             ORDER BY never_attended DESC, t.last_class_at ASC
             LIMIT {$offset}, {$perPage}",
            $innerArgs
        );

        Response::html(view('student::idle', [
            'rows'   => $rows,
            'total'  => $total,
            'page'   => $page,
            'pages'  => max(1, (int)ceil($total / $perPage)),
            'days'   => $days,
            'search' => $search,
        ]));
    }

    /** 续费预警（2026-12-16 运营总监评估 P0-2）：课程余额低 / 快耗尽双口径名单 */
    public function renewAlert(Request $req): never
    {
        // 预警阈值租户级持久化（2026-12-17）：预设档与自定义输入统一 POST 保存
        if ($req->isPost() && (string)$req->input('action', '') === 'save_thresholds') {
            $err = RenewAlertService::saveThresholds(
                (int)$req->input('balance', -1),
                (int)$req->input('weeks', -1)
            );
            StudentHourService::flashSet($err !== '' ? 'error' : 'success', $err !== '' ? $err : '预警口径已保存');
            Response::redirect($this->url('renew-alert'));
        }
        $t = RenewAlertService::thresholds();
        $balanceThreshold = $t['balance'];
        $weeksThreshold = $t['weeks'];
        $data = RenewAlertService::alerts((float)$balanceThreshold, (float)$weeksThreshold);
        Response::html(view('student::renew_alert', [
            'rows' => $data['rows'],
            'balanceThreshold' => $balanceThreshold,
            'weeksThreshold' => $weeksThreshold,
            'flash' => StudentHourService::flashGet(),
        ]));
    }

    /** 批量软删（旧 student_list batch_delete：status=-1 + deleted_at，进回收站） */
    public function batchDelete(Request $req): never
    {        $ids = array_values(array_filter(array_map('intval', (array)$req->input('student_ids', [])), static fn ($v) => $v > 0));
        if ($ids !== []) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            Db::execute(
                "UPDATE users SET status = -1, deleted_at = ? WHERE id IN ({$ph}) AND role = 1 AND tenant_id = ? AND status != -1",
                array_merge([date('Y-m-d H:i:s')], $ids, [TenantResolver::id()])
            );
            StudentHourService::flashSet('success', '已删除 ' . count($ids) . ' 名学员');
        }
        Response::redirect($this->url());
    }

    public function create(Request $req): never
    {
        $this->form(null, $req, []);
    }

    public function store(Request $req): never
    {
        $this->save(null, $req);
    }

    public function edit(Request $req, string $id): never
    {
        $student = $this->find($id);
        if ($student === null) {
            Response::notFound('学员不存在');
        }
        \Plugin\system\CampusScope::guard('users', (int)$id, '无权查看其他校区的学员');
        $this->form($student, $req, []);
    }

    public function update(Request $req, string $id): never
    {
        $student = $this->find($id);
        if ($student === null) {
            Response::notFound('学员不存在');
        }
        \Plugin\system\CampusScope::guard('users', (int)$id, '无权修改其他校区的学员');
        $this->save($student, $req);
    }

    /** 软删除：与旧版一致，status = -1 并写 deleted_at */
    public function delete(Request $req, string $id): never
    {
        \Plugin\system\CampusScope::guard('users', (int)$id, '无权删除其他校区的学员');
        Db::update(
            'users',
            ['status' => -1, 'deleted_at' => date('Y-m-d H:i:s')],
            'id = ? AND role = 1 AND tenant_id = ?',
            [(int)$id, TenantResolver::id()]
        );
        Response::redirect($this->url());
    }

    /** 学员详情（旧 student_detail.php：课时四项统计 / 课程 / 流水 / 取消赠课 / 撤销充值） */
    public function detail(Request $req, string $id): never
    {
        $tid = TenantResolver::id();
        $studentId = (int)$id;
        $student = Db::first(
            'SELECT * FROM users WHERE id = ? AND role = 1 AND tenant_id = ?',
            [$studentId, $tid]
        );
        if ($student === null) {
            Response::notFound('学员不存在');
        }
        \Plugin\system\CampusScope::guard('users', $studentId, '无权查看其他校区的学员');

        $isAdmin = Auth::isAdmin();
        if ($isAdmin && empty($student['new_viewed'])) {
            Db::execute('UPDATE users SET new_viewed = 1 WHERE id = ? AND role = 1', [$studentId]);
        }

        if ($req->method === 'POST') {
            $formAction = (string)$req->input('form_action', '');
            if ($isAdmin && $formAction === 'cancel_gift') {
                $result = StudentHourService::cancelGift($studentId, (int)$req->input('gift_id', 0));
                StudentHourService::flashSet($result['ok'] ? 'success' : 'error', $result['message']);
            } elseif ($isAdmin && $formAction === 'revoke_recharge') {
                $result = StudentHourService::revokeRecharge($studentId, (int)$req->input('record_id', 0));
                StudentHourService::flashSet($result['ok'] ? 'success' : 'error', $result['message']);
            }
            Response::redirect($this->url('/detail/' . $studentId));
        }

        $stats = CourseStudentService::hourBreakdown($studentId);
        $courses = Db::select(
            'SELECT sc.*, c.name AS course_name, u.real_name AS teacher_name
             FROM student_courses sc
             LEFT JOIN courses c ON sc.course_id = c.id
             LEFT JOIN users u ON sc.teacher_id = u.id
             WHERE sc.student_id = ? AND sc.tenant_id = ?',
            [$studentId, $tid]
        );
        $times = Db::select(
            'SELECT id, day_of_week, start_time, end_time FROM class_times WHERE status = 1 AND tenant_id = ?',
            [$tid]
        );
        $records = StudentHourService::records($studentId);

        $giftIds = [];
        foreach ($records as $r) {
            if (StudentHourService::isGiftRecord($r)) {
                $giftIds[] = (int)$r['id'];
            }
        }
        $cancelledGifts = StudentHourService::cancelledGiftMap($studentId, $giftIds);

        Response::html(view('student::detail', [
            'student'        => $student,
            'stats'          => $stats,
            'courses'        => $courses,
            'times'          => $times,
            'records'        => $records,
            'cancelledGifts' => $cancelledGifts,
            'isAdmin'        => $isAdmin,
            'csrfField'      => \App\Core\Csrf::field(),
            'flash'          => StudentHourService::flashGet(),
            'backUrl'        => $this->url(),
        ]));
    }

    /** 回收站列表（旧 student_trash.php） */
    public function trash(Request $req): never
    {
        $tid = TenantResolver::id();
        $search = trim((string)$req->query('search', ''));
        $page = $req->page();
        $perPage = 15;
        $offset = ($page - 1) * $perPage;

        $where = 'role = 1 AND status = -1 AND tenant_id = ?';
        $where .= \Plugin\system\CampusScope::and();
        $params = [$tid];
        if ($search !== '') {
            $where .= ' AND (real_name LIKE ? OR phone LIKE ? OR username LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like);
        }
        $total = (int)Db::scalar("SELECT COUNT(*) FROM users WHERE {$where}", $params);
        $rows = Db::select(
            "SELECT id, username, real_name, phone, total_lessons, deleted_at, created_at FROM users WHERE {$where}
             ORDER BY updated_at DESC LIMIT {$offset}, {$perPage}",
            $params
        );
        foreach ($rows as &$row) {
            $row['stats'] = StudentHourService::hourStats((int)$row['id']);
        }
        unset($row);

        Response::html(view('student::trash', [
            'rows'   => $rows,
            'total'  => $total,
            'page'   => $page,
            'pages'  => max(1, (int)ceil($total / $perPage)),
            'search' => $search,
            'flash'  => StudentHourService::flashGet(),
        ]));
    }

    /** 清空回收站（旧 delete_all，POST + CSRF） */
    public function trashEmpty(): never
    {
        $count = StudentHourService::emptyTrash();
        StudentHourService::flashSet('success', '已清空回收站并清理关联数据（共 ' . $count . ' 人）');
        Response::redirect(TenantResolver::url('student/trash'));
    }

    /** 恢复学员（旧 student_restore.php；旧版 GET 写，改 POST） */
    public function restore(Request $req, string $id): never
    {
        $tid = TenantResolver::id();
        $studentId = (int)$id;
        $student = Db::first(
            'SELECT id FROM users WHERE id = ? AND role = 1 AND status = -1 AND tenant_id = ?',
            [$studentId, $tid]
        );
        if ($student === null) {
            StudentHourService::flashSet('error', '学生不存在或不在回收站');
        } elseif (!StudentHourService::canRestoreStudent()) {
            StudentHourService::flashSet('error', StudentHourService::studentLimitMessage());
        } else {
            Db::execute('UPDATE users SET status = 1 WHERE id = ?', [$studentId]);
            StudentHourService::flashSet('success', '学生已恢复');
        }
        Response::redirect(TenantResolver::url('student/trash'));
    }

    /** 彻底删除学员（旧 student_destroy.php；旧版 GET 写，改 POST；删表范围与旧版一致） */
    public function destroy(Request $req, string $id): never
    {
        $studentId = (int)$id;
        if (!StudentHourService::destroyStudent($studentId)) {
            StudentHourService::flashSet('error', '学生不存在或已被删除');
        } else {
            StudentHourService::flashSet('success', '学生已彻底删除');
        }
        Response::redirect(TenantResolver::url('student/trash'));
    }

    private function find(string $id): ?array
    {
        return Db::first(
            'SELECT * FROM users WHERE id = ? AND role = 1 AND status != -1 AND tenant_id = ?',
            [(int)$id, TenantResolver::id()]
        );
    }

    private function form(?array $student, Request $req, array $errors): never
    {
        // 校区下拉：仅本租户启用校区，口径对齐旧 student_edit.php:44（isAdmin + getCampuses）
        $campusOptions = Db::select(
            'SELECT id, name, is_head FROM tenant_campuses WHERE tenant_id = ? AND status = 1'
            . ' ORDER BY is_head DESC, sort_order ASC, id ASC',
            [TenantResolver::id()]
        );
        // 招生来源下拉（2026-12-17 招生漏斗 P1-6）：LeadService::sources() 内部触发幂等建表+补列
        $sourceOptions = \Plugin\system\LeadService::sources();
        // 期初课时课程下拉（2026-12-17 新校迁入）：本租户启用课程
        $courseOptions = Db::select(
            'SELECT id, name FROM courses WHERE tenant_id = ? AND status = 1 ORDER BY id ASC',
            [TenantResolver::id()]
        );
        Response::html(view('student::form', [
            'student' => $student,
            'errors'  => $errors,
            'campusOptions' => $campusOptions,
            'sourceOptions' => $sourceOptions,
            'courseOptions' => $courseOptions,
            'values'  => [
                'username'  => (string)$req->input('username', $student['username'] ?? ''),
                'real_name' => (string)$req->input('real_name', $student['real_name'] ?? ''),
                'phone'     => (string)$req->input('phone', $student['phone'] ?? ''),
                'campus_id' => (int)$req->input('campus_id', $student['campus_id'] ?? 0),
                'source_id' => (int)$req->input('source_id', $student['source_id'] ?? 0),
                'initial_course_id' => (int)$req->input('initial_course_id', 0),
                'initial_lessons'   => trim((string)$req->input('initial_lessons', '')),
            ],
            'action'  => $this->url($student === null ? 'create' : 'edit/' . $student['id']),
        ]));
    }

    private function save(?array $student, Request $req): never
    {
        $tenantId = TenantResolver::id();
        $values = [
            'username'  => trim((string)$req->input('username', '')),
            'real_name' => trim((string)$req->input('real_name', '')),
            'phone'     => trim((string)$req->input('phone', '')),
            'campus_id' => (int)$req->input('campus_id', 0),
            'source_id' => (int)$req->input('source_id', 0),
            'initial_course_id' => (int)$req->input('initial_course_id', 0),
            'initial_lessons'   => trim((string)$req->input('initial_lessons', '')),
        ];
        $password = (string)$req->input('password', '');
        $errors = [];

        if ($student === null && $values['username'] === '') {
            $errors[] = '用户名不能为空';
        }
        if ($values['real_name'] === '') {
            $errors[] = '姓名不能为空';
        }
        // F11 补点（白R3-3）：落库前超长校验（users.real_name/username varchar(50)）
        if ($err = \App\Core\Validate::maxLen($values['real_name'], 50, '姓名')) {
            $errors[] = $err;
        }
        if ($values['username'] !== '' && ($err = \App\Core\Validate::maxLen($values['username'], 50, '用户名'))) {
            $errors[] = $err;
        }
        if ($values['phone'] !== '' && !preg_match('/^1[3-9]\d{9}$/', $values['phone'])) {
            $errors[] = '手机号格式不正确';
        }

        // 期初课时校验（2026-12-17 新校迁入，仅创建时）：填了课时必须选课程；正整数 ≤999（校长裁定不收小数）
        $initialCourseId = $values['initial_course_id'];
        $initialLessons = 0;
        if ($student === null && $values['initial_lessons'] !== '') {
            if (!preg_match('/^\d+$/', $values['initial_lessons']) || (int)$values['initial_lessons'] <= 0) {
                $errors[] = '期初课时应为大于 0 的整数';
            } elseif ((int)$values['initial_lessons'] > 999) {
                $errors[] = '期初课时最多 999 节';
            } elseif ($initialCourseId <= 0) {
                $errors[] = '填写期初课时请先选择课程';
            } else {
                $initialCourse = Db::first(
                    'SELECT id, name FROM courses WHERE id = ? AND tenant_id = ? AND status = 1',
                    [$initialCourseId, $tenantId]
                );
                if (!$initialCourse) {
                    $errors[] = '期初课程不存在或已停用';
                } else {
                    $initialLessons = (int)$values['initial_lessons'];
                }
            }
        }
        if (strlen($password) > 0 && strlen($password) < 6) {
            $errors[] = '密码至少 6 位';
        } elseif ($student === null && $password === '') {
            $errors[] = '请设置初始密码';
        }

        // 租户内唯一性校验（含软删除记录也参与判断，避免复用已删账号）
        if ($values['username'] !== '') {
            $sql = 'SELECT id FROM users WHERE username = ? AND tenant_id = ?' . ($student ? ' AND id != ?' : '');
            $dupParams = $student ? [$values['username'], $tenantId, (int)$student['id']] : [$values['username'], $tenantId];
            if (Db::first($sql, $dupParams)) {
                $errors[] = '用户名已存在';
            }
        }
        if ($values['phone'] !== '') {
            $sql = 'SELECT id FROM users WHERE phone = ? AND tenant_id = ?' . ($student ? ' AND id != ?' : '');
            $dupParams = $student ? [$values['phone'], $tenantId, (int)$student['id']] : [$values['phone'], $tenantId];
            if (Db::first($sql, $dupParams)) {
                $errors[] = '手机号已存在';
            }
        }

        if ($errors !== []) {
            $this->form($student, $req, $errors);
        }

        $data = [
            'real_name' => $values['real_name'],
            'phone'     => $values['phone'] !== '' ? $values['phone'] : null,
            'campus_id' => $values['campus_id'],
            'source_id' => $values['source_id'],
        ];
        // 多校区隔离（阶段2 写入侧）：新建未选校区时自动归属当前校区
        // （分校视图=本校；总校视图=本租户总校 ID，与历史数据归属一致）
        if ($student === null && $data['campus_id'] <= 0) {
            $data['campus_id'] = \Plugin\system\CampusScope::writeCampus();
        }
        if ($password !== '') {
            $data['password'] = password_hash($password, PASSWORD_DEFAULT);
        }

        if ($student === null) {
            $newId = (int)Db::insert('users', $data + [
                'username'  => $values['username'],
                'role'      => 1,
                'status'    => 1,
                'tenant_id' => $tenantId,
            ]);
            // 期初课时导入（2026-12-17 新校迁入）：报课关系 + 一笔「期初导入」充值
            // （type=2、amount=0 不计实收；余额重放口径天然生效；备注固定便于识别/撤销）
            if ($initialLessons > 0 && $initialCourseId > 0) {
                Db::insert('student_courses', [
                    'student_id' => $newId, 'course_id' => $initialCourseId, 'teacher_id' => 0,
                    'class_time' => '', 'tenant_id' => $tenantId,
                    // 多校区隔离（阶段2 写入侧）：报课关系随学生校区
                    'campus_id' => (int)($data['campus_id'] ?? 0),
                ]);
                Db::insert('course_records', [
                    'record_type' => 2, 'student_id' => $newId, 'course_id' => $initialCourseId,
                    'teacher_id' => 0, 'hours' => $initialLessons, 'amount' => 0, 'material_fee' => 0,
                    'remark' => '期初导入', 'tenant_id' => $tenantId,
                    // 充值型记录同样随学生校区（阶段3 收入统计按校区）
                    'campus_id' => (int)($data['campus_id'] ?? 0),
                ]);
                StudentHourService::flashSet('success', "学员已创建，期初课时 {$initialLessons} 节已导入（备注「期初导入」，可在消课记录中撤销）");
            }
        } else {
            Db::update('users', $data, 'id = ? AND tenant_id = ?', [(int)$student['id'], $tenantId]);
        }
        Response::redirect($this->url());
    }
}
