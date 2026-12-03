<?php
/**
 * 海报背景预设管理（迁移自旧 platform/pages/admin/poster_presets.php）：
 * 预设网格 CRUD + 上传（走平台统一存储）+ 同步到全部机构 + 本地预设推云。
 * 变量：$pageTitle,$active,$error,$success,$presets,$editing,$isNew,$showForm,
 *       $storageLabel,$storageType,$csrfField
 */
require __DIR__ . '/_layout.php';
platform_layout_header($pageTitle, $active);
?>
<?php if ($error): ?><div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;margin-bottom:16px;white-space:pre-wrap;"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:12px 16px;color:#13855c;margin-bottom:16px;white-space:pre-wrap;"><?= e($success) ?></div><?php endif; ?>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
    <div style="padding:16px 20px;color:#64748b;font-size:13px;line-height:1.7;">
        在此管理全平台招生/推荐海报的<strong>预设背景图</strong>。上传走平台统一存储（当前：<strong><?= e($storageLabel) ?></strong>）。
        编辑保存后，可一键同步到各机构「海报背景管理」。
        <?php if ($storageType === STORAGE_TYPE_LOCAL): ?>
        <br><span style="color:#b45309">当前为本地存储。若要用七牛，请先到
        <a href="/v2.php?_r=platform/upload-settings" style="color:#4e73df;">上传设置</a> 配置并测试通过。</span>
        <?php endif; ?>
    </div>
</div>

<?php if ($showForm): ?>
<?php
    $formTitle = $editing ? '编辑预设' : '新增预设';
    $fTitle = $editing['title'] ?? '';
    $fSort = (int)($editing['sort_order'] ?? 0);
    $fStatus = isset($editing['status']) ? (int)$editing['status'] : 1;
    $fSlot = $editing['slot_key'] ?? '';
    $fImg = $editing['image_path'] ?? '';
?>
<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
    <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;"><?= e($formTitle) ?></h2></div>
    <form method="POST" enctype="multipart/form-data" action="/v2.php?_r=platform/poster-presets" style="padding:16px 20px;">
        <?= $csrfField ?>
        <input type="hidden" name="form_action" value="save_item">
        <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">

        <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">名称 *</label>
            <input type="text" name="title" value="<?= e((string)$fTitle) ?>" required maxlength="80" placeholder="如：宣纸朱砂"
                   style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
        <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">标识 slot_key<?= $editing ? '' : '（可留空自动生成）' ?></label>
            <input type="text" name="slot_key" value="<?= e((string)$fSlot) ?>" maxlength="40" placeholder="如：01-xuan-zhusha" <?= $editing ? 'readonly' : '' ?>
                   style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
        <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">排序</label>
            <input type="number" name="sort_order" value="<?= (int)$fSort ?>" min="0"
                   style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
        <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">状态</label>
            <select name="status" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;">
                <option value="1" <?= $fStatus === 1 ? 'selected' : '' ?>>显示</option>
                <option value="0" <?= $fStatus === 0 ? 'selected' : '' ?>>隐藏</option>
            </select></div>
        <div style="margin-bottom:16px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">背景图片 <?= $editing ? '（不选则保留原图）' : '*' ?></label>
            <?php if ($fImg !== ''): ?>
            <div style="margin-bottom:10px;">
                <img src="<?= e(getPlatformPosterPresetUrl((string)$fImg)) ?>" alt=""
                     style="max-width:180px;max-height:240px;border-radius:8px;object-fit:cover;border:1px solid #e2e8f0">
                <div style="font-size:12px;color:#94a3b8;margin-top:6px;word-break:break-all"><?= e((string)$fImg) ?></div>
            </div>
            <?php endif; ?>
            <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" <?= $editing ? '' : 'required' ?>>
            <div style="margin-top:6px;font-size:12px;color:#94a3b8;">建议竖版 A4 比例；上传后自动按平台存储配置推到<?= e($storageLabel) ?>。</div>
        </div>
        <div style="display:flex;gap:10px;">
            <button type="submit" style="background:#1cc88a;color:#fff;border:none;padding:9px 20px;border-radius:6px;font-size:13px;font-weight:bold;cursor:pointer;">保存</button>
            <a href="/v2.php?_r=platform/poster-presets" style="background:#fff;color:#4a5866;border:1px solid #d6dde5;padding:9px 20px;border-radius:6px;font-size:13px;text-decoration:none;">取消</a>
        </div>
    </form>
</div>
<?php else: ?>

