document.addEventListener('DOMContentLoaded', function() {
    initToast();
    initModals();
    initModalScrollLock();
    initForms();
    initSmoothScroll();
    initStudentNav();
    initAdminNav();
});

/**
 * 弹窗打开时锁定背景页面滚动。
 * 页面里弹窗有多类开关方式：加 .active/.open/.is-open 类，或直接改 style.display；
 * 这里集中监视各类弹窗遮罩元素，任一处于可视状态即锁住 body，关闭后恢复原滚动位置。
 * 注意：页面代码不要再自行设置 body.style.overflow —— 那会把文档滚动位置钳制为 0，
 * 导致关闭弹窗后页面跳回顶部。
 */
var MODAL_OVERLAY_SELECTOR = '.modal-overlay, .is-modal-overlay, .notice-modal-overlay, .success-modal-overlay, .avatar-pick-modal, .cr-sheet, .cr-detail-modal';
var modalScrollLockState = { locked: false, scrollY: 0, lastY: 0 };

function isModalOverlayVisible(el) {
    if (!el || !el.classList) return false;
    var cs = window.getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility === 'hidden') return false;
    return el.classList.contains('active') || el.classList.contains('open') || el.classList.contains('is-open')
        || (el.style && el.style.display && el.style.display !== 'none');
}

function hasVisibleModalOverlay() {
    var overlays = document.querySelectorAll(MODAL_OVERLAY_SELECTOR);
    for (var i = 0; i < overlays.length; i++) {
        if (isModalOverlayVisible(overlays[i])) return true;
    }
    return false;
}

function applyBodyScrollLock(lock) {
    var body = document.body;
    if (lock) {
        if (modalScrollLockState.locked) return;
        var scrollY = window.scrollY || window.pageYOffset || 0;
        // 兜底：若打开弹窗的链路里有代码先把滚动位置清零，用最近一次跟踪到的位置恢复
        if (!scrollY && modalScrollLockState.lastY > 0) scrollY = modalScrollLockState.lastY;
        body.classList.add('body-modal-locked');
        body.style.position = 'fixed';
        body.style.top = (-scrollY) + 'px';
        body.style.left = '0';
        body.style.right = '0';
        body.style.width = '100%';
        modalScrollLockState.locked = true;
        modalScrollLockState.scrollY = scrollY;
    } else {
        if (!modalScrollLockState.locked) return;
        body.classList.remove('body-modal-locked');
        body.style.position = '';
        body.style.top = '';
        body.style.left = '';
        body.style.right = '';
        body.style.width = '';
        modalScrollLockState.locked = false;
        window.scrollTo(0, modalScrollLockState.scrollY);
    }
}

function refreshModalScrollLock() {
    applyBodyScrollLock(hasVisibleModalOverlay());
}

function initModalScrollLock() {
    refreshModalScrollLock();
    window.addEventListener('scroll', function() {
        var y = window.scrollY || window.pageYOffset
            || (document.scrollingElement ? document.scrollingElement.scrollTop : 0) || 0;
        modalScrollLockState.lastY = y;
    }, { passive: true });
    if (typeof MutationObserver === 'undefined') return;
    var pending = null;
    var observer = new MutationObserver(function() {
        if (pending) return;
        pending = setTimeout(function() {
            pending = null;
            refreshModalScrollLock();
        }, 30);
    });
    observer.observe(document.body, {
        attributes: true,
        attributeFilter: ['class', 'style'],
        subtree: true,
        childList: true
    });
}

function initStudentNav() {
    document.addEventListener('click', function(e) {
        var dropdownMenu = document.getElementById('studentDropdownMenu');
        var menuBtn = e.target.closest('.menu-circle-btn');
        if (dropdownMenu && !menuBtn && !dropdownMenu.contains(e.target)) {
            dropdownMenu.classList.remove('active');
        }

        var msgPopup = document.getElementById('msgPopup');
        var msgBtn = e.target.closest('.msg-popup-wrap .msg-circle-btn');
        var msgWrap = e.target.closest('.msg-popup-wrap');
        if (msgPopup && !msgBtn && !msgWrap && !msgPopup.contains(e.target)) {
            msgPopup.classList.remove('active');
            resetMsgPopupPosition(msgPopup);
        }

        var userPopup = document.getElementById('userPopup');
        var userBtn = e.target.closest('.student-header:not(.admin-header) .avatar-btn');
        if (userPopup && !userBtn && !userPopup.contains(e.target)) {
            userPopup.classList.remove('active');
        }
    });

    window.addEventListener('resize', function() {
        var popup = document.getElementById('msgPopup');
        var btn = document.querySelector('.msg-popup-wrap .msg-circle-btn');
        if (popup && popup.classList.contains('active')) {
            positionMsgPopup(popup, btn);
        }
    });
}

