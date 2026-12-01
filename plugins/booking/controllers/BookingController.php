<?php
declare(strict_types=1);

namespace Plugin\booking\controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/** 预约管理：表单字段 CRUD、记录跟进、公开提交。 */
final class BookingController
{
    /** 与旧版一致的字段类型白名单 */
    private const FIELD_TYPES = ['text', 'number', 'textarea', 'select', 'radio', 'checkbox', 'date', 'file'];
    /** 需要选项列表的类型 */
    private const OPTION_TYPES = ['select', 'radio', 'checkbox'];
    /** 预约状态（与旧版 $statusOptions 一致） */
    public const STATUSES = [1 => '待处理', 2 => '已联系', 3 => '已成交', 4 => '已失效'];

    // ---------- 表单字段管理 ----------

    public function fields(Request $req): never
    {
        $rows = Db::select(
            'SELECT * FROM booking_form_fields WHERE tenant_id = ? ORDER BY sort_order ASC, id ASC',
            [TenantResolver::id()]
        );
        Response::html(view('booking::fields', ['rows' => $rows]));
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
        $field = $this->findField($id);
        if ($field === null) {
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

    public function fieldDelete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM booking_form_fields WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url());
    }

    // ---------- 预约记录跟进 ----------

    public function records(Request $req): never
    {
        $tenantId = TenantResolver::id();
        // 打开列表即全部标为已读（与旧版一致）
        Db::execute('UPDATE booking_records SET is_viewed = 1 WHERE tenant_id = ? AND is_viewed = 0', [$tenantId]);

        $status = (int)$req->query('status', 0);
        $where = 'tenant_id = ?';
        $params = [$tenantId];
        if (isset(self::STATUSES[$status])) {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        $page = max(1, (int)$req->query('page', 1));
        $perPage = 15;
        $total = (int)Db::scalar("SELECT COUNT(*) FROM booking_records WHERE {$where}", $params);
        $rows = Db::select(
            "SELECT * FROM booking_records WHERE {$where} ORDER BY created_at DESC LIMIT "
            . (($page - 1) * $perPage) . ", {$perPage}",
            $params
        );
        // form_data 的 key 是 field_name，映射成中文 label 展示
        $fieldMap = [];
        foreach (Db::select('SELECT field_name, field_label FROM booking_form_fields WHERE tenant_id = ?', [$tenantId]) as $f) {
            $fieldMap[$f['field_name']] = $f['field_label'];
        }
        Response::html(view('booking::records', [
            'rows' => $rows,
            'fieldMap' => $fieldMap,
            'status' => $status,
            'page' => $page,
            'pages' => (int)ceil($total / $perPage),
        ]));
    }

    public function recordStatus(Request $req, string $id): never
    {
        $tenantId = TenantResolver::id();
        $newStatus = (int)$req->input('new_status', 0);
        if (!isset(self::STATUSES[$newStatus])) {
            Response::redirect($this->url('/records'));
        }
        Db::update(
            'booking_records',
            ['status' => $newStatus, 'remark' => trim((string)$req->input('remark', ''))],
            'id = ? AND tenant_id = ?',
            [(int)$id, $tenantId]
        );
        Response::redirect($this->url('/records'));
    }

    public function recordDelete(Request $req, string $id): never
    {
        Db::execute('DELETE FROM booking_records WHERE id = ? AND tenant_id = ?', [(int)$id, TenantResolver::id()]);
        Response::redirect($this->url('/records'));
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
        if ($fields === []) {
            Response::notFound('预约未开启');
        }
        $formData = [];
        $errors = [];
        foreach ($fields as $field) {
            $raw = $req->input($field['field_name'], '');
            // checkbox 多选提交为数组，其余为标量；未勾选时 key 不存在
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
        if ($fieldName === '' || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $fieldName)) {
            $errors[] = '字段名必须为英文字母/数字/下划线，且以字母开头';
        }
        if ($fieldLabel === '') {
            $errors[] = '显示名称不能为空';
        }
        if (!in_array($fieldType, self::FIELD_TYPES, true)) {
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
            'options' => $options,
            'is_required' => (int)$req->input('is_required', 0) === 1 ? 1 : 0,
            'sort_order' => max(0, (int)$req->input('sort_order', 0)),
            'status' => (int)$req->input('status', 1) === 0 ? 0 : 1,
        ];
        if ($field === null) {
            $data['tenant_id'] = TenantResolver::id();
            Db::insert('booking_form_fields', $data);
        } else {
            Db::update('booking_form_fields', $data, 'id = ? AND tenant_id = ?', [(int)$field['id'], TenantResolver::id()]);
        }
        Response::redirect($this->url());
    }

    private function renderSubmit(?array $fields, array $formData, array $errors): never
    {
        if ($fields === null) {
            $fields = Db::select(
                'SELECT * FROM booking_form_fields WHERE tenant_id = ? AND status = 1 ORDER BY sort_order ASC, id ASC',
                [TenantResolver::id()]
            );
        }
        if ($fields === []) {
            Response::notFound('预约未开启');
        }
        Response::html(view('booking::submit', ['fields' => $fields, 'formData' => $formData, 'errors' => $errors]));
    }

    private function url(string $path = ''): string
    {
        return TenantResolver::url('/booking' . ($path !== '' ? '/' . $path : ''));
    }
}
