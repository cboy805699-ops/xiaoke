<?php
/**
 * P11e 内容运营批回归：ContentAdminService + CommentService 服务层闭环 + HTTP 冒烟。
 *
 * 覆盖（等价旧 poster_bg_list/edit、campus_poster、notice_list、page_content_manage、
 * public_video_list/edit、news_comment_ajax 共 8 action）：
 *   - 海报背景：save 校验链（文案逐字）/ 显隐 / 删除（含安全删文件边界）
 *   - 海报设计：normalize / save / load round-trip（system_settings 快照恢复）
 *   - 评论：post 四拦截逐字 / list 结构 / article_react 去重与计数回更
 *   - 公开视频：save 校验链 / 分页 / toggle / 删除清文件 / ajax_upload 错误码
 *   - 班级通知：save/delete/toggle_top/toggle_status + 已读统计
 *   - 单页：key 白名单 / isRichContentEmpty / 保存回读（page_contents 快照恢复）
 *   - 路径工具：isValidUploadPath / isValidExternalUrl / canonicalize / unlinkStored
 *   - ACTION_MAP：八项入口不再回落旧站
 *   - HTTP：未登录 302 / 学生 403 / 8 页 GET（videos 页 demo 断言功能未开通）/
 *     通知与视频与单页 POST 闭环 / news+banner+poster-bg F2 multipart 上传 /
 *     comment AJAX 三契约 JSON / ajax_upload（demo 无 cms.video 被拦为等价行为）
 *
 * 运行（先起测试服务器 8910）：
 *   D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/p11e_content_test.php
 *
 * 说明：服务层直连 Db::boot + activateTenant('demo')；测试数据 pt_ 前缀 + shutdown 自清；
 * system_settings / page_contents 写入走快照恢复；服务器未启动时 HTTP 段自动跳过。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Tenant\TenantResolver;
use Plugin\news\CommentService as CM;
use Plugin\portal\ContentAdminService as C;
use function MiniT\assert_false;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\run;
use function MiniT\test;

const PT_TENANT = 1;
const BASE = 'http://127.0.0.1:8910';

foreach (['APP_CONTEXT_PLATFORM' => 'platform', 'APP_CONTEXT_WEBSITE' => 'website', 'APP_CONTEXT_TENANT' => 'tenant'] as $k => $v) {
    if (!defined($k)) {
        define($k, $v);
    }
}
if (!defined('UPLOAD_PATH')) {
    define('UPLOAD_PATH', 'D:/xiaoke/uploads/');
}
@session_start();

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
Db::boot($pdo);
if (!TenantResolver::activateTenant('demo')) {
    fwrite(STDERR, "无法激活 demo 租户，终止\n");
    exit(1);
}

$GLOBALS['__PT_USER_IDS'] = [];
$GLOBALS['__PT_NEWS_IDS'] = [];
$GLOBALS['__PT_VIDEO_IDS'] = [];
$GLOBALS['__PT_NOTICE_IDS'] = [];
$GLOBALS['__PT_BG_IDS'] = [];
$GLOBALS['__PT_FILES'] = [];
$GLOBALS['__PT_SETTING_KEYS'] = ['news_comments_enabled', 'poster_design'];

// ---- 快照：system_settings（评论开关 / 海报设计）与 page_contents 三页 ----
$GLOBALS['__PT_SETTING_SNAPSHOT'] = [];
foreach ($GLOBALS['__PT_SETTING_KEYS'] as $key) {
    $row = Db::first('SELECT setting_value FROM system_settings WHERE setting_key = ? AND tenant_id = ?', [$key, PT_TENANT]);
    $GLOBALS['__PT_SETTING_SNAPSHOT'][$key] = $row ? (string)$row['setting_value'] : null;
}
$GLOBALS['__PT_PAGE_SNAPSHOT'] = Db::select(
    "SELECT id, title, content FROM page_contents WHERE page_key IN ('about','pricing','contact')"
);

register_shutdown_function(function (): void {
    $uids = implode(',', $GLOBALS['__PT_USER_IDS'] ?: [0]);
    $nids = implode(',', $GLOBALS['__PT_NEWS_IDS'] ?: [0]);
    $vids = implode(',', $GLOBALS['__PT_VIDEO_IDS'] ?: [0]);
    $tids = implode(',', $GLOBALS['__PT_NOTICE_IDS'] ?: [0]);
    $gids = implode(',', $GLOBALS['__PT_BG_IDS'] ?: [0]);
    if ($nids !== '0') {
        Db::execute("DELETE FROM news_comment_reactions WHERE tenant_id = ? AND comment_id IN
                     (SELECT id FROM news_comments WHERE news_id IN ({$nids}))", [PT_TENANT]);
        Db::execute("DELETE FROM news_reactions WHERE news_id IN ({$nids})");
        Db::execute("DELETE FROM news_comments WHERE news_id IN ({$nids})");
        Db::execute("DELETE FROM news WHERE id IN ({$nids})");
    }
    if ($vids !== '0') {
        Db::execute("DELETE FROM public_videos WHERE id IN ({$vids})");
    }
    if ($tids !== '0') {
        Db::execute("DELETE FROM notice_reads WHERE notice_id IN ({$tids})");
        Db::execute("DELETE FROM class_notices WHERE id IN ({$tids})");
    }
    if ($gids !== '0') {
        Db::execute("DELETE FROM referral_poster_backgrounds WHERE id IN ({$gids})");
    }
    foreach ($GLOBALS['__PT_FILES'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    // system_settings 快照恢复（null = 原本不存在，删行）
    foreach ($GLOBALS['__PT_SETTING_SNAPSHOT'] as $key => $val) {
        if ($val === null) {
            Db::execute('DELETE FROM system_settings WHERE setting_key = ? AND tenant_id = ?', [$key, PT_TENANT]);
        } else {
            Db::execute('UPDATE system_settings SET setting_value = ? WHERE setting_key = ? AND tenant_id = ?', [$val, $key, PT_TENANT]);
        }
    }
    // page_contents 快照恢复（pageContentSave 旧写条件无租户，F5）
    foreach ($GLOBALS['__PT_PAGE_SNAPSHOT'] as $row) {
        Db::execute('UPDATE page_contents SET title = ?, content = ? WHERE id = ?', [$row['title'], $row['content'], (int)$row['id']]);
    }
    if ($uids !== '0') {
        Db::execute("DELETE FROM users WHERE id IN ({$uids})");
    }
});

/** pt 用户工厂 */
function ptUser(int $role, string $name): array
{
    $username = 'pt_' . bin2hex(random_bytes(5));
    $id = Db::insert('users', [
        'username' => $username, 'password' => password_hash('pt_pass', PASSWORD_DEFAULT),
        'real_name' => $name, 'phone' => '139' . str_pad((string)mt_rand(10000000, 99999999), 8, '0'),
        'email' => 'pt_' . bin2hex(random_bytes(3)) . '@example.com',
        'role' => $role, 'status' => 1, 'tenant_id' => PT_TENANT,
        'total_lessons' => 0, 'used_lessons' => 0,
    ]);
    $GLOBALS['__PT_USER_IDS'][] = $id;

    return ['id' => $id, 'username' => $username, 'real_name' => $name];
}

