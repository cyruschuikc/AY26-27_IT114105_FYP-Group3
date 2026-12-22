    var currentInviteID = 0;

    function openInviteModal(inviteID, notifID) {
        currentInviteID = inviteID;
        document.getElementById('inviteModal').classList.add('active');
        document.body.style.overflow = 'hidden';

        // 立刻把這條通知標記為已讀（因為用戶已經在看詳情）
        if (notifID && notifID > 0) {
            markNotificationsAjax([notifID], function () {
                var el = document.querySelector('.notification-item[data-notif-id="' + notifID + '"]');
                if (el) {
                    el.classList.remove('unread');
                    var dot = el.querySelector('.unread-dot');
                    if (dot) dot.remove();
                    var icon = el.querySelector('.notification-icon');
                    if (icon) icon.classList.add('read-icon');
                }
                updateUnreadSummary();
            });
        }

        // Reset fields
        document.getElementById('inviteProject').textContent = 'Loading...';
        document.getElementById('inviteGroup').textContent   = 'Loading...';
        document.getElementById('inviteCourse').textContent  = 'Loading...';
        document.getElementById('inviteInviter').textContent = 'Loading...';

        fetch('get_invite_details.php?id=' + inviteID)
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.error) {
                    document.getElementById('inviteProject').textContent = '—';
                    document.getElementById('inviteGroup').textContent   = '—';
                    document.getElementById('inviteCourse').textContent  = '—';
                    document.getElementById('inviteInviter').textContent = '—';
                    return;
                }

                document.getElementById('inviteProject').textContent =
                    data.project_name || '—';

                document.getElementById('inviteGroup').textContent =
                    data.group_name || '—';

                if (data.course_code || data.course_name) {
                    document.getElementById('inviteCourse').textContent =
                        (data.course_code ? data.course_code + ' - ' : '') + (data.course_name || '');
                } else {
                    document.getElementById('inviteCourse').textContent = '—';
                }

                document.getElementById('inviteInviter').textContent =
                    data.inviter_name || '—';
            })
            .catch(function () {
                document.getElementById('inviteProject').textContent = '—';
                document.getElementById('inviteGroup').textContent   = '—';
                document.getElementById('inviteCourse').textContent  = '—';
                document.getElementById('inviteInviter').textContent = '—';
            });
    }

    function closeInviteModal() {
        document.getElementById('inviteModal').classList.remove('active');
        document.body.style.overflow = '';
        currentInviteID = 0;
    }

    function agreeInvitation() {
        if (currentInviteID > 0) {
            window.location.href = 'accept_invite.php?id=' + currentInviteID;
        }
    }

    function rejectInvitation() {
        if (currentInviteID > 0) {
            window.location.href = 'reject_invite.php?id=' + currentInviteID;
        }
    }

    document.getElementById('inviteModal').addEventListener('click', function (e) {
        if (e.target === this) {
            closeInviteModal();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeInviteModal();
        }
    });

    // =========================================================
    // 修復 B：自動把可見的未讀通知標記為已讀
    // =========================================================
    function markNotificationsAjax(ids, callback) {
        if (!ids || ids.length === 0) {
            if (callback) callback();
            return;
        }

        var formData = new FormData();
        formData.append('markIds', ids.join(','));

        fetch('mark_notifications_ajax.php', {
            method: 'POST',
            body: formData
        })
            .then(function (r) { return r.json(); })
            .then(function () {
                if (callback) callback();
            })
            .catch(function () {
                if (callback) callback();
            });
    }

    function updateUnreadSummary() {
        // 更新 summary 卡片上的 Unread 數字
        var unreadNum = document.getElementById('summaryUnread');
        if (!unreadNum) return;

        var remainingUnread = document.querySelectorAll('.notification-item.unread').length;
        unreadNum.textContent = remainingUnread;

        // 同時更新 navbar bell badge
        var bellBadge = document.getElementById('bellBadge');
        if (remainingUnread <= 0) {
            if (bellBadge) bellBadge.remove();
            // 同時隱藏預覽卡片（因為已全部已讀）
            var preview = document.getElementById('bellPreview');
            if (preview) preview.style.display = 'none';
        } else {
            if (bellBadge) {
                bellBadge.textContent = remainingUnread;
            } else {
                var bellLink = document.querySelector('.bell-link');
                if (bellLink) {
                    var badge = document.createElement('span');
                    badge.className = 'bell-badge';
                    badge.id = 'bellBadge';
                    badge.textContent = remainingUnread;
                    bellLink.appendChild(badge);
                }
            }
        }
    }

    (function () {
        var unreadItems = document.querySelectorAll('.notification-item.unread');
        if (unreadItems.length === 0) return;

        // 收集目前頁面上可見的未讀通知 ID
        var ids = [];
        unreadItems.forEach(function (el) {
            var id = el.getAttribute('data-notif-id');
            if (id) ids.push(id);
        });

        if (ids.length === 0) return;

        // 2 秒後自動標記為已讀
        var timer = setTimeout(function () {
            markNotificationsAjax(ids, function () {
                // 視覺上移除未讀樣式
                unreadItems.forEach(function (el) {
                    el.classList.remove('unread');
                    var dot = el.querySelector('.unread-dot');
                    if (dot) dot.remove();
                    var icon = el.querySelector('.notification-icon');
                    if (icon) icon.classList.add('read-icon');
                });
                updateUnreadSummary();
            });
        }, 2000);

        // 用戶太快離開頁面 → beforeunload 也觸發一次
        window.addEventListener('beforeunload', function () {
            clearTimeout(timer);
            if (ids.length > 0) {
                var formData = new FormData();
                formData.append('markIds', ids.join(','));
                if (navigator.sendBeacon) {
                    navigator.sendBeacon('mark_notifications_ajax.php', formData);
                }
            }
        });
    })();
