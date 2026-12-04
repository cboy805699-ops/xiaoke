<?php
/**
 * D1 支付对账脚本（切换前必跑 / 切换后复核）——只读，不写任何业务数据。
 *
 * 运行：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/pay_reconcile.php
 *   可选快照对比：php tests/pay_reconcile.php --snapshot=<path>
 *                 先跑一次落盘基线，切换后再跑并传 --snapshot=<基线路径> 做差异核对。
 *
 * 背景（PLAN-P11 D1）：支付回调域名从旧站切到新框架前，须用对账脚本比对两端流水。
 *   - 回调真正落地由 orders.pay_status + trade_no + paid_at 体现（新旧站共用库、同一张 orders 表）；
 *   - 本脚本核对：订单状态分布 / 已付订单字段完整性 / 金额口径（orders vs order_items）/
 *     订单-明细-日志引用完整性 / 租户订阅到期一致性 / 辅助流水 recharge_records；
 *   - 一旦发现异常项，退出码非 0（便于 CI / 切换门禁），但绝不自动修数据。
 *
 * 注意：新框架与旧站共用 school_hdbjwl_cn，回调幂等由 PaymentService::markPaid 事务保证，
 *   本脚本不验证验签（见 payment_test.php 的回调用例），只核对落账结果的一致性。
 */
declare(strict_types=1);

$pdo = null;
try {
    $pdo = new PDO(
        'mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4',
        'root',
        '123456',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "DB 连接失败：{$e->getMessage()}\n");
    exit(2);
}

/** @param list<mixed> $params */
function q(PDO $pdo, string $sql, array $params = []): array
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function scalar(PDO $pdo, string $sql, array $params = []): mixed
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchColumn();
}

function hasTable(PDO $pdo, string $table): bool
{
    return (bool)scalar(
        $pdo,
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table]
    );
}

/** @param array<string,mixed> $row */
function money(mixed $v): string
{
    return number_format((float)$v, 2, '.', '');
}

$issues = [];       // 结构性 / 一致性异常（切换门禁）
$notes = [];        // 提示（不阻断）
$snapshot = [];     // 落盘基线数据

// ---- 1. 支付配置（决定回调打到哪里）---------------------------------------
$cfg = [];
if (hasTable($pdo, 'platform_settings')) {
    foreach (q($pdo, "SELECT setting_key, setting_value FROM platform_settings WHERE setting_key REGEXP 'pay|notify|wechat|alipay'") as $r) {
        $cfg[$r['setting_key']] = (string)$r['setting_value'];
    }
}
foreach (['wechat_pay_notify_url', 'alipay_notify_url'] as $k) {
    $v = $cfg[$k] ?? '';
    $snapshot['cfg_' . $k] = $v;
    if ($v === '') {
        $notes[] = "{$k} 留空 → 当前走默认地址（D1 双端并存：新框架下单打新回调，旧站下单打旧回调）";
    } else {
        $notes[] = "{$k} 已配置：{$v}";
    }
}
// 商户凭证缺失则无法产生真实支付：切换/对账无意义，明确提示
foreach (['wechat_pay_appid', 'wechat_pay_mchid', 'wechat_pay_key', 'alipay_app_id', 'alipay_private_key'] as $k) {
    if (($cfg[$k] ?? '') === '') {
        $notes[] = "商户凭证 {$k} 为空（若生产同库，则网关支付不可用，切换前须确认配置来源）";
    }
}

// ---- 2. 订单状态分布 -------------------------------------------------------
$dist = q($pdo, 'SELECT pay_status, pay_method, COUNT(*) c, SUM(amount) amt FROM orders GROUP BY pay_status, pay_method ORDER BY pay_status, pay_method');
$statusMap = [0 => '待支付', 1 => '已支付', 2 => '已关闭/退款'];
echo "==== 订单状态分布（orders）====\n";
foreach ($dist as $r) {
    $label = $statusMap[(int)$r['pay_status']] ?? ('未知(' . $r['pay_status'] . ')');
    echo sprintf("  %-12s %-10s 笔数=%-4d 金额=%s\n", $label, (string)($r['pay_method'] ?? '-'), (int)$r['c'], money($r['amt']));
}
$snapshot['order_dist'] = $dist;
$totalOrders = (int)scalar($pdo, 'SELECT COUNT(*) FROM orders');
echo "  合计订单 {$totalOrders} 笔\n";

