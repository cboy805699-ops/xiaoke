<?php
declare(strict_types=1);

namespace Plugin\course;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 课程课时域服务（P11c 迁移自旧 modules/functions.php deductHours / undoDeductHours /
 * checkAndSendLowLessonNotification / getStudentRemainingHours / getPointsPresets 与
 * pages 内的查询口径）。SQL 与旧版逐条一致（tenantAnd = 旧 sqlTenantAnd）。
 *
 * 与旧版的差异（均有意为之，详见 docs/CHANGES-P11c.md）：
 *  - deduct/undoDeduct 全程 Db::transaction 包裹（旧版 deduct 前半段校验在事务外，本服务保持一致；
 *    旧版两处 messages 插入缺 tenant_id，本服务按 P11b 惯例补带）；
 *  - recharge 的 remark 构造收敛到 buildRechargeRemark（P11b selectCourse 与本批 course_recharge 共用）。
 */
final class CourseRecordService
{
    public const ROLE_STUDENT = 1;
    public const ROLE_TEACHER = 2;
    public const ROLE_ADMIN = 3;

    public const RECORD_TYPE_DEDUCT = 1;
    public const RECORD_TYPE_RECHARGE = 2;
    public const RECORD_TYPE_REFUND = 3;

    public const MSG_TYPE_CLASS = 1;      // 旧 MSG_TYPE_CLASS
    public const MSG_TYPE_SYSTEM = 3;
    public const MSG_TYPE_LOW_LESSON = 4; // 旧 MSG_TYPE_LOW_LESSON
    public const MSG_TYPE_RECHARGE = 6;

