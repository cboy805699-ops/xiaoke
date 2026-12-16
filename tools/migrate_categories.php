<?php
/** 学科类别一次性迁移（幂等）：建 categories 表 + users/courses 加 category_id + 预置类别。
 *  运行：php tools/migrate_categories.php [tenant_slug]，缺省 demo。生产切换前对 t9 库执行。 */
declare(strict_types=1);
foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) define($k, $v);
}
require __DIR__ . '/../src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();
use App\Core\Db;
use App\Tenant\TenantResolver;

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
$slug = $argv[1] ?? 'demo';
if (!TenantResolver::activateTenant($slug)) {
    fwrite(STDERR, "无法激活租户 {$slug}\n");
    exit(1);
}
Plugin\system\CategoryService::ensureSchema();
$n = (int)Db::scalar('SELECT COUNT(*) FROM categories WHERE tenant_id = ?', [TenantResolver::id()]);
echo "OK tenant={$slug} categories={$n}\n";
foreach (Db::select('SELECT id,name,status,sort_order FROM categories WHERE tenant_id = ? ORDER BY sort_order', [TenantResolver::id()]) as $c) {
    echo "  [{$c['id']}] {$c['name']} status={$c['status']} sort={$c['sort_order']}\n";
}
