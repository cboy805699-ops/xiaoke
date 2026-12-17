<?php
declare(strict_types=1);

namespace Plugin\system\controllers;

use App\Auth\Session;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;
use Plugin\portal\PortalPlugin;
use Plugin\system\SystemService as S;
use Plugin\system\OpsReportService;
use Plugin\system\LeadService;
use Plugin\system\TeacherEfficiencyService;
use Plugin\student\StudentHourService;

/** 系统设置与杂项（P11f，迁移自旧 pages/ G 域 14 action）。 */
final class SystemController
{
    private function url(string $path, array $params = []): string
    {
        return TenantResolver::url('system/' . $path, $params);
    }

    private function flash(): ?array
    {
        return StudentHourService::flashGet();
    }

    private function view(string $name, array $__vars = []): never
    {
        // 参数不可叫 $data：模板键 'data' 会被 EXTR_SKIP 跳过（订阅/校区页曾因此中途致命错误）
        extract($__vars, EXTR_SKIP);
        require __DIR__ . '/../views/' . $name . '.php';
        exit;
    }

    // ================= 系统设置 =================

    public function settings(Request $req): never
    {
        if ($req->isPost()) {
            $error = S::saveSettings(
                trim((string)$req->input('site_name', '')),
                trim((string)$req->input('footer_copyright', '')),
                !empty($req->input('remove_logo')),
                $_FILES['site_logo'] ?? []
            );
            // 黑D：小程序 H5 地址（留空回落站点默认）
            if ($error === '') {
                $error = S::saveMpH5BaseUrl(trim((string)$req->input('mp_h5_base_url', '')));
            }
            // 历史迁移截止日：该日（含）前充值从经营口径排除，留空不排除
            if ($error === '') {
                $error = S::saveMigrationCutoff(trim((string)$req->input('migration_cutoff', '')));
            }
            if ($error !== '') {
                StudentHourService::flashSet('error', $error);
            } else {
                StudentHourService::flashSet('success', '设置已更新');
            }
            Response::redirect($this->url('settings'));
        }
        $this->view('settings', ['info' => S::siteInfo(), 'flash' => $this->flash(), 'migration_cutoff' => S::migrationCutoff()]);
    }

    /** 二维码图片端点：失败 302 到公共二维码服务（旧口径） */
    public function qr(Request $req): never
    {
        $type = strtolower(trim((string)$req->query('type', 'login')));
        $size = max(80, min(512, (int)$req->query('size', $type === 'mp' ? 280 : 200)));
        $png = S::qrPng($type === 'mp' ? 'mp' : 'login', $size);
        if ($png === '') {
            Response::redirect(S::qrFallbackUrl($size));
        }
        http_response_code(200);
        header('Content-Type: image/png');
        header('Cache-Control: private, max-age=3600');
        header('Content-Length: ' . strlen($png));
        echo $png;
        exit;
    }

    // ================= DF-006 上传设置指路存根 =================

    /** 旧 pages/upload_settings.php:1-30：机构端已取消上传设置，指路平台后台（无表单、无写操作）。 */
    public function uploadSettings(Request $req): never
    {
        $this->view('upload_settings');
    }

    // ================= 菜单管理 =================

