<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Platform\PlatformSettings;
use App\Support\DatabaseBackup;
use Plugin\mp\MpPlugin;

/**
 * 平台设置（迁移自旧 platform/pages/admin/settings.php + upload_settings.php）：
 *   settings        数据库备份/下载 + 微信支付/支付宝/短信/小程序配置 16 key 保存；
 *   uploadSettings  平台统一上传存储（本地/七牛/腾讯 COS）+ 云上传连通性测试。
 * 云上传与加密函数（uploadToQiniu/uploadToTencent/encryptString）经 MpPlugin::bootLegacyServices()
 * 只读引入（沿用 P7b/P10 惯例）。
 */
final class SettingsController
{
    public function settings(Request $req): never
    {
        $error = '';
        $success = '';

        // 下载已有备份（GET，_csrf 校验）
        if (($req->query('download') ?? '') !== '') {
            if (!Csrf::verify((string)$req->query('_csrf', ''))) {
                Response::html('安全校验失败', 403);
            }
            $path = DatabaseBackup::resolveBackupPath((string)$req->query('download'));
            if (!$path) {
                Response::html('备份文件不存在', 404);
            }
            $filename = basename($path);
            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . (string)filesize($path));
            header('Cache-Control: no-store');
            readfile($path);
            exit;
        }

        if ($req->isPost()) {
            $formAction = trim((string)$req->input('form_action', 'save_settings'));

            if ($formAction === 'db_backup') {
                @set_time_limit(300);
                @ini_set('memory_limit', '512M');
                $result = DatabaseBackup::createFullBackup();
                if (!empty($result['success'])) {
                    $success = (string)($result['message'] ?? '备份成功');
                    // 直接触发浏览器下载
                    $path = (string)($result['path'] ?? '');
                    if ($path !== '' && is_file($path)) {
                        $filename = (string)($result['filename'] ?? basename($path));
                        header('Content-Type: application/sql; charset=utf-8');
                        header('Content-Disposition: attachment; filename="' . $filename . '"');
                        header('Content-Length: ' . (string)filesize($path));
                        header('Cache-Control: no-store');
                        readfile($path);
                        exit;
                    }
                } else {
                    $error = (string)($result['message'] ?? '备份失败');
                }
            } else {
                $keys = [
                    'wechat_pay_appid', 'wechat_pay_mchid', 'wechat_pay_key', 'wechat_pay_notify_url',
                    'alipay_app_id', 'alipay_private_key', 'alipay_public_key', 'alipay_notify_url',
                    'sms_provider', 'sms_access_key', 'sms_access_secret', 'sms_sign_name', 'sms_template_code',
                    'mp_appid', 'mp_secret', 'mp_env_version',
                ];
                try {
                    foreach ($keys as $key) {
                        $v = $req->input($key);
                        if ($v !== null) {
                            PlatformSettings::set($key, trim((string)$v));
                        }
                    }
                    $success = '配置已保存';
                } catch (\Throwable $e) {
                    $error = '保存失败：' . $e->getMessage();
                }
            }
        }

        $cfg = [];
        foreach ([
            'wechat_pay_appid' => '', 'wechat_pay_mchid' => '', 'wechat_pay_key' => '', 'wechat_pay_notify_url' => '',
            'alipay_app_id' => '', 'alipay_private_key' => '', 'alipay_public_key' => '', 'alipay_notify_url' => '',
            'sms_provider' => 'dev', 'sms_access_key' => '', 'sms_access_secret' => '', 'sms_sign_name' => '', 'sms_template_code' => '',
            'mp_appid' => '', 'mp_secret' => '', 'mp_env_version' => 'release',
        ] as $key => $def) {
            $cfg[$key] = (string)PlatformSettings::get($key, $def);
        }

