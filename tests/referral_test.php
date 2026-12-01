<?php
/**
 * referral 佣金插件服务层测试（ReferralService / WithdrawService）。
 *
 * 运行：D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/referral_test.php
 *
 * 说明：
 *   - 直连 Db::boot(new PDO(...)) 绕过 CLI 下 App::boot 的间歇性 segfault（P7c 实测）；
 *   - activateTenant('demo') 注入租户上下文，使服务层 TenantResolver::id() 返回 1；
 *   - 所有测试数据 username 前缀 rt_ / 课程名 rt_ / 推广人 username rt_，
 *     注册 shutdown 清理（不依赖 HTTP，不动真实数据）；
 *   - 凭证上传（uploadVoucher 的 is_uploaded_file/move_uploaded_file）CLI 无法伪造，
 *     留 HTTP 冒烟覆盖（见 CHANGES-P7.md P7c 验证记录 #5），此处只测状态机前置。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use function MiniT\assert_false;
use function MiniT\assert_same;
use function MiniT\assert_throws;
use function MiniT\assert_true;
use function MiniT\run;
use function MiniT\test;
use Plugin\referral\services\ReferralService;
use Plugin\referral\services\WithdrawService;

const RT_TENANT = 1;

// App::boot 才会加载旧 config.php（定义 APP_CONTEXT_* / SAAS_*），CLI 测试手动补齐，
// 避免全量 boot（CLI segfault 风险 + functions.php 140 个全局函数）。
foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}

// ---- 连接与租户上下文 ----
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) {
    fwrite(STDERR, "无法激活 demo 租户，终止\n");
    exit(1);
}

// ---- 测试数据工厂（前缀 rt_，shutdown 统一清理）----
$GLOBALS['__RT_USER_IDS'] = [];
$GLOBALS['__RT_PROMOTER_IDS'] = [];
$GLOBALS['__RT_SETTING_IDS'] = [];
$GLOBALS['__RT_COURSE_IDS'] = [];

function q(string $sql, array $p = []): array
{
    return Db::select($sql, $p);
}

function one(string $sql, array $p = []): ?array
{
    return Db::first($sql, $p);
}

function scalar(string $sql, array $p = []): int
{
    return (int)Db::scalar($sql, $p);
}

function rtUser(int $role, array $extra = []): array
{
    static $seq = 0;
    $seq++;
    $row = array_merge([
        'username' => 'rt_u' . $seq . '_' . getmypid(),
        'password' => 'x',
        'real_name' => 'RT用户' . $seq,
        'role' => $role,
        'status' => 1,
        'tenant_id' => RT_TENANT,
        'commission_balance' => 0,
        'total_lessons' => 0,
    ], $extra);
    $id = (int)Db::insert('users', $row);
    $GLOBALS['__RT_USER_IDS'][] = $id;
    $row['id'] = $id;
    return $row;
}

function rtReferral(int $refereeId, array $extra = []): array
{
    $row = array_merge([
        'referrer_id' => 0,
        'promoter_id' => 0,
        'referrer_type' => 1,
        'referrer_role' => 1,
        'referee_id' => $refereeId,
        'referral_code' => 'RTCODE' . random_int(100, 999),
        'status' => ReferralService::REF_REGISTERED,
        'tenant_id' => RT_TENANT,
    ], $extra);
    $row['id'] = (int)Db::insert('referrals', $row);
    return $row;
}

function rtSetting(int $roleType, int $type, string $value, int $lessons = 0): array
{
    // 同租户同 role_type 只允许一条规则生效（Db::first 取第一行），先清理本测试已造的同角色行，避免用例间污染
    $ids = array_map('intval', $GLOBALS['__RT_SETTING_IDS']);
    foreach ($ids as $k => $sid) {
        $row = one('SELECT id FROM commission_settings WHERE id = ? AND role_type = ?', [$sid, $roleType]);
        if ($row) {
            Db::execute('DELETE FROM commission_settings WHERE id = ?', [$sid]);
            unset($GLOBALS['__RT_SETTING_IDS'][$k]);
        }
    }
    $GLOBALS['__RT_SETTING_IDS'] = array_values($GLOBALS['__RT_SETTING_IDS']);
    $id = (int)Db::insert('commission_settings', [
        'role_type' => $roleType,
        'commission_type' => $type,
        'commission_value' => $value,
        'commission_lessons' => $lessons,
        'tenant_id' => RT_TENANT,
    ]);
    $GLOBALS['__RT_SETTING_IDS'][] = $id;
    return ['id' => $id, 'role_type' => $roleType, 'commission_type' => $type, 'commission_value' => $value];
}

/** 清掉本测试已造的全部规则行（用于「无规则」「租户隔离」场景的前置） */
function rtClearSettings(): void
{
    foreach (array_map('intval', $GLOBALS['__RT_SETTING_IDS']) as $sid) {
        Db::execute('DELETE FROM commission_settings WHERE id = ?', [$sid]);
    }
    $GLOBALS['__RT_SETTING_IDS'] = [];
}

