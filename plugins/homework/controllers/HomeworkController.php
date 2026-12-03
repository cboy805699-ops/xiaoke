<?php
declare(strict_types=1);

namespace Plugin\homework\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\homework\HomeworkService;

/** 作业提交与点评：教务端列表/点评/删除，学生端每日提交。 */
final class HomeworkController
{
    private function url(string $path = ''): string
    {
        return TenantResolver::url('homework' . ($path === '' ? '' : '/' . $path));
    }

    public function index(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $where = 'hs.tenant_id = ?';
        $params = [$tenantId];
        $courseId = (int)$req->query('course_id', 0);
        $status = (string)$req->query('status', '');
        if ($courseId > 0) {
            $where .= ' AND hs.course_id = ?';
            $params[] = $courseId;
        }
        // P11d：兼容旧 homework_manage 的 pending/reviewed 状态别名
        $normalized = HomeworkService::normalizeStatus($status);
        if ($normalized !== null) {
            $where .= ' AND hs.status = ?';
            $params[] = $normalized;
        }
        if (Auth::hasRole(2)) {
            $where .= ' AND c.teacher_id = ?';
            $params[] = Auth::user()['id'];
        }
        $rows = Db::select(
            "SELECT hs.*, u.real_name AS student_name, c.name AS course_name,
                    (SELECT SUM(points) FROM student_points p
                     WHERE p.student_id = hs.student_id AND p.type = 'homework'
                       AND p.reference_id = hs.id AND p.tenant_id = hs.tenant_id) AS points
             FROM homework_submissions hs
             LEFT JOIN users u ON u.id = hs.student_id
             LEFT JOIN courses c ON c.id = hs.course_id
             WHERE {$where} ORDER BY hs.submitted_at DESC LIMIT 200",
            $params
        );
        $stats = HomeworkService::stats($courseId, Auth::hasRole(2) ? (int)Auth::user()['id'] : 0);
        Response::html(view('homework::manage', [
            'rows' => $rows,
            'courses' => Db::select('SELECT id, name FROM courses WHERE tenant_id = ? ORDER BY name', [$tenantId]),
            'courseId' => $courseId,
            'status' => $status,
            'stats' => $stats,
        ]));
    }

    public function reviewForm(Request $req, string $id): never
    {
        $sub = $this->find($id);
        if ($sub === null) {
            Response::notFound('作业提交不存在');
        }
        Response::html(view('homework::review', ['sub' => $sub]));
    }

    public function review(Request $req, string $id): never
    {
        $sub = $this->find($id);
        if ($sub === null) {
            Response::notFound('作业提交不存在');
        }
        $tenantId = TenantResolver::id();
        $points = max(0, min(100, (int)$req->input('points', 0)));
        $content = trim((string)$req->input('content', ''));
        if ($content === '') {
            Response::html(view('homework::review', ['sub' => $sub, 'errors' => ['点评内容不能为空']]));
        }
        Db::transaction(function () use ($sub, $tenantId, $points, $content): void {
            Db::insert('homework_reviews', [
                'submission_id' => (int)$sub['id'],
                'reviewer_id'   => Auth::user()['id'],
                'message_type'  => 1,
                'content'       => $content,
                'tenant_id'     => $tenantId,
            ]);
            if ($points > 0) {
                Db::execute(
                    'DELETE FROM student_points WHERE student_id = ? AND type = ? AND reference_id = ? AND tenant_id = ?',
                    [(int)$sub['student_id'], 'homework', (int)$sub['id'], $tenantId]
                );
                Db::insert('student_points', [
                    'student_id'   => (int)$sub['student_id'],
                    'points'       => $points,
                    'type'         => 'homework',
                    'reference_id' => (int)$sub['id'],
                    'description'  => '作业点评',
                    'tenant_id'    => $tenantId,
                ]);
            }
            Db::update('homework_submissions', ['status' => 1], 'id = ? AND tenant_id = ?', [(int)$sub['id'], $tenantId]);
        });
        Response::redirect($this->url());
    }