/** pt 新闻工厂 */
function ptNews(int $status = 1): array
{
    $id = Db::insert('news', [
        'title' => 'PT新闻' . bin2hex(random_bytes(4)), 'summary' => 'PT摘要',
        'content' => '<p>PT内容</p>', 'author' => 'PT作者',
        'status' => $status, 'like_count' => 0, 'flower_count' => 0,
        'published_at' => $status === 1 ? date('Y-m-d H:i:s') : null,
        'tenant_id' => PT_TENANT,
    ]);
    $GLOBALS['__PT_NEWS_IDS'][] = $id;

    return ['id' => $id, 'status' => $status];
}

/** pt 公开视频工厂（sort_order 递减保证新插入的排前） */
function ptVideo(string $videoPath = 'uploads/videos/pt.mp4', int $sortOrder = 0): array
{
    $id = Db::insert('public_videos', [
        'title' => 'PT视频' . bin2hex(random_bytes(4)), 'description' => 'PT',
        'video_path' => $videoPath, 'duration' => 0,
        'sort_order' => $sortOrder, 'status' => 1, 'tenant_id' => PT_TENANT,
    ]);
    $GLOBALS['__PT_VIDEO_IDS'][] = $id;

    return ['id' => $id, 'video_path' => $videoPath];
}

/** pt 班级通知工厂 */
function ptNotice(): array
{
    $id = Db::insert('class_notices', [
        'title' => 'PT通知' . bin2hex(random_bytes(4)), 'content' => 'PT通知内容',
        'status' => 1, 'is_top' => 0, 'tenant_id' => PT_TENANT,
    ]);
    $GLOBALS['__PT_NOTICE_IDS'][] = $id;

    return ['id' => $id];
}

/** pt 海报背景工厂 */
function ptBg(string $imagePath): array
{
    $id = Db::insert('referral_poster_backgrounds', [
        'title' => 'PT背景' . bin2hex(random_bytes(4)), 'image_path' => $imagePath,
        'sort_order' => 0, 'status' => 1, 'tenant_id' => PT_TENANT,
    ]);
    $GLOBALS['__PT_BG_IDS'][] = $id;

    return ['id' => $id, 'image_path' => $imagePath];
}

/** 在旧站 uploads 下造真实文件（供删除/上传断言），返回 uploads 相对路径 */
function ptUploadFile(string $slot, string $ext = 'jpg'): string
{
    $dir = rtrim(UPLOAD_PATH, '/\\') . '/' . PT_TENANT . '/' . $slot;
    @mkdir($dir, 0775, true);
    $rel = 'uploads/' . PT_TENANT . '/' . $slot . '/pt_' . bin2hex(random_bytes(5)) . '.' . $ext;
    file_put_contents(rtrim(UPLOAD_PATH, '/\\') . '/' . substr($rel, strlen('uploads/')), 'PT');
    $GLOBALS['__PT_FILES'][] = rtrim(UPLOAD_PATH, '/\\') . '/' . substr($rel, strlen('uploads/'));

    return $rel;
}

// ================= 服务层 =================

test('海报背景：save 校验链逐字 / 显隐 / 删除（含安全删文件边界）', function (): void {
    assert_same('请输入背景名称', C::posterBackgroundSave(['title' => '', 'sort_order' => 0, 'status' => 1], [], 0), '空名称拦截');
    assert_same('请上传背景图片', C::posterBackgroundSave(['title' => 'PT背景', 'sort_order' => 0, 'status' => 1], [], 0), '空图片拦截');

    $bg = ptBg(ptUploadFile('poster_bg'));
    // 编辑：不带新文件保留原图
    assert_same('', C::posterBackgroundSave(
        ['title' => 'PT背景改', 'sort_order' => 2, 'status' => 0], [], (int)$bg['id']
    ), '编辑成功无错误');
    $row = C::posterBackgroundFind((int)$bg['id']);
    assert_same('PT背景改', (string)$row['title'], '标题已更新');
    assert_same(2, (int)$row['sort_order'], '排序已更新');
    assert_same(0, (int)$row['status'], '状态已更新');
    assert_same($bg['image_path'], (string)$row['image_path'], '未传文件保留原图');
    $flash = C::flashGet();
    assert_same('更新成功', (string)($flash['message'] ?? ''), 'flash 更新成功');

    C::posterBackgroundToggle((int)$bg['id'], 1);
    assert_same(1, (int)C::posterBackgroundFind((int)$bg['id'])['status'], 'toggle 显示');

    // 删除安全边界：合法 uploads 路径连文件一起删
    $abs = rtrim(UPLOAD_PATH, '/\\') . '/' . substr((string)$bg['image_path'], strlen('uploads/'));
    assert_true(is_file($abs), '删除前文件存在');
    C::posterBackgroundDelete((int)$bg['id']);
    assert_same(null, C::posterBackgroundFind((int)$bg['id']), '行已删除');
    assert_false(is_file($abs), '文件已一并删除');
    assert_same('删除成功', (string)(C::flashGet()['message'] ?? ''), 'flash 删除成功');

    // 非法路径（路径遍历）不删文件也不崩
    $bg2 = ptBg('uploads/../evil.jpg');
    C::posterBackgroundDelete((int)$bg2['id']);
    assert_same(null, C::posterBackgroundFind((int)$bg2['id']), '非法路径行仍删除');
});