function rtPromoter(array $extra = []): array
{
    static $seq = 0;
    $seq++;
    $row = array_merge([
        'username' => 'rt_p' . $seq . '_' . getmypid(),
        'password' => 'x',
        'name' => 'RT推广' . $seq,
        'phone' => '1380000' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT),
        'code' => 'RTP' . strtoupper(substr(md5((string)uniqid('', true)), 0, 5)),
        'commission_type' => ReferralService::TYPE_FIXED,
        'commission_value' => 0,
        'total_commission' => 0,
        'total_lessons' => 0,
        'paid_referrals' => 0,
        'status' => 1,
        'tenant_id' => RT_TENANT,
    ], $extra);
    $row['id'] = (int)Db::insert('promoters', $row);
    $GLOBALS['__RT_PROMOTER_IDS'][] = $row['id'];
    return $row;
}

function rtCourse(): int
{
    $id = (int)Db::insert('courses', [
        'name' => 'rt_课' . random_int(1000, 9999),
        'price' => 0,
        'duration' => 45,
        'tenant_id' => RT_TENANT,
    ]);
    $GLOBALS['__RT_COURSE_IDS'][] = $id;
    return $id;
}

function rtEnroll(int $studentId, int $courseId): void
{
    Db::insert('student_courses', [
        'student_id' => $studentId,
        'course_id' => $courseId,
        'tenant_id' => RT_TENANT,
    ]);
}

// ---- 清理 ----
register_shutdown_function(function (): void {
    $uids = implode(',', array_map('intval', $GLOBALS['__RT_USER_IDS'])) ?: '0';
    $pids = implode(',', array_map('intval', $GLOBALS['__RT_PROMOTER_IDS'])) ?: '0';
    $sids = implode(',', array_map('intval', $GLOBALS['__RT_SETTING_IDS'])) ?: '0';
    $cids = implode(',', array_map('intval', $GLOBALS['__RT_COURSE_IDS'])) ?: '0';
    $map = [
        "DELETE FROM promoter_commissions WHERE promoter_id IN ({$pids})",
        "DELETE FROM commissions WHERE referrer_id IN ({$uids})",
        "DELETE FROM commission_withdrawals WHERE user_id IN ({$uids})",
        "DELETE FROM messages WHERE receiver_id IN ({$uids})",
        "DELETE FROM student_courses WHERE student_id IN ({$uids})",
        "DELETE FROM course_records WHERE student_id IN ({$uids})",
        "DELETE FROM referrals WHERE tenant_id = " . RT_TENANT . " AND (referrer_id IN ({$uids}) OR referee_id IN ({$uids}) OR promoter_id IN ({$pids}))",
        "DELETE FROM promoters WHERE id IN ({$pids})",
        "DELETE FROM commission_settings WHERE id IN ({$sids})",
        "DELETE FROM courses WHERE id IN ({$cids})",
        "DELETE FROM users WHERE id IN ({$uids})",
    ];
    foreach ($map as $sql) {
        try {
            Db::execute($sql);
        } catch (Throwable $e) {
            fwrite(STDERR, '[清理失败] ' . $sql . ' :: ' . $e->getMessage() . PHP_EOL);
        }
    }
});

// 每个用例前清掉已登记的规则行，隔离用例间污染（纯函数用例下该操作为 no-op）
MiniT\beforeEach('rtClearSettings');

