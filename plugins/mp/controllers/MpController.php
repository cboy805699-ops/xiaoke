<?php
declare(strict_types=1);

namespace Plugin\mp\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/**
 * 小程序统一接口控制器（P7 第一批，7 条路由）。
 * 每个方法对应旧版 pages/mp_*.php 一个 action，鉴权/频控/响应结构与旧版逐字段一致。
 */
final class MpController
{
    // ---------- 公开接口 ----------

    /** 旧版 mp_tenant_search：机构搜索（按名称/标识），公开 + 频控 40/min + CORS */
    public function tenantSearch(Request $req): never
    {
        $this->cors();
        $ip = $this->clientIp();
        if (!\MiniProgramService::allowPublicRequest($ip, 'mp_search', 40)) {
            Response::json(['ok' => false, 'items' => [], 'message' => '请求过于频繁，请稍后再试'], 429);
        }
        $q = trim((string)($req->query('q', $req->query('keyword', ''))));
        $limit = (int)$req->query('limit', 20);
        Response::json(\MiniProgramService::searchTenants($q, $limit));
    }

    /** 旧版 mp_tenant_info：机构信息（按 tenant slug），公开 + 频控 30/min + CORS */
    public function tenantInfo(Request $req): never
    {
        $this->cors();
        $slug = trim((string)$req->query('tenant', TenantResolver::slug()));
        if ($slug === '' || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $slug)) {
            Response::json(['ok' => false, 'message' => '机构标识无效'], 400);
        }
        $ip = $this->clientIp();
        if (!\MiniProgramService::allowPublicRequest($ip, $slug)) {
            Response::json(['ok' => false, 'message' => '请求过于频繁，请稍后再试'], 429);
        }
        $includeQr = $req->query('include_qr', '') === '1' || $req->query('include_qr', '') === 'true';
        $payload = \MiniProgramService::getTenantPayload($slug, $includeQr);
        // 黑D：租户配置了 H5 地址前缀时重写 h5LoginUrl/h5QrUrl（未配置回落站点默认）
        $payload = \Plugin\mp\MpH5Url::apply(is_array($payload) ? $payload : [], $slug);
        Response::json($payload);
    }

    // ---------- web-view 桥接 ----------

    /**
     * 旧版 mp_ticket_login：web-view 用一次性 ticket 换登录会话（HTML 响应）。
     * 票据 90 秒一次性；已消费但会话仍有效且机构一致时直接放行主页（旧版同款防白屏逻辑）。
     */
    public function bridgeLogin(Request $req): never
    {
        $ticket = trim((string)$req->query('ticket', ''));
        $payload = $ticket !== '' ? \MiniProgramService::consumeLoginTicket($ticket) : null;

        if (!$payload) {
            $sessionTenant = (int)Session::get('tenant_id', 0);
            $tenantMatched = (int)TenantResolver::id() <= 0 || $sessionTenant === (int)TenantResolver::id();
            if (Auth::isUserLoggedIn() && $tenantMatched) {
                Response::redirect(TenantResolver::url('portal/home'));
            }
            $this->bridgeErrorPage('登录凭证无效或已过期<br>请在小程序里重新进入');
        }

        // 录音等其他类型票据不允许换取登录会话
        $type = (string)($payload['type'] ?? 'user');
        if (!in_array($type, ['user', 'promoter'], true)) {
            $this->bridgeErrorPage('凭证类型无效，请返回小程序重新操作。');
        }

        $slug = (string)($payload['tenant_slug'] ?? '');
        if ($slug === '' || !TenantResolver::activateTenant($slug)) {
            Response::html('机构无效', 404);
        }

        if ($type === 'promoter') {
            $promoter = Db::first(
                'SELECT * FROM promoters WHERE id = ? AND status = 1',
                [(int)($payload['promoter_id'] ?? 0)]
            );
            if (!$promoter) {
                $this->bridgeErrorPage('账号无效');
            }
            if ((int)($promoter['tenant_id'] ?? 0) !== (int)TenantResolver::id()) {
                $this->bridgeErrorPage('账号与机构不匹配');
            }
            // 等价旧 promoterLogin()：清普通用户身份 + 重置会话 + 写推广人字段
            Auth::clearUser();
            Session::regenerate();
            Session::set('promoter_id', $promoter['id']);
            Session::set('promoter_username', $promoter['username']);
            Session::set('promoter_name', $promoter['name'] ?? $promoter['real_name'] ?? null);
            Session::set('promoter_avatar', $promoter['avatar'] ?? null);
            Response::redirect(TenantResolver::url('referral/promoter/home'));
        }

        $user = Db::first(
            'SELECT * FROM users WHERE id = ? AND status = 1',
            [(int)($payload['user_id'] ?? 0)]
        );
        if (!$user) {
            $this->bridgeErrorPage('账号无效');
        }
        if ((int)($user['tenant_id'] ?? 0) !== (int)TenantResolver::id()) {
            $this->bridgeErrorPage('账号与机构不匹配');
        }

        // 等价旧版登录写会话（与 Auth::login 相同字段，供新旧两套入口共用）
        Auth::clearPromoter();
        Session::regenerate();
        Session::set('user_id', $user['id']);
        Session::set('username', $user['username']);
        Session::set('real_name', $user['real_name']);
        Session::set('role', $user['role']);
        Session::set('avatar', $user['avatar']);
        Session::set('tenant_id', (int)TenantResolver::id());
        Session::set('tenant_slug', $slug);
        Response::redirect(TenantResolver::url('portal/home'));
    }

    // ---------- web-view 内 H5 调用（session 鉴权） ----------

    /** 旧版 mp_record_ticket：签发一次性录音票据（教师点评 / 学生本人回复） */
    public function recordTicket(Request $req): never
    {
        if (!Auth::isUserLoggedIn()) {
            Response::json(['success' => false, 'message' => '登录已过期，请刷新页面后重试'], 401);
        }
        $user = Auth::user();
        if ($req->method !== 'POST') {
            Response::json(['success' => false, 'message' => '请求方法错误']);
        }

        $submissionId = (int)$req->input('submission_id', 0);
        $submission = Db::first(
            'SELECT id, student_id FROM homework_submissions WHERE id = ?' . $this->tenantAnd(),
            [$submissionId]
        );
        if (!$submission) {
            Response::json(['success' => false, 'message' => '作业不存在']);
        }

        $isTeacherSide = Auth::hasRole(ROLE_TEACHER) || Auth::hasRole(ROLE_ADMIN);
        $isStudentOwner = Auth::hasRole(ROLE_STUDENT)
            && (int)$submission['student_id'] === (int)$user['id'];
        if (!$isTeacherSide && !$isStudentOwner) {
            Response::json(['success' => false, 'message' => '您没有权限使用录音']);
        }

        $slug = TenantResolver::slug() ?: (string)Session::get('tenant_slug', '');
        if ($slug === '') {
            Response::json(['success' => false, 'message' => '机构会话已失效，请刷新页面后重试']);
        }

        try {
            // TTL 1800s：点击录音 → 最长 600s 录制 → 上传全过程，留足余量（旧版一致）
            $ticket = \MiniProgramService::issueRecordTicket([
                'user_id' => (int)$user['id'],
                'tenant_slug' => $slug,
                'submission_id' => $submissionId,
            ], 1800);
            Response::json(['success' => true, 'ticket' => $ticket]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'message' => '票据签发失败，请稍后重试']);
        }
    }

    /** 旧版 mp_subscribe_ticket：签发一次性订阅授权票据（只含已启用且已配置模板ID的类型） */
    public function subscribeTicket(Request $req): never
    {
        if (!Auth::isUserLoggedIn()) {
            Response::json(['success' => false, 'message' => '登录已过期，请刷新页面后重试'], 401);
        }
        $user = Auth::user();
        if ($req->method !== 'POST') {
            Response::json(['success' => false, 'message' => '请求方法错误']);
        }

        $requested = array_values(array_filter(array_map('trim', explode(',', (string)$req->input('types', '')))));
        if (!$requested) {
            $requested = \SubscribeService::templateKeys();
        }
        $requested = array_values(array_intersect($requested, \SubscribeService::templateKeys()));
        if (!$requested) {
            Response::json(['success' => false, 'message' => '没有可订阅的提醒类型']);
        }

        $tenantId = TenantResolver::id();
        if ($tenantId <= 0) {
            Response::json(['success' => false, 'message' => '机构会话已失效，请刷新页面后重试']);
        }

        $config = \SubscribeService::loadConfig($tenantId);
        $keys = [];
        $ids = [];
        $missing = [];
        foreach ($requested as $key) {
            $tplId = trim((string)($config[$key]['tpl_id'] ?? ''));
            if (!empty($config[$key]['enabled']) && $tplId !== '') {
                $keys[] = $key;
                $ids[$key] = $tplId;
            } else {
                $missing[] = $key;
            }
        }
        if (!$keys) {
            Response::json(['success' => false, 'message' => '机构尚未配置订阅模板，请联系管理员在订阅管理中设置']);
        }

        $slug = TenantResolver::slug() ?: (string)Session::get('tenant_slug', '');
        if ($slug === '') {
            Response::json(['success' => false, 'message' => '机构会话已失效，请刷新页面后重试']);
        }

        try {
            $ticket = \MiniProgramService::issueSubscribeTicket([
                'user_id' => (int)$user['id'],
                'tenant_slug' => $slug,
                'tenant_id' => $tenantId,
                'types' => $keys,
            ], 1800);
            Response::json([
                'success' => true,
                'ticket' => $ticket,
                'keys' => $keys,
                'ids' => $ids,
                'missing' => $missing,
            ]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'message' => '票据签发失败，请稍后重试']);
        }
    }

    // ---------- 原生页回传（一次性票据鉴权） ----------

    /**
     * 旧版 mp_record_upload：录音上传回调（wx.uploadFile，凭一次性录音票据）。
     * 成功写 homework_reviews（message_type=4 语音）；教师侧置已点评+通知学生+订阅消息，
     * 学生侧通知课程老师（无老师则通知管理员）。票据写库成功后才销毁，失败可凭同一票据重试。
     */
    public function recordUpload(Request $req): never
    {
        $rawTicket = trim((string)($req->input('ticket', $req->query('ticket', ''))));
        $payload = \MiniProgramService::consumeRecordTicket($rawTicket);
        if (!$payload) {
            Response::json(['success' => false, 'message' => '录音凭证无效或已过期，请返回页面重新录音'], 403);
        }

        $slug = (string)($payload['tenant_slug'] ?? '');
        if ($slug === '' || !TenantResolver::activateTenant($slug)) {
            Response::json(['success' => false, 'message' => '机构无效'], 403);
        }

        $reviewer = Db::first('SELECT * FROM users WHERE id = ? AND status = 1', [(int)($payload['user_id'] ?? 0)]);
        if (!$reviewer) {
            Response::json(['success' => false, 'message' => '账号无效'], 403);
        }
        if ((int)($reviewer['tenant_id'] ?? 0) !== (int)TenantResolver::id()) {
            Response::json(['success' => false, 'message' => '账号与机构不匹配'], 403);
        }

        $submissionId = (int)($req->input('submission_id', $payload['submission_id'] ?? 0));
        $submission = Db::first(
            'SELECT hs.*, c.name AS course_name FROM homework_submissions hs
             LEFT JOIN courses c ON hs.course_id = c.id
             WHERE hs.id = ?' . $this->tenantAnd('hs'),
            [$submissionId]
        );
        if (!$submission) {
            Response::json(['success' => false, 'message' => '作业不存在']);
        }

        // 教师侧发语音点评；学生仅限本人作业发语音回复
        $isTeacherSide = in_array((int)$reviewer['role'], [ROLE_ADMIN, ROLE_TEACHER], true);
        $isStudentOwner = (int)$reviewer['role'] === ROLE_STUDENT
            && (int)$submission['student_id'] === (int)$reviewer['id'];
        if (!$isTeacherSide && !$isStudentOwner) {
            Response::json(['success' => false, 'message' => '账号无权发言'], 403);
        }

        if ($req->method !== 'POST' || empty($_FILES['file'])) {
            Response::json(['success' => false, 'message' => '没有收到录音文件，请重试']);
        }
        $file = $_FILES['file'];
        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'message' => function_exists('translateUploadError')
                ? translateUploadError((int)$file['error']) : '录音上传失败']);
        }
        if ((int)$file['size'] > 20 * 1024 * 1024) {
            Response::json(['success' => false, 'message' => '录音文件过大（最大20MB）']);
        }

        $result = uploadFile($file, 'homework');
        if (empty($result['success'])) {
            Response::json(['success' => false, 'message' => $result['message'] ?? '录音保存失败']);
        }

        $filePath = (string)$result['path'];
        $reviewerName = (string)($reviewer['real_name'] ?: $reviewer['username']);

        Db::insert('homework_reviews', [
            'submission_id' => (int)$submission['id'],
            'reviewer_id' => (int)$reviewer['id'],
            'message_type' => 4,
            'content' => '',
            'file_path' => $filePath,
            'points' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // 票据在点评写入成功后销毁：上传失败可凭同一票据重试（旧版一致）
        \MiniProgramService::deleteRecordTicket($rawTicket);

        if ($isTeacherSide) {
            // 老师语音点评：标记已点评并通知学生（messages 不带 tenant_id，与旧版一致，落默认 0）
            Db::update('homework_submissions', ['status' => 1], 'id = ?', [(int)$submission['id']]);
            Db::insert('messages', [
                'receiver_id' => (int)$submission['student_id'],
                'sender_id' => (int)$reviewer['id'],
                'title' => '作业已点评',
                'content' => "您的{$submission['course_name']}作业收到了{$reviewerName}的语音点评。",
                'msg_type' => MSG_TYPE_HOMEWORK,
                'is_read' => 0,
                'created_at' => date('Y-m-d H:i:s'),
                'extra_data' => json_encode(['type' => 'homework_review', 'submission_id' => (int)$submission['id']], JSON_UNESCAPED_UNICODE),
            ]);
            // 微信订阅消息（未绑定微信或无订阅额度时静默跳过，旧版一致）
            \SubscribeService::notifyHomeworkReview(
                (int)$submission['student_id'],
                (string)$submission['course_name'],
                $reviewerName,
                '老师发来一条语音点评，快去听听吧'
            );
        } else {
            // 学生语音回复：不改作业状态，通知课程老师（无老师则通知本租户管理员）
            $targets = [];
            $course = Db::first('SELECT teacher_id FROM courses WHERE id = ?' . $this->tenantAnd(), [(int)$submission['course_id']]);
            if (!empty($course['teacher_id'])) {
                $targets[] = (int)$course['teacher_id'];
            } else {
                foreach (Db::select('SELECT id FROM users WHERE role = ? AND status = 1' . $this->tenantAnd(), [ROLE_ADMIN]) as $a) {
                    $targets[] = (int)$a['id'];
                }
            }
            foreach (array_unique($targets) as $tid) {
                if ($tid === (int)$reviewer['id']) {
                    continue;
                }
                Db::insert('messages', [
                    'receiver_id' => $tid,
                    'sender_id' => (int)$reviewer['id'],
                    'title' => '学生作业回复',
                    'content' => "{$reviewerName} 在{$submission['course_name']}作业中发送了语音消息。",
                    'msg_type' => MSG_TYPE_HOMEWORK,
                    'is_read' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                    'extra_data' => json_encode(['type' => 'homework_review', 'submission_id' => (int)$submission['id']], JSON_UNESCAPED_UNICODE),
                ]);
            }
        }

        Response::json(['success' => true, 'path' => $filePath]);
    }

    /** 旧版 mp_copybook_ticket：签发一次性字帖上传票据（仅管理员），title 随票据带入 */
    public function copybookTicket(Request $req): never
    {
        if (!Auth::isUserLoggedIn()) {
            Response::json(['success' => false, 'message' => '登录已过期，请刷新页面后重试'], 401);
        }
        if (!Auth::isAdmin()) {
            Response::json(['success' => false, 'message' => '仅管理员可上传字帖'], 403);
        }
        if ($req->method !== 'POST') {
            Response::json(['success' => false, 'message' => '请求方法错误']);
        }

        $title = trim((string)$req->input('title', ''));
        if ($title === '') {
            Response::json(['success' => false, 'message' => '请先填写字帖名称，再选择文件']);
        }
        if (mb_strlen($title) > 100) {
            Response::json(['success' => false, 'message' => '字帖名称过长（最多100字）']);
        }

        $slug = TenantResolver::slug() ?: (string)Session::get('tenant_slug', '');
        if ($slug === '') {
            Response::json(['success' => false, 'message' => '机构会话已失效，请刷新页面后重试']);
        }

        $user = Auth::user();
        try {
            // TTL 1800s：选文件 → 上传全过程；上传失败可凭同一票据重试（旧版一致）
            $ticket = \MiniProgramService::issueCopybookTicket([
                'user_id' => (int)$user['id'],
                'tenant_slug' => $slug,
                'title' => $title,
            ], 1800);
            Response::json(['success' => true, 'ticket' => $ticket]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'message' => '票据签发失败，请稍后重试']);
        }
    }

    /** 旧版 mp_copybook_upload：字帖 PDF 上传回调（凭一次性字帖票据，票据内用户须为管理员） */
    public function copybookUpload(Request $req): never
    {
        $rawTicket = trim((string)($req->input('ticket', $req->query('ticket', ''))));
        $payload = \MiniProgramService::consumeCopybookTicket($rawTicket);
        if (!$payload) {
            Response::json(['success' => false, 'message' => '上传凭证无效或已过期，请返回页面重新发起'], 403);
        }

        $slug = (string)($payload['tenant_slug'] ?? '');
        if ($slug === '' || !TenantResolver::activateTenant($slug)) {
            Response::json(['success' => false, 'message' => '机构无效'], 403);
        }

        $creator = Db::first('SELECT id, role, tenant_id FROM users WHERE id = ? AND status = 1', [(int)($payload['user_id'] ?? 0)]);
        if (!$creator) {
            Response::json(['success' => false, 'message' => '账号无效'], 403);
        }
        if ((int)($creator['tenant_id'] ?? 0) !== (int)TenantResolver::id()) {
            Response::json(['success' => false, 'message' => '账号与机构不匹配'], 403);
        }
        if ((int)$creator['role'] !== ROLE_ADMIN) {
            Response::json(['success' => false, 'message' => '仅管理员可上传字帖'], 403);
        }

        if ($req->method !== 'POST' || empty($_FILES['file'])) {
            Response::json(['success' => false, 'message' => '没有收到字帖文件，请重试']);
        }

        $title = trim((string)($payload['title'] ?? ''));
        $result = createCopybookFromUpload($title, $_FILES['file'], (int)$creator['id']);
        if (empty($result['success'])) {
            // 票据保留：失败后可凭同一票据重试（旧版一致）
            Response::json(['success' => false, 'message' => $result['message'] ?? '上传失败']);
        }

        // 上传成功才销毁票据（旧版一致）
        \MiniProgramService::deleteCopybookTicket($rawTicket);
        Response::json(['success' => true, 'message' => $result['message'] ?? '上传成功']);
    }

    /**
     * 旧版 mp_filesave_ticket：签发字帖下载票据并返回绝对下载 URL。
     * type=2 上传类字帖按原格式下载（pdf/jpg/png，用标题命名）；田字格由 copybook_download 导出 PDF。
     * wx.downloadFile 不带 H5 会话，URL 必须带 app/tenant 参数，由票据内 tenant_slug 还原租户。
     */
    public function filesaveTicket(Request $req): never
    {
        if (!Auth::isUserLoggedIn()) {
            Response::json(['success' => false, 'message' => '登录已过期，请刷新页面后重试'], 401);
        }
        if ($req->method !== 'POST') {
            Response::json(['success' => false, 'message' => '请求方法错误']);
        }

        $id = (int)$req->input('id', 0);
        if ($id <= 0) {
            Response::json(['success' => false, 'message' => '参数错误']);
        }

        $slug = TenantResolver::slug() ?: (string)Session::get('tenant_slug', '');
        if ($slug === '') {
            Response::json(['success' => false, 'message' => '机构会话已失效，请刷新页面后重试']);
        }

        $copybook = getCopybookById($id, Auth::hasRole(ROLE_STUDENT));
        if (!$copybook) {
            Response::json(['success' => false, 'message' => '字帖不存在或已下架']);
        }

        $isFile = (int)($copybook['type'] ?? 1) === 2 && trim((string)($copybook['file_path'] ?? '')) !== '';
        if ($isFile) {
            // 上传的字帖：按原文件格式下载
            $rawPath = (string)$copybook['file_path'];
            $urlPath = parse_url($rawPath, PHP_URL_PATH);
            $ext = strtolower(pathinfo((is_string($urlPath) && $urlPath !== '') ? $urlPath : $rawPath, PATHINFO_EXTENSION));
            if ($ext === 'jpeg') {
                $ext = 'jpg';
            }
            if (!in_array($ext, ['pdf', 'jpg', 'png'], true)) {
                Response::json(['success' => false, 'message' => '暂不支持下载该格式的字帖']);
            }
            $kind = $ext === 'pdf' ? 'pdf' : 'image';
            // 用字帖标题命名，避免把上传时的原始文件名暴露给用户（旧版一致）
            $title = trim((string)($copybook['title'] ?? ''));
            if ($title === '') {
                $title = trim((string)($copybook['file_name'] ?? '')) ?: '字帖';
            }
            $name = strtolower((string)pathinfo($title, PATHINFO_EXTENSION)) === $ext ? $title : $title . '.' . $ext;
        } else {
            // 田字格字帖：由下载接口整本导出 PDF
            $ext = 'pdf';
            $kind = 'pdf';
            $name = (trim((string)($copybook['title'] ?? '')) ?: '字帖') . '.pdf';
        }

        $user = Auth::user();
        try {
            $ticket = \MiniProgramService::issueFileTicket([
                'user_id' => (int)($user['id'] ?? 0),
                'tenant_slug' => $slug,
                'copybook_id' => $id,
                'file_name' => $name,
                'ext' => $ext,
                'kind' => $kind,
            ], 1800);

            // 绝对地址：小程序 wx.downloadFile 只接受 https 完整 URL。
            // P10e 起指向新框架下载路由（票据文件新旧互通；旧站 copybook_download 仍兼容历史票据）。
            $scheme = isHttpsRequest() ? 'https' : 'http';
            $host = (string)($_SERVER['HTTP_HOST'] ?? '');
            $scriptDir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
            $extra = ['ticket' => $ticket, 'app' => 'tenant', 'tenant' => $slug];
            if (!$isFile) {
                $extra['format'] = 'pdf';
            }
            $url = $scheme . '://' . $host . $scriptDir . TenantResolver::url('copybook/download/' . $id, $extra);

            Response::json([
                'success' => true,
                'ticket' => $ticket,
                'name' => $name,
                'ext' => $ext,
                'kind' => $kind,
                'url' => $url,
            ]);
        } catch (\Throwable $e) {
            // 把真实原因带回前端，便于线上定位（方法缺失 / 目录不可写 / 类加载失败，旧版一致）
            $reason = trim((string)$e->getMessage());
            $message = $reason !== ''
                ? '下载凭证签发失败：' . mb_substr($reason, 0, 120)
                : '下载凭证签发失败，请稍后重试';
            Response::json(['success' => false, 'message' => $message]);
        }
    }

    // ---------- 原生页回传（一次性票据鉴权） ----------

    /** 旧版 mp_subscribe_report：订阅授权结果回传，仅对票据声明过且 accept 的类型加额度 */
    public function subscribeReport(Request $req): never
    {
        $rawTicket = trim((string)$req->input('ticket', $req->query('ticket', '')));
        $payload = \MiniProgramService::consumeSubscribeTicket($rawTicket);
        if (!$payload) {
            Response::json(['success' => false, 'message' => '订阅凭证无效或已过期，请重新订阅']);
        }

        $slug = (string)($payload['tenant_slug'] ?? '');
        if ($slug === '' || !TenantResolver::activateTenant($slug)) {
            Response::json(['success' => false, 'message' => '机构无效']);
        }

        $userId = (int)($payload['user_id'] ?? 0);
        $user = Db::first('SELECT id, tenant_id FROM users WHERE id = ? AND status = 1', [$userId]);
        if (!$user || ((int)($user['tenant_id'] ?? 0) !== (int)TenantResolver::id())) {
            Response::json(['success' => false, 'message' => '账号与机构不匹配']);
        }

        $results = json_decode((string)$req->input('results', ''), true);
        if (!is_array($results)) {
            Response::json(['success' => false, 'message' => '授权结果无效']);
        }

        // 只认票据签发时声明过的类型，防止越权为其他类型加额度
        $allowed = array_values(array_intersect(
            (array)($payload['types'] ?? []),
            \SubscribeService::templateKeys()
        ));

        $accepted = [];
        try {
            foreach ($allowed as $key) {
                $decision = strtolower(trim((string)($results[$key] ?? '')));
                if ($decision === 'accept') {
                    \SubscribeService::authorize((int)TenantResolver::id(), $userId, $key);
                    $accepted[] = $key;
                }
            }
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'message' => '订阅结果保存失败，请稍后重试']);
        }

        Response::json(['success' => true, 'accepted' => $accepted]);
    }

    // ---------- 私有工具 ----------

    /** CORS 白名单（环境变量 MP_CORS_ORIGINS，逗号分隔），与旧版一致：不使用 * */
    private function cors(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $allowed = array_filter(array_map('trim', explode(',', (string)(getenv('MP_CORS_ORIGINS') ?: ''))));
        if ($origin !== '' && in_array($origin, $allowed, true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
        }
    }

    private function clientIp(): string
    {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        if (str_contains((string)$ip, ',')) {
            $ip = trim(explode(',', (string)$ip)[0]);
        }
        return (string)$ip;
    }

    /** 等价旧 sqlTenantAnd()：当前租户过滤片段（TENANT_ID<=0 时空串 = 单租户兼容模式） */
    private function tenantAnd(string $alias = ''): string
    {
        $tid = TenantResolver::id();
        if ($tid <= 0) {
            return '';
        }
        $col = ($alias !== '' ? $alias . '.' : '') . 'tenant_id';
        return " AND {$col} = " . (int)$tid . " ";
    }

    /** 与旧版 mp_ticket_login 的 403 页面逐字一致（含返回小程序按钮） */
    private function bridgeErrorPage(string $message): never
    {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>登录已失效</title></head>'
            . '<body style="font-family:-apple-system,BlinkMacSystemFont,\'PingFang SC\',sans-serif;padding:56px 24px;text-align:center;color:#334155">'
            . '<p style="font-size:16px;line-height:1.7">' . $message . '</p>'
            . '<p style="margin-top:28px"><button onclick="backToApp()" '
            . 'style="font-size:16px;padding:12px 28px;border:0;border-radius:24px;background:#0f8a7a;color:#fff">重新进入</button></p>'
            . '<script>function backToApp(){try{if(window.wx&&wx.miniProgram){wx.miniProgram.reLaunch({url:"/pages/home/home"});return}}catch(e){}'
            . 'try{history.back()}catch(e){}}</script>'
            . '</body></html>';
        exit;
    }
}