// ---- 3. 已付订单字段完整性（回调落账结果）---------------------------------
$paid = q($pdo, "SELECT id, order_no, amount, pay_method, trade_no, paid_at, tenant_id, plan_id FROM orders WHERE pay_status = 1 ORDER BY id");
$snapshot['paid_count'] = count($paid);
echo "\n==== 已支付订单核对（共 " . count($paid) . " 笔）====\n";
foreach ($paid as $r) {
    $bad = [];
    if (trim((string)$r['trade_no']) === '') {
        $bad[] = 'trade_no 缺失';
    }
    if (empty($r['paid_at'])) {
        $bad[] = 'paid_at 缺失';
    }
    if (trim((string)$r['pay_method']) === '') {
        $bad[] = 'pay_method 缺失';
    }
    if ((float)$r['amount'] <= 0) {
        $bad[] = '金额<=0';
    }
    if ($bad) {
        $issues[] = "订单 {$r['order_no']}(id={$r['id']})：" . implode('、', $bad);
    }
}
if (!$paid) {
    $notes[] = '当前无已支付订单——切换前后无可比对的成功回调流水，对账结论仅能覆盖结构完整性';
}

// ---- 4. 异常状态检查 -------------------------------------------------------
// 未支付订单若 trade_no / paid_at 有值，说明状态机被破坏
$inconsistent = q($pdo, "SELECT id, order_no, pay_status, trade_no, paid_at FROM orders WHERE pay_status <> 1 AND (trade_no IS NOT NULL AND trade_no <> '' OR paid_at IS NOT NULL)");
foreach ($inconsistent as $r) {
    $issues[] = "订单 {$r['order_no']}(id={$r['id']}) 状态={$r['pay_status']} 但存在 trade_no/paid_at（状态机不一致）";
}
// 重复订单号
$dups = q($pdo, 'SELECT order_no, COUNT(*) c FROM orders GROUP BY order_no HAVING c > 1');
foreach ($dups as $r) {
    $issues[] = "订单号重复：{$r['order_no']} ×{$r['c']}";
}
// 重复 trade_no（不同订单共用同一流水号）
$dupTrade = q($pdo, "SELECT trade_no, COUNT(*) c, GROUP_CONCAT(order_no) ons FROM orders WHERE trade_no IS NOT NULL AND trade_no <> '' GROUP BY trade_no HAVING c > 1");
foreach ($dupTrade as $r) {
    $issues[] = "trade_no 重复：{$r['trade_no']}（订单 {$r['ons']}）";
}