test('路径工具：isValidUploadPath / isValidExternalUrl / canonicalize / unlinkStored', function (): void {
    assert_true(C::isValidUploadPath('uploads/news/a.jpg'), '合法 uploads 路径');
    assert_false(C::isValidUploadPath(''), '空路径 false');
    assert_false(C::isValidUploadPath('../a.jpg'), '路径遍历 false');
    assert_false(C::isValidUploadPath('uploads\\a.jpg'), '反斜杠 false');
    assert_false(C::isValidUploadPath('/uploads/a.jpg'), '前导斜杠 false');
    assert_true(C::isValidExternalUrl('https://cdn.example.com/v.mp4'), 'https 外链');
    assert_true(C::isValidExternalUrl('http://cdn.example.com/v.mp4'), 'http 外链');
    assert_false(C::isValidExternalUrl('ftp://cdn.example.com/v.mp4'), 'ftp false');
    assert_false(C::isValidExternalUrl('uploads/videos/a.mp4'), '本地路径 false');
    assert_same('uploads/news/a.jpg', C::canonicalizeUploadStoredPathForDb('/uploads/news/a.jpg'), '前导斜杠规范化');
    assert_same('uploads/news/a.jpg', C::canonicalizeUploadStoredPathForDb('uploads/news/a.jpg'), '规范路径不变');
    assert_same('', C::canonicalizeUploadStoredPathForDb('  '), '空串');
    assert_false(str_contains(C::canonicalizeUploadStoredPathForDb('D:\\x\\uploads\\a.jpg'), '\\'), '反斜杠转正斜杠');

    $abs = rtrim(UPLOAD_PATH, '/\\') . '/poster_bg/pt_unlink_' . bin2hex(random_bytes(4)) . '.jpg';
    @mkdir(dirname($abs), 0775, true);
    file_put_contents($abs, 'PT');
    C::unlinkStored('uploads/poster_bg/' . basename($abs));
    assert_false(is_file($abs), 'unlinkStored 删除 uploads 相对路径文件');
});

test('海报设计：预设容器 / save-load round-trip / system_settings 快照恢复', function (): void {
    // CLI 无旧 functions.php，走防御式回退：容器不崩、类型正确即可；真实链路由 HTTP 段 campus-poster 验证
    assert_true(is_array(C::posterPresets()), '预设定义为数组');
    assert_true(is_array(C::posterPresetLayouts()), '预设版式为数组');
    assert_true(is_array(C::posterDesignLoad('PT机构')), 'load 返回数组');
    assert_true(is_array(C::posterDesignNormalize(['presetId' => 'x'])), 'normalize 返回数组');

    $d1 = C::posterDesignLoad('PT机构');
    C::posterDesignSave($d1);
    $d2 = C::posterDesignLoad('PT机构');
    assert_same(json_encode($d1), json_encode($d2), 'save→load round-trip 一致');
    C::posterDesignSave(['presetId' => 'pt-test', 'content' => ['title' => 'PT']]);
    assert_true(str_contains((string)C::getSetting('poster_design', ''), 'pt-test'), 'poster_design 落 system_settings');
    // 快照在 shutdown 恢复
});

test('评论：post 四拦截逐字 / list 结构 / react 去重与计数回更', function (): void {
    $user = ptUser(1, 'PT评论学员');
    $news = ptNews(1);
    $newsOff = ptNews(0);

    assert_same('请先登录后再评论', (string)(CM::post((int)$news['id'], '好', null)['message'] ?? ''), '未登录拦截');
    $r = CM::post((int)$news['id'], '', ['id' => (int)$user['id']]);
    assert_same('请输入评论内容', (string)$r['message'], '空内容拦截');
    $r = CM::post((int)$news['id'], str_repeat('字', 501), ['id' => (int)$user['id']]);
    assert_same('评论内容不能超过500字', (string)$r['message'], '超长拦截');
    $r = CM::post((int)$newsOff['id'], '好', ['id' => (int)$user['id']]);
    assert_same('新闻不存在或未发布', (string)$r['message'], '未发布拦截');

    // 评论开关（机构级）
    C::setSetting('news_comments_enabled', '0');
    $r = CM::post((int)$news['id'], '好', ['id' => (int)$user['id']]);
    assert_same('评论功能已关闭', (string)$r['message'], '开关关闭拦截');
    C::setSetting('news_comments_enabled', '1');

    $r = CM::post((int)$news['id'], '第一课很棒', ['id' => (int)$user['id'], 'real_name' => 'PT评论学员', 'username' => $user['username']]);
    assert_true((bool)$r['success'], '评论成功');
    assert_same(1, (int)$r['total'], 'total 1');
    assert_same('第一课很棒', (string)$r['comments'][0]['content'], '评论内容回读');
    assert_same('PT评论学员', (string)$r['comments'][0]['nickname'], '昵称取 real_name');
    foreach (['id', 'nickname', 'content', 'created_at'] as $k) {
        assert_true(array_key_exists($k, $r['comments'][0]), "评论字段 {$k}");
    }
    foreach (['like_count', 'flower_count', 'liked', 'flowered'] as $k) {
        assert_true(array_key_exists($k, $r['article']), "统计字段 {$k}");
    }
    $r = CM::list(0);
    assert_same('参数错误', (string)$r['message'], 'list 参数错误');
    assert_true(is_array(CM::list((int)$news['id'])['comments']), 'list 正常返回');

    // react：白名单 / 未发布 / 去重 / 计数回更（CLI 走 visitor_key 分支）
    assert_same('请先登录', (string)(CM::react((int)$news['id'], 'like', null)['message'] ?? ''), 'react 未登录');
    assert_same('参数错误', (string)(CM::react((int)$news['id'], 'heart', ['id' => 1])['message'] ?? ''), '非法类型');
    assert_same('新闻不存在', (string)(CM::react((int)$newsOff['id'], 'like', ['id' => 1])['message'] ?? ''), '未发布 react');
    $r = CM::react((int)$news['id'], 'like', ['id' => 1]);
    assert_true((bool)$r['success'], '点赞成功');
    assert_same(1, (int)$r['article']['like_count'], 'like_count 回更 1');
    assert_same('您已点过赞', (string)(CM::react((int)$news['id'], 'like', ['id' => 1])['message'] ?? ''), '重复点赞去重');
    assert_same(1, (int)Db::scalar('SELECT like_count FROM news WHERE id = ?', [(int)$news['id']]), '重复点赞不重复计数');
    $r = CM::react((int)$news['id'], 'flower', ['id' => 1]);
    assert_same(1, (int)$r['article']['flower_count'], 'flower_count 回更 1');
    assert_same('您已送过鲜花', (string)(CM::react((int)$news['id'], 'flower', ['id' => 1])['message'] ?? ''), '重复送花去重');
    assert_true(CM::reactedToArticle((int)$news['id'], 'like'), 'reactedToArticle true');
    assert_false(CM::reactedToArticle((int)$newsOff['id'], 'like'), '未发布未互动 false');
});

