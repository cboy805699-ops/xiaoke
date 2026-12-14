<?php
/** 订阅消息管理（旧 pages/subscribe_manage.php + batch_ajax） */
/** @var array $data */
/** @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$base = \App\Tenant\TenantResolver::url('system/subscribe');
$batchUrl = \App\Tenant\TenantResolver::url('system/subscribe/batch');
admin_layout_header('订阅消息管理', '系统');
admin_layout_flash($flash);
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/pages/subscribe_manage.css token 化
   等价实现（页内 scoped）；sm-card/sm-tip/sm-card-title 卡片形态回退，批量为新版增量保留。 */
$e = 'htmlspecialchars';
?>
<style>
/* 旧 css/pages/subscribe_manage.css token 化等价实现 */
.sm-tip { background: var(--xk-primary-soft); border: 1px solid var(--xk-soft-border); border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; font-size: 13px; color: var(--xk-text); line-height: 1.7; }
.sm-tip-sub { color: var(--xk-text-2); margin-top: 4px; }
.sm-card { background: var(--xk-surface); border-radius: 12px; padding: 16px; margin-bottom: 12px; box-shadow: var(--xk-shadow); border: 1px solid var(--xk-border); }
.sm-card-title { display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 700; color: var(--xk-text); margin-bottom: 12px; flex-wrap: wrap; }
.sm-card-title i { color: var(--xk-primary); }
.sm-count { margin-left: auto; font-size: 12px; font-weight: 600; color: #94a3b8; }
.sm-card input[type="text"] { height: 36px; border: 1px solid var(--xk-border); border-radius: 8px; padding: 0 10px; font-size: 13px; }
.sm-card button[type="submit"], .sm-card button[type="button"] { padding: 8px 14px; border-radius: 8px; font-size: 13px; }
</style>
<div class="sm-tip">
  <p><b>使用流程：</b>① 在微信公众平台「订阅消息-公共模板库」选用模板并复制模板 ID；② 下方填写模板 ID 后保存；
  ③ 学员在小程序「我的-订阅提醒」里点授权（每授权一次可收到 1 条）；④ 消课提醒在消课后自动发送，缴费到期提醒在列表里手动发送。</p>
  <p class="sm-tip-sub">学员未绑定微信或未授权（次数用完）时无法收到，发送记录里会标明原因。</p>
</div>
<div class="sm-card">
  <div class="sm-card-title"><i class="fa-solid fa-sliders"></i>模板设置</div>
  <form method="POST" action="<?= e($base) ?>" style="margin-top:10px">
    <?= Csrf::field() ?><input type="hidden" name="action" value="save_config">
    <?php foreach ($data['keys'] as $key):
      $def = $data['defs'][$key];
      $cfg = $data['config'][$key] ?? ['enabled' => 0, 'tpl_id' => '', 'fields' => []]; ?>
      <div style="border:1px solid var(--xk-border);border-radius:8px;padding:12px;margin-bottom:10px;background:#fafbfe">
        <label><input type="checkbox" name="cfg[<?= e($key) ?>][enabled]" value="1" <?= !empty($cfg['enabled']) ? 'checked' : '' ?>> <b><?= e($def['name'] ?? $key) ?></b></label>
        <div class="row" style="margin-top:8px"><label style="width:80px">模板 ID</label>
          <input type="text" name="cfg[<?= e($key) ?>][tpl_id]" value="<?= e($cfg['tpl_id']) ?>" style="width:60%" placeholder="如 AbC123xxx…（公众平台-我的模板里复制）"></div>
        <?php foreach (($def['slots'] ?? []) as $slot => $info): ?>
          <div class="row"><label style="width:80px"><?= e($info['name'] ?? $slot) ?></label>
            <input type="text" name="cfg[<?= e($key) ?>][fields][<?= e($slot) ?>]" value="<?= e($cfg['fields'][$slot] ?? ($info['default'] ?? '')) ?>" style="width:60%"></div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <button type="submit" style="background:var(--xk-success);border-color:var(--xk-success);color:#fff"><i class="fa-solid fa-floppy-disk"></i> 保存模板设置</button>
  </form>
</div>
<div class="sm-card">
  <div class="sm-card-title"><i class="fa-solid fa-clock-rotate-left"></i>消课提醒 · 今日课程<span class="sm-count">最近 <?= count($data['lesson_rows']) ?> 条</span></div>
  <button type="button" onclick="send('lesson', 'lesson_ids')">批量发送</button>
  <div class="tbl-scroll">
  <table style="margin-top:8px"><thead><tr><th>选</th><th>学员</th><th>课程</th><th>时间</th><th>课时</th><th>剩余</th><th>配额</th></tr></thead><tbody>
  <?php foreach ($data['lesson_rows'] as $row): $sid = (int)($row['student_id'] ?? 0); ?>
    <tr><td><input type="checkbox" class="lesson_ids" value="<?= (int)($row['record_id'] ?? $row['id'] ?? 0) ?>"></td>
      <td><?= e($row['student_name'] ?? '') ?></td><td><?= e($row['course_name'] ?? '') ?></td>
      <td><?= e($row['created_at'] ?? '') ?></td><td><?= e($row['hours'] ?? '') ?></td><td><?= e($row['remain_lessons'] ?? '') ?></td>
      <td><?= (int)($data['quotas'][$sid]['quota'] ?? 0) ?></td></tr>
  <?php endforeach; ?></tbody></table>
  </div>
</div>
<div class="sm-card">
  <div class="sm-card-title"><i class="fa-solid fa-hourglass-half"></i>缴费到期提醒<span class="sm-count"><?= count($data['pay_rows']) ?> 人次</span></div>
  <form method="GET" class="row"><input type="hidden" name="_r" value="system/subscribe">
    <?php foreach ([3, 7, 15, 30, 60] as $d): ?><a href="<?= e(\App\Tenant\TenantResolver::url('system/subscribe', ['days' => $d])) ?>"><?= $d ?> 天</a><?php endforeach; ?>
    <span class="muted">当前：<?= (int)$data['days'] ?> 天</span></form>
  <button type="button" onclick="send('pay', 'pay_ids')">批量发送</button>
  <div class="tbl-scroll">
  <table style="margin-top:8px"><thead><tr><th>选</th><th>学员</th><th>到期日</th><th>剩余课时</th><th>配额</th></tr></thead><tbody>
  <?php foreach ($data['pay_rows'] as $row): $sid = (int)($row['student_id'] ?? $row['id'] ?? 0); ?>
    <tr><td><input type="checkbox" class="pay_ids" value="<?= (int)($row['id'] ?? 0) ?>"></td>
      <td><?= e($row['real_name'] ?? '') ?></td><td><?= e($row['valid_until'] ?? '') ?></td>
      <td><?= e((float)($row['total_lessons'] ?? 0) - (float)($row['used_lessons'] ?? 0)) ?></td>
      <td><?= (int)($data['quotas'][$sid]['quota'] ?? 0) ?></td></tr>
  <?php endforeach; ?></tbody></table>
  </div>
</div>
<div class="sm-card">
  <div class="sm-card-title"><i class="fa-solid fa-clock-rotate-left"></i>最近发送记录<span class="sm-count"><?= count($data['logs']) ?> 条</span></div>
  <div class="tbl-scroll">
  <table style="margin-top:8px"><thead><tr><th>时间</th><th>学员</th><th>模板</th><th>结果</th></tr></thead><tbody>
  <?php foreach ($data['logs'] as $log): ?>
    <tr><td><?= e($log['created_at'] ?? '') ?></td><td><?= e($log['student_name'] ?? '') ?></td>
      <td><?= e($log['title'] ?? '') ?></td><td><?= e($log['message'] ?? '') ?></td></tr>
  <?php endforeach; ?></tbody></table>
  </div>
</div>
<script>
const csrf = '<?= e(\App\Core\Csrf::token()) ?>';
const batchUrl = <?= json_encode($batchUrl) ?>;
function send(kind, cls) {
  const ids = [...document.querySelectorAll('.' + cls + ':checked')].map(el => Number(el.value));
  if (!ids.length) { alert('请先选择要发送的学员'); return; }
  for (let i = 0; i < ids.length; i += 10) {
    fetch(batchUrl, {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
      body: JSON.stringify({kind, sc_ids: ids.slice(i, i+10)})})
      .then(r => r.json()).then(d => {
        if (!d.success) alert(d.message || '发送失败'); else location.reload();
      });
  }
}
</script>
<?php admin_layout_footer(); ?>
