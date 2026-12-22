<?php
session_start();

require_once __DIR__ . '/db.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];

// =========================================================
// 未讀數（鈴檔用）
// =========================================================
$unreadNotifications = 0;

$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c
    FROM `notifications`
    WHERE user_id = ? AND is_read = 0
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$unreadNotifications = (int) $rc['c'];
mysqli_stmt_close($stmt);

// 未讀通知預覽（最多 8 條）
$unreadList = array();
$stmt = mysqli_prepare($conn, "
    SELECT id, type, title, message, created_at
    FROM `notifications`
    WHERE user_id = ? AND is_read = 0
    ORDER BY created_at DESC
    LIMIT 8
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($rowN = mysqli_fetch_assoc($rs)) {
    $unreadList[] = $rowN;
}
mysqli_stmt_close($stmt);

// =========================================================
// 系統提示（?msg=）
// =========================================================
$systemMsg = '';
$msgType   = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'accepted') {
        $systemMsg = 'Invitation accepted. You have joined the group.';
        $msgType   = 'success';
    } elseif ($_GET['msg'] === 'rejected') {
        $systemMsg = 'Invitation rejected.';
        $msgType   = 'error';
    } elseif ($_GET['msg'] === 'error') {
        $systemMsg = 'Something went wrong.';
        $msgType   = 'error';
    } elseif ($_GET['msg'] === 'crossclass') {
        $systemMsg = 'This team invitation is not available to students from your class.';
        $msgType   = 'error';
    }
}

// =========================================================
// Summary 卡片統計
// =========================================================
$totalNotifications = 0;
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM `notifications` WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$totalNotifications = (int) $rc['c'];
mysqli_stmt_close($stmt);

$taskNotifications = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c FROM `notifications`
    WHERE user_id = ? AND type = 'task'
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$taskNotifications = (int) $rc['c'];
mysqli_stmt_close($stmt);

$deadlineNotifications = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c FROM `notifications`
    WHERE user_id = ? AND type = 'system'
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$deadlineNotifications = (int) $rc['c'];
mysqli_stmt_close($stmt);

// =========================================================
// 通知列表（帶 filter）
// =========================================================
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

$sql = "
    SELECT id, type, title, message, link, is_read, created_at
    FROM `notifications`
    WHERE user_id = ?
";

switch ($filter) {
    case 'unread':
        $sql .= " AND is_read = 0";
        break;
    case 'tasks':
        $sql .= " AND type = 'task'";
        break;
    case 'project':
        $sql .= " AND type = 'project'";
        break;
    case 'team':
        $sql .= " AND type = 'team'";
        break;
    case 'files':
        $sql .= " AND type = 'file'";
        break;
    case 'all':
    default:
        break;
}

$sql .= " ORDER BY created_at DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);

$notifications = array();
while ($row = mysqli_fetch_assoc($rs)) {
    $notifications[] = $row;
}
mysqli_stmt_close($stmt);

// =========================================================
// 辅助函数
// =========================================================
if (!function_exists('timeAgo')) {
    function timeAgo($datetime) {
        if (empty($datetime)) return '—';
        $ts   = strtotime($datetime);
        $diff = time() - $ts;

        if ($diff < 60)         return 'Just now';
        if ($diff < 3600)       return floor($diff / 60) . 'm ago';
        if ($diff < 86400)      return floor($diff / 3600) . 'h ago';
        if ($diff < 86400 * 2)  return 'Yesterday';
        if ($diff < 86400 * 7)  return floor($diff / 86400) . 'd ago';
        return date('d M Y', $ts);
    }
}

if (!function_exists('typeClass')) {
    function typeClass($type) {
        switch ($type) {
            case 'task':    return 'type-task';
            case 'team':    return 'type-team';
            case 'file':    return 'type-file';
            case 'project': return 'type-project';
            default:        return 'type-alert';
        }
    }
}

if (!function_exists('typeLabel')) {
    function typeLabel($type) {
        switch ($type) {
            case 'task':    return 'Task';
            case 'team':    return 'Team';
            case 'file':    return 'File';
            case 'project': return 'Project';
            default:        return 'System';
        }
    }
}

