<?php
declare(strict_types=1);

namespace Plugin\checkin\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\checkin\CheckinService;
use Plugin\course\CourseStudentService;


/** 打卡任务与记录：教务管理 + 学生打卡 + P11d 对账侧。 */
final class CheckinController
{
    private function url(string $path = '', array $params = []): string
    {
        return TenantResolver::url('checkin' . ($path === '' ? '' : '/' . $path), $params);
    }

    public function index(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $where = 't.tenant_id = ?';
        $params = [$tenantId];
        if (Auth::hasRole(2)) {
            $where .= ' AND (t.creator_id = ? OR t.creator_id = 0)';
            $params[] = Auth::user()['id'];
        }
        $rows = Db::select(
            "SELECT t.*, (SELECT COUNT(*) FROM checkin_records r
                          WHERE r.task_id = t.id AND r.tenant_id = t.tenant_id) AS record_count
             FROM checkin_tasks t WHERE {$where} ORDER BY t.status DESC, t.id DESC",
            $params
        );
        foreach ($rows as &$row) {
            $row['student_count'] = count($this->participants($row));
        }
        unset($row);
        Response::html(view('checkin::tasks', ['rows' => $rows]));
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
        $task = $this->find($id);
        if ($task === null) {
            Response::notFound('任务不存在');
        }
        $this->form($task, $req, []);
    }

    public function update(Request $req, string $id): never
    {
        $task = $this->find($id);
        if ($task === null) {
            Response::notFound('任务不存在');
        }
        $this->save($task, $req);
    }

    public function delete(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        Db::execute('DELETE FROM checkin_records WHERE task_id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        Db::execute('DELETE FROM checkin_tasks WHERE id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        Response::redirect($this->url());
    }

    public function endTask(Request $req, string $id): never
    {
        Db::update('checkin_tasks', ['status' => 0], 'id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url());
    }

    /** DF-007：旧 checkin_task_list.php:14-23 每行「允许学员补卡」开关（POST toggle_makeup）。
     * 存储沿用旧/新一致的 checkin_tasks.allow_makeup 列（schema-clean.sql:82，缺省 1），
     * 学员端由 CheckinService::addRecord:293 读取拦截。守卫对齐旧 :17：管理员或任务创建者。 */
    public function toggleMakeup(Request $req, string $id): never
    {
        $task = $this->find($id);
        if ($task !== null && (Auth::hasRole(3) || (int)$task['creator_id'] === (int)Auth::user()['id'])) {
            $allow = !empty($req->input('allow_makeup')) ? 1 : 0;
            Db::update('checkin_tasks', ['allow_makeup' => $allow], 'id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
            CourseStudentService::flashSet('success', $allow ? '已允许学员补卡' : '已禁止学员补卡，学员端不再显示补卡入口');
        }
        Response::redirect($this->url());
    }

    public function records(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $task = $this->find($id);
        if ($task === null) {
            Response::notFound('任务不存在');
        }
        $rows = Db::select(
            'SELECT r.*, u.real_name AS student_name FROM checkin_records r
             LEFT JOIN users u ON u.id = r.student_id
             WHERE r.task_id = ? AND r.tenant_id = ? ORDER BY r.checkin_date DESC, r.id DESC',
            [(int)$id, $tenantId]
        );
        Response::html(view('checkin::records', ['task' => $task, 'rows' => $rows]));
    }

    public function reviewForm(Request $req, string $id): never
    {
        $row = $this->record($id);
        if ($row === null) {
            Response::notFound('打卡记录不存在');
        }
        Response::html(view('checkin::review', ['record' => $row]));
    }

    public function review(Request $req, string $id): never
    {
        $record = $this->record($id);
        if ($record === null) {
            Response::notFound('打卡记录不存在');
        }
        $rating = (int)$req->input('rating', 0);
        $score = max(0, min(100, (int)$req->input('score', 0)));
        Db::update('checkin_records', [
            'rating'     => $rating,
            'score'      => $score,
            'comment'    => trim((string)$req->input('comment', '')),
            'comment_by' => Auth::user()['id'],
            'comment_at' => date('Y-m-d H:i:s'),
        ], 'id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url('records/' . $record['task_id']));
    }

    public function mine(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $myId = Auth::user()['id'];
        $tasks = Db::select('SELECT * FROM checkin_tasks WHERE tenant_id = ? ORDER BY id DESC', [$tenantId]);
        $mine = [];
        foreach ($tasks as $task) {
            if (!in_array($myId, $this->participants($task), true)) {
                continue;
            }
            $task['my_count'] = (int)Db::scalar(
                'SELECT COUNT(*) FROM checkin_records WHERE task_id = ? AND student_id = ? AND tenant_id = ?',
                [(int)$task['id'], $myId, $tenantId]
            );
            $mine[] = $task;
        }
        Response::html(view('checkin::mine', ['rows' => $mine]));
    }

    public function checkinForm(Request $req, string $id): never
    {
        $task = $this->find($id);
        if ($task === null || !in_array(Auth::user()['id'], $this->participants($task), true)) {
            Response::notFound('任务不存在或未参与');
        }
        Response::html(view('checkin::checkin_form', ['task' => $task, 'errors' => []]));
    }

    public function checkin(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $task = $this->find($id);
        if ($task === null || !in_array(Auth::user()['id'], $this->participants($task), true)) {
            Response::notFound('任务不存在或未参与');
        }
        $date = trim((string)$req->input('checkin_date', date('Y-m-d')));
        $errors = [];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors[] = '打卡日期格式不正确';
        } elseif ($date < $task['start_date'] || $date > $task['end_date']) {
            $errors[] = '打卡日期必须在任务期内';
        } elseif (in_array($date, $this->restDates($task), true)) {
            $errors[] = '该日期是休息日';
        }
        if ((int)$task['status'] !== 1 || $task['end_date'] < date('Y-m-d')) {
            $errors[] = '任务已结束，不能打卡';
        }
        if (trim((string)$req->input('content', '')) === '') {
            $errors[] = '打卡内容不能为空';
        }
        $exists = Db::scalar(
            'SELECT COUNT(*) FROM checkin_records WHERE task_id = ? AND student_id = ? AND checkin_date = ? AND tenant_id = ?',
            [(int)$id, Auth::user()['id'], $date, $tenantId]
        );
        if ($exists) {
            $errors[] = '该日期已打卡';
        }
        if ($errors !== []) {
            Response::html(view('checkin::checkin_form', ['task' => $task, 'errors' => $errors]));
        }
        Db::insert('checkin_records', [
            'task_id'    => (int)$id,
            'student_id' => Auth::user()['id'],
            'checkin_date' => $date,
            'content'    => trim((string)$req->input('content', '')),
            'image_path' => trim((string)$req->input('image_path', '')),
            'tenant_id'  => $tenantId,
            'campus_id'  => 0,
        ]);
        Response::redirect($this->url('mine'));
    }

    private function find(string $id): ?array
    {
        return Db::first('SELECT * FROM checkin_tasks WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
    }

    private function record(string $id): ?array
    {
        return Db::first(
            'SELECT r.*, u.real_name AS student_name FROM checkin_records r
             LEFT JOIN users u ON u.id = r.student_id
             WHERE r.id = ? AND r.tenant_id = ?',
            [(int)$id, TenantResolver::id()]
        );
    }

    private function participants(array $task): array
    {
        $decoded = json_decode((string)($task['participant_students'] ?? ''), true);
        return is_array($decoded) ? array_values(array_map('intval', $decoded)) : [];
    }

    private function restDates(array $task): array
    {
        $decoded = json_decode((string)($task['rest_dates'] ?? ''), true);
        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    private function form(?array $task, Request $req, array $errors): never
    {
        $participants = $task ? implode(',', $this->participants($task)) : '';
        $pRaw = $req->input('participants', $participants);
        $pText = is_array($pRaw) ? implode(',', array_map('intval', $pRaw)) : (string)$pRaw;
        Response::html(view('checkin::task_form', [
            'task' => $task,
            'errors' => $errors,
            'values' => [
                'title' => (string)$req->input('title', $task['title'] ?? ''),
                'description' => (string)$req->input('description', $task['description'] ?? ''),
                'days' => (int)$req->input('days', $task['days'] ?? 7),
                'start_date' => (string)$req->input('start_date', $task['start_date'] ?? date('Y-m-d')),
                'end_date' => (string)$req->input('end_date', $task['end_date'] ?? date('Y-m-d', strtotime('+6 days'))),
                'participants' => $pText,
                'cover_image' => (string)$req->input('cover_image', $task['cover_image'] ?? ''),
                'example_video' => (string)$req->input('example_video', $task['example_video'] ?? ''),
            ],
            'students' => Db::select(
                'SELECT id, real_name, username FROM users WHERE role = 1 AND status = 1 AND tenant_id = ? ORDER BY id',
                [TenantResolver::id()]
            ),
            'action' => $this->url($task === null ? 'create' : 'edit/' . $task['id']),
        ]));
    }

    private function save(?array $task, Request $req): never
    {
        $tenantId = TenantResolver::id();
        $start = (string)$req->input('start_date', '');
        $end = (string)$req->input('end_date', '');
        $pRaw = $req->input('participants', '');
        $ids = array_values(array_filter(array_map('intval', is_array($pRaw) ? $pRaw : explode(',', (string)$pRaw))));
        $errors = [];
        if (trim((string)$req->input('title', '')) === '') {
            $errors[] = '任务标题不能为空';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            $errors[] = '请填写有效的起止日期';
        } elseif ($end < $start) {
            $errors[] = '结束日期不能早于开始日期';
        }
        if ($ids === []) {
            $errors[] = '请至少选择一名参与学生';
        }
        if ($errors !== []) {
            $this->form($task, $req, $errors);
        }

        $data = [
            'title' => trim((string)$req->input('title', '')),
            'description' => trim((string)$req->input('description', '')),
            'days' => max(1, (int)$req->input('days', 7)),
            'start_date' => $start,
            'end_date' => $end,
            'participant_students' => json_encode($ids),
            'cover_image' => trim((string)$req->input('cover_image', '')),
            'example_video' => trim((string)$req->input('example_video', '')),
        ];
        if ($task === null) {
            Db::insert('checkin_tasks', $data + [
                'creator_id' => Auth::user()['id'],
                'status' => 1,
                'rest_dates' => '[]',
                'tenant_id' => $tenantId,
                'campus_id' => 0,
            ]);
        } else {
            Db::update('checkin_tasks', $data, 'id = ? AND tenant_id = ?', [(int)$task['id'], $tenantId]);
        }
        Response::redirect($this->url());
    }

    // ==================== P11d 补缺 ====================

    /** D1：教师查看指定学生的打卡记录 + 缺卡矩阵 + 点评副作用链 */
    public function studentRecords(Request $req, string $id): never
    {
        $taskId = (int)$req->query('task_id', 0);
        $studentId = (int)($id ?: $req->query('student_id', 0));
        $task = CheckinService::findTask($taskId);
        $student = Db::first('SELECT id, real_name FROM users WHERE id = ? AND tenant_id = ?', [$studentId, TenantResolver::id()]);
        // DF-008：旧 checkin_student_records.php:20-33 无匹配任务/学生时 setFlash + 302 回列表/详情，不 404
        if ($task === null) {
            CourseStudentService::flashSet('error', '打卡任务不存在或已被删除');
            Response::redirect($this->url());
        }
        if ($student === null) {
            CourseStudentService::flashSet('error', '学生不存在或已被删除');
            Response::redirect($this->url('detail/' . $taskId));
        }
        // 教师越权校验（管理员 role 3 放行）
        if (!Auth::hasRole(3) && !CheckinService::teacherCanView($studentId, (int)Auth::user()['id'])) {
            Response::html('无权访问', 403);
        }
        $errors = [];
        if ($req->method === 'POST') {
            $recordId = (int)$req->input('record_id', 0);
            if (CheckinService::review(
                $recordId,
                (int)$req->input('rating', 1),
                (int)$req->input('score', 0),
                (string)$req->input('comment', ''),
                (int)Auth::user()['id']
            )) {
                CourseStudentService::flashSet('success', '点评已保存');
            } else {
                $errors[] = '打卡记录不存在';
            }
        }
        $data = CheckinService::studentRecords($taskId, $studentId);
        $dates = CheckinService::allDates($task, $data['rows']);
        $have = [];
        foreach ($data['rows'] as $r) {
            $have[(string)$r['checkin_date']] = $r;
        }
        Response::html(view('checkin::student_records', [
            'task' => $task, 'student' => $student, 'rows' => $data['rows'],
            'total_score' => $data['total_score'], 'dates' => $dates, 'have' => $have,
            'errors' => $errors,
        ]));
    }

    /** 任务学生视图（进行中/历史分组 + 我的打卡数） */
    public function taskStudent(Request $req): never
    {
        $data = CheckinService::studentTasks((int)Auth::user()['id']);
        Response::html(view('checkin::task_student', $data));
    }

    /** D1：对账页（十字段聚合 + 名单合并 + 基准日 + 催打卡） */
    public function detail(Request $req, string $id): never
    {
        $task = CheckinService::findTask((int)$id);
        if ($task === null) {
            Response::notFound('任务不存在');
        }
        $teacherId = Auth::hasRole(3) ? 0 : (int)Auth::user()['id'];
        $statDate = CheckinService::statDate($task);
        $rows = CheckinService::reconciliation((int)$id, $teacherId, $statDate ?? date('Y-m-d'));
        $roster = CheckinService::mergeRoster($task, $rows);
        Response::html(view('checkin::detail', [
            'task' => $task, 'rows' => $roster, 'statDate' => $statDate,
            'filter' => (string)$req->query('filter', 'all'),
        ]));
    }

    public function notifyUnchecked(Request $req, string $id): never
    {
        $sent = CheckinService::notifyUnchecked((int)$id, (int)Auth::user()['id']);
        CourseStudentService::flashSet('success', "已发送 {$sent} 条打卡提醒");
        Response::redirect($this->url('detail/' . $id));
    }

    /** D4：学生编辑打卡（多图 + 内容） */
    public function recordEditForm(Request $req, string $id): never
    {
        $record = Db::first(
            'SELECT r.*, t.title AS task_title FROM checkin_records r
             LEFT JOIN checkin_tasks t ON t.id = r.task_id
             WHERE r.id = ? AND r.student_id = ? AND r.tenant_id = ?',
            [(int)$id, Auth::user()['id'], TenantResolver::id()]
        );
        if ($record === null) {
            Response::notFound('打卡记录不存在');
        }
        Response::html(view('checkin::record_edit', ['record' => $record, 'errors' => []]));
    }

    public function recordEdit(Request $req, string $id): never
    {
        $images = [
            (string)$req->input('image_path', ''),
            (string)$req->input('image_path2', ''),
            (string)$req->input('image_path3', ''),
        ];
        $result = CheckinService::editRecord(
            (int)$id, (int)Auth::user()['id'],
            (string)$req->input('content', ''), $images
        );
        if ($result !== []) {
            $record = CheckinService::findRecord((int)$id) ?? [];
            Response::html(view('checkin::record_edit', ['record' => $record, 'errors' => $result['errors']]));
        }
        CourseStudentService::flashSet('success', '打卡已更新');
        Response::redirect($this->url('mine'));
    }

    public function recordDelete(Request $req, string $id): never
    {
        CheckinService::deleteRecord((int)$id, (int)Auth::user()['id']);
        CourseStudentService::flashSet('success', '打卡已删除');
        Response::redirect($this->url('mine'));
    }
}
