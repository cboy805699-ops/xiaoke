<?php
declare(strict_types=1);

namespace Plugin\homework;

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\portal\P10dService;

/**
 * 作业对话数据服务（P10e，迁移自旧 pages/homework_chat.php + homework_edit.php）：
 * 提交详情/消息流、点评/回复写入、积分与站内信、长按操作（撤回/删除/改积分/删附件）、
 * 学生当天作业修改。SQL 与旧版逐条对齐，租户过滤统一走 P10dService::tenantAnd()
 * （注意该方法要求 alias 自带结尾的点，如 'hs.'，与旧版 sqlTenantAnd 一致）。
 */
final class HomeworkChatService
{
    private const MSG_TYPE_TEXT = 1;
    private const MSG_TYPE_IMAGE = 2;
    private const MSG_TYPE_VIDEO = 3;
    private const MSG_TYPE_AUDIO = 4;
    private const MSG_TYPE_POINTS = 5;
    private const POINTS_TYPE = 'homework';
    private const MSG_TYPE_HOMEWORK = 2; // messages.msg_type = 作业通知
    private const ROLE_ADMIN = 3;

    /** SELECT hs.*, c.name course_name, c.teacher_id, u.real_name student_name */
    public static function submission(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return Db::first(
            "SELECT hs.*, c.name AS course_name, c.teacher_id, u.real_name AS student_name
             FROM homework_submissions hs
             LEFT JOIN courses c ON hs.course_id = c.id
             LEFT JOIN users u ON hs.student_id = u.id
             WHERE hs.id = ?" . P10dService::tenantAnd('hs.'),
            [$id]
        );
    }

