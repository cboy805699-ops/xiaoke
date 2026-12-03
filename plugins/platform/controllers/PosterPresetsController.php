<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use Plugin\mp\MpPlugin;

/**
 * 海报背景预设管理（迁移自旧 platform/pages/admin/poster_presets.php）：
 * CRUD + 启停 + seed_all（同步到全部机构）+ push_local_to_cloud（本地预设推云）。
 * 依赖函数（ensurePlatformPosterPresetsTable / getPlatformPosterPresets / uploadFile /
 * uploadToQiniu / uploadToTencent 等）全部在旧 functions.php，经 MpPlugin::bootLegacyServices()
 * 只读引入；STORAGE_TYPE_* 与 UPLOAD_PATH 常量由旧 config.php 提供。
 * 差异：保存/删除后不再 setFlashMessage+redirect，直接渲染结果消息（新框架无旧 flash 链）。
 */
final class PosterPresetsController
{
    public function index(Request $req): never
    {
        MpPlugin::bootLegacyServices();
        $error = '';
        $success = '';
        $editId = (int)$req->query('id', 0);

        ensurePlatformPosterPresetsTable();
        bootstrapPlatformPosterPresetsFromFiles();

        $storage = getUploadSettings();
        $storageType = (string)($storage['storage_type'] ?? STORAGE_TYPE_LOCAL);
        $storageLabel = $storageType === STORAGE_TYPE_QINIU
            ? '七牛云'
            : ($storageType === STORAGE_TYPE_TENCENT ? '腾讯云 COS' : '本地磁盘');

        if ($req->isPost()) {
            $formAction = trim((string)$req->input('form_action', ''));

            if ($formAction === 'save_item') {
                $id = (int)$req->input('id', 0);
                $title = trim((string)$req->input('title', ''));
                $sortOrder = (int)$req->input('sort_order', 0);
                $status = (int)$req->input('status', 1) === 1 ? 1 : 0;
                $slotKey = trim((string)$req->input('slot_key', ''));
                $slotKey = preg_replace('/[^a-zA-Z0-9_-]/', '', $slotKey) ?: '';

                if ($title === '') {
                    $error = '请填写名称';
                } else {
                    $imagePath = '';
                    $existing = null;
                    if ($id > 0) {
                        $existing = Db::first('SELECT * FROM platform_poster_presets WHERE id = ? LIMIT 1', [$id]);
                        if (!$existing) {
                            $error = '记录不存在';
                        } else {
                            $imagePath = (string)$existing['image_path'];
                            if ($slotKey === '') {
                                $slotKey = (string)$existing['slot_key'];
                            }
                        }
                    }

                    if ($error === '' && !empty($_FILES['image']['name'])) {
                        $up = uploadFile($_FILES['image'], 'poster_presets');
                        if (empty($up['success']) || empty($up['path'])) {
                            $error = (string)($up['message'] ?? '图片上传失败');
                        } else {
                            $imagePath = (string)$up['path'];
                            if (!empty($up['cloud_failed'])) {
                                $success = (string)$up['message'];
                            }
                        }
                    }

                    if ($error === '') {
                        if ($imagePath === '') {
                            $error = '请上传海报背景图';
                        } elseif ($id <= 0 && $slotKey === '') {
                            $slotKey = 'preset_' . date('YmdHis') . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
                        }
                    }

                    if ($error === '') {
                        try {
                            if ($id > 0 && $existing) {
                                Db::execute(
                                    'UPDATE platform_poster_presets
                                     SET title = ?, image_path = ?, sort_order = ?, status = ?, slot_key = ?, updated_at = NOW()
                                     WHERE id = ?',
                                    [mb_substr($title, 0, 80), $imagePath, $sortOrder, $status, $slotKey, $id]
                                );
                                $msg = '预设已更新';
                            } else {
                                $dup = Db::first('SELECT id FROM platform_poster_presets WHERE slot_key = ? LIMIT 1', [$slotKey]);
                                if ($dup) {
                                    $slotKey .= '_' . substr(bin2hex(random_bytes(2)), 0, 4);
                                }
                                Db::insert('platform_poster_presets', [
                                    'slot_key' => $slotKey,
                                    'title' => mb_substr($title, 0, 80),
                                    'image_path' => $imagePath,
                                    'sort_order' => $sortOrder,
                                    'status' => $status,
                                ]);
                                $msg = '预设已添加';
                            }
                            if (str_starts_with($imagePath, 'http')) {
                                $msg .= '（已存七牛/云存储）';
                            } elseif ($storageType !== STORAGE_TYPE_LOCAL) {
                                $msg .= '（当前仍为本地路径，请检查云存储配置）';
                            }
                            $success = $success !== '' ? $msg . '；' . $success : $msg;
                        } catch (\Throwable $e) {
                            $error = '保存失败：' . $e->getMessage();
                        }
                    }
                }
                $editId = $id;
            }

            if ($formAction === 'delete_item') {
                $id = (int)$req->input('id', 0);
                if ($id > 0) {
                    Db::execute('DELETE FROM platform_poster_presets WHERE id = ?', [$id]);
                    $success = '已删除预设';
                }
            }

            if ($formAction === 'toggle_item') {
                $id = (int)$req->input('id', 0);
                $status = (int)$req->input('status', 0) === 1 ? 1 : 0;
                if ($id > 0) {
                    Db::execute('UPDATE platform_poster_presets SET status = ?, updated_at = NOW() WHERE id = ?', [$status, $id]);
                }
            }

            if ($formAction === 'seed_all') {
                $overwrite = $req->input('overwrite') !== null;
                try {
                    $result = seedCalligraphyPosterBackgroundsForAllTenants($overwrite);
                    $success = '已同步到机构：覆盖 ' . (int)$result['tenants'] . ' 个机构，新增 ' . (int)$result['inserted'] . ' 条'
                        . ($overwrite ? ('，更新 ' . (int)$result['updated'] . ' 条') : '') . '。';
                } catch (\Throwable $e) {
                    $error = '同步失败：' . $e->getMessage();
                }
            }

            if ($formAction === 'push_local_to_cloud') {
                if ($storageType === STORAGE_TYPE_LOCAL || $storageType === '') {
                    $error = '当前为本地存储，请先在「上传设置」配置七牛云并测试通过。';
                } else {
                    $ok = 0;
                    $fail = 0;
                    $msgs = [];
                    foreach (getPlatformPosterPresets(false) as $row) {
                        $path = trim((string)($row['image_path'] ?? ''));
                        if ($path === '' || preg_match('#^https?://#i', $path)) {
                            continue;
                        }
                        $rel = ltrim(str_replace('\\', '/', $path), '/');
                        if (!str_starts_with($rel, 'uploads/')) {
                            $fail++;
                            $msgs[] = ($row['title'] ?? '') . '：路径无效';
                            continue;
                        }
                        $abs = rtrim(UPLOAD_PATH, '/\\') . DIRECTORY_SEPARATOR
                            . str_replace('/', DIRECTORY_SEPARATOR, substr($rel, strlen('uploads/')));
                        if (!is_file($abs)) {
                            $fail++;
                            $msgs[] = ($row['title'] ?? '') . '：本地文件不存在';
                            continue;
                        }
                        $objectKey = substr($rel, strlen('uploads/'));
                        $cloudErr = '';
                        $url = null;
                        if ($storageType === STORAGE_TYPE_QINIU) {
                            $url = uploadToQiniu($abs, $objectKey, $storage, $cloudErr);
                        } elseif ($storageType === STORAGE_TYPE_TENCENT) {
                            $url = uploadToTencent($abs, $objectKey, $storage, $cloudErr);
                        }
                        if ($url) {
                            Db::execute(
                                'UPDATE platform_poster_presets SET image_path = ?, updated_at = NOW() WHERE id = ?',
                                [$url, (int)$row['id']]
                            );
                            $ok++;
                        } else {
                            $fail++;
                            $msgs[] = ($row['title'] ?? '') . '：' . ($cloudErr !== '' ? $cloudErr : '上传失败');
                        }
                    }
                    if ($ok > 0 && $fail === 0) {
                        $success = '已将 ' . $ok . ' 张本地预设推送到' . $storageLabel . '。请再点「同步到全部机构」并勾选覆盖。';
                    } elseif ($ok > 0) {
                        $success = '成功 ' . $ok . ' 张，失败 ' . $fail . ' 张。' . implode('；', array_slice($msgs, 0, 5));
                    } else {
                        $error = $fail > 0
                            ? ('推送失败：' . implode('；', array_slice($msgs, 0, 8)))
                            : '没有需要推送的本地图片（可能已全部是云地址）。';
                    }
                }
            }
        }

        $presets = getPlatformPosterPresets(false);
        $editing = null;
        if ($editId > 0) {
            foreach ($presets as $row) {
                if ((int)$row['id'] === $editId) {
                    $editing = $row;
                    break;
                }
            }
        }
        $isNew = $req->query('new') !== null
            || ($editId === 0 && $req->input('form_action') === 'save_item' && $error !== '' && (int)$req->input('id', 0) === 0);

        Response::html(view('platform::poster_presets', [
            'pageTitle' => '海报背景预设',
            'active' => 'poster-presets',
            'error' => $error,
            'success' => $success,
            'presets' => $presets,
            'editing' => $editing,
            'isNew' => $isNew,
            'showForm' => ($editing !== null || $req->query('new') !== null || ($isNew && $error !== '')),
            'storageLabel' => $storageLabel,
            'storageType' => $storageType,
            'csrfField' => Csrf::field(),
        ]));
    }
}
