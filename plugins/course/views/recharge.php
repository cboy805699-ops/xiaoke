<?php
/** 学生充值（迁移自旧 pages/course_recharge.php，P11c；表单字段与后端重算协议逐字等价） */
/** @var string $error */
/** @var string $successMessage */
/** @var array $successDetail */
/** @var string $keyword */
/** @var int $page */
/** @var int $perPage */
/** @var int $totalStudents */
use App\Core\Csrf;
use Plugin\course\CourseRecordService as R;

require_once __DIR__ . '/../../student/views/_layout.php';

student_admin_header('学生充值', \App\Tenant\TenantResolver::url('course'));
?>
<?php if ($error): ?>
<div class="flash error"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($successMessage !== ''): ?>
<div class="flash success">
  <strong>充值成功</strong><br><?= e($successMessage) ?>
  <?php if ($successDetail !== []): ?>
  <table style="margin-top:8px">
    <tbody>
    <?php foreach ($successDetail as $dLabel => $dValue): ?>
    <tr><th style="width:80px"><?= e($dLabel) ?></th><td class="num"><?= e($dValue) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <br><a href="<?= e($searchUrl) ?>">返回列表</a>
</div>
<?php endif; ?>

<p class="muted">线下收款后在此直接加课时。学生自助「申请购买」请到「消息中心」确认。</p>

<div class="panel">
  <form method="get" action="<?= e($searchUrl) ?>">
    <input type="hidden" name="_r" value="course/recharge">
    <label>搜索学生 <input type="text" name="keyword" value="<?= e($keyword) ?>" placeholder="姓名、首字母或手机号"></label>
    <button type="submit">搜索</button>
    <span class="muted">共 <?= (int)$totalStudents ?> 名学生</span>
  </form>
</div>

<div class="panel">
  <strong>搜索结果</strong>
  <?php if ($students === []): ?>
    <p class="muted"><?= $keyword !== '' ? '没有找到匹配的学生' : '暂无学生数据' ?></p>
  <?php else: ?>
  <table style="margin-top:8px">
    <thead><tr><th>#</th><th>姓名</th><th>手机号</th><th>剩余课时</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($students as $i => $s): ?>
    <tr>
      <td><?= ($page - 1) * $perPage + 1 + $i ?></td>
      <td><?= e($s['real_name']) ?></td>
      <td><?= e($s['phone'] ?: '未绑定') ?></td>
      <td class="num"><?= e(R::hours(R::remainingHours((int)$s['id']))) ?> 节</td>
      <td><a href="<?= e($searchUrl . (str_contains($searchUrl, '?') ? '&' : '?') . http_build_query(['student_id' => (int)$s['id']])) ?>">充值</a></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <?php $totalPages = (int)ceil($totalStudents / $perPage); ?>
  <?php if ($totalStudents > $perPage): ?>
  <div style="margin-top:10px">
    <?php if ($page > 1): ?><a href="<?= e($pageUrlBase . (str_contains($pageUrlBase, '?') ? '&' : '?') . 'p=' . ($page - 1)) ?>">← 上一页</a><?php endif; ?>
    <span class="muted"><?= $page ?> / <?= $totalPages ?></span>
    <?php if ($page < $totalPages): ?><a href="<?= e($pageUrlBase . (str_contains($pageUrlBase, '?') ? '&' : '?') . 'p=' . ($page + 1)) ?>">下一页 →</a><?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($selectedStudent !== null): ?>
