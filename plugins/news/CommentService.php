<?php

declare(strict_types=1);

namespace Plugin\news;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 新闻评论/互动 AJAX 三契约（P11e，等价旧 pages/news_comment_ajax.php）：
 *   list / post / article_react。
 * 统一 JSON 出口由控制器经 Response::json 输出（等价旧 newsCommentJson）。
 * 身份：登录用户 → user_id；访客 → session visitor_key（等价旧 getNewsReactionIdentity）。
 */
final class CommentService
{
    /** 等价旧 getNewsReactionIdentity */
    public static function identity(): array
    {
        $user = Auth::user();
        if ($user && !empty($user['id'])) {
            return ['user_id' => (int)$user['id'], 'visitor_key' => null];
        }
        $vk = (string)Session::get('visitor_key', '');
        if ($vk === '') {
            $vk = bin2hex(random_bytes(16));
            Session::set('visitor_key', $vk);
        }

        return ['user_id' => null, 'visitor_key' => $vk];
    }

    /** 等价旧 getNewsArticleReactionStats */
    public static function articleStats(int $newsId): array
    {
        $empty = ['like_count' => 0, 'flower_count' => 0, 'liked' => false, 'flowered' => false];
        try {
            $news = Db::first(
                'SELECT like_count, flower_count FROM news WHERE id = ?' . self::tenantAnd(),
                [$newsId]
            );
            if (!$news) {
                return $empty;
            }

            return [
                'like_count' => (int)($news['like_count'] ?? 0),
                'flower_count' => (int)($news['flower_count'] ?? 0),
                'liked' => self::reactedToArticle($newsId, 'like'),
                'flowered' => self::reactedToArticle($newsId, 'flower'),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    /** 等价旧 newsUserReactedToArticle */
    public static function reactedToArticle(int $newsId, string $reactionType): bool
    {
        $identity = self::identity();
        if ($identity['user_id']) {
            $row = Db::first(
                'SELECT id FROM news_reactions WHERE news_id = ? AND user_id = ? AND reaction_type = ?' . self::tenantAnd(),
                [$newsId, $identity['user_id'], $reactionType]
            );

            return !empty($row);
        }
        $row = Db::first(
            'SELECT id FROM news_reactions WHERE news_id = ? AND visitor_key = ? AND reaction_type = ?' . self::tenantAnd(),
            [$newsId, (string)$identity['visitor_key'], $reactionType]
        );

        return !empty($row);
    }

    /** action_type=list → {success, comments[], total, article}；参数错误返回 ['success'=>false,'message'=>…] */
    public static function list(int $newsId): array
    {
        if ($newsId <= 0) {
            return ['success' => false, 'message' => '参数错误'];
        }
        $rows = Db::select(
            'SELECT id, nickname, content, created_at FROM news_comments WHERE news_id = ?'
            . self::tenantAnd() . ' ORDER BY created_at DESC, id DESC',
            [$newsId]
        );

        return [
            'success' => true,
            'comments' => self::formatRows($rows),
            'total' => count($rows),
            'article' => self::articleStats($newsId),
        ];
    }

    /**
     * action_type=post → 登录/字数/发布态/开关四拦截，写 news_comments 后返回同 list 结构。
     * @param array $user 当前登录用户（Auth::user()）
     */
    public static function post(int $newsId, string $content, ?array $user): array
    {
        if (!$user || empty($user['id'])) {
            return ['success' => false, 'message' => '请先登录后再评论', 'need_login' => true];
        }
        if ($newsId <= 0) {
            return ['success' => false, 'message' => '参数错误'];
        }
        $content = trim($content);
        if ($content === '') {
            return ['success' => false, 'message' => '请输入评论内容'];
        }
        $contentLength = function_exists('mb_strlen') ? mb_strlen($content, 'UTF-8') : strlen($content);
        if ($contentLength > 500) {
            return ['success' => false, 'message' => '评论内容不能超过500字'];
        }

        $newsItem = Db::first('SELECT id FROM news WHERE id = ? AND status = 1' . self::tenantAnd(), [$newsId]);
        if (!$newsItem) {
            return ['success' => false, 'message' => '新闻不存在或未发布'];
        }

        // 评论开关（机构级）：新闻管理页可关，关闭后前端不渲染评论框，这里再做一道服务端拦截
        if (\Plugin\portal\ContentAdminService::getSetting('news_comments_enabled', '1') === '0') {
            return ['success' => false, 'message' => '评论功能已关闭'];
        }

        $nickname = trim((string)($user['real_name'] ?? '')) ?: trim((string)($user['username'] ?? '')) ?: '用户';

        $commentId = Db::insert('news_comments', [
            'news_id' => $newsId,
            'user_id' => (int)$user['id'],
            'nickname' => $nickname,
            'content' => $content,
            'like_count' => 0,
            'flower_count' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'tenant_id' => TenantResolver::id(),
        ]);

        if (!$commentId) {
            return ['success' => false, 'message' => '评论保存失败，请稍后重试'];
        }

        return self::list($newsId);
    }

    /** action_type=article_react → 去重 + 写 news_reactions + 回更 news 计数，返回 {success, article} */
    public static function react(int $newsId, string $reactionType, ?array $user): array
    {
        if (!$user || empty($user['id'])) {
            return ['success' => false, 'message' => '请先登录', 'need_login' => true];
        }
        if ($newsId <= 0 || !in_array($reactionType, ['like', 'flower'], true)) {
            return ['success' => false, 'message' => '参数错误'];
        }

        $newsItem = Db::first(
            'SELECT id, like_count, flower_count FROM news WHERE id = ? AND status = 1' . self::tenantAnd(),
            [$newsId]
        );
        if (!$newsItem) {
            return ['success' => false, 'message' => '新闻不存在'];
        }

        $identity = self::identity();
        if ($identity['user_id']) {
            $existing = Db::first(
                'SELECT id FROM news_reactions WHERE news_id = ? AND user_id = ? AND reaction_type = ?' . self::tenantAnd(),
                [$newsId, $identity['user_id'], $reactionType]
            );
        } else {
            $existing = Db::first(
                'SELECT id FROM news_reactions WHERE news_id = ? AND visitor_key = ? AND reaction_type = ?' . self::tenantAnd(),
                [$newsId, (string)$identity['visitor_key'], $reactionType]
            );
        }

        if ($existing) {
            return ['success' => false, 'message' => $reactionType === 'like' ? '您已点过赞' : '您已送过鲜花'];
        }

        $insertData = [
            'news_id' => $newsId,
            'reaction_type' => $reactionType,
            'created_at' => date('Y-m-d H:i:s'),
            'tenant_id' => TenantResolver::id(),
        ];
        if ($identity['user_id']) {
            $insertData['user_id'] = $identity['user_id'];
        } else {
            $insertData['visitor_key'] = $identity['visitor_key'];
        }
        Db::insert('news_reactions', $insertData);

        $countField = $reactionType === 'like' ? 'like_count' : 'flower_count';
        Db::update(
            'news',
            [$countField => (int)$newsItem[$countField] + 1],
            'id = ?',
            [$newsId]
        );

        return ['success' => true, 'article' => self::articleStats($newsId)];
    }

    private static function tenantAnd(): string
    {
        return ' AND tenant_id = ' . TenantResolver::id();
    }

    /** 等价旧 newsCommentFormatRows */
    private static function formatRows(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            if (!$row) {
                continue;
            }
            $result[] = [
                'id' => (int)$row['id'],
                'nickname' => $row['nickname'],
                'content' => $row['content'],
                'created_at' => $row['created_at'],
            ];
        }

        return $result;
    }
}
