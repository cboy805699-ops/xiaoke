<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;

/** 功能定义（只读）/ 平台公告 / 用户组权限（迁移自旧 features.php / notices.php / tenant_groups.php） */
final class ExtrasController
{
    public function features(): never
    {
        $rows = Db::select('SELECT * FROM features ORDER BY module, sort_order, id');
        Response::html(view('platform::features', [
            'pageTitle' => '功能定义',
            'active' => 'features',
            'rows' => $rows,
        ]));
    }

    public function notices(Request $req): never
    {
        $error = '';
        $success = '';
        if ($req->method === 'POST') {
            $title = trim((string)$req->input('title', ''));
            $content = trim((string)$req->input('content', ''));
            if ($title === '' || $content === '') {
                $error = '请填写公告标题和内容';
            } else {
                Db::insert('platform_notices', [
                    'title' => mb_substr($title, 0, 100),
                    'content' => $content,
                    'target_type' => 'all',
                ]);
                $success = '公告已发布';
            }
        }
        $rows = Db::select('SELECT * FROM platform_notices ORDER BY id DESC LIMIT 20');
        Response::html(view('platform::notices', [
            'pageTitle' => '平台公告',
            'active' => 'notices',
            'rows' => $rows,
            'error' => $error,
            'success' => $success,
        ]));
    }

    public function tenantGroups(Request $req): never
    {
        $tenants = Db::select('SELECT id, name FROM tenants ORDER BY id');
        $tenantId = (int)$req->query('tenant_id', (int)($tenants[0]['id'] ?? 0));
        if ($req->method === 'POST') {
            $tenantId = (int)$req->input('tenant_id', $tenantId);
        }

        $groups = $tenantId > 0
            ? Db::select('SELECT * FROM tenant_role_groups WHERE tenant_id = ? ORDER BY id', [$tenantId])
            : [];
        $groupId = (int)$req->query('group_id', (int)($groups[0]['id'] ?? 0));
        if ($req->method === 'POST') {
            $groupId = (int)$req->input('group_id', $groupId);
        }

        $selectedIds = [];
        $group = null;
        if ($groupId > 0) {
            $group = Db::first('SELECT * FROM tenant_role_groups WHERE id = ? AND tenant_id = ?', [$groupId, $tenantId]);
            if ($group) {
                $selectedIds = array_map('intval', array_column(
                    Db::select('SELECT feature_id FROM tenant_group_features WHERE group_id = ?', [$groupId]),
                    'feature_id'
                ));
            }
        }

        $error = '';
        $success = '';
        if ($req->method === 'POST') {
            if (!$group) {
                $error = '用户组不存在';
            } else {
                // 全删重插（与旧版一致）
                Db::execute('DELETE FROM tenant_group_features WHERE group_id = ?', [$groupId]);
                foreach (array_unique(array_map('intval', (array)$req->input('features', []))) as $fid) {
                    if ($fid > 0) {
                        Db::insert('tenant_group_features', ['group_id' => $groupId, 'feature_id' => $fid]);
                    }
                }
                $selectedIds = array_map('intval', (array)$req->input('features', []));
                $success = '用户组权限已保存';
            }
        }

        $features = Db::select('SELECT * FROM features ORDER BY sort_order, id');
        Response::html(view('platform::tenant_groups', [
            'pageTitle' => '用户组权限',
            'active' => 'tenant-groups',
            'tenants' => $tenants,
            'groups' => $groups,
            'tenantId' => $tenantId,
            'groupId' => $groupId,
            'group' => $group,
            'features' => $features,
            'selectedIds' => $selectedIds,
            'error' => $error,
            'success' => $success,
        ]));
    }
}