    public function menus(Request $req): never
    {
        $tab = (string)$req->input('tab', 'student');
        $tab = $tab === 'admin' ? 'admin' : 'student';
        $error = '';
        if ($req->isPost()) {
            $action = (string)$req->input('action', '');
            $error = S::menuAction($action, $req->post);
            if ($error !== '') {
                StudentHourService::flashSet('error', $error);
            } else {
                $msg = S::menuSuccessMessage($action);
                if ($msg !== '') {
                    StudentHourService::flashSet('success', $msg);
                }
            }
            Response::redirect($this->url('menus', ['tab' => (string)($req->input('post_tab', $tab))]));
        }
        $roleType = $tab === 'admin' ? 2 : 1;
        // 链接列展示前台实际打开的新路由，数据库仍保留旧 action 键（新旧双系统共用 menus 表）。
        // 显式传 $roleType，避免菜单管理页在管理员登录态下把学员端 course_list 显示成管理端 course。
        $menus = S::menus($roleType);
        foreach ($menus as &$m) {
            $m['route'] = PortalPlugin::menuUrl((string)($m['url'] ?? ''), $roleType);
        }
        unset($m);
        // 旧 getMenuLinkOptions() 返回「分组 => [旧URL => 名称]」两层结构，直接 foreach 会拿到
        // 整组数组导致空 option。这里预处理为可渲染形态；显示统一走新路由，底层 value 保留旧键
        // （新旧双系统共用 menus 表，旧程序仍按 action 键读取）。
        $options = [];
        foreach (S::menuOptions($roleType) as $group => $items) {
            $groupItems = [];
            if (is_array($items)) {
                foreach ($items as $optUrl => $optName) {
                    $groupItems[] = [
                        'value' => (string)$optUrl,
                        'route' => PortalPlugin::menuUrl((string)$optUrl, $roleType),
                        'name' => (string)$optName,
                    ];
                }
            } else {
                $groupItems[] = [
                    'value' => (string)$items,
                    'route' => PortalPlugin::menuUrl((string)$items, $roleType),
                    'name' => (string)$items,
                ];
            }
            $options[] = ['group' => (string)$group, 'items' => $groupItems];
        }
        $this->view('menus', [
            'tab' => $tab,
            'menus' => $menus,
            'options' => $options,
            'preview' => array_values(array_filter($menus, static fn($m) => !empty($m['is_visible']))),
            'presets' => [
                'fa-solid fa-home' => '首页', 'fa-solid fa-book' => '课程', 'fa-solid fa-comments' => '消息',
                'fa-solid fa-user' => '我的', 'fa-solid fa-list' => '列表', 'fa-solid fa-chart-bar' => '统计',
                'fa-solid fa-video' => '视频', 'fa-solid fa-calendar' => '日历', 'fa-solid fa-bell' => '通知',
                'fa-solid fa-gear' => '设置', 'fa-solid fa-phone' => '电话', 'fa-solid fa-coins' => '钱',
                'fa-solid fa-users' => '群组', 'fa-solid fa-bullseye' => '目标', 'fa-solid fa-pen' => '写作',
                'fa-solid fa-music' => '音乐',
            ],
            'defaults' => S::DEFAULT_MENUS[$tab],
            'error' => $error,
            'flash' => $this->flash(),
        ]);
    }

    // ================= 教师管理 =================

    public function teachers(Request $req): never
    {
        if ($req->isPost() && (int)$req->input('delete_id', 0) > 0) {
            S::teacherDelete((int)$req->input('delete_id'));
            StudentHourService::flashSet('success', '删除成功');
            Response::redirect($this->url('teachers'));
        }
        $search = trim((string)$req->query('search', ''));
        $categoryId = (int)$req->query('category_id', -1);
        $this->view('teachers', [
            'data' => S::teachers($search, $req->page(), $categoryId),
            'search' => $search,
            'categoryId' => $categoryId,
            'categoryOptions' => \Plugin\system\CategoryService::active(),
            'categoryMap' => \Plugin\system\CategoryService::map(),
            'flash' => $this->flash(),
        ]);
    }

    public function teacherEdit(Request $req, string $id = ''): never
    {
        $teacherId = (int)$id;
        $teacher = $teacherId > 0 ? S::teacher($teacherId) : null;
        if ($teacherId > 0) {
            \Plugin\system\CampusScope::guard('users', $teacherId, '无权操作其他校区的老师');
        }
        $error = '';
        if ($req->isPost()) {
            $error = S::teacherSave($req->post, $teacherId, $teacher);
            if ($error !== '') {
                StudentHourService::flashSet('error', $error);
            } else {
                StudentHourService::flashSet('success', $teacher ? '老师信息已更新' : '老师添加成功');
            }
            Response::redirect($this->url('teachers'));
        }
        $this->view('teacher_edit', [
            'teacher' => $teacher,
            'error' => $error,
            'categoryOptions' => \Plugin\system\CategoryService::active(),
            'flash' => $this->flash(),
        ]);
    }

    // ================= 学科类别字典（2026-12-16 新功能） =================

    public function categories(Request $req): never
    {
        if ($req->isPost() && (int)$req->input('delete_id', 0) > 0) {
            $err = \Plugin\system\CategoryService::delete((int)$req->input('delete_id'));
            StudentHourService::flashSet($err !== '' ? 'error' : 'success', $err !== '' ? $err : '删除成功');
            Response::redirect($this->url('categories'));
        }
        $this->view('categories', [
            'rows' => \Plugin\system\CategoryService::all(),
            'usage' => \Plugin\system\CategoryService::usageCount(),
            'flash' => $this->flash(),
        ]);
    }

