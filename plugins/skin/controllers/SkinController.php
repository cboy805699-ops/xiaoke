<?php
declare(strict_types=1);

namespace Plugin\skin\controllers;

use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseRecordService;
use Plugin\skin\Skins;
use Plugin\student\StudentHourService;

/** 皮肤切换页 / 保存（ADMIN_ONLY，Csrf 由路由中间件执行） */
final class SkinController
{
    private function url(string $path): string
    {
        return TenantResolver::url('skin/' . $path);
    }

    private function view(string $name, array $__vars = []): never
    {
        extract($__vars, EXTR_SKIP);
        require __DIR__ . '/../views/' . $name . '.php';
        exit;
    }

    public function manage(Request $req): never
    {
        $this->view('manage', [
            'skins' => Skins::all(),
            'current' => Skins::currentKey(),
            'flash' => StudentHourService::flashGet(),
        ]);
    }

    public function save(Request $req): never
    {
        $key = trim((string)$req->input('skin', ''));
        if (!in_array($key, Skins::keys(), true)) {
            // 白名单外一律回退 default（不落库非法值）
            CourseRecordService::setSetting(Skins::SETTING_KEY, 'default');
            StudentHourService::flashSet('error', '未知皮肤，已回退默认');
        } else {
            CourseRecordService::setSetting(Skins::SETTING_KEY, $key);
            StudentHourService::flashSet('success', '界面皮肤已切换为「' . Skins::label($key) . '」');
        }
        Response::redirect($this->url('manage'));
    }
}
