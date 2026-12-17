<?php
declare(strict_types=1);

namespace Plugin\booking\controllers;

use App\Auth\Session;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/** 预约管理：表单字段 CRUD、记录跟进、公开提交（PARITY-R1 §1 批次 D 对照旧 pages/booking_*.php）。 */
final class BookingController
{
    /** 与旧版一致的字段类型白名单（type => 中文 label，旧 booking_form_edit.php:51-60） */
    private const FIELD_TYPES = [
        'text' => '文本输入',
        'number' => '数字输入',
        'textarea' => '多行文本',
        'select' => '下拉选择',
        'radio' => '单选',
        'checkbox' => '复选',
        'date' => '日期选择',
        'file' => '文件上传',
    ];
    /** 需要选项列表的类型 */
    private const OPTION_TYPES = ['select', 'radio', 'checkbox'];
    /** 预约状态（与旧版 $statusOptions 一致） */
    public const STATUSES = [1 => '待处理', 2 => '已联系', 3 => '已成交', 4 => '已失效'];
    /** 记录卡展示时排除的 form_data key（旧 booking_record_list.php:101） */
    public const EXCLUDED_KEYS = ['name', 'phone', 'message', '姓名', '手机号', '手机', '电话', '备注'];

    // ---------- 表单字段管理 ----------

    public function fields(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $rows = Db::select(
            'SELECT * FROM booking_form_fields WHERE tenant_id = ? ORDER BY sort_order ASC, id ASC',
            [$tenantId]
        );
        // 最近预约记录卡（旧 booking_form_list.php:126-128：最近 5 条；多校区按校区过滤）
        $recent = Db::select(
            'SELECT * FROM booking_records WHERE tenant_id = ?' . \Plugin\system\CampusScope::and() . ' ORDER BY created_at DESC LIMIT 5',
            [$tenantId]
        );
        Response::html(view('booking::fields', ['rows' => $rows, 'recent' => $recent]));
    }

    public function fieldCreate(Request $req): never
    {
        $this->fieldForm(null, $req, []);
    }

    public function fieldStore(Request $req): never
    {
        $this->fieldSave(null, $req);
    }

    public function fieldEdit(Request $req, string $id): never
    {
        // ACTION_MAP（booking_form_edit→booking/fields/edit/{id}）在旧版「创建」入口（无 id）下
        // 会得到字面 {id}/0：等价旧版 booking_form_edit?id=0 走创建，不 404（同批次 C copybook_edit 先例）
        $field = (int)$id > 0 ? $this->findField($id) : null;
        if ((int)$id > 0 && $field === null) {
            Response::notFound('字段不存在');
        }
        $this->fieldForm($field, $req, []);
    }

    public function fieldUpdate(Request $req, string $id): never
    {
        $field = $this->findField($id);
        if ($field === null) {
            Response::notFound('字段不存在');
        }
        $this->fieldSave($field, $req);
    }

    /** 行内启停（旧 booking_form_list.php:16-23：POST toggle，无 flash 直接 redirect） */
    public function fieldToggle(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $row = Db::first(
            'SELECT status FROM booking_form_fields WHERE id = ? AND tenant_id = ?',
            [(int)$id, $tenantId]
        );
        if ($row !== null) {
            $status = (int)$req->input('status', -1);
            if (!in_array($status, [0, 1], true)) {
                $status = (int)$row['status'] === 1 ? 0 : 1;
            }
            Db::update('booking_form_fields', ['status' => $status], 'id = ? AND tenant_id = ?', [(int)$id, $tenantId]);
        }
        Response::redirect($this->url());
    }

    /** 批量保存排序（旧 booking_form_list.php:25-31：sort[id] 逐行更新 + flash「排序已保存」） */
    public function fieldSort(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $sorts = (array)$req->input('sort', []);
        foreach ($sorts as $id => $sort) {
            $fieldId = (int)$id;
            if ($fieldId <= 0) {
                continue;
            }
            Db::update(
                'booking_form_fields',
                ['sort_order' => max(0, (int)$sort)],
                'id = ? AND tenant_id = ?',
                [$fieldId, $tenantId]
            );
        }
        // 旧版 setFlashMessage('success', '排序已保存')，同 session 键
        Session::set('flash', ['type' => 'success', 'message' => '排序已保存']);
        Response::redirect($this->url());
    }