function toggleStudentDropdown() {
    var menu = document.getElementById('studentDropdownMenu');
    if (!menu) return;
    menu.classList.toggle('active');
    closeStudentPopups(['dropdown']);
}

function toggleUserPopup() {
    var popup = document.getElementById('userPopup');
    if (!popup) return;
    popup.classList.toggle('active');
    closeStudentPopups(['user']);
}

function closeUserPopup() {
    var popup = document.getElementById('userPopup');
    if (popup) popup.classList.remove('active');
}

function toggleMsgPopup() {
    var popup = document.getElementById('msgPopup');
    var btn = document.querySelector('.msg-popup-wrap .msg-circle-btn');
    if (!popup) return;
    var willOpen = !popup.classList.contains('active');
    popup.classList.toggle('active');
    closeStudentPopups(['msg']);
    var campusMenu = document.getElementById('campusSwitcherMenu');
    var campusWrap = document.querySelector('.admin-header .logo-text-wrap');
    if (campusMenu) campusMenu.classList.remove('is-open');
    if (campusWrap) campusWrap.classList.remove('is-campus-open');
    var adminPopup = document.getElementById('userPopupAdmin');
    if (adminPopup) adminPopup.classList.remove('active');
    if (willOpen) {
        positionMsgPopup(popup, btn);
    } else {
        resetMsgPopupPosition(popup);
    }
}

function closeMsgPopup() {
    var popup = document.getElementById('msgPopup');
    if (popup) {
        popup.classList.remove('active');
        resetMsgPopupPosition(popup);
    }
}

function positionMsgPopup(popup, btn) {
    if (!popup || !btn) return;
    var rect = btn.getBoundingClientRect();
    var width = Math.min(280, Math.max(220, window.innerWidth - 24));
    var left = rect.right - width;
    left = Math.max(12, Math.min(left, window.innerWidth - width - 12));
    popup.classList.add('is-fixed');
    popup.style.width = width + 'px';
    popup.style.top = (rect.bottom + 8) + 'px';
    popup.style.left = left + 'px';
    popup.style.right = 'auto';
}

function resetMsgPopupPosition(popup) {
    if (!popup) return;
    popup.classList.remove('is-fixed');
    popup.style.width = '';
    popup.style.top = '';
    popup.style.left = '';
    popup.style.right = '';
}

function closeStudentPopups(except) {
    except = except || [];
    if (except.indexOf('dropdown') === -1) {
        var menu = document.getElementById('studentDropdownMenu');
        if (menu) menu.classList.remove('active');
    }
    if (except.indexOf('user') === -1) {
        closeUserPopup();
    }
    if (except.indexOf('msg') === -1) {
        closeMsgPopup();
    }
}

function toggleDropdown() {
    var menu = document.getElementById('dropdownMenu');
    if (!menu) return;
    menu.classList.toggle('show');
}

function openLoginModal() {
    var modal = document.getElementById('loginModal');
    if (!modal) {
        window.location.href = window.xkLoginUrl || 'index.php?action=login';
        return;
    }
    var errorEl = document.getElementById('loginModalError');
    if (errorEl) {
        errorEl.style.display = 'none';
        errorEl.textContent = '';
    }
    modal.classList.add('active');
    closeStudentPopups();
    var usernameInput = document.getElementById('loginModalUsername');
    if (usernameInput) {
        setTimeout(function() { usernameInput.focus(); }, 100);
    }
}

function closeLoginModal(event) {
    if (event && event.target !== event.currentTarget) return;
    var modal = document.getElementById('loginModal');
    if (modal) {
        modal.classList.remove('active');
    }
}