test('公开视频：save 校验链逐字 / 分页 / toggle / 删除清文件', function (): void {
    assert_same('请输入标题', (string)(C::videoSave(['title' => ''], 0)['error'] ?? ''), '空标题拦截');
    assert_same('请上传视频或输入合法的视频链接', (string)(C::videoSave(['title' => 'PT视频'], 0)['error'] ?? ''), '无路径拦截');
    assert_same('请上传视频或输入合法的视频链接', (string)(C::videoSave(['title' => 'PT视频', 'video_path' => 'ftp://x'], 0)['error'] ?? ''), '非法路径拦截');
    // uploaded_cover_path 非法被静默忽略（等价旧逻辑：校验不过不替换）；报错仅在旧行封面本身不合法时触发
    $badCover = ptVideo('uploads/videos/pt_c.mp4');
    Db::update('public_videos', ['cover_image' => 'abc'], 'id = ?', [(int)$badCover['id']]);
    assert_same('封面图片路径不合法', (string)(C::videoSave(['title' => 'PT视频', 'video_path' => 'uploads/videos/a.mp4'], (int)$badCover['id'])['error'] ?? ''), '非法封面拦截');

    $baseCount = C::videoCount();
    for ($i = 0; $i < 16; $i++) {
        ptVideo('uploads/videos/pt_p.mp4', 100 - $i);
    }
    assert_same($baseCount + 16, C::videoCount(), '插入后计数');
    assert_same(15, count(C::videoPage(1, 15)), '第一页 15 条');
    assert_true(count(C::videoPage(2, 15)) >= 1, '第二页有数据');
    assert_same([], C::videoPage(99999, 15), '超页空数组');

    $r = C::videoSave(['title' => 'PT视频新增', 'video_path' => 'https://cdn.example.com/v.mp4', 'duration' => 120, 'sort_order' => 1, 'status' => 1], 0);
    assert_same('', (string)$r['error'], '新增成功');
    $row = Db::first('SELECT * FROM public_videos WHERE title = ? AND tenant_id = ?', ['PT视频新增', PT_TENANT]);
    assert_true(!empty($row), '新增行存在');
    $GLOBALS['__PT_VIDEO_IDS'][] = (int)$row['id'];
    assert_same('添加成功', (string)(C::flashGet()['message'] ?? ''), 'flash 添加成功');

    assert_same('', (string)(C::videoSave(['title' => 'PT视频改', 'video_path' => 'uploads/videos/b.mp4'], (int)$row['id'])['error'] ?? ''), '编辑成功');
    assert_same('PT视频改', (string)C::videoFind((int)$row['id'])['title'], '编辑回读');
    assert_same('更新成功', (string)(C::flashGet()['message'] ?? ''), 'flash 更新成功');

    C::videoToggle((int)$row['id']);
    assert_same(0, (int)C::videoFind((int)$row['id'])['status'], 'toggle 隐藏');

    // 删除清文件（本地路径）与不清（外链）
    $v1 = ptVideo(ptUploadFile('videos', 'mp4'));
    Db::update('public_videos', ['cover_image' => ptUploadFile('videos')], 'id = ?', [(int)$v1['id']]);
    $abs1 = rtrim(UPLOAD_PATH, '/\\') . '/' . substr((string)$v1['video_path'], strlen('uploads/'));
    assert_true(is_file($abs1), '删除前视频文件存在');
    C::videoDelete((int)$v1['id']);
    assert_false(is_file($abs1), '视频文件已删');
    assert_same(null, C::videoFind((int)$v1['id']), '行已删除');
    $v2 = ptVideo('https://cdn.example.com/x.mp4');
    C::videoDelete((int)$v2['id']);
    assert_same(null, C::videoFind((int)$v2['id']), '外链视频行删除不崩');
    assert_same('删除成功', (string)(C::flashGet()['message'] ?? ''), 'flash 删除成功');
});

test('videoAjaxUpload：空文件与错误码文案逐字', function (): void {
    $r = C::videoAjaxUpload(null);
    assert_false((bool)$r['success'], '空文件失败');
    assert_same('没有收到文件，可能是文件太大或网络问题', (string)$r['message'], '空文件文案');
    assert_same('没有文件被上传', (string)(C::videoAjaxUpload(['error' => 4])['message'] ?? ''), 'error 4 文案');
    assert_same('文件大小超过服务器限制(upload_max_filesize)', (string)(C::videoAjaxUpload(['error' => 1])['message'] ?? ''), 'error 1 文案');
    $r = C::videoAjaxUpload(['name' => 'x.mp4', 'error' => 0, 'tmp_name' => 'nonexistent', 'size' => 1]);
    assert_false((bool)$r['success'], '无效 tmp 失败（is_uploaded_file）');
});

