<?php
declare(strict_types=1);

namespace Plugin\mc\controllers;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\mc\McService as S;

/** 人工核销：任务列表/编辑/记分表格 + AJAX 四契约（D7 仅角色守卫，无功能码）。 */
final class McController
{
    private function url(string $path = '', array $params = []): string
    {
        return TenantResolver::url('mc' . ($path === '' ? '' : '/' . $path), $params);
    }

    /** 多校区（阶段5）：任务级守卫——仅管理员分校视角拦截，老师/总校放行 */
    private function guardTask(int $taskId): void
    {
        if ($taskId > 0 && \Plugin\system\CampusScope::isAdminView()) {
            \Plugin\system\CampusScope::guard('mc_tasks', $taskId);
        }
    }

    /** 学生候选下拉：分校管理员仅见本校学生（老师不参与校区模型） */
    private function studentOptions(): array
    {
        return Db::select(
            'SELECT id, real_name, username FROM users WHERE role = 1 AND status = 1 AND tenant_id = ?'
            . (\Plugin\system\CampusScope::isAdminView() ? \Plugin\system\CampusScope::and() : '')
            . ' ORDER BY id',
            [TenantResolver::id()]
        );
    }

    public function index(Request $req): never
    {
        S::ensureTables();
        Response::html(view('mc::list', ['rows' => S::tasks()]));
    }

    public function editForm(Request $req, string $id = ''): never
    {
        S::ensureTables();
        $taskId = (int)$id;
        $task = $taskId > 0 ? S::task($taskId) : null;
        if ($taskId > 0 && $task === null) {
            Response::redirect($this->url());
        }
        $this->guardTask($taskId);
        $values = $task ?? [
            'name' => '', 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+6 days')),
            'day_score' => 1.0, 'remark' => '', 'rest_dates' => '[]', 'notify_student' => 1,
        ];
        $rest = S::restDates($values);
        Response::html(view('mc::edit', [
            'task' => $task,
            'errors' => [],
            'values' => array_merge($values, ['rest_dates' => $rest]),
            'students' => $this->studentOptions(),
            'members' => $taskId > 0 ? S::members($taskId) : [],
            'action' => $this->url($taskId > 0 ? 'edit/' . $taskId : 'edit'),
        ]));
    }

    public function save(Request $req, string $id = ''): never
    {
        S::ensureTables();
        $taskId = (int)$id;
        $task = $taskId > 0 ? S::task($taskId) : null;
        if ($taskId > 0 && $task === null) {
            Response::redirect($this->url());
        }
        $this->guardTask($taskId);
        $post = [
            'name' => (string)$req->input('name', ''),
            'start_date' => (string)$req->input('start_date', ''),
            'end_date' => (string)$req->input('end_date', ''),
            'day_score' => (float)$req->input('day_score', 1),
            'remark' => (string)$req->input('remark', ''),
            'rest_dates' => is_array($req->input('rest_dates', [])) ? $req->input('rest_dates') : [],
            'notify_student' => $req->input('notify_student', 0),
        ];
        $result = S::saveTask($taskId > 0 ? $taskId : null, $post, (int)Auth::user()['id']);
        if (isset($result['errors'])) {
            $values = $post + ['id' => $taskId, 'rest_dates' => $post['rest_dates']];
            Response::html(view('mc::edit', [
                'task' => $task, 'errors' => $result['errors'], 'values' => $values,
                'students' => $this->studentOptions(),
                'members' => $taskId > 0 ? S::members($taskId) : [],
                'action' => $this->url($taskId > 0 ? 'edit/' . $taskId : 'edit'),
            ]));
        }
        $savedId = (int)$result['task_id'];
        $memberIds = $req->input('member_ids', []);
        S::saveMembers($savedId, is_array($memberIds) ? $memberIds : []);
        Response::redirect($this->url('view/' . $savedId));
    }

    public function view(Request $req, string $id): never
    {
        S::ensureTables();
        $taskId = (int)$id;
        $sheet = S::sheet($taskId);
        if ($sheet['task'] === null) {
            Response::redirect($this->url());
        }
        $this->guardTask($taskId);
        Response::html(view('mc::view', $sheet + [
            'ajaxUrl' => $this->url('ajax'),
            'csrf' => Csrf::token(),
        ]));
    }

    /** 旧 mc_list.php POST do=end；本批做 POST + CSRF（旧也走全局 csrfProtect） */
    public function end(Request $req, string $id): never
    {
        S::ensureTables();
        if (S::task((int)$id) !== null) {
            $this->guardTask((int)$id);
            S::endTask((int)$id);
        }
        Response::redirect($this->url());
    }

    /** 旧 mc_ajax：4 个 act，JSON 响应（Content-Type: application/json; charset=utf-8） */
    public function ajax(Request $req): never
    {
        S::ensureTables();
        $act = (string)$req->input('act', '');
        $taskId = (int)$req->input('task_id', 0);
        $this->guardTask($taskId);
        $data = S::ajax($act, $taskId, [
            'member_id' => $req->input('member_id', 0),
            'date' => $req->input('date', ''),
            'score' => $req->input('score', 0),
            'makeup' => $req->input('makeup', 0),
            'notify' => $req->input('notify', 0),
        ], (int)Auth::user()['id']);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