function submitLoginModal(event) {
    event.preventDefault();
    var form = document.getElementById('loginModalForm');
    var submitBtn = document.getElementById('loginModalSubmit');
    var errorEl = document.getElementById('loginModalError');
    if (!form || !submitBtn) return false;

    var formData = new FormData(form);
    submitBtn.disabled = true;
    submitBtn.textContent = '登录中...';
    if (errorEl) {
        errorEl.style.display = 'none';
    }

    fetch('index.php?action=login_ajax', {
        method: 'POST',
        body: formData
    })
    .then(function(response) { return response.json(); })
    .then(function(data) {
        if (data.success) {
            if (window.location.search.indexOf('action=news_detail') !== -1) {
                window.location.reload();
                return;
            }
            window.location.href = data.redirect || 'index.php?action=home';
            return;
        }
        if (errorEl) {
            errorEl.textContent = data.message || '登录失败';
            errorEl.style.display = 'block';
        }
        submitBtn.disabled = false;
        submitBtn.textContent = '登录';
    })
    .catch(function() {
        if (errorEl) {
            errorEl.textContent = '网络错误，请稍后重试';
            errorEl.style.display = 'block';
        }
        submitBtn.disabled = false;
        submitBtn.textContent = '登录';
    });

    return false;
}

function initAdminNav() {
    // 管理端下拉由 admin_header 内联脚本负责，避免与学生端点击关闭逻辑互相打架
}

function toggleUserPopupAdmin() {
    var popup = document.getElementById('userPopupAdmin');
    if (!popup) return;
    popup.classList.toggle('active');
}

function closeUserPopupAdmin() {
    var popup = document.getElementById('userPopupAdmin');
    if (popup) popup.classList.remove('active');
}

function initToast() {
    var toast = document.querySelector('.toast');
    if (toast && toast.classList.contains('show')) {
        setTimeout(function() {
            toast.classList.remove('show');
        }, 3000);
    }
}

function showToast(message, type) {
    type = type || 'info';
    var toast = document.querySelector('.toast');
    if (!toast) {
        toast = document.createElement('div');
        toast.className = 'toast';
        document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.className = 'toast show ' + type;
    setTimeout(function() {
        toast.classList.remove('show');
    }, 3000);
}

function initModals() {
    var modalTriggers = document.querySelectorAll('[data-modal]');
    modalTriggers.forEach(function(trigger) {
        trigger.addEventListener('click', function(e) {
            e.preventDefault();
            var modalId = this.getAttribute('data-modal');
            var modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.add('active');
            }
        });
    });
    
    var modalCloses = document.querySelectorAll('.modal-close, .modal-overlay');
    modalCloses.forEach(function(close) {
        close.addEventListener('click', function(e) {
            if (e.target === this) {
                var modal = this.closest('.modal-overlay');
                if (modal) {
                    modal.classList.remove('active');
                }
            }
        });
    });
}

function initForms() {
    var forms = document.querySelectorAll('form');
    forms.forEach(function(form) {
        form.addEventListener('submit', function(e) {
            var requiredFields = form.querySelectorAll('[required]');
            var isValid = true;
            
            requiredFields.forEach(function(field) {
                if (!field.value.trim()) {
                    isValid = false;
                    field.classList.add('error');
                } else {
                    field.classList.remove('error');
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                showToast('请填写所有必填项', 'error');
            }
        });
    });
}

function initSmoothScroll() {
    var links = document.querySelectorAll('a[href^="#"]');
    links.forEach(function(link) {
        link.addEventListener('click', function(e) {
            var targetId = this.getAttribute('href');
            if (targetId === '#') return;
            
            var target = document.querySelector(targetId);
            if (target) {
                e.preventDefault();
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });
}

function toggleForm(value) {
    var courseSelect = document.getElementById('course_select');
    var rechargeAmount = document.getElementById('recharge_amount');
    
    if (courseSelect && rechargeAmount) {
        if (value == '2') {
            courseSelect.style.display = 'none';
            rechargeAmount.style.display = 'block';
        } else {
            courseSelect.style.display = 'block';
            rechargeAmount.style.display = 'none';
        }
    }
}

var flash = document.querySelector('.alert');
if (flash) {
    setTimeout(function() {
        flash.style.opacity = '0';
        setTimeout(function() {
            flash.remove();
        }, 300);
    }, 5000);
}