test('班级通知：save/delete/toggle + 已读统计', function (): void {
    assert_same('请填写通知标题和内容', C::noticeSave(['title' => '', 'content' => '']), '空拦截');

    assert_same('', C::noticeSave(['title' => 'PT通知A', 'content' => '内容A', 'status' => '1', 'is_top' => '1']), '新增成功');
    $row = Db::first('SELECT * FROM class_notices WHERE title = ? AND tenant_id = ?', ['PT通知A', PT_TENANT]);
    assert_true(!empty($row), '新增行存在');
    assert_same(1, (int)$row['is_top'], '置顶 1');
    assert_same('通知已发布', (string)(C::flashGet()['message'] ?? ''), 'flash 通知已发布');

    // checkbox 语义：未勾选时无 status/is_top 字段 → 置 0（等价旧 notice_edit）
    assert_same('', C::noticeSave(['notice_id' => (int)$row['id'], 'title' => 'PT通知改', 'content' => '内容B']), '编辑成功');
    $row = Db::first('SELECT * FROM class_notices WHERE id = ?', [(int)$row['id']]);
    assert_same('PT通知改', (string)$row['title'], '标题回读');
    assert_same(0, (int)$row['status'], '未勾选 status → 0');
    assert_same(0, (int)$row['is_top'], '未勾选 is_top → 0');
    assert_same('通知已更新', (string)(C::flashGet()['message'] ?? ''), 'flash 通知已更新');

    C::noticeToggleTop((int)$row['id'], 1);
    assert_same(1, (int)Db::scalar('SELECT is_top FROM class_notices WHERE id = ?', [(int)$row['id']]), 'toggle_top 置顶');
    assert_same('已置顶', (string)(C::flashGet()['message'] ?? ''), 'flash 已置顶');
    C::noticeToggleStatus((int)$row['id'], 0);
    assert_same(0, (int)Db::scalar('SELECT status FROM class_notices WHERE id = ?', [(int)$row['id']]), 'toggle_status 禁用');
    assert_same('通知已禁用', (string)(C::flashGet()['message'] ?? ''), 'flash 通知已禁用');

    // 已读统计：notice_reads 1 行 → read_count 1
    $stu = ptUser(1, 'PT读通知学员');
    Db::insert('notice_reads', ['notice_id' => (int)$row['id'], 'student_id' => (int)$stu['id'], 'tenant_id' => PT_TENANT]);
    $listed = null;
    foreach (C::noticeList() as $n) {
        if ((int)$n['id'] === (int)$row['id']) {
            $listed = $n;
        }
    }
    assert_true($listed !== null, '列表包含该通知');
    assert_same(1, (int)$listed['read_count'], 'read_count 1');
    assert_true((int)$listed['total_students'] >= 1, 'total_students 统计有效');

    C::noticeDelete((int)$row['id']);
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM class_notices WHERE id = ?', [(int)$row['id']]), '通知行删除');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM notice_reads WHERE notice_id = ?', [(int)$row['id']]), '已读级联删除');
    assert_same('通知已删除', (string)(C::flashGet()['message'] ?? ''), 'flash 通知已删除');
});

test('单页：key 白名单 / isRichContentEmpty / 保存回读（快照恢复）', function (): void {
    assert_same(null, C::pageContentGet('nonsense'), '非法 key null');
    $about = C::pageContentGet('about');
    assert_true(is_array($about), 'about 默认行存在');
    $titles = C::pageDefaultTitles();
    assert_true(isset($titles['about'], $titles['pricing'], $titles['contact']), '默认三页标题');
    assert_true(count(C::pageContents()) >= 3, '列表含三页');

    assert_true(C::isRichContentEmpty(null), 'null 空');
    assert_true(C::isRichContentEmpty(''), '空串');
    assert_true(C::isRichContentEmpty('<p><br></p>'), '空段');
    assert_true(C::isRichContentEmpty('&nbsp;'), 'nbsp');
    assert_false(C::isRichContentEmpty('<p>文字</p>'), '有文字');

    assert_same('无效的页面标识', C::pageContentSave(['page_key' => 'nope', 'title' => 'x', 'content' => 'y']), '白名单拦截');
    assert_same('请输入页面标题', C::pageContentSave(['page_key' => 'about', 'title' => '', 'content' => 'y']), '空标题拦截');
    assert_same('请输入页面内容', C::pageContentSave(['page_key' => 'about', 'title' => 'x', 'content' => '<p><br></p>']), '空内容拦截');

    assert_same('', C::pageContentSave(['page_key' => 'about', 'title' => 'PT关于', 'content' => '<p>PT内容</p>']), '保存成功');
    assert_same('PT关于', (string)C::pageContentGet('about')['title'], '保存回读');
    assert_same('更新成功', (string)(C::flashGet()['message'] ?? ''), 'flash 更新成功');
    // 快照在 shutdown 恢复（含无租户条件影响的其他租户行）
});

test('ACTION_MAP：P11e 八项入口不再回落旧站', function (): void {
    $map = [
        'poster_bg_list', 'poster_bg_edit', 'campus_poster', 'public_video_list',
        'public_video_edit', 'notice_list', 'page_content_manage', 'news_comment_ajax',
    ];
    foreach ($map as $action) {
        $url = \Plugin\portal\PortalPlugin::menuUrl('index.php?action=' . $action);
        assert_false(str_contains($url, 'index.php'), "{$action} 不应回落旧站：{$url}");
        assert_true(str_contains(urldecode($url), '_r='), "{$action} 应指向新路由：{$url}");
    }
});

// ================= HTTP 段 =================

$cookieFile = tempnam(sys_get_temp_dir(), 'p11e');