    public function categoryEdit(Request $req, string $id = ''): never
    {
        $catId = (int)$id;
        $category = $catId > 0 ? \Plugin\system\CategoryService::get($catId) : null;
        $error = '';
        if ($req->isPost()) {
            $error = \Plugin\system\CategoryService::save($req->post, $catId);
            if ($error !== '') {
                StudentHourService::flashSet('error', $error);
            } else {
                StudentHourService::flashSet('success', $category ? '类别已更新' : '类别添加成功');
            }
            Response::redirect($this->url('categories'));
        }
        $this->view('category_edit', [
            'category' => $category,
            'error' => $error,
            'flash' => $this->flash(),
        ]);
    }

    // ================= 收支统计 =================

    public function income(Request $req): never
    {
        $start = trim((string)$req->query('start_date', date('Y-m-01')));
        $end = trim((string)$req->query('end_date', date('Y-m-d')));
        $courseId = (int)$req->query('course_id', 0);
        $this->view('income', [
            'stats' => S::incomeStats($start, $end, $courseId),
            // 2026-12-16 月度/年度对比图（跟随课程筛选；日期筛选仅作用于明细区）
            'trends' => S::incomeTrends($courseId),
            // 2026-12-16 预收负债卡（运营总监评估 P0-3）：已收未消课时 × 充值加权单价
            'prepaid' => OpsReportService::prepaidLiability(),
            // 2026-12-17 阶段4 分校区对比：仅总校长（mayViewAll）返回数据，分校为空数组
            'breakdown' => OpsReportService::campusBreakdown($start, $end),
            'flash' => $this->flash(),
        ]);
    }

