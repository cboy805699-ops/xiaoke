<?php
declare(strict_types=1);

namespace Plugin\referral\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\referral\services\ReferralService;

/**
 * 推广人（promoter.system 功能码域）：
 *   推广人端（独立会话 $_SESSION['promoter_id']，由旧站登录页写入——新旧共用会话）：
 *     推广中心、我的推荐、佣金记录、退出；
 *   管理端（ROLE_ADMIN）：推广人管理（增删改/详情/按人设佣金规则/核销清零）。
 * 对应旧 pages/promoter_*.php，业务规则一致。
 */
final class PromoterController
{
    // ---------- 推广人端 ----------

    /** 推广中心（旧 promoter_home） */
    public function home(Request $req): never
    {
        $promoter = $this->currentPromoter();
        $tenantId = TenantResolver::id();

        $totalReferrals = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE promoter_id = ? AND tenant_id = ?', [$promoter['id'], $tenantId]);
        $paidReferrals = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE promoter_id = ? AND status = 2 AND tenant_id = ?', [$promoter['id'], $tenantId]);
        $recentReferrals = Db::select(
            'SELECT r.*, u.real_name, u.phone FROM referrals r
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE r.promoter_id = ? AND r.tenant_id = ?
             ORDER BY r.created_at DESC LIMIT 10',
            [$promoter['id'], $tenantId]
        );
        $recentCommissions = Db::select(
            'SELECT pc.*, u.real_name AS referee_name FROM promoter_commissions pc
             LEFT JOIN referrals r ON pc.referral_id = r.id
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE pc.promoter_id = ? AND pc.tenant_id = ?
             ORDER BY pc.created_at DESC LIMIT 10',
            [$promoter['id'], $tenantId]
        );
        $referralLink = ReferralService::referralLink((string)$promoter['code']);

        Response::html(view('referral::promoter_home', [
            'promoter' => $promoter,
            'totalReferrals' => $totalReferrals,
            'paidReferrals' => $paidReferrals,
            'recentReferrals' => $recentReferrals,
            'recentCommissions' => $recentCommissions,
            'referralLink' => $referralLink,
        ]));
    }

    /** 推广人推荐记录（旧 promoter_referrals，分页 20） */
    public function referrals(Request $req): never
    {
        $promoter = $this->currentPromoter();
        $tenantId = TenantResolver::id();
        $page = max(1, (int)$req->query('page', 1));
        $pageSize = 20;

        $total = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE promoter_id = ? AND tenant_id = ?', [$promoter['id'], $tenantId]);
        $rows = Db::select(
            'SELECT r.*, u.real_name, u.phone FROM referrals r
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE r.promoter_id = ? AND r.tenant_id = ?
             ORDER BY r.created_at DESC LIMIT ' . (($page - 1) * $pageSize) . ", {$pageSize}",
            [$promoter['id'], $tenantId]
        );

        Response::html(view('referral::promoter_referrals', [
            'rows' => $rows,
            'page' => $page,
            'pages' => (int)ceil($total / $pageSize),
        ]));
    }

    /** 推广人佣金记录（旧 promoter_commissions）：课时模式显示累计课时 */
    public function commissions(Request $req): never
    {
        $promoter = $this->currentPromoter();
        $tenantId = TenantResolver::id();
        $page = max(1, (int)$req->query('page', 1));
        $pageSize = 20;

        $totalReferrals = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE promoter_id = ? AND tenant_id = ?', [$promoter['id'], $tenantId]);
        $paidReferrals = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE promoter_id = ? AND status = 2 AND tenant_id = ?', [$promoter['id'], $tenantId]);

        $total = (int)Db::scalar('SELECT COUNT(*) FROM promoter_commissions WHERE promoter_id = ? AND tenant_id = ?', [$promoter['id'], $tenantId]);
        $rows = Db::select(
            'SELECT pc.*, u.real_name AS referee_name FROM promoter_commissions pc
             LEFT JOIN referrals r ON pc.referral_id = r.id
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE pc.promoter_id = ? AND pc.tenant_id = ?
             ORDER BY pc.created_at DESC LIMIT ' . (($page - 1) * $pageSize) . ", {$pageSize}",
            [$promoter['id'], $tenantId]
        );

        Response::html(view('referral::promoter_commissions', [
            'promoter' => $promoter,
            'totalReferrals' => $totalReferrals,
            'paidReferrals' => $paidReferrals,
            'rows' => $rows,
            'page' => $page,
            'pages' => (int)ceil($total / $pageSize),
        ]));
    }

