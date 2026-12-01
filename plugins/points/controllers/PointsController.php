<?php
declare(strict_types=1);

namespace Plugin\points\controllers;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/**
 * 积分商城：教务端（积分流水 / 商品 / 兑换核销）+ 学生端（商城 / 兑换 / 我的积分）。
 * 业务规则与旧版一致：
 *   - 积分余额 = SUM(points)，手动扣减不得超余额
 *   - 兑换 = 负流水(type=exchange, exchange_status=0) + 库存-1，事务执行
 *   - 核销 = exchange_status 0→1，站内信通知学生（msg_type=8）
 *   - 退回 = exchange_status→2 + 正流水补回积分 + 恢复库存（按商品名匹配）
 */
final class PointsController
{
    public const MSG_TYPE_EXCHANGE = 8; // 与旧版 MSG_TYPE_EXCHANGE 一致

    // ---------- 教务端：积分管理 ----------

    public function index(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $kw = trim((string)$req->query('q', ''));
        $where = 'u.role = 1 AND u.status = 1 AND u.tenant_id = ?';
        $params = [$tenantId];
        if ($kw !== '') {
            $where .= ' AND (u.real_name LIKE ? OR u.username LIKE ? OR u.phone LIKE ?)';
            $params[] = "%{$kw}%";
            $params[] = "%{$kw}%";
            $params[] = "%{$kw}%";
        }
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 15;
        $total = (int)Db::scalar("SELECT COUNT(*) FROM users u WHERE {$where}", $params);
        $rows = Db::select(
            "SELECT u.id, u.real_name, u.username, u.phone,
                    COALESCE((SELECT SUM(p.points) FROM student_points p
                              WHERE p.student_id = u.id AND p.tenant_id = ?), 0) AS balance
             FROM users u WHERE {$where}
             ORDER BY u.id DESC LIMIT " . (($page - 1) * $perPage) . ", {$perPage}",
            [$tenantId, ...$params]
        );
        Response::html(view('points::list', [
            'rows' => $rows,
            'q' => $kw,
            'page' => $page,
            'pages' => (int)ceil($total / $perPage),
        ]));
    }

    public function manage(Request $req, string $studentId): never
    {
        $student = $this->findStudent($studentId);
        if ($student === null) {
            Response::notFound('学员不存在');
        }
        $records = Db::select(
            'SELECT * FROM student_points WHERE student_id = ? AND tenant_id = ? ORDER BY created_at DESC, id DESC LIMIT 100',
            [(int)$studentId, TenantResolver::id()]
        );
        Response::html(view('points::manage', ['student' => $student, 'records' => $records]));
    }

    /** 加积分 / 扣积分 / 代兑换 / 核销 / 退回（action 分发，与旧版一致） */
    public function operate(Request $req, string $studentId): never
    {
        $tenantId = TenantResolver::id();
        $student = $this->findStudent($studentId);
        if ($student === null) {
            Response::notFound('学员不存在');
        }
        $sid = (int)$studentId;
        $action = (string)$req->input('action', '');
        $points = (int)$req->input('points', 0);
        $back = $this->url('/manage/' . $sid);

        if ($action === 'add' && $points > 0) {
            Db::insert('student_points', $this->pointRow($sid, $points, 'manual', '手动增加积分', $tenantId));
            Response::redirect($back);
        }

        if ($action === 'subtract' && $points > 0) {
            $balance = $this->balance($sid, $tenantId);
            if ($points > $balance) {
                Response::html('<h1>扣减失败</h1><p>当前积分只有 ' . $balance . ' 分，不能扣减 ' . $points . ' 分。</p>', 200);
            }
            Db::insert('student_points', $this->pointRow($sid, -$points, 'manual', '手动扣减积分', $tenantId));
            Response::redirect($back);
        }

        if ($action === 'exchange' && $points > 0) {
            $this->doExchange($sid, (int)$req->input('product_id', 0), $points, $tenantId, true);
            Response::redirect($back);
        }

        if ($action === 'verify') {
            $record = Db::first(
                "SELECT * FROM student_points WHERE id = ? AND student_id = ? AND type = 'exchange' AND exchange_status = 0 AND tenant_id = ?",
                [(int)$req->input('record_id', 0), $sid, $tenantId]
            );
            if ($record !== null) {
                Db::transaction(function () use ($record, $sid, $tenantId): void {
                    Db::update('student_points', ['exchange_status' => 1], 'id = ? AND tenant_id = ?', [(int)$record['id'], $tenantId]);
                    $this->notify($sid, '兑换已核销', '您的商品兑换「' . $record['description'] . '」已核销完成。', $tenantId);
                });
            }
            Response::redirect($back);
        }

        if ($action === 'return') {
            $record = Db::first(
                "SELECT * FROM student_points WHERE id = ? AND student_id = ? AND type = 'exchange' AND exchange_status = 0 AND tenant_id = ?",
                [(int)$req->input('record_id', 0), $sid, $tenantId]
            );
            if ($record !== null) {
                Db::transaction(function () use ($record, $sid, $tenantId): void {
                    Db::insert('student_points', $this->pointRow(
                        $sid, abs((int)$record['points']), 'manual', '商品兑换退回：' . $record['description'], $tenantId
                    ));
                    Db::update('student_points', ['exchange_status' => 2], 'id = ? AND tenant_id = ?', [(int)$record['id'], $tenantId]);
                    // 与旧版一致：从描述提取商品名恢复库存
                    if (preg_match('/兑换商品：(.+)/', (string)$record['description'], $m)) {
                        Db::execute(
                            'UPDATE point_products SET stock = stock + 1 WHERE name = ? AND tenant_id = ?',
                            [$m[1], $tenantId]
                        );
                    }
                });
            }
            Response::redirect($back);
        }

        Response::redirect($back);
    }

