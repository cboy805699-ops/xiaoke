<?php
declare(strict_types=1);

namespace Plugin\course\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\course\CourseRecordService;
use Plugin\course\CourseStudentService;

/** 课程管理：列表 / 新增 / 编辑 / 删除（有关联学员时改为下架）。 */
final class CourseController
{
    private function url(string $path = ''): string
    {
        return TenantResolver::url('course' . ($path === '' ? '' : '/' . $path));
    }

    public function index(Request $req): never
    {
        $tenantId = TenantResolver::id();
        // 2026-12-16 类别筛选：-1=全部；0=未分类；>0=指定类别
        $categoryId = (int)$req->query('category_id', -1);
        $catWhere = $categoryId >= 0 ? ' AND c.category_id = ' . $categoryId : '';
        $rows = Db::select(
            "SELECT c.*, u.real_name AS teacher_name,
                    COALESCE(sc.student_count, 0) AS student_count
             FROM courses c
             LEFT JOIN users u ON u.id = c.teacher_id
             LEFT JOIN (SELECT course_id, COUNT(*) AS student_count FROM student_courses
                        WHERE tenant_id = ? GROUP BY course_id) sc ON sc.course_id = c.id
             WHERE c.tenant_id = ?{$catWhere}
             ORDER BY c.status DESC, c.id DESC",
            [$tenantId, $tenantId]
        );
        // P11c：续费包管理（旧 course_list 页内嵌）
        // 2026-12-17 校长反馈：续费包应跟随主课程类别 —— 类别筛选时按主课程 category_id 过滤；
        // 未关联课程（course_id=0/悬空）的续费包归「未分类」。COALESCE 兼容 LEFT JOIN 未命中。
        $pkgWhere = '';
        $pkgParams = [$tenantId];
        if ($categoryId >= 0) {
            $pkgWhere = ' AND COALESCE(c.category_id, 0) = ?';
            $pkgParams[] = $categoryId;
        }
        $packages = Db::select(
            'SELECT rp.*, c.name AS course_name FROM renewal_packages rp
             LEFT JOIN courses c ON rp.course_id = c.id
             WHERE rp.tenant_id = ?' . $pkgWhere . '
             ORDER BY rp.id DESC',
            $pkgParams
        );
        Response::html(view('course::list', [
            'rows' => $rows,
            'packages' => $packages,
            'categoryId' => $categoryId,
            'categoryOptions' => \Plugin\system\CategoryService::active(),
            'categoryMap' => \Plugin\system\CategoryService::map(),
            // 2026-12-17 一课多师：course_id => 协讲老师名数组
            'coTeacherMap' => \Plugin\course\CourseTeacherService::mapByCourse(array_column($rows, 'id')),
        ]));
    }

    public function create(Request $req): never
    {
        $this->form(null, $req, []);
    }

    public function store(Request $req): never
    {
        $this->save(null, $req);
    }

    public function edit(Request $req, string $id): never
    {
        // ACTION_MAP（course_edit→course/edit/{id}）在旧版「添加课程」入口（无 id）下
        // 会得到字面 {id}/0：等价旧版 course_edit?id=0 走创建，不 404（DF-005 批次 A 终验补记，同 copybook_edit 先例）
        $course = (int)$id > 0 ? $this->find($id) : null;
        if ((int)$id > 0 && $course === null) {
            Response::notFound('课程不存在');
        }
        $this->form($course, $req, []);
    }

    public function update(Request $req, string $id): never
    {
        $course = $this->find($id);
        if ($course === null) {
            Response::notFound('课程不存在');
        }
        $this->save($course, $req);
    }