    private const DAYS = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];

    public static function tenantAnd(string $alias = ''): string
    {
        $tid = TenantResolver::id();
        return $tid > 0 ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'tenant_id = ' . $tid : '';
    }

    public static function tid(): int
    {
        return TenantResolver::id();
    }

    // ---- 展示 helper ----

    /** 旧 formatHours：去尾零（12.00→12，0.50→0.5） */
    public static function hours(float|int|string $hours): string
    {
        return number_format((float)$hours, 0, '.', '');
    }

    /** 旧 formatMoney */
    public static function money(float|int|string $amount): string
    {
        return number_format((float)$amount);
    }

    // ---- system_settings 读写（旧 getSystemSettingValue / setSystemSettingValue） ----

    public static function getSetting(string $key, string $default = ''): string
    {
        try {
            $row = Db::first(
                'SELECT setting_value FROM system_settings WHERE setting_key = ?' . self::tenantAnd() . ' LIMIT 1',
                [$key]
            );
            return $row === null ? $default : (string)($row['setting_value'] ?? $default);
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function setSetting(string $key, string $value): void
    {
        $tid = self::tid();
        $existing = Db::first(
            'SELECT id FROM system_settings WHERE setting_key = ?' . self::tenantAnd() . ' LIMIT 1',
            [$key]
        );
        if ($existing) {
            Db::update('system_settings', ['setting_value' => $value], 'id = ?', [(int)$existing['id']]);
        } else {
            Db::insert('system_settings', [
                'setting_key' => $key,
                'setting_value' => $value,
                'tenant_id' => $tid,
            ]);
        }
    }

    /** 旧 getPointsPresets：system_settings('points_presets') JSON 数组，缺省 [] */
    public static function pointsPresets(): array
    {
        $raw = self::getSetting('points_presets', '');
        if ($raw === '') {
            return [];
        }
        $arr = json_decode($raw, true);
        if (!is_array($arr)) {
            return [];
        }
        $out = [];
        foreach ($arr as $v) {
            $v = (int)$v;
            if ($v > 0 && $v <= 100 && !in_array($v, $out, true)) {
                $out[] = $v;
            }
        }
        sort($out);
        return $out;
    }

    // ---- 课时口径 ----

    /** 旧 getStudentRemainingHours：RECHARGE 总和 − DEDUCT 总和（全课程口径，租户内） */
    public static function remainingHours(int $studentId): float
    {
        $ts = self::tenantAnd();
        $purchased = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ?{$ts}",
            [$studentId, self::RECORD_TYPE_RECHARGE]
        );
        $deducted = (float)Db::scalar(
            "SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND record_type = ?{$ts}",
            [$studentId, self::RECORD_TYPE_DEDUCT]
        );
        return $purchased - $deducted;
    }

    // ---- 销课（旧 deductHours，functions.php:2435） ----

    /**
     * 补录（旧 functions.php:2438）：$classDate 留空或=今天 → 按当前时间（原逻辑不变）；
     * 仅早于今天才视为补录，记录挂到该日 23:59。非法或未来日期一律回退当前时间。
     * 补录超过 3 天的课程不推送微信订阅消息（仍写站内信），避免学员隔多日收到"今天上课"的困惑。
     * @return array{success:bool,message:string,record_id?:int}
     */
    public static function deduct(int $studentId, float $hours, int $courseId, int $operatorId, string $remark = '', ?int $customPoints = null, string $classDate = '', string $teacherName = ''): array
    {
        $ts = self::tenantAnd();
        // 补录日期口径（旧 deductHours 原样移植）
        $classDate = trim($classDate);
        if ($classDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $classDate) || $classDate > date('Y-m-d'))) {
            $classDate = '';
        }
        $isBackfill = ($classDate !== '' && $classDate < date('Y-m-d'));
        $recordCreatedAt = $isBackfill ? $classDate . ' 23:59:00' : date('Y-m-d H:i:s');
        $msgTime = $isBackfill ? $classDate : date('Y-m-d H:i');
        $checkDay = $isBackfill ? $classDate : date('Y-m-d');
        // 旧版口径：校验在事务外（C7 决策：保持等价，不顺手加固）
        $studentCourse = Db::first(
            'SELECT id FROM student_courses WHERE student_id = ? AND course_id = ?' . $ts . ' LIMIT 1',
            [$studentId, $courseId]
        );
        if (!$studentCourse) {
            return ['success' => false, 'message' => '该学生未购买此课程，无法销课'];
        }

        $remaining = self::remainingHours($studentId);
        if ($remaining < $hours) {
            return ['success' => false, 'message' => '课时不足'];
        }

        $course = Db::first(
            'SELECT name, price, teacher_id, course_points FROM courses WHERE id = ?' . $ts,
            [$courseId]
        );
        if (!$course) {
            return ['success' => false, 'message' => '课程不存在'];
        }

        $teacher = Db::first(
            'SELECT real_name FROM users WHERE id = ?' . $ts,
            [(int)($course['teacher_id'] ?? 0)]
        );
        // 代课模式（2026-12-16 用户要求复刻旧程序 deductHours）：站内消课通知的
        // 「授课老师」优先用调用方传入的实际代课老师姓名；学生归属不变、课程绑定老师不变。
        // 微信订阅消息仍按旧版用课程绑定老师（旧 functions.php:2546 同款，不改）。
        $teacherLabel = trim($teacherName) !== '' ? trim($teacherName) : (string)($teacher['real_name'] ?? '');

        $newRemaining = $remaining - $hours;

        $recordId = Db::transaction(function () use ($studentId, $hours, $courseId, $operatorId, $remark, $course, $teacher, $teacherLabel, $newRemaining, $customPoints, $ts, $recordCreatedAt, $msgTime, $checkDay) {
            // 同步更新 users 表（保持向后兼容，旧版同款写法）
            $student = Db::first('SELECT used_lessons, campus_id FROM users WHERE id = ?' . $ts . ' FOR UPDATE', [$studentId]);
            // 2026-12-14 PM 裁定黑B（批次2）：服务端幂等防重——行锁后检查同生同课同日（补录按所选日期）已消课则拒绝，
            // 防双击/重复提交产生第二条消课记录（前端 ajax_get_students 过滤之外的兜底，防重复扣课时）
            $dup = (int)Db::scalar(
                'SELECT COUNT(*) FROM course_records WHERE student_id = ? AND course_id = ? AND record_type = ? AND tenant_id = ? AND DATE(created_at) = ?',
                [$studentId, $courseId, self::RECORD_TYPE_DEDUCT, self::tid(), $checkDay]
            );
            if ($dup > 0) {
                return -1;
            }
            Db::update(
                'users',
                ['used_lessons' => (float)($student['used_lessons'] ?? 0) + $hours],
                'id = ?',
                [$studentId]
            );

            // Db::insert() 返回自增 id（框架无独立 lastInsertId API）
            $recordId = (int)Db::insert('course_records', [
                'student_id' => $studentId,
                'course_id' => $courseId,
                'teacher_id' => $operatorId,
                'hours' => $hours,
                'amount' => 0,
                'record_type' => self::RECORD_TYPE_DEDUCT,
                'remark' => $remark,
                'tenant_id' => self::tid(),
                // 多校区隔离（阶段2 写入侧）：消课归属学生所在校区（分校统计按学生归属）
                'campus_id' => (int)($student['campus_id'] ?? 0) ?: \Plugin\system\CampusScope::writeCampus(),
                'created_at' => $recordCreatedAt,
            ]);

            Db::insert('messages', [
                'sender_id' => 0,
                'receiver_id' => $studentId,
                'title' => '销课通知',
                'content' => $msgTime . ' 上了一节 ' . (($course['name'] ?? '') ?: '课') . '，授课老师：' . ($teacherLabel !== '' ? $teacherLabel : '未知') . '。剩余 ' . $newRemaining . ' 节课。',
                'msg_type' => self::MSG_TYPE_CLASS,
                'is_read' => 0,
                'tenant_id' => self::tid(),
            ]);

            // 上课积分（custom 档位优先，回退课程默认；>0 才写）
            $coursePoints = $customPoints !== null ? (int)$customPoints : (int)($course['course_points'] ?? 1);
            if ($coursePoints > 0) {
                Db::insert('student_points', [
                    'student_id' => $studentId,
                    'points' => $coursePoints,
                    'type' => 'course',
                    'reference_id' => $recordId,
                    'description' => '上课积分：' . (($course['name'] ?? '') ?: '课程'),
                    'tenant_id' => self::tid(),
                    'created_at' => $recordCreatedAt,
                ]);
            }

            return $recordId;
        });

        if ($recordId === -1) {
            return ['success' => false, 'message' => '该生当日已消课，请勿重复操作'];
        }

        self::lowLessonNotify($studentId);

        // 微信订阅消息：消课后通知学员（未绑定微信或无订阅额度时静默跳过；旧版同款容错）
        // 补录超过3天的课程不推送，避免学员隔多日收到"今天上课"的困惑（旧 functions.php:2538）
        if (!$isBackfill || strtotime($classDate) >= strtotime('-3 days')) {
            try {
                \SubscribeService::notifyLessonConsumed(
                    $studentId,
                    (string)($course['name'] ?? ''),
                    (float)$hours,
                    (float)$newRemaining,
                    (string)($teacher['real_name'] ?? ''),
                    $remark
                );
            } catch (\Throwable $e) {
                // 静默
            }
        }

        return ['success' => true, 'message' => '销课成功', 'record_id' => $recordId];
    }

    /** 旧 checkAndSendLowLessonNotification（functions.php:3463）：剩余≤3 且>0，当日去重 */
    public static function lowLessonNotify(int $studentId): bool
    {
        $ts = self::tenantAnd();
        $student = Db::first(
            'SELECT id, real_name, total_lessons, used_lessons FROM users WHERE id = ?' . $ts,
            [$studentId]
        );
        if (!$student) {
            return false;
        }
        $remaining = (float)$student['total_lessons'] - (float)$student['used_lessons'];
        if ($remaining <= 3 && $remaining > 0) {
            $today = date('Y-m-d');
            $exists = Db::first(
                "SELECT id FROM messages WHERE receiver_id = ? AND msg_type = ? AND DATE(created_at) = ?{$ts}",
                [$studentId, self::MSG_TYPE_LOW_LESSON, $today]
            );
            if (!$exists) {
                Db::insert('messages', [
                    'sender_id' => 0,
                    'receiver_id' => $studentId,
                    'title' => '课时不足提醒',
                    'content' => "【课时不足提醒】您的剩余课时已不足3节（当前剩余{$remaining}节），请及时缴费充值，以免影响正常上课。",
                    'msg_type' => self::MSG_TYPE_LOW_LESSON,
                    'is_read' => 0,
                    'tenant_id' => self::tid(),
                ]);
            }
        }
        return true;
    }

    // ---- 撤销消课（旧 undoDeductHours，functions.php:2547） ----

    /**
     * @return array{success:bool,message:string}
     */
    public static function undoDeduct(int $recordId, int $operatorId = 0): array
    {
        $ts = self::tenantAnd();
        $record = $recordId > 0 ? Db::first(
            'SELECT * FROM course_records WHERE id = ?' . $ts . ' LIMIT 1',
            [$recordId]
        ) : null;

        if (!$record) {
            return ['success' => false, 'message' => '消课记录不存在'];
        }
        if ((int)($record['record_type'] ?? 0) !== self::RECORD_TYPE_DEDUCT) {
            return ['success' => false, 'message' => '只能撤销消课记录'];
        }
        if ((int)($record['course_id'] ?? 0) <= 0) {
            return ['success' => false, 'message' => '该记录不可撤销'];
        }
        $remark = (string)($record['remark'] ?? '');
        if (str_starts_with($remark, '取消赠课 #') || str_contains($remark, '退费')) {
            return ['success' => false, 'message' => '该记录不可撤销'];
        }

        $studentId = (int)$record['student_id'];
        $hours = (float)$record['hours'];
        if ($studentId <= 0 || $hours <= 0) {
            return ['success' => false, 'message' => '消课数据无效'];
        }

        $student = Db::first(
            'SELECT id, real_name, used_lessons FROM users WHERE id = ? AND role = ?' . $ts . ' LIMIT 1',
            [$studentId, self::ROLE_STUDENT]
        );
        if (!$student) {
            return ['success' => false, 'message' => '学生不存在'];
        }

        $course = Db::first('SELECT name FROM courses WHERE id = ?' . $ts, [(int)$record['course_id']]);
        $courseName = (string)($course['name'] ?? '课程');

        Db::transaction(function () use ($studentId, $hours, $recordId, $operatorId, $courseName, $ts) {
            $locked = Db::first('SELECT used_lessons FROM users WHERE id = ?' . $ts . ' FOR UPDATE', [$studentId]);
            $newUsed = max(0.0, (float)($locked['used_lessons'] ?? 0) - $hours);
            Db::update('users', ['used_lessons' => $newUsed], 'id = ?', [$studentId]);

            try {
                Db::execute(
                    "DELETE FROM student_points WHERE student_id = ? AND type = 'course' AND reference_id = ?" . self::tenantAnd(),
                    [$studentId, $recordId]
                );
            } catch (\Throwable $e) {
                // 积分表或字段缺失时不阻断撤销（旧版同款容错）
            }

            Db::execute('DELETE FROM course_records WHERE id = ?', [$recordId]);

            $remaining = self::remainingHours($studentId);
            Db::insert('messages', [
                'receiver_id' => $studentId,
                'sender_id' => $operatorId > 0 ? $operatorId : 0,
                'title' => '销课已撤销',
                'content' => '您的课程【' . $courseName . '】有一笔 ' . self::hours($hours)
                    . ' 节的消课已被撤销，课时已退回。当前剩余 ' . self::hours($remaining) . ' 节。',
                'msg_type' => self::MSG_TYPE_SYSTEM,
                'is_read' => 0,
                'tenant_id' => self::tid(),
            ]);
        });

        return [
            'success' => true,
            'message' => '已撤销消课，课时已退回学生（' . self::hours($hours) . ' 节）',
        ];
    }

    // ---- 充值 remark 构造（旧 course_recharge.php POST 段；P11b selectCourse 同协议） ----

    /**
     * 后端重算应付与 remark（协议逐字）：
     * 购买课程：X（续费包：Y）（含教材费¥z）（应付¥a，实付¥b） - 备注
     * @return array{payable:float,remark:string,isPkg:bool,detailUnitPrice:float,pkg:?array}
     */
    public static function buildRechargeRemark(array $course, float $hours, float $amount, float $materialFee, int $renewalPackageId, string $userRemark): array
    {
        $ts = self::tenantAnd();
        $unitPrice = (!empty($course['course_type']) && (int)$course['course_type'] === 2 && !empty($course['package_price']) && !empty($course['total_lessons']))
            ? (float)$course['package_price'] / (float)$course['total_lessons']
            : (float)$course['price'];

        $pkg = null;
        if ($renewalPackageId > 0) {
            $pkg = Db::first(
                'SELECT name, price FROM renewal_packages WHERE id = ? AND status = 1 AND course_id = ? AND lessons = ?' . $ts . ' LIMIT 1',
                [$renewalPackageId, (int)$course['id'], $hours]
            );
        }
        $isPkg = $pkg !== null;
        $payable = $isPkg
            ? round((float)$pkg['price'] + $materialFee, 2)
            : round($unitPrice * $hours + $materialFee, 2);
        if ($payable < 0) {
            $payable = 0.0;
        }

        $detailUnitPrice = ($isPkg && $hours > 0)
            ? round((float)$pkg['price'] / $hours, 2)
            : $unitPrice;

        $remark = '购买课程：' . $course['name'];
        if ($isPkg) {
            $remark .= '（续费包：' . $pkg['name'] . '）';
        }
        if ($materialFee > 0) {
            $remark .= '（含教材费¥' . number_format($materialFee) . '）';
        }
        if (round($amount - $payable, 2) != 0.0) {
            $remark .= '（应付¥' . number_format($payable) . '，实付¥' . number_format($amount) . '）';
        }
        if ($userRemark !== '') {
            $remark .= ' - ' . $userRemark;
        }

        return ['payable' => $payable, 'remark' => $remark, 'isPkg' => $isPkg, 'detailUnitPrice' => $detailUnitPrice, 'pkg' => $pkg];
    }

    // ---- 销课录入页的 AJAX 数据（旧 course_record_add.php） ----

    /** 拼音首字母（GBK 区间法 + 姓氏补充表，旧 getPinyinInitial 整体照搬） */
    public static function pinyinInitial(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '#';
        }
        $first = mb_substr($name, 0, 1, 'UTF-8');
        if (preg_match('/[a-zA-Z]/', $first)) {
            return strtoupper($first);
        }
        static $supplement = [
            '单' => 'S', '仇' => 'Q', '解' => 'X', '区' => 'O', '查' => 'Z', '翟' => 'Z',
            '褚' => 'C', '靳' => 'J', '瞿' => 'Q', '闫' => 'Y', '亓' => 'Q', '佟' => 'T',
            '邰' => 'T', '芮' => 'R', '岑' => 'C', '谌' => 'C', '冼' => 'X', '逯' => 'L',
            '郜' => 'G', '邝' => 'K', '邬' => 'W', '郦' => 'L', '覃' => 'Q', '宓' => 'M',
            '蒯' => 'K', '郏' => 'J', '逄' => 'P', '荀' => 'X', '雯' => 'W', '鑫' => 'X',
            '淼' => 'M', '曦' => 'X', '昊' => 'H', '黛' => 'D',
        ];
        if (isset($supplement[$first])) {
            return $supplement[$first];
        }
        $gbk = @iconv('UTF-8', 'GBK//IGNORE', $first);
        if ($gbk === false || strlen($gbk) < 2) {
            return '#';
        }
        $code = ord($gbk[0]) * 256 + ord($gbk[1]);
        $ranges = [
            [45217, 45252, 'A'], [45253, 45760, 'B'], [45761, 46317, 'C'], [46318, 46825, 'D'],
            [46826, 47009, 'E'], [47010, 47296, 'F'], [47297, 47613, 'G'], [47614, 48118, 'H'],
            [48119, 49061, 'J'], [49062, 49323, 'K'], [49324, 49895, 'L'], [49896, 50370, 'M'],
            [50371, 50613, 'N'], [50614, 50621, 'O'], [50622, 50905, 'P'], [50906, 51386, 'Q'],
            [51387, 51445, 'R'], [51446, 52217, 'S'], [52218, 52697, 'T'], [52698, 52975, 'W'],
            [52976, 53640, 'X'], [53641, 54480, 'Y'], [54481, 55289, 'Z'],
        ];
        foreach ($ranges as $r) {
            if ($code >= $r[0] && $code <= $r[1]) {
                return $r[2];
            }
        }
        return '#';
    }

    private static function compareInitial(array $a, array $b): int
    {
        $va = $a['initial'] === '#' ? 91 : ord($a['initial']);
        $vb = $b['initial'] === '#' ? 91 : ord($b['initial']);
        if ($va !== $vb) {
            return $va - $vb;
        }
        return strcmp((string)$a['gbk_name'], (string)$b['gbk_name']);
    }

    /**
     * AJAX 学生列表（旧 ajax_get_students）：
     * @return array{students:list<array>,today_count:int,other_count:int}
     */
    public static function deductibleStudents(int $courseId, int $filterTeacherId, int $operatorId, bool $operatorIsTeacher, bool $showAll, string $classDate = '', bool $substitute = false): array
    {
        $ts = self::tenantAnd();
        $classTimes = Db::select('SELECT id, day_of_week, start_time, end_time FROM class_times WHERE status = 1' . $ts);
        $ctMap = [];
        $ctDayMap = [];
        foreach ($classTimes as $ct) {
            $ctMap[(int)$ct['id']] = $ct;
            $ctDayMap[(int)$ct['id']] = (int)$ct['day_of_week'];
        }

        $todayStudents = [];
        $otherStudents = [];
        if ($courseId <= 0) {
            return ['students' => [], 'today_count' => 0, 'other_count' => 0];
        }

        // 代课模式（旧 course_record_add.php:222-232）：放开老师限制，显示本课程全部学生；
        // 仅查列表放开，sc.teacher_id（学生归属）不修改——消课记录 teacher_id 另由调用方记实际代课老师。
        if ($substitute) {
            $studentsData = Db::select(
                'SELECT u.id, u.real_name, u.total_lessons, u.used_lessons, sc.class_time
                 FROM users u
                 INNER JOIN student_courses sc ON u.id = sc.student_id
                 WHERE u.role = ? AND u.status = 1 AND sc.course_id = ?' . self::tenantAnd('u') . \Plugin\system\CampusScope::and('u') .
                " AND LEFT(u.username, 3) <> 'wx_'
                 ORDER BY u.real_name",
                [self::ROLE_STUDENT, $courseId]
            );
        } elseif ($operatorIsTeacher) {
            $studentsData = Db::select(
                'SELECT u.id, u.real_name, u.total_lessons, u.used_lessons, sc.class_time
                 FROM users u
                 INNER JOIN student_courses sc ON u.id = sc.student_id
                 WHERE u.role = ? AND u.status = 1 AND sc.course_id = ? AND sc.teacher_id = ?' . self::tenantAnd('u') . \Plugin\system\CampusScope::and('u') .
                " AND LEFT(u.username, 3) <> 'wx_'
                 ORDER BY u.real_name",
                [self::ROLE_STUDENT, $courseId, $operatorId]
            );
        } elseif ($filterTeacherId > 0) {
            $studentsData = Db::select(
                'SELECT u.id, u.real_name, u.total_lessons, u.used_lessons, sc.class_time
                 FROM users u
                 INNER JOIN student_courses sc ON u.id = sc.student_id
                 WHERE u.role = ? AND u.status = 1 AND sc.course_id = ? AND sc.teacher_id = ?' . self::tenantAnd('u') . \Plugin\system\CampusScope::and('u') .
                " AND LEFT(u.username, 3) <> 'wx_'
                 ORDER BY u.real_name",
                [self::ROLE_STUDENT, $courseId, $filterTeacherId]
            );
        } else {
            $studentsData = Db::select(
                'SELECT u.id, u.real_name, u.total_lessons, u.used_lessons, sc.class_time
                 FROM users u
                 INNER JOIN student_courses sc ON u.id = sc.student_id
                 WHERE u.role = ? AND u.status = 1 AND sc.course_id = ?' . self::tenantAnd('u') . \Plugin\system\CampusScope::and('u') .
                " AND LEFT(u.username, 3) <> 'wx_'
                 ORDER BY u.real_name",
                [self::ROLE_STUDENT, $courseId]
            );
        }

        $today = date('Y-m-d');
        // 补录模式：管理员指定早于今天的日期 → "已销课"检查与报课匹配都按所选日期；留空/今天 = 按今天
        $checkDay = $today;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $classDate) && $classDate <= $today) {
            $checkDay = $classDate;
        }
        // 2026-12-16 用户裁定：补录出现的学生也按当天的报课（class_time 星期几）匹配，
        // 不再无条件平铺全部学生；正常消课仍按今天星期几。
        $checkWeekday = (int)date('N', strtotime($checkDay));

        foreach ($studentsData as $s) {
            $sid = (int)$s['id'];
            // ① 必须购买过该课程
            $hasPurchased = (float)Db::scalar(
                'SELECT COALESCE(SUM(hours), 0) FROM course_records WHERE student_id = ? AND course_id = ? AND record_type = ?' . $ts,
                [$sid, $courseId, self::RECORD_TYPE_RECHARGE]
            );
            if ($hasPurchased <= 0) {
                continue;
            }
            // ② 所选日期（补录）或今日该课程未销课
            $todayDeduct = Db::first(
                'SELECT id FROM course_records WHERE student_id = ? AND course_id = ? AND record_type = ? AND DATE(created_at) = ?' . $ts,
                [$sid, $courseId, self::RECORD_TYPE_DEDUCT, $checkDay]
            );
            if ($todayDeduct) {
                continue;
            }

            $remaining = self::remainingHours($sid);

            // ③ 所选日期是否有课（class_time JSON 含该日时段）：补录按补录日星期几，正常按今天
            $hasClassToday = false;
            $timeLabels = [];
            if (!empty($s['class_time'])) {
                $ctIds = json_decode((string)$s['class_time'], true);
                if (is_array($ctIds)) {
                    foreach ($ctIds as $ctId) {
                        $ctId = (int)$ctId;
                        if (!isset($ctMap[$ctId])) {
                            continue;
                        }
                        $ct = $ctMap[$ctId];
                        if ((int)$ct['day_of_week'] === $checkWeekday) {
                            $hasClassToday = true;
                        }
                        $timeLabels[] = (self::DAYS[(int)$ct['day_of_week']] ?? '') . ' ' . substr((string)$ct['start_time'], 0, 5);
                    }
                }
            }

            $gbkName = @iconv('UTF-8', 'GBK//IGNORE', (string)$s['real_name']);
            if ($gbkName === false) {
                $gbkName = (string)$s['real_name'];
            }

            $item = [
                'id' => $sid,
                'real_name' => (string)$s['real_name'],
                'initial' => self::pinyinInitial((string)$s['real_name']),
                'gbk_name' => $gbkName,
                'remaining' => $remaining,
                'class_time' => implode('、', $timeLabels),
                'has_class_today' => $hasClassToday,
            ];
            if ($hasClassToday) {
                $todayStudents[] = $item;
            } else {
                $otherStudents[] = $item;
            }
        }

        usort($todayStudents, [self::class, 'compareInitial']);
        usort($otherStudents, [self::class, 'compareInitial']);

        $students = $showAll
            ? array_merge($todayStudents, $otherStudents)
            : $todayStudents;
        if ($showAll) {
            usort($students, [self::class, 'compareInitial']);
        }
        foreach ($students as &$s) {
            unset($s['gbk_name']);
        }
        unset($s);

        return [
            'students' => $students,
            'today_count' => count($todayStudents),
            'other_count' => count($otherStudents),
        ];
    }

    /** AJAX 查重（旧 ajax_check_duplicate）：所选日期（补录）或今日该课程已销学生姓名列表 */
    public static function duplicateToday(array $studentIds, int $courseId, string $classDate = ''): array
    {
        $ts = self::tenantAnd();
        $today = date('Y-m-d');
        // 补录模式（旧 ajax_check_duplicate 口径）：查重按所选日期；留空或今天 = 原逻辑
        $checkDay = $today;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $classDate) && $classDate <= $today) {
            $checkDay = $classDate;
        }
        $names = [];
        foreach ($studentIds as $sid) {
            $sid = (int)$sid;
            if ($sid <= 0) {
                continue;
            }
            $exists = Db::first(
                'SELECT id FROM course_records WHERE student_id = ? AND course_id = ? AND record_type = ? AND DATE(created_at) = ?' . $ts,
                [$sid, $courseId, self::RECORD_TYPE_DEDUCT, $checkDay]
            );
            if ($exists) {
                $stu = Db::first('SELECT real_name FROM users WHERE id = ?' . $ts, [$sid]);
                $names[] = (string)($stu['real_name'] ?? ('学员#' . $sid));
            }
        }
        return $names;
    }

    // ---- 课时备份（旧 hour_backup.php） ----

    /**
     * 五段聚合 + 消耗分摊 + 上课日期（与 getStudentHourBreakdown 同口径，单 SQL 聚合版）。
     * @param list<array{id:int,real_name:string}> $students
     * @return list<array{id:int,name:string,main:float,gift:float,total:float,used:float,remain:float,dates:list<string>}>
     */
    public static function hourBackupRows(array $students): array
    {
        $ts = self::tenantAnd();
        $ids = array_map(static fn($s) => (int)$s['id'], $students);
        if ($ids === []) {
            return [];
        }
        $idList = implode(',', $ids);

        // 课时五段聚合（口径与旧 hour_backup.php 逐字一致）
        $hourRows = Db::select(
            "SELECT student_id,
                    SUM(CASE WHEN record_type = " . self::RECORD_TYPE_RECHARGE . "
                              AND (remark IS NULL OR (remark NOT LIKE '%赠送课时%' AND remark NOT LIKE '%推荐奖励%'))
                             THEN hours ELSE 0 END) AS main_bought,
                    SUM(CASE WHEN record_type = " . self::RECORD_TYPE_RECHARGE . "
                              AND (remark LIKE '%赠送课时%' OR remark LIKE '%推荐奖励%')
                             THEN hours ELSE 0 END) AS gift_bought,
                    SUM(CASE WHEN record_type = " . self::RECORD_TYPE_DEDUCT . "
                              AND remark LIKE '取消赠课 #%'
                             THEN hours ELSE 0 END) AS gift_cancelled,
                    SUM(CASE WHEN record_type = " . self::RECORD_TYPE_DEDUCT . "
                              AND (remark IS NULL OR (remark NOT LIKE '取消赠课 #%' AND remark NOT LIKE '%退费%'))
                             THEN hours ELSE 0 END) AS used,
                    SUM(CASE WHEN record_type = " . self::RECORD_TYPE_DEDUCT . "
                              AND remark LIKE '%退费%'
                             THEN hours ELSE 0 END) AS refund_used
             FROM course_records
             WHERE student_id IN ({$idList})" . $ts . '
             GROUP BY student_id'
        );

        $hoursMap = [];
        foreach ($hourRows as $r) {
            $main = max(0.0, (float)$r['main_bought']);
            $gift = max(0.0, (float)$r['gift_bought'] - (float)$r['gift_cancelled']);
            $used = (float)$r['used'];
            $consume = max(0.0, $used + (float)$r['refund_used']);

            $takeMain = min($consume, $main);
            $takeGift = min(max(0.0, $consume - $main), $gift);

            $hoursMap[(int)$r['student_id']] = [
                'main' => $main,
                'gift' => $gift,
                'total' => $main + $gift,
                'used' => $used,
                'remain' => max(0.0, $main - $takeMain) + max(0.0, $gift - $takeGift),
            ];
        }

        // 上课日期：实际销课（排除取消赠课、退费销课）按天聚合，标签 n.j / n.j×n
        $attRows = Db::select(
            "SELECT student_id, DATE(created_at) AS d, COUNT(*) AS c
             FROM course_records
             WHERE record_type = " . self::RECORD_TYPE_DEDUCT . "
               AND (remark IS NULL OR (remark NOT LIKE '取消赠课 #%' AND remark NOT LIKE '%退费%'))
               AND student_id IN ({$idList})" . $ts . '
             GROUP BY student_id, DATE(created_at) ORDER BY d'
        );
        $attMap = [];
        foreach ($attRows as $r) {
            $tsDay = strtotime((string)$r['d']);
            if (!$tsDay) {
                continue;
            }
            $label = date('n.j', $tsDay);
            if ((int)$r['c'] > 1) {
                $label .= '×' . (int)$r['c'];
            }
            $attMap[(int)$r['student_id']][] = $label;
        }

        $rows = [];
        foreach ($students as $s) {
            $sid = (int)$s['id'];
            $h = $hoursMap[$sid] ?? ['main' => 0.0, 'gift' => 0.0, 'total' => 0.0, 'used' => 0.0, 'remain' => 0.0];
            $rows[] = [
                'id' => $sid,
                'name' => (string)$s['real_name'],
                'main' => $h['main'],
                'gift' => $h['gift'],
                'total' => $h['total'],
                'used' => $h['used'],
                'remain' => $h['remain'],
                'dates' => $attMap[$sid] ?? [],
            ];
        }
        return $rows;
    }

    /** 课时数展示去尾零（旧 hb_num） */
    public static function backupNum(float|int|string $v): string
    {
        $s = number_format((float)$v, 2, '.', '');
        $s = rtrim(rtrim($s, '0'), '.');
        return $s === '' ? '0' : $s;
    }

    // ---- 学生搜索（旧 userKeywordSql / chineseCharInitial / namePinyinInitials） ----

    /** 单字拼音首字母（旧 chineseCharInitial，GB2312 区间法，非中英文字符返回 ''） */
    public static function chineseCharInitial(string $char): string
    {
        if ($char === '') {
            return '';
        }
        if (preg_match('/^[a-zA-Z]$/u', $char)) {
            return strtolower($char);
        }
        $gb = @iconv('UTF-8', 'GB2312//IGNORE', $char);
        if ($gb === false || strlen($gb) < 2) {
            return '';
        }
        $asc = ord($gb[0]) * 256 + ord($gb[1]) - 65536;
        $ranges = [
            [-20319, -20284, 'a'], [-20283, -19776, 'b'], [-19775, -19219, 'c'],
            [-19218, -18711, 'd'], [-18710, -18527, 'e'], [-18526, -18240, 'f'],
            [-18239, -17923, 'g'], [-17922, -17418, 'h'], [-17417, -16475, 'j'],
            [-16474, -16213, 'k'], [-16212, -15641, 'l'], [-15640, -15166, 'm'],
            [-15165, -14923, 'n'], [-14922, -14915, 'o'], [-14914, -14631, 'p'],
            [-14630, -14150, 'q'], [-14149, -14091, 'r'], [-14090, -13319, 's'],
            [-13318, -12839, 't'], [-12838, -12557, 'w'], [-12556, -11848, 'x'],
            [-11847, -11056, 'y'], [-11055, -10247, 'z'],
        ];
        foreach ($ranges as [$from, $to, $letter]) {
            if ($asc >= $from && $asc <= $to) {
                return $letter;
            }
        }
        return '';
    }

    /** 姓名每个字的拼音首字母，如「张国栋」→ zgd（旧 namePinyinInitials） */
    public static function pinyinInitials(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }
        $out = '';
        $len = mb_strlen($name, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $out .= self::chineseCharInitial(mb_substr($name, $i, 1, 'UTF-8'));
        }
        return $out;
    }

    /**
     * 学生搜索条件（旧 userKeywordSql 等价，位置占位符版）：
     * real_name / phone / username LIKE，纯字母关键词额外匹配姓名拼音首字母。
     * @param list<string> $params 追加绑定的参数数组（引用追加）
     */
    public static function keywordSql(string $keyword, array &$params): string
    {
        $keyword = trim(mb_convert_kana($keyword, 'as', 'UTF-8'));
        $sql = '(real_name LIKE ? OR phone LIKE ? OR username LIKE ?)';
        array_push($params, '%' . $keyword . '%', '%' . $keyword . '%', '%' . $keyword . '%');
        if (preg_match('/^[a-zA-Z]+$/', $keyword)) {
            $needle = strtolower($keyword);
            $rows = Db::select(
                "SELECT id, real_name FROM users WHERE role = ? AND status != -1"
                . " AND LEFT(username, 3) <> 'wx_'" . self::tenantAnd(),
                [self::ROLE_STUDENT]
            );
            $ids = [];
            foreach ($rows as $row) {
                $initials = self::pinyinInitials((string)($row['real_name'] ?? ''));
                if ($initials !== '' && str_contains($initials, $needle)) {
                    $ids[] = (int)$row['id'];
                }
            }
            if ($ids !== []) {
                $sql = '(real_name LIKE ? OR phone LIKE ? OR username LIKE ? OR id IN (' . implode(',', $ids) . '))';
            }
        }
        return $sql;
    }

    /** 打印/导出表头机构名：tenants.name 回退 site_name 设置（旧三级回退，新框架无 CampusService） */
    public static function schoolName(): string
    {
        try {
            $t = Db::first('SELECT name FROM tenants WHERE id = ? LIMIT 1', [self::tid()]);
            $name = trim((string)($t['name'] ?? ''));
            if ($name !== '') {
                return $name;
            }
        } catch (\Throwable $e) {
            // 静默
        }
        return trim(self::getSetting('site_name', ''));
    }

    // ---- class_times 域辅助（旧 class_time_capacity.php 管理端子集） ----

    /** class_times.max_students 列兜底（P10b ensureSchema 同款 SHOW COLUMNS 模式，幂等） */
    public static function ensureMaxStudentsColumn(): void
    {
        try {
            if (!Db::scalar("SHOW COLUMNS FROM `class_times` LIKE 'max_students'")) {
                Db::execute("ALTER TABLE `class_times` ADD COLUMN `max_students` INT NOT NULL DEFAULT 50 COMMENT '同一课程+老师下该时段可容纳学生数，0为不限' AFTER status");
            }
        } catch (\Throwable $e) {
            // 无建表权限时静默（与旧版一致）
        }
    }

    /** class_times.label 列兜底（2026-12-17 时段名称，幂等 SHOW COLUMNS 模式） */
    public static function ensureLabelColumn(): void
    {
        try {
            if (!Db::scalar("SHOW COLUMNS FROM `class_times` LIKE 'label'")) {
                Db::execute("ALTER TABLE `class_times` ADD COLUMN `label` VARCHAR(100) NOT NULL DEFAULT '' COMMENT '时段名称（可选，区分同一时间的多个班）' AFTER `max_students`");
            }
        } catch (\Throwable $e) {
            // 无建表权限时静默
        }
    }

    /** pending_class_time / pending_class_time_at 列兜底（P10b ensureSchema 同款，供本批页复用） */
    public static function ensurePendingColumns(): void
    {
        try {
            foreach ([
                ['student_courses', 'pending_class_time', 'TEXT NULL'],
                ['student_courses', 'pending_class_time_at', 'DATETIME NULL'],
            ] as [$table, $column, $definition]) {
                if (!Db::scalar("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'")) {
                    Db::execute("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
                }
            }
        } catch (\Throwable $e) {
            // 静默
        }
    }

    /** 校区默认容纳人数（旧 getCampusClassTimeMaxStudents：租户总校 tenant_campuses.class_time_max_students，0=不限） */
    public static function campusDefaultMax(): int
    {
        try {
            $row = Db::first(
                'SELECT class_time_max_students FROM tenant_campuses WHERE tenant_id = ? AND is_head = 1 ORDER BY id ASC LIMIT 1',
                [self::tid()]
            );
            return max(0, (int)($row['class_time_max_students'] ?? 0));
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** 时段容纳人数（行或数值，0=不限） */
    public static function slotMax(array|int|null $rowOrMax): int
    {
        if (is_array($rowOrMax)) {
            return max(0, (int)($rowOrMax['max_students'] ?? 0));
        }
        return max(0, (int)($rowOrMax ?? 0));
    }

    /** 时段标签（旧 formatClassTimeSlotLabel：周一 16:30-18:00；label 非空前缀「美术 · 周一 16:30-18:00」区分同名时段） */
    public static function slotLabel(array $ct): string
    {
        $day = self::DAYS[(int)($ct['day_of_week'] ?? 0)] ?? '';
        $base = trim($day . ' ' . substr((string)($ct['start_time'] ?? ''), 0, 5) . '-' . substr((string)($ct['end_time'] ?? ''), 0, 5));
        $label = trim((string)($ct['label'] ?? ''));
        return $label !== '' ? $label . ' · ' . $base : $base;
    }

    /** 各时段已排学生（旧 getStudentsGroupedByClassTimeSlot：slot_id => 学生列表） */
    public static function slotStudentsMap(): array
    {
        $ts = self::tenantAnd('sc');
        $rows = Db::select(
            "SELECT sc.class_time, sc.student_id,
                    u.real_name, u.phone,
                    c.name AS course_name,
                    tu.real_name AS teacher_name
             FROM student_courses sc
             INNER JOIN users u ON sc.student_id = u.id
             LEFT JOIN courses c ON sc.course_id = c.id
             LEFT JOIN users tu ON sc.teacher_id = tu.id
             WHERE sc.class_time IS NOT NULL AND sc.class_time != '' AND sc.class_time != '[]' AND sc.class_time != 'null'" . $ts
            . \Plugin\system\CampusScope::and('sc')
        );
        $map = [];
        foreach ($rows as $row) {
            $ids = json_decode((string)$row['class_time'], true);
            if (!is_array($ids)) {
                continue;
            }
            foreach ($ids as $id) {
                $id = (int)$id;
                if ($id <= 0) {
                    continue;
                }
                $map[$id][] = [
                    'student_id' => (int)$row['student_id'],
                    'real_name' => (string)($row['real_name'] ?? ''),
                    'phone' => (string)($row['phone'] ?? ''),
                    'course_name' => (string)($row['course_name'] ?? ''),
                    'teacher_name' => (string)($row['teacher_name'] ?? ''),
                ];
            }
        }
        return $map;
    }

    /** 星期分组时段行 */
    public static function allSlots(): array
    {
        return Db::select('SELECT * FROM class_times WHERE 1=1' . self::tenantAnd() . ' ORDER BY day_of_week, start_time');
    }

    // ================= 上课达成率统计（2026-12-16 用户需求） =================

    /**
     * 上课达成率（按报课排期口径，用户已确认）：
     *  - 应上课时（分母）= 学生报课（student_courses.class_time 引用 class_times）在报课有效期
     *    内的每个上课日计 1 节：仅统计报课引用且启用（status=1）的时段的星期几；
     *    报课生效起点 = valid_from（缺省取报课 created_at 日期），终点 = valid_until（缺省不限）；
     *    未来日期不计（含当期未到的部分）。
     *  - 实际消课（分子）= course_records record_type=1 的 hours 合计（按记录日归期），
     *    与消课记录列表同口径：course_id>0 且排除「取消赠课 #」「退费」类特殊记录。
     *  - 达成率 = 实际 ÷ 应上 × 100（应上为 0 时不计率，显示为空）。
     *
     * 周期（unit）：week=近12周（周一起）、month=近12个月（含当月）、year=近6年（含当年）；
     * teacherId/studentId 过滤同时作用于分母（student_courses）与分子（course_records）。
     *
     * @return array{unit:string, periods:list<array{key:string,label:string,planned:float,actual:float,rate:float|null}>, totals:array{planned:float,actual:float}}
     */
    public static function attendanceStats(string $unit, int $teacherId = 0, int $studentId = 0, string $startDate = '', string $endDate = ''): array
    {
        $unit = in_array($unit, ['week', 'month', 'year'], true) ? $unit : 'month';
        $today = date('Y-m-d');

        // 日期筛选（2026-12-16 校长反馈）：筛选时间段之外的期不画；期内统计也夹进筛选范围
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $startDate = '';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $endDate = '';
        }

        // ---- 周期区间（旧→新均为周一起）----
        $periods = [];
        if ($unit === 'week') {
            $mondayTs = strtotime('monday this week');
            for ($i = 11; $i >= 0; $i--) {
                $start = date('Y-m-d', strtotime("-{$i} week", $mondayTs));
                // 周 label 显示起止范围（2026-12-16 校长反馈）：如 12.8~12.14
                $periods[] = [
                    'key' => $start,
                    'label' => date('n.j', strtotime($start)) . '~' . date('n.j', strtotime('+6 days', strtotime($start))),
                    'start' => $start,
                    'end' => date('Y-m-d', strtotime('+6 days', strtotime($start))),
                ];
            }
        } elseif ($unit === 'month') {
            for ($i = 11; $i >= 0; $i--) {
                $start = date('Y-m-01', strtotime("-{$i} months"));
                $periods[] = [
                    'key' => substr($start, 0, 7),
                    'label' => date('Y年n月', strtotime($start)),
                    'start' => $start,
                    'end' => date('Y-m-t', strtotime($start)),
                ];
            }
        } else {
            for ($i = 5; $i >= 0; $i--) {
                $y = (int)date('Y') - $i;
                $periods[] = [
                    'key' => (string)$y,
                    'label' => $y . '年',
                    'start' => $y . '-01-01',
                    'end' => $y . '-12-31',
                ];
            }
        }
        $spanStart = $periods[0]['start'];
        $spanEnd = $periods[count($periods) - 1]['end'];

        // 只保留与筛选时间段有交集的期；期内分母（应上）/分子（实际）统一夹到筛选范围。
        // 无交集（筛选完全落在序列之外）时返回空序列，前端显示空态。
        if ($startDate !== '' || $endDate !== '') {
            $periods = array_values(array_filter($periods, static function (array $p) use ($startDate, $endDate): bool {
                return ($startDate === '' || $p['end'] >= $startDate)
                    && ($endDate === '' || $p['start'] <= $endDate);
            }));
        }
        if ($periods === []) {
            return ['unit' => $unit, 'periods' => [], 'totals' => ['planned' => 0.0, 'actual' => 0.0]];
        }

        // 期标签显示实际统计范围（2026-12-16 校长反馈二轮）：
        // 周视图被筛选截断时，label 只显示段内日期（单日只显示一天）；
        // 月/年 label 被天级筛选截断时括注实际范围，避免「整月/整年」的观感。
        foreach ($periods as $i => $p) {
            $cutStart = $startDate !== '' && $startDate > $p['start'];
            $cutEnd = $endDate !== '' && $endDate < $p['end'];
            if (!$cutStart && !$cutEnd) {
                continue;
            }
            $vs = $cutStart ? $startDate : $p['start'];
            $ve = $cutEnd ? $endDate : $p['end'];
            if ($unit === 'week') {
                $p['label'] = $vs === $ve
                    ? date('n.j', strtotime($vs))
                    : date('n.j', strtotime($vs)) . '~' . date('n.j', strtotime($ve));
            } elseif ($unit === 'month') {
                $p['label'] .= '（' . date('n.j', strtotime($vs)) . '~' . date('n.j', strtotime($ve)) . '）';
            } else {
                $p['label'] .= '（' . date('n.j', strtotime($vs)) . '~' . date('n.j', strtotime($ve)) . '）';
            }
            $periods[$i] = $p;
        }
        unset($p);

        // ---- 实际消课：全跨度一次取回，PHP 按期分桶 ----
        $actualWhere = 'cr.record_type = ? AND cr.course_id > 0
            AND (cr.remark IS NULL OR (cr.remark NOT LIKE \'取消赠课 #%\' AND cr.remark NOT LIKE \'%退费%\'))'
            . self::tenantAnd('cr');
        $actualParams = [self::RECORD_TYPE_DEDUCT];
        if ($teacherId > 0) {
            $actualWhere .= ' AND cr.teacher_id = ?';
            $actualParams[] = $teacherId;
        }
        if ($studentId > 0) {
            $actualWhere .= ' AND cr.student_id = ?';
            $actualParams[] = $studentId;
        }
        $actualRows = Db::select(
            "SELECT DATE(cr.created_at) AS d, COALESCE(SUM(cr.hours), 0) AS h
             FROM course_records cr
             WHERE {$actualWhere} AND DATE(cr.created_at) BETWEEN ? AND ?
             GROUP BY DATE(cr.created_at)",
            array_merge($actualParams, [$spanStart, $spanEnd])
        );
        $actualByDay = [];
        foreach ($actualRows as $r) {
            $actualByDay[(string)$r['d']] = (float)$r['h'];
        }

        // ---- 应上课时：报课 × 时段星期 × 期内出现次数 ----
        $scWhere = "sc.class_time IS NOT NULL AND sc.class_time NOT IN ('', '[]', 'null')" . self::tenantAnd('sc');
        $scParams = [];
        if ($teacherId > 0) {
            $scWhere .= ' AND sc.teacher_id = ?';
            $scParams[] = $teacherId;
        }
        if ($studentId > 0) {
            $scWhere .= ' AND sc.student_id = ?';
            $scParams[] = $studentId;
        }
        $enrollments = Db::select(
            "SELECT sc.student_id, sc.class_time, sc.valid_from, sc.valid_until, sc.created_at
             FROM student_courses sc WHERE {$scWhere}",
            $scParams
        );
        $slotWeekday = [];
        foreach (
            Db::select('SELECT id, day_of_week FROM class_times WHERE status = 1' . self::tenantAnd(), []) as $slot
        ) {
            $slotWeekday[(int)$slot['id']] = (int)$slot['day_of_week'];
        }

        // 每条报课的「星期几集合」与有效期；按期累加每周该星期几的出现天数
        $planned = array_fill_keys(array_column($periods, 'key'), 0.0);
        foreach ($enrollments as $sc) {
            $ids = json_decode((string)$sc['class_time'], true);
            if (!is_array($ids)) {
                continue;
            }
            $weekdays = [];
            foreach ($ids as $id) {
                $w = $slotWeekday[(int)$id] ?? 0;
                if ($w >= 1 && $w <= 7) {
                    $weekdays[$w] = true;
                }
            }
            if ($weekdays === []) {
                continue;
            }
            $createdDay = substr((string)$sc['created_at'], 0, 10);
            $effFrom = (string)($sc['valid_from'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effFrom)) {
                $effFrom = $createdDay;
            }
            $effUntil = (string)($sc['valid_until'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effUntil)) {
                $effUntil = '';
            }
            foreach ($periods as $p) {
                $from = max($effFrom, $p['start']);
                $to = min($p['end'], $today);
                if ($startDate !== '') {
                    $from = max($from, $startDate);
                }
                if ($endDate !== '') {
                    $to = min($to, $endDate);
                }
                if ($effUntil !== '') {
                    $to = min($to, $effUntil);
                }
                if ($to < $from) {
                    continue;
                }
                foreach (array_keys($weekdays) as $w) {
                    $planned[$p['key']] += self::countWeekdayInRange($from, $to, $w);
                }
            }
        }

        // ---- 汇总产出 ----
        $totals = ['planned' => 0.0, 'actual' => 0.0];
        $out = [];
        foreach ($periods as $p) {
            $actual = 0.0;
            $ps = $startDate !== '' ? max($p['start'], $startDate) : $p['start'];
            $pe = min($p['end'], $today);
            if ($endDate !== '') {
                $pe = min($pe, $endDate);
            }
            foreach ($actualByDay as $day => $h) {
                if ($day >= $ps && $day <= $pe) {
                    $actual += $h;
                }
            }
            $plannedN = (float)$planned[$p['key']];
            $totals['planned'] += $plannedN;
            $totals['actual'] += $actual;
            $out[] = [
                'key' => $p['key'],
                'label' => $p['label'],
                'planned' => $plannedN,
                'actual' => $actual,
                'rate' => $plannedN > 0 ? round($actual / $plannedN * 100, 1) : null,
            ];
        }
        return ['unit' => $unit, 'periods' => $out, 'totals' => $totals];
    }

    /** 区间 [from,to] 内星期几（ISO 1-7，周一起）出现的天数 */
    private static function countWeekdayInRange(string $from, string $to, int $weekday): float
    {
        $fromTs = strtotime($from);
        $toTs = strtotime($to);
        if ($fromTs === false || $toTs === false || $toTs < $fromTs) {
            return 0.0;
        }
        $fromW = (int)date('N', $fromTs);
        $offset = ($weekday - $fromW + 7) % 7;
        $first = $fromTs + $offset * 86400;
        if ($first > $toTs) {
            return 0.0;
        }
        return (float)(intdiv($toTs - $first, 7 * 86400) + 1);
    }
}