function http(string $method, string $url, array $post = []): array
{
    global $cookieFile;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookieFile, CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($post) {
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    curl_setopt_array($ch, $opts);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [$code, $body];
}

/** multipart 上传（$_FILES，配合 CURLFile） */
function httpMultipart(string $url, array $post, array $files): array
{
    global $cookieFile;
    $ch = curl_init($url);
    $fields = $post;
    foreach ($files as $key => $spec) {
        $fields[$key] = new CURLFile($spec['path'], $spec['mime'] ?? 'image/png', $spec['name'] ?? basename($spec['path']));
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookieFile, CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields,
    ]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [$code, $body];
}

function loginAs(string $username): string
{
    [, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    http('POST', BASE . '/v2.php?_r=auth/login&tenant=demo', [
        '_csrf' => $m[1] ?? '', 'username' => $username, 'password' => 'pt_pass',
    ]);

    return $m[1] ?? '';
}

/** 最小 1x1 PNG 临时文件 */
function ptTmpPng(string $name): array
{
    $bin = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $path = tempnam(sys_get_temp_dir(), 'pt');
    file_put_contents($path, $bin);
    $GLOBALS['__PT_FILES'][] = $path;

    return ['path' => $path, 'mime' => 'image/png', 'name' => $name];
}

$alive = @fsockopen('127.0.0.1', 8910, $errno, $errstr, 1) !== false;

test('HTTP：未登录 302 / 学生 403 / 管理员 8 页 GET（videos 页功能未开通）', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    [$code] = http('GET', BASE . '/v2.php?_r=portal/poster-bg&tenant=demo');
    assert_same(302, $code, '未登录访问 poster-bg 应 302');

    $stu = ptUser(1, 'PT内容学员');
    loginAs($stu['username']);
    [$code, $body] = http('GET', BASE . '/v2.php?_r=portal/poster-bg&tenant=demo');
    assert_same(403, $code, '学生访问 poster-bg 应 403');
    assert_true(str_contains($body, '无权访问'), '学生 403 页文案');

    $admin = ptUser(3, 'PT内容网管');
    loginAs($admin['username']);
    $pages = [
        'portal/poster-bg' => '海报背景',
        'portal/poster-bg/edit' => '背景',
        'portal/campus-poster' => '招生海报',
        'portal/notices' => '通知',
        'portal/pages' => '单页管理',
        'news' => '新闻',
        'banner' => '轮播',
    ];
    foreach ($pages as $p => $kw) {
        [$code, $body] = http('GET', BASE . '/v2.php?_r=' . $p . '&tenant=demo');
        assert_same(200, $code, "{$p} 应 200");
        assert_true(str_contains($body, $kw), "{$p} 应含「{$kw}」");
    }
    [$code, $body] = http('GET', BASE . '/v2.php?_r=portal/videos&tenant=demo');
    assert_same(200, $code, 'videos 应 200');
    assert_true(str_contains($body, '功能未开通') && str_contains($body, 'cms.video'), 'demo 无 cms.video 应显示功能未开通');
});

test('HTTP：DF-005 banner/news/points edit id=0 走创建不 404（真 id 不放宽）', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    // demo 基础版默认无 points.manage；为验证 edit/0 创建分支临时挂功能码，测试后恢复
    $featureId = (int)Db::scalar('SELECT id FROM features WHERE code = ?', ['points.manage']);
    $planId = (int)Db::scalar('SELECT plan_id FROM tenants WHERE id = ?', [PT_TENANT]);
    $inserted = false;
    if ($featureId > 0 && $planId > 0
        && (int)Db::scalar('SELECT COUNT(*) FROM plan_features WHERE plan_id = ? AND feature_id = ?', [$planId, $featureId]) === 0) {
        Db::execute('INSERT INTO plan_features(plan_id, feature_id) VALUES(?, ?)', [$planId, $featureId]);
        $inserted = true;
    }
    try {
        $admin = ptUser(3, 'PT零号内容网管');
        loginAs($admin['username']);
        $cases = [
            'banner/edit/0' => 'banner/create',
            'news/edit/0' => 'news/create',
            'points/products/edit/0' => 'points/products/create',
        ];
        foreach ($cases as $p => $createAction) {
            [$code, $body] = http('GET', BASE . '/v2.php?_r=' . $p . '&tenant=demo');
            assert_same(200, $code, "{$p} id=0 应 200 走创建（旧版无 id 即新建入口）");
            assert_true(str_contains(urldecode($body), $createAction), "{$p} 表单应提交到 {$createAction}");
        }
        // 守卫不放宽：真实不存在 id 仍 404
        [$code] = http('GET', BASE . '/v2.php?_r=banner/edit/99999999&tenant=demo');
        assert_same(404, $code, '不存在 id 仍应 404');
    } finally {
        if ($inserted) {
            Db::execute('DELETE FROM plan_features WHERE plan_id = ? AND feature_id = ?', [$planId, $featureId]);
        }
    }
});

test('HTTP：班级通知 POST 闭环（save/toggle_status/delete）', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT通知网管');
    $csrf = loginAs($admin['username']);

    [$code] = http('POST', BASE . '/v2.php?_r=portal/notices&tenant=demo', [
        '_csrf' => $csrf, 'action' => 'save', 'title' => 'PT通知HTTP', 'content' => 'HTTP内容', 'status' => '1', 'is_top' => '1',
    ]);
    assert_same(302, $code, 'save 应 302');
    $row = Db::first('SELECT * FROM class_notices WHERE title = ? AND tenant_id = ?', ['PT通知HTTP', PT_TENANT]);
    assert_true(!empty($row), '通知行落库');
    assert_same(1, (int)$row['is_top'], 'is_top 1');

    [$code] = http('POST', BASE . '/v2.php?_r=portal/notices&tenant=demo', [
        '_csrf' => $csrf, 'action' => 'toggle_status', 'notice_id' => (int)$row['id'], 'status' => '0',
    ]);
    assert_same(302, $code, 'toggle_status 应 302');
    assert_same(0, (int)Db::scalar('SELECT status FROM class_notices WHERE id = ?', [(int)$row['id']]), '已禁用');

    [$code] = http('POST', BASE . '/v2.php?_r=portal/notices&tenant=demo', [
        '_csrf' => $csrf, 'action' => 'delete', 'notice_id' => (int)$row['id'],
    ]);
    assert_same(302, $code, 'delete 应 302');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM class_notices WHERE id = ?', [(int)$row['id']]), '通知已删');
});

test('HTTP：单页保存 round-trip（contact，快照恢复）', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT单页网管');
    $csrf = loginAs($admin['username']);

    [$code] = http('POST', BASE . '/v2.php?_r=portal/pages&tenant=demo', [
        '_csrf' => $csrf, 'page_key' => 'contact', 'title' => 'PT联系我们HTTP', 'content' => '<p>HTTP内容</p>',
    ]);
    assert_same(302, $code, '保存应 302');
    assert_same('PT联系我们HTTP', (string)C::pageContentGet('contact')['title'], '保存回读');
    // shutdown 快照恢复所有租户 contact 行
});

