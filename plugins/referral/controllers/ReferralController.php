<?php
declare(strict_types=1);

namespace Plugin\referral\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\referral\services\ReferralService;
use Plugin\referral\services\WithdrawService;

/**
 * 推荐佣金（referral.system 功能码域）：
 *   学生/老师端：分销中心、推荐列表、奖励明细、申请提现、提现记录；
 *   教务端（ROLE_ADMIN）：提现审核、佣金设置、推广明细。
 * 业务规则与旧版 pages/{referral_code,referral_list,commission_list,commission_withdraw,
 * commission_withdraw_list,commission_withdraw_review,commission_settings,promotion_details}.php 一致。
 */
final class ReferralController
{
    // ---------- 学生 / 老师端 ----------

    /** 分销中心（旧 referral_code）：统计 + 推荐码/链接/二维码 + 入口。海报编辑器随海报域后续迁移，此处提供二维码外链。 */
    public function code(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $user = Auth::user();
        $uid = (int)$user['id'];

        $userInfo = Db::first(
            'SELECT referral_code, commission_balance FROM users WHERE id = ? AND tenant_id = ?',
            [$uid, $tenantId]
        );
        if ($userInfo === null) {
            Response::notFound('用户不存在');
        }
        if (empty($userInfo['referral_code'])) {
            $newCode = ReferralService::generateReferralCode($uid);
            Db::update('users', ['referral_code' => $newCode], 'id = ?', [$uid]);
            $userInfo['referral_code'] = $newCode;
        }

        $code = (string)$userInfo['referral_code'];
        $referralLink = ReferralService::referralLink($code);

        $referralCount = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $paidCount = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND status = ? AND tenant_id = ?', [$uid, ReferralService::REF_PAID, $tenantId]);
        $totalLessons = (int)Db::scalar('SELECT COALESCE(SUM(lessons), 0) FROM commissions WHERE referrer_id = ? AND status = 1 AND tenant_id = ?', [$uid, $tenantId]);

        $setting = Db::first('SELECT * FROM commission_settings WHERE role_type = ? AND tenant_id = ?', [(int)$user['role'], $tenantId]);
        $isLessonsMode = $setting !== null && (int)$setting['commission_type'] === ReferralService::TYPE_LESSONS;

        Response::html(view('referral::code', [
            'code' => $code,
            'referralLink' => $referralLink,
            'qrUrl' => ReferralService::qrUrl($referralLink),
            'referralCount' => $referralCount,
            'paidCount' => $paidCount,
            'totalLessons' => $totalLessons,
            'balance' => (float)$userInfo['commission_balance'],
            'isLessonsMode' => $isLessonsMode,
        ]));
    }

    /** 我的推荐列表（旧 referral_list） */
    public function list(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $uid = (int)(Auth::user()['id'] ?? 0);
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 15;

        $total = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $rows = Db::select(
            'SELECT r.*, u.real_name, u.phone FROM referrals r
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE r.referrer_id = ? AND r.tenant_id = ?
             ORDER BY r.created_at DESC LIMIT ' . (($page - 1) * $perPage) . ", {$perPage}",
            [$uid, $tenantId]
        );

        Response::html(view('referral::list', [
            'rows' => $rows,
            'page' => $page,
            'pages' => (int)ceil($total / $perPage),
        ]));
    }