    // ---------- 教务端：商品管理 ----------

    public function products(Request $req): never
    {
        $rows = Db::select(
            'SELECT * FROM point_products WHERE tenant_id = ? ORDER BY status DESC, points ASC, id DESC',
            [TenantResolver::id()]
        );
        Response::html(view('points::products', ['rows' => $rows]));
    }

    public function productCreate(Request $req): never
    {
        $this->productForm(null, $req, []);
    }

    public function productStore(Request $req): never
    {
        $this->productSave(null, $req);
    }

    public function productEdit(Request $req, string $id): never
    {
        $item = $this->findProduct($id);
        if ($item === null) {
            Response::notFound('商品不存在');
        }
        $this->productForm($item, $req, []);
    }

    public function productUpdate(Request $req, string $id): never
    {
        $item = $this->findProduct($id);
        if ($item === null) {
            Response::notFound('商品不存在');
        }
        $this->productSave($item, $req);
    }

    public function productDelete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM point_products WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url('/products'));
    }

    public function productToggle(Request $req, string $id): never
    {
        $item = $this->findProduct($id);
        if ($item !== null) {
            Db::update('point_products', ['status' => (int)$item['status'] ? 0 : 1], 'id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        }
        Response::redirect($this->url('/products'));
    }

    // ---------- 学生端 ----------

    public function shop(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $sid = (int)(Auth::user()['id'] ?? 0);
        $products = Db::select(
            'SELECT * FROM point_products WHERE tenant_id = ? AND status = 1 ORDER BY points ASC, id DESC',
            [$tenantId]
        );
        Response::html(view('points::shop', ['products' => $products, 'balance' => $this->balance($sid, $tenantId)]));
    }

    public function exchange(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $sid = (int)(Auth::user()['id'] ?? 0);
        $this->doExchange($sid, (int)$id, 0, $tenantId, false);
        Response::redirect($this->url('/shop'));
    }

    public function mine(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $sid = (int)(Auth::user()['id'] ?? 0);
        $summary = Db::select(
            'SELECT type, SUM(points) AS total FROM student_points WHERE student_id = ? AND tenant_id = ? GROUP BY type',
            [$sid, $tenantId]
        );
        $records = Db::select(
            'SELECT * FROM student_points WHERE student_id = ? AND tenant_id = ? ORDER BY created_at DESC, id DESC LIMIT 100',
            [$sid, $tenantId]
        );
        Response::html(view('points::mine', [
            'summary' => $summary,
            'records' => $records,
            'balance' => $this->balance($sid, $tenantId),
        ]));
    }

    // ---------- 私有方法 ----------

    private function findStudent(string $id): ?array
    {
        return Db::first(
            'SELECT id, real_name, username FROM users WHERE id = ? AND role = 1 AND status = 1 AND tenant_id = ?',
            [(int)$id, TenantResolver::id()]
        );
    }

    private function findProduct(string $id): ?array
    {
        return Db::first('SELECT * FROM point_products WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
    }

    /** 学生当前积分余额 */
    private function balance(int $studentId, int $tenantId): int
    {
        return (int)Db::scalar(
            'SELECT COALESCE(SUM(points), 0) FROM student_points WHERE student_id = ? AND tenant_id = ?',
            [$studentId, $tenantId]
        );
    }

    private function pointRow(int $studentId, int $points, string $type, string $description, int $tenantId): array
    {
        return [
            'student_id' => $studentId,
            'points' => $points,
            'type' => $type,
            'reference_id' => 0,
            'description' => $description,
            'exchange_status' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'tenant_id' => $tenantId,
        ];
    }

    /**
     * 兑换：校验商品上架与库存、积分余额；写负流水 + 库存 -1；给教务发站内信。
     * $adminPoints > 0 为教务代兑换（按指定积分数），否则按商品所需积分（学生端）。
     */
    private function doExchange(int $studentId, int $productId, int $adminPoints, int $tenantId, bool $byAdmin): void
    {
        $product = Db::first(
            'SELECT * FROM point_products WHERE id = ? AND tenant_id = ?' . ($byAdmin ? '' : ' AND status = 1'),
            [$productId, $tenantId]
        );
        if ($product === null) {
            Response::html('<h1>兑换失败</h1><p>商品不存在或已下架。</p>', 200);
        }
        $cost = $byAdmin && $adminPoints > 0 ? $adminPoints : (int)$product['points'];
        $student = Db::first('SELECT real_name FROM users WHERE id = ?', [$studentId]);

        try {
            Db::transaction(function () use ($product, $cost, $studentId, $tenantId, $student, $byAdmin): void {
                if ((int)$product['stock'] <= 0) {
                    throw new \RuntimeException('商品库存不足');
                }
                $balance = $this->balance($studentId, $tenantId);
                if ($cost > $balance) {
                    throw new \RuntimeException('积分不足，当前 ' . $balance . ' 分，需要 ' . $cost . ' 分');
                }
                // 原子扣库存：stock>0 才更新，防并发超卖
                $affected = Db::execute(
                    'UPDATE point_products SET stock = stock - 1 WHERE id = ? AND stock > 0 AND tenant_id = ?',
                    [(int)$product['id'], $tenantId]
                );
                if ($affected !== 1) {
                    throw new \RuntimeException('商品库存不足');
                }
                Db::insert('student_points', [
                    'student_id' => $studentId,
                    'points' => -$cost,
                    'type' => 'exchange',
                    'reference_id' => (int)$product['id'],
                    'description' => '兑换商品：' . $product['name'],
                    'exchange_status' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                    'tenant_id' => $tenantId,
                ]);
                if (!$byAdmin) {
                    // 学生自主兑换：通知全部教务核销（与旧版一致）
                    foreach (Db::select(
                        "SELECT id FROM users WHERE role = 3 AND status = 1 AND deleted_at IS NULL AND tenant_id = ?",
                        [$tenantId]
                    ) as $admin) {
                        $this->notify(
                            (int)$admin['id'],
                            '兑换待核销',
                            '学生「' . ($student['real_name'] ?? $studentId) . '」兑换了商品「' . $product['name'] . '」，消耗 ' . $cost . ' 积分，请及时核销。',
                            $tenantId
                        );
                    }
                }
            });
        } catch (\RuntimeException $e) {
            Response::html('<h1>兑换失败</h1><p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</p>'
                . '<p><a href="' . htmlspecialchars($this->url($byAdmin ? '/manage/' . $studentId : '/shop'), ENT_QUOTES) . '">返回</a></p>', 200);
        }
    }

    /** 站内信（msg_type=8 与旧版 MSG_TYPE_EXCHANGE 一致） */
    private function notify(int $receiverId, string $title, string $content, int $tenantId): void
    {
        Db::insert('messages', [
            'sender_id' => null,
            'receiver_id' => $receiverId,
            'title' => $title,
            'content' => $content,
            'msg_type' => self::MSG_TYPE_EXCHANGE,
            'is_read' => 0,
            'tenant_id' => $tenantId,
        ]);
    }

    private function productForm(?array $item, Request $req, array $errors): never
    {
        Response::html(view('points::product_form', [
            'item' => $item,
            'errors' => $errors,
            'values' => [
                'name' => (string)$req->input('name', $item['name'] ?? ''),
                'image_path' => (string)$req->input('image_path', $item['image_path'] ?? ''),
                'points' => (int)$req->input('points', (int)($item['points'] ?? 0)),
                'stock' => (int)$req->input('stock', (int)($item['stock'] ?? 0)),
                'status' => (int)$req->input('status', (int)($item['status'] ?? 1)),
            ],
            'action' => $this->url($item === null ? '/products/create' : '/products/edit/' . $item['id']),
        ]));
    }

    private function productSave(?array $item, Request $req): never
    {
        $name = trim((string)$req->input('name', ''));
        $points = (int)$req->input('points', 0);
        $errors = [];
        if ($name === '') {
            $errors[] = '商品名称不能为空';
        }
        if ($points <= 0) {
            $errors[] = '所需积分必须大于 0';
        }
        if ($errors !== []) {
            $this->productForm($item, $req, $errors);
        }
        $data = [
            'name' => $name,
            'image_path' => trim((string)$req->input('image_path', '')),
            'points' => $points,
            'stock' => max(0, (int)$req->input('stock', 0)),
            'status' => (int)$req->input('status', 1) === 0 ? 0 : 1,
        ];
        if ($item === null) {
            $data['tenant_id'] = TenantResolver::id();
            Db::insert('point_products', $data);
        } else {
            Db::update('point_products', $data, 'id = ? AND tenant_id = ?', [(int)$item['id'], TenantResolver::id()]);
        }
        Response::redirect($this->url('/products'));
    }

    private function url(string $path = ''): string
    {
        return TenantResolver::url('/points' . $path);
    }
}