// ================= 结算引擎 =================

test('引擎：无 status=1 推荐关系时 no-op', function (): void {
    $before = scalar('SELECT COUNT(*) FROM commissions');
    ReferralService::processReferralCommission(99999999, 100.0, RT_TENANT);
    assert_same($before, scalar('SELECT COUNT(*) FROM commissions'), '不应产生佣金记录');
});

test('引擎：学生固定金额 ¥50（commissions + balance + 站内信 + referral→2）', function (): void {
    $ref = rtUser(1);
    $stu = rtUser(1);
    rtSetting(1, ReferralService::TYPE_FIXED, '50');
    rtReferral($stu['id'], ['referrer_id' => $ref['id'], 'referrer_role' => 1]);

    ReferralService::processReferralCommission((int)$stu['id'], 200.0, RT_TENANT);

    $c = one('SELECT * FROM commissions WHERE referrer_id = ?', [$ref['id']]);
    assert_true($c !== null, '应有 commissions 记录');
    assert_same('50.00', $c['amount'], '固定金额应为 50');
    assert_same('1', (string)$c['type']);
    assert_same('50.00', one('SELECT commission_balance FROM users WHERE id = ?', [$ref['id']])['commission_balance'], '余额 +50');
    $msg = one('SELECT * FROM messages WHERE receiver_id = ? AND title = ?', [$ref['id'], '推荐奖励']);
    assert_true($msg !== null && (int)$msg['msg_type'] === ReferralService::MSG_TYPE_RECHARGE, '应有 msg_type=6 站内信');
    $r = one('SELECT * FROM referrals WHERE id = ?', [$GLOBALS['__LAST_REFERRAL_ID'] ?? rtReferralIdByReferee((int)$stu['id'])]);
    assert_same('2', (string)$r['status'], 'referral 应置为已缴费');
    assert_same('200.00', $r['amount'], 'referral.amount 记录缴费金额');
});

function rtReferralIdByReferee(int $refereeId): int
{
    return (int)one('SELECT id FROM referrals WHERE referee_id = ?', [$refereeId])['id'];
}

test('引擎：幂等——同一被推荐人重复触发不重复结算（单向门）', function (): void {
    $ref = rtUser(1);
    $stu = rtUser(1);
    rtSetting(1, ReferralService::TYPE_FIXED, '50');
    rtReferral($stu['id'], ['referrer_id' => $ref['id'], 'referrer_role' => 1]);

    ReferralService::processReferralCommission((int)$stu['id'], 200.0, RT_TENANT);
    ReferralService::processReferralCommission((int)$stu['id'], 200.0, RT_TENANT);

    assert_same(1, scalar('SELECT COUNT(*) FROM commissions WHERE referrer_id = ?', [$ref['id']]), '只结算一次');
    assert_same('50.00', one('SELECT commission_balance FROM users WHERE id = ?', [$ref['id']])['commission_balance'], '余额只加一次');
});

test('引擎：学生按比例（200 × 10% = 20）', function (): void {
    $ref = rtUser(1);
    $stu = rtUser(1);
    rtSetting(1, ReferralService::TYPE_PERCENT, '10');
    rtReferral($stu['id'], ['referrer_id' => $ref['id'], 'referrer_role' => 1]);

    ReferralService::processReferralCommission((int)$stu['id'], 200.0, RT_TENANT);
    assert_same('20.00', one('SELECT amount FROM commissions WHERE referrer_id = ?', [$ref['id']])['amount']);
});

