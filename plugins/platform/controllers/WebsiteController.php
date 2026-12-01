<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Auth\Session;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;

/**
 * SaaS 官网（迁移自旧 platform/pages/website/*）：
 * home/pricing/features/help/faq 静态展示 + register 机构注册事务流 + sms_send 验证码接口。
 * 支付/续费（checkout）暂留旧站（依赖微信/支付宝网关，随支付域迁移）。
 */
final class WebsiteController
{
    public function home(): never
    {
        $tenants = [];
        $studentTotal = 0;
        try {
            $tenants = Db::select(
                "SELECT t.id, t.name, t.slug, t.status, t.created_at, p.name AS plan_name,
                        (SELECT COUNT(*) FROM tenant_campuses tc WHERE tc.tenant_id = t.id AND tc.status = 1) AS campus_count
                 FROM tenants t
                 LEFT JOIN plans p ON p.id = t.plan_id
                 WHERE t.status IN (1, 2)
                 ORDER BY t.status ASC, t.id DESC
                 LIMIT 48"
            );
        } catch (\Throwable $e) {
            $tenants = [];
        }
        try {
            $studentTotal = (int)Db::scalar('SELECT COUNT(*) FROM users WHERE role = 1 AND deleted_at IS NULL');
        } catch (\Throwable $e) {
            $studentTotal = 0;
        }
        Response::html(view('platform::site_home', [
            'pageTitle' => '销课教学管理系统',
            'tenants' => $tenants,
            'studentTotal' => $studentTotal,
        ]));
    }

    public function pricing(): never
    {
        $plans = Db::select('SELECT * FROM plans WHERE status = 1 ORDER BY sort_order');
        Response::html(view('platform::site_pricing', ['pageTitle' => '套餐价格', 'plans' => $plans]));
    }

    public function features(): never
    {
        Response::html(view('platform::site_features', ['pageTitle' => '产品功能']));
    }

    public function help(): never
    {
        Response::html(view('platform::site_help', ['pageTitle' => '帮助中心']));
    }

    public function faq(): never
    {
        Response::html(view('platform::site_faq', ['pageTitle' => '常见问题']));
    }

    public function register(Request $req): never
    {
        $error = '';
        $success = '';
        $slug = '';
        $planCode = trim((string)$req->query('plan', 'pro'));
        $smsEnabled = self::smsEnabled();

        if ($req->method === 'POST') {
            $phone = trim((string)$req->input('phone', ''));
            $password = (string)$req->input('password', '');
            $smsCode = trim((string)$req->input('sms_code', ''));
            $orgName = trim((string)$req->input('org_name', ''));
            $planCode = trim((string)$req->input('plan', 'pro'));

            if ($phone === '' || $password === '' || $orgName === '' || ($smsEnabled && $smsCode === '')) {
                $error = '请填写完整信息';
            } elseif ($smsEnabled && !self::verifySmsCode($phone, $smsCode)) {
                $error = '短信验证码错误或已过期';
            } elseif (!preg_match('/^1\d{10}$/', $phone)) {
                $error = '请输入正确的手机号';
            } elseif (strlen($password) < 6) {
                $error = '密码至少 6 位';
            } else {
                $exists = Db::first('SELECT id FROM platform_users WHERE phone = ?', [$phone]);
                if ($exists) {
                    $error = '该手机号已在平台注册，请直接登录或为该机构续费';
                } else {
                    try {
                        $slug = self::registerTenant($phone, $password, $orgName, $planCode);
                        $success = '注册成功！请使用手机号登录业务系统。';
                    } catch (\Throwable $e) {
                        $msg = $e->getMessage();
                        if (str_contains($msg, '1062') || stripos($msg, 'Duplicate entry') !== false) {
                            $error = '该手机号已在平台注册。若您要开通新机构，请使用其他手机号；若已有机构，请直接登录。';
                        } else {
                            $error = '注册失败：' . $msg;
                        }
                    }
                }
            }
        }

        $plans = Db::select('SELECT * FROM plans WHERE status = 1 ORDER BY sort_order');
        $validCodes = array_column($plans, 'code');
        if (!in_array($planCode, $validCodes, true) && $validCodes) {
            $planCode = in_array('pro', $validCodes, true) ? 'pro' : (string)$validCodes[0];
        }

        Response::html(view('platform::site_register', [
            'pageTitle' => '注册开通',
            'plans' => $plans,
            'planCode' => $planCode,
            'error' => $error,
            'success' => $success,
            'slug' => $slug,
            'smsEnabled' => $smsEnabled,
            'csrfField' => Csrf::field(),
        ]));
    }

