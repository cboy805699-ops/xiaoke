<?php
/**
 * 消息列表（P10c 迁移自旧 pages/message_list.php）：
 * 分类筛选、未读/待确认角标、全部已读、一键删除（保留待确认购买）、单条删除、分页。
 */
use App\Core\Csrf;
use Plugin\portal\MessageService as S;
use Plugin\portal\PortalService;

require __DIR__ . '/_layout.php';
// 旧 renderFooter（modules/functions.php:3321）同页双角色：管理员/老师挂管理底栏、学员挂学员底栏。
// 迁移时写死学员底栏，管理端底栏「消息」点进来后整条底栏错配成学员菜单（用户报 2026-12-11）。
require_once __DIR__ . '/_admin_layout.php';
$isAdminCtx = in_array((int)\App\Auth\Session::get('role', 0), [2, 3], true);

portal_layout_header('消息通知', 'page-list page-messages', '/assets/portal/css/list-pages.css?v=20261211ab');
$typeIcon = static fn(int $type): array => S::typeIcon($type);
$buildPageUrl = static fn(int $p): string => $listUrl . '&type=' . (int)$msgType . '&page=' . $p;
?>
<div class="lp">
    <?php if (!empty($flash['message'])): ?>
    <div class="lp-alert <?= ($flash['type'] ?? '') === 'success' ? 'is-ok' : 'is-err' ?>" style="margin:10px 15px 0;padding:10px 12px;border-radius:10px;font-size:13px;background:<?= ($flash['type'] ?? '') === 'success' ? '#ecfdf5' : '#fff1f2' ?>;color:<?= ($flash['type'] ?? '') === 'success' ? '#047857' : '#be123c' ?>">
        <?= e((string)$flash['message']) ?>
    </div>
    <?php endif; ?>
    <div class="lp-bar msg-bar">
        <div class="msg-bar-bg" aria-hidden="true"></div>
        <div class="msg-bar-inner">
            <div class="msg-bar-left">
                <h1 class="lp-title"><i class="fa-solid fa-envelope"></i>消息</h1>
                <?php if ($pendingPurchaseCount > 0): ?>
                <span class="msg-bar-badge is-pending"><?= (int)$pendingPurchaseCount ?> 待确认</span>
                <?php elseif ($totalUnread > 0): ?>
                <span class="msg-bar-badge"><?= (int)$totalUnread ?> 未读</span>
                <?php endif; ?>
            </div>
            <div class="lp-tools">
                <form method="POST" class="msg-batch-form" action="<?= e($listUrl . '&type=' . (int)$msgType) ?>">
                    <?= Csrf::field() ?>
                    <button type="submit" name="mark_all_read" value="1"
                            class="msg-bar-link"
                            <?= $totalUnread > 0 ? '' : 'disabled' ?>
                            title="<?= e($totalUnread > 0 ? ($msgType > 0 ? '把「' . ($msgTypes[$msgType] ?? '') . '」分类下所有消息标为已读' : '把所有消息标为已读') : '没有未读消息') ?>">全部已读</button>
                    <button type="submit" name="delete_all" value="1"
                            class="msg-bar-link is-danger"
                            <?= $deletableCount > 0 ? '' : 'disabled' ?>
                            onclick="return confirm('<?= e($deleteConfirm) ?>');"
                            title="<?= e($deletableCount > 0 ? '删除' . ($msgType > 0 ? '「' . ($msgTypes[$msgType] ?? '') . '」分类下' : '全部') . ' ' . $deletableCount . ' 条消息' : '没有可删除的消息') ?>">一键删除</button>
                </form>
                <div class="lp-select" id="msgFilter">
                    <button type="button" class="lp-select-btn" id="msgFilterBtn" aria-expanded="false">
                        <span><?= e($msgTypes[$msgType] ?? '全部') ?></span>
                        <i class="fa-solid fa-chevron-down"></i>
                    </button>
                    <div class="lp-select-menu" id="msgFilterMenu">
                        <?php foreach ($msgTypes as $type => $label):
                            [$menuIco, $menuTone] = $typeIcon((int)$type);
                        ?>
                        <a class="lp-select-item <?= $msgType == $type ? 'is-on' : '' ?>"
                           href="<?= e($listUrl . '&type=' . (int)$type) ?>">
                            <i class="lp-select-ico <?= e($menuTone) ?> <?= e($menuIco) ?>" aria-hidden="true"></i>
                            <span><?= e($label) ?></span>
                            <?php if ($type > 0 && !empty($unreadCounts[$type])): ?>
                            <em class="lp-select-badge"><?= (int)$unreadCounts[$type] ?></em>
                            <?php endif; ?>
                            <?php if ($msgType == $type): ?><i class="fa-solid fa-check lp-select-check"></i><?php endif; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (empty($messages)): ?>
    <div class="lp-empty"><i class="fa-regular fa-envelope"></i><p>暂无消息</p></div>
    <?php else: ?>
    <div class="lp-feed">
        <?php foreach ($messages as $msg):
            [$ico, $tone] = $typeIcon((int)$msg['msg_type']);
            $preview = S::preview((string)$msg['content']);
            $unread = empty($msg['is_read']);
            $pending = S::isPending($msg);
            $needDot = $unread || $pending;
        ?>
        <div class="lp-row-wrap <?= $needDot ? 'is-unread' : '' ?> <?= $pending ? 'is-pending' : '' ?>">
            <a class="lp-row <?= $needDot ? 'is-unread' : '' ?> <?= $pending ? 'is-pending' : '' ?>"
               href="<?= e(\App\Tenant\TenantResolver::url('portal/message/detail/' . (int)$msg['id'])) ?>">
                <div class="lp-ico <?= e($tone) ?>">
                    <i class="<?= e($ico) ?>"></i>
                    <?php if ($pending): ?><span class="lp-ico-dot" aria-hidden="true"></span><?php endif; ?>
                </div>
                <div>
                    <div class="lp-row-hd">
                        <h3 class="lp-row-title">
                            <?php if ($pending): ?>
                            <i class="lp-pending-dot" aria-hidden="true"></i>
                            <?php elseif ($unread): ?>
                            <i class="lp-unread" aria-hidden="true"></i>
                            <?php endif; ?>
                            <?= e($msg['title']) ?>
                            <?php if ($pending): ?><em class="lp-pending-tag">待确认</em><?php endif; ?>
                        </h3>
                        <time class="lp-row-time"><?= e(PortalService::formatDate((string)$msg['created_at'], 'm/d H:i')) ?></time>
                    </div>
                    <p class="lp-row-body"><?= e($preview) ?></p>
                </div>
            </a>
            <form method="POST" class="lp-row-del" action="<?= e($listUrl . '&type=' . (int)$msgType . '&page=' . (int)$page) ?>" onsubmit="return confirm('确定删除这条消息吗？');">
                <?= Csrf::field() ?>
                <input type="hidden" name="delete_message" value="<?= (int)$msg['id'] ?>">
                <button type="submit" class="lp-del-btn" title="删除" aria-label="删除">
                    <i class="fa-solid fa-trash-can"></i>
                </button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <div class="pagination-inner">
            <div class="pagination-nav-group">
                <?php if ($page > 1): ?>
                <a href="<?= e($buildPageUrl(1)) ?>" class="pagination-nav-btn" title="首页">首页</a>
                <?php else: ?>
                <span class="pagination-nav-btn is-disabled">首页</span>
                <?php endif; ?>
            </div>
            <div class="pagination-pages">
                <label class="pagination-jump" for="paginationJumpMessage">
                    <span class="pagination-jump-label">全部</span>
                    <select id="paginationJumpMessage" class="pagination-jump-select" aria-label="跳转到页码"
                            onchange="if(this.value){window.location.href=this.value;}">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <option value="<?= e($buildPageUrl($i)) ?>"<?= $i === $page ? ' selected' : '' ?>>第<?= $i ?>页</option>
                        <?php endfor; ?>
                    </select>
                </label>
            </div>
            <div class="pagination-nav-group is-end">
                <?php if ($page < $totalPages): ?>
                <a href="<?= e($buildPageUrl($totalPages)) ?>" class="pagination-nav-btn" title="尾页">尾页</a>
                <?php else: ?>
                <span class="pagination-nav-btn is-disabled">尾页</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<script>
(function () {
  var wrap = document.getElementById('msgFilter');
  var btn = document.getElementById('msgFilterBtn');
  if (!wrap || !btn) return;
  btn.addEventListener('click', function (e) {
    e.preventDefault(); e.stopPropagation();
    wrap.classList.toggle('is-open');
    btn.setAttribute('aria-expanded', wrap.classList.contains('is-open') ? 'true' : 'false');
  });
  document.addEventListener('click', function (e) {
    if (!wrap.contains(e.target)) {
      wrap.classList.remove('is-open');
      btn.setAttribute('aria-expanded', 'false');
    }
  });
})();
</script>

<?php if ($isAdminCtx) { admin_layout_footer_nav(); } else { portal_layout_footer('messages'); } ?>