    public function fieldDelete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM booking_form_fields WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        // 旧版 delete 走 POST + setFlashMessage('success', '删除成功')
        Session::set('flash', ['type' => 'success', 'message' => '删除成功']);
        Response::redirect($this->url());
    }

    // ---------- 预约记录跟进 ----------

    public function records(Request $req): never
    {
        $tenantId = TenantResolver::id();
        // 打开列表即全部标为已读（与旧版一致）
        Db::execute('UPDATE booking_records SET is_viewed = 1 WHERE tenant_id = ? AND is_viewed = 0', [$tenantId]);

        $status = (int)$req->query('status', 0);
        $where = 'tenant_id = ?' . \Plugin\system\CampusScope::and();
        $params = [$tenantId];
        if (isset(self::STATUSES[$status])) {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        $page = $req->page();
        $perPage = 20; // 旧版 20/页（booking_record_list.php:14）
        $total = (int)Db::scalar("SELECT COUNT(*) FROM booking_records WHERE {$where}", $params);
        $rows = Db::select(
            "SELECT * FROM booking_records WHERE {$where} ORDER BY created_at DESC LIMIT "
            . (($page - 1) * $perPage) . ", {$perPage}",
            $params
        );
        Response::html(view('booking::records', [
            'rows' => $rows,
            'status' => $status,
            'page' => $page,
            'pages' => (int)ceil($total / $perPage),
        ]));
    }

    public function recordStatus(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $newStatus = (int)$req->input('new_status', 0);
        // 旧版 redirect 回带 status 筛选的列表（booking_record_list.php:47）
        $back = $this->url('records');
        $filter = (int)$req->input('status', 0);
        if (isset(self::STATUSES[$filter]) && $filter > 0) {
            $back .= '?status=' . $filter;
        }
        if (!isset(self::STATUSES[$newStatus])) {
            Response::redirect($back);
        }
        // 多校区（阶段5）：分校校长仅可跟进本校预约记录
        \Plugin\system\CampusScope::guard('booking_records', (int)$id);
        Db::update(
            'booking_records',
            ['status' => $newStatus, 'remark' => trim((string)$req->input('remark', ''))],
            'id = ? AND tenant_id = ?',
            [(int)$id, $tenantId]
        );
        // 旧版 setFlashMessage('success', '状态已更新')
        Session::set('flash', ['type' => 'success', 'message' => '状态已更新']);
        Response::redirect($back);
    }

    public function recordDelete(Request $req, string $id): never
    {
        // 多校区（阶段5）：分校校长仅可删除本校预约记录
        \Plugin\system\CampusScope::guard('booking_records', (int)$id);
        Db::execute('DELETE FROM booking_records WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url('records'));
    }

    // ---------- 公开提交页 ----------

    public function submitForm(Request $req): never
    {
        $this->renderSubmit(null, [], []);
    }

    public function submit(Request $req): never
    {
        $tenantId = TenantResolver::id();
        $fields = Db::select(
            'SELECT * FROM booking_form_fields WHERE tenant_id = ? AND status = 1 ORDER BY sort_order ASC, id ASC',
            [$tenantId]
        );
        // 旧版 POST：无字段时循环为空 → 照常插入空 form_data 记录并显示成功页（booking_submit.php:31-35）
        $formData = [];
        $errors = [];
        foreach ($fields as $field) {
            $raw = $req->input($field['field_name'], '');
            // checkbox 多选提交为数组，其余为标量；未勾选时 key 不存在（新版增量支持）
            if (is_array($raw)) {
                $value = implode('，', array_filter(array_map('trim', $raw)));
            } else {
                $value = trim((string)$raw);
            }
            if ((int)$field['is_required'] === 1 && $value === '') {
                $errors[] = '请填写' . $field['field_label'];
                continue;
            }
            $formData[$field['field_name']] = $value;
        }
        if ($errors !== []) {
            $this->renderSubmit($fields, $formData, $errors);
        }
        Db::insert('booking_records', [
            'form_data' => json_encode($formData, JSON_UNESCAPED_UNICODE),
            'status' => 1,
            'is_viewed' => 0,
            'tenant_id' => $tenantId,
            // 多校区（阶段5 写入侧）：公开提交页无登录态，统一落本租户总校（分校专属表单属二期）
            'campus_id' => \Plugin\system\CampusScope::writeCampus(),
        ]);
        Response::html(view('booking::success', []));
    }

    // ---------- 私有方法 ----------

    private function findField(string $id): ?array
    {
        return Db::first('SELECT * FROM booking_form_fields WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
    }

    private function fieldForm(?array $field, Request $req, array $errors): never
    {
        Response::html(view('booking::field_form', [
            'field' => $field,
            'errors' => $errors,
            'types' => self::FIELD_TYPES,
            'optionTypes' => self::OPTION_TYPES,
            'values' => [
                'field_name' => (string)$req->input('field_name', $field['field_name'] ?? ''),
                'field_label' => (string)$req->input('field_label', $field['field_label'] ?? ''),
                'field_type' => (string)$req->input('field_type', $field['field_type'] ?? 'text'),
                'options' => (string)$req->input('options', $field['options'] ?? ''),
                'is_required' => (int)$req->input('is_required', (int)($field['is_required'] ?? 0)),
                'sort_order' => (int)$req->input('sort_order', (int)($field['sort_order'] ?? 0)),
                'status' => (int)$req->input('status', (int)($field['status'] ?? 1)),
            ],
            'action' => $this->url($field === null ? 'fields/create' : 'fields/edit/' . $field['id']),
        ]));
    }

    private function fieldSave(?array $field, Request $req): never
    {
        $v = static fn(string $key) => trim((string)$req->input($key, ''));
        $errors = [];
        $fieldName = $v('field_name');
        $fieldLabel = $v('field_label');
        $fieldType = $v('field_type');
        // 旧版单条报错文案（booking_form_edit.php:26）；name 正则与选项必填为新版增量校验（保留，验收单标注）
        if ($fieldName === '' || $fieldLabel === '') {
            $errors[] = '请填写字段名称和标签';
        } elseif (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $fieldName)) {
            $errors[] = '字段名必须为英文字母/数字/下划线，且以字母开头';
        }
        // F11：落库前超长校验（field_name varchar(50) / field_label varchar(100)）
        if ($fieldName !== '' && ($err = \App\Core\Validate::maxLen($fieldName, 50, '字段名称'))) {
            $errors[] = $err;
        }
        if ($fieldLabel !== '' && ($err = \App\Core\Validate::maxLen($fieldLabel, 100, '字段标签'))) {
            $errors[] = $err;
        }
        if ($fieldType !== '' && !array_key_exists($fieldType, self::FIELD_TYPES)) {
            $errors[] = '字段类型不合法';
        }
        $options = in_array($fieldType, self::OPTION_TYPES, true) ? $v('options') : null;
        if (in_array($fieldType, self::OPTION_TYPES, true) && ($options === null || $options === '')) {
            $errors[] = '该字段类型需要填写选项（每行一个）';
        }
        if ($errors !== []) {
            $this->fieldForm($field, $req, $errors);
        }
        $data = [
            'field_name' => $fieldName,
            'field_label' => $fieldLabel,
            'field_type' => $fieldType,
            // 旧版：仅选项类类型落 options，其余置 null（booking_form_edit.php:33）
            'options' => $options,
            'is_required' => (int)$req->input('is_required', 0) === 1 ? 1 : 0,
            'sort_order' => max(0, (int)$req->input('sort_order', 0)),
            'status' => (int)$req->input('status', 1) === 0 ? 0 : 1,
        ];
        if ($field === null) {
            $data['tenant_id'] = TenantResolver::id();
            Db::insert('booking_form_fields', $data);
            Session::set('flash', ['type' => 'success', 'message' => '添加成功']);
        } else {
            Db::update('booking_form_fields', $data, 'id = ? AND tenant_id = ?', [(int)$field['id'], TenantResolver::id()]);
            Session::set('flash', ['type' => 'success', 'message' => '更新成功']);
        }
        Response::redirect($this->url());
    }

    private function renderSubmit(?array $fields, array $formData, array $errors): never
    {
        $tenantId = TenantResolver::id();
        if ($fields === null) {
            $fields = Db::select(
                'SELECT * FROM booking_form_fields WHERE tenant_id = ? AND status = 1 ORDER BY sort_order ASC, id ASC',
                [$tenantId]
            );
        }
        // 「课程/意向课程」特例选项：status=1 课程名（旧 booking_submit.php:11-13、94-110）
        $courses = Db::select(
            'SELECT name FROM courses WHERE tenant_id = ? AND status = 1 ORDER BY id DESC',
            [$tenantId]
        );
        // 空态：旧版为页内空态卡「预约功能暂未开放」（booking_submit.php:126-132），非 404
        Response::html(view('booking::submit', [
            'fields' => $fields,
            'formData' => $formData,
            'errors' => $errors,
            'courses' => array_column($courses, 'name'),
        ]));
    }

    /**
     * 等价旧 normalizeBookingFormData（语义见 PARITY-R1 §1.3）：
     * 兼容 booking_submit 的 {name,phone,...} 与 register 试听预约的 [{label,value}] 两种存储。
     */
    public static function normalizeFormData(?string $raw): array
    {
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            return [];
        }
        if (array_is_list($data)) {
            $map = [];
            foreach ($data as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $key = (string)($item['label'] ?? $item['key'] ?? $item['name'] ?? '');
                if ($key === '') {
                    continue;
                }
                $value = $item['value'] ?? '';
                $map[$key] = is_scalar($value) ? (string)$value : '';
            }
            return $map;
        }
        return $data;
    }

    /** 记录卡状态徽标语义（旧 booking_record_list.php:90-95） */
    public static function statusBadgeClass(int $status): string
    {
        return match ($status) {
            1 => 'xk-tag-warning',
            2 => 'xk-tag-info',
            3 => 'xk-tag-success',
            default => 'xk-tag-muted',
        };
    }

    private function url(string $path = ''): string
    {
        return TenantResolver::url('/booking' . ($path !== '' ? '/' . $path : ''));
    }
}
