<?php
declare(strict_types=1);

namespace Plugin\points\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseRecordService;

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
        $page = $req->page();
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
        $tenantId = TenantResolver::id();
        $student = $this->findStudent($studentId);
        if ($student === null) {
            Response::notFound('学员不存在');
        }
        $sid = (int)$studentId;
        // 与旧版一致：明细最近 50 条、待核销单列、仅上架商品进入兑换网格
        $records = Db::select(
            'SELECT * FROM student_points WHERE student_id = ? AND tenant_id = ? ORDER BY created_at DESC, id DESC LIMIT 50',
            [$sid, $tenantId]
        );
        $pending = Db::select(
            "SELECT * FROM student_points WHERE student_id = ? AND type = 'exchange' AND exchange_status = 0 AND tenant_id = ? ORDER BY created_at DESC, id DESC",
            [$sid, $tenantId]
        );
        $products = Db::select(
            'SELECT * FROM point_products WHERE status = 1 AND tenant_id = ? ORDER BY points ASC, id DESC',
            [$tenantId]
        );
        Response::html(view('points::manage', [
            'student' => $student,
            'records' => $records,
            'pending' => $pending,
            'products' => $products,
            'balance' => $this->balance($sid, $tenantId),
        ]));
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
        $description = trim((string)$req->input('description', ''));
        $back = $this->url('/manage/' . $sid);

        if ($action === 'add' && $points > 0) {
            Db::insert('student_points', $this->pointRow(
                $sid, $points, 'manual',
                $description !== '' ? $description : '管理员手动添加积分', $tenantId
            ));
            $this->flash('success', "已增加 {$points} 积分");
            Response::redirect($back);
        }

        if ($action === 'subtract' && $points > 0) {
            $current = $this->balance($sid, $tenantId);
            if ($points > $current) {
                // 与旧版文案一致
                $this->flash('error', "扣减失败，当前积分只有 {$current} 分");
            } else {
                Db::insert('student_points', $this->pointRow(
                    $sid, -$points, 'manual',
                    $description !== '' ? $description : '管理员手动扣减积分', $tenantId
                ));
                $this->flash('success', "已扣减 {$points} 积分");
            }
            Response::redirect($back);
        }

        if ($action === 'exchange' && $points > 0) {
            $this->adminExchange($sid, (int)$req->input('product_id', 0), $points, $tenantId);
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
                    $this->notify($sid, '兑换核销通知', '您的商品兑换「' . $record['description'] . '」已核销完成。', $tenantId);
                });
                $this->flash('success', '已核销');
            } else {
                $this->flash('error', '记录不存在或已处理');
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
                            [trim($m[1]), $tenantId]
                        );
                    }
                    $this->notify(
                        $sid,
                        '兑换退回通知',
                        '您的商品兑换「' . $record['description'] . '」已被退回，' . abs((int)$record['points']) . ' 积分已退回到您的账户。',
                        $tenantId
                    );
                });
                $this->flash('success', '已退回，积分和库存已恢复');
            } else {
                $this->flash('error', '记录不存在或已处理');
            }
            Response::redirect($back);
        }

        if ($action !== '') {
            // 与旧版兜底文案一致（加/扣未带有效数量等）
            $this->flash('error', '请输入有效的积分数量');
        }
        Response::redirect($back);
    }

    /**
     * 管理端代兑换（旧 student_points_manage.php action=exchange 语义）：
     * 商品存在→库存>0→余额足够，校验文案与旧版一致；成功后负流水 + 库存 -1。
     */
    private function adminExchange(int $studentId, int $productId, int $points, int $tenantId): void
    {
        $product = Db::first(
            'SELECT id, name, stock FROM point_products WHERE id = ? AND tenant_id = ?',
            [$productId, $tenantId]
        );
        if ($product === null) {
            $this->flash('error', '商品不存在');
            return;
        }
        if ((int)$product['stock'] <= 0) {
            $this->flash('error', '商品库存不足，无法兑换');
            return;
        }
        $current = $this->balance($studentId, $tenantId);
        if ($points > $current) {
            $this->flash('error', "兑换失败，当前积分只有 {$current} 分，需要 {$points} 分");
            return;
        }
        Db::transaction(function () use ($product, $points, $studentId, $tenantId): void {
            $affected = Db::execute(
                'UPDATE point_products SET stock = stock - 1 WHERE id = ? AND stock > 0 AND tenant_id = ?',
                [(int)$product['id'], $tenantId]
            );
            if ($affected !== 1) {
                throw new \RuntimeException('商品库存不足，无法兑换');
            }
            Db::insert('student_points', [
                'student_id' => $studentId,
                'points' => -$points,
                'type' => 'exchange',
                'reference_id' => (int)$product['id'],
                'description' => '兑换商品：' . $product['name'],
                'exchange_status' => 0,
                'created_at' => date('Y-m-d H:i:s'),
                'tenant_id' => $tenantId,
            ]);
        });
        $this->flash('success', "已兑换「{$product['name']}」，扣除 {$points} 积分");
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
        // ACTION_MAP（point_product_edit→points/products/edit/{id}）在旧版「新建商品」入口（无 id）下
        // 会得到字面 {id}/0：等价旧版 point_product_edit?id=0 走创建，不 404（DF-005，同 copybook_edit 先例）
        $item = (int)$id > 0 ? $this->findProduct($id) : null;
        if ((int)$id > 0 && $item === null) {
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

    private function productForm(?array $item, Request $req, array $errors, ?array $override = null): never
    {
        Response::html(view('points::product_form', [
            'item' => $item,
            'errors' => $errors,
            'values' => [
                'name' => (string)($override['name'] ?? $req->input('name', $item['name'] ?? '')),
                'image_path' => (string)($override['image_path'] ?? $req->input('image_path', $item['image_path'] ?? '')),
                'points' => (int)($override['points'] ?? $req->input('points', (int)($item['points'] ?? 0))),
                'stock' => (int)($override['stock'] ?? $req->input('stock', (int)($item['stock'] ?? 0))),
                'status' => (int)($override['status'] ?? $req->input('status', (int)($item['status'] ?? 1))),
            ],
            'action' => $this->url($item === null ? '/products/create' : '/products/edit/' . $item['id']),
        ]));
    }

    private function productSave(?array $item, Request $req): never
    {
        $name = trim((string)$req->input('name', ''));
        $points = (int)$req->input('points', 0);
        $errors = [];
        // 校验文案与旧版一致
        if ($name === '') {
            $errors[] = '请输入商品名称';
        }
        // F11：落库前超长校验（point_products.name varchar(100)），500 转表单错误
        if ($err = \App\Core\Validate::maxLen($name, 100, '商品名称')) {
            $errors[] = $err;
        }
        if ($points <= 0) {
            $errors[] = '积分必须大于0';
        }
        $imagePath = (string)($item['image_path'] ?? '');
        if ($errors === [] && isset($req->files['image']) && is_array($req->files['image'])
            && (string)($req->files['image']['name'] ?? '') !== '') {
            // 旧版 uploadFile($_FILES['image'], 'products') 语义（只读复用旧函数）
            \Plugin\mp\MpPlugin::bootLegacyServices();
            $up = \uploadFile($req->files['image'], 'products');
            if (!empty($up['success'])) {
                $imagePath = (string)$up['path'];
            } else {
                $errors[] = (string)($up['message'] ?? '上传失败');
            }
        }
        if ($errors !== []) {
            // 与旧版一致：校验/上传失败回显时保留已上传的图片路径
            $this->productForm($item, $req, $errors, ['image_path' => $imagePath]);
        }
        $data = [
            'name' => $name,
            'image_path' => $imagePath,
            'points' => $points,
            'stock' => max(0, (int)$req->input('stock', 0)),
            'status' => (int)$req->input('status', 1) === 0 ? 0 : 1,
        ];
        if ($item === null) {
            $data['tenant_id'] = TenantResolver::id();
            Db::insert('point_products', $data);
            Session::set('flash', ['type' => 'success', 'message' => '商品添加成功']);
        } else {
            Db::update('point_products', $data, 'id = ? AND tenant_id = ?', [(int)$item['id'], TenantResolver::id()]);
            Session::set('flash', ['type' => 'success', 'message' => '商品更新成功']);
        }
        Response::redirect($this->url('/products'));
    }

    /**
     * 自定义积分档位保存（旧 pages/points_presets_save.php · PARITY-R1 §4.3）：
     * AJAX JSON 端点 —— 非管理员/非 POST/参数错误均返回 JSON 错误体（与旧版一致）；
     * 接受 JSON body 或 form（Request 已统一解析进 post）；
     * 清洗规则同旧 setPointsPresets：1-100 整数、去重、升序、最多 12 个，
     * 写 system_settings['points_presets']（租户隔离），返回 {success, presets}。
     */
    public function presetsSave(Request $req): never
    {
        if (!Auth::isUserLoggedIn()) {
            Response::json(['success' => false, 'message' => '请先登录'], 401);
        }
        if (!Auth::isAdmin()) {
            Response::json(['success' => false, 'message' => '仅管理员可设置自定义积分']);
        }
        if (!$req->isPost()) {
            Response::json(['success' => false, 'message' => '请求方法错误']);
        }
        $presets = $req->input('presets', []);
        if (!is_array($presets)) {
            Response::json(['success' => false, 'message' => '参数错误']);
        }
        $out = [];
        foreach ($presets as $v) {
            $v = (int)$v;
            if ($v > 0 && $v <= 100 && !in_array($v, $out, true)) {
                $out[] = $v;
            }
        }
        sort($out);
        $out = array_slice($out, 0, 12);
        CourseRecordService::setSetting('points_presets', json_encode($out));
        Response::json(['success' => true, 'presets' => $out]);
    }

    /** flash（同旧 setFlashMessage session 键，批次 A 先例） */
    private function flash(string $type, string $message): void
    {
        Session::set('flash', ['type' => $type, 'message' => $message]);
    }

    private function url(string $path = ''): string
    {
        return TenantResolver::url('/points' . $path);
    }
}
