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
use Plugin\portal\MessageService;

/**
 * 消课 / 充值 / 课时备份（P11c，迁移自旧 pages/{course_record, course_record_add,
 * course_recharge, hour_backup}.php）。查询与写入口径逐条对齐旧版；UI 简化（P11f 统一翻新）。
 */
final class CourseRecordController
{
    private function url(string $path, array $params = []): string
    {
        return TenantResolver::url('course/' . $path, $params);
    }

    private function role(): int
    {
        return (int)Session::get('role', 0);
    }

    // ================= 消课记录（旧 course_record.php） =================

    /** 管理端/老师端列表（学生视角走 myRecords 双路由，C1） */
    public function records(Request $req): never
    {
        $this->recordsView($req, 'records');
    }

    /** 学生视角「我的消课」（旧版学生访问 course_record 的等价落位） */
    public function myRecords(Request $req): never
    {
        if ($this->role() !== 1) {
            Response::redirect($this->url('records'));
        }
        $this->recordsView($req, 'my-records');
    }

    private function recordsView(Request $req, string $mode): never
    {
        $uid = (int)Session::get('user_id', 0);
        $role = $this->role();
        $isStudent = $role === 1;
        $isTeacher = $role === 2;
        $isAdmin = $role === 3;

        $teacherId = (int)$req->query('teacher_id', 0);
        $filterStudentId = (int)$req->query('student_id', 0);
        $startDate = trim((string)$req->query('start_date', ''));
        $endDate = trim((string)$req->query('end_date', ''));
        $studentSearch = trim((string)$req->query('student_search', ''));

        // ---- 基础条件（旧 baseWhere 逐字） ----
        $where = 'cr.record_type = ?';
        $params = [R::RECORD_TYPE_DEDUCT];
        if ($isStudent) {
            $where = 'cr.student_id = ? AND cr.record_type = ?';
            $params = [$uid, R::RECORD_TYPE_DEDUCT];
        } elseif ($isTeacher) {
            $where .= ' AND cr.teacher_id = ?';
            $params[] = $uid;
        } elseif ($teacherId > 0) {
            $where .= ' AND cr.teacher_id = ?';
            $params[] = $teacherId;
        }
        if ($filterStudentId > 0 && !$isStudent) {
            $where .= ' AND cr.student_id = ?';
            $params[] = $filterStudentId;
        }
        if ($studentSearch !== '' && !$isStudent) {
            $where .= ' AND (s.real_name LIKE ? OR s.phone LIKE ?)';
            array_push($params, "%{$studentSearch}%", "%{$studentSearch}%");
        }
        if ($startDate !== '') {
            $where .= ' AND DATE(cr.created_at) >= ?';
            $params[] = $startDate;
        }
        if ($endDate !== '') {
            $where .= ' AND DATE(cr.created_at) <= ?';
            $params[] = $endDate;
        }
        $where .= R::tenantAnd('cr');
        // 排除取消赠课、无课程的特殊扣减，只展示正常消课
        $where .= " AND cr.course_id > 0 AND (cr.remark IS NULL OR (cr.remark NOT LIKE '取消赠课 #%' AND cr.remark NOT LIKE '%退费%'))";

        $baseWhere = 'WHERE ' . $where;
        $baseParams = $params;

        // ---- 消课排行（2026-12-16 运营报表 P1-4）：课程/老师双维度，Top10，与列表同筛选同口径 ----
        // 金额 = 课时 × 课程价目价（估算口径，同 incomeTrends 课耗金额；2026-12-16 运营总监调整加金额）
        $rankCourses = Db::select(
            "SELECT cr.course_id AS id, COALESCE(c.name, '已删课程') AS name,
                    COALESCE(SUM(cr.hours), 0) AS lessons, COALESCE(SUM(cr.hours * c.price), 0) AS amount, COUNT(*) AS cnt
             FROM course_records cr
             LEFT JOIN courses c ON c.id = cr.course_id AND c.tenant_id = cr.tenant_id
             LEFT JOIN users s ON s.id = cr.student_id
             {$baseWhere}
             GROUP BY cr.course_id, c.name
             ORDER BY lessons DESC, cnt DESC
             LIMIT 10",
            $baseParams
        );
        $rankTeachers = Db::select(
            "SELECT cr.teacher_id AS id, COALESCE(u.real_name, '未指定老师') AS name,
                    COALESCE(SUM(cr.hours), 0) AS lessons, COALESCE(SUM(cr.hours * c.price), 0) AS amount, COUNT(*) AS cnt
             FROM course_records cr
             LEFT JOIN users u ON u.id = cr.teacher_id
             LEFT JOIN courses c ON c.id = cr.course_id AND c.tenant_id = cr.tenant_id
             LEFT JOIN users s ON s.id = cr.student_id
             {$baseWhere}
             GROUP BY cr.teacher_id, u.real_name
             ORDER BY lessons DESC, cnt DESC
             LIMIT 10",
            $baseParams
        );
        // 排行汇总条（两维度同筛选总值一致，只查一次）：总节数/总金额/月均课耗
        $rankTotal = Db::select(
            "SELECT COALESCE(SUM(cr.hours), 0) AS lessons, COALESCE(SUM(cr.hours * c.price), 0) AS amount,
                    MIN(DATE(cr.created_at)) AS mn, MAX(DATE(cr.created_at)) AS mx
             FROM course_records cr
             LEFT JOIN courses c ON c.id = cr.course_id AND c.tenant_id = cr.tenant_id
             LEFT JOIN users s ON s.id = cr.student_id
             {$baseWhere}",
            $baseParams
        )[0] ?? ['lessons' => 0, 'amount' => 0, 'mn' => null, 'mx' => null];
        $spanStart = $startDate !== '' ? $startDate : ($rankTotal['mn'] ?? null);
        $spanEnd = $endDate !== '' ? $endDate : ($rankTotal['mx'] ?? null);
        $spanMonths = 1;
        if ($spanStart && $spanEnd) {
            $ts1 = strtotime(substr((string)$spanStart, 0, 7) . '-01');
            $ts2 = strtotime(substr((string)$spanEnd, 0, 7) . '-01');
            if ($ts1 && $ts2) {
                $spanMonths = max(1, (int)date('Y', $ts2) * 12 + (int)date('n', $ts2) - ((int)date('Y', $ts1) * 12 + (int)date('n', $ts1)) + 1);
            }
        }
        $rankSummary = [
            'lessons' => (float)$rankTotal['lessons'],
            'amount' => (float)$rankTotal['amount'],
            'months' => $spanMonths,
            'monthly_avg' => round((float)$rankTotal['lessons'] / $spanMonths, 1),
        ];

        // ---- AJAX：撤销一笔消课（旧 POST ajax_undo_deduct） ----
        if ($req->isPost() && $req->input('ajax_undo_deduct')) {
            if ($isStudent) {
                Response::json(['ok' => false, 'message' => '无权操作']);
            }
            $recordId = (int)$req->input('record_id', 0);
            $record = $recordId > 0 ? Db::first(
                'SELECT id, teacher_id, student_id, record_type, course_id, remark FROM course_records WHERE id = ?' . R::tenantAnd() . ' LIMIT 1',
                [$recordId]
            ) : null;
            if (!$record) {
                Response::json(['ok' => false, 'message' => '记录不存在']);
            }
            if ($isTeacher && (int)$record['teacher_id'] !== $uid) {
                Response::json(['ok' => false, 'message' => '只能撤销自己录入的消课']);
            }
            $result = R::undoDeduct($recordId, $uid);
            Response::json([
                'ok' => !empty($result['success']),
                'message' => $result['message'] ?? ($result['success'] ? '已撤销' : '撤销失败'),
            ]);
        }

        // ---- AJAX：某一天的学生消课明细（旧 GET ajax_day_detail） ----
        if ($req->query('ajax_day_detail')) {
            $day = trim((string)$req->query('day', ''));
            $detailTeacherId = (int)$req->query('detail_teacher_id', 0);
            $editMode = !empty($req->query('edit'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                Response::json(['ok' => false, 'message' => '日期无效', 'rows' => []]);
            }
            $detailWhere = $baseWhere . ' AND DATE(cr.created_at) = ?';
            $detailParams = $baseParams;
            $detailParams[] = $day;
            if ($detailTeacherId > 0) {
                $detailWhere .= ' AND cr.teacher_id = ?';
                $detailParams[] = $detailTeacherId;
            }
            $rows = Db::select(
                "SELECT cr.id, cr.hours, cr.created_at, cr.remark, cr.teacher_id,
                        c.name as course_name, s.real_name as student_name,
                        u.real_name as operator_name, u.role as operator_role
                 FROM course_records cr
                 LEFT JOIN courses c ON cr.course_id = c.id
                 LEFT JOIN users s ON cr.student_id = s.id
                 LEFT JOIN users u ON cr.teacher_id = u.id
                 {$detailWhere}
                 ORDER BY cr.created_at ASC, cr.id ASC",
                $detailParams
            );
            $canEditGlobal = !$isStudent;
            $list = [];
            $sumHours = 0.0;
            foreach ($rows as $r) {
                $h = (float)$r['hours'];
                $sumHours += $h;
                $canUndo = $canEditGlobal && ($isAdmin || ($isTeacher && (int)$r['teacher_id'] === $uid));
                $opRole = (int)($r['operator_role'] ?? 0);
                if ($opRole === 3) {
                    $opLabel = '校务';
                    $opKind = 'admin';
                } elseif ($opRole === 2) {
                    $opLabel = '老师';
                    $opKind = 'teacher';
                } else {
                    $opLabel = '操作人';
                    $opKind = 'other';
                }
                $list[] = [
                    'id' => (int)$r['id'],
                    'student' => (string)($r['student_name'] ?? '学生'),
                    'course' => (string)($r['course_name'] ?? '课程'),
                    'teacher' => (string)($r['operator_name'] ?? ''),
                    'operator' => (string)($r['operator_name'] ?? ''),
                    'operator_label' => $opLabel,
                    'operator_kind' => $opKind,
                    'hours' => $h,
                    'time' => substr((string)$r['created_at'], 11, 5),
                    'remark' => (string)($r['remark'] ?? ''),
                    'can_undo' => $canUndo,
                ];
            }
            Response::json([
                'ok' => true,
                'day' => $day,
                'edit' => $editMode && $canEditGlobal,
                'total_hours' => $sumHours,
                'total_count' => count($list),
                'rows' => $list,
            ]);
        }

        // ---- 日历月与选中日 ----
        $selectedDay = trim((string)$req->query('day', ''));
        $calMonth = trim((string)$req->query('month', ''));
        if ($selectedDay !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDay)) {
            if ($calMonth === '' || !preg_match('/^\d{4}-\d{2}$/', $calMonth)) {
                $calMonth = substr($selectedDay, 0, 7);
            }
        } else {
            $selectedDay = '';
            if (!preg_match('/^\d{4}-\d{2}$/', $calMonth)) {
                $calMonth = date('Y-m');
            }
        }
        $calMonthStart = $calMonth . '-01';
        $calMonthTs = strtotime($calMonthStart);
        if ($calMonthTs === false) {
            $calMonth = date('Y-m');
            $calMonthStart = $calMonth . '-01';
            $calMonthTs = strtotime($calMonthStart);
        }
        $calMonthEnd = date('Y-m-t', $calMonthTs);
        $calPrevMonth = date('Y-m', strtotime('-1 month', $calMonthTs));
        $calNextMonth = date('Y-m', strtotime('+1 month', $calMonthTs));

        $groupByTeacher = $isAdmin && $teacherId <= 0 && $filterStudentId <= 0 && $studentSearch === '';

        // ---- 当月有消课记录的日期（日历标注） ----
        $markParams = $baseParams;
        $markParams[] = $calMonthStart;
        $markParams[] = $calMonthEnd;
        $markRows = Db::select(
            "SELECT DATE(cr.created_at) AS d,
                    COUNT(cr.id) AS record_count,
                    COALESCE(SUM(cr.hours), 0) AS total_hours
             FROM course_records cr
             LEFT JOIN users s ON cr.student_id = s.id
             {$baseWhere}
               AND DATE(cr.created_at) >= ?
               AND DATE(cr.created_at) <= ?
             GROUP BY DATE(cr.created_at)",
            $markParams
        );
        $markedDays = [];
        foreach ($markRows as $mr) {
            $d = (string)$mr['d'];
            $markedDays[$d] = [
                'count' => (int)$mr['record_count'],
                'hours' => (float)$mr['total_hours'],
            ];
        }

        // ---- 各月有消课记录（年月选择器标注） ----
        $monthMarkRows = Db::select(
            "SELECT DATE_FORMAT(cr.created_at, '%Y-%m') AS ym,
                    COUNT(cr.id) AS record_count,
                    COALESCE(SUM(cr.hours), 0) AS total_hours
             FROM course_records cr
             LEFT JOIN users s ON cr.student_id = s.id
             {$baseWhere}
             GROUP BY DATE_FORMAT(cr.created_at, '%Y-%m')",
            $baseParams
        );
        $markedMonths = [];
        $markedMonthYears = [];
        foreach ($monthMarkRows as $mr) {
            $ym = (string)$mr['ym'];
            if ($ym === '') {
                continue;
            }
            $markedMonths[$ym] = [
                'count' => (int)$mr['record_count'],
                'hours' => (float)$mr['total_hours'],
            ];
            $y = (int)substr($ym, 0, 4);
            if ($y > 0) {
                $markedMonthYears[$y] = true;
            }
        }

        if ($selectedDay === '' && $markedDays !== []) {
            $selectedDay = (string)max(array_keys($markedDays));
        }

        // ---- 当日分组列表 ----
        $listWhere = $baseWhere;
        $listParams = $baseParams;
        if ($selectedDay !== '') {
            $listWhere .= ' AND DATE(cr.created_at) = ?';
            $listParams[] = $selectedDay;
        }

        $total = 0;
        $dayGroups = [];
        if ($selectedDay !== '') {
            $total = $groupByTeacher
                ? (int)Db::scalar(
                    "SELECT COUNT(*) FROM (
                        SELECT DATE(cr.created_at) AS d, cr.teacher_id
                        FROM course_records cr
                        LEFT JOIN users s ON cr.student_id = s.id
                        {$listWhere}
                        GROUP BY DATE(cr.created_at), cr.teacher_id
                    ) t",
                    $listParams
                )
                : (int)Db::scalar(
                    "SELECT COUNT(*) FROM (
                        SELECT DATE(cr.created_at) AS d
                        FROM course_records cr
                        LEFT JOIN users s ON cr.student_id = s.id
                        {$listWhere}
                        GROUP BY DATE(cr.created_at)
                    ) t",
                    $listParams
                );

