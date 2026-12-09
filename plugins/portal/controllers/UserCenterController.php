<?php
declare(strict_types=1);

namespace Plugin\portal\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService as CourseS;
use Plugin\portal\P10dService;
use Plugin\portal\PortalPlugin;
use Plugin\portal\PortalService;
use Plugin\portal\UserCenterService;

/**
 * 个人中心（P10d，迁移自旧 pages/user_center.php + pages/profile.php）。
 * 微信登录/绑定区块、订阅提醒入口按决策移除。
 */
final class UserCenterController
{
    private function url(string $path): string
    {
        return TenantResolver::url('portal/' . $path);
    }

    private function legacy(string $action): string
    {
        return PortalPlugin::menuUrl('index.php?action=' . rawurlencode($action));
    }

    /** 登录用户行（DB 为准，Session 兜底） */
    private function userInfo(int $uid): array
    {
        $row = Db::first(
            'SELECT * FROM users WHERE id = ?' . P10dService::tenantAnd() . ' LIMIT 1',
            [$uid]
        );
        return $row ?? Auth::user() ?? [];
    }

    // ================= 个人中心 =================

    /** GET 展示 / POST 管理员 dock ajax 保存（同路由） */
    public function center(Request $req): void
    {
        Auth::requireUser($req);
        $uid = (int)Session::get('user_id', 0);

        if ($req->isPost() && $req->input('ajax_save_admin_dock')) {
            if (!P10dService::isAdmin()) {
                Response::json(['ok' => false, 'message' => '仅管理员可编辑', 'keys' => []]);
            }
            $keysRaw = $req->input('keys', []);
            $keys = is_string($keysRaw) ? json_decode($keysRaw, true) : $keysRaw;
            if (!is_array($keys)) {
                Response::json(['ok' => false, 'message' => '参数无效', 'keys' => []]);
            }
            if ($keys === []) {
                Response::json(['ok' => false, 'message' => '请至少选择 1 个入口', 'keys' => []]);
            }
            $saved = P10dService::saveAdminDock($keys, P10dService::isAdmin());
            if ($saved === null) {
                Response::json(['ok' => false, 'message' => '保存失败', 'keys' => []]);
            }
            Response::json(['ok' => true, 'message' => '已保存', 'keys' => $saved]);
        }

        $userInfo = $this->userInfo($uid);
        $isStudent = P10dService::isStudent();
        $isAdmin = P10dService::isAdmin();
        $displayName = trim((string)($userInfo['real_name'] ?? ''));
        $stats = $isStudent ? UserCenterService::studentStats($uid) : [];

        $adminActs = [];
        $dockCatalog = [];
        $dockSelectedKeys = [];
        $adminMore = [];
        if (!$isStudent) {
            $adminActs = P10dService::adminDockItems($isAdmin, 6);
            $dockCatalog = $isAdmin ? P10dService::adminDockCatalog($isAdmin) : [];
            $dockSelectedKeys = array_column($adminActs, 'key');
            if (PortalPlugin::canAccessAction('class_time_list')
                && !in_array('class_time_list', $dockSelectedKeys, true)) {
                $adminMore[] = [
                    'url' => $this->legacy('class_time_list'),
                    'icon' => 'fa-solid fa-clock',
                    'name' => '上课时间管理',
                ];
            }
            $adminMore[] = [
                'url' => $this->legacy('profile'),
                'icon' => 'fa-solid fa-user-pen',
                'name' => '修改资料',
            ];
            $adminMore[] = [
                // 旧版 user_center.php:234「管理设置」→ url('index')（管理首页宫格）；
                // b72d579 曾暂指 system/settings（当时新版尚无 admin-home），
                // 30061cb 补齐 portal/admin-home 后按旧版语义回正。
                'url' => \App\Tenant\TenantResolver::url('portal/admin-home'),
                'icon' => 'fa-solid fa-sliders',
                'name' => '管理设置',
            ];
        }

        Response::html(view('portal::user_center', [
            'activePage' => 'user_center',
            'userInfo' => $userInfo,
            'roleLabel' => UserCenterService::roleLabel(),
            'showPersonalName' => $isStudent && $displayName !== '',
            'isStudent' => $isStudent,
            'isAdmin' => $isAdmin,
            'stats' => $stats,
            'adminActs' => $adminActs,
            'dockCatalog' => $dockCatalog,
            'dockSelectedKeys' => $dockSelectedKeys,
            'adminMore' => $adminMore,
            'dockSaveUrl' => $this->url('user/center'),
            'csrfToken' => Csrf::token(),
            'logoutUrl' => TenantResolver::url('portal/logout'),
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'formatHours' => static fn(float|int|string $v): string => PortalService::formatHours($v),
            'avatarHtml' => static fn(?string $a, string $n, int $s = 40, string $c = ''): string => P10dService::avatarHtml($a, $n, $s, $c),
        ]));
    }

