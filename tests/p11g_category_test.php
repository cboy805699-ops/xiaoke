<?php
/**
 * P11g 学科类别字典回归（2026-12-16 类别一期）：CategoryService 闭环 + 老师/课程接入 + HTTP 冒烟。
 *
 * 运行（先起测试服务器 8910）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/p11g_category_test.php
 *
 * 说明：
 *   - 服务层直连 Db::boot + activateTenant('demo')（同 p11b/p11c/p11f 惯例）；
 *   - 测试数据前缀 pt_（类别/老师/课程/管理员），shutdown 统一清理，不动真实数据；
 *   - 覆盖：schema 幂等与预置、save 校验链、delete 引用保护、usageCount、租户隔离、
 *     teacherSave category_id、teachers() 筛选、课程控制器 category_id 校验、HTTP 全链路。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\system\CategoryService as C;
use Plugin\system\SystemService as S;
use function MiniT\assert_false;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\run;
use function MiniT\test;

const PT_TENANT = 1;
const BASE = 'http://127.0.0.1:8910';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) {
    fwrite(STDERR, "无法激活 demo 租户，终止\n");
    exit(1);
}

$GLOBALS['__PT_USER_IDS'] = [];
$GLOBALS['__PT_COURSE_IDS'] = [];
$GLOBALS['__PT_CATEGORY_IDS'] = [];

register_shutdown_function(function (): void {
    $uids = implode(',', array_map('intval', $GLOBALS['__PT_USER_IDS']) ?: [0]);
    $cids = implode(',', array_map('intval', $GLOBALS['__PT_COURSE_IDS']) ?: [0]);
    $cats = implode(',', array_map('intval', $GLOBALS['__PT_CATEGORY_IDS']) ?: [0]);
    Db::execute("DELETE FROM courses WHERE id IN ({$cids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    Db::execute("DELETE FROM categories WHERE id IN ({$cats})");
});

function ptTeacherRow(array $extra = []): array
{
    static $seq = 0;
    $seq++;
    $row = array_merge([
        'username'      => 'pt_cat_t' . $seq . '_' . getmypid(),
        'password'      => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
        'real_name'     => 'PT类别老师' . $seq,
        'role'          => 2,
        'status'        => 1,
        'tenant_id'     => PT_TENANT,
        'total_lessons' => 0,
        'used_lessons'  => 0,
    ], $extra);
    $id = (int)Db::insert('users', $row);
    $GLOBALS['__PT_USER_IDS'][] = $id;
    $row['id'] = $id;
    return $row;
}

function ptCourseRow(array $extra = []): array
{
    static $seq = 0;
    $seq++;
    $row = array_merge([
        'name'      => 'PT类别课' . $seq . '_' . getmypid(),
        'price'     => 10.00,
        'status'    => 1,
        'tenant_id' => PT_TENANT,
        'teacher_id' => 0,
        'course_points' => 1,
    ], $extra);
    $id = (int)Db::insert('courses', $row);
    $GLOBALS['__PT_COURSE_IDS'][] = $id;
    $row['id'] = $id;
    return $row;
}

/** http(cookie jar) helper（同 p11f） */
$cookieFile = null;
function http(string $method, string $url, array $post = [], bool $json = false): array
{
    global $cookieFile;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookieFile ?: tempnam(sys_get_temp_dir(), 'p11g'),
        CURLOPT_COOKIEJAR => $cookieFile ?: tempnam(sys_get_temp_dir(), 'p11g'), CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($post) {
        $opts[CURLOPT_POSTFIELDS] = $json ? json_encode($post, JSON_UNESCAPED_UNICODE) : http_build_query($post);
        if ($json) {
            $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json', 'X-CSRF-Token: ' . ($GLOBALS['__PT_CSRF'] ?? '')];
        }
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}

// ================= 服务层 =================

test('类别：schema 幂等 + 列就位 + 预置不重复', function (): void {
    C::ensureSchema();
    C::ensureSchema(); // 二次调用应无异常
    foreach (['categories', 'users', 'courses'] as $t) {
        $row = Db::first(
            'SELECT COUNT(*) AS n FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$t, $t === 'categories' ? 'name' : 'category_id']
        );
        assert_same(1, (int)($row['n'] ?? 0), "{$t} 关键列应存在");
    }
    $names = array_column(C::all(), 'name');
    assert_true(in_array('书法', $names, true) && in_array('美术', $names, true) && in_array('音乐', $names, true), '预置类别应存在（demo 首启已 seed）');
    // 重复触发 seed 不应产生第二条「书法」
    C::seedDefaults();
    $n = (int)Db::scalar('SELECT COUNT(*) FROM categories WHERE tenant_id = ? AND name = ?', [PT_TENANT, '书法']);
    assert_same(1, $n, '预置应幂等（同租户同类别名唯一）');
});

test('类别：save 校验链（空名/超长/重名/新增/编辑/不存在）', function (): void {
    assert_same('请填写类别名称', C::save(['name' => '  '], 0), '空名应拦截');
    assert_same('类别名称不能超过50字', C::save(['name' => str_repeat('舞', 51)], 0), '超50字应拦截');
    assert_same('', C::save(['name' => 'PT跆拳道', 'status' => 1, 'sort_order' => 90], 0), '新增应成功');
    $row = Db::first('SELECT * FROM categories WHERE name = ? AND tenant_id = ?', ['PT跆拳道', PT_TENANT]);
    assert_true($row !== null, '应落库');
    $id = (int)$row['id'];
    $GLOBALS['__PT_CATEGORY_IDS'][] = $id;
    assert_same('类别名称已存在', C::save(['name' => 'PT跆拳道'], 0), '重名新增应拦截');
    assert_same('类别名称已存在', C::save(['name' => '书法'], 0), '与预置重名应拦截');
    assert_same('', C::save(['name' => 'PT跆拳道改', 'status' => 0, 'sort_order' => 95], $id), '编辑应成功');
    $row2 = C::get($id);
    assert_same('PT跆拳道改', (string)$row2['name'], '名称应更新');
    assert_same(0, (int)$row2['status'], '停用应写入');
    assert_same(95, (int)$row2['sort_order'], '排序应写入');
    assert_same('类别不存在或无权操作', C::save(['name' => 'PT幽灵'], 999999), '编辑不存在 id 应拦截');
    // 停用类别不出现在 active()，但仍在 all()/map()
    assert_false(in_array($id, array_column(C::active(), 'id'), true), '停用类别不应在 active()');
    assert_true(isset(C::map()[$id]), '停用类别仍应在 map()（历史回显）');
});

test('类别：delete 引用保护（老师/课程）', function (): void {
    assert_same('类别不存在或无权操作', C::delete(999999), '删除不存在 id 应拦截');
    assert_same('', C::save(['name' => 'PT围棋', 'status' => 1], 0), '建测试类别应成功');
    $cat = Db::first('SELECT id FROM categories WHERE name = ? AND tenant_id = ?', ['PT围棋', PT_TENANT]);
    $cid = (int)$cat['id'];
    $GLOBALS['__PT_CATEGORY_IDS'][] = $cid;
    // 老师引用
    $t = ptTeacherRow(['category_id' => $cid]);
    $msg = C::delete($cid);
    assert_true(str_contains($msg, '1 位老师'), '老师引用应拦截：' . $msg);
    Db::update('users', ['category_id' => 0], 'id = ?', [$t['id']]);
    // 课程引用
    $co = ptCourseRow(['category_id' => $cid]);
    $msg2 = C::delete($cid);
    assert_true(str_contains($msg2, '1 门课程'), '课程引用应拦截：' . $msg2);
    Db::update('courses', ['category_id' => 0], 'id = ?', [$co['id']]);
    assert_same('', C::delete($cid), '无引用后应可删除');
    assert_same(null, C::get($cid), '删除应生效');
});

test('类别：usageCount 与租户隔离', function (): void {
    assert_same('', C::save(['name' => 'PT口才', 'status' => 1], 0), '建类别应成功');
    $cat = Db::first('SELECT id FROM categories WHERE name = ? AND tenant_id = ?', ['PT口才', PT_TENANT]);
    $cid = (int)$cat['id'];
    $GLOBALS['__PT_CATEGORY_IDS'][] = $cid;
    $t = ptTeacherRow(['category_id' => $cid]);
    $co = ptCourseRow(['category_id' => $cid]);
    $usage = C::usageCount();
    assert_same(1, (int)($usage[$cid]['teachers'] ?? 0), 'usageCount 应计老师');
    assert_same(1, (int)($usage[$cid]['courses'] ?? 0), 'usageCount 应计课程');
    // 租户隔离：其他租户的类别不可见、不可取、不可删、不可改名
    $foreign = (int)Db::insert('categories', ['tenant_id' => 999, 'name' => 'PT他租类别', 'status' => 1]);
    try {
        assert_false(in_array('PT他租类别', array_column(C::all(), 'name'), true), 'all() 不应含他租类别');
        assert_same(null, C::get($foreign), 'get() 不应取到他租类别');
        assert_same('类别不存在或无权操作', C::delete($foreign), 'delete() 不应删他租类别');
        assert_same('类别不存在或无权操作', C::save(['name' => 'PT改名'], $foreign), 'save() 不应改他租类别');
        assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM categories WHERE tenant_id = ? AND name = ?', [PT_TENANT, 'PT改名']), '他租类别不应被改动');
    } finally {
        Db::execute('DELETE FROM categories WHERE id = ?', [$foreign]);
    }
    Db::update('users', ['category_id' => 0], 'id = ?', [$t['id']]);
    Db::update('courses', ['category_id' => 0], 'id = ?', [$co['id']]);
});

test('老师：teacherSave 类别校验与落库', function (): void {
    assert_same('', C::save(['name' => 'PT编程', 'status' => 1], 0), '建类别应成功');
    $cat = Db::first('SELECT id FROM categories WHERE name = ? AND tenant_id = ?', ['PT编程', PT_TENANT]);
    $cid = (int)$cat['id'];
    $GLOBALS['__PT_CATEGORY_IDS'][] = $cid;
    // 非法类别
    assert_same('所选类别不存在', S::teacherSave([
        'username' => 'pt_cat_x', 'real_name' => 'PT类别老师X', 'password' => \MiniT\test_pass('pt', 'pt_pass123'),
        'password_confirm' => \MiniT\test_pass('pt', 'pt_pass123'), 'status' => 0, 'category_id' => 999999,
    ], 0, null), '不存在类别应拦截');
    // 合法：新增带类别
    assert_same('', S::teacherSave([
        'username' => 'pt_cat_new_' . getmypid(), 'real_name' => 'PT类别老师New',
        'password' => \MiniT\test_pass('pt', 'pt_pass123'), 'password_confirm' => \MiniT\test_pass('pt', 'pt_pass123'),
        'status' => 0, 'category_id' => $cid,
    ], 0, null), '带类别新增应成功');
    $row = Db::first('SELECT id, category_id FROM users WHERE real_name = ?' . S::tenantAnd(), ['PT类别老师New']);
    assert_true($row !== null, '老师应落库');
    $GLOBALS['__PT_USER_IDS'][] = (int)$row['id'];
    assert_same($cid, (int)$row['category_id'], 'category_id 应写入');
    // 编辑改回未分类（0）
    assert_same('', S::teacherSave(['real_name' => 'PT类别老师New', 'status' => 0, 'category_id' => 0], (int)$row['id'], null), '编辑应成功');
    assert_same(0, (int)Db::scalar('SELECT category_id FROM users WHERE id = ?', [$row['id']]), '改回未分类应生效');
    // 负数兜底归 0
    assert_same('', S::teacherSave(['real_name' => 'PT类别老师New', 'status' => 0, 'category_id' => -5], (int)$row['id'], null), '负数应兜底');
    assert_same(0, (int)Db::scalar('SELECT category_id FROM users WHERE id = ?', [$row['id']]), '负数应归 0');
});

test('老师：teachers() 类别筛选（全部/未分类/指定）', function (): void {
    assert_same('', C::save(['name' => 'PT舞', 'status' => 1], 0), '建类别应成功');
    $cat = Db::first('SELECT id FROM categories WHERE name = ? AND tenant_id = ?', ['PT舞', PT_TENANT]);
    $cid = (int)$cat['id'];
    $GLOBALS['__PT_CATEGORY_IDS'][] = $cid;
    $t1 = ptTeacherRow(['category_id' => $cid, 'real_name' => 'PT筛老师甲']);
    $t2 = ptTeacherRow(['category_id' => 0, 'real_name' => 'PT筛老师乙']);
    $hit = S::teachers('PT筛老师甲', 1, $cid);
    assert_same(1, $hit['total'], '指定类别应只命中甲');
    assert_true(in_array($t1['id'], array_column($hit['rows'], 'id'), true), '命中应含甲');
    $hit0 = S::teachers('PT筛老师乙', 1, 0);
    assert_same(1, $hit0['total'], '未分类筛选应命中乙');
    $hitAll = S::teachers('PT筛老师', 1, -1);
    assert_same(2, $hitAll['total'], '全部（-1）应命中两名');
    // 停用类别仍可筛选（历史归属）
    Db::update('categories', ['status' => 0], 'id = ?', [$cid]);
    assert_same(1, S::teachers('PT筛老师甲', 1, $cid)['total'], '停用类别的历史归属仍应可筛');
});

test('课程：save 类别校验（控制器逻辑经 values/category_id）', function (): void {
    assert_same('', C::save(['name' => 'PT素描', 'status' => 1], 0), '建类别应成功');
    $cat = Db::first('SELECT id FROM categories WHERE name = ? AND tenant_id = ?', ['PT素描', PT_TENANT]);
    $cid = (int)$cat['id'];
    $GLOBALS['__PT_CATEGORY_IDS'][] = $cid;
    // 直接落库 + 控制器同口径校验（Save 中 get() null → errors[]）
    $co = ptCourseRow(['category_id' => $cid]);
    assert_same($cid, (int)Db::scalar('SELECT category_id FROM courses WHERE id = ?', [$co['id']]), '课程 category_id 应写入');
    assert_same(null, C::get(999999), '不存在类别 get 应 null（控制器据此报错）');
    $hit = Db::select('SELECT id FROM courses WHERE category_id = ? AND tenant_id = ?', [$cid, PT_TENANT]);
    assert_true(in_array((int)$co['id'], array_map('intval', array_column($hit, 'id')), true), '课程类别筛选 SQL 口径应命中');
});

// ================= HTTP 段（服务器未启动自动跳过） =================

$alive = \MiniT\http_ready(BASE . '/v2.php?_r=system/categories&tenant=demo');

if ($alive) {
    test('HTTP：建 pt 管理员并登录', function (): void {
        global $cookieFile;
        $username = 'pt_cat_admin_' . bin2hex(random_bytes(4));
        $id = Db::insert('users', [
            'username' => $username, 'password' => password_hash(\MiniT\test_pass('pt', 'pt_pass123'), PASSWORD_DEFAULT),
            'real_name' => 'PT类别管理员', 'role' => 3, 'status' => 1, 'tenant_id' => PT_TENANT,
            'total_lessons' => 0, 'used_lessons' => 0,
        ]);
        $GLOBALS['__PT_USER_IDS'][] = (int)$id;
        $GLOBALS['__PT_HTTP_ADMIN'] = ['id' => (int)$id, 'username' => $username];
        $cookieFile = tempnam(sys_get_temp_dir(), 'p11g');
        [$code, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
        assert_same(200, $code, '登录页应 200');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
        assert_true(isset($m[1]), '登录页应有 CSRF');
        http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
            '_csrf' => $m[1], 'username' => $username, 'password' => \MiniT\test_pass('pt', 'pt_pass123'),
        ]);
        [$code, $html] = http('GET', BASE . '/v2.php?_r=system/categories&tenant=demo');
        assert_same(200, $code, '登录后类别管理应 200');
        preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m2);
        assert_true(isset($m2[1]), '类别页应有 CSRF');
        $GLOBALS['__PT_CSRF'] = $m2[1];
    });

    test('HTTP：类别新增 POST 闭环 + 列表回显', function (): void {
        [, $html] = http('GET', BASE . '/v2.php?_r=system/categories&tenant=demo');
        assert_true(str_contains($html, '书法') && str_contains($html, '美术') && str_contains($html, '音乐'), '预置类别应回显');
        assert_true(str_contains($html, 'fa-tags') || str_contains($html, '类别'), '页面应含类别管理标识');
        [, $resp] = http('POST', BASE . '/v2.php?_r=system/categories/edit&tenant=demo', [
            '_csrf' => $GLOBALS['__PT_CSRF'], 'name' => 'PT_HTTP类别', 'status' => 1, 'sort_order' => 80,
        ]);
        $row = Db::first('SELECT id FROM categories WHERE name = ? AND tenant_id = ?', ['PT_HTTP类别', PT_TENANT]);
        assert_true($row !== null, 'HTTP 新增类别应落库');
        $GLOBALS['__PT_CATEGORY_IDS'][] = (int)$row['id'];
        [, $html2] = http('GET', BASE . '/v2.php?_r=system/categories&tenant=demo');
        assert_true(str_contains($html2, 'PT_HTTP类别'), '列表应回显新类别');
    });

    test('HTTP：老师表单含任教类别下拉 + POST 落库', function (): void {
        [$code, $html] = http('GET', BASE . '/v2.php?_r=system/teachers/edit&tenant=demo');
        assert_same(200, $code, '教师表单应 200');
        assert_true(str_contains($html, 'category_id'), '教师表单应含 category_id 下拉');
        [, $resp2] = http('POST', BASE . '/v2.php?_r=system/teachers/edit&tenant=demo', [
            '_csrf' => $GLOBALS['__PT_CSRF'], 'username' => 'pt_cat_http_' . bin2hex(random_bytes(3)),
            'real_name' => 'PT_HTTP类别老师', 'password' => \MiniT\test_pass('pt', 'pt_pass123'), 'password_confirm' => \MiniT\test_pass('pt', 'pt_pass123'),
            'status' => 0,
            'category_id' => (int)Db::scalar('SELECT id FROM categories WHERE name = ? AND tenant_id = ?', ['PT_HTTP类别', PT_TENANT]),
        ]);
        $row = Db::first("SELECT id, category_id FROM users WHERE real_name = 'PT_HTTP类别老师'" . S::tenantAnd());
        assert_true($row !== null, 'HTTP 新增老师应落库');
        $GLOBALS['__PT_USER_IDS'][] = (int)$row['id'];
        assert_true((int)$row['category_id'] > 0, 'HTTP 新增老师应带类别');
    });

    test('HTTP：老师列表类别筛选 + 课程列表筛选 200', function (): void {
        $cid = (int)Db::scalar('SELECT id FROM categories WHERE name = ? AND tenant_id = ?', ['PT_HTTP类别', PT_TENANT]);
        [$code, $html] = http('GET', BASE . '/v2.php?_r=system/teachers&category_id=' . $cid . '&tenant=demo');
        assert_same(200, $code, '老师列表按类别筛应 200');
        assert_true(str_contains($html, 'PT_HTTP类别老师'), '筛选结果应含带类别老师');
        [$code2, ] = http('GET', BASE . '/v2.php?_r=system/teachers&category_id=0&tenant=demo');
        assert_same(200, $code2, '老师列表未分类筛应 200');
        [$code3, $html3] = http('GET', BASE . '/v2.php?_r=course&category_id=' . $cid . '&tenant=demo');
        assert_same(200, $code3, '课程列表按类别筛应 200');
        [$code4, $html4] = http('GET', BASE . '/v2.php?_r=course&tenant=demo');
        assert_same(200, $code4, '课程列表应 200');
        assert_true(str_contains($html4, 'category_id') || str_contains($html4, '类别'), '课程列表应含类别筛选区');
    });

    test('HTTP：课程表单含归属类别下拉 + 提示', function (): void {
        [$code, $html] = http('GET', BASE . '/v2.php?_r=course/create&tenant=demo');
        assert_same(200, $code, '课程创建页应 200');
        assert_true(str_contains($html, 'name="category_id"'), '课程表单应含归属类别下拉');
        assert_true(str_contains($html, '类别在老师管理') || str_contains($html, '类别管理'), '应含类别维护入口提示');
    });
}

exit(run());