            if ($groupByTeacher) {
                $dayGroups = Db::select(
                    "SELECT DATE(cr.created_at) AS day,
                            cr.teacher_id,
                            u.real_name AS teacher_name,
                            u.role AS operator_role,
                            COUNT(cr.id) AS record_count,
                            COUNT(DISTINCT cr.student_id) AS student_count,
                            COALESCE(SUM(cr.hours), 0) AS total_hours
                     FROM course_records cr
                     LEFT JOIN users s ON cr.student_id = s.id
                     LEFT JOIN users u ON cr.teacher_id = u.id
                     {$listWhere}
                     GROUP BY DATE(cr.created_at), cr.teacher_id, u.real_name, u.role
                     ORDER BY teacher_name ASC",
                    $listParams
                );
            } else {
                $dayGroups = Db::select(
                    "SELECT DATE(cr.created_at) AS day,
                            MAX(cr.teacher_id) AS teacher_id,
                            COUNT(cr.id) AS record_count,
                            COUNT(DISTINCT cr.student_id) AS student_count,
                            COALESCE(SUM(cr.hours), 0) AS total_hours
                     FROM course_records cr
                     LEFT JOIN users s ON cr.student_id = s.id
                     {$listWhere}
                     GROUP BY DATE(cr.created_at)
                     ORDER BY day DESC",
                    $listParams
                );
                foreach ($dayGroups as &$g) {
                    if ($isTeacher) {
                        $g['teacher_name'] = (string)(Session::get('real_name', ''));
                        $g['teacher_id'] = $uid;
                        $g['operator_role'] = $role;
                    } elseif ($teacherId > 0) {
                        $g['teacher_id'] = $teacherId;
                        $tn = Db::first('SELECT real_name, role FROM users WHERE id = ?' . R::tenantAnd() . ' LIMIT 1', [$teacherId]);
                        $g['teacher_name'] = (string)($tn['real_name'] ?? '');
                        $g['operator_role'] = (int)($tn['role'] ?? 0);
                    } else {
                        $g['teacher_name'] = '';
                        $g['teacher_id'] = 0;
                        $g['operator_role'] = 0;
                    }
                }
                unset($g);
            }
        }

        // ---- 老师筛选下拉（管理员） ----
        $teachers = [];
        if ($isAdmin) {
            $teachers = Db::select(
                "SELECT DISTINCT u.id, u.real_name,
                        (SELECT COUNT(DISTINCT cr2.student_id) FROM course_records cr2
                         INNER JOIN users st ON cr2.student_id = st.id
                         WHERE cr2.teacher_id = u.id AND st.status = 1" . R::tenantAnd('cr2') . R::tenantAnd('st') . ") as student_count
                 FROM users u
                 WHERE u.role = ? AND u.status = 1" . R::tenantAnd('u') . '
                 ORDER BY u.real_name',
                [R::ROLE_TEACHER]
            );
        }

        // ---- 总统计（2026-12-16 校长裁定：头部三卡=节数/金额/学生数）----
        // 金额口径与消课排行/趋势课耗一致：节数 × courses.price（价目价估算）
        $totalStats = Db::first(
            "SELECT COUNT(*) as total_records, COALESCE(SUM(cr.hours), 0) as total_hours, COALESCE(SUM(cr.amount), 0) as total_amount,
                COALESCE(SUM(cr.hours * c.price), 0) as total_cost_amount, COUNT(DISTINCT cr.student_id) as total_students
             FROM course_records cr
             LEFT JOIN users s ON cr.student_id = s.id
             LEFT JOIN courses c ON c.id = cr.course_id AND c.tenant_id = cr.tenant_id
             {$baseWhere}",
            $baseParams
        ) ?? ['total_records' => 0, 'total_hours' => 0, 'total_amount' => 0, 'total_cost_amount' => 0, 'total_students' => 0];

        // ---- 课程统计 / 提成（非学生） ----
        $courseStats = [];
        $totalCommission = 0.0;
        if (!$isStudent) {
            $courseStats = Db::select(
                "SELECT c.name as course_name, c.id as course_id, COALESCE(c.commission_per_lesson, 0) as commission_per_lesson,
                        COUNT(cr.id) as record_count,
                        COALESCE(SUM(cr.hours), 0) as total_hours,
                        COALESCE(SUM(cr.amount), 0) as total_amount
                 FROM course_records cr
                 LEFT JOIN courses c ON cr.course_id = c.id
                 LEFT JOIN users s ON cr.student_id = s.id
                 {$baseWhere}
                 GROUP BY c.id, c.name, c.commission_per_lesson
                 ORDER BY total_hours DESC",
                $baseParams
            );
            if ($isTeacher || ($isAdmin && $teacherId > 0)) {
                foreach ($courseStats as $cs) {
                    $totalCommission += ((float)$cs['total_hours']) * ((float)$cs['commission_per_lesson']);
                }
            }
        }

        // ---- CSV 导出（旧 GET export=1） ----
        if ($req->query('export') === '1') {
            $exportRecords = Db::select(
                "SELECT cr.*, c.name as course_name, u.real_name as teacher_name, s.real_name as student_name, s.phone as student_phone
                 FROM course_records cr
                 LEFT JOIN courses c ON cr.course_id = c.id
                 LEFT JOIN users u ON cr.teacher_id = u.id
                 LEFT JOIN users s ON cr.student_id = s.id
                 {$baseWhere}
                 ORDER BY cr.created_at DESC",
                $baseParams
            );
            // 下载兼容加固（2026-12-16）：filename 走 RFC 5987（filename*=UTF-8''…）+ ASCII 后备，
            // 非 ASCII 裸文件名在部分浏览器/下载器会出现下载栏报错；Content-Length 显式给出，
            // 避免 chunked/未知长度在某些代理下下载失败。
            $filename = '消课记录_' . date('Y-m-d_His') . '.csv';
            $asciiName = 'course_records_' . date('Y-m-d_His') . '.csv';
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
            header('Pragma: no-cache');
            header('Expires: 0');
            $tmp = fopen('php://temp', 'r+');
            fwrite($tmp, "\xEF\xBB\xBF");
            fputcsv($tmp, ['日期', '学生姓名', '手机号', '老师', '课程', '课时', '金额', '类型']);
            foreach ($exportRecords as $r) {
                fputcsv($tmp, [
                    $r['created_at'],
                    $r['student_name'],
                    $r['student_phone'],
                    $r['teacher_name'],
                    $r['course_name'] ?: '课时充值',
                    $r['hours'],
                    $r['amount'],
                    '消课',
                ]);
            }
            rewind($tmp);
            $csv = stream_get_contents($tmp);
            fclose($tmp);
            header('Content-Length: ' . strlen($csv));
            echo $csv;
            exit;
        }

        // ---- 日历格子 ----
        $calFirstWeekday = (int)date('w', $calMonthTs); // 0=周日
        $calDaysInMonth = (int)date('t', $calMonthTs);
        $calCells = [];
        for ($i = 0; $i < $calFirstWeekday; $i++) {
            $calCells[] = null;
        }
        for ($d = 1; $d <= $calDaysInMonth; $d++) {
            $dateStr = sprintf('%s-%02d', $calMonth, $d);
            $calCells[] = [
                'day' => $d,
                'date' => $dateStr,
                'has' => isset($markedDays[$dateStr]),
                'count' => $markedDays[$dateStr]['count'] ?? 0,
                'hours' => $markedDays[$dateStr]['hours'] ?? 0,
                'selected' => ($selectedDay === $dateStr),
                'today' => ($dateStr === date('Y-m-d')),
            ];
        }
        while (count($calCells) % 7 !== 0) {
            $calCells[] = null;
        }

        $hasFilter = $teacherId > 0 || $startDate !== '' || $endDate !== '' || $studentSearch !== '' || $filterStudentId > 0;
        $filterStudentName = '';
        if ($filterStudentId > 0) {
            $fs = Db::first('SELECT real_name FROM users WHERE id = ? AND role = ?' . R::tenantAnd(), [$filterStudentId, R::ROLE_STUDENT]);
            $filterStudentName = (string)($fs['real_name'] ?? ('ID ' . $filterStudentId));
        }

        $teacherNameMap = [];
        foreach ($teachers as $t) {
            $teacherNameMap[(int)$t['id']] = $t['real_name'];
        }

        // ---- 上课达成率（2026-12-16：按报课排期口径；周/月/年切换） ----
        $statUnit = (string)$req->query('stat_unit', 'month');
        if (!in_array($statUnit, ['week', 'month', 'year'], true)) {
            $statUnit = 'month';
        }
        $attendance = R::attendanceStats(
            $statUnit,
            $isTeacher ? $uid : $teacherId,
            $isStudent ? $uid : $filterStudentId,
            $startDate,
            $endDate
        );

        $pageTitle = $isStudent ? '我的消课' : '消课记录';
        Response::html(view('course::records', [
            'pageTitle' => $pageTitle,
            'isStudent' => $isStudent,
            'canEdit' => !$isStudent,
            'isAdmin' => $isAdmin,
            'role' => $role,
            'uid' => $uid,
            'statUnit' => $statUnit,
            'attendance' => $attendance,
            'rankCourses' => $rankCourses,
            'rankTeachers' => $rankTeachers,
            'rankSummary' => $rankSummary,
            'teacherId' => $teacherId,
            'filterStudentId' => $filterStudentId,
            'filterStudentName' => $filterStudentName,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'studentSearch' => $studentSearch,
            'hasFilter' => $hasFilter,
            'teachers' => $teachers,
            'teacherNameMap' => $teacherNameMap,
            'totalStats' => $totalStats,
            'courseStats' => $courseStats,
            'totalCommission' => $totalCommission,
            'total' => $total,
            'selectedDay' => $selectedDay,
            'calMonth' => $calMonth,
            'calMonthLabel' => date('Y年n月', $calMonthTs),
            'calPrevMonth' => $calPrevMonth,
            'calNextMonth' => $calNextMonth,
            'calCells' => $calCells,
            'markedDays' => $markedDays,
            'markedMonths' => $markedMonths,
            'markedYearList' => array_map('intval', array_keys($markedMonthYears)),
            'dayGroups' => $dayGroups,
            'groupByTeacher' => $groupByTeacher,
            'listUrl' => $this->url('records'),
            // 补录该日（旧 course_record.php:648）：带上所选日期，录入页自动预填上课日期
            'addUrl' => $this->url('record-add', $selectedDay !== '' ? ['class_date' => $selectedDay] : []),
            'flash' => S::flashGet(),
        ]));
    }

    // ================= 销课录入（旧 course_record_add.php） =================

    public function recordAdd(Request $req): never
    {
        $uid = (int)Session::get('user_id', 0);
        $role = $this->role();
        $isTeacher = $role === 2;
        $isAdmin = $role === 3;
        $error = '';

        // 自定义积分档位（管理员在奖励积分弹窗设置；未设置时用默认档位）
        $pointsPresets = R::pointsPresets();
        if ($pointsPresets === []) {
            $pointsPresets = [5, 10, 15, 20];
        }

        // 补录日期预填（旧 course_record_add.php:16-20）：仅当从消课记录页「补录该日」带来
        // 严格早于今天的日期时才填；否则留空=正常消课
        $prefillDate = trim((string)$req->query('class_date', ''));
        if ($prefillDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $prefillDate) || $prefillDate >= date('Y-m-d') || $prefillDate < date('Y-m-d', strtotime('-180 days')))) {
            $prefillDate = '';
        }
        $classDate = '';

        if ($req->isPost()) {
            $studentIds = array_unique(array_map('intval', (array)$req->input('student_ids', [])));
            $courseId = (int)$req->input('course_id', 0);
            $hours = (float)$req->input('hours', 0);
            $remark = trim((string)$req->input('remark', ''));
            $selectedTeacherId = (int)$req->input('selected_teacher_id', 0);
            $pointsMap = is_array($req->input('student_points', [])) ? (array)$req->input('student_points', []) : [];
            $pointsCustomMap = is_array($req->input('student_points_custom', [])) ? (array)$req->input('student_points_custom', []) : [];

            // 补录：上课日期（旧 course_record_add.php:32-51，仅管理员可指定）。
            // 留空或选今天 = 正常消课（按当前时间）；选过去日期 = 补录
            if ($isAdmin) {
                $rawDate = trim((string)$req->input('class_date', ''));
                if ($rawDate !== '') {
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
                        $error = '上课日期格式无效';
                    } elseif ($rawDate > date('Y-m-d')) {
                        $error = '补录日期不能晚于今天';
                    } elseif ($rawDate < date('Y-m-d', strtotime('-180 days'))) {
                        $error = '仅支持补录180天内的课程';
                    } else {
                        $classDate = $rawDate;
                    }
                }
            }
            if ($classDate !== '' && $classDate < date('Y-m-d')) {
                // 仅补录过去日期时自动加【补录MM-DD】前缀，便于在明细与导出中识别；选今天不加
                $remark = '【补录' . substr($classDate, 5) . '】' . $remark;
            }

            $resolveStudentPoints = static function (int $sid) use ($pointsMap, $pointsCustomMap): int {
                $raw = (string)($pointsMap[$sid] ?? '0');
                $pts = $raw === 'custom' ? (int)($pointsCustomMap[$sid] ?? 0) : (int)$raw;
                if ($pts < 0) {
                    $pts = 0;
                } elseif ($pts > 100) {
                    $pts = 100;
                }
                return $pts;
            };

            $operatorId = $selectedTeacherId > 0 ? $selectedTeacherId : $uid;

            // 代课模式（旧 course_record_add.php:80-88）：消课记录 teacher_id 记实际代课老师
            // （operatorId 已按选中授课老师取值），学生归属 sc.teacher_id 不动；
            // 站内通知的授课老师显示代课老师姓名：
            //  - 管理员选了别的老师当代课 → 取该老师姓名；
            //  - 老师本人代课（选中老师=自己，或老师未选走隐藏字段）→ 取当前登录老师姓名；
            //  - 未勾代课 → 传空串，沿用课程绑定老师（CourseRecordService::deduct 内回退）。
            $substitute = !empty($req->input('substitute'));
            $teacherName = '';
            if ($substitute && $operatorId > 0 && $operatorId !== $uid) {
                $t = Db::first(
                    'SELECT real_name FROM users WHERE id = ?' . R::tenantAnd(),
                    [$operatorId]
                );
                $teacherName = (string)($t['real_name'] ?? '');
            } elseif ($substitute && $isTeacher) {
                $t = Db::first(
                    'SELECT real_name FROM users WHERE id = ?' . R::tenantAnd(),
                    [$uid]
                );
                $teacherName = (string)($t['real_name'] ?? '');
            }

            if ($error !== '') {
                // 补录日期校验未通过，直接落到页面显示错误（旧 course_record_add.php:80 口径）
            } elseif ($studentIds === []) {
                $error = '请选择至少一个学生';
            } elseif ($courseId <= 0) {
                $error = '请选择课程';
            } elseif ($hours <= 0) {
                $error = '请输入有效的课时数';
            } else {
                $successCount = 0;
                $failCount = 0;
                foreach ($studentIds as $sid) {
                    $result = R::deduct($sid, $hours, $courseId, $operatorId, $remark, $resolveStudentPoints($sid), $classDate, $teacherName);
                    $result['success'] ? $successCount++ : $failCount++;
                }
                $message = "操作完成：成功 {$successCount} 个";
                if ($failCount > 0) {
                    $message .= "，失败 {$failCount} 个";
                }
                S::flashSet('success', $message);
                Response::redirect($this->url('records'));
            }
        }

        // AJAX：可销课学生列表（旧 ajax_get_students）——补录模式下查重与分组按所选日期
        if ($req->query('ajax_get_students')) {
            Response::json(R::deductibleStudents(
                (int)$req->query('course_id', 0),
                (int)$req->query('teacher_id', 0),
                $uid,
                $isTeacher,
                (bool)(int)$req->query('show_all', 0),
                trim((string)$req->query('class_date', '')),
                (bool)(int)$req->query('substitute', 0)
            ));
        }

        // AJAX：销课查重（旧 ajax_check_duplicate）——补录模式按所选日期
        if ($req->query('ajax_check_duplicate')) {
            $ids = array_unique(array_filter(array_map('intval', explode(',', (string)$req->query('student_ids', '')))));
            $names = R::duplicateToday($ids, (int)$req->query('course_id', 0), trim((string)$req->query('class_date', '')));
            Response::json(['has_duplicate' => $names !== [], 'students' => $names]);
        }

        if ($isTeacher) {
            $teachers = Db::select(
                'SELECT id, real_name FROM users WHERE id = ? AND status = 1' . R::tenantAnd(),
                [$uid]
            );
        } else {
            $teachers = Db::select(
                'SELECT id, real_name FROM users WHERE role = ? AND status = 1' . R::tenantAnd() . ' ORDER BY real_name',
                [R::ROLE_TEACHER]
            );
        }

        $courses = Db::select(
            'SELECT c.*, u.real_name as teacher_name
             FROM courses c
             LEFT JOIN users u ON c.teacher_id = u.id
             WHERE c.status = 1' . R::tenantAnd('c') . '
             ORDER BY c.name'
        );

        // 授课老师默认选中（旧 course_record_add.php:449-455）：URL 显式指定 teacher_id 优先，
        // 否则取所选课程的归属老师；无课程时退到第一位老师。删除「全部老师」后保证提交时必有具体老师。
        $selectedCourseId = (int)$req->query('course_id', 0);
        $defaultTeacherId = 0;
        foreach ($courses as $c) {
            if ($selectedCourseId === (int)$c['id']) {
                $defaultTeacherId = (int)($c['teacher_id'] ?? 0);
                break;
            }
        }
        $viewSelectedTeacherId = (int)$req->query('teacher_id', 0) ?: $defaultTeacherId;
        if ($viewSelectedTeacherId <= 0 && $teachers !== []) {
            $viewSelectedTeacherId = (int)$teachers[0]['id'];
        }
        if ($req->isPost() && (int)$req->input('selected_teacher_id', 0) > 0) {
            $viewSelectedTeacherId = (int)$req->input('selected_teacher_id', 0);
        }

        Response::html(view('course::record_add', [
            'error' => $error,
            'pointsPresets' => $pointsPresets,
            'isAdmin' => $isAdmin,
            'uid' => $uid,
            'teachers' => $teachers,
            'courses' => $courses,
            'selectedTeacherId' => $viewSelectedTeacherId,
            'selectedCourseId' => $selectedCourseId,
            'classDate' => $classDate,
            'classDatePrefill' => $prefillDate,
            'actionUrl' => $this->url('record-add'),
            'ajaxStudentsUrl' => $this->url('record-add', ['ajax_get_students' => 1]),
            'ajaxDuplicateUrl' => $this->url('record-add', ['ajax_check_duplicate' => 1]),
        ]));
    }

    // ================= 学生充值（旧 course_recharge.php） =================

    public function recharge(Request $req): never
    {
        $uid = (int)Session::get('user_id', 0);
        $error = '';
        $successMessage = '';
        $successDetail = [];

        $studentId = (int)$req->query('student_id', 0);
        $keyword = trim((string)$req->query('keyword', ''));
        $page = $req->page();
        $perPage = 5;
        $offset = ($page - 1) * $perPage;

        $kwParams = [R::ROLE_STUDENT];
        $keywordSql = $keyword !== '' ? ' AND ' . R::keywordSql($keyword, $kwParams) : '';
        $totalStudents = (int)Db::scalar(
            "SELECT COUNT(*) FROM users WHERE role = ? AND status = 1 AND LEFT(username, 3) <> 'wx_'" . R::tenantAnd() . $keywordSql,
            $kwParams
        );
        $students = Db::select(
            "SELECT id, real_name, phone, total_lessons, used_lessons
             FROM users
             WHERE role = ? AND status = 1 AND LEFT(username, 3) <> 'wx_'" . R::tenantAnd() . $keywordSql . "
             ORDER BY real_name
             LIMIT {$offset}, {$perPage}",
            $kwParams
        );

        $selectedStudent = null;
        if ($studentId > 0) {
            $selectedStudent = Db::first(
                'SELECT id, real_name, phone, total_lessons, used_lessons FROM users WHERE id = ? AND role = ? AND status = 1' . R::tenantAnd(),
                [$studentId, R::ROLE_STUDENT]
            );
            // 从访客转入时，确保出现在当前列表顶部便于打开充值弹窗
            if ($selectedStudent) {
                $found = false;
                foreach ($students as $s) {
                    if ((int)$s['id'] === (int)$selectedStudent['id']) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    array_unshift($students, $selectedStudent);
                }
            }
        }

        $courses = Db::select(
            "SELECT c.*, u.real_name as teacher_name,
                    CASE
                        WHEN c.course_type = 2 THEN c.package_price / c.total_lessons
                        ELSE c.price
                    END as unit_price
             FROM courses c
             LEFT JOIN users u ON c.teacher_id = u.id
             WHERE c.status = 1" . R::tenantAnd('c') . '
             ORDER BY c.name'
        );
        $renewalPackages = Db::select(
            "SELECT rp.*, c.name as course_name, c.total_lessons as course_total_lessons,
                    CASE
                        WHEN c.course_type = 2 THEN c.package_price / c.total_lessons
                        ELSE c.price
                    END as course_unit_price
             FROM renewal_packages rp
             LEFT JOIN courses c ON rp.course_id = c.id
             WHERE rp.status = 1" . R::tenantAnd('rp') . '
             ORDER BY rp.created_at DESC'
        );
        $teachers = Db::select(
            'SELECT id, real_name FROM users WHERE role = ? AND status = 1' . R::tenantAnd() . ' ORDER BY real_name',
            [R::ROLE_TEACHER]
        );

        if ($req->isPost()) {
            $postStudentId = (int)$req->input('student_id', 0);
            $courseId = (int)$req->input('course_id', 0);
            $hours = (float)$req->input('hours', 0);
            $amount = (float)$req->input('amount', 0);
            $materialFee = (float)$req->input('material_fee', 0);
            $teacherId = (int)$req->input('teacher_id', 0);
            $renewalPackageId = (int)$req->input('renewal_package_id', 0);
            $remark = trim((string)$req->input('remark', ''));

            if ($postStudentId <= 0) {
                $error = '请选择学生';
            } elseif ($courseId <= 0) {
                $error = '请选择课程';
            } elseif ($hours <= 0) {
                $error = '请输入有效的课时数';
            } elseif ($hours > 999) {
                $error = '单次充值课时不能超过999节';
            } elseif ($teacherId <= 0) {
                $error = '请选择授课老师';
            } else {
                $course = Db::first('SELECT * FROM courses WHERE id = ? AND status = 1' . R::tenantAnd(), [$courseId]);
                if (!$course) {
                    $error = '课程不存在';
                } else {
                    $built = R::buildRechargeRemark($course, $hours, $amount, $materialFee, $renewalPackageId, $remark);
                    $payable = $built['payable'];
                    $fullRemark = $built['remark'];
                    $detailUnitPrice = $built['detailUnitPrice'];
                    $isPkg = $built['isPkg'];
                    $pkg = $built['pkg'];

                    // 实付金额以管理员填写为准（免费/赠课可填 0；异常负数回退应付）
                    if ($amount < 0) {
                        $amount = $payable;
                    }

                    $result = MessageService::grantCourseHours([
                        'student_id' => $postStudentId,
                        'course_id' => $courseId,
                        'hours' => $hours,
                        'amount' => $amount,
                        'teacher_id' => $teacherId,
                        'operator_id' => $uid,
                        'remark' => $fullRemark,
                        'course_name' => (string)$course['name'],
                        'notify_student' => true,
                        'notify_teacher' => true,
                    ]);
                    // 微信访客转正（旧 grantCourseHours 的 promote_wx_guest，新框架显式调用）
                    try {
                        \MiniProgramService::promoteWxGuestToFormalIfNeeded($postStudentId);
                    } catch (\Throwable $e) {
                        // 静默（旧版同款容错）
                    }
                    if (empty($result['ok'])) {
                        $error = (string)($result['message'] ?? '充值失败');
                    } else {
                        $successMessage = '学生 ' . ($result['student_name'] ?? '') . ' 充值成功，课时已到账';
                        $successDetail = [
                            '内容' => $isPkg ? ('续费包「' . $pkg['name'] . '」· ' . $course['name']) : $course['name'],
                            '课时' => rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.') . ' 节',
                            '单价' => '¥' . number_format($detailUnitPrice, 2) . '/节' . ($isPkg ? '（包价折算）' : ''),
                            '教材费' => '¥' . number_format($materialFee, 2),
                            '应付' => '¥' . number_format($payable, 2),
                            '实付' => '¥' . number_format($amount, 2),
                        ];
                    }
                }
            }
        }

        Response::html(view('course::recharge', [
            'error' => $error,
            'successMessage' => $successMessage,
            'successDetail' => $successDetail,
            'keyword' => $keyword,
            'page' => $page,
            'perPage' => $perPage,
            'totalStudents' => $totalStudents,
            'students' => $students,
            'selectedStudent' => $selectedStudent,
            'selectedStudentId' => $studentId,
            'courses' => $courses,
            'renewalPackages' => $renewalPackages,
            'teachers' => $teachers,
            'searchUrl' => $this->url('recharge'),
            'postUrl' => $this->url('recharge'),
            'pageUrlBase' => $this->url('recharge', ['keyword' => $keyword]),
        ]));
    }

    // ================= 课时备份（旧 hour_backup.php） =================

    /** 授课机构 slug（签名里绑定，换机构链接即失效） */
    private static function hbTenantSlug(): string
    {
        $s = trim((string)TenantResolver::slug());
        return $s !== '' ? $s : trim((string)Session::get('tenant_slug', ''));
    }

    /** 导出链接的短期签名（旧 hb_sig_build：uid|tenant_slug|exp 的 HMAC sha256 截 32 位，TTL 30min） */
    private static function hbSigBuild(int $userId, int $ttl = 1800): string
    {
        $exp = time() + $ttl;
        $mac = substr(hash_hmac('sha256', $userId . '|' . self::hbTenantSlug() . '|' . $exp, (string)ENCRYPTION_KEY), 0, 32);
        return $userId . '.' . $exp . '.' . $mac;
    }

    /** 校验签名，返回 user_id；无效返回 0（旧 hb_sig_verify） */
    private static function hbSigVerify(string $sig): int
    {
        $parts = explode('.', $sig);
        if (count($parts) !== 3) {
            return 0;
        }
        [$uid, $exp, $mac] = $parts;
        if (!ctype_digit($uid) || !ctype_digit($exp) || (int)$exp < time()) {
            return 0;
        }
        $want = substr(hash_hmac('sha256', (int)$uid . '|' . self::hbTenantSlug() . '|' . (int)$exp, (string)ENCRYPTION_KEY), 0, 32);
        return hash_equals($want, $mac) ? (int)$uid : 0;
    }

    /** 签名带过来的下载请求：输出纯文本错误，避免整个后台框架套在文件响应里（旧 hb_sig_deny） */
    private static function hbSigDeny(string $msg): never
    {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo $msg;
        exit;
    }

    public function hourBackup(Request $req): never
    {
        $exportType = strtolower(trim((string)$req->query('export', '')));
        $isExport = in_array($exportType, ['xlsx', 'csv'], true);
        $isPreview = (string)$req->query('preview', '') === '1';

        // 正常会话优先；没有会话但带了有效签名（微信跳浏览器场景）时按签名里的用户放行
        $hbUser = null;
        $hbIsTeacher = false;
        if ((int)Session::get('user_id', 0) > 0) {
            $role = $this->role();
            if (!in_array($role, [R::ROLE_TEACHER, R::ROLE_ADMIN], true)) {
                Response::redirect(TenantResolver::url('portal/home'));
            }
            $hbUser = Db::first(
                'SELECT id, username, real_name, role FROM users WHERE id = ? AND status != -1 LIMIT 1',
                [(int)Session::get('user_id', 0)]
            );
            if (!$hbUser) {
                Response::redirect(TenantResolver::url('portal/home'));
            }
            $hbIsTeacher = $role === R::ROLE_TEACHER;
        } else {
            $sigUid = self::hbSigVerify(trim((string)$req->query('sig', '')));
            if ($sigUid > 0 && !$isExport) {
                self::hbSigDeny('该链接只能用于下载导出文件，请回到「课时备份」页面操作。');
            }
            if ($sigUid <= 0) {
                self::hbSigDeny('下载链接已过期，请回到「课时备份」页面重新点「导出 Excel」。');
            }
            $hbRow = Db::first(
                'SELECT id, username, real_name, role FROM users WHERE id = ? AND status != -1 LIMIT 1',
                [$sigUid]
            );
            if (!$hbRow || !in_array((int)$hbRow['role'], [R::ROLE_TEACHER, R::ROLE_ADMIN], true)) {
                self::hbSigDeny('下载链接无效，请回到「课时备份」页面重新操作。');
            }
            $hbUser = $hbRow;
            $hbIsTeacher = ((int)$hbRow['role'] === R::ROLE_TEACHER);
        }
        $uid = (int)$hbUser['id'];

        // ① 学生范围：老师只看自己名下，管理员看全机构（沿用学生列表的隔离口径；旧 sqlScopeAnd = 租户 + 校区）
        $studentWhere = "WHERE u.role = ? AND u.status != -1 AND LEFT(u.username, 3) <> 'wx_'" . R::tenantAnd('u');
        $studentParams = [R::ROLE_STUDENT];
        $cid = (int)Session::get('campus_id', 0);
        if ($cid > 0) {
            $studentWhere .= ' AND u.campus_id = ' . $cid;
        }
        if ($hbIsTeacher) {
            $studentWhere .= ' AND EXISTS (SELECT 1 FROM student_courses sc WHERE sc.student_id = u.id AND sc.teacher_id = ?)';
            $studentParams[] = $uid;
        }
        $students = Db::select(
            "SELECT u.id, u.real_name FROM users u {$studentWhere} ORDER BY u.real_name",
            $studentParams
        );

        // ②③ 课时汇总 + 上课日期（口径与旧 hour_backup.php / getStudentHourBreakdown 一致）
        $rows = R::hourBackupRows($students);

        $sumTotal = 0.0;
        $sumUsed = 0.0;
        $sumRemain = 0.0;
        foreach ($rows as $r) {
            $sumTotal += $r['total'];
            $sumUsed += $r['used'];
            $sumRemain += $r['remain'];
        }

        $schoolName = R::schoolName();
        $statsText = '共 ' . count($rows) . ' 人　合计 ' . R::backupNum($sumTotal) . ' 节　' . date('Y.m.d');

        // 最多上过几天课 → 导出时每个日期单独占一列
        $maxDates = 0;
        foreach ($rows as $r) {
            $maxDates = max($maxDates, count($r['dates']));
        }

        // ⑤ 导出 Excel（.xlsx）/ CSV
        if ($isExport) {
            $fileBase = '课时备份_' . date('Ymd_His');
            $sheetRows = [];
            foreach ($rows as $r) {
                // 课时数与打印版保持一致：73（主课+赠课）
                $hourText = R::backupNum($r['total']) . '（' . R::backupNum($r['main']) . '+' . R::backupNum($r['gift']) . '）';
                $line = [$r['name'], $hourText];
                foreach ($r['dates'] as $d) {
                    $line[] = $d;
                }
                // 补齐空单元格，保证右侧也有边框，整张表是个完整的格子
                for ($i = count($r['dates']); $i < $maxDates; $i++) {
                    $line[] = '';
                }
                $sheetRows[] = $line;
            }
            $headCols = array_merge(['学生姓名', '课时数', '上课时间'], array_fill(0, max(0, $maxDates - 1), ''));

            if ($exportType === 'csv') {
                // 兼容旧的 CSV 链接
                $filename = $fileBase . '.csv';
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
                header('Cache-Control: no-store');
                $output = fopen('php://output', 'w');
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, $headCols);
                foreach ($sheetRows as $sr) {
                    fputcsv($output, $sr);
                }
                fclose($output);
                exit;
            }

            require_once __DIR__ . '/../SimpleXlsx.php';
            $lastCol = 2 + max(1, $maxDates);
            $bin = \SimpleXlsx::build('课时备份', $headCols, $sheetRows, array_merge([14, 15], array_fill(0, max(1, $maxDates), 9.5)), [
                'grid' => true,
                'merges' => $maxDates >= 2 ? ['C1:' . \SimpleXlsx::colName($lastCol) . '1'] : [],
                'textCols' => range(3, $lastCol), // 日期按文本写，10.10 不会被吞成 10.1
            ]);
            \SimpleXlsx::output($bin, $fileBase . '.xlsx');
        }

        $previewUrl = $this->url('hour-backup', ['preview' => '1']);
        // 带签名：微信里点下载会跳系统浏览器，那边没有登录态，靠这个签名直接出文件
        $exportUrl = $this->url('hour-backup', ['export' => 'xlsx', 'sig' => self::hbSigBuild($uid)]);

        // ⑥ 预览页：独立输出一张 A4 横向纸，可直接打印
        if ($isPreview) {
            Response::html(view('course::hour_backup_preview', [
                'rows' => $rows,
                'schoolName' => $schoolName,
                'statsText' => $statsText,
                'exportUrl' => $exportUrl,
            ]));
        }

        Response::html(view('course::hour_backup', [
            'rows' => $rows,
            'sumTotal' => $sumTotal,
            'schoolName' => $schoolName,
            'statsText' => $statsText,
            'previewUrl' => $previewUrl,
            'exportUrl' => $exportUrl,
            'inMp' => \Plugin\mp\MpWebView::isMp(),
        ]));
    }
}