test('引擎：学生课时奖励——报 1 门课挂该课，报多门挂 course_id=0', function (): void {
    // 场景 A：唯一报名课程 → course_id=该课
    $refA = rtUser(1, ['total_lessons' => 0]);
    $stuA = rtUser(1);
    $cidA = rtCourse();
    rtEnroll((int)$refA['id'], $cidA);
    rtSetting(1, ReferralService::TYPE_LESSONS, '0', 8);
    rtReferral($stuA['id'], ['referrer_id' => $refA['id'], 'referrer_role' => 1]);
    ReferralService::processReferralCommission((int)$stuA['id'], 100.0, RT_TENANT);

    $recA = one('SELECT * FROM course_records WHERE student_id = ?', [$refA['id']]);
    assert_true($recA !== null, '应写 course_records');
    assert_same(8.0, (float)$recA['hours'], '课时数 8');
    assert_same((string)$cidA, (string)$recA['course_id'], '唯一报名课 → 挂该课');
    assert_same((string)ReferralService::RECORD_TYPE_RECHARGE, (string)$recA['record_type'], 'record_type=2（充值）');
    assert_same('8', (string)one('SELECT total_lessons FROM users WHERE id = ?', [$refA['id']])['total_lessons'], 'total_lessons +8');

    // 场景 B：报名两门课 → course_id=0（避免挂错）
    $refB = rtUser(1);
    $stuB = rtUser(1);
    rtEnroll((int)$refB['id'], rtCourse());
    rtEnroll((int)$refB['id'], rtCourse());
    rtReferral($stuB['id'], ['referrer_id' => $refB['id'], 'referrer_role' => 1]);
    ReferralService::processReferralCommission((int)$stuB['id'], 100.0, RT_TENANT);

    $recB = one('SELECT * FROM course_records WHERE student_id = ?', [$refB['id']]);
    assert_same('0', (string)$recB['course_id'], '多门报名 → course_id=0');
});

test('引擎：无规则行（setting=null）时 referral 置 2 但不产生佣金', function (): void {
    $stu = rtUser(1);
    rtReferral($stu['id'], ['referrer_id' => rtUser(1)['id'], 'referrer_role' => 1]);
    rtClearSettings(); // 确保本租户无任何规则行（含前序用例残留）

    ReferralService::processReferralCommission((int)$stu['id'], 100.0, RT_TENANT);
    assert_same('2', (string)one('SELECT status FROM referrals WHERE referee_id = ?', [$stu['id']])['status'], '单向门仍关闭');
    assert_same(0, scalar('SELECT COUNT(*) FROM commissions WHERE referrer_id = ?', [$stu['id']]), '无佣金');
});

test('引擎：租户隔离——他租户的同角色规则不被取用（补 tenant_id 条件）', function (): void {
    $ref = rtUser(1);
    $stu = rtUser(1);
    rtClearSettings(); // 本租户不得有任何规则行，只允许 tenant 9999 的行生效
    // 故意只造 tenant_id=9999 的规则（不经过 rtSetting 以免被清理误删，手工登记 id）
    $sid = (int)Db::insert('commission_settings', [
        'role_type' => 1, 'commission_type' => 1, 'commission_value' => '999',
        'tenant_id' => 9999,
    ]);
    rtReferral($stu['id'], ['referrer_id' => $ref['id'], 'referrer_role' => 1]);

    ReferralService::processReferralCommission((int)$stu['id'], 100.0, RT_TENANT);

    assert_same(0, scalar('SELECT COUNT(*) FROM commissions WHERE referrer_id = ?', [$ref['id']]), '他租户规则不应生效');
    Db::execute('DELETE FROM commission_settings WHERE id = ?', [$sid]);
});

test('引擎：推广人固定 ¥30（promoter_commissions + total_commission + paid_referrals）', function (): void {
    $stu = rtUser(1);
    $p = rtPromoter(['commission_type' => ReferralService::TYPE_FIXED, 'commission_value' => '30']);
    rtReferral($stu['id'], ['promoter_id' => $p['id']]);

    ReferralService::processReferralCommission((int)$stu['id'], 200.0, RT_TENANT);

    $pc = one('SELECT * FROM promoter_commissions WHERE promoter_id = ?', [$p['id']]);
    assert_true($pc !== null && $pc['amount'] === '30.00', '佣金记录 30');
    $now = one('SELECT total_commission, total_lessons, paid_referrals FROM promoters WHERE id = ?', [$p['id']]);
    assert_same('30.00', $now['total_commission']);
    assert_same('0', (string)$now['total_lessons']);
    assert_same('1', (string)$now['paid_referrals']);
});