    /** 推广人退出（旧 promoter_logout）：只清推广人会话，不影响同会话中的机构用户身份 */
    public function logout(): never
    {
        Auth::clearPromoter();
        Response::redirect(TenantResolver::legacyUrl('login'));
    }

    // ---------- 管理端（ROLE_ADMIN） ----------

    /** 推广人列表（旧 promoter_list subaction=list） */
    public function index(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $msg = (string)$req->query('msg', '');
        $rows = Db::select(
            "SELECT p.*,
                    (SELECT COUNT(*) FROM referrals WHERE promoter_id = p.id AND tenant_id = " . (int)$tenantId . ") AS ref_total,
                    (SELECT COUNT(*) FROM referrals WHERE promoter_id = p.id AND status = 2 AND tenant_id = " . (int)$tenantId . ") AS ref_paid
             FROM promoters p
             WHERE p.tenant_id = ?
             ORDER BY p.created_at DESC",
            [$tenantId]
        );
        Response::html(view('referral::promoter_list', ['rows' => $rows, 'msg' => $msg]));
    }

    /** 添加表单 / 保存（旧 subaction=add，GET 表单 + POST 提交） */
    public function create(Request $req): never
    {
        if ($req->method === 'POST') {
            $error = $this->validatePromoter($req, null);
            if ($error === null) {
                $code = trim((string)$req->input('code', ''));
                if ($code === '') {
                    $code = 'P' . strtoupper(substr(md5(uniqid('', true)), 0, 6));
                }
                Db::insert('promoters', [
                    'tenant_id' => TenantResolver::id(),
                    'username' => trim((string)$req->input('username', '')),
                    'password' => password_hash((string)$req->input('password', ''), PASSWORD_DEFAULT),
                    'name' => trim((string)$req->input('name', '')),
                    'phone' => trim((string)$req->input('phone', '')),
                    'code' => $code,
                    'status' => (int)$req->input('status', 1) === 0 ? 0 : 1,
                    'commission_type' => (int)$req->input('commission_type', 1),
                    'commission_value' => (float)$req->input('commission_value', 0),
                    'commission_lessons' => (int)$req->input('commission_lessons', 0),
                ]);
                Response::redirect($this->url('/promoters'));
            }
            $this->form(null, $req, [$error]);
        }
        $this->form(null, $req, []);
    }