    /** 短信验证码发送（JSON）。未配置短信服务时返回失败（与旧 SmsService::isEnabled 语义一致） */
    public function smsSend(Request $req): never
    {
        header('Content-Type: application/json; charset=utf-8');
        $phone = trim((string)$req->input('phone', ''));
        if (!self::smsEnabled()) {
            echo json_encode(['success' => false, 'message' => '短信服务未配置'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!preg_match('/^1\d{10}$/', $phone)) {
            echo json_encode(['success' => false, 'message' => '请输入正确的手机号'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // 真实短信网关随支付域迁移；配置就绪前此分支不会到达（smsEnabled=false）
        echo json_encode(['success' => false, 'message' => '短信发送暂不可用'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ---- 内部 ----

    /** platform_settings 中的短信配置是否为真实服务商（旧 SmsService::isEnabled 等价） */
    private static function smsEnabled(): bool
    {
        try {
            $row = Db::first("SELECT setting_value FROM platform_settings WHERE setting_key = 'sms_config' LIMIT 1");
            if (!$row) {
                return false;
            }
            $cfg = json_decode((string)$row['setting_value'], true) ?: [];
            return ($cfg['provider'] ?? '') === 'aliyun' && ($cfg['access_key'] ?? '') !== '' && ($cfg['access_secret'] ?? '') !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function verifySmsCode(string $phone, string $code): bool
    {
        try {
            $row = Db::first(
                "SELECT * FROM sms_logs WHERE phone = ? AND purpose = 'register' AND status = 1 AND used_at IS NULL
                 AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE) ORDER BY id DESC LIMIT 1",
                [$phone]
            );
            if (!$row) {
                return false;
            }
            if ((string)$row['verify_code'] !== $code) {
                return false;
            }
            Db::update('sms_logs', ['used_at' => date('Y-m-d H:i:s')], 'id = ?', [(int)$row['id']]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** 机构注册唯一标识（旧 generateUniqueTenantSlug：u+手机号后6位，冲突加 -N） */
    private static function uniqueSlug(string $orgName, string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        $base = strlen($digits) >= 6 ? 'u' . substr($digits, -6) : 'org' . bin2hex(random_bytes(4));
        $base = strtolower(substr($base, 0, 30));
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,28}[a-z0-9]$/', $base)) {
            $base = 'org' . bin2hex(random_bytes(4));
        }
        $candidate = $base;
        $n = 1;
        while (Db::first('SELECT id FROM tenants WHERE slug = ?', [$candidate])) {
            $suffix = '-' . $n;
            $candidate = substr($base, 0, 30 - strlen($suffix)) . $suffix;
            $n++;
        }
        return $candidate;
    }

    /** 默认总校（旧 CampusService::ensureDefaultCampus 等价） */
    private static function ensureDefaultCampus(int $tenantId, string $orgName): int
    {
        $head = Db::first('SELECT id FROM tenant_campuses WHERE tenant_id = ? AND is_head = 1 ORDER BY id ASC LIMIT 1', [$tenantId]);
        if ($head) {
            return (int)$head['id'];
        }
        $any = Db::first('SELECT id FROM tenant_campuses WHERE tenant_id = ? ORDER BY id ASC LIMIT 1', [$tenantId]);
        if ($any) {
            return (int)$any['id'];
        }
        return (int)Db::insert('tenant_campuses', [
            'tenant_id' => $tenantId,
            'name' => $orgName . '（总校）',
            'code' => 'headquarters',
            'is_head' => 1,
            'status' => 1,
            'sort_order' => 0,
        ]);
    }

    /**
     * 注册事务（旧 register.php L29-87 逐行对照）：
     * platform_users → tenants(status=2 试用 14 天) → tenant_members(owner)
     * → tenant_role_groups(教务组) + 按 plan_features 复制 tenant_group_features
     * → 默认总校 → users 教务账号（手机号即登录名）。
     */
    private static function registerTenant(string $phone, string $password, string $orgName, string $planCode): string
    {
        $slug = self::uniqueSlug($orgName, $phone);
        $plan = Db::first('SELECT * FROM plans WHERE code = ? AND status = 1', [$planCode])
            ?? Db::first('SELECT * FROM plans WHERE status = 1 ORDER BY sort_order LIMIT 1');
        if (!$plan) {
            throw new \RuntimeException('暂无可用套餐');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $trial = date('Y-m-d H:i:s', strtotime('+14 days'));

        Db::transaction(function () use ($phone, $hash, $orgName, $slug, $plan, $trial, &$tenantId): void {
            $platformUserId = (int)Db::insert('platform_users', [
                'phone' => $phone,
                'password' => $hash,
                'real_name' => $orgName,
                'status' => 1,
            ]);
            $tenantId = (int)Db::insert('tenants', [
                'name' => $orgName,
                'slug' => $slug,
                'owner_platform_user_id' => $platformUserId,
                'plan_id' => (int)$plan['id'],
                'status' => 2,
                'trial_ends_at' => $trial,
                'expires_at' => $trial,
                'max_students' => (int)$plan['max_students'],
                'max_teachers' => (int)$plan['max_teachers'],
                'allow_branches' => (int)($plan['allow_branches'] ?? 0),
                'max_branches' => (int)($plan['max_branches'] ?? 0),
            ]);
            Db::insert('tenant_members', ['platform_user_id' => $platformUserId, 'tenant_id' => $tenantId, 'role' => 'owner']);
            $groupId = (int)Db::insert('tenant_role_groups', [
                'tenant_id' => $tenantId,
                'name' => '教务组',
                'base_role' => 3,
                'is_default' => 1,
            ]);
            foreach (Db::select('SELECT feature_id FROM plan_features WHERE plan_id = ?', [(int)$plan['id']]) as $pf) {
                Db::insert('tenant_group_features', ['group_id' => $groupId, 'feature_id' => (int)$pf['feature_id']]);
            }
            $headCampusId = self::ensureDefaultCampus($tenantId, $orgName);
            $adminUser = [
                'tenant_id' => $tenantId,
                'username' => $phone,
                'password' => $hash,
                'real_name' => $orgName,
                'phone' => $phone,
                'role' => 3,
                'status' => 1,
            ];
            if ($headCampusId > 0) {
                $adminUser['campus_id'] = $headCampusId;
            }
            Db::insert('users', $adminUser);
        });
        return $slug;
    }
}