        Response::html(view('platform::settings', [
            'pageTitle' => '支付短信与备份',
            'active' => 'settings',
            'error' => $error,
            'success' => $success,
            'cfg' => $cfg,
            'backups' => DatabaseBackup::listBackups(15),
            'dbName' => defined('DB_NAME') ? (string)DB_NAME : '',
            'csrfField' => Csrf::field(),
            'csrfToken' => Csrf::token(),
        ]));
    }

    public function uploadSettings(Request $req): never
    {
        MpPlugin::bootLegacyServices(); // encryptString / uploadToQiniu / uploadToTencent
        $error = '';
        $success = '';
        $settings = PlatformSettings::getUploadConfig();

        if ($req->isPost()) {
            $postAction = trim((string)$req->input('form_action', 'save'));

            if ($postAction === 'test_upload') {
                $cfg = PlatformSettings::getUploadConfig();
                $type = (string)($cfg['storage_type'] ?? STORAGE_TYPE_LOCAL);
                if ($type === STORAGE_TYPE_LOCAL || $type === '') {
                    $error = '当前为本地存储，无需测试云上传。请先选择七牛云或腾讯云并保存。';
                } else {
                    $tmp = tempnam(sys_get_temp_dir(), 'xkcloud');
                    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
                    if ($tmp === false || $png === false || @file_put_contents($tmp, $png) === false) {
                        $error = '无法创建测试文件';
                    } else {
                        $prefixes = ['logo', 'checkin', 'homework', 'banners', 'mp_avatar', 'editor'];
                        $okList = [];
                        $failList = [];
                        foreach ($prefixes as $prefix) {
                            $key = $prefix . '/platform_test_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.png';
                            $cloudErr = '';
                            $url = null;
                            if ($type === STORAGE_TYPE_QINIU) {
                                $url = uploadToQiniu($tmp, $key, $cfg, $cloudErr);
                            } elseif ($type === STORAGE_TYPE_TENCENT) {
                                $url = uploadToTencent($tmp, $key, $cfg, $cloudErr);
                            }
                            if ($url && preg_match('#^https?://#i', (string)$url)) {
                                $okList[] = $prefix . ' → ' . $url;
                            } else {
                                $failList[] = $prefix . '：' . ($cloudErr !== '' ? $cloudErr : '无返回地址');
                            }
                        }
                        @unlink($tmp);
                        if ($failList === []) {
                            $success = '云存储连通成功（共 ' . count($okList) . ' 类业务路径）：' . "\n" . implode("\n", $okList);
                        } elseif ($okList === []) {
                            $error = '云存储测试全部失败：' . implode('；', $failList);
                        } else {
                            $error = '部分失败。成功：' . implode('；', $okList) . '。失败：' . implode('；', $failList);
                        }
                    }
                }
                $settings = PlatformSettings::getUploadConfig();
            } else {
                $storageType = (string)$req->input('storage_type', STORAGE_TYPE_LOCAL);
                $data = ['storage_type' => $storageType];

                if ($storageType === STORAGE_TYPE_QINIU) {
                    $data['qiniu_access_key'] = trim((string)$req->input('qiniu_access_key', ''));
                    $secretIn = trim((string)$req->input('qiniu_secret_key', ''));
                    $data['qiniu_secret_key'] = $secretIn !== ''
                        ? encryptString($secretIn)
                        : (string)($settings['qiniu_secret_key'] ?? '');
                    $data['qiniu_bucket'] = trim((string)$req->input('qiniu_bucket', ''));
                    $data['qiniu_domain'] = trim((string)$req->input('qiniu_domain', ''));
                    $region = trim((string)$req->input('qiniu_region', 'z0'));
                    $allowedRegions = ['z0', 'cn-east-2', 'z1', 'z2', 'na0', 'as0'];
                    $data['qiniu_region'] = in_array($region, $allowedRegions, true) ? $region : 'z0';
                    if ($data['qiniu_access_key'] === '' || $data['qiniu_secret_key'] === '' || $data['qiniu_bucket'] === '') {
                        $error = '请填写完整的七牛云配置';
                    } elseif ($data['qiniu_domain'] === '') {
                        $error = '请填写七牛访问域名（含 https://）';
                    }
                } elseif ($storageType === STORAGE_TYPE_TENCENT) {
                    $data['tencent_secret_id'] = trim((string)$req->input('tencent_secret_id', ''));
                    $secretIn = trim((string)$req->input('tencent_secret_key', ''));
                    $data['tencent_secret_key'] = $secretIn !== ''
                        ? encryptString($secretIn)
                        : (string)($settings['tencent_secret_key'] ?? '');
                    $data['tencent_bucket'] = trim((string)$req->input('tencent_bucket', ''));
                    $data['tencent_region'] = trim((string)$req->input('tencent_region', ''));
                    $data['tencent_domain'] = trim((string)$req->input('tencent_domain', ''));
                    if ($data['tencent_secret_id'] === '' || $data['tencent_secret_key'] === '' || $data['tencent_bucket'] === '') {
                        $error = '请填写完整的腾讯云配置';
                    } elseif ($data['tencent_region'] === '') {
                        $error = '请填写腾讯云所在地（Region，如 ap-guangzhou）';
                    }
                } else {
                    $data['storage_type'] = STORAGE_TYPE_LOCAL;
                }

                if ($error === '') {
                    try {
                        PlatformSettings::setUploadConfig($data);
                        $settings = PlatformSettings::getUploadConfig();
                        $savedRegion = (string)($settings['qiniu_region'] ?? '');
                        $savedType = (string)($settings['storage_type'] ?? '');
                        if ($storageType === STORAGE_TYPE_QINIU && $savedRegion !== ($data['qiniu_region'] ?? '')) {
                            $error = '保存后区域未写入成功（期望 ' . ($data['qiniu_region'] ?? '')
                                . '，实际 ' . ($savedRegion !== '' ? $savedRegion : '空') . '）';
                        } else {
                            $success = '上传设置已保存（全平台生效）'
                                . ($savedType === STORAGE_TYPE_QINIU ? ('，当前区域：' . $savedRegion) : '');
                        }
                    } catch (\Throwable $e) {
                        $error = '保存失败：' . $e->getMessage();
                    }
                }
            }
        }

        Response::html(view('platform::upload_settings', [
            'pageTitle' => '上传设置',
            'active' => 'settings',
            'error' => $error,
            'success' => $success,
            'settings' => $settings,
            'csrfField' => Csrf::field(),
        ]));
    }
}