    /**
     * 消息流：第 1 条为作业提交本身，其后为 homework_reviews。
     * 每条 review 按 reviewer_id == submission.student_id 决定 student/teacher 侧。
     */
    public static function messages(int $submissionId, array $submission): array
    {
        $images = json_decode((string)($submission['images'] ?? ''), true);
        $videos = json_decode((string)($submission['videos'] ?? ''), true);
        $studentName = (string)($submission['student_name'] ?? '');
        $sid = (int)($submission['id'] ?? $submissionId);

        $out = [[
            'type' => 'student',
            'id' => $sid,
            'review_id' => 0,
            'user_name' => $studentName,
            'reviewer_name' => $studentName,
            'reviewer_id' => (int)($submission['student_id'] ?? 0),
            'message_type' => self::MSG_TYPE_TEXT,
            'content' => (string)($submission['content'] ?? ''),
            'images' => is_array($images) ? $images : [],
            'videos' => is_array($videos) ? $videos : [],
            'file_path' => '',
            'points' => 0,
            'time' => (string)($submission['submitted_at'] ?? ''),
            'created_at' => (string)($submission['submitted_at'] ?? ''),
        ]];

        $reviews = Db::select(
            "SELECT hr.*, u.real_name AS reviewer_name
             FROM homework_reviews hr
             LEFT JOIN users u ON hr.reviewer_id = u.id
             WHERE hr.submission_id = ?" . P10dService::tenantAnd('hr.') . "
             ORDER BY hr.created_at ASC",
            [$submissionId]
        );
        $studentId = (int)($submission['student_id'] ?? 0);
        foreach ($reviews as $r) {
            $reviewerId = (int)($r['reviewer_id'] ?? 0);
            $out[] = [
                'type' => $reviewerId === $studentId ? 'student' : 'teacher',
                'id' => (int)($r['id'] ?? 0),
                'review_id' => (int)($r['id'] ?? 0),
                'user_name' => (string)($r['reviewer_name'] ?? ''),
                'reviewer_name' => (string)($r['reviewer_name'] ?? ''),
                'reviewer_id' => $reviewerId,
                'message_type' => (int)($r['message_type'] ?? 0),
                'content' => (string)($r['content'] ?? ''),
                'images' => [],
                'videos' => [],
                'file_path' => (string)($r['file_path'] ?? ''),
                'points' => (int)($r['points'] ?? 0),
                'time' => (string)($r['created_at'] ?? ''),
                'created_at' => (string)($r['created_at'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * 已发放积分合计。
     * 约定签名只有 $submissionId，但查询需要 student_id：优先用显式传入值，
     * 未传时按 submissionId 反查，保证两种调用方式都成立。
     */
    public static function pointsAwarded(int $submissionId, int $studentId = 0): int
    {
        if ($studentId <= 0) {
            $sub = self::submission($submissionId);
            $studentId = (int)($sub['student_id'] ?? 0);
        }
        if ($studentId <= 0) {
            return 0;
        }
        return (int)Db::scalar(
            "SELECT COALESCE(SUM(points), 0) FROM student_points
             WHERE student_id = ? AND type = 'homework' AND reference_id = ?" . P10dService::tenantAnd(),
            [$studentId, $submissionId]
        );
    }

    /** 学生仅本人；教师/管理员仅课程 teacher_id 匹配 */
    public static function canPost(int $submissionId, int $uid, bool $isStudent, int $teacherId): bool
    {
        $sub = self::submission($submissionId);
        if (!$sub) {
            return false;
        }
        if ($isStudent) {
            return (int)($sub['student_id'] ?? 0) === $uid;
        }
        return $teacherId > 0 && $teacherId === $uid;
    }

    /**
     * 附件路径白名单：本站 uploads/（无 .. / 反斜杠）或 http(s):// 直链。
     * 对应旧站 isValidUploadPath / isValidExternalUrl；七牛直传 URL 属 http(s)。
     */
    private static function validateAttachmentPath(string $path): bool
    {
        $path = trim($path);
        if ($path === '') {
            return false;
        }
        if (preg_match('#^https?://#i', $path) === 1) {
            return true;
        }
        return str_starts_with($path, 'uploads/')
            && !str_contains($path, '..')
            && !str_contains($path, '\\');
    }

    /**
     * 复刻旧站点评/回复写入：类型与附件校验 → homework_reviews →（教师）积分 + 已点评
     * → 站内信通知（跳过自己发自己）。全程事务；不调用微信订阅消息。
     *
     * @return array{success:bool,message:string}
     */
    public static function sendMessage(
        int $submissionId,
        int $uid,
        int $messageType,
        string $content,
        string $filePath,
        int $points,
        bool $isTeacher,
        array $submission
    ): array {
        $allowed = $isTeacher
            ? [self::MSG_TYPE_TEXT, self::MSG_TYPE_IMAGE, self::MSG_TYPE_VIDEO, self::MSG_TYPE_AUDIO, self::MSG_TYPE_POINTS]
            : [self::MSG_TYPE_TEXT, self::MSG_TYPE_IMAGE, self::MSG_TYPE_VIDEO, self::MSG_TYPE_AUDIO];
        if (!in_array($messageType, $allowed, true)) {
            return ['success' => false, 'message' => '消息类型无效'];
        }

        $content = trim($content);
        $filePath = trim($filePath);
        if ($filePath !== '' && !self::validateAttachmentPath($filePath)) {
            $filePath = '';
        }
        if (in_array($messageType, [self::MSG_TYPE_IMAGE, self::MSG_TYPE_VIDEO, self::MSG_TYPE_AUDIO], true) && $filePath === '') {
            return ['success' => false, 'message' => '请先上传文件'];
        }
        if ($messageType === self::MSG_TYPE_TEXT && $content === '') {
            return ['success' => false, 'message' => $isTeacher ? '请输入点评内容' : '请输入回复内容'];
        }
        if ($points < 0) {
            return ['success' => false, 'message' => '积分不能为负数'];
        }
        if ($points > 100) {
            return ['success' => false, 'message' => '单次作业点评积分不能超过100'];
        }

        $studentId = (int)($submission['student_id'] ?? 0);
        if ($points > 0 && self::pointsAwarded($submissionId, $studentId) > 0) {
            return ['success' => false, 'message' => '该作业已奖励过积分，不能重复奖励'];
        }

        $courseName = (string)($submission['course_name'] ?? '');
        $now = date('Y-m-d H:i:s');
        $tenantId = TenantResolver::id();

        try {
            Db::transaction(function () use (
                $submissionId, $uid, $messageType, $content, $filePath, $points, $isTeacher,
                $submission, $studentId, $courseName, $now, $tenantId
            ): void {
                // 2026-12-14 PM 裁定白7（批次2）：行锁 submission 后复查积分奖励，使「查重→插入」原子化，
                // 防并发双击奖励积分双重发分（事务外检查与事务内插入此前存在竞态窗口）
                Db::execute('SELECT id FROM homework_submissions WHERE id = ? FOR UPDATE', [$submissionId]);
                if ($points > 0 && self::pointsAwarded($submissionId, $studentId) > 0) {
                    throw new \RuntimeException('该作业已奖励过积分，不能重复奖励');
                }
                Db::insert('homework_reviews', [
                    'submission_id' => $submissionId,
                    'reviewer_id' => $uid,
                    'message_type' => $messageType,
                    'content' => $content,
                    'file_path' => $filePath !== '' ? $filePath : null,
                    'points' => $points,
                    'tenant_id' => $tenantId,
                    'created_at' => $now,
                ]);

                $reviewer = Db::first(
                    'SELECT real_name, username FROM users WHERE id = ?' . P10dService::tenantAnd(),
                    [$uid]
                );
                $reviewerName = trim((string)($reviewer['real_name'] ?? ''));
                if ($reviewerName === '') {
                    $reviewerName = trim((string)($reviewer['username'] ?? ''));
                }
                if ($reviewerName === '') {
                    $reviewerName = '用户';
                }

                if ($isTeacher) {
                    if ($points > 0) {
                        Db::insert('student_points', [
                            'student_id' => $studentId,
                            'points' => $points,
                            'type' => self::POINTS_TYPE,
                            'reference_id' => $submissionId,
                            'description' => '作业点评积分：' . $courseName,
                            'tenant_id' => $tenantId,
                            'created_at' => $now,
                        ]);
                    }
                    // 任何点评都标记已点评
                    Db::update('homework_submissions', ['status' => 1], 'id = ?' . P10dService::tenantAnd(), [$submissionId]);

                    $targets = [$studentId];
                    $title = '作业已点评';
                    $message = '您的' . $courseName . '作业已被' . $reviewerName . '点评。';
                    if ($points > 0) {
                        $message .= ' 获得' . $points . '积分奖励！';
                    }
                } else {
                    $targets = [];
                    $teacherId = (int)($submission['teacher_id'] ?? 0);
                    if ($teacherId > 0) {
                        $targets[] = $teacherId;
                    } else {
                        $admins = Db::select(
                            'SELECT id FROM users WHERE role = ' . self::ROLE_ADMIN . ' AND status = 1' . P10dService::tenantAnd(),
                            []
                        );
                        foreach ($admins as $a) {
                            $targets[] = (int)$a['id'];
                        }
                    }
                    $title = '学生作业回复';
                    $message = $reviewerName . ' 在' . $courseName . '作业中发送了新消息。';
                }

                $extra = json_encode(
                    ['type' => 'homework_review', 'submission_id' => $submissionId],
                    JSON_UNESCAPED_UNICODE
                );
                foreach (array_unique($targets) as $target) {
                    if ((int)$target === $uid || (int)$target <= 0) {
                        continue;
                    }
                    Db::insert('messages', [
                        'receiver_id' => (int)$target,
                        'sender_id' => $uid,
                        'title' => $title,
                        'content' => $message,
                        'msg_type' => self::MSG_TYPE_HOMEWORK,
                        'is_read' => 0,
                        'extra_data' => $extra,
                        'tenant_id' => $tenantId,
                        'created_at' => $now,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            // 白7：并发重复奖励在事务内抛出，返回明确提示而非笼统失败
            if ($e->getMessage() === '该作业已奖励过积分，不能重复奖励') {
                return ['success' => false, 'message' => '该作业已奖励过积分，不能重复奖励'];
            }
            return ['success' => false, 'message' => '发送失败，请稍后重试'];
        }
        return ['success' => true, 'message' => 'ok'];
    }

    /**
     * 长按操作：recall / delete / update_points / remove_file。
     * 积分消息撤回/删除时同步删除 student_points；remove_file 只改 JSON，不删物理文件。
     *
     * @return array{success:bool,message:string}
     */
    public static function op(
        int $submissionId,
        int $reviewId,
        string $op,
        int $uid,
        bool $isTeacher,
        array $submission,
        array $post
    ): array {
        $studentId = (int)($submission['student_id'] ?? 0);
        try {
            return Db::transaction(function () use (
                $submissionId, $reviewId, $op, $uid, $isTeacher, $submission, $post, $studentId
            ): array {
                $review = null;
                if ($op !== 'remove_file') {
                    $review = Db::first(
                        'SELECT * FROM homework_reviews WHERE id = ?' . P10dService::tenantAnd(),
                        [$reviewId]
                    );
                    if (!$review || (int)($review['submission_id'] ?? 0) !== $submissionId) {
                        return ['success' => false, 'message' => '消息不存在或已删除'];
                    }
                }
                $isMine = $review ? ((int)($review['reviewer_id'] ?? 0) === $uid) : false;

                if ($op === 'recall') {
                    if (!$isMine) {
                        return ['success' => false, 'message' => '只能撤回自己发送的消息'];
                    }
                } elseif ($op === 'delete') {
                    if (!$isTeacher) {
                        return ['success' => false, 'message' => '您没有权限删除该消息'];
                    }
                } elseif ($op === 'update_points') {
                    if (!$isTeacher) {
                        return ['success' => false, 'message' => '您没有权限修改积分'];
                    }
                    if ((int)($review['message_type'] ?? 0) !== self::MSG_TYPE_POINTS) {
                        return ['success' => false, 'message' => '该消息不是积分消息'];
                    }
                    $newPoints = (int)($post['points'] ?? 0);
                    if ($newPoints < 1 || $newPoints > 100) {
                        return ['success' => false, 'message' => '积分需在 1-100 之间'];
                    }
                    Db::update('homework_reviews', ['points' => $newPoints], 'id = ?' . P10dService::tenantAnd(), [$reviewId]);
                    $sp = Db::first(
                        "SELECT id FROM student_points WHERE student_id = ? AND type = 'homework' AND reference_id = ?" . P10dService::tenantAnd(),
                        [$studentId, $submissionId]
                    );
                    if ($sp) {
                        Db::update('student_points', ['points' => $newPoints], 'id = ?' . P10dService::tenantAnd(), [(int)$sp['id']]);
                    } else {
                        Db::insert('student_points', [
                            'student_id' => $studentId,
                            'points' => $newPoints,
                            'type' => self::POINTS_TYPE,
                            'reference_id' => $submissionId,
                            'description' => '作业点评积分：' . (string)($submission['course_name'] ?? ''),
                            'tenant_id' => TenantResolver::id(),
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                    return ['success' => true, 'message' => 'ok'];
                } elseif ($op === 'remove_file') {
                    $path = trim((string)($post['path'] ?? ''));
                    if ($path === '') {
                        return ['success' => false, 'message' => '未指定要删除的文件'];
                    }
                    if (!$isTeacher && $studentId !== $uid) {
                        return ['success' => false, 'message' => '您没有权限删除该文件'];
                    }
                    $field = '';
                    $list = [];
                    foreach (['images', 'videos'] as $f) {
                        $arr = json_decode((string)($submission[$f] ?? ''), true);
                        if (is_array($arr) && in_array($path, $arr, true)) {
                            $field = $f;
                            $list = $arr;
                            break;
                        }
                    }
                    if ($field === '') {
                        return ['success' => false, 'message' => '文件不存在于该作业中'];
                    }
                    $list = array_values(array_diff($list, [$path]));
                    Db::update(
                        'homework_submissions',
                        [$field => $list ? json_encode($list, JSON_UNESCAPED_UNICODE) : null],
                        'id = ?' . P10dService::tenantAnd(),
                        [$submissionId]
                    );
                    return ['success' => true, 'message' => 'ok'];
                } else {
                    return ['success' => false, 'message' => '未知操作'];
                }

                Db::execute('DELETE FROM homework_reviews WHERE id = ?' . P10dService::tenantAnd(), [$reviewId]);
                if ((int)($review['message_type'] ?? 0) === self::MSG_TYPE_POINTS && (int)($review['points'] ?? 0) > 0) {
                    Db::execute(
                        "DELETE FROM student_points WHERE student_id = ? AND type = 'homework' AND reference_id = ?" . P10dService::tenantAnd(),
                        [$studentId, $submissionId]
                    );
                }
                return ['success' => true, 'message' => 'ok'];
            });
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '操作失败，请稍后重试'];
        }
    }

    /** 学生已购且启用课程：id => name */
    public static function myCourses(int $studentId): array
    {
        if ($studentId <= 0) {
            return [];
        }
        $rows = Db::select(
            "SELECT c.id, c.name FROM courses c
             INNER JOIN student_courses sc ON c.id = sc.course_id
             WHERE sc.student_id = ? AND c.status = 1" . P10dService::tenantAnd('sc.') . "
             ORDER BY c.name",
            [$studentId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['id']] = (string)$row['name'];
        }
        return $out;
    }

    /** 学生修改当天作业（含课程、文字、图片/视频直传 URL 列表） */
    public static function updateSubmission(
        int $id,
        int $studentId,
        int $courseId,
        string $content,
        array $images,
        array $videos
    ): void {
        Db::update('homework_submissions', [
            'course_id' => $courseId,
            'content' => $content,
            'images' => $images ? json_encode(array_values($images), JSON_UNESCAPED_UNICODE) : null,
            'videos' => $videos ? json_encode(array_values($videos), JSON_UNESCAPED_UNICODE) : null,
            'submitted_at' => date('Y-m-d H:i:s'),
        ], 'id = ? AND student_id = ?' . P10dService::tenantAnd(), [$id, $studentId]);
    }
}
