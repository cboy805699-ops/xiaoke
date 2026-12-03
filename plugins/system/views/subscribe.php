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
?>
<div class="panel">
  <strong>模板设置</strong>
  <form method="POST" action="<?= e($base) ?>" style="margin-top:10px">
    <?= Csrf::field() ?><input type="hidden" name="action" value="save_config">
    <?php foreach ($data['keys'] as $key):
      $def = $data['defs'][$key];
      $cfg = $data['config'][$key] ?? ['enabled' => 0, 'tpl_id' => '', 'fields' => []]; ?>
      <div style="border:1px solid #eee;border-radius:6px;padding:12px;margin-bottom:10px">
        <label><input type="checkbox" name="cfg[<?= e($key) ?>][enabled]" value="1" <?= !empty($cfg['enabled']) ? 'checked' : '' ?>> <?= e($def['name'] ?? $key) ?></label>
        <div class="row" style="margin-top:8px"><label style="width:80px">模板 ID</label>
          <input name="cfg[<?= e($key) ?>][tpl_id]" value="<?= e($cfg['tpl_id']) ?>" style="width:60%"></div>
        <?php foreach (($def['slots'] ?? []) as $slot => $info): ?>
          <div class="row"><label style="width:80px"><?= e($info['name'] ?? $slot) ?></label>
            <input name="cfg[<?= e($key) ?>][fields][<?= e($slot) ?>]" value="<?= e($cfg['fields'][$slot] ?? ($info['default'] ?? '')) ?>" style="width:60%"></div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <button type="submit">保存配置</button>
  </form>
</div>
<div class="panel">
  <strong>消课提醒 · 今日课程（<?= count($data['lesson_rows']) ?>）</strong>
  <button type="button" onclick="send('lesson', 'lesson_ids')">批量发送</button>
  <table style="margin-top:8px"><thead><tr><th>选</th><th>学员</th><th>课程</th><th>时间</th><th>课时</th><th>剩余</th><th>配额</th></tr></thead><tbody>
  <?php foreach ($data['lesson_rows'] as $row): $sid = (int)($row['student_id'] ?? 0); ?>
    <tr><td><input type="checkbox" class="lesson_ids" value="<?= (int)($row['record_id'] ?? $row['id'] ?? 0) ?>"></td>
      <td><?= e($row['student_name'] ?? '') ?></td><td><?= e($row['course_name'] ?? '') ?></td>
      <td><?= e($row['created_at'] ?? '') ?></td><td><?= e($row['hours'] ?? '') ?></td><td><?= e($row['remain_lessons'] ?? '') ?></td>
      <td><?= (int)($data['quotas'][$sid]['quota'] ?? 0) ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<div class="panel">
  <strong>缴费到期提醒（<?= count($data['pay_rows']) ?>）</strong>
  <form method="GET" class="row"><input type="hidden" name="_r" value="system/subscribe">
    <?php foreach ([3, 7, 15, 30, 60] as $d): ?><a href="<?= e(\App\Tenant\TenantResolver::url('system/subscribe', ['days' => $d])) ?>"><?= $d ?> 天</a><?php endforeach; ?>
    <span class="muted">当前：<?= (int)$data['days'] ?> 天</span></form>
  <button type="button" onclick="send('pay', 'pay_ids')">批量发送</button>
  <table style="margin-top:8px"><thead><tr><th>选</th><th>学员</th><th>到期日</th><th>剩余课时</th><th>配额</th></tr></thead><tbody>
  <?php foreach ($data['pay_rows'] as $row): $sid = (int)($row['student_id'] ?? $row['id'] ?? 0); ?>
    <tr><td><input type="checkbox" class="pay_ids" value="<?= (int)($row['id'] ?? 0) ?>"></td>
      <td><?= e($row['real_name'] ?? '') ?></td><td><?= e($row['valid_until'] ?? '') ?></td>
      <td><?= e((float)($row['total_lessons'] ?? 0) - (float)($row['used_lessons'] ?? 0)) ?></td>
      <td><?= (int)($data['quotas'][$sid]['quota'] ?? 0) ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<div class="panel">
  <strong>发送记录（<?= count($data['logs']) ?>）</strong>
  <table style="margin-top:8px"><thead><tr><th>时间</th><th>学员</th><th>模板</th><th>结果</th></tr></thead><tbody>
  <?php foreach ($data['logs'] as $log): ?>
    <tr><td><?= e($log['created_at'] ?? '') ?></td><td><?= e($log['student_name'] ?? '') ?></td>
      <td><?= e($log['title'] ?? '') ?></td><td><?= e($log['message'] ?? '') ?></td></tr>
  <?php endforeach; ?></tbody></table>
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