if (!function_exists('typeIcon')) {
    function typeIcon($type) {
        switch ($type) {
            case 'task':    return 'TASK';
            case 'team':    return 'TEAM';
            case 'file':    return 'FILE';
            case 'project': return 'PROJ';
            default:        return 'SYS';
        }
    }
}

if (!function_exists('extractInviteID')) {
    function extractInviteID($link) {
        if (empty($link)) return 0;
        $q = array();
        parse_str(parse_url($link, PHP_URL_QUERY), $q);
        return isset($q['id']) ? (int)$q['id'] : 0;
    }
}

// Name shown in the shared student sidebar.
$sidebarStudentName = 'Student';
$sidebarNameStmt = mysqli_prepare($conn, "SELECT username FROM `users` WHERE id=? LIMIT 1");
if ($sidebarNameStmt) {
    mysqli_stmt_bind_param($sidebarNameStmt, 'i', $userID);
    if (mysqli_stmt_execute($sidebarNameStmt)) {
        $sidebarNameRs = mysqli_stmt_get_result($sidebarNameStmt);
        $sidebarNameRow = mysqli_fetch_assoc($sidebarNameRs);
        if ($sidebarNameRow) $sidebarStudentName = $sidebarNameRow['username'];
    }
    mysqli_stmt_close($sidebarNameStmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | TeamBox</title>

    <link rel="stylesheet" href="assets/css/student_notifications.css?v=<?= filemtime('assets/css/student_notifications.css') ?>">
    <link rel="stylesheet" href="assets/css/student_shell.css?v=<?= filemtime('assets/css/student_shell.css') ?>">
</head>

<body>

<aside class="teacher-style-sidebar" aria-label="Student navigation">
    <a href="student_profile.php" class="sidebar-user" title="View My Profile" aria-label="View My Profile">
        <div class="sidebar-avatar" aria-label="Student initials">
            <?php
            $nameParts = preg_split('/\s+/', trim($sidebarStudentName));
            $firstInitial = strtoupper(substr($nameParts[0], 0, 1));
            $lastInitial = count($nameParts) > 1
                    ? strtoupper(substr($nameParts[count($nameParts) - 1], 0, 1))
                    : '';
            echo htmlspecialchars($firstInitial . $lastInitial, ENT_QUOTES, 'UTF-8');
            ?>
        </div>
        <div class="sidebar-user-info">
            <strong><?php echo htmlspecialchars($sidebarStudentName); ?></strong>
            <span>Student</span>
        </div>
    </a>
    <nav class="sidebar-menu">
        <a href="student_index.php">Dashboard</a>
        <a href="student_courses.php">Courses</a>
        <a href="student_create_group.php">Create Group</a>
        <a href="my_team.php">My Team</a>
        <a href="student_task.php">Tasks</a>
        <a href="student_files.php">Files</a>
        <a href="student_tools.php">Tools</a>
        <a href="student_wiki.php">Notes</a>
        <a href="student_chat.php">Group Chat</a>
        <a href="student_weekly_goals.php">Group Weekly Goals</a>
        <a href="student_contribution.php">Contribution</a>
        <a href="student_assessments.php">Assessments</a>
        <a href="student_profile.php">Profile</a>
    </nav>
    <div class="sidebar-footer">
        <a href="logout.php" class="sidebar-logout" title="Log Out">
            <img src="logout.png" alt="" aria-hidden="true">
            <span>Log Out</span>
        </a>
    </div>
</aside>
<div class="student-teacher-topbar">
    <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle navigation" aria-expanded="false">☰</button>
    <div class="topbar-brand"><img src="TeamBox_logo_black.png" alt="TeamBox Logo"><strong>TeamBox</strong></div>
    <div class="topbar-actions">
        <a href="student_calendar.php" class="calendar-page-link" title="Calendar" aria-label="Open calendar page">
            <img src="cal_logo.png" alt="Calendar">
        </a>
        <div class="bell-wrap">
            <a href="student_notifications.php" class="bell-link current-header-link" title="Notifications">
                <img src="bell.png" alt="Notifications">
                <?php if ($unreadNotifications > 0): ?>
                    <span class="bell-badge"><?php echo $unreadNotifications; ?></span>
                <?php endif; ?>
            </a>

            <?php if (count($unreadList) > 0): ?>
                <div class="bell-preview">
                    <div class="bell-preview-header">
                        Unread Notifications (<?php echo count($unreadList); ?>)
                    </div>
                    <div class="bell-preview-list">
                        <?php foreach ($unreadList as $n): ?>
                            <a href="student_notifications.php" class="bell-preview-item">
                                <span class="bell-preview-title"><?php echo htmlspecialchars($n['title']); ?></span>
                                <?php if (!empty($n['message'])): ?>
                                    <span class="bell-preview-msg"><?php echo htmlspecialchars($n['message']); ?></span>
                                <?php endif; ?>
                                <span class="bell-preview-time">
                                    <?php echo date('d M Y H:i', strtotime($n['created_at'])); ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <a href="student_notifications.php" class="bell-preview-footer">
                        View all notifications →
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <a href="logout.php" class="logout-icon-link topbar-logout" title="Log Out" aria-label="Log Out">
            <img src="logout.png" alt="Log Out">
        </a>
    </div>
</div>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>



<main class="main-content">

    <section class="page-heading">
        <h1>Notifications</h1>
        <p>
            View your task reminders, project updates, team activities,
            file notifications and important deadline alerts.
        </p>
    </section>

    <?php if ($systemMsg !== ''): ?>
        <div class="alert <?php echo $msgType === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?php echo htmlspecialchars($systemMsg); ?>
        </div>
    <?php endif; ?>

    <section class="summary-grid">
        <div class="summary-card">
            <h2>All Notifications</h2>
            <p class="summary-number"><?php echo $totalNotifications; ?></p>
            <p class="summary-description">Total notifications received</p>
        </div>
        <div class="summary-card">
            <h2>Unread</h2>
            <p class="summary-number" id="summaryUnread"><?php echo $unreadNotifications; ?></p>
            <p class="summary-description">Notifications not yet read</p>
        </div>
        <div class="summary-card">
            <h2>Task Alerts</h2>
            <p class="summary-number"><?php echo $taskNotifications; ?></p>
            <p class="summary-description">Task assignments and reminders</p>
        </div>
        <div class="summary-card">
            <h2>System Alerts</h2>
            <p class="summary-number"><?php echo $deadlineNotifications; ?></p>
            <p class="summary-description">System and deadline alerts</p>
        </div>
    </section>

    <section class="notification-section">

        <div class="section-header">
            <h2>Recent Notifications</h2>

            <div class="header-actions">
                <form method="get" action="student_notifications.php" style="margin:0;">
                    <select name="filter" class="filter-select" onchange="this.form.submit()">
                        <option value="all"     <?php echo $filter==='all'     ? 'selected' : ''; ?>>All Notifications</option>
                        <option value="unread"  <?php echo $filter==='unread'  ? 'selected' : ''; ?>>Unread Only</option>
                        <option value="tasks"   <?php echo $filter==='tasks'   ? 'selected' : ''; ?>>Task Notifications</option>
                        <option value="project" <?php echo $filter==='project' ? 'selected' : ''; ?>>Project Updates</option>
                        <option value="team"    <?php echo $filter==='team'    ? 'selected' : ''; ?>>Team Activities</option>
                        <option value="files"   <?php echo $filter==='files'   ? 'selected' : ''; ?>>File Updates</option>
                    </select>
                </form>

                <a href="mark_all_read.php" class="mark-read-btn">Mark All as Read</a>
            </div>
        </div>

        <div class="notification-tabs">
            <a href="student_notifications.php?filter=all"     class="tab-btn <?php echo $filter==='all'     ? 'active' : ''; ?>">All</a>
            <a href="student_notifications.php?filter=tasks"   class="tab-btn <?php echo $filter==='tasks'   ? 'active' : ''; ?>">Tasks</a>
            <a href="student_notifications.php?filter=project" class="tab-btn <?php echo $filter==='project' ? 'active' : ''; ?>">Projects</a>
            <a href="student_notifications.php?filter=team"    class="tab-btn <?php echo $filter==='team'    ? 'active' : ''; ?>">Team</a>
            <a href="student_notifications.php?filter=files"   class="tab-btn <?php echo $filter==='files'   ? 'active' : ''; ?>">Files</a>
        </div>

        <div class="notification-list">

            <?php if (count($notifications) === 0): ?>
                <p class="muted">No notifications yet.</p>
            <?php endif; ?>

            <?php foreach ($notifications as $n): ?>
                <?php
                $isInvite = ($n['type'] === 'team'
                        && !empty($n['link'])
                        && strpos($n['link'], 'accept_invite.php') === 0);

                $inviteID = $isInvite ? extractInviteID($n['link']) : 0;
                ?>

                <article class="notification-item <?php echo ((int)$n['is_read'] === 0) ? 'unread' : ''; ?>"
                         data-notif-id="<?php echo (int)$n['id']; ?>">

                    <div class="notification-icon <?php echo ((int)$n['is_read'] === 1) ? 'read-icon' : ''; ?>">
                        <?php echo htmlspecialchars(typeIcon($n['type'])); ?>
                    </div>

                    <div class="notification-content">
                        <h3><?php echo htmlspecialchars($n['title']); ?></h3>
                        <p><?php echo htmlspecialchars($n['message']); ?></p>

                        <span class="notification-type <?php echo typeClass($n['type']); ?>">
                            <?php echo htmlspecialchars(typeLabel($n['type'])); ?>
                        </span>

                        <span class="notification-time">
                            <?php echo htmlspecialchars(timeAgo($n['created_at'])); ?>
                        </span>
                    </div>

                    <div class="notification-actions">
                        <?php if ((int)$n['is_read'] === 0): ?>
                            <span class="unread-dot" title="Unread"></span>
                        <?php endif; ?>

                        <?php if ($isInvite && $inviteID > 0): ?>
                            <button
                                    type="button"
                                    class="notification-btn"
                                    onclick="openInviteModal(<?php echo (int)$inviteID; ?>, <?php echo (int)$n['id']; ?>);"
                            >
                                View Invitation
                            </button>
                        <?php elseif (!empty($n['link'])): ?>
                            <a href="<?php echo htmlspecialchars($n['link']); ?>" class="notification-btn">
                                Open
                            </a>
                        <?php else: ?>
                            <a href="student_notifications.php" class="notification-btn">
                                View
                            </a>
                        <?php endif; ?>
                    </div>

                </article>
            <?php endforeach; ?>

        </div>

        <div class="notification-note">
            Notifications are loaded from the database.
            Click "Mark All as Read" to clear the unread badge.
            <br>
            <strong>Tip:</strong> Unread notifications are auto-marked as read after 2 seconds on this page.
        </div>

    </section>

</main>

<!-- =========================================================
     Invitation Modal
     ========================================================= -->
<div class="modal-overlay" id="inviteModal">

    <div class="modal-box">

        <div class="modal-header">
            <h2>Group Invitation</h2>
            <button type="button" class="modal-close" onclick="closeInviteModal();">✕</button>
        </div>

        <div class="modal-body">
            <p>Do you want to join this group?</p>

            <div class="invite-details">
                <div class="invite-detail-row">
                    <span class="invite-detail-label">Project</span>
                    <span class="invite-detail-value" id="inviteProject">—</span>
                </div>
                <div class="invite-detail-row">
                    <span class="invite-detail-label">Group</span>
                    <span class="invite-detail-value" id="inviteGroup">—</span>
                </div>
                <div class="invite-detail-row">
                    <span class="invite-detail-label">Course</span>
                    <span class="invite-detail-value" id="inviteCourse">—</span>
                </div>
                <div class="invite-detail-row">
                    <span class="invite-detail-label">Invited by</span>
                    <span class="invite-detail-value" id="inviteInviter">—</span>
                </div>
            </div>

            <p class="muted" style="margin-top: 16px;">
                Click <strong>Agree</strong> to join, or <strong>Reject</strong> to decline.
            </p>
        </div>

        <div class="modal-footer">
            <button type="button" class="modal-btn modal-btn-reject" onclick="rejectInvitation();">
                Reject
            </button>
            <button type="button" class="modal-btn modal-btn-agree" onclick="agreeInvitation();">
                Agree
            </button>
        </div>

    </div>

</div>

    <script src="assets/js/student_notifications.js?v=<?= filemtime('assets/js/student_notifications.js') ?>"></script>


    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>