    public function delete(Request $req, string $id): never
    {
        $sub = $this->find($id);
        if ($sub === null) {
            Response::notFound('作业提交不存在');
        }
        $tenantId = TenantResolver::id();
        Db::execute('DELETE FROM homework_reviews WHERE submission_id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        Db::execute(
            'DELETE FROM student_points WHERE type = ? AND reference_id = ? AND tenant_id = ?',
            ['homework', (int)$id, $tenantId]
        );
        Db::execute(
            'DELETE FROM messages WHERE tenant_id = ? AND extra_data LIKE ?',
            [$tenantId, '%"submission_id":' . (int)$id . '%']
        );
        Db::execute('DELETE FROM homework_submissions WHERE id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        Response::redirect($this->url());
    }

    public function mine(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $rows = Db::select(
            'SELECT hs.*, c.name AS course_name FROM homework_submissions hs
             LEFT JOIN courses c ON c.id = hs.course_id
             WHERE hs.student_id = ? AND hs.tenant_id = ? ORDER BY hs.submitted_at DESC LIMIT 100',
            [Auth::user()['id'], $tenantId]
        );
        Response::html(view('homework::mine', ['rows' => $rows]));
    }

    public function submitForm(Request $req): never
    {
        Response::html(view('homework::submit', [
            'courses' => $this->myCourses(),
            'errors' => [],
        ]));
    }

    public function submit(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $myId = Auth::user()['id'];
        $courseId = (int)$req->input('course_id', 0);
        $content = trim((string)$req->input('content', ''));
        $images = $this->paths($req->input('images', ''));
        $videos = $this->paths($req->input('videos', ''));
        $errors = [];
        $allowed = array_column($this->myCourses(), 'id');
        if (!in_array($courseId, $allowed, true)) {
            $errors[] = '请选择已购课程';
        }
        if ($content === '' && $images === [] && $videos === []) {
            $errors[] = '请填写文字或上传图片/视频';
        }
        $today = Db::scalar(
            'SELECT COUNT(*) FROM homework_submissions WHERE student_id = ? AND course_id = ? AND tenant_id = ? AND DATE(submitted_at) = CURDATE()',
            [$myId, $courseId, $tenantId]
        );
        if ($today) {
            $errors[] = '该课程今天已提交，请勿重复提交';
        }
        if ($errors !== []) {
            Response::html(view('homework::submit', ['courses' => $this->myCourses(), 'errors' => $errors]));
        }
        Db::insert('homework_submissions', [
            'student_id' => $myId,
            'course_id'  => $courseId,
            'content'    => $content,
            'images'     => json_encode($images),
            'videos'     => json_encode($videos),
            'status'     => 0,
            'tenant_id'  => $tenantId,
            'campus_id'  => 0,
        ]);
        Response::redirect($this->url('mine'));
    }

    private function find(string $id): ?array
    {
        return Db::first(
            'SELECT hs.*, u.real_name AS student_name, c.name AS course_name FROM homework_submissions hs
             LEFT JOIN users u ON u.id = hs.student_id LEFT JOIN courses c ON c.id = hs.course_id
             WHERE hs.id = ? AND hs.tenant_id = ?',
            [(int)$id, TenantResolver::id()]
        );
    }

    private function myCourses(): array
    {
        return Db::select(
            'SELECT DISTINCT c.id, c.name FROM student_courses sc
             JOIN courses c ON c.id = sc.course_id AND c.status = 1
             WHERE sc.student_id = ? AND sc.tenant_id = ? ORDER BY c.name',
            [Auth::user()['id'], TenantResolver::id()]
        );
    }

    private function paths(mixed $raw): array
    {
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = explode(',', (string)$raw);
        }
        return array_values(array_filter(array_map('trim', $parts)));
    }
}
