<?php
/**
 * QA 独立探针：R3-4c 打卡（checkin）域页级 CSS 还原批。
 * 前缀 ui_（自建自清，不动其他探针前缀）。
 * 覆盖：任务列表/任务表单/任务详情/学生打卡记录/记录列表/点评表单 +
 *       学员端 mine/task-student（复核）——逐页 200 + 新 CSS 已挂载（<link>）+
 *       结构锚点（page-title-box / ctl-* / cta-* / ctd-* / record-card / xk-page-head）+
 *       底栏 5 项 + 无旧站 action 链接（index.php?action=）。
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/qa_r34c_probe.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;

const BASE = 'http://127.0.0.1:8910';
const TENANT_ID = 1;
const PASS = 'ui_r34c_pass';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) { fwrite(STDERR, "无法激活 demo 租户\n"); exit(1); }

$pass = 0; $fail = 0;
function ok(bool $c, string $msg, int &$pass, int &$fail): void { if ($c) { $pass++; echo "PASS  $msg\n"; } else { $fail++; echo "FAIL  $msg\n"; } }

function http(string $method, string $url, array $post = [], ?string &$jar = null): array {
    $jar = $jar ?: tempnam(sys_get_temp_dir(), 'ui_r34c');
    $ch = curl_init($url);
    $opts = [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEFILE=>$jar,
             CURLOPT_COOKIEJAR=>$jar, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CUSTOMREQUEST=>$method];
    if ($post) { $opts[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $body];
}
function login(string $user, ?string &$jar, string $tenant = 'demo'): void {
    [, $html] = http('GET', BASE.'/v2.php?_r=auth/login&tenant='.$tenant, [], $jar);
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    http('POST', BASE.'/v2.php?_r=auth/login&tenant='.$tenant, ['_csrf'=>$m[1]??'', 'username'=>$user, 'password'=>PASS], $jar);
}

// ---------- ui_ 自建数据（shutdown 自清） ----------
$suffix = bin2hex(random_bytes(3));
$GLOBALS['__UI_R34C_USER_IDS'] = [];
$GLOBALS['__UI_R34C_TASK_IDS'] = [];
$GLOBALS['__UI_R34C_RECORD_IDS'] = [];
function uiUser(int $role, string $name): array {
    $username = 'ui_r34c_' . bin2hex(random_bytes(5));
    $id = (int)Db::insert('users', ['username'=>$username,'password'=>password_hash(PASS,PASSWORD_DEFAULT),'real_name'=>$name,'role'=>$role,'status'=>1,'tenant_id'=>TENANT_ID]);
    $GLOBALS['__UI_R34C_USER_IDS'][] = $id;
    return ['id'=>$id,'username'=>$username,'real_name'=>$name];
}
register_shutdown_function(function (): void {
    $rids = implode(',', $GLOBALS['__UI_R34C_RECORD_IDS'] ?: [0]);
    $tids = implode(',', $GLOBALS['__UI_R34C_TASK_IDS'] ?: [0]);
    $uids = implode(',', $GLOBALS['__UI_R34C_USER_IDS'] ?: [0]);
    if ($rids !== '0') { Db::execute("DELETE FROM checkin_records WHERE id IN ({$rids})"); }
    if ($tids !== '0') { Db::execute("DELETE FROM checkin_tasks WHERE id IN ({$tids})"); }
    if ($uids !== '0') { Db::execute("DELETE FROM users WHERE id IN ({$uids})"); }
    echo "cleanup done（ui_r34c_ 自建数据已清）\n";
});

try {
    $admin = uiUser(3, 'UI R34C 管理员');
    $stu = uiUser(1, 'UI R34C 学员');
    $today = date('Y-m-d');
    $taskId = (int)Db::insert('checkin_tasks', [
        'title'=>'ui_r34c_打卡任务', 'description'=>'探针', 'days'=>7,
        'start_date'=>$today, 'end_date'=>date('Y-m-d', strtotime('+2 days')),
        'creator_id'=>0, 'status'=>1, 'tenant_id'=>TENANT_ID, 'campus_id'=>0,
        'participant_students'=>json_encode([(int)$stu['id']]), 'rest_dates'=>'[]', 'allow_makeup'=>1,
    ]);
    $GLOBALS['__UI_R34C_TASK_IDS'][] = $taskId;
    $recordId = (int)Db::insert('checkin_records', [
        'task_id'=>$taskId, 'student_id'=>(int)$stu['id'], 'checkin_date'=>$today,
        'content'=>'ui_r34c_内容', 'image_path'=>'/ui/a.jpg', 'is_makeup'=>0,
        'rating'=>0, 'score'=>0, 'tenant_id'=>TENANT_ID, 'campus_id'=>0,
    ]);
    $GLOBALS['__UI_R34C_RECORD_IDS'][] = $recordId;

    $jarA = null; $jarS = null;
    login($admin['username'], $jarA);
    login($stu['username'], $jarS);

    // [路由, 登录身份, [CSS 标记], [结构锚点]]
    $cases = [
        ['checkin', 'admin',
            ['css/pages/checkin_task_list.css'],
            ['page-title-box', 'ctl-card', 'ctl-switch', '允许学员补卡', 'ctl-btn is-primary']],
        ['checkin/create', 'admin',
            ['css/pages/checkin_task_add.css'],
            ['page-title-box', 'cta-card', 'cta-btn-save', 'cta-letter-index', 'rest_calendar']],
        ['checkin/detail/' . $taskId, 'admin',
            ['css/pages/checkin_task_detail.css'],
            ['page-title-box', 'ctd-card', 'ctd-list', 'ctd-meta', '学生打卡统计']],
        ['checkin/student-records/' . $stu['id'] . '&task_id=' . $taskId, 'admin',
            ['css/pages/checkin_student_records.css'],
            ['page-title-box', 'record-card', 'student-info-card', 'comment-form', '打卡记录']],
        ['checkin/records/' . $taskId, 'admin',
            [],
            ['xk-page-head', 'xk-card', 'xk-table', '点评']],
        ['checkin/review/' . $recordId, 'admin',
            [],
            ['xk-page-head', 'xk-card', '保存点评', 'name="rating"', 'name="score"']],
        ['checkin/mine', 'student',
            ['checkin_task_student.css'],
            ['打卡任务', 'student-header']],
        ['checkin/task-student', 'student',
            [],
            ['xk-page-head', '我的打卡任务', 'student-header']],
    ];

    echo "== R3-4c 打卡域 8 页：200 + CSS + 结构锚点 + 无旧站链接 ==\n";
    foreach ($cases as [$r, $who, $cssNeedles, $anchors]) {
        $jar = $who === 'admin' ? $jarA : $jarS;
        [$code, $html] = http('GET', BASE.'/v2.php?_r='.str_replace('/', '%2F', $r).'&tenant=demo', [], $jar);
        ok($code === 200, "GET {$r}（{$who}）→ 200（实际 {$code}）", $pass, $fail);
        foreach ($cssNeedles as $n) {
            ok(str_contains($html, $n), "{$r} 新 CSS 已挂载「{$n}」", $pass, $fail);
        }
        foreach ($anchors as $a) {
            ok(str_contains($html, $a), "{$r} 结构锚点「{$a}」", $pass, $fail);
        }
        ok(substr_count($html, 'class="xk-footer-item') === 5, "{$r} 底栏恰好 5 项", $pass, $fail);
        ok(!str_contains($html, 'index.php?action='), "{$r} 无旧站 action 链接", $pass, $fail);
    }
} finally {
    echo "----\nPASS={$pass} FAIL={$fail}\n";
}
exit($fail === 0 ? 0 : 1);
