<?php
/**
 * 打卡点评表单（R3-4c 接入设计系统：xk-page-head 白卡 + xk-card 表单）。
 * 旧版无独立同功能页（旧点评内联在 checkin_student_records 时间线内），随新版路由
 * /review/{id} 保留契约：POST rating/score/comment + CSRF，保存后 302 回记录列表。
 *
 * @var array $record
 */
use App\Tenant\TenantResolver;

$action = TenantResolver::url('checkin/review/' . $record['id']);

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('点评打卡', '教务', TenantResolver::url('checkin/records/' . $record['task_id']));
$e = 'htmlspecialchars';
?>
<div class="xk-card" style="max-width:620px">
  <div class="xk-card-head"><i class="fa-solid fa-comment-dots" style="color:var(--xk-primary)"></i>点评打卡记录 #<?= $e((string)$record['id']) ?></div>
  <p class="xk-muted" style="margin:0 0 12px">学生：<?= $e($record['student_name'] ?: ('学员#' . $record['student_id'])) ?> · 日期：<?= $e($record['checkin_date']) ?></p>
  <p style="margin:0 0 16px"><?= $e((string)$record['content']) ?></p>
  <form method="post" action="<?= $e($action) ?>">
    <?= \App\Core\Csrf::field() ?>
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="rating" style="min-width:0;display:block;margin-bottom:6px">评级</label>
      <select class="xk-input" name="rating" id="rating" style="width:100%">
        <option value="0" <?= (int)$record['rating'] === 0 ? 'selected' : '' ?>>待点评</option>
        <option value="2" <?= (int)$record['rating'] === 2 ? 'selected' : '' ?>>好</option>
        <option value="3" <?= (int)$record['rating'] === 3 ? 'selected' : '' ?>>优秀</option>
      </select>
    </div>
    <div class="xk-form-row" style="display:block;margin-bottom:16px">
      <label class="xk-form-label" for="score" style="min-width:0;display:block;margin-bottom:6px">评分（0-100）</label>
      <input class="xk-input" type="number" name="score" id="score" min="0" max="100" value="<?= $e((string)($record['score'] ?? 0)) ?>" style="width:100%">
    </div>
    <div class="xk-form-row" style="display:block;margin-bottom:20px">
      <label class="xk-form-label" for="comment" style="min-width:0;display:block;margin-bottom:6px">点评</label>
      <textarea class="xk-input" name="comment" id="comment" rows="3" style="width:100%"><?= $e((string)($record['comment'] ?? '')) ?></textarea>
    </div>
    <button type="submit" class="xk-btn xk-btn-primary">保存点评</button>
    <a class="xk-link-btn" style="margin-left:12px" href="<?= $e(TenantResolver::url('checkin/records/' . $record['task_id'])) ?>">返回</a>
  </form>
</div>
<?php admin_layout_footer(); ?>