    /** 与旧版一致：有学员购买的课程只下架，不物理删除 */
    public function delete(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $course = $this->find($id);
        if ($course === null) {
            Response::notFound('课程不存在');
        }
        $count = (int)Db::scalar(
            'SELECT COUNT(*) FROM student_courses WHERE course_id = ? AND tenant_id = ?',
            [(int)$id, $tenantId]
        );
        if ($count > 0) {
            Db::update('courses', ['status' => 0], 'id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        } else {
            Db::execute('DELETE FROM courses WHERE id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        }
        Response::redirect($this->url());
    }

    // ================= 续费包管理（P11c，迁移自旧 pages/renewal_package_edit.php / renewal_package_delete.php） =================

    /** 新增（id 为空）与编辑共用表单 */
    public function renewalEdit(Request $req, string $id = ''): never
    {
        $tenantId = TenantResolver::id();
        $pkgId = (int)$id;
        $pkg = $pkgId > 0
            ? Db::first('SELECT * FROM renewal_packages WHERE id = ?' . CourseRecordService::tenantAnd(), [$pkgId])
            : null;
        if ($pkgId > 0 && !$pkg) {
            CourseStudentService::flashSet('error', '续费包不存在或已被删除');
            Response::redirect($this->url());
        }

        $courses = Db::select(
            'SELECT id, name FROM courses WHERE status = 1' . CourseRecordService::tenantAnd() . ' ORDER BY name'
        );

        $error = '';
        if ($req->isPost()) {
            $name = trim((string)$req->input('name', ''));
            $courseId = (int)$req->input('course_id', 0);
            $lessons = (int)$req->input('lessons', 0);
            $price = (float)$req->input('price', 0);
            $status = (int)$req->input('status', 1);

            if ($name === '') {
                $error = '请输入续费包名称';
            } elseif ($courseId <= 0) {
                $error = '请选择关联课程';
            } elseif ($lessons <= 0) {
                $error = '请输入有效的课时数';
            } elseif ($price <= 0) {
                $error = '请输入有效的价格';
            } else {
                $values = [
                    'name' => $name,
                    'course_id' => $courseId,
                    'lessons' => $lessons,
                    'price' => $price,
                    'status' => $status,
                ];
                if ($pkgId > 0) {
                    Db::update('renewal_packages', $values, 'id = ?', [$pkgId]);
                    CourseStudentService::flashSet('success', '续费包已更新');
                } else {
                    Db::insert('renewal_packages', $values + ['tenant_id' => $tenantId]);
                    CourseStudentService::flashSet('success', '续费包已添加');
                }
                Response::redirect($this->url());
            }
        }

        Response::html(view('course::renewal_edit', [
            'pkg' => $pkg,
            'courses' => $courses,
            'error' => $error,
            'actionUrl' => $this->url($pkgId > 0 ? 'renewal/edit/' . $pkgId : 'renewal/edit'),
            'listUrl' => $this->url(),
        ]));
    }

    /** 与旧版一致直接物理删除（决策 C2：入口改 POST，防误触） */
    public function renewalDelete(Request $req, string $id): never
    {
        $pkgId = (int)$id;
        if ($pkgId <= 0) {
            CourseStudentService::flashSet('error', '参数错误');
            Response::redirect($this->url());
        }
        $pkg = Db::first('SELECT * FROM renewal_packages WHERE id = ?' . CourseRecordService::tenantAnd(), [$pkgId]);
        if (!$pkg) {
            CourseStudentService::flashSet('error', '续费包不存在或已被删除');
            Response::redirect($this->url());
        }
        Db::execute('DELETE FROM renewal_packages WHERE id = ?' . CourseRecordService::tenantAnd(''), [$pkgId]);
        CourseStudentService::flashSet('success', '续费包已删除');
        Response::redirect($this->url());
    }

    private function find(string $id): ?array
    {
        return Db::first('SELECT * FROM courses WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
    }

    private function form(?array $course, Request $req, array $errors): never
    {
        $old = static fn(string $key, mixed $default = '') => (string)$req->input($key, $course[$key] ?? $default);
        // 2026-12-17 一课多师 v2（单一授课老师勾选组）：回显 = 主讲 ∪ 协讲；校验失败回显本次勾选
        $teacherAllIds = $course !== null
            ? array_values(array_merge(
                array_filter([(int)($course['teacher_id'] ?? 0)]),
                array_map(static fn ($r) => (int)$r['id'], \Plugin\course\CourseTeacherService::coTeachers((int)$course['id']))
            ))
            : array_map('intval', (array)$req->input('teacher_ids', []));
        // 2026-12-17 校长规则：课程归属类别后，授课老师候选只显示同类别老师；
        // 未分类课程不限制（显示全部）；已在课程上的老师（历史/换类别）强制保留显示，避免保存即丢。
        $courseCat = ($course !== null ? (int)($course['category_id'] ?? 0) : (int)$req->input('category_id', 0));
        $selIds = array_values(array_unique(array_filter(array_map('intval', $teacherAllIds))));
        $teacherSql = 'SELECT id, real_name FROM users WHERE role = 2 AND status = 1 AND tenant_id = ?';
        $teacherParams = [TenantResolver::id()];
        if ($courseCat > 0) {
            if ($selIds !== []) {
                $in = implode(',', array_fill(0, count($selIds), '?'));
                $teacherSql .= " AND (category_id = ? OR id IN ($in))";
                $teacherParams[] = $courseCat;
                array_push($teacherParams, ...$selIds);
            } else {
                $teacherSql .= ' AND category_id = ?';
                $teacherParams[] = $courseCat;
            }
        }
        $teacherSql .= ' ORDER BY real_name';
        Response::html(view('course::form', [
            'course'  => $course,
            'errors'  => $errors,
            'values'  => [
                'name'                 => $old('name'),
                'description'          => $old('description'),
                // 2026-12-17 金额整数化：回显一律取整（DB decimal 历史值如 100.00 显示为 100）
                'price'                => (string)(int)round((float)$old('price', '0')),
                'package_price'        => (string)(int)round((float)$old('package_price', '0')),
                'duration'             => $old('duration', '45'),
                'total_lessons'        => $old('total_lessons', '0'),
                'course_type'          => (int)$req->input('course_type', $course['course_type'] ?? 1),
                'teacher_id'           => (int)$req->input('teacher_id', $course['teacher_id'] ?? 0),
                'category_id'          => (int)$req->input('category_id', $course['category_id'] ?? 0),
                'commission_per_lesson'=> (string)(int)round((float)$old('commission_per_lesson', '0')),
                'status'               => (int)$req->input('status', $course['status'] ?? 1),
            ],
            'teachers' => Db::select($teacherSql, $teacherParams),
            // 2026-12-17 一课多师 v2（单一授课老师勾选组）：回显 = 主讲 ∪ 协讲；校验失败回显本次勾选
            // 2026-12-17 一课多师 v2（单一授课老师勾选组）：回显 = 主讲 ∪ 协讲；校验失败回显本次勾选
            'teacherAllIds' => $teacherAllIds,
            // 2026-12-17 老师级提成：编辑时已设名单回显；校验失败回显本次提交（金额整数化）
            'teacherRates' => $course !== null && $errors === []
                ? array_map(static fn ($v) => (int)round((float)$v), \Plugin\course\CourseTeacherService::ratesMap((int)$course['id']))
                : array_map(static fn ($v) => (int)round((float)$v), (array)$req->input('rate', [])),
            'categoryOptions' => \Plugin\system\CategoryService::active(),
            'action' => $this->url($course === null ? 'create' : 'edit/' . $course['id']),
        ]));
    }

    private function save(?array $course, Request $req): never
    {
        $tenantId = TenantResolver::id();
        $courseType = (int)$req->input('course_type', 1);
        $price = (float)$req->input('price', 0);
        $packagePrice = (float)$req->input('package_price', 0);
        // 2026-12-16 归属类别（单选）：0=未分类；非0必须是本租户存在的类别
        $categoryId = (int)$req->input('category_id', 0);
        if ($categoryId < 0) {
            $categoryId = 0;
        }
        // 2026-12-17 一课多师 v2（校长裁定）：单一「授课老师」勾选组——
        // 主讲 = 勾选中按姓名序最前一位（仅用于默认显示/通知），其余全部进协讲关联表；
        // 未勾任何老师 = 课程无老师（teacher_id 置空，同旧版可不选）。
        $teacherIds = [];
        foreach ((array)$req->input('teacher_ids', []) as $tid) {
            $tid = (int)$tid;
            if ($tid > 0 && !in_array($tid, $teacherIds, true)) {
                $teacherIds[] = $tid;
            }
        }
        $primaryId = 0;
        if ($teacherIds !== []) {
            $in = implode(',', array_fill(0, count($teacherIds), '?'));
            foreach (
                Db::select(
                    "SELECT id FROM users WHERE role = 2 AND status = 1 AND tenant_id = ? AND id IN ($in) ORDER BY real_name",
                    array_merge([$tenantId], $teacherIds)
                ) as $row
            ) {
                if (in_array((int)$row['id'], $teacherIds, true)) {
                    $primaryId = (int)$row['id'];
                    break;
                }
            }
        }
        $values = [
            'name'                 => trim((string)$req->input('name', '')),
            'description'          => trim((string)$req->input('description', '')),
            'price'                => $courseType === 2 ? 0.0 : $price,
            'package_price'        => $courseType === 2 ? $packagePrice : 0.0,
            'duration'             => max(1, (int)$req->input('duration', 45)),
            'total_lessons'        => max(0, (int)$req->input('total_lessons', 0)),
            'course_type'          => $courseType === 2 ? 2 : 1,
            'teacher_id'           => $primaryId ?: null,
            'commission_per_lesson'=> max(0.0, (float)$req->input('commission_per_lesson', 0)),
            'status'               => (int)$req->input('status', 1) === 0 ? 0 : 1,
            'category_id'          => $categoryId,
        ];
        $errors = [];
        if ($values['name'] === '') {
            $errors[] = '课程名称不能为空';
        }
        // 2026-12-16：类别存在性校验
        if ($categoryId > 0 && \Plugin\system\CategoryService::get($categoryId) === null) {
            $errors[] = '所选类别不存在';
        }
        // F11 补点（白R3-3）：落库前超长校验（courses.name varchar(100)）
        if ($err = \App\Core\Validate::maxLen($values['name'], 100, '课程名称')) {
            $errors[] = $err;
        }
        if ($values['course_type'] === 1 && $values['price'] <= 0) {
            $errors[] = '常规课程单价必须大于 0';
        }
        if ($values['course_type'] === 2 && $values['package_price'] <= 0) {
            $errors[] = '活动课程套餐价必须大于 0';
        }
        if ($errors !== []) {
            $this->form($course, $req, $errors);
        }

        if ($course === null) {
            $newId = (int)Db::insert('courses', $values + ['tenant_id' => $tenantId]);
            // 2026-12-17 一课多师 v2：协讲 = 勾选组 − 主讲（服务层自动剔除主讲/去重）
            \Plugin\course\CourseTeacherService::saveCoTeachers($newId, $teacherIds, $primaryId);
            // 2026-12-17 老师级提成：仅勾选老师生效，留空/非法项自动忽略
            \Plugin\course\CourseTeacherService::saveRates($newId, (array)$req->input('rate', []), $teacherIds);
        } else {
            Db::update('courses', $values, 'id = ? AND tenant_id = ?', [(int)$course['id'], $tenantId]);
            \Plugin\course\CourseTeacherService::saveCoTeachers((int)$course['id'], $teacherIds, $primaryId);
            \Plugin\course\CourseTeacherService::saveRates((int)$course['id'], (array)$req->input('rate', []), $teacherIds);
        }
        Response::redirect($this->url());
    }
}
