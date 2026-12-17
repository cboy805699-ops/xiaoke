<?php
declare(strict_types=1);

namespace Plugin\homework\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;
use Plugin\mp\MpPlugin;
use Plugin\portal\MessageService;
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
        // 多校区（阶段5）：管理员按校区过滤（homework_submissions 自带 campus_id）；老师不参与校区模型
        if (\Plugin\system\CampusScope::isAdminView()) {
            $where .= \Plugin\system\CampusScope::and('hs');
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
            'courses' => Db::select('SELECT id, name FROM courses WHERE tenant_id = ?'
                . (\Plugin\system\CampusScope::isAdminView() ? \Plugin\system\CampusScope::and() : '')
                . ' ORDER BY name', [$tenantId]),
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
        // 多校区（阶段5）：分校管理员仅可查看本校学生作业（老师/总校放行）
        \Plugin\system\CampusScope::guard('homework_submissions', (int)$id);
        // 同白R2-3 口径：点评页与提交一致，教师仅可查看自己课程的作业
        if (Auth::hasRole(2)) {
            $own = (int)Db::scalar(
                'SELECT COUNT(*) FROM courses WHERE id = ? AND teacher_id = ? AND tenant_id = ?',
                [(int)$sub['course_id'], (int)Auth::user()['id'], TenantResolver::id()]
            );
            if ($own === 0) {
                Response::forbidden('教师仅可查看自己课程的作业');
            }
        }
        Response::html(view('homework::review', ['sub' => $sub]));
    }

    public function review(Request $req, string $id): never
    {
        $sub = $this->find($id);
        if ($sub === null) {
            Response::notFound('作业提交不存在');
        }
        // 多校区（阶段5）：分校管理员仅可点评本校学生作业（老师/总校放行）
        \Plugin\system\CampusScope::guard('homework_submissions', (int)$id);
        $tenantId = TenantResolver::id();
        // 2026-12-14 PM 裁定白R2-3：教师仅可点评自己课程的作业（对齐旧 homework_chat.php:30-38 的归属校验，管理员放行）
        if (Auth::hasRole(2)) {
            $own = (int)Db::scalar(
                'SELECT COUNT(*) FROM courses WHERE id = ? AND teacher_id = ? AND tenant_id = ?',
                [(int)$sub['course_id'], (int)Auth::user()['id'], $tenantId]
            );
            if ($own === 0) {
                Response::forbidden('教师仅可点评自己课程的作业');
            }
        }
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
        // 多校区（阶段5）：分校管理员仅可删除本校学生作业（老师/总校放行）
        \Plugin\system\CampusScope::guard('homework_submissions', (int)$id);
        // 2026-12-14 PM 裁定白R2-2：委托 HomeworkService::deleteSubmission（教师归属校验，对齐旧 homework_manage.php:34；管理员 teacherId=0 全权）
        $teacherId = Auth::hasRole(3) ? 0 : (int)(Auth::user()['id'] ?? 0);
        if (!HomeworkService::deleteSubmission((int)$id, $teacherId)) {
            Response::notFound('作业提交不存在或无权删除');
        }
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
        $this->requireStudent();
        $courses = $this->myCourses();
        Response::html(view('homework::submit', [
            'courses' => $courses,
            'errors' => [],
            'todaySubmission' => $this->todaySubmission($req, $courses),
            'postedCourseId' => (int)$req->query('course_id', 0),
            'postedContent' => '',
        ]));
    }

    public function submit(Request $req): never
    {
        $this->requireStudent();
        $tenantId = TenantResolver::id();
        $myId = (int)Auth::user()['id'];
        $courses = $this->myCourses();
        $courseId = (int)$req->input('course_id', 0);
        $content = trim((string)$req->input('content', ''));
        $errors = [];
        $allowed = array_map('intval', array_column($courses, 'id'));

        if ($courseId <= 0) {
            $errors[] = '请选择课程';
        } elseif (!in_array($courseId, $allowed, true)) {
            $errors[] = '您未购买该课程，无法提交作业';
        }

        // 旧版直传数组（服务端校验域名/租户/用户/格式）+ 服务器中转 $_FILES 双通道，各限 20 个
        MpPlugin::bootLegacyServices();
        $uploadErrors = [];
        $images = $this->directUrls($req->input('image_urls', []), '图片', $uploadErrors);
        $videos = $this->directUrls($req->input('video_urls', []), '视频', $uploadErrors);
        $uploadErrors = array_merge(
            $uploadErrors,
            $this->collectFiles($req->files['images'] ?? null, 20, '图片', $images),
            $this->collectFiles($req->files['videos'] ?? null, 20, '视频', $videos)
        );

        if ($content === '' && $images === [] && $videos === []) {
            $errors[] = $uploadErrors !== []
                ? ('上传失败：' . implode('；', $uploadErrors))
                : '请上传图片或视频';
        }

        // 今日拦截维持新版课程粒度（同一学生可在同日提交不同课程）
        $today = Db::scalar(
            'SELECT COUNT(*) FROM homework_submissions WHERE student_id = ? AND course_id = ? AND tenant_id = ? AND DATE(submitted_at) = CURDATE()',
            [$myId, $courseId, $tenantId]
        );
        if ($today) {
            $errors[] = '该课程今天已提交，请勿重复提交';
        }
        if ($errors !== []) {
            Response::html(view('homework::submit', [
                'courses' => $courses,
                'errors' => $errors,
                'todaySubmission' => null,
                'postedCourseId' => $courseId,
                'postedContent' => $content,
            ]));
        }

        try {
            $submissionId = Db::transaction(function () use ($tenantId, $myId, $courseId, $content, $images, $videos): int {
                $id = Db::insert('homework_submissions', [
                    'student_id' => $myId,
                    'course_id'  => $courseId,
                    'content'    => $content,
                    'images'     => $images !== [] ? json_encode($images, JSON_UNESCAPED_UNICODE) : null,
                    'videos'     => $videos !== [] ? json_encode($videos, JSON_UNESCAPED_UNICODE) : null,
                    'status'     => 0,
                    'submitted_at' => date('Y-m-d H:i:s'),
                    'tenant_id'  => $tenantId,
                    'campus_id'  => 0,
                ]);

                $courseName = (string)(Db::scalar('SELECT name FROM courses WHERE id = ? AND tenant_id = ?', [$courseId, $tenantId]) ?: '未知课程');
                $adminRole = defined('ROLE_ADMIN') ? (int)ROLE_ADMIN : 3;
                $teacherRole = defined('ROLE_TEACHER') ? (int)ROLE_TEACHER : 2;
                $notifyUsers = Db::select(
                    'SELECT id FROM users WHERE role IN (?, ?) AND status = 1 AND tenant_id = ?',
                    [$adminRole, $teacherRole, $tenantId]
                );
                $user = Auth::user();
                $studentName = (string)($user['real_name'] ?: $user['username']);
                $extra = json_encode(['type' => 'homework', 'submission_id' => (int)$id], JSON_UNESCAPED_UNICODE);
                foreach ($notifyUsers as $notifyUser) {
                    Db::insert('messages', [
                        'receiver_id' => (int)$notifyUser['id'],
                        'sender_id' => 0,
                        'title' => '新作业提交',
                        'content' => "学生 {$studentName} 提交了 {$courseName} 的作业，请及时点评。",
                        'msg_type' => MessageService::MSG_TYPE_HOMEWORK,
                        'is_read' => 0,
                        'created_at' => date('Y-m-d H:i:s'),
                        'extra_data' => $extra,
                        'tenant_id' => $tenantId,
                    ]);
                }
                return (int)$id;
            });

            $tip = '作业提交成功！';
            if ($uploadErrors !== []) {
                $tip .= '（部分文件未上传成功：' . implode('；', $uploadErrors) . '）';
            }
            CourseStudentService::flashSet('success', $tip);
            Response::redirect($this->url('mine'));
        } catch (\Throwable $e) {
            $errors[] = '保存失败，请稍后重试';
            if (defined('APP_DEBUG') && APP_DEBUG) {
                $errors[] = $e->getMessage();
            }
        }
        Response::html(view('homework::submit', [
            'courses' => $courses,
            'errors' => $errors,
            'todaySubmission' => null,
            'postedCourseId' => $courseId,
            'postedContent' => $content,
        ]));
    }

    /** 学生身份守卫（旧 isStudent）：非学生返回 403，未登录由路由中间件跳登录页。 */
    private function requireStudent(): void
    {
        if (!Auth::hasRole(1)) {
            Response::forbidden('该页面仅限学员访问');
        }
    }

    /**
     * 今日完成卡判定：指定课程当天已提交，或全部已购课程当天均已提交。
     * ?new=1 可跳过完成卡继续提交其他课程（保持新版按课程粒度的提交能力）。
     */
    private function todaySubmission(Request $req, array $courses): ?array
    {
        $rows = Db::select(
            'SELECT hs.*, c.name AS course_name FROM homework_submissions hs
             LEFT JOIN courses c ON c.id = hs.course_id
             WHERE hs.student_id = ? AND hs.tenant_id = ? AND DATE(hs.submitted_at) = CURDATE()
             ORDER BY hs.submitted_at DESC LIMIT 200',
            [(int)Auth::user()['id'], TenantResolver::id()]
        );
        $byCourse = [];
        foreach ($rows as $row) {
            $key = (int)$row['course_id'];
            if (!isset($byCourse[$key])) {
                $byCourse[$key] = $row;
            }
        }
        $asked = (int)$req->query('course_id', 0);
        if ($asked > 0 && isset($byCourse[$asked])) {
            return $byCourse[$asked];
        }
        if ((string)$req->query('new', '') === '1' || $courses === []) {
            return null;
        }
        $done = 0;
        foreach ($courses as $c) {
            if (isset($byCourse[(int)$c['id']])) {
                $done++;
            }
        }
        return $done === count($courses) ? ($rows[0] ?? null) : null;
    }

    /** 直传 URL：与旧 validateDirectUploadUrl 等价，非法丢弃，最多 20 条。 */
    private function directUrls(mixed $raw, string $label, array &$errors): array
    {
        $parts = is_array($raw) ? $raw : ($raw === null || $raw === '' ? [] : explode(',', (string)$raw));
        $parts = array_slice(array_values($parts), 0, 20);
        $urls = [];
        foreach ($parts as $part) {
            $url = function_exists('validateDirectUploadUrl')
                ? \validateDirectUploadUrl(trim((string)$part), 'homework')
                : '';
            if ($url !== '') {
                $urls[] = $url;
            } elseif (trim((string)$part) !== '') {
                $errors[] = $label . '直传地址不合法，已忽略';
            }
        }
        return $urls;
    }

    /** $_FILES 中转：沿用旧 uploadFile($file,'homework')，逐条记录失败，最多 $max 条。 */
    private function collectFiles(mixed $files, int $max, string $label, array &$store): array
    {
        $errors = [];
        if (!is_array($files) || empty($files['name']) || !is_array($files['name'])) {
            return $errors;
        }
        $count = 0;
        foreach ($files['name'] as $key => $name) {
            if ($name === '' || $name === null) {
                continue;
            }
            if ($count >= $max) {
                break;
            }
            $file = [
                'name' => $name,
                'type' => $files['type'][$key] ?? '',
                'tmp_name' => $files['tmp_name'][$key] ?? '',
                'error' => $files['error'][$key] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$key] ?? 0,
            ];
            $result = function_exists('uploadFile') ? \uploadFile($file, 'homework') : ['success' => false, 'message' => '上传函数不可用'];
            if (!empty($result['success'])) {
                $store[] = (string)$result['path'];
                $count++;
            } else {
                $errors[] = $label . '「' . $name . '」：' . ($result['message'] ?? '上传失败');
            }
        }
        return $errors;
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
}
