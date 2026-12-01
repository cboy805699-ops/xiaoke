<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/**
 * 租户管理（迁移自旧 platform/pages/admin/tenants.php + tenants_edit.php）。
 * 相对旧版的增强：列表补关键字搜索（机构名/标识/归属手机号）与分页（旧版仅 status 筛选、无分页）。
 */
final class TenantsController
{
    public const STATUS_MAP = [0 => '停用', 1 => '正常', 2 => '试用'];

    public function index(Request $req): never
    {
        $statusFilter = (string)$req->query('status', '');
        if (!in_array($statusFilter, ['', '0', '1', '2'], true)) {
            $statusFilter = '';
        }
        $keyword = trim((string)$req->query('q', ''));
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        // 状态统计卡
        $stats = ['total' => 0, 'active' => 0, 'trial' => 0, 'disabled' => 0];
        foreach (Db::select('SELECT status, COUNT(*) AS c FROM tenants GROUP BY status') as $row) {
            $stats['total'] += (int)$row['c'];
            match ((int)$row['status']) {
                1 => $stats['active'] += (int)$row['c'],
                2 => $stats['trial'] += (int)$row['c'],
                default => $stats['disabled'] += (int)$row['c'],
            };
        }

        $where = ['1=1'];
        $params = [];
        if ($statusFilter !== '') {
            $where[] = 't.status = ?';
            $params[] = (int)$statusFilter;
        }
        if ($keyword !== '') {
            $where[] = '(t.name LIKE ? OR t.slug LIKE ? OR pu.phone LIKE ? OR pu.real_name LIKE ?)';
            $params[] = '%' . $keyword . '%';
            $params[] = '%' . $keyword . '%';
            $params[] = '%' . $keyword . '%';
            $params[] = '%' . $keyword . '%';
        }
        $whereSql = implode(' AND ', $where);

        $total = (int)Db::scalar(
            "SELECT COUNT(*) FROM tenants t LEFT JOIN platform_users pu ON pu.id = t.owner_platform_user_id WHERE {$whereSql}",
            $params
        );
        $rows = Db::select(
            "SELECT t.*, p.name AS plan_name,
                    pu.real_name AS owner_name, pu.phone AS owner_phone,
                    (SELECT GROUP_CONCAT(CONCAT(IFNULL(u.real_name, u.username), ' (', u.username, ')') ORDER BY u.id SEPARATOR '、')
                     FROM users u WHERE u.tenant_id = t.id AND u.role = 3 AND u.status = 1) AS admin_summary
             FROM tenants t
             LEFT JOIN plans p ON p.id = t.plan_id
             LEFT JOIN platform_users pu ON pu.id = t.owner_platform_user_id
             WHERE {$whereSql}
             ORDER BY t.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        Response::html(view('platform::tenants', [
            'pageTitle' => '租户管理',
            'active' => 'tenants',
            'rows' => $rows,
            'stats' => $stats,
            'statusFilter' => $statusFilter,
            'keyword' => $keyword,
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'pages' => (int)ceil($total / $perPage),
        ]));
    }

    public function edit(Request $req, string $id): never
    {
        $tenantId = (int)$id;
        $tenant = Db::first(
            'SELECT t.*, p.name AS plan_name FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id WHERE t.id = ?',
            [$tenantId]
        );
        if (!$tenant) {
            Response::redirect('/v2.php?_r=platform/tenants');
        }

        $plans = Db::select('SELECT id, name, code FROM plans WHERE status = 1 ORDER BY sort_order');
        $owner = null;
        if (!empty($tenant['owner_platform_user_id'])) {
            $owner = Db::first('SELECT id, phone, email, real_name, created_at FROM platform_users WHERE id = ?', [(int)$tenant['owner_platform_user_id']]);
        }
        $admins = Db::select(
            'SELECT id, username, real_name, phone, email FROM users WHERE tenant_id = ? AND role = 3 AND status = 1 ORDER BY id ASC',
            [$tenantId]
        );

        $error = '';
        $success = '';
        $resetDoneUserId = 0;

        if ($req->method === 'POST') {
            $formAction = trim((string)$req->input('form_action', 'save_tenant'));

            if ($formAction === 'reset_password') {
                // 重置机构教务密码（旧版逻辑：≥6 位、两次一致；同步官网 platform_users 密码）
                $userId = (int)$req->input('user_id', 0);
                $newPassword = (string)$req->input('new_password', '');
                $confirmPassword = (string)$req->input('confirm_password', '');
                $target = $userId > 0 ? Db::first(
                    'SELECT id, username, real_name FROM users WHERE id = ? AND tenant_id = ? AND role = 3 AND status = 1',
                    [$userId, $tenantId]
                ) : null;

                if (!$target) {
                    $error = '教务账号不存在或不属于该机构';
                } elseif (strlen($newPassword) < 6) {
                    $error = '新密码至少 6 位';
                } elseif ($newPassword !== $confirmPassword) {
                    $error = '两次输入的密码不一致';
                } else {
                    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                    Db::update('users', ['password' => $hash], 'id = ? AND tenant_id = ?', [$userId, $tenantId]);
                    if (!empty($tenant['owner_platform_user_id'])) {
                        try {
                            Db::update('platform_users', ['password' => $hash], 'id = ?', [(int)$tenant['owner_platform_user_id']]);
                        } catch (\Throwable $e) {
                            // platform_users 无 password 列时跳过（与旧版一致）
                        }
                    }
                    $resetDoneUserId = $userId;
                    $success = '已重置「' . ((string)$target['real_name'] ?: (string)$target['username']) . '」的登录密码，请通知对方使用新密码登录';
                }
            } else {
                // 保存租户配置：换套餐即同步人数/分校额度（旧 PlanLimits::syncTenantFromPlan）
                $planId = (int)$req->input('plan_id', 0);
                $status = (int)$req->input('status', 1);
                $name = trim((string)$req->input('name', ''));
                $expiresForever = (bool)$req->input('expires_forever', '');
                $expiresAt = trim((string)$req->input('expires_at', ''));

                if ($name === '') {
                    $error = '请填写机构名称';
                } elseif ($planId <= 0) {
                    $error = '请选择套餐';
                } else {
                    $plan = Db::first('SELECT * FROM plans WHERE id = ? AND status = 1', [$planId]);
                    if (!$plan) {
                        $error = '套餐不存在';
                    } else {
                        $expiresValue = null;
                        if (!$expiresForever && $expiresAt !== '') {
                            $ts = strtotime($expiresAt);
                            $expiresValue = $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
                        }
                        Db::update('tenants', [
                            'name' => $name,
                            'plan_id' => $planId,
                            'status' => in_array($status, [0, 1, 2], true) ? $status : 1,
                            'expires_at' => $expiresValue,
                            'max_students' => (int)($plan['max_students'] ?? 50),
                            'max_teachers' => (int)($plan['max_teachers'] ?? 5),
                            'allow_branches' => (int)($plan['allow_branches'] ?? 0),
                            'max_branches' => (int)($plan['max_branches'] ?? 0),
                        ], 'id = ?', [$tenantId]);
                        $tenant = array_merge($tenant, ['name' => $name, 'plan_id' => $planId, 'status' => $status, 'expires_at' => $expiresValue, 'plan_name' => (string)$plan['name']]);
                        $success = '租户信息已保存';
                    }
                }
            }
        }

        Response::html(view('platform::tenants_edit', [
            'pageTitle' => '编辑租户：' . (string)$tenant['name'],
            'active' => 'tenants',
            'tenant' => $tenant,
            'plans' => $plans,
            'owner' => $owner,
            'admins' => $admins,
            'error' => $error,
            'success' => $success,
            'resetDoneUserId' => $resetDoneUserId,
        ]));
    }
}
