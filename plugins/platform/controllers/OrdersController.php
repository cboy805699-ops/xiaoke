<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;

/** 订单管理（迁移自旧 platform/pages/admin/orders.php：统计 + 搜索筛选 + 分页，只读） */
final class OrdersController
{
    public function index(Request $req): never
    {
        $statusFilter = (string)$req->query('status', '');
        if (!in_array($statusFilter, ['', '0', '1', '2'], true)) {
            $statusFilter = '';
        }
        $keyword = trim((string)$req->query('q', ''));
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 30;
        $offset = ($page - 1) * $perPage;

        $stats = ['total' => 0, 'pending' => 0, 'paid' => 0, 'refund' => 0, 'paid_amount' => 0.0];
        try {
            $row = Db::first(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN pay_status = 0 THEN 1 ELSE 0 END) AS pending,
                        SUM(CASE WHEN pay_status = 1 THEN 1 ELSE 0 END) AS paid,
                        SUM(CASE WHEN pay_status = 2 THEN 1 ELSE 0 END) AS refund,
                        COALESCE(SUM(CASE WHEN pay_status = 1 THEN amount ELSE 0 END), 0) AS paid_amount
                 FROM orders"
            );
            if ($row) {
                $stats = [
                    'total' => (int)$row['total'],
                    'pending' => (int)$row['pending'],
                    'paid' => (int)$row['paid'],
                    'refund' => (int)$row['refund'],
                    'paid_amount' => (float)$row['paid_amount'],
                ];
            }
        } catch (\Throwable $e) {
            // orders 表不存在时展示空态（与旧版一致）
        }

        $rows = [];
        $total = 0;
        if ($stats['total'] > 0 || $keyword !== '' || $statusFilter !== '') {
            $where = ['1=1'];
            $params = [];
            if ($statusFilter !== '') {
                $where[] = 'o.pay_status = ?';
                $params[] = (int)$statusFilter;
            }
            if ($keyword !== '') {
                $where[] = '(o.order_no LIKE ? OR t.name LIKE ? OR t.slug LIKE ? OR pu.phone LIKE ?)';
                $params = array_merge($params, array_fill(0, 4, '%' . $keyword . '%'));
            }
            $whereSql = implode(' AND ', $where);
            $total = (int)Db::scalar(
                "SELECT COUNT(*) FROM orders o
                 LEFT JOIN tenants t ON t.id = o.tenant_id
                 LEFT JOIN platform_users pu ON pu.id = o.platform_user_id
                 WHERE {$whereSql}",
                $params
            );
            $rows = Db::select(
                "SELECT o.*, t.name AS tenant_name, t.slug AS tenant_slug,
                        p.name AS plan_name, p.code AS plan_code,
                        pu.phone AS user_phone, pu.real_name AS user_name
                 FROM orders o
                 LEFT JOIN tenants t ON t.id = o.tenant_id
                 LEFT JOIN plans p ON p.id = o.plan_id
                 LEFT JOIN platform_users pu ON pu.id = o.platform_user_id
                 WHERE {$whereSql}
                 ORDER BY o.id DESC
                 LIMIT {$perPage} OFFSET {$offset}",
                $params
            );
        }

        Response::html(view('platform::orders', [
            'pageTitle' => '订单管理',
            'active' => 'orders',
            'rows' => $rows,
            'stats' => $stats,
            'statusFilter' => $statusFilter,
            'keyword' => $keyword,
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'pages' => (int)ceil(max($total, 1) / $perPage),
        ]));
    }
}