    /** 经营概览（2026-12-16 运营报表 P0-1）：当日简报 + 环比 + 近7日走势 */
    public function dashboard(Request $req): never
    {
        $date = trim((string)$req->query('date', date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) {
            $date = date('Y-m-d');
        }
        $this->view('dashboard', [
            'brief' => OpsReportService::dailyWithTrend($date),
            'week' => OpsReportService::lastDays($date, 7),
            'churn' => OpsReportService::churnLayers(),
            'date' => $date,
            'flash' => $this->flash(),
        ]);
    }

    // ================= 老师课耗人效（2026-12-17 运营报表 P1-5） =================

    public function teacherEfficiency(Request $req): never
    {
        if ($req->isPost()) {
            $action = (string)$req->input('action', '');
            if ($action === 'save_cycle_day') {
                $err = TeacherEfficiencyService::saveCycleDay((int)$req->input('cycle_day', 1));
                StudentHourService::flashSet($err !== '' ? 'error' : 'success', $err !== '' ? $err : '账期起始日已保存');
                Response::redirect($this->url('teacher-efficiency', ['month' => trim((string)$req->input('month', ''))]));
            }
            if ($action === 'save_cost') {
                $err = TeacherEfficiencyService::saveCost(
                    (int)$req->input('teacher_id', 0),
                    TeacherEfficiencyService::normalizeMonth(trim((string)$req->input('month', ''))),
                    (float)$req->input('cost', 0),
                    trim((string)$req->input('note', ''))
                );
                StudentHourService::flashSet($err !== '' ? 'error' : 'success', $err !== '' ? $err : '成本已登记');
                Response::redirect($this->url('teacher-efficiency', ['month' => TeacherEfficiencyService::normalizeMonth(trim((string)$req->input('month', '')))]));
            }
            if ($action === 'delete_cost') {
                $ok = TeacherEfficiencyService::deleteCost(
                    (int)$req->input('teacher_id', 0),
                    TeacherEfficiencyService::normalizeMonth(trim((string)$req->input('month', '')))
                );
                StudentHourService::flashSet(
                    $ok ? 'success' : 'error',
                    $ok ? '该账期成本已撤销，人效按未登记口径重算' : '未找到该笔成本登记（可能已撤销）'
                );
                Response::redirect($this->url('teacher-efficiency', ['month' => TeacherEfficiencyService::normalizeMonth(trim((string)$req->input('month', '')))]));
            }
        }
        $month = TeacherEfficiencyService::normalizeMonth(trim((string)$req->query('month', '')));
        $cycleDay = TeacherEfficiencyService::cycleDay();
        $this->view('teacher_efficiency', [
            'report' => TeacherEfficiencyService::report($month),
            'month' => $month,
            'cycleDay' => $cycleDay,
            'range' => TeacherEfficiencyService::monthRange($month),
            'flash' => $this->flash(),
        ]);
    }

    // ================= 招生漏斗（2026-12-17 运营报表 P1-6） =================

    public function leadFunnel(Request $req): never
    {
        $month = trim((string)$req->query('month', '__all__'));
        if ($req->isPost()) {
            $action = (string)$req->input('action', '');
            $err = match ($action) {
                'save_source' => LeadService::saveSource(trim((string)$req->input('name', '')), (int)$req->input('id', 0)),
                'delete_source' => LeadService::deleteSource((int)$req->input('delete_id', 0)),
                default => '',
            };
            if ($err !== '') {
                StudentHourService::flashSet('error', $err);
            } else {
                StudentHourService::flashSet('success', $action === 'delete_source' ? '来源已删除' : '来源已保存');
            }
            Response::redirect($this->url('lead-funnel', ['month' => $month]));
        }
        $month = $month === '__all__' ? '__all__' : LeadService::normalizeMonth($month);
        $this->view('lead_funnel', [
            'funnel' => LeadService::funnel($month === '__all__' ? '' : $month),
            'month' => $month,
            'sources' => LeadService::sources(),
            'flash' => $this->flash(),
        ]);
    }

    // ================= 订阅消息 =================

    public function subscribe(Request $req): never
    {
        if ($req->isPost() && (string)$req->input('action', '') === 'save_config') {
            S::subscribeSaveConfig($req->post);
            StudentHourService::flashSet('success', '订阅模板配置已保存');
            Response::redirect($this->url('subscribe'));
        }
        $this->view('subscribe', [
            'data' => S::subscribeData((int)$req->query('days', 7)),
            'flash' => $this->flash(),
        ]);
    }

    /** 批量补发 JSON 端点（Request 已解析 JSON body 到 post） */
    public function subscribeBatch(Request $req): never
    {
        $result = S::subscribeBatch(
            (string)$req->input('kind', ''),
            (array)$req->input('sc_ids', [])
        );
        Response::json($result, ($result['success'] ?? false) ? 200 : 400);
    }

    // ================= 校区管理 =================

    public function campus(Request $req): never
    {
        $this->view('campus', ['data' => S::campusData(), 'flash' => $this->flash()]);
    }

    public function campusEdit(Request $req, string $id = ''): never
    {
        $campusId = (int)$id;
        $error = '';
        if ($req->isPost() && isset($req->post['create_admin']) && $campusId > 0) {
            $error = S::campusCreateAdmin($req->post, $campusId, (int)Session::get('user_id', 0));
            if ($error === '') {
                StudentHourService::flashSet('success', '校区管理员已创建：' . $req->post['admin_username'] . '，初始密码 ' . $req->post['admin_password']);
            }
            Response::redirect($this->url('campus/edit', ['id' => $campusId]));
        }
        if ($req->isPost() && isset($req->post['toggle_admin']) && $campusId > 0) {
            $msg = S::campusToggleAdmin((int)($req->post['admin_user_id'] ?? 0), $campusId, (int)Session::get('user_id', 0));
            StudentHourService::flashSet(str_starts_with($msg, '已') ? 'success' : 'error', $msg);
            Response::redirect($this->url('campus/edit', ['id' => $campusId]));
        }
        if ($req->isPost()) {
            $error = S::campusSave($req->post, $campusId);
            if ($error === '') {
                StudentHourService::flashSet('success', $campusId > 0 ? '校区已更新' : '分校已创建');
            } else {
                StudentHourService::flashSet('error', $error);
            }
            Response::redirect($this->url('campus'));
        }
        $this->view('campus_edit', [
            'campus' => $campusId > 0 ? (S::campus($campusId) ?? []) : [
                'name' => '', 'code' => '', 'address' => '', 'phone' => '',
                'status' => 1, 'is_head' => 0, 'sort_order' => 10, 'class_time_max_students' => 50,
            ],
            'id' => $campusId,
            'admins' => $campusId > 0 ? S::campusAdmins($campusId) : [],
            'can_add' => $campusId <= 0 ? S::campusData()['can_add'] : true,
            'error' => $error,
            'flash' => $this->flash(),
        ]);
    }

    public function campusSwitch(Request $req): never
    {
        $campusId = (int)$req->query('id', 0);
        $return = trim((string)$req->query('return', 'index'));
        if (!preg_match('/^[a-z0-9_]+$/', $return)) {
            $return = 'index';
        }
        if (S::campusSwitch($campusId)) {
            StudentHourService::flashSet('success', $campusId <= 0
                ? '已切换为全部校区' : '已切换校区：' . S::campusLabel());
        } else {
            StudentHourService::flashSet('error', '无法切换到该校区');
        }
        Response::redirect(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=' . $return));
    }
}