test('引擎：推广人零佣金分支——仅 paid_referrals +1', function (): void {
    $stu = rtUser(1);
    $p = rtPromoter(['commission_type' => ReferralService::TYPE_FIXED, 'commission_value' => '0']);
    rtReferral($stu['id'], ['promoter_id' => $p['id']]);

    ReferralService::processReferralCommission((int)$stu['id'], 200.0, RT_TENANT);

    $now = one('SELECT total_commission, paid_referrals FROM promoters WHERE id = ?', [$p['id']]);
    assert_same('0.00', $now['total_commission'], '零佣金不累计金额');
    assert_same('1', (string)$now['paid_referrals'], '成交数仍 +1');
});

// ================= 提现状态机 =================

test('提现：label 状态映射', function (): void {
    assert_same('待审核', WithdrawService::label(0));
    assert_same('已通过·待打款', WithdrawService::label(1));
    assert_same('已拒绝', WithdrawService::label(2));
    assert_same('已打款', WithdrawService::label(3));
    assert_same('未知', WithdrawService::label(9));
});

test('提现：isCashMode——无设置行允许 / 课时模式拒绝 / 现金模式允许', function (): void {
    assert_true(WithdrawService::isCashMode(1, RT_TENANT), '无设置行默认允许');
    rtSetting(1, ReferralService::TYPE_LESSONS, '0', 5);
    assert_false(WithdrawService::isCashMode(1, RT_TENANT), '课时模式不允许现金提现');
    rtSetting(2, ReferralService::TYPE_FIXED, '30');
    assert_true(WithdrawService::isCashMode(2, RT_TENANT), '现金固定金额允许');
});

test('提现：apply 金额<1 / 收款信息缺失 / 余额不足 拒绝', function (): void {
    $stu = rtUser(1, ['commission_balance' => 100]);
    $r1 = WithdrawService::apply((int)$stu['id'], 0.5, '张三', '6222', '支付宝');
    assert_false($r1['ok'], '金额<1 拒绝');
    $r2 = WithdrawService::apply((int)$stu['id'], 10, '', '6222', '支付宝');
    assert_false($r2['ok'], '缺姓名拒绝');
    $r3 = WithdrawService::apply((int)$stu['id'], 999, '张三', '6222', '支付宝');
    assert_false($r3['ok'], '余额不足拒绝');
    assert_true(str_contains($r3['message'] ?? '', '余额不足'), '文案含余额不足');
    assert_same('100.00', one('SELECT commission_balance FROM users WHERE id = ?', [$stu['id']])['commission_balance'], '失败不扣减');
});

test('提现：apply 成功冻结余额 + 状态 0 + 进行中唯一拦截', function (): void {
    $stu = rtUser(1, ['commission_balance' => 80]);
    $r = WithdrawService::apply((int)$stu['id'], 20, '张三', '6222', '支付宝');
    assert_true($r['ok'] ?? false, '应成功：' . ($r['message'] ?? ''));
    assert_same('60.00', one('SELECT commission_balance FROM users WHERE id = ?', [$stu['id']])['commission_balance'], '冻结 20');
    assert_same('0', (string)one('SELECT status FROM commission_withdrawals WHERE id = ?', [$r['id']])['status']);
    assert_same('支付宝', one('SELECT payee_channel FROM commission_withdrawals WHERE id = ?', [$r['id']])['payee_channel']);

    $r2 = WithdrawService::apply((int)$stu['id'], 10, '张三', '6222', '支付宝');
    assert_false($r2['ok'], '进行中唯一拦截');
    assert_true(str_contains($r2['message'] ?? '', '进行中'), '文案含进行中');
    assert_same('60.00', one('SELECT commission_balance FROM users WHERE id = ?', [$stu['id']])['commission_balance'], '重复申请不扣减');
});

test('提现：review approve → 状态 1 + reviewed_by 落库', function (): void {
    $stu = rtUser(1, ['commission_balance' => 50]);
    $wid = (int)WithdrawService::apply((int)$stu['id'], 10, '张三', '6222', '微信')['id'];
    $r = WithdrawService::review($wid, 'approve', 999, '');
    assert_true($r['ok'] ?? false, 'approve 应成功');
    $row = one('SELECT * FROM commission_withdrawals WHERE id = ?', [$wid]);
    assert_same('1', (string)$row['status']);
    assert_same('999', (string)$row['reviewed_by']);
    assert_same('40.00', one('SELECT commission_balance FROM users WHERE id = ?', [$stu['id']])['commission_balance'], 'approve 不动余额（保持冻结后 40）');
});

