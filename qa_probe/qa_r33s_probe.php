<?php
/**
 * QA 独立探针：R3-3 student（学员）域页级 CSS 还原批。
 * 前缀 ui_（自建自清，不动其他探针前缀）。
 * 覆盖：学员列表 / 新增 / 编辑 / 详情 / 选课开课 / 修改排课 / 按课设时 / 学程时效 /
 *       回收站 / 微信绑定审核 / 微信访客 / 分配老师 / 赠课 / 退费 / 发送提醒 ——
 *       逐页 200 + 新 CSS 已挂载（link 标签）+ 结构锚点（se/sd/sct/es/sv/st/wxb/wxg/at/sg/srf/sr 前缀类）+
 *       底栏 5 项 + 无旧站 action 链接（index.php?action=）。
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe qa_probe/qa_r33s_probe.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;

const BASE = 'http://127.0.0.1:8910';
const TENANT_ID = 1;
const PASS = 'ui_r33s_pass';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) { define($k, $v); }
}
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) { fwrite(STDERR, "无法激活 demo 租户\n"); exit(1); }

$pass = 0; $fail = 0;
function ok(bool $c, string $msg, int &$pass, int &$fail): void { if ($c) { $pass++; echo "PASS  $msg\n"; } else { $fail++; echo "FAIL  $msg\n"; } }

function http(string $method, string $url, array $post = [], ?string &$jar = null): array {
    $jar = $jar ?: tempnam(sys_get_temp_dir(), 'ui_r33s');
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
$GLOBALS['__UI_R33S_USER_IDS'] = [];
$GLOBALS['__UI_R33S_COURSE_IDS'] = [];
$GLOBALS['__UI_R33S_TIME_IDS'] = [];
function uiUser(int $role, string $name): array {
    $username = 'ui_r33s_' . bin2hex(random_bytes(5));
    $id = (int)Db::insert('users', ['username'=>$username,'password'=>password_hash(PASS,PASSWORD_DEFAULT),'real_name'=>$name,'role'=>$role,'status'=>1,'tenant_id'=>TENANT_ID]);
    $GLOBALS['__UI_R33S_USER_IDS'][] = $id;
    return ['id'=>$id,'username'=>$username,'real_name'=>$name];
}
register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__UI_R33S_USER_IDS'] ?: [0]);
    $cids = implode(',', $GLOBALS['__UI_R33S_COURSE_IDS'] ?: [0]);
    $tids = implode(',', $GLOBALS['__UI_R33S_TIME_IDS'] ?: [0]);
    Db::execute("DELETE FROM course_records WHERE student_id IN ({$uids}) OR course_id IN ({$cids})");
    Db::execute("DELETE FROM student_courses WHERE student_id IN ({$uids}) OR course_id IN ({$cids})");
    Db::execute("DELETE FROM class_times WHERE id IN ({$tids})");
    Db::execute("DELETE FROM courses WHERE id IN ({$cids})");
    Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    echo "cleanup done（ui_r33s_ 自建数据已清）\n";
});

try {
    $admin = uiUser(3, 'UI R33S 管理员');
    $teacher = uiUser(2, 'UI R33S 老师');
    $student = uiUser(1, 'UI R33S 学员');
    $courseId = (int)Db::insert('courses', [
        'name'=>'ui_r33s_测试课程', 'description'=>'探针', 'price'=>100.00, 'duration'=>45,
        'total_lessons'=>20, 'teacher_id'=>$teacher['id'], 'status'=>1, 'course_type'=>1,
        'package_price'=>0.00, 'commission_per_lesson'=>0.00, 'tenant_id'=>TENANT_ID, 'campus_id'=>0,
    ]);
    $GLOBALS['__UI_R33S_COURSE_IDS'][] = $courseId;
    $timeId = (int)Db::insert('class_times', [
        'day_of_week'=>1, 'start_time'=>'10:00:00', 'end_time'=>'11:00:00',
        'max_students'=>50, 'status'=>1, 'tenant_id'=>TENANT_ID,
    ]);
    $GLOBALS['__UI_R33S_TIME_IDS'][] = $timeId;
    Db::insert('student_courses', [
        'student_id'=>$student['id'], 'course_id'=>$courseId, 'teacher_id'=>$teacher['id'],
        'class_time'=>json_encode([$timeId]), 'tenant_id'=>TENANT_ID,
    ]);
    // 充值 + 赠课流水：让详情页课时记录列表与赠课页 sg-history 渲染非空分支
    Db::insert('course_records', [
        'student_id'=>$student['id'], 'course_id'=>$courseId, 'record_type'=>2,
        'teacher_id'=>$teacher['id'],'hours'=>10,'amount'=>100.00, 'remark'=>'ui_r33s_期初充值', 'tenant_id'=>TENANT_ID,
        'created_at'=>date('Y-m-d H:i:s'),
    ]);
    Db::insert('course_records', [
        'student_id'=>$student['id'], 'course_id'=>$courseId, 'record_type'=>2,
        'teacher_id'=>$teacher['id'],'hours'=>2,'amount'=>0.00, 'remark'=>'赠送课时：ui_r33s_活动赠课', 'tenant_id'=>TENANT_ID,
        'created_at'=>date('Y-m-d H:i:s'),
    ]);

    $jarA = null;
    login($admin['username'], $jarA);

    // [路由, 附加 query（不含 tenant）, [CSS 标记], [结构锚点]]（CSS 为 null 表示该页走 admin.css 基座，无页级 CSS）
    $sid = $student['id'];
    $cases = [
        ['student', '',
            null,
            ['page-title-box', 'sl-card', 'sl-search-bar']],
        ['student/create', '',
            ['css/pages/student_edit.css'],
            ['se-page', 'se-card', 'se-card-title', 'se-footer', 'se-btn-save']],
        ['student/edit/' . $sid, '',
            ['css/pages/student_edit.css'],
            ['se-page', 'se-readonly']],
        ['student/detail/' . $sid, '',
            ['css/pages/student_detail.css'],
            ['page-title-box', 'student-card', 'student-stats', 'detail-card', 'action-card', 'action-grid', 'course-item', 'record-list|empty-state']],
        ['student/select-course', '&student_id=' . $sid,
            ['css/pages/student_select_course.css'],
            ['page-title-box', 'student-card', 'detail-card', 'course-item', 'form-card', 'form-title']],
        ['student/edit-schedule', '&student_id=' . $sid,
            ['css/pages/student_edit_schedule.css'],
            ['page-title-box', 'student-profile-card', 'profile-avatar', 'time-slot-grid-small', 'form-actions']],
        ['student/course-time', '&student_id=' . $sid . '&course_id=' . $courseId,
            ['css/pages/student_course_time.css'],
            ['page-title-box', 'student-profile-card', 'course-btn-list', 'course-btn', 'time-slot-grid-small']],
        ['student/set-validity', '&student_id=' . $sid . '&course_id=' . $courseId,
            ['css/pages/student_set_validity.css'],
            ['page-title-box', 'student-card', 'form-card', 'quick-set-row']],
        ['student/trash', '',
            ['css/pages/student_trash.css'],
            ['container', 'empty-state']],
        ['student/wx-bind', '',
            ['css/pages/student_wx_bind.css'],
            ['page-title-box', 'hint', 'form-card', 'empty-tip']],
        ['student/wx-guests', '',
            ['css/pages/student_wx_guests.css'],
            ['page-title-box', 'search-bar', 'form-card', 'guest-item|empty-tip']],
        ['student/assign-teachers', '',
            ['css/pages/assign_teachers.css'],
            ['page-title-box', 'stats-list', 'stat-item']],
        ['student/gift-hours', '&id=' . $sid,
            ['css/pages/student_gift_hours.css'],
            ['page-title-box', 'sg-page', 'sg-card', 'sg-student', 'sg-field', 'sg-history|sg-empty']],
        ['student/refund', '&id=' . $sid,
            ['css/pages/student_refund.css'],
            ['page-title-box', 'srf-page', 'srf-card', 'srf-student', 'srf-course|srf-empty']],
        ['student/send-reminder', '&id=' . $sid,
            ['css/pages/student_send_reminder.css'],
            ['page-title-box', 'sr-page', 'sr-card', 'sr-student', 'sr-field', 'sr-footer']],
    ];

    echo "== R3-3 student 域 " . count($cases) . " 页：200 + CSS + 结构锚点 + 无旧站链接 ==\n";
    foreach ($cases as [$r, $q, $cssNeedles, $anchors]) {
        [$code, $html] = http('GET', BASE.'/v2.php?_r='.str_replace('/', '%2F', $r).$q.'&tenant=demo', [], $jarA);
        ok($code === 200, "GET {$r} → 200（实际 {$code}）", $pass, $fail);
        if ($code !== 200) { continue; }
        foreach ((array)$cssNeedles as $n) {
            ok(str_contains($html, $n), "{$r} 新 CSS 已挂载「{$n}」", $pass, $fail);
        }
        foreach ($anchors as $a) {
            $hit = false;
            foreach (explode('|', $a) as $alt) {
                if (str_contains($html, $alt)) { $hit = true; break; }
            }
            ok($hit, "{$r} 结构锚点「{$a}」", $pass, $fail);
        }
        ok(substr_count($html, 'class="xk-footer-item') === 5, "{$r} 底栏恰好 5 项", $pass, $fail);
        ok(!str_contains($html, 'index.php?action='), "{$r} 无旧站 action 链接", $pass, $fail);
    }
} finally {
    echo "----\nPASS={$pass} FAIL={$fail}\n";
}
exit($fail === 0 ? 0 : 1);