    // ================= 修改资料 =================

    /** GET 展示 / POST 保存并 PRG 重定向（同路由） */
    public function profile(Request $req): void
    {
        Auth::requireUser($req);
        $uid = (int)Session::get('user_id', 0);

        if ($req->isPost()) {
            $realName = trim((string)$req->input('real_name', ''));
            $phone = trim((string)$req->input('phone', ''));
            $newPassword = (string)$req->input('new_password', '');
            $confirmPassword = (string)$req->input('confirm_password', '');
            $avatarPreset = trim((string)$req->input('avatar_preset', ''));
            $error = '';

            if ($realName === '') {
                $error = '请输入真实姓名';
            } elseif ($phone !== '' && !preg_match('/^1[3-9]\d{9}$/', $phone)) {
                $error = '请输入正确的手机号';
            } elseif ($avatarPreset !== '' && !P10dService::validatePresetAvatarId($avatarPreset)) {
                $error = '请选择有效的头像';
            } else {
                $data = [
                    'real_name' => $realName,
                    'phone' => $phone,
                ];
                if ($avatarPreset !== '') {
                    $data['avatar'] = 'preset:' . $avatarPreset;
                }
                if ($newPassword !== '') {
                    if ($newPassword !== $confirmPassword) {
                        $error = '两次输入的密码不一致';
                    } elseif (strlen($newPassword) < 6) {
                        $error = '密码长度不能少于6位';
                    } else {
                        $data['password'] = password_hash($newPassword, PASSWORD_DEFAULT);
                    }
                }
                if ($error === '') {
                    Db::update('users', $data, 'id = ? AND tenant_id = ?', [$uid, TenantResolver::id()]);
                    Session::set('real_name', $realName);
                    if ($avatarPreset !== '') {
                        Session::set('avatar', 'preset:' . $avatarPreset);
                    }
                    CourseS::flashSet('success', '信息更新成功');
                    Response::redirect($this->url('user/profile'));
                }
            }

            CourseS::flashSet('error', $error !== '' ? $error : '保存失败');
            Response::redirect($this->url('user/profile'));
        }

        $userInfo = $this->userInfo($uid);
        $currentAvatar = $userInfo['avatar'] ?? null;
        $currentPresetId = P10dService::isPresetAvatar($currentAvatar)
            ? substr((string)$currentAvatar, 7)
            : '';
        $avatarPresets = P10dService::avatarPresets();
        $role = (int)($userInfo['role'] ?? Session::get('role', 0));

        $commissionSetting = Db::first(
            'SELECT * FROM commission_settings WHERE role_type = ?' . P10dService::tenantAnd() . ' LIMIT 1',
            [$role]
        );
        $isLessonsMode = $commissionSetting !== null && (int)($commissionSetting['commission_type'] ?? 0) === 3;
        $totalLessons = (int)Db::scalar(
            'SELECT COALESCE(SUM(lessons), 0) FROM commissions WHERE referrer_id = ? AND status = 1' . P10dService::tenantAnd(),
            [$uid]
        );

        $flash = CourseS::flashGet();
        $error = ($flash !== null && ($flash['type'] ?? '') === 'error') ? (string)($flash['message'] ?? '') : '';
        $success = ($flash !== null && ($flash['type'] ?? '') === 'success') ? (string)($flash['message'] ?? '') : '';

        Response::html(view('portal::profile', [
            'activePage' => 'user_center',
            'userInfo' => $userInfo,
            'currentPresetId' => $currentPresetId,
            'avatarPresets' => $avatarPresets,
            'error' => $error,
            'success' => $success,
            'isStudent' => P10dService::isStudent(),
            'isTeacher' => P10dService::isTeacher(),
            'isLessonsMode' => $isLessonsMode,
            'totalLessons' => $totalLessons,
            'commissionBalance' => $userInfo['commission_balance'] ?? 0,
            'menuUrl' => static fn(string $href): string => PortalPlugin::menuUrl($href),
            'avatarHtml' => static fn(?string $a, string $n, int $s = 40, string $c = ''): string => P10dService::avatarHtml($a, $n, $s, $c),
            'avatarPresetOption' => static fn(string $id, array $preset, bool $selected = false): string => P10dService::avatarPresetOption($id, $preset, $selected),
            'presetAvatarUrl' => static fn(string $id): string => P10dService::presetAvatarUrl($id),
            'formatMoney' => static fn(float|int|string $v): string => P10dService::formatMoney($v),
            'userCenterUrl' => $this->url('user/center'),
            'referralUrl' => $this->legacy('referral_code'),
            // DIFF 批次 B（DF-002 live 回退）：主路径走新路由 /referral/commissions（ReferralPlugin:52）；legacy() 兜底保留
            'commissionUrl' => TenantResolver::url('referral/commissions'),
            'csrfToken' => Csrf::token(),
        ]));
    }
}