    /** 编辑表单 / 保存（旧 subaction=edit） */
    public function edit(Request $req, string $id): never
    {
        $promoter = $this->findPromoter($id);
        if ($promoter === null) {
            Response::redirect($this->url('/promoters'));
        }
        if ($req->method === 'POST') {
            $error = $this->validatePromoter($req, $promoter);
            if ($error === null) {
                $data = [
                    'username' => trim((string)$req->input('username', '')),
                    'name' => trim((string)$req->input('name', '')),
                    'phone' => trim((string)$req->input('phone', '')),
                    'status' => (int)$req->input('status', 1) === 0 ? 0 : 1,
                    'commission_type' => (int)$req->input('commission_type', 1),
                    'commission_value' => (float)$req->input('commission_value', 0),
                    'commission_lessons' => (int)$req->input('commission_lessons', 0),
                ];
                $code = trim((string)$req->input('code', ''));
                if ($code !== '') {
                    $data['code'] = $code; // 留空不改推荐码（与旧版一致）
                }
                $password = (string)$req->input('password', '');
                if ($password !== '') {
                    $data['password'] = password_hash($password, PASSWORD_DEFAULT);
                }
                Db::update('promoters', $data, 'id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
                Response::redirect($this->url('/promoters'));
            }
            $this->form($promoter, $req, [$error]);
        }
        $this->form($promoter, $req, []);
    }

    /** 推广人详情（旧 subaction=detail）：推荐记录 + 佣金记录（前 20） */
    public function detail(Request $req, string $id): never
    {
        $promoter = $this->findPromoter($id);
        if ($promoter === null) {
            Response::redirect($this->url('/promoters'));
        }
        $tenantId = TenantResolver::id();
        $referrals = Db::select(
            'SELECT r.*, u.real_name, u.phone FROM referrals r
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE r.promoter_id = ? AND r.tenant_id = ?
             ORDER BY r.created_at DESC',
            [(int)$id, $tenantId]
        );
        $commissions = Db::select(
            'SELECT pc.*, u.real_name AS referee_name FROM promoter_commissions pc
             LEFT JOIN referrals r ON pc.referral_id = r.id
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE pc.promoter_id = ? AND pc.tenant_id = ?
             ORDER BY pc.created_at DESC LIMIT 20',
            [(int)$id, $tenantId]
        );
        Response::html(view('referral::promoter_detail', [
            'promoter' => $promoter,
            'referrals' => $referrals,
            'commissions' => $commissions,
        ]));
    }

    /** 删除（旧 subaction=delete） */
    public function delete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM promoters WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url('/promoters', ['msg' => 'deleted']));
    }

    /** 核销佣金（旧 subaction=settle）：累计佣金/课时清零（线下已发放） */
    public function settle(Request $req, string $id): never
    {
        $promoter = $this->findPromoter($id);
        if ($promoter !== null && (float)$promoter['total_commission'] > 0) {
            Db::update('promoters', ['total_commission' => 0, 'total_lessons' => 0], 'id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
            Response::redirect($this->url('/promoters', ['msg' => 'settled']));
        }
        Response::redirect($this->url('/promoters'));
    }

    // ---------- 私有 ----------

    /** 当前推广人（会话 promoter_id；账号不存在或禁用时清会话跳登录，与旧版一致） */
    private function currentPromoter(): array
    {
        $session = Auth::promoter();
        if ($session === null) {
            Response::redirect(TenantResolver::legacyUrl('login'));
        }
        $promoter = Db::first('SELECT * FROM promoters WHERE id = ?', [$session['id']]);
        if ($promoter === null || (int)$promoter['status'] !== 1) {
            Auth::clearPromoter();
            Response::redirect(TenantResolver::legacyUrl('login'));
        }
        return $promoter;
    }

    private function findPromoter(string $id): ?array
    {
        return Db::first('SELECT * FROM promoters WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
    }

    /**
     * 推广人表单校验（与旧版一致）：用户名/姓名必填、百分比 0-100、手机号格式、
     * 用户名在 promoters 内唯一（编辑时排除自身）、推荐码在 promoters.code 与 users.referral_code 全局唯一。
     * @return string|null 错误消息；null 表示通过
     */
    private function validatePromoter(Request $req, ?array $current): ?string
    {
        $username = trim((string)$req->input('username', ''));
        $name = trim((string)$req->input('name', ''));
        $phone = trim((string)$req->input('phone', ''));
        $code = trim((string)$req->input('code', ''));
        $type = (int)$req->input('commission_type', 1);
        $value = (float)$req->input('commission_value', 0);

        if ($username === '' || $name === '') {
            return '请填写用户名和姓名';
        }
        if ($type === ReferralService::TYPE_PERCENT && ($value < 0 || $value > 100)) {
            return '百分比佣金必须在 0-100 之间';
        }
        if ($phone !== '' && !preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return '请输入正确的手机号';
        }
        if ($current === null && (string)$req->input('password', '') === '') {
            return '请填写密码';
        }
        $tenantId = TenantResolver::id();
        $exclude = $current !== null ? ' AND id != ' . (int)$current['id'] : '';
        if ((int)Db::scalar("SELECT COUNT(*) FROM promoters WHERE username = ? AND tenant_id = ?{$exclude}", [$username, $tenantId]) > 0) {
            return '用户名已存在';
        }
        if ($code !== '') {
            $codeExists = (int)Db::scalar("SELECT COUNT(*) FROM promoters WHERE code = ? AND tenant_id = ?{$exclude}", [$code, $tenantId])
                + (int)Db::scalar('SELECT COUNT(*) FROM users WHERE referral_code = ? AND tenant_id = ?', [$code, $tenantId]);
            if ($codeExists > 0) {
                return '推荐码已存在';
            }
        }
        return null;
    }

    private function form(?array $item, Request $req, array $errors): never
    {
        Response::html(view('referral::promoter_form', [
            'item' => $item,
            'errors' => $errors,
            'values' => [
                'username' => (string)$req->input('username', $item['username'] ?? ''),
                'name' => (string)$req->input('name', $item['name'] ?? ''),
                'phone' => (string)$req->input('phone', $item['phone'] ?? ''),
                'code' => (string)$req->input('code', $item['code'] ?? ''),
                'status' => (int)$req->input('status', (int)($item['status'] ?? 1)),
                'commission_type' => (int)$req->input('commission_type', (int)($item['commission_type'] ?? 1)),
                'commission_value' => (float)$req->input('commission_value', (float)($item['commission_value'] ?? 0)),
                'commission_lessons' => (int)$req->input('commission_lessons', (int)($item['commission_lessons'] ?? 0)),
            ],
            'action' => $this->url($item === null ? '/promoters/add' : '/promoters/edit/' . $item['id']),
        ]));
    }

    public function url(string $path = ''): string
    {
        return TenantResolver::url('/referral' . $path);
    }
}