    /** 奖励明细（旧 commission_list）：余额/累计 + 最近推荐（前10）+ 佣金流水（分页） */
    public function commissions(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $user = Auth::user();
        $uid = (int)$user['id'];
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 15;

        $totalAmount = (float)Db::scalar('SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE referrer_id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $totalLessons = (int)Db::scalar('SELECT COALESCE(SUM(lessons), 0) FROM commissions WHERE referrer_id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $balanceRow = Db::first('SELECT commission_balance FROM users WHERE id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $referralCount = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $paidCount = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND status = ? AND tenant_id = ?', [$uid, ReferralService::REF_PAID, $tenantId]);

        $setting = Db::first('SELECT * FROM commission_settings WHERE role_type = ? AND tenant_id = ?', [(int)$user['role'], $tenantId]);
        $isLessonsMode = $setting !== null && (int)$setting['commission_type'] === ReferralService::TYPE_LESSONS;

        $total = (int)Db::scalar('SELECT COUNT(*) FROM commissions WHERE referrer_id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $rows = Db::select(
            'SELECT c.*, u.real_name AS referee_name FROM commissions c
             LEFT JOIN referrals r ON c.referral_id = r.id
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE c.referrer_id = ? AND c.tenant_id = ?
             ORDER BY c.created_at DESC LIMIT ' . (($page - 1) * $perPage) . ", {$perPage}",
            [$uid, $tenantId]
        );
        $recentReferrals = Db::select(
            'SELECT r.*, u.real_name, u.phone FROM referrals r
             LEFT JOIN users u ON r.referee_id = u.id
             WHERE r.referrer_id = ? AND r.tenant_id = ?
             ORDER BY r.created_at DESC LIMIT 10',
            [$uid, $tenantId]
        );

        Response::html(view('referral::commissions', [
            'balance' => (float)($balanceRow['commission_balance'] ?? 0),
            'totalAmount' => $totalAmount,
            'totalLessons' => $totalLessons,
            'referralCount' => $referralCount,
            'paidCount' => $paidCount,
            'isLessonsMode' => $isLessonsMode,
            'recentReferrals' => $recentReferrals,
            'rows' => $rows,
            'page' => $page,
            'pages' => (int)ceil($total / $perPage),
        ]));
    }

    /** 申请提现（旧 commission_withdraw）：GET 表单 + POST 提交 */
    public function withdraw(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $user = Auth::user();
        $uid = (int)$user['id'];
        $error = '';

        $balanceRow = Db::first('SELECT commission_balance FROM users WHERE id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $balance = round((float)($balanceRow['commission_balance'] ?? 0), 2);
        $cashMode = WithdrawService::isCashMode((int)$user['role'], $tenantId);

        if ($req->method === 'POST') {
            if (!$cashMode) {
                $error = '当前为课时奖励模式，不支持现金提现';
            } else {
                $result = WithdrawService::apply(
                    $uid,
                    (float)$req->input('amount', 0),
                    (string)$req->input('payee_name', ''),
                    (string)$req->input('payee_account', ''),
                    (string)$req->input('payee_channel', ''),
                    trim((string)$req->input('apply_remark', ''))
                );
                if (!empty($result['ok'])) {
                    Response::redirect($this->url('/withdraw-list'));
                }
                $error = (string)($result['message'] ?? '提交失败');
                $balanceRow = Db::first('SELECT commission_balance FROM users WHERE id = ? AND tenant_id = ?', [$uid, $tenantId]);
                $balance = round((float)($balanceRow['commission_balance'] ?? 0), 2);
            }
        }

        Response::html(view('referral::withdraw', [
            'balance' => $balance,
            'cashMode' => $cashMode,
            'error' => $error,
            'realName' => (string)($user['real_name'] ?? ''),
            'old' => [
                'amount' => (string)$req->input('amount', ''),
                'payee_name' => (string)$req->input('payee_name', ''),
                'payee_account' => (string)$req->input('payee_account', ''),
                'payee_channel' => (string)$req->input('payee_channel', ''),
                'apply_remark' => (string)$req->input('apply_remark', ''),
            ],
        ]));
    }

    /** 我的提现记录（旧 commission_withdraw_list） */
    public function withdrawList(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $uid = (int)(Auth::user()['id'] ?? 0);
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 15;

        $total = (int)Db::scalar('SELECT COUNT(*) FROM commission_withdrawals WHERE user_id = ? AND tenant_id = ?', [$uid, $tenantId]);
        $rows = Db::select(
            'SELECT * FROM commission_withdrawals WHERE user_id = ? AND tenant_id = ? ORDER BY id DESC LIMIT ' . (($page - 1) * $perPage) . ", {$perPage}",
            [$uid, $tenantId]
        );

        Response::html(view('referral::withdraw_list', [
            'rows' => $rows,
            'page' => $page,
            'pages' => (int)ceil($total / $perPage),
        ]));
    }

    // ---------- 教务端（ROLE_ADMIN） ----------

    /** 提现审核（旧 commission_withdraw_review）：tab 过滤 + 通过/拒绝/上传凭证完结 */
    public function withdrawReview(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $adminId = (int)(Auth::user()['id'] ?? 0);
        $error = '';
        $tab = (string)$req->query('tab', 'pending');
        if (!in_array($tab, ['pending', 'approved', 'done', 'all'], true)) {
            $tab = 'pending';
        }

        if ($req->method === 'POST') {
            $op = trim((string)$req->input('op', ''));
            $id = (int)$req->input('id', 0);
            if ($id <= 0) {
                $error = '无效申请';
            } elseif ($op === 'approve' || $op === 'reject') {
                $result = WithdrawService::review($id, $op, $adminId, trim((string)$req->input('reject_reason', '')));
                if (!empty($result['ok'])) {
                    Response::redirect($this->url('/withdraw-review', ['tab' => $tab]));
                }
                $error = (string)($result['message'] ?? '操作失败');
            } elseif ($op === 'complete') {
                $file = $_FILES['voucher'] ?? null;
                if (!$file || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    $error = '请上传打款凭证（图片或 PDF）';
                } else {
                    $result = WithdrawService::complete($id, $adminId, $file);
                    if (!empty($result['ok'])) {
                        Response::redirect($this->url('/withdraw-review', ['tab' => 'done']));
                    }
                    $error = (string)($result['message'] ?? '完结失败');
                }
            } else {
                $error = '未知操作';
            }
        }

        $statusFilter = match ($tab) {
            'pending' => ' AND w.status = 0',
            'approved' => ' AND w.status = 1',
            'done' => ' AND w.status IN (2, 3)',
            default => '',
        };

        $page = max(1, (int)$req->query('page', 1));
        $perPage = 20;
        $total = (int)Db::scalar("SELECT COUNT(*) FROM commission_withdrawals w WHERE 1=1{$statusFilter} AND w.tenant_id = ?", [$tenantId]);
        $rows = Db::select(
            "SELECT w.*, u.real_name AS user_name, u.username, u.phone
             FROM commission_withdrawals w
             LEFT JOIN users u ON u.id = w.user_id
             WHERE 1=1{$statusFilter} AND w.tenant_id = ?
             ORDER BY w.id DESC LIMIT " . (($page - 1) * $perPage) . ", {$perPage}",
            [$tenantId]
        );
        $counts = [
            'pending' => (int)Db::scalar('SELECT COUNT(*) FROM commission_withdrawals WHERE status = 0 AND tenant_id = ?', [$tenantId]),
            'approved' => (int)Db::scalar('SELECT COUNT(*) FROM commission_withdrawals WHERE status = 1 AND tenant_id = ?', [$tenantId]),
        ];

        Response::html(view('referral::withdraw_review', [
            'tab' => $tab,
            'counts' => $counts,
            'rows' => $rows,
            'error' => $error,
            'page' => $page,
            'pages' => (int)ceil($total / $perPage),
        ]));
    }

    /** 佣金规则设置（旧 commission_settings）：学生奖励（金额/课时二选一）+ 老师佣金（固定/比例） */
    public function settings(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $error = '';

        if ($req->method === 'POST') {
            $studentType = (int)$req->input('student_type', ReferralService::TYPE_FIXED);
            $studentMoneyValue = (float)$req->input('student_money_value', 0);
            $studentLessonsValue = (int)$req->input('student_lessons_value', 0);
            $teacherType = (int)$req->input('teacher_type', ReferralService::TYPE_FIXED);
            $teacherValue = (float)$req->input('teacher_value', 0);

            $valid = true;
            if ($studentType === ReferralService::TYPE_FIXED && $studentMoneyValue <= 0) {
                $error = '学生推荐固定金额必须大于0';
                $valid = false;
            }
            if ($valid && $studentType === ReferralService::TYPE_LESSONS && $studentLessonsValue <= 0) {
                $error = '学生推荐增加课时必须大于0';
                $valid = false;
            }
            if ($valid && $teacherValue <= 0) {
                $error = '老师推荐佣金值必须大于0';
                $valid = false;
            }
            if ($valid && $teacherType === ReferralService::TYPE_PERCENT && $teacherValue > 100) {
                $error = '老师推荐百分比不能超过100%';
                $valid = false;
            }

            if ($valid) {
                if ($teacherType === ReferralService::TYPE_PERCENT) {
                    $teacherValue = floor($teacherValue); // 按比例只取整数（与旧版一致）
                }
                Db::transaction(function () use ($studentType, $studentMoneyValue, $studentLessonsValue, $teacherType, $teacherValue, $tenantId): void {
                    $this->saveSetting(1, $studentType, $studentMoneyValue, $studentLessonsValue, $tenantId);
                    $this->saveSetting(2, $teacherType, $teacherValue, 0, $tenantId);
                });
                // 旧版 setFlashMessage('success', '佣金设置已保存')，同 session 键
                \App\Auth\Session::set('flash', ['type' => 'success', 'message' => '佣金设置已保存']);
                Response::redirect($this->url('/settings'));
            }
        }

        $studentSetting = Db::first('SELECT * FROM commission_settings WHERE role_type = 1 AND tenant_id = ?', [$tenantId]);
        $teacherSetting = Db::first('SELECT * FROM commission_settings WHERE role_type = 2 AND tenant_id = ?', [$tenantId]);

        Response::html(view('referral::settings', [
            'student' => $studentSetting,
            'teacher' => $teacherSetting,
            'error' => $error,
        ]));
    }

    /** 推广明细总览（旧 promotion_details）：推荐关系 / 用户佣金 / 推广人佣金 三个 tab */
    public function details(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 30;
        $tab = (string)$req->query('tab', 'referrals');
        if (!in_array($tab, ['referrals', 'commissions', 'promoter_commissions'], true)) {
            $tab = 'referrals';
        }

        $referralTotal = (int)Db::scalar('SELECT COUNT(*) FROM referrals WHERE tenant_id = ?', [$tenantId]);
        $commissionTotal = (int)Db::scalar('SELECT COUNT(*) FROM commissions WHERE tenant_id = ?', [$tenantId]);
        $promoterCommissionTotal = (int)Db::scalar('SELECT COUNT(*) FROM promoter_commissions WHERE tenant_id = ?', [$tenantId]);

        $listTotal = match ($tab) {
            'referrals' => $referralTotal,
            'commissions' => $commissionTotal,
            default => $promoterCommissionTotal,
        };
        $offset = ($page - 1) * $perPage;

        $referrals = $commissions = $promoterCommissions = [];
        if ($tab === 'referrals') {
            $referrals = Db::select(
                "SELECT r.*,
                        COALESCE(NULLIF(u_ref.real_name, ''), p.name, '未知') AS referrer_name,
                        COALESCE(NULLIF(u_ref.phone, ''), p.phone, '-') AS referrer_phone,
                        COALESCE(u_rf.real_name, '未知') AS referee_name,
                        COALESCE(u_rf.phone, '-') AS referee_phone,
                        CASE WHEN r.promoter_id IS NOT NULL AND r.promoter_id > 0 THEN '推广人' ELSE '用户推荐' END AS source_label
                 FROM referrals r
                 LEFT JOIN users u_ref ON r.referrer_id = u_ref.id AND r.referrer_id > 0
                 LEFT JOIN promoters p ON r.promoter_id = p.id
                 LEFT JOIN users u_rf ON r.referee_id = u_rf.id
                 WHERE r.tenant_id = ?
                 ORDER BY r.created_at DESC LIMIT {$offset}, {$perPage}",
                [$tenantId]
            );
        } elseif ($tab === 'commissions') {
            $commissions = Db::select(
                "SELECT c.*, COALESCE(u.real_name, '未知') AS referrer_name, COALESCE(u_rf.real_name, '-') AS referee_name
                 FROM commissions c
                 LEFT JOIN users u ON c.referrer_id = u.id
                 LEFT JOIN referrals r ON c.referral_id = r.id
                 LEFT JOIN users u_rf ON r.referee_id = u_rf.id
                 WHERE c.tenant_id = ?
                 ORDER BY c.created_at DESC LIMIT {$offset}, {$perPage}",
                [$tenantId]
            );
        } else {
            $promoterCommissions = Db::select(
                "SELECT pc.*, COALESCE(p.name, '未知') AS promoter_name, COALESCE(u_rf.real_name, '-') AS referee_name
                 FROM promoter_commissions pc
                 LEFT JOIN promoters p ON pc.promoter_id = p.id
                 LEFT JOIN referrals r ON pc.referral_id = r.id
                 LEFT JOIN users u_rf ON r.referee_id = u_rf.id
                 WHERE pc.tenant_id = ?
                 ORDER BY pc.created_at DESC LIMIT {$offset}, {$perPage}",
                [$tenantId]
            );
        }

        Response::html(view('referral::details', [
            'tab' => $tab,
            'referralTotal' => $referralTotal,
            'commissionTotal' => $commissionTotal,
            'promoterCommissionTotal' => $promoterCommissionTotal,
            'referrals' => $referrals,
            'commissions' => $commissions,
            'promoterCommissions' => $promoterCommissions,
            'page' => $page,
            'pages' => (int)ceil($listTotal / $perPage),
        ]));
    }

    // ---------- 私有 ----------

    /** 保存某角色的佣金设置（存在则更新，不存在则插入；与旧版逐字段一致） */
    private function saveSetting(int $roleType, int $type, float $value, int $lessons, int $tenantId): void
    {
        $existing = Db::first('SELECT id FROM commission_settings WHERE role_type = ? AND tenant_id = ?', [$roleType, $tenantId]);
        $data = $roleType === 1
            ? ['commission_type' => $type, 'commission_value' => $value, 'commission_lessons' => $lessons]
            : ['commission_type' => $type, 'commission_value' => $value];
        if ($existing !== null) {
            Db::update('commission_settings', $data, 'id = ? AND tenant_id = ?', [(int)$existing['id'], $tenantId]);
        } else {
            Db::insert('commission_settings', [...$data, 'role_type' => $roleType, 'tenant_id' => $tenantId]);
        }
    }

    public function url(string $path = ''): string
    {
        return TenantResolver::url('/referral' . $path);
    }
}
