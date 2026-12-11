<?php
/**
 * 学生门户首页（P10a，迁移自旧 pages/home.php L239-847）：
 * banner 轮播 / 班级通知（跑马灯 + 详情/列表双弹窗）/ 四宫格快捷入口
 * （登录态三分支 + 套餐门控）/ 精选公开课横滑（cms.video）/ 校园动态（cms.news）。
 * 与旧版差异：链接统一经 PortalPlugin::menuUrl 映射（已迁移跳新框架，未迁移跳旧站）。
 *
 * @var array  $banners
 * @var array  $news
 * @var array  $newsCarousel
 * @var array|null $newsFeature
 * @var array  $newsList
 * @var array  $videos
 * @var array  $classNotices
 * @var array  $allClassNotices
 * @var bool   $isLoggedIn
 * @var bool   $isStaff
 */
use App\Tenant\FeatureGate;
use App\Tenant\TenantResolver;
use Plugin\portal\PortalPlugin;
use Plugin\portal\PortalService;

require __DIR__ . '/_layout.php';
// 旧 renderFooter（modules/functions.php:3321）同页双角色：管理员/老师看首页挂管理底栏、
// 学员挂学员底栏。迁移时写死学员底栏，管理员看首页底栏错配成学员菜单（用户报 2026-12-11）。
require_once __DIR__ . '/_admin_layout.php';
$isAdminCtx = in_array((int)\App\Auth\Session::get('role', 0), [2, 3], true);
portal_layout_header($pageTitle ?? '首页', $bodyClass ?? '', $extraCssFile ?? '');
?>
<div class="hs-page">
    <section class="hs-hero<?= !empty($banners) ? ' has-banner' : '' ?>">
        <?php if (!empty($banners)): ?>
        <div class="home-swiper">
            <div class="home-swiper-slider" id="bannerSlider">
                <?php foreach ($banners as $b):
                    $bannerLink = trim((string)($b['link_url'] ?? ''));
                    $bannerSafe = $bannerLink !== '' && PortalService::isValidExternalUrl($bannerLink);
                    $bannerTitle = trim((string)($b['title'] ?? ''));
                    $bannerDesc = trim((string)($b['description'] ?? ''));
                ?>
                <div class="home-swiper-slide"<?= $bannerSafe ? ' onclick="location.href=\'' . e($bannerLink) . '\'"' : '' ?>>
                    <img src="<?= e($b['image_path']) ?>" alt="<?= e($bannerTitle) ?>">
                    <?php if ($bannerTitle !== '' || $bannerDesc !== ''): ?>
                    <div class="hs-hero-caption">
                        <?php if ($bannerTitle !== ''): ?>
                        <h1><?= e($bannerTitle) ?></h1>
                        <?php endif; ?>
                        <?php if ($bannerDesc !== ''): ?>
                        <p><?= e($bannerDesc) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($banners) > 1): ?>
            <div class="home-swiper-dots" id="bannerDots">
                <?php foreach ($banners as $i => $b): ?>
                <span class="home-swiper-dot <?= $i == 0 ? 'active' : '' ?>" onclick="goToSlide(<?= $i ?>)"></span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="hs-hero-brand">
            <span class="hs-hero-kicker">本周课表已更新</span>
            <h1>学编程，从一节好课开始</h1>
            <p>选课 · 作业 · 打卡，家长也能一眼看懂进度</p>
        </div>
        <?php endif; ?>
    </section>

    <div class="hs-body">
        <section class="hs-dock">
            <?php if (!empty($classNotices)): ?>
            <div class="hs-notice">
                <span class="hs-notice-ico"><i class="fa-solid fa-bullhorn"></i></span>
                <div class="hs-notice-txt notice-text" id="homeNoticeTickerText" onclick="openHomeNoticeModal()"><?= e($classNotices[0]['title']) ?></div>
                <button type="button" class="hs-notice-more" onclick="openHomeNoticeListModal()">全部</button>
            </div>
            <?php endif; ?>

            <div class="hs-acts">
                <?php
                $shortcuts = [
                    ['icon' => 'fa-clock', 'tone' => 'a1', 'label' => '修改上课时间', 'action' => 'select_course_time', 'url' => 'index.php?action=select_course_time'],
                    ['icon' => 'fa-book-open', 'tone' => 'a2', 'label' => '我的课程', 'action' => 'my_courses', 'url' => 'index.php?action=my_courses'],
                    ['icon' => 'fa-pen-to-square', 'tone' => 'a3', 'label' => '我的作业', 'action' => 'homework_list', 'url' => 'index.php?action=homework_list'],
                    ['icon' => 'fa-calendar-check', 'tone' => 'a4', 'label' => '打卡任务', 'action' => 'checkin_task_student', 'url' => 'index.php?action=checkin_task_student'],
                ];
                foreach ($shortcuts as $item):
                    if (!empty($item['action'])) {
                        if ($isLoggedIn && !PortalPlugin::canAccessAction($item['action'])) {
                            continue;
                        }
                        if (!$isLoggedIn) {
                            $tenantGate = [
                                'course_list' => 'course.manage',
                                'homework_list' => 'homework.student',
                                'checkin_task_student' => 'checkin.student',
                            ];
                            $feat = $tenantGate[$item['action']] ?? null;
                            if ($feat !== null && !FeatureGate::tenantHasFeature($feat)) {
                                continue;
                            }
                        }
                    }
                    if ($isLoggedIn) {
                        $href = PortalPlugin::menuUrl($item['url']);
                        $onclick = '';
                    } elseif ($isStaff) {
                        $href = TenantResolver::legacyUrl('index');
                        $onclick = '';
                    } else {
                        $href = 'javascript:void(0)';
                        $onclick = ' onclick="openLoginModal(); return false;"';
                    }
                ?>
                <a href="<?= e($href) ?>" class="hs-act"<?= $onclick ?>>
                    <span class="hs-act-ico <?= $item['tone'] ?>"><i class="fa-solid <?= $item['icon'] ?>"></i></span>
                    <span><?= e($item['label']) ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </section>

        <?php if (FeatureGate::tenantHasFeature('cms.video')): ?>
        <section class="hs-block">
            <div class="hs-block-hd">
                <h2 class="hs-block-title">精选课程</h2>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=public_course_list')) ?>" class="hs-block-more">更多 <i class="fa-solid fa-chevron-right"></i></a>
            </div>
            <?php if (!empty($videos)): ?>
            <div class="hs-course-carousel" id="hsCourseCarousel" data-count="<?= count($videos) ?>">
                <div class="hs-course-viewport">
                    <div class="hs-course-track" id="hsCourseTrack">
                        <?php foreach ($videos as $vi => $v):
                            $tone = ['', 'c2', 'c3'][$vi % 3];
                        ?>
                        <div class="hs-course-slide">
                            <article class="hs-course<?= $vi === 0 ? ' is-active' : '' ?>"
                                     data-index="<?= (int)$vi ?>"
                                     onclick="openVideoModal('<?= e($v['video_path']) ?>', '<?= e($v['title']) ?>', '<?= e($v['cover_image'] ?? '') ?>')">
                                <div class="hs-course-cover <?= $tone ?>">
                                    <?php if (!empty($v['cover_image'])): ?>
                                    <img src="<?= e($v['cover_image']) ?>" alt="">
                                    <?php else: ?>
                                    <div class="hs-course-cover-fallback"><i class="fa-solid fa-play"></i></div>
                                    <?php endif; ?>
                                    <span class="hs-course-badge">免费试看</span>
                                    <span class="hs-course-play"><i class="fa-solid fa-play"></i></span>
                                </div>
                                <div class="hs-course-meta">
                                    <h3><?= e($v['title']) ?></h3>
                                    <p>公开课 · 随时可学</p>
                                </div>
                            </article>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button type="button" class="hs-course-nav is-prev" id="hsCoursePrev" aria-label="上一门">
                    <i class="fa-solid fa-chevron-left"></i>
                </button>
                <button type="button" class="hs-course-nav is-next" id="hsCourseNext" aria-label="下一门">
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
                <?php if (count($videos) > 1): ?>
                <div class="hs-course-dots" id="hsCourseDots">
                    <?php foreach ($videos as $vi => $v): ?>
                    <button type="button" class="hs-course-dot<?= $vi === 0 ? ' is-active' : '' ?>" data-index="<?= (int)$vi ?>" aria-label="第<?= (int)$vi + 1 ?>门"></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="hs-empty">
                <i class="fa-solid fa-play-circle"></i>
                <p>暂无公开课程</p>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=course_list')) ?>">去选购课程</a>
            </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="hs-block">
            <div class="hs-block-hd">
                <h2 class="hs-block-title">校园动态</h2>
                <?php if (FeatureGate::tenantHasFeature('cms.news')): ?>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=news_list_public')) ?>" class="hs-block-more">更多 <i class="fa-solid fa-chevron-right"></i></a>
                <?php endif; ?>
            </div>
            <?php if (!FeatureGate::tenantHasFeature('cms.news')): ?>
            <div class="hs-empty">
                <i class="fa-solid fa-newspaper"></i>
                <p>新闻资讯暂未开通</p>
            </div>
            <?php elseif ($newsFeature || !empty($newsList)): ?>
                <?php if ($newsFeature): ?>
                <a class="hs-news-feature" href="<?= e(PortalPlugin::menuUrl('index.php?action=news_detail&id=' . (int)$newsFeature['id'])) ?>">
                    <?php if (!empty($newsFeature['cover_image'])): ?>
                    <img src="<?= e($newsFeature['cover_image']) ?>" alt="">
                    <?php endif; ?>
                    <span class="tag">头条</span>
                    <h3><?= e($newsFeature['title']) ?></h3>
                </a>
                <?php endif; ?>
                <?php if (!empty($newsList)): ?>
                <div class="hs-news-list">
                    <?php foreach ($newsList as $n): ?>
                    <a class="hs-news-item" href="<?= e(PortalPlugin::menuUrl('index.php?action=news_detail&id=' . (int)$n['id'])) ?>">
                        <h4><?= e($n['title']) ?></h4>
                        <time><?= e(PortalService::formatDate((string)($n['published_at'] ?? $n['created_at'] ?? ''), 'm/d')) ?></time>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php else: ?>
            <div class="hs-empty">
                <i class="fa-solid fa-newspaper"></i>
                <p>暂无动态，敬请期待</p>
            </div>
            <?php endif; ?>
        </section>
    </div>