// ---- 5. 金额口径：orders vs order_items -----------------------------------
if (hasTable($pdo, 'order_items')) {
    $amountRows = q($pdo, "
        SELECT o.id, o.order_no, o.amount,
               (SELECT COALESCE(SUM(oi.total_price),0) FROM order_items oi WHERE oi.order_id = o.id) item_sum,
               (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) item_cnt
        FROM orders o
        WHERE o.pay_status = 1
    ");
    echo "\n==== 已付订单金额口径（orders vs order_items）====\n";
    if (!$amountRows) {
        echo "  （无已付订单）\n";
    }
    foreach ($amountRows as $r) {
        $diff = abs((float)$r['amount'] - (float)$r['item_sum']);
        $flag = $diff > 0.01 ? '  <-- 不一致' : '';
        echo sprintf("  %s 订单=%s 明细=%s 明细行数=%d%s\n", $r['order_no'], money($r['amount']), money($r['item_sum']), (int)$r['item_cnt'], $flag);
        if ($diff > 0.01) {
            $issues[] = "订单 {$r['order_no']} 金额与明细不一致：orders={$r['amount']} items={$r['item_sum']}";
        }
    }
    $snapshot['amount_rows'] = $amountRows;
}

// ---- 6. 订单-日志引用完整性 ------------------------------------------------
if (hasTable($pdo, 'order_logs')) {
    $orphanLogs = (int)scalar($pdo, 'SELECT COUNT(*) FROM order_logs l LEFT JOIN orders o ON o.id = l.order_id WHERE o.id IS NULL');
    $snapshot['orphan_logs'] = $orphanLogs;
    if ($orphanLogs > 0) {
        // 历史遗留（2025-11 的 create/approve/ship/receive 假数据，order_id=1..5）与支付回调无关，
        // 不作为切换门禁；仅当孤儿日志里出现支付动作（pay/notify）才视为异常。
        $orphanPayLogs = (int)scalar($pdo, "
            SELECT COUNT(*) FROM order_logs l LEFT JOIN orders o ON o.id = l.order_id
            WHERE o.id IS NULL AND l.action LIKE '%pay%'
        ");
        if ($orphanPayLogs > 0) {
            $issues[] = "order_logs 存在 {$orphanPayLogs} 条孤儿支付日志（order_id 无对应订单，疑似回调漏单）";
        } else {
            $notes[] = "order_logs 有 {$orphanLogs} 条孤儿记录，但均为非支付动作（历史遗留假数据），与支付回调无关，不阻断";
        }
    }
    $noPaidLog = (int)scalar($pdo, "
        SELECT COUNT(*) FROM orders o WHERE o.pay_status = 1
          AND NOT EXISTS (SELECT 1 FROM order_logs l WHERE l.order_id = o.id AND l.action LIKE '%pay%')
    ");
    if ($noPaidLog > 0) {
        $notes[] = "有 {$noPaidLog} 笔已付订单在 order_logs 中无支付动作日志（旧数据可能未记录，不阻断）";
    }
}
// 孤儿明细同理：仅提示（历史遗留）
if (hasTable($pdo, 'order_items')) {
    $orphanItems = (int)scalar($pdo, 'SELECT COUNT(*) FROM order_items i LEFT JOIN orders o ON o.id = i.order_id WHERE o.id IS NULL');
    $snapshot['orphan_items'] = $orphanItems;
    if ($orphanItems > 0) {
        $notes[] = "order_items 有 {$orphanItems} 条孤儿明细（历史遗留），与支付回调无关，不阻断";
    }
}

// ---- 7. 租户订阅一致性（回调续期结果）-------------------------------------
if (hasTable($pdo, 'tenants') && hasTable($pdo, 'plans')) {
    $subRows = q($pdo, "
        SELECT o.order_no, o.period, t.id tenant_id, t.expires_at, t.plan_id, p.name plan_name
        FROM orders o
        JOIN tenants t ON t.id = o.tenant_id
        LEFT JOIN plans p ON p.id = o.plan_id
        WHERE o.pay_status = 1
    ");
    echo "\n==== 已付订单对应租户订阅 ====\n";
    if (!$subRows) {
        echo "  （无已付订单）\n";
    }
    foreach ($subRows as $r) {
        echo sprintf("  %s → 租户#%d %s 到期=%s\n", $r['order_no'], (int)$r['tenant_id'], (string)($r['plan_name'] ?? ''), (string)($r['expires_at'] ?? 'NULL'));
        if (empty($r['expires_at'])) {
            $issues[] = "订单 {$r['order_no']} 已付但租户 #{$r['tenant_id']} 无到期时间（订阅未激活）";
        }
    }
    $snapshot['sub_rows'] = $subRows;
}

// ---- 8. 辅助流水 recharge_records -----------------------------------------
if (hasTable($pdo, 'recharge_records')) {
    $rr = (int)scalar($pdo, 'SELECT COUNT(*) FROM recharge_records');
    $rrPaid = (int)scalar($pdo, 'SELECT COUNT(*) FROM recharge_records WHERE status = 1');
    $snapshot['recharge'] = ['total' => $rr, 'paid' => $rrPaid];
    echo "\n==== 辅助流水 recharge_records ====\n  共 {$rr} 笔，其中成功 {$rrPaid} 笔\n";
}

// ---- 9. 可选快照对比 -------------------------------------------------------
$snapshotArg = null;
foreach ($argv as $a) {
    if (str_starts_with($a, '--snapshot=')) {
        $snapshotArg = substr($a, strlen('--snapshot='));
    }
}
if ($snapshotArg !== null && is_file($snapshotArg)) {
    $prev = json_decode((string)file_get_contents($snapshotArg), true);
    if (is_array($prev)) {
        echo "\n==== 与基线快照对比 ====\n";
        $keys = array_unique(array_merge(array_keys($prev), array_keys($snapshot)));
        $changed = 0;
        foreach ($keys as $k) {
            $a = json_encode($prev[$k] ?? null);
            $b = json_encode($snapshot[$k] ?? null);
            if ($a !== $b) {
                $changed++;
                echo "  [变化] {$k}\n    基线: {$a}\n    当前: {$b}\n";
            }
        }
        echo "  共 {$changed} 项发生变化\n";
    } else {
        $notes[] = "快照文件解析失败：{$snapshotArg}";
    }
} elseif ($snapshotArg !== null) {
    // 首次运行：落盘基线
    $dir = dirname($snapshotArg);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    if (@file_put_contents($snapshotArg, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false) {
        echo "\n基线快照已写入：{$snapshotArg}\n";
    } else {
        $notes[] = "快照写入失败：{$snapshotArg}";
    }
}

// ---- 汇总 -----------------------------------------------------------------
echo "\n==== 对账结论 ====\n";
foreach ($notes as $n) {
    echo "  [提示] {$n}\n";
}
if ($issues) {
    echo "  [异常 " . count($issues) . " 项]\n";
    foreach ($issues as $i) {
        echo "    - {$i}\n";
    }
    echo "\n对账未通过：存在 " . count($issues) . " 项异常，切换前须人工核实。\n";
    exit(1);
}
echo "\n对账通过：未发现结构性 / 一致性异常。\n";
exit(0);
