<?php
declare(strict_types=1);

namespace Plugin\referral\services;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 佣金提现（迁移自旧 modules/withdraw_helper.php）：
 * 线下流程：申请（冻结余额）→ 管理审核 → 线下打款 → 上传凭证完结；拒绝退回余额。
 * 状态机：0 待审核 → 1 已通过待打款 → 3 已打款；0 → 2 已拒绝（余额退回）。
 * 同一用户存在进行中（0/1）申请时禁止再次申请。
 */
final class WithdrawService
{
    public const STATUS_PENDING = 0;
    public const STATUS_APPROVED = 1;
    public const STATUS_REJECTED = 2;
    public const STATUS_PAID = 3;

    public static function label(int $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => '待审核',
            self::STATUS_APPROVED => '已通过·待打款',
            self::STATUS_REJECTED => '已拒绝',
            self::STATUS_PAID => '已打款',
            default => '未知',
        };
    }

    /** 该角色佣金是否为现金模式（课时奖励模式不允许提现；无设置行默认允许。与旧 isCashCommissionMode 一致） */
    public static function isCashMode(int $role, int $tenantId): bool
    {
        $setting = Db::first(
            'SELECT commission_type FROM commission_settings WHERE role_type = ? AND tenant_id = ?',
            [$role, $tenantId]
        );
        if ($setting === null) {
            return true;
        }
        return (int)$setting['commission_type'] !== ReferralService::TYPE_LESSONS;
    }

    /**
     * 申请提现（旧 applyCommissionWithdraw）。
     * @return array{ok:bool,message?:string,id?:int}
     */
    public static function apply(int $userId, float $amount, string $payeeName, string $payeeAccount, string $payeeChannel, string $remark = ''): array
    {
        $tenantId = TenantResolver::id();
        $amount = round($amount, 2);
        if ($amount < 1) {
            return ['ok' => false, 'message' => '最低提现金额为 1 元'];
        }
        $user = Db::first(
            'SELECT id, role, commission_balance, real_name, status FROM users WHERE id = ?',
            [$userId]
        );
        if (!$user || (int)$user['status'] !== 1) {
            return ['ok' => false, 'message' => '账号不可用'];
        }
        if (!self::isCashMode((int)$user['role'], $tenantId)) {
            return ['ok' => false, 'message' => '当前为课时奖励模式，不支持现金提现'];
        }
        $balance = round((float)$user['commission_balance'], 2);
        if ($amount > $balance) {
            return ['ok' => false, 'message' => '余额不足，当前可提现 ¥' . number_format($balance, 2, '.', '')];
        }
        $payeeName = trim($payeeName);
        $payeeAccount = trim($payeeAccount);
        $payeeChannel = trim($payeeChannel);
        if ($payeeName === '' || $payeeAccount === '') {
            return ['ok' => false, 'message' => '请填写收款人姓名和账号'];
        }
        if ($payeeChannel === '') {
            $payeeChannel = '其他';
        }

        $pending = (int)Db::scalar(
            'SELECT COUNT(*) FROM commission_withdrawals WHERE user_id = ? AND status IN (0, 1) AND tenant_id = ?',
            [$userId, $tenantId]
        );
        if ($pending > 0) {
            return ['ok' => false, 'message' => '您有进行中的提现申请，请等待处理完成后再申请'];
        }

        try {
            $id = 0;
            Db::transaction(function () use ($userId, $amount, $payeeName, $payeeAccount, $payeeChannel, $remark, $tenantId, &$id): void {
                // FOR UPDATE 锁行二次校验余额（与旧版一致）
                $locked = Db::first(
                    'SELECT id, commission_balance FROM users WHERE id = ? FOR UPDATE',
                    [$userId]
                );
                $bal = round((float)($locked['commission_balance'] ?? 0), 2);
                if ($amount > $bal) {
                    throw new \RuntimeException('余额不足');
                }
                Db::execute(
                    'UPDATE users SET commission_balance = commission_balance - ? WHERE id = ?',
                    [$amount, $userId]
                );
                $id = Db::insert('commission_withdrawals', [
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'amount' => $amount,
                    'status' => self::STATUS_PENDING,
                    'payee_name' => mb_substr($payeeName, 0, 50),
                    'payee_account' => mb_substr($payeeAccount, 0, 100),
                    'payee_channel' => mb_substr($payeeChannel, 0, 40),
                    'apply_remark' => $remark !== '' ? mb_substr($remark, 0, 255) : null,
                ]);
            });
            return ['ok' => true, 'id' => (int)$id, 'message' => '提现申请已提交，请等待审核'];
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage() === '余额不足' ? '余额不足' : '提交失败，请稍后重试'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '提交失败，请稍后重试'];
        }
    }

    /**
     * 待处理提现计数（旧 modules/withdraw_helper.php:244 countPendingWithdrawals）：
     * status IN (0,1)（待审核/已通过待打款），异常返 0；仅管理首页「提现审核」角标使用。
     */
    public static function pendingReviewCount(int $tenantId): int
    {
        try {
            return (int)Db::scalar(
                'SELECT COUNT(*) FROM commission_withdrawals WHERE tenant_id = ? AND status IN (0, 1)',
                [$tenantId]
            );
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * 审核：通过 / 拒绝（退回余额）（旧 reviewCommissionWithdraw）。
     * @return array{ok:bool,message?:string}
     */
    public static function review(int $id, string $op, int $adminId, string $rejectReason = ''): array
    {
        $tenantId = TenantResolver::id();
        $row = Db::first(
            'SELECT * FROM commission_withdrawals WHERE id = ? AND tenant_id = ?',
            [$id, $tenantId]
        );
        if (!$row) {
            return ['ok' => false, 'message' => '申请不存在'];
        }
        if ((int)$row['status'] !== self::STATUS_PENDING) {
            return ['ok' => false, 'message' => '该申请已处理'];
        }

        if ($op === 'approve') {
            // 2026-12-14 PM 裁定白6：原子状态翻转（AND status=0），防并发双审核/与 reject 竞态
            $affected = Db::update('commission_withdrawals', [
                'status' => self::STATUS_APPROVED,
                'reviewed_by' => $adminId,
                'reviewed_at' => date('Y-m-d H:i:s'),
            ], 'id = ? AND tenant_id = ? AND status = ?', [$id, $tenantId, self::STATUS_PENDING]);
            if ($affected === 0) {
                return ['ok' => false, 'message' => '该申请已处理'];
            }
            return ['ok' => true, 'message' => '已通过，请线下打款后上传凭证完结'];
        }

        if ($op === 'reject') {
            $reason = trim($rejectReason);
            if ($reason === '') {
                $reason = '不符合提现条件';
            }
            try {
                Db::transaction(function () use ($row, $reason, $adminId, $id, $tenantId): void {
                    // 白6：先原子占用状态（AND status=0），affected!==1 说明并发已处理，抛异常回滚退回，杜绝双倍退回
                    $claimed = Db::update('commission_withdrawals', [
                        'status' => self::STATUS_REJECTED,
                        'reject_reason' => mb_substr($reason, 0, 255),
                        'reviewed_by' => $adminId,
                        'reviewed_at' => date('Y-m-d H:i:s'),
                    ], 'id = ? AND tenant_id = ? AND status = ?', [$id, $tenantId, self::STATUS_PENDING]);
                    if ($claimed !== 1) {
                        throw new \RuntimeException('该申请已处理');
                    }
                    Db::execute(
                        'UPDATE users SET commission_balance = commission_balance + ? WHERE id = ?',
                        [(float)$row['amount'], (int)$row['user_id']]
                    );
                });
                return ['ok' => true, 'message' => '已拒绝，余额已退回'];
            } catch (\Throwable $e) {
                return ['ok' => false, 'message' => $e->getMessage() === '该申请已处理' ? '该申请已处理' : '操作失败'];
            }
        }

        return ['ok' => false, 'message' => '未知操作'];
    }

    /**
     * 完结：上传打款凭证并标记已打款（旧 completeCommissionWithdraw）。
     * @return array{ok:bool,message?:string}
     */
    public static function complete(int $id, int $adminId, array $file): array
    {
        $tenantId = TenantResolver::id();
        $row = Db::first(
            'SELECT * FROM commission_withdrawals WHERE id = ? AND tenant_id = ?',
            [$id, $tenantId]
        );
        if (!$row) {
            return ['ok' => false, 'message' => '申请不存在'];
        }
        if ((int)$row['status'] !== self::STATUS_APPROVED) {
            return ['ok' => false, 'message' => '仅「已通过·待打款」的申请可上传凭证完结'];
        }
        $up = self::uploadVoucher($file, $tenantId);
        if (empty($up['success'])) {
            return ['ok' => false, 'message' => $up['message'] ?? '凭证上传失败'];
        }
        Db::update('commission_withdrawals', [
            'status' => self::STATUS_PAID,
            'paid_by' => $adminId,
            'paid_at' => date('Y-m-d H:i:s'),
            'voucher_path' => (string)$up['path'],
            'voucher_url' => (string)($up['url'] ?? $up['path']),
            // 白R3-5：与 approve/reject 同款原子翻转（AND status=已通过），防并发双完结/状态回退
        ], 'id = ? AND tenant_id = ? AND status = ?', [$id, $tenantId, self::STATUS_APPROVED]);
        return ['ok' => true, 'message' => '已完结，凭证已保存'];
    }

    /**
     * 打款凭证上传（旧版走 uploadFile($file,'withdraw_vouchers')；此处为其针对凭证域的等价实现：
     * finfo 真实 MIME 校验，白名单 image/jpeg|png|gif|webp + application/pdf，
     * 落 uploads/{租户}/withdraw_vouchers/，文件名规则与旧版一致）。
     * @return array{success:bool,message?:string,path?:string,url?:string}
     */
    private static function uploadVoucher(array $file, int $tenantId): array
    {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => '未收到上传文件或上传出错'];
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'message' => '上传文件无效，请检查 post_max_size 是否足够'];
        }
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        if (!isset($allowed[$mime])) {
            return ['success' => false, 'message' => '文件类型不合法' . ($mime !== '' ? ': ' . $mime : '') . '，请上传图片或 PDF'];
        }
        if ($file['size'] > 10 * 1024 * 1024) {
            return ['success' => false, 'message' => '文件大小超过限制（最大10MB）'];
        }
        $subdir = ($tenantId > 0 ? $tenantId . '/' : '') . 'withdraw_vouchers';
        $dir = rtrim(UPLOAD_PATH, '/\\') . '/' . str_replace('/', DIRECTORY_SEPARATOR, $subdir);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return ['success' => false, 'message' => '无法创建上传目录，请检查 uploads 目录权限'];
        }
        $filename = date('YmdHis') . '_' . uniqid('', true) . '.' . $allowed[$mime];
        $filepath = $dir . DIRECTORY_SEPARATOR . $filename;
        if (!@move_uploaded_file($file['tmp_name'], $filepath)) {
            return ['success' => false, 'message' => '文件保存失败，请检查 uploads 目录写入权限'];
        }
        @chmod($filepath, 0644);
        return ['success' => true, 'path' => 'uploads/' . $subdir . '/' . $filename];
    }
}