test('HTTP：公开视频 POST 新建/toggle/delete（临时开通 cms.video）', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    // demo 基础版默认无 cms.video；为验证写闭环临时挂功能码，测试后恢复
    $featureId = (int)Db::scalar('SELECT id FROM features WHERE code = ?', ['cms.video']);
    $planId = (int)Db::scalar('SELECT plan_id FROM tenants WHERE id = ?', [PT_TENANT]);
    $exists = (int)Db::scalar('SELECT COUNT(*) FROM plan_features WHERE plan_id = ? AND feature_id = ?', [$planId, $featureId]);
    if ($featureId > 0 && $planId > 0 && $exists === 0) {
        Db::execute('INSERT INTO plan_features(plan_id, feature_id) VALUES(?, ?)', [$planId, $featureId]);
    }
    try {
        $admin = ptUser(3, 'PT视频网管');
        $csrf = loginAs($admin['username']);

        [$code] = http('POST', BASE . '/v2.php?_r=portal/videos/edit&tenant=demo', [
            '_csrf' => $csrf, 'title' => 'PT视频HTTP', 'video_path' => 'https://cdn.example.com/pt.mp4',
            'description' => 'PT', 'duration' => '60', 'sort_order' => '0', 'status' => '1',
        ]);
        assert_same(302, $code, '新建应 302');
        $row = Db::first('SELECT * FROM public_videos WHERE title = ? AND tenant_id = ?', ['PT视频HTTP', PT_TENANT]);
        assert_true(!empty($row), '视频行落库');

        [$code] = http('POST', BASE . '/v2.php?_r=portal/videos&tenant=demo', [
            '_csrf' => $csrf, 'action' => 'toggle', 'id' => (int)$row['id'],
        ]);
        assert_same(302, $code, 'toggle 应 302');
        assert_same(0, (int)Db::scalar('SELECT status FROM public_videos WHERE id = ?', [(int)$row['id']]), '已隐藏');

        [$code] = http('POST', BASE . '/v2.php?_r=portal/videos&tenant=demo', [
            '_csrf' => $csrf, 'action' => 'delete', 'id' => (int)$row['id'],
        ]);
        assert_same(302, $code, 'delete 应 302');
        assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM public_videos WHERE id = ?', [(int)$row['id']]), '视频已删');
    } finally {
        if ($featureId > 0 && $planId > 0 && $exists === 0) {
            Db::execute('DELETE FROM plan_features WHERE plan_id = ? AND feature_id = ?', [$planId, $featureId]);
        }
    }
});

test('HTTP：news F2 封面上传闭环（multipart）', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT新闻网管');
    $csrf = loginAs($admin['username']);
    $png = ptTmpPng('pt_cover.png');

    [$code] = httpMultipart(BASE . '/v2.php?_r=news/create&tenant=demo', [
        '_csrf' => $csrf, 'title' => 'PT新闻HTTP', 'content' => '<p>HTTP内容</p>',
        'summary' => 'PT', 'author' => 'PT', 'status' => '1',
    ], ['cover_image' => $png]);
    assert_same(302, $code, 'news 上传新建应 302');

    $row = Db::first('SELECT * FROM news WHERE title = ? AND tenant_id = ?', ['PT新闻HTTP', PT_TENANT]);
    assert_true(!empty($row), '新闻行落库');
    $GLOBALS['__PT_NEWS_IDS'][] = (int)$row['id'];
    assert_true(str_starts_with((string)$row['cover_image'], 'uploads/'), '封面落 uploads 相对路径：' . (string)$row['cover_image']);
    $abs = rtrim(UPLOAD_PATH, '/\\') . '/' . substr((string)$row['cover_image'], strlen('uploads/'));
    assert_true(is_file($abs), '封面文件真实存在');
    $GLOBALS['__PT_FILES'][] = $abs;
});

test('HTTP：banner F2 图片上传闭环（multipart）', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT轮播网管');
    $csrf = loginAs($admin['username']);
    $png = ptTmpPng('pt_banner.png');

    [$code] = httpMultipart(BASE . '/v2.php?_r=banner/create&tenant=demo', [
        '_csrf' => $csrf, 'title' => 'PT轮播HTTP', 'description' => 'PT',
        'link_url' => '', 'sort_order' => '0', 'status' => '1',
    ], ['image' => $png]);
    assert_same(302, $code, 'banner 上传新建应 302');

    $row = Db::first('SELECT * FROM banners WHERE title = ? AND tenant_id = ?', ['PT轮播HTTP', PT_TENANT]);
    assert_true(!empty($row), '轮播行落库');
    assert_true(str_starts_with((string)$row['image_path'], 'uploads/'), '图片落 uploads 相对路径：' . (string)$row['image_path']);
    $abs = rtrim(UPLOAD_PATH, '/\\') . '/' . substr((string)$row['image_path'], strlen('uploads/'));
    assert_true(is_file($abs), '图片文件真实存在');
    $GLOBALS['__PT_FILES'][] = $abs;
    Db::execute('DELETE FROM banners WHERE id = ?', [(int)$row['id']]);
});

test('HTTP：poster-bg 上传 + delete 连文件删除闭环', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT背景网管');
    $csrf = loginAs($admin['username']);
    $png = ptTmpPng('pt_bg.png');

    [$code] = httpMultipart(BASE . '/v2.php?_r=portal/poster-bg/edit&tenant=demo', [
        '_csrf' => $csrf, 'title' => 'PT背景HTTP', 'sort_order' => '0', 'status' => '1',
    ], ['image' => $png]);
    assert_same(302, $code, 'poster-bg 上传新建应 302');

    $row = Db::first('SELECT * FROM referral_poster_backgrounds WHERE title = ? AND tenant_id = ?', ['PT背景HTTP', PT_TENANT]);
    assert_true(!empty($row), '背景行落库');
    $GLOBALS['__PT_BG_IDS'][] = (int)$row['id'];
    assert_true(str_starts_with((string)$row['image_path'], 'uploads/'), '背景图落 uploads 相对路径：' . (string)$row['image_path']);
    $abs = rtrim(UPLOAD_PATH, '/\\') . '/' . substr((string)$row['image_path'], strlen('uploads/'));
    assert_true(is_file($abs), '背景图文件真实存在');

    [$code] = http('POST', BASE . '/v2.php?_r=portal/poster-bg&tenant=demo', [
        '_csrf' => $csrf, 'action' => 'delete', 'id' => (int)$row['id'],
    ]);
    assert_same(302, $code, 'delete 应 302');
    assert_same(0, (int)Db::scalar('SELECT COUNT(*) FROM referral_poster_backgrounds WHERE id = ?', [(int)$row['id']]), '背景行已删');
    clearstatcache(true, $abs); // 服务端进程删文件，客户端需清 stat 缓存
    assert_false(is_file($abs), '背景图文件已一并删除');
});