<div class="panel" style="border-left:4px solid var(--xk-link-blue,#2563eb)">
  <strong>课程充值 — <?= e($selectedStudent['real_name']) ?></strong>
  <span class="muted"><?= e($selectedStudent['phone'] ?: '未绑定') ?> · 剩余 <?= e(R::hours(R::remainingHours((int)$selectedStudent['id']))) ?> 节</span>
  <form method="POST" action="<?= e($postUrl) ?>" style="margin-top:10px" autocomplete="off">
    <?= Csrf::field() ?>
    <input type="hidden" name="student_id" value="<?= (int)$selectedStudent['id'] ?>">

    <strong>选择课程套餐</strong><br><br>
    <?php if ($courses === []): ?>
      <p class="muted">暂无可用课程</p>
    <?php else: ?>
    <table>
      <thead><tr><th>课程</th><th>类型</th><th>共</th><th>单价</th><th>整包价</th><th>选择</th></tr></thead>
      <tbody>
      <?php foreach ($courses as $course): ?>
      <tr>
        <td><?= e($course['name']) ?></td>
        <td><?= (int)($course['course_type'] ?? 1) === 2 ? '<span class="tag">活动</span>' : '常规' ?></td>
        <td><?= (int)$course['total_lessons'] ?>节</td>
        <td class="num">¥<?= e(number_format((float)$course['unit_price'], 2)) ?>/节</td>
        <td class="num">¥<?= e(number_format((float)$course['unit_price'] * (float)$course['total_lessons'], 2)) ?></td>
        <td><button type="button" class="gray" onclick="selectCourse(<?= (int)$course['id'] ?>, <?= json_encode((string)$course['name'], JSON_UNESCAPED_UNICODE) ?>, <?= (int)$course['total_lessons'] ?>, <?= json_encode((float)$course['unit_price']) ?>, this)">选此课程</button></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>

    <?php if ($renewalPackages !== []): ?>
    <strong style="display:block;margin-top:12px">续费包</strong>
    <table style="margin-top:6px">
      <thead><tr><th>续费包</th><th>课程</th><th>课时</th><th>包价</th><th>选择</th></tr></thead>
      <tbody>
      <?php foreach ($renewalPackages as $pkg): ?>
      <tr>
        <td><?= e($pkg['name']) ?> <span class="tag">续费包</span></td>
        <td><?= e($pkg['course_name'] ?: '—') ?></td>
        <td><?= e((string)(float)$pkg['lessons']) ?>课时</td>
        <td class="num">¥<?= e(number_format((float)$pkg['price'], 2)) ?></td>
        <td><button type="button" class="gray" onclick="selectRenewal(<?= (int)$pkg['id'] ?>, <?= json_encode((string)$pkg['name'], JSON_UNESCAPED_UNICODE) ?>, <?= (int)$pkg['course_id'] ?>, <?= json_encode((string)$pkg['course_name'], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode((float)$pkg['lessons']) ?>, <?= json_encode((float)$pkg['price']) ?>, <?= json_encode((float)($pkg['course_unit_price'] ?? 0)) ?>, this)">选此续费包</button></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>

    <input type="hidden" name="course_id" id="course_id" value="">
    <input type="hidden" name="renewal_package_id" id="renewal_package_id" value="0">

    <p style="margin-top:12px"><label>已选课程 <input type="text" id="selected_course_name" readonly placeholder="请点击上方课程选择" size="40"></label></p>
    <p><label>授课老师 *
      <select name="teacher_id" id="teacher_id" required>
        <option value="">请选择授课老师</option>
        <?php foreach ($teachers as $teacher): ?>
        <option value="<?= (int)$teacher['id'] ?>"><?= e($teacher['real_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label></p>
    <p>
      <label>购买课时数 <input type="number" name="hours" id="hours" step="1" min="1" required onchange="calculateAmount()"></label>
      <label>单价（元/节） <input type="text" id="price" readonly size="8"></label>
    </p>
    <p>
      <label>教材费 <input type="number" name="material_fee" id="material_fee" step="0.01" min="0" value="0" onchange="calculateAmount()"></label>
      <label>应付费用 <input type="text" id="total_fee" readonly value="¥0.00" size="10"></label>
    </p>
    <p><label>实付金额 <input type="number" name="amount" id="amount" step="0.01" min="0" value="0" required></label></p>
    <p><label>备注 <textarea name="remark" id="remark" rows="2" placeholder="选填"></textarea></label></p>
    <button type="submit">确认购买</button>
  </form>
</div>

<script>
var currentPrice = 0;

function selectCourse(id, name, lessons, price, el) {
    document.getElementById('course_id').value = id;
    document.getElementById('renewal_package_id').value = 0;
    document.getElementById('selected_course_name').value = name + '（共' + lessons + '节）';
    document.getElementById('hours').value = lessons;
    document.getElementById('price').value = price;
    document.getElementById('material_fee').value = 0;
    currentPrice = price;
    if (el) {
        document.querySelectorAll('.panel button.gray').forEach(function (b) { b.style.outline = ''; });
        el.style.outline = '2px solid var(--xk-link-blue,#2563eb)';
    }
    calculateAmount();
}

function selectRenewal(pkgId, pkgName, courseId, courseName, lessons, price, unitPrice, el) {
    document.getElementById('course_id').value = courseId;
    document.getElementById('renewal_package_id').value = pkgId;
    document.getElementById('selected_course_name').value = pkgName + '（' + courseName + '，' + lessons + '课时）';
    document.getElementById('hours').value = lessons;
    document.getElementById('price').value = Number(unitPrice).toFixed(2);
    document.getElementById('material_fee').value = 0;
    currentPrice = Number(unitPrice) || 0;
    if (el) {
        document.querySelectorAll('.panel button.gray').forEach(function (b) { b.style.outline = ''; });
        el.style.outline = '2px solid var(--xk-link-blue,#2563eb)';
    }
    var totalFee = Number(price) || 0;
    document.getElementById('total_fee').value = '¥' + totalFee.toFixed(2);
    document.getElementById('amount').value = totalFee.toFixed(2);
}

function calculateAmount() {
    var hours = parseFloat(document.getElementById('hours').value) || 0;
    var materialFee = parseFloat(document.getElementById('material_fee').value) || 0;
    var totalFee = hours * currentPrice + materialFee;
    document.getElementById('total_fee').value = '¥' + totalFee.toFixed(2);
    document.getElementById('amount').value = totalFee.toFixed(2);
}
</script>
<?php endif; ?>

<?php student_admin_footer(); ?>
