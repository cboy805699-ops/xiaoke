<?php
/** @var array $rows @var string $q @var int $page @var int $pages */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

// 上课积分档位（旧 points_list.php：未自定义时展示默认档位；编辑保存走 presets/save JSON 端点）
$pointsPresets = \Plugin\course\CourseRecordService::pointsPresets();
if ($pointsPresets === []) {
    $pointsPresets = [5, 10, 15, 20];
}
$presetsSaveUrl = TenantResolver::url('/points/presets/save');

admin_layout_header('积分管理', '教务', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-star"></i>积分管理</h1>
</div>
<style>
/* 旧 points_list 档位卡/弹窗的 xk- 等价实现（页面内 scoped） */
.pl-preset-chips{display:flex;flex-wrap:wrap;gap:8px;padding:0 16px 12px}
.pl-preset-chip{border:1px solid var(--xk-border,#e5e7eb);border-radius:999px;padding:3px 12px;font-size:13px}
.pl-preset-chip.editable{position:relative;padding-right:26px}
.pl-preset-chip.editable button{position:absolute;top:50%;right:4px;transform:translateY(-50%);border:0;background:none;color:var(--xk-muted,#6b7280);cursor:pointer;font-size:14px;line-height:1}
.pl-preset-tip{font-size:12px;color:var(--xk-muted,#6b7280);padding:0 16px 12px}
.pl-preset-add{display:flex;gap:8px;padding:0 16px 12px}
.pl-preset-add .xk-input{flex:1;min-width:120px}
.pl-modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:center;justify-content:center;z-index:60}
.pl-modal-overlay.active{display:flex}
.pl-modal{background:var(--xk-card-bg,#fff);border-radius:14px;width:min(420px,92vw);max-height:86vh;overflow:auto;box-shadow:0 10px 40px rgba(0,0,0,.2)}
.pl-modal-head{display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:1px solid var(--xk-border,#e5e7eb);font-weight:600}
.pl-modal-close{border:0;background:none;font-size:20px;cursor:pointer;color:var(--xk-muted,#6b7280)}
.pl-modal-body{padding:12px 0 0}
.pl-preset-list{display:flex;flex-wrap:wrap;gap:8px;padding:0 16px 12px}
</style>
<div class="xk-card">
    <div class="xk-card-head">
        <strong>学员积分</strong>
        <a class="xk-link-btn is-main" href="<?= e(TenantResolver::url('/points/products')) ?>">商品管理</a>
    </div>
    <form class="xk-form-row" method="get" action="<?= e(TenantResolver::url('/points')) ?>">
        <input type="hidden" name="_r" value="points">
        <label class="xk-form-label" for="pointsQ">搜索</label>
        <input class="xk-input" id="pointsQ" type="text" name="q" value="<?= e($q) ?>" placeholder="按姓名/用户名/手机号搜索">
        <button class="xk-btn xk-btn-primary" type="submit">搜索</button>
    </form>
</div>

<!-- 上课积分档位卡（旧 points-preset-card） -->
<div class="xk-card" style="margin-top:14px">
    <div class="xk-card-head">
        <strong><i class="fa-solid fa-sliders"></i> 上课积分档位</strong>
        <button type="button" class="xk-btn xk-btn-ghost xk-btn-sm" onclick="plTogglePresetModal()">设置</button>
    </div>
    <div class="pl-preset-chips" id="plPresetViewChips">
        <?php foreach ($pointsPresets as $p): ?>
        <span class="pl-preset-chip"><?= (int)$p ?> 分</span>
        <?php endforeach; ?>
    </div>
    <div class="pl-preset-tip">消课录入、奖励积分等处使用的分数选项，可自定义添加</div>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <?php if ($rows === []): ?>
    <div class="xk-empty"><span class="xk-empty-icon"><i class="fa-regular fa-star"></i></span><p>暂无学员</p></div>
    <?php else: ?>
    <table class="xk-table">
        <thead><tr><th>ID</th><th>姓名</th><th>用户名</th><th>手机号</th><th>当前积分</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $s): ?>
        <tr>
            <td class="xk-num"><?= (int)$s['id'] ?></td>
            <td><?= e($s['real_name']) ?></td>
            <td><?= e($s['username']) ?></td>
            <td><?= e($s['phone'] ?: '-') ?></td>
            <td><span class="xk-hours"><?= (int)$s['balance'] ?><small>分</small></span></td>
            <td><a class="xk-link-btn is-main" href="<?= e(TenantResolver::url('/points/manage/' . $s['id'])) ?>">积分明细 / 调整</a></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php if ($pages > 1): ?>
<div class="xk-pager">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
        <?php if ($i === $page): ?><span class="is-current"><?= $i ?></span><?php else: ?><a href="<?= e(TenantResolver::url('/points?page=' . $i . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</div>
<?php endif; ?>

<!-- 上课积分档位设置弹窗（旧 presetModal） -->
<div class="pl-modal-overlay" id="plPresetModal" onclick="plHidePresetModal(event)">
    <div class="pl-modal" onclick="event.stopPropagation()">
        <div class="pl-modal-head">
            <span>上课积分档位设置</span>
            <button type="button" class="pl-modal-close" onclick="plHidePresetModal()">&times;</button>
        </div>
        <div class="pl-modal-body">
            <div class="pl-preset-list" id="plPresetEditChips"></div>
            <div class="pl-preset-add">
                <input type="number" id="plPresetAddInput" class="xk-input" min="1" max="100" placeholder="积分值（1-100）">
                <button type="button" class="xk-btn xk-btn-ghost" onclick="plAddPresetValue()">添加</button>
            </div>
            <div class="pl-preset-tip">最多 12 个档位，保存后消课录入、奖励积分等处的分数选项同步更新</div>
            <div style="padding:0 16px 16px"><button type="button" class="xk-btn xk-btn-primary" style="width:100%;justify-content:center" onclick="plSavePresets()">保存</button></div>
        </div>
    </div>
</div>

<script>
var PL_CURRENT_PRESETS = <?= json_encode($pointsPresets) ?>;
var PL_SAVE_URL = <?= json_encode($presetsSaveUrl) ?>;

function plRenderPresetEditChips() {
    var wrap = document.getElementById('plPresetEditChips');
    if (!wrap) return;
    wrap.innerHTML = '';
    PL_CURRENT_PRESETS.forEach(function (p, idx) {
        var chip = document.createElement('span');
        chip.className = 'pl-preset-chip editable';
        chip.textContent = p + ' 分';
        var del = document.createElement('button');
        del.type = 'button';
        del.innerHTML = '&times;';
        del.onclick = function () {
            PL_CURRENT_PRESETS.splice(idx, 1);
            plRenderPresetEditChips();
        };
        chip.appendChild(del);
        wrap.appendChild(chip);
    });
}

function plRenderPresetViewChips() {
    var wrap = document.getElementById('plPresetViewChips');
    if (!wrap) return;
    wrap.innerHTML = '';
    PL_CURRENT_PRESETS.forEach(function (p) {
        var chip = document.createElement('span');
        chip.className = 'pl-preset-chip';
        chip.textContent = p + ' 分';
        wrap.appendChild(chip);
    });
}

function plTogglePresetModal() {
    var modal = document.getElementById('plPresetModal');
    if (!modal) return;
    plRenderPresetEditChips();
    modal.classList.add('active');
}

function plHidePresetModal(e) {
    if (e && e.target !== e.currentTarget) return;
    var modal = document.getElementById('plPresetModal');
    if (modal) modal.classList.remove('active');
}

function plAddPresetValue() {
    var input = document.getElementById('plPresetAddInput');
    var v = parseInt(input.value) || 0;
    if (v <= 0 || v > 100) {
        alert('请输入 1-100 之间的积分值');
        return;
    }
    if (PL_CURRENT_PRESETS.indexOf(v) !== -1) {
        alert('该积分值已存在');
        return;
    }
    if (PL_CURRENT_PRESETS.length >= 12) {
        alert('最多设置 12 个档位');
        return;
    }
    PL_CURRENT_PRESETS.push(v);
    PL_CURRENT_PRESETS.sort(function (a, b) { return a - b; });
    input.value = '';
    plRenderPresetEditChips();
}

function plSavePresets() {
    if (!PL_CURRENT_PRESETS.length) {
        alert('请至少保留一个积分档位');
        return;
    }
    var xhr = new XMLHttpRequest();
    xhr.open('POST', PL_SAVE_URL, true);
    xhr.setRequestHeader('Content-Type', 'application/json; charset=utf-8');
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    if (csrfMeta) xhr.setRequestHeader('X-CSRF-Token', csrfMeta.content);
    xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) return;
        var res = null;
        try { res = JSON.parse(xhr.responseText); } catch (e) {}
        if (xhr.status === 200 && res && res.success) {
            PL_CURRENT_PRESETS = res.presets || [];
            plRenderPresetViewChips();
            plHidePresetModal();
            alert('上课积分档位已保存');
        } else {
            alert((res && res.message) || '保存失败，请重试');
        }
    };
    xhr.send(JSON.stringify({ presets: PL_CURRENT_PRESETS }));
}
</script>
<?php admin_layout_footer(); ?>