<div style="margin-bottom:14px;">
    <a href="/v2.php?_r=platform/poster-presets&new=1"
       style="display:inline-block;background:#1cc88a;color:#fff;padding:9px 20px;border-radius:6px;text-decoration:none;font-size:13px;font-weight:bold;">新增背景</a>
</div>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
    <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">预设列表（<?= count($presets) ?>）</h2></div>
    <?php if ($presets === []): ?>
    <div style="padding:24px;color:#94a3b8;font-size:13px;">暂无预设。请点击「新增背景」，或先把默认图放到 uploads/poster_presets/ 后刷新本页自动导入。</div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:14px;padding:16px 20px;">
        <?php foreach ($presets as $row): ?>
        <?php $url = getPlatformPosterPresetUrl((string)$row['image_path']); ?>
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden">
            <div style="height:200px;background:#f1f5f9">
                <?php if ($url !== ''): ?>
                <img src="<?= e($url) ?>" alt="" style="width:100%;height:100%;object-fit:cover;display:block">
                <?php endif; ?>
            </div>
            <div style="padding:10px 12px">
                <div style="font-size:13px;font-weight:700;color:#0f172a;margin-bottom:4px"><?= e($row['title']) ?></div>
                <div style="font-size:11px;color:#94a3b8;margin-bottom:8px">
                    排序 <?= (int)$row['sort_order'] ?> · <?= (int)$row['status'] === 1 ? '显示' : '隐藏' ?>
                    <?php if (preg_match('#^https?://#i', (string)$row['image_path'])): ?>
                    · 云存储
                    <?php endif; ?>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:6px">
                    <a style="background:#fff;color:#4a5866;border:1px solid #d6dde5;padding:4px 10px;border-radius:4px;font-size:12px;text-decoration:none;"
                       href="/v2.php?_r=platform/poster-presets&id=<?= (int)$row['id'] ?>">编辑</a>
                    <form method="POST" action="/v2.php?_r=platform/poster-presets" style="display:inline">
                        <?= $csrfField ?>
                        <input type="hidden" name="form_action" value="toggle_item">
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <input type="hidden" name="status" value="<?= (int)$row['status'] === 1 ? 0 : 1 ?>">
                        <button type="submit" style="background:#fff;color:#4a5866;border:1px solid #d6dde5;padding:4px 10px;border-radius:4px;font-size:12px;cursor:pointer;">
                            <?= (int)$row['status'] === 1 ? '隐藏' : '显示' ?>
                        </button>
                    </form>
                    <form method="POST" action="/v2.php?_r=platform/poster-presets" style="display:inline" onsubmit="return confirm('确定删除该预设？')">
                        <?= $csrfField ?>
                        <input type="hidden" name="form_action" value="delete_item">
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <button type="submit" style="background:#fff;color:#b91c1c;border:1px solid #d6dde5;padding:4px 10px;border-radius:4px;font-size:12px;cursor:pointer;">删除</button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:40px;">
    <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">同步到机构</h2></div>
    <div style="padding:12px 20px 4px;color:#64748b;font-size:13px;line-height:1.6;">
        将当前「显示中」的预设写入各机构海报背景列表。勾选覆盖可更新已有同名项的图片地址（例如改成七牛 URL）。
    </div>
    <form method="POST" action="/v2.php?_r=platform/poster-presets" style="padding:8px 20px;display:flex;gap:12px;flex-wrap:wrap;align-items:center">
        <?= $csrfField ?>
        <input type="hidden" name="form_action" value="push_local_to_cloud">
        <button type="submit" <?= ($storageType === STORAGE_TYPE_LOCAL || $presets === []) ? 'disabled' : '' ?>
                style="background:#fff;color:#4a5866;border:1px solid #d6dde5;padding:9px 18px;border-radius:6px;font-size:13px;cursor:pointer;">把本地预设推到<?= e($storageLabel) ?></button>
    </form>
    <form method="POST" action="/v2.php?_r=platform/poster-presets" style="padding:8px 20px 16px;display:flex;gap:12px;flex-wrap:wrap;align-items:center">
        <?= $csrfField ?>
        <input type="hidden" name="form_action" value="seed_all">
        <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:#475569">
            <input type="checkbox" name="overwrite" value="1"> 覆盖已有同名背景的图片
        </label>
        <button type="submit" <?= $presets === [] ? 'disabled' : '' ?>
                style="background:#1cc88a;color:#fff;border:none;padding:9px 18px;border-radius:6px;font-size:13px;font-weight:bold;cursor:pointer;">同步到全部机构</button>
    </form>
</div>
<?php endif; ?>
<?php platform_layout_footer();