</div>

    <!-- 视频弹框 -->
    <div id="videoModal" class="home-video-modal" onclick="closeVideoModal(event)">
        <div class="home-video-modal-content" onclick="event.stopPropagation()">
            <div class="home-video-modal-header">
                <span id="videoModalTitle"></span>
                <span class="home-video-modal-close" onclick="closeVideoModal()">&times;</span>
            </div>
            <video id="videoPlayer" controls playsinline></video>
        </div>
    </div>

    <!-- 通知详情弹框 -->
    <div id="homeNoticeDetailModal" class="notice-modal-overlay" onclick="closeHomeNoticeModal(event)">
        <div class="notice-modal-content" onclick="event.stopPropagation()">
            <div class="notice-modal-header">
                <span class="notice-modal-title" id="homeNoticeModalTitle"><i class="fa-solid fa-bullhorn"></i> 通知详情</span>
                <span class="notice-modal-close" onclick="closeHomeNoticeModal()">&times;</span>
            </div>
            <div class="notice-modal-body">
                <div class="notice-modal-text" id="homeNoticeModalContent"></div>
            </div>
        </div>
    </div>

    <!-- 通知列表弹框 -->
    <div id="homeNoticeListModal" class="notice-modal-overlay" onclick="closeHomeNoticeListModal(event)">
        <div class="notice-modal-content notice-list-modal-content" onclick="event.stopPropagation()">
            <div class="notice-modal-header notice-list-modal-header">
                <button type="button" class="notice-list-back-btn" id="homeNoticeListBackBtn" onclick="backToHomeNoticeList()">
                    <i class="fa-solid fa-chevron-left"></i> 返回
                </button>
                <span class="notice-modal-title" id="homeNoticeListModalTitle"><i class="fa-solid fa-list"></i> 通知列表</span>
                <span class="notice-modal-close" onclick="closeHomeNoticeListModal()">&times;</span>
            </div>
            <div class="notice-list-panel" id="homeNoticeListPanel">
                <div class="notice-list-modal-body" id="homeNoticeListContainer"></div>
                <div class="notice-list-pagination" id="homeNoticeListPagination"></div>
            </div>
            <div class="notice-detail-panel" id="homeNoticeListDetailPanel">
                <div class="notice-modal-body">
                    <div class="notice-detail-title" id="homeNoticeListDetailTitle"></div>
                    <div class="notice-modal-text" id="homeNoticeListDetailContent"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
    var currentSlide = 0;
    var totalSlides = <?= count($banners) ?>;
    var slider = document.getElementById('bannerSlider');
    var dots = document.querySelectorAll('.home-swiper-dot');

    function goToSlide(index) {
        currentSlide = index;
        if (slider) {
            slider.style.transform = 'translateX(-' + (index * 100) + '%)';
        }
        dots.forEach(function(dot, i) {
            dot.classList.toggle('active', i === index);
        });
    }

    function nextSlide() {
        if (totalSlides > 1) {
            currentSlide = (currentSlide + 1) % totalSlides;
            goToSlide(currentSlide);
        }
    }

    if (totalSlides > 1) {
        setInterval(nextSlide, 4000);
    }

    (function initCourseCarousel() {
        var root = document.getElementById('hsCourseCarousel');
        var track = document.getElementById('hsCourseTrack');
        if (!root || !track) return;

        var cards = Array.prototype.slice.call(track.querySelectorAll('.hs-course'));
        var dots = Array.prototype.slice.call(root.querySelectorAll('.hs-course-dot'));
        var prevBtn = document.getElementById('hsCoursePrev');
        var nextBtn = document.getElementById('hsCourseNext');
        var total = cards.length;
        var index = 0;
        var touchStartX = 0;
        var touchDeltaX = 0;

        if (total <= 0) return;

        function goTo(i) {
            index = ((i % total) + total) % total;
            track.style.transform = 'translateX(-' + (index * 100) + '%)';
            cards.forEach(function(card, idx) {
                card.classList.toggle('is-active', idx === index);
            });
            dots.forEach(function(dot, idx) {
                dot.classList.toggle('is-active', idx === index);
            });
        }

        function next() { goTo(index + 1); }
        function prev() { goTo(index - 1); }

        if (prevBtn) prevBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            prev();
        });
        if (nextBtn) nextBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            next();
        });
        dots.forEach(function(dot) {
            dot.addEventListener('click', function(e) {
                e.preventDefault();
                goTo(parseInt(dot.getAttribute('data-index'), 10) || 0);
            });
        });

        var viewport = root.querySelector('.hs-course-viewport');
        if (viewport && total > 1) {
            viewport.addEventListener('touchstart', function(e) {
                touchStartX = e.touches[0].clientX;
                touchDeltaX = 0;
            }, { passive: true });
            viewport.addEventListener('touchmove', function(e) {
                touchDeltaX = e.touches[0].clientX - touchStartX;
            }, { passive: true });
            viewport.addEventListener('touchend', function() {
                if (Math.abs(touchDeltaX) > 40) {
                    if (touchDeltaX < 0) next();
                    else prev();
                }
                touchDeltaX = 0;
            });
        }

        goTo(0);
    })();

    var currentNewsSlide = 0;
    var totalNewsSlides = <?= count($newsCarousel) ?>;
    var newsSlider = document.getElementById('newsSlider');
    var newsDots = document.querySelectorAll('.home-news-dot');
    var newsSwiper = document.getElementById('homeNewsSwiper');
    var newsTouchStartX = 0;
    var newsTouchDeltaX = 0;

    function goToNewsSlide(index) {
        if (!newsSlider || totalNewsSlides <= 0) return;
        currentNewsSlide = index;
        newsSlider.style.transform = 'translateX(-' + (index * 100) + '%)';
        newsDots.forEach(function(dot, i) {
            dot.classList.toggle('active', i === index);
        });
    }

    function nextNewsSlide() {
        if (totalNewsSlides > 1) {
            currentNewsSlide = (currentNewsSlide + 1) % totalNewsSlides;
            goToNewsSlide(currentNewsSlide);
        }
    }

    if (totalNewsSlides > 1) {
        setInterval(nextNewsSlide, 5000);

        if (newsSwiper) {
            newsSwiper.addEventListener('touchstart', function(e) {
                newsTouchStartX = e.touches[0].clientX;
                newsTouchDeltaX = 0;
            }, { passive: true });

            newsSwiper.addEventListener('touchmove', function(e) {
                newsTouchDeltaX = e.touches[0].clientX - newsTouchStartX;
            }, { passive: true });

            newsSwiper.addEventListener('touchend', function() {
                if (Math.abs(newsTouchDeltaX) < 40) return;
                if (newsTouchDeltaX < 0 && currentNewsSlide < totalNewsSlides - 1) {
                    goToNewsSlide(currentNewsSlide + 1);
                } else if (newsTouchDeltaX > 0 && currentNewsSlide > 0) {
                    goToNewsSlide(currentNewsSlide - 1);
                }
            });
        }
    }

    function openVideoModal(videoUrl, title, poster) {
        var modal = document.getElementById('videoModal');
        var player = document.getElementById('videoPlayer');
        var titleEl = document.getElementById('videoModalTitle');
        titleEl.textContent = title;
        player.src = videoUrl;
        if (poster) player.poster = poster;
        modal.classList.add('active');
        player.play();
    }

    function closeVideoModal(event) {
        if (event && event.target !== event.currentTarget) return;
        var modal = document.getElementById('videoModal');
        var player = document.getElementById('videoPlayer');
        modal.classList.remove('active');
        player.pause();
        player.src = '';
    }

    var homeNoticeList = <?= json_encode(array_values(array_map(function ($n) {
        return [
            'id' => $n['id'],
            'title' => $n['title'],
            'content' => $n['content'] ?? $n['title'],
        ];
    }, $classNotices)), JSON_UNESCAPED_UNICODE) ?>;
    var homeAllNoticeList = <?= json_encode(array_values(array_map(function ($n) {
        return [
            'id' => $n['id'],
            'title' => $n['title'],
            'content' => $n['content'] ?? $n['title'],
            'created_at' => $n['created_at'] ?? '',
        ];
    }, $allClassNotices)), JSON_UNESCAPED_UNICODE) ?>;
    var homeNoticeIndex = 0;
    var homeNoticeTimer = null;
    var homeNoticeListPage = 1;
    var homeNoticeListPerPage = 6;

    function showHomeNoticeTicker(index, animate) {
        var el = document.getElementById('homeNoticeTickerText');
        if (!el || !homeNoticeList.length) return;
        var notice = homeNoticeList[index];
        if (animate) {
            el.classList.add('fade-out');
            setTimeout(function() {
                el.textContent = notice.title;
                el.classList.remove('fade-out');
            }, 300);
        } else {
            el.textContent = notice.title;
        }
    }

    function initHomeNoticeTicker() {
        if (!homeNoticeList.length) return;
        showHomeNoticeTicker(0, false);
        if (homeNoticeList.length > 1) {
            homeNoticeTimer = setInterval(function() {
                homeNoticeIndex = (homeNoticeIndex + 1) % homeNoticeList.length;
                showHomeNoticeTicker(homeNoticeIndex, true);
            }, 5000);
        }
    }

    function escapeHomeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function openHomeNoticeModal() {
        if (!homeNoticeList.length) return;
        closeHomeNoticeListModal();
        showHomeNoticeDetail(homeNoticeList[homeNoticeIndex]);
    }

    function showHomeNoticeDetail(notice) {
        var modal = document.getElementById('homeNoticeDetailModal');
        var titleEl = document.getElementById('homeNoticeModalTitle');
        var contentEl = document.getElementById('homeNoticeModalContent');
        if (!modal || !notice) return;
        if (titleEl) {
            titleEl.innerHTML = '<i class="fa-solid fa-bullhorn"></i> ' + escapeHomeHtml(notice.title);
        }
        if (contentEl) {
            contentEl.textContent = notice.content || notice.title;
        }
        modal.classList.add('active');
    }

    function closeHomeNoticeModal(event) {
        if (event && event.target !== event.currentTarget) return;
        var modal = document.getElementById('homeNoticeDetailModal');
        var listModal = document.getElementById('homeNoticeListModal');
        if (modal) {
            modal.classList.remove('active');
            if (!listModal || !listModal.classList.contains('active')) {
            }
        }
    }

    function closeHomeNoticeListModal(event) {
        if (event && event.target !== event.currentTarget) return;
        var modal = document.getElementById('homeNoticeListModal');
        var detailModal = document.getElementById('homeNoticeDetailModal');
        if (modal) {
            modal.classList.remove('active');
            showHomeNoticeListView();
            if (!detailModal || !detailModal.classList.contains('active')) {
            }
        }
    }

    function openHomeNoticeListModal() {
        closeHomeNoticeModal();
        homeNoticeListPage = 1;
        showHomeNoticeListView();
        renderHomeNoticeListPage();
        var modal = document.getElementById('homeNoticeListModal');
        if (modal) {
            modal.classList.add('active');
        }
    }

    function showHomeNoticeListView() {
        var listPanel = document.getElementById('homeNoticeListPanel');
        var detailPanel = document.getElementById('homeNoticeListDetailPanel');
        var backBtn = document.getElementById('homeNoticeListBackBtn');
        var titleEl = document.getElementById('homeNoticeListModalTitle');
        if (listPanel) listPanel.classList.remove('hidden');
        if (detailPanel) detailPanel.classList.remove('active');
        if (backBtn) backBtn.classList.remove('active');
        if (titleEl) titleEl.innerHTML = '<i class="fa-solid fa-list"></i> 通知列表';
    }

    function showHomeNoticeListDetailView(notice) {
        var listPanel = document.getElementById('homeNoticeListPanel');
        var detailPanel = document.getElementById('homeNoticeListDetailPanel');
        var backBtn = document.getElementById('homeNoticeListBackBtn');
        var titleEl = document.getElementById('homeNoticeListModalTitle');
        var detailTitle = document.getElementById('homeNoticeListDetailTitle');
        var detailContent = document.getElementById('homeNoticeListDetailContent');
        if (!notice) return;
        if (listPanel) listPanel.classList.add('hidden');
        if (detailPanel) detailPanel.classList.add('active');
        if (backBtn) backBtn.classList.add('active');
        if (titleEl) titleEl.innerHTML = '<i class="fa-solid fa-bullhorn"></i> 通知详情';
        if (detailTitle) detailTitle.textContent = notice.title;
        if (detailContent) detailContent.textContent = notice.content || notice.title;
    }

    function backToHomeNoticeList() {
        showHomeNoticeListView();
    }

    function renderHomeNoticeListPage() {
        var container = document.getElementById('homeNoticeListContainer');
        var pagination = document.getElementById('homeNoticeListPagination');
        if (!container || !pagination) return;

        var total = homeAllNoticeList.length;
        var totalPages = Math.max(1, Math.ceil(total / homeNoticeListPerPage));
        if (homeNoticeListPage > totalPages) homeNoticeListPage = totalPages;
        if (homeNoticeListPage < 1) homeNoticeListPage = 1;

        var start = (homeNoticeListPage - 1) * homeNoticeListPerPage;
        var pageItems = homeAllNoticeList.slice(start, start + homeNoticeListPerPage);

        if (!pageItems.length) {
            container.innerHTML = '<div class="notice-list-empty"><i class="fa-solid fa-bell-slash"></i>暂无通知</div>';
            pagination.innerHTML = '';
            return;
        }

        container.innerHTML = pageItems.map(function(notice, idx) {
            var globalIndex = start + idx;
            var timeText = notice.created_at ? notice.created_at.substring(0, 16) : '';
            return '<div class="notice-list-item" onclick="openHomeNoticeDetailFromList(' + globalIndex + ')">' +
                '<div class="notice-list-item-ico"><i class="fa-solid fa-bullhorn"></i></div>' +
                '<div class="notice-list-item-main">' +
                    '<div class="notice-list-item-title">' + escapeHomeHtml(notice.title) + '</div>' +
                    (timeText ? '<div class="notice-list-item-time"><i class="fa-solid fa-clock"></i>' + escapeHomeHtml(timeText) + '</div>' : '') +
                '</div>' +
                '<div class="notice-list-item-arrow"><i class="fa-solid fa-chevron-right"></i></div>' +
                '</div>';
        }).join('');

        var html = '';
        html += '<button type="button" onclick="changeHomeNoticeListPage(' + (homeNoticeListPage - 1) + ')"' + (homeNoticeListPage <= 1 ? ' disabled' : '') + '>上一页</button>';
        for (var i = 1; i <= totalPages; i++) {
            if (totalPages > 5 && Math.abs(i - homeNoticeListPage) > 2 && i !== 1 && i !== totalPages) {
                if (i === 2 || i === totalPages - 1) html += '<span>...</span>';
                continue;
            }
            if (i === homeNoticeListPage) {
                html += '<span class="active">' + i + '</span>';
            } else {
                html += '<button type="button" onclick="changeHomeNoticeListPage(' + i + ')">' + i + '</button>';
            }
        }
        html += '<button type="button" onclick="changeHomeNoticeListPage(' + (homeNoticeListPage + 1) + ')"' + (homeNoticeListPage >= totalPages ? ' disabled' : '') + '>下一页</button>';
        pagination.innerHTML = html;
    }

    function changeHomeNoticeListPage(page) {
        var totalPages = Math.max(1, Math.ceil(homeAllNoticeList.length / homeNoticeListPerPage));
        if (page < 1 || page > totalPages) return;
        homeNoticeListPage = page;
        renderHomeNoticeListPage();
    }

    function openHomeNoticeDetailFromList(index) {
        if (!homeAllNoticeList[index]) return;
        showHomeNoticeListDetailView(homeAllNoticeList[index]);
    }

    initHomeNoticeTicker();
    </script>

<?php if ($isAdminCtx) { admin_layout_footer_nav(); } else { portal_layout_footer('home'); } ?>
