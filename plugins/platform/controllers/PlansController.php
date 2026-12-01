<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;

/** 套餐版本（迁移自旧 platform/pages/admin/plans.php + plans_edit.php） */
final class PlansController
{
    public function index(): never
    {
        $rows = Db::select(
            "SELECT p.*,
                    (SELECT COUNT(*) FROM plan_features pf WHERE pf.plan_id = p.id) AS feature_count,
                    (SELECT COUNT(*) FROM tenants t WHERE t.plan_id = p.id) AS tenant_count
             FROM plans p ORDER BY p.sort_order, p.id"
        );
        Response::html(view('platform::plans', [
            'pageTitle' => '套餐版本',
            'active' => 'plans',
            'rows' => $rows,
        ]));
    }

    public function edit(Request $req, string $id): never
    {
        $planId = (int)$id;
        $plan = Db::first('SELECT * FROM plans WHERE id = ?', [$planId]);
        if (!$plan) {
            Response::redirect('/v2.php?_r=platform/plans');
        }

        $error = '';
        $success = '';

        if ($req->method === 'POST') {
            $maxStudents = max(0, (int)$req->input('max_students', 0));
            $maxTeachers = max(0, (int)$req->input('max_teachers', 0));
            $allowBranches = (bool)$req->input('allow_branches', '') ? 1 : 0;
            $maxBranches = $allowBranches ? max(0, (int)$req->input('max_branches', 0)) : 0;
            $selectedIds = array_map('intval', (array)$req->input('feature_ids', []));

            try {
                Db::update('plans', [
                    'max_students' => $maxStudents,
                    'max_teachers' => $maxTeachers,
                    'allow_branches' => $allowBranches,
                    'max_branches' => $maxBranches,
                ], 'id = ?', [$planId]);
                // 功能全删重插（与旧版一致）
                Db::execute('DELETE FROM plan_features WHERE plan_id = ?', [$planId]);
                foreach (array_unique($selectedIds) as $fid) {
                    if ($fid > 0) {
                        Db::insert('plan_features', ['plan_id' => $planId, 'feature_id' => $fid]);
                    }
                }
                $plan = array_merge($plan, [
                    'max_students' => $maxStudents,
                    'max_teachers' => $maxTeachers,
                    'allow_branches' => $allowBranches,
                    'max_branches' => $maxBranches,
                ]);
                $success = '套餐配置已保存';
            } catch (\Throwable $e) {
                $error = '保存失败：' . $e->getMessage();
            }
        }

        $allFeatures = Db::select('SELECT * FROM features ORDER BY module, sort_order, id');
        $selectedIds = array_map('intval', array_column(
            Db::select('SELECT feature_id FROM plan_features WHERE plan_id = ?', [$planId]),
            'feature_id'
        ));
        $grouped = [];
        foreach ($allFeatures as $f) {
            $grouped[(string)($f['module'] ?: '其他')][] = $f;
        }

        Response::html(view('platform::plans_edit', [
            'pageTitle' => '编辑套餐：' . (string)$plan['name'],
            'active' => 'plans',
            'plan' => $plan,
            'grouped' => $grouped,
            'selectedIds' => $selectedIds,
            'error' => $error,
            'success' => $success,
        ]));
    }
}
