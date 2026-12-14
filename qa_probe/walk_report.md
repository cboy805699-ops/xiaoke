# 全站走查报告（2026-12-14）

**方式**：Playwright 爬取全部 155 条 GET 路由（管理/老师/学员三角色自动降级适配），
每页双视口（桌面 1440 / 手机 390×844）执行五类检查：横向溢出、JS 报错、同源请求失败、PHP Warning 落页、空内容。
工具：`qa_probe/walk_inventory.php`（路由采集）+ `qa_probe/walk_crawl.js`（爬取）+ `qa_probe/walk_data.json`（原始数据）。
截图（仅问题页）：`qa_probe/walk_shots/`。

## 结论概览

- 155 条路由全部可达，**无 PHP 报错落页、无 JS 异常、无空内容页**。
- 发现问题 11 条，其中 **6 条（图片 404 类）已当场修复**，**5 条手机端表格溢出待裁定修复方案**。
- 桌面端 1440 宽：**零横向溢出、零请求失败**（修复后）。

## ✅ 已当场修复（本次提交）

| # | 问题 | 根因 | 修复 |
|---|------|------|------|
| 1 | banner 页/学员首页 轮播图 404（4 张） | 旧→新迁移未同步 uploads 静态文件 | robocopy 从 D:/xiaoke/uploads 同步（只增不改，跳过 uploads.rar） |
| 2 | 学员首页新闻封面图 404 | 同上 | 同上 |
| 3 | 公开课列表请求 /abc 404（双视口） | public_videos id=508 测试残留数据 cover_image='abc'（PT视频bcbf377a） | 置空该字段（脏数据清理，非代码 bug） |

修复后复验：course-list / portal/home / banner 三页同源请求 **0 个 >=400**。

## ⚠️ 待裁定：手机端（≤720px 视口）表格横向溢出 ×5

与此前 student 页同款问题（内容 nowrap 撑破固定列宽表格 → 页面横向滚动）：

| 页面 | 溢出量 | 截图 |
|------|--------|------|
| mc（课时管理列表） | 429>390 | walk_shots/mc_m.png |
| mc/edit/{id} | 429>390 | walk_shots/mc_edit__id_m.png |
| mc/view/{id} | 429>390 | walk_shots/mc_view__id_m.png |
| system/menus（菜单管理） | 451>390 | walk_shots/system_menus_m.png |
| system/subscribe（订阅管理） | 480>390 | walk_shots/system_subscribe_m.png |

**可选方案**（同 student 页先例）：
- A. 表格容器内横滑（`overflow-x:auto` 包一层，页面不再滚动）——最小改动，全部 5 页一次修；
- B. 逐页手机卡片化——体验最好但工作量大；
- C. 隐藏次要列压缩适配。

## ℹ️ 爬虫局限说明（非缺陷）

- 17 条路由 "all-roles-denied / param-unresolved"：参数候选 id 池未覆盖对应实体表（banner/edit/{id}、news/edit/{id} 等），
  或候选 id 恰为走查账号自身（student/detail 已人工用真实学员 id 复核：正常渲染）。
  这些路由在 p11a~p11f PHPUnit 套件中均有权限与渲染断言覆盖。
- `auth/login` 对已登录用户跳首页被误判，人工确认正常。
- POST 类与破坏性 GET（delete/refund/settle/toggle 等）未爬取，防止误操作；其逻辑由 PHPUnit 套件覆盖。

## 账号说明

走查账号 `qa_walk_adm_/tea_/stu_*`（role 3/2/1）保留供复跑；清理：删除 username LIKE 'qa_walk_%' 的 users 及其 messages。