test('提现：review reject → 退回余额 + 自定义理由；空理由用默认', function (): void {
    // 自定义理由
    $stu = rtUser(1, ['commission_balance' => 50]);
    $wid = (int)WithdrawService::apply((int)$stu['id'], 10, '张三', '6222', '微信')['id'];
    $r = WithdrawService::review($wid, 'reject', 999, '账号无效');
    assert_true($r['ok'] ?? false);
    $row = one('SELECT * FROM commission_withdrawals WHERE id = ?', [$wid]);
    assert_same('2', (string)$row['status']);
    assert_same('账号无效', $row['reject_reason']);
    assert_same('50.00', one('SELECT commission_balance FROM users WHERE id = ?', [$stu['id']])['commission_balance'], '退回 10（40→50）');

    // 空理由默认值
    $stu2 = rtUser(1, ['commission_balance' => 30]);
    $wid2 = (int)WithdrawService::apply((int)$stu2['id'], 5, '李四', 'wx1', '微信')['id'];
    WithdrawService::review($wid2, 'reject', 999, '  ');
    assert_same('不符合提现条件', one('SELECT reject_reason FROM commission_withdrawals WHERE id = ?', [$wid2])['reject_reason']);
});

test('提现：非 pending 不可 review / complete 前置校验', function (): void {
    $stu = rtUser(1, ['commission_balance' => 50]);
    // approve 后 reject 拦截
    $wid = (int)WithdrawService::apply((int)$stu['id'], 10, '张三', '6222', '微信')['id'];
    WithdrawService::review($wid, 'approve', 999);
    $r = WithdrawService::review($wid, 'reject', 999, 'x');
    assert_false($r['ok'], '已 approve 不可 reject');
    assert_true(str_contains($r['message'] ?? '', '已处理'));
    assert_same('1', (string)one('SELECT status FROM commission_withdrawals WHERE id = ?', [$wid])['status'], '状态未被改动');

    // pending 状态直接 complete 拦截（CLI 无法伪造 is_uploaded_file，只验状态前置）
    // 注意：wid 已 approve（仍属进行中），第二笔必须换用户申请
    $stu2 = rtUser(1, ['commission_balance' => 30]);
    $wid2 = (int)WithdrawService::apply((int)$stu2['id'], 5, '李四', 'wx1', '微信')['id'];
    $r2 = WithdrawService::complete($wid2, 999, ['error' => UPLOAD_ERR_OK, 'tmp_name' => 'x', 'size' => 1]);
    assert_false($r2['ok'], 'pending 不可 complete');
    assert_true(str_contains($r2['message'] ?? '', '已通过·待打款') || str_contains($r2['message'] ?? '', '仅'), '文案提示仅待打款可完结');
    // 无申请记录
    $r3 = WithdrawService::complete(99999999, 999, []);
    assert_false($r3['ok']);
    assert_same('申请不存在', $r3['message']);
});

// ================= 纯函数 =================

test('推荐码：8 位大写字母数字且不与现有冲突', function (): void {
    $u = rtUser(1, ['referral_code' => 'RTTAKEN1']);
    $code = ReferralService::generateReferralCode((int)$u['id']);
    assert_same(8, strlen($code), '长度 8');
    assert_same(strtoupper($code), $code, '全大写');
    assert_true(ctype_alnum($code), '字母数字');
    assert_true($code !== 'RTTAKEN1', '不与已占用码冲突');
});

test('二维码外链与推荐链接格式', function (): void {
    $link = ReferralService::referralLink('ABCD1234');
    assert_true(str_contains($link, 'action=register'), '链接指向旧站注册页');
    assert_true(str_contains($link, 'code=ABCD1234'), '携带推荐码');
    $qr = ReferralService::qrUrl('https://x.test/r?c=1');
    assert_true(str_starts_with($qr, 'https://api.qrserver.com/v1/create-qr-code/'), 'qrserver 外链');
    assert_true(str_contains($qr, 'data=' . rawurlencode('https://x.test/r?c=1')), 'data 参数正确编码');
});

exit(MiniT\run());