test('HTTP：campus-poster POST 保存海报设计（system_settings 落库）', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT海报网管');
    $csrf = loginAs($admin['username']);

    [$code] = http('POST', BASE . '/v2.php?_r=portal/campus-poster&tenant=demo', [
        '_csrf' => $csrf, 'presetId' => 'tutoring-spring', 'orgName' => 'PT机构',
        'title' => 'PT寒假班招生', 'subtitle' => '火热报名', 'intro' => 'PT简介',
        'ctaText' => '立即报名', 'logoUrl' => '', 'background' => '',
        'courses' => ['数学班', '英语班'], 'applyPresetLayout' => '1', 'layoutJson' => '',
    ]);
    assert_same(302, $code, '保存应 302');
    $stored = (string)C::getSetting('poster_design', '');
    assert_true($stored !== '', 'poster_design 已落 system_settings');
    $design = json_decode($stored, true);
    assert_same('PT寒假班招生', (string)($design['content']['title'] ?? ''), '标题落库');
    assert_same('tutoring-spring', (string)($design['presetId'] ?? ''), 'presetId 落库');
    // shutdown 快照恢复原 poster_design
});

test('HTTP：comment AJAX 三契约 JSON', function () use ($alive): void {
    global $cookieFile;
    if (!$alive) {
        return;
    }
    $news = ptNews(1);
    // 未登录场景用独立会话，避免前面用例的管理员 cookie 干扰
    $savedCookie = $cookieFile;
    $cookieFile = tempnam(sys_get_temp_dir(), 'p11eguest');

    // list（公开，GET 无需登录）
    [$code, $body] = http('GET', BASE . '/v2.php?_r=news/comment-ajax&tenant=demo&action_type=list&news_id=' . (int)$news['id']);
    assert_same(200, $code, 'list 应 200');
    $data = json_decode($body, true);
    assert_true((bool)($data['success'] ?? false), 'list success');
    assert_same(0, (int)($data['total'] ?? -1), '初始 total 0');
    [$code, $body] = http('GET', BASE . '/v2.php?_r=news/comment-ajax&tenant=demo&action_type=list&news_id=0');
    assert_same('参数错误', (string)(json_decode($body, true)['message'] ?? ''), 'list 参数错误');

    // post 未登录（携带未登录会话 token，Csrf 只拦无 token）
    [$code, $body] = http('POST', BASE . '/v2.php?_r=news/comment-ajax&tenant=demo', [
        '_csrf' => '', 'action_type' => 'post', 'news_id' => (int)$news['id'], 'content' => '未登录评论',
    ]);
    assert_same(403, $code, '无 token POST 应 403');
    [, $html] = http('GET', BASE . '/v2.php?_r=auth/login&tenant=demo');
    preg_match('/name="_csrf" value="([0-9a-f]+)"/', $html, $m);
    [$code, $body] = http('POST', BASE . '/v2.php?_r=news/comment-ajax&tenant=demo', [
        '_csrf' => $m[1] ?? '', 'action_type' => 'post', 'news_id' => (int)$news['id'], 'content' => '未登录评论',
    ]);
    $data = json_decode($body, true);
    assert_same('请先登录后再评论', (string)($data['message'] ?? ''), 'post 未登录文案逐字');
    assert_true((bool)($data['need_login'] ?? false), 'need_login 标记');
    $cookieFile = $savedCookie;

    // 登录后 post / article_react
    $admin = ptUser(3, 'PT评论网管');
    $csrf = loginAs($admin['username']);
    [$code, $body] = http('POST', BASE . '/v2.php?_r=news/comment-ajax&tenant=demo', [
        '_csrf' => $csrf, 'action_type' => 'post', 'news_id' => (int)$news['id'], 'content' => 'HTTP评论',
    ]);
    assert_same(200, $code, 'post 应 200');
    $data = json_decode($body, true);
    assert_true((bool)($data['success'] ?? false), 'post success');
    assert_same('HTTP评论', (string)($data['comments'][0]['content'] ?? ''), '评论回读');
    assert_same(1, (int)($data['total'] ?? 0), 'total 1');

    [$code, $body] = http('POST', BASE . '/v2.php?_r=news/comment-ajax&tenant=demo', [
        '_csrf' => $csrf, 'action_type' => 'article_react', 'news_id' => (int)$news['id'], 'reaction_type' => 'like',
    ]);
    $data = json_decode($body, true);
    assert_true((bool)($data['success'] ?? false), 'react like success');
    assert_same(1, (int)($data['article']['like_count'] ?? 0), 'like_count 1');

    [$code, $body] = http('POST', BASE . '/v2.php?_r=news/comment-ajax&tenant=demo', [
        '_csrf' => $csrf, 'action_type' => 'article_react', 'news_id' => (int)$news['id'], 'reaction_type' => 'like',
    ]);
    assert_same('您已点过赞', (string)(json_decode($body, true)['message'] ?? ''), '重复点赞去重文案');

    [$code, $body] = http('POST', BASE . '/v2.php?_r=news/comment-ajax&tenant=demo', [
        '_csrf' => $csrf, 'action_type' => 'unknown', 'news_id' => (int)$news['id'],
    ]);
    assert_same('未知操作', (string)(json_decode($body, true)['message'] ?? ''), '未知操作文案');
});

test('HTTP：videos ajax_upload 在 demo（无 cms.video）被功能门拦截为等价行为', function () use ($alive): void {
    if (!$alive) {
        return;
    }
    $admin = ptUser(3, 'PT上传网管');
    $csrf = loginAs($admin['username']);
    $png = ptTmpPng('pt_v.mp4');

    [$code, $body] = httpMultipart(BASE . '/v2.php?_r=portal/videos/edit&tenant=demo&ajax_upload=1', [
        '_csrf' => $csrf,
    ], ['file' => $png]);
    assert_same(200, $code, '功能门页面 200');
    assert_true(str_contains($body, '功能未开通') && str_contains($body, 'cms.video'), 'demo 无 cms.video 上传端点被拦（等价旧站套餐行为）');
});

run();
