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
        Response::json(\MiniProgramService::getTenantPayload($slug, $includeQr));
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
                Response::redirect(TenantResolver::legacyUrl('home'));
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
            Response::redirect(TenantResolver::legacyUrl('promoter_home'));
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
        Response::redirect(TenantResolver::legacyUrl('home'));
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
            'SELECT id, student_id FROM homework_submissions WHERE id = ?' . $this->tenantAnd('hs'),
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
