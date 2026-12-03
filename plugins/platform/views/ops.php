<?php
/**
 * 平台运维监控看板（迁移自旧 platform/pages/admin/ops.php）：
 * 到期/滞留订单/短信失败/待提现/PHP 错误日志五维巡检（只读，无推送）。
 * 变量：$pageTitle,$active,$alertCount,$expiringSoon,$expired,$stuckOrders,$unpaidCount,
 *       $smsFailCount,$smsFails,$pendingWithdraw,$withdrawRows,$phpErrors,$errorLogPath
 */
require __DIR__ . '/_layout.php';
platform_layout_header($pageTitle, $active);

function opsCard(string $title, array $rows, callable $rowRender, string $empty = '暂无'): void
{
    echo '<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;">';
    echo '<div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">' . e($title) . '</h2></div>';
    if ($rows === []) {
        echo '<p style="padding:12px 16px;color:#94a3b8;font-size:13px;margin:0;">' . e($empty) . '</p>';
    } else {
        echo '<table style="width:100%;border-collapse:collapse;font-size:13px;"><thead><tr style="background:#f8fafc;text-align:left;">';
        echo '<th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">机构</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">到期时间</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $t) {
            $rowRender($t);
        }
        echo '</tbody></table>';
    }
    echo '</div>';
}
?>
<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;padding:14px 20px;font-size:13px;color:#64748b;line-height:1.6;">
    运维监控用于日常巡检：机构到期、卡住的待付订单、短信失败、PHP 错误日志、跨租户待处理提现。当前为看板查看，不含邮件推送。
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:16px;">
    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;padding:16px 20px;">
        <div style="font-size:26px;font-weight:bold;color:#f59e0b;"><?= (int)$alertCount ?></div>
        <div style="font-size:13px;color:#64748b;">关注项（有数据的监控维度数）</div>
    </div>
    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;padding:16px 20px;">
        <div style="font-size:26px;font-weight:bold;color:#1cc88a;"><?= count($expiringSoon) ?></div>
        <div style="font-size:13px;color:#64748b;">7 天内到期</div>
    </div>
    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;padding:16px 20px;">
        <div style="font-size:26px;font-weight:bold;color:#8b5cf6;"><?= (int)$pendingWithdraw ?></div>
        <div style="font-size:13px;color:#64748b;">待处理提现</div>
    </div>
    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;padding:16px 20px;">
        <div style="font-size:26px;font-weight:bold;color:#4e73df;"><?= (int)$unpaidCount ?></div>
        <div style="font-size:13px;color:#64748b;">超时未付订单（创建超 30 分钟）</div>
    </div>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));gap:16px;">
    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">即将到期（7 天内）</h2></div>
        <?php if (empty($expiringSoon)): ?>
        <p style="padding:12px 16px;color:#94a3b8;font-size:13px;margin:0;">暂无</p>
        <?php else: ?>
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
            <thead><tr style="background:#f8fafc;text-align:left;"><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">机构</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">到期时间</th></tr></thead>
            <tbody><?php foreach ($expiringSoon as $t): ?>
            <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e($t['name']) ?> <span style="color:#94a3b8;"><?= e($t['slug']) ?></span></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e($t['expires_at']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table>
        <?php endif; ?>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">已过期</h2></div>
        <?php if (empty($expired)): ?>
        <p style="padding:12px 16px;color:#94a3b8;font-size:13px;margin:0;">暂无</p>
        <?php else: ?>
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
            <thead><tr style="background:#f8fafc;text-align:left;"><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">机构</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">到期时间</th></tr></thead>
            <tbody><?php foreach ($expired as $t): ?>
            <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e($t['name']) ?> <span style="color:#94a3b8;"><?= e($t['slug']) ?></span></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e($t['expires_at']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table>
        <?php endif; ?>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">超时未付订单</h2></div>
        <?php if (empty($stuckOrders)): ?>
        <p style="padding:12px 16px;color:#94a3b8;font-size:13px;margin:0;">暂无</p>
        <?php else: ?>
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
            <thead><tr style="background:#f8fafc;text-align:left;"><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">订单号</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">机构</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">金额</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">创建时间</th></tr></thead>
            <tbody><?php foreach ($stuckOrders as $o): ?>
            <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e($o['order_no']) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e((string)($o['tenant_name'] ?: ('#' . ($o['slug'] ?? '')))) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;">¥<?= number_format((float)$o['amount'], 2) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e($o['created_at']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table>
        <?php endif; ?>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">待处理提现（全平台）</h2></div>
        <?php if (empty($withdrawRows)): ?>
        <p style="padding:12px 16px;color:#94a3b8;font-size:13px;margin:0;">暂无</p>
        <?php else: ?>
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
            <thead><tr style="background:#f8fafc;text-align:left;"><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">机构</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">申请人</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">金额</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">状态</th></tr></thead>
            <tbody><?php foreach ($withdrawRows as $w): ?>
            <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e((string)($w['tenant_name'] ?: ('租户#' . $w['tenant_id']))) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e((string)($w['real_name'] ?: '-')) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;">¥<?= number_format((float)$w['amount'], 2) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= (int)$w['status'] === 0 ? '待审核' : '待打款' ?></td></tr>
            <?php endforeach; ?></tbody>
        </table>
        <?php endif; ?>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">近 7 日短信失败（<?= (int)$smsFailCount ?>）</h2></div>
        <?php if (empty($smsFails)): ?>
        <p style="padding:12px 16px;color:#94a3b8;font-size:13px;margin:0;">暂无失败记录（含 stub 成功写入时可能为空）</p>
        <?php else: ?>
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
            <thead><tr style="background:#f8fafc;text-align:left;"><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">手机</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">场景</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">响应</th><th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">时间</th></tr></thead>
            <tbody><?php foreach ($smsFails as $s): ?>
            <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e((string)($s['phone'] ?? '')) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e((string)($s['scene'] ?? '')) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;max-width:220px;word-break:break-all;"><?= e((string)($s['provider_response'] ?? '')) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e((string)($s['created_at'] ?? '')) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table>
        <?php endif; ?>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">PHP 错误日志（末尾）</h2></div>
        <?php if (empty($phpErrors)): ?>
        <p style="padding:12px 16px;color:#94a3b8;font-size:13px;margin:0;">无日志文件或暂无内容：<?= e($errorLogPath) ?></p>
        <?php else: ?>
        <pre style="margin:0;padding:12px 16px;max-height:360px;overflow:auto;font-size:12px;line-height:1.45;background:#0f172a;color:#e2e8f0;border-radius:0 0 10px 10px;"><?php
            foreach ($phpErrors as $line) {
                echo e($line) . "\n";
            }
        ?></pre>
        <?php endif; ?>
    </div>
</div>
<?php platform_layout_footer();
