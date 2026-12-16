<?php
/** 微信访客/绑定移除验证：宫格入口、学员列表下拉、路由 404（2026-12-16 用户决策） */
require_once __DIR__ . '/bb_r2_lib.php';
$BB_FAILS = 0;

$adm = bb_mkuser('wxrm', 3);
$a = bb_login($adm['username']);

// 1) 管理后台宫格：两项入口消失
[$code, $html] = bb_http($a['jar'], BB_BASE . '/v2.php?_r=portal%2Fadmin-home&tenant=' . 'demo');
bb_check($code === 200, '管理后台宫格页 200');
bb_check(!str_contains($html, '微信访客'), '宫格无「微信访客」入口');
bb_check(!str_contains($html, '微信绑定'), '宫格无「微信绑定」入口');
bb_check(str_contains($html, '学生列表') && str_contains($html, '课程管理'), '宫格其余项保留（学生列表/课程管理）');

// 2) 学员列表：会员管理下拉不再有微信项
[$code, $html] = bb_http($a['jar'], BB_BASE . '/v2.php?_r=student&tenant=' . 'demo');
bb_check($code === 200, '学员列表页 200');
bb_check(!str_contains($html, '微信访客'), '学员列表下拉无「微信访客」');
bb_check(!str_contains($html, '绑定审核'), '学员列表下拉无「绑定审核」');
bb_check(str_contains($html, '回收站'), '学员列表下拉保留「回收站」');

// 3) 路由已移除 → 404
foreach (['student/wx-bind', 'student/wx-guests'] as $path) {
    [$code] = bb_http($a['jar'], BB_BASE . '/v2.php?_r=' . rawurlencode($path) . '&tenant=' . 'demo');
    bb_check($code === 404, 'GET ' . $path . ' 应 404（模块已移除）');
}

// 4) 核心微信能力保留（小程序登录页/微信支付配置入口仍可访问）
[$code] = bb_http($a['jar'], BB_BASE . '/v2.php?_r=portal%2Fhome&tenant=' . 'demo');
bb_check($code === 200, '小程序 H5 落地首页 portal/home 保留（200）');
[$code] = bb_http($a['jar'], BB_BASE . '/v2.php?_r=system%2Fsettings&tenant=' . 'demo');
bb_check($code === 200, '系统设置页保留（含小程序 H5 地址配置，200）');

bb_summary('微信访客/绑定移除验证');
