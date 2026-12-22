<?php
session_start();

// ===== session + 数据库 =====
require_once __DIR__ . '/db.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int)$_SESSION['userID'];

// =========================================================
// 1. 取得当前学生资料
// =========================================================
$student = array(
        'student_id' => 0,
        'student_no' => '',
        'full_name' => '',
        'major' => '',
        'grade_level' => '',
);

$sql = "
    SELECT s.id AS student_id,
           s.student_number,
           s.major,
           s.grade_level,
           u.username,
           u.email
    FROM `students` s
    JOIN `users` u ON u.id = s.user_id
    WHERE u.id = ?
    LIMIT 1
";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if ($row) {
    $student['student_id'] = (int)$row['student_id'];
    $student['student_no'] = $row['student_number'];
    $student['full_name'] = $row['username'];
    $student['major'] = $row['major'];
    $student['grade_level'] = $row['grade_level'];
} else {
    header('Location: logout.php');
    exit;
}

$studentID = $student['student_id'];

// =========================================================
// 1.5 取得学生所有 group（Executing / Voting）
// =========================================================
$myGroups = array();

$sql = "
    SELECT
        g.id            AS group_id,
        g.name          AS group_name,
        g.status,
        g.project_id,
        p.name          AS project_name
    FROM `group_members` gm
    JOIN `groups` g ON g.id = gm.group_id
    LEFT JOIN `projects` p ON p.id = g.project_id
    WHERE gm.student_id = ?
      AND g.status IN ('Voting', 'Executing')
    ORDER BY g.created_at DESC
";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $myGroups[] = $row;
}
mysqli_stmt_close($stmt);

// 決定 active group（?group_id=）
$activeGroupID = 0;
if (isset($_GET['group_id'])) {
    $activeGroupID = (int)$_GET['group_id'];
}

$myGroup = null;
if ($activeGroupID > 0) {
    foreach ($myGroups as $g) {
        if ((int)$g['group_id'] === $activeGroupID) {
            $myGroup = $g;
            break;
        }
    }
}
if (!$myGroup && count($myGroups) > 0) {
    $myGroup = $myGroups[0];
    $activeGroupID = (int)$myGroup['group_id'];
}

// =========================================================
// 2. 汇总卡片
// =========================================================
$activeProjects = 0;
$sql = "
    SELECT COUNT(DISTINCT g.project_id) AS c
    FROM `group_members` gm
    JOIN `groups` g ON g.id = gm.group_id
    WHERE gm.student_id = ? AND g.status IN ('Executing','Voting')
";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$activeProjects = (int)$rc['c'];
mysqli_stmt_close($stmt);

$assignedTasks = 0;
$sql = "SELECT COUNT(*) AS c FROM `tasks` WHERE assigned_to = ? AND status <> 'Completed'";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$assignedTasks = (int)$rc['c'];
mysqli_stmt_close($stmt);

$completedTasks = 0;
$sql = "SELECT COUNT(*) AS c FROM `tasks` WHERE assigned_to = ? AND status = 'Completed'";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$completedTasks = (int)$rc['c'];
mysqli_stmt_close($stmt);

// =========================================================
// 2.5 未讀通知數量 + 預覽列表
// =========================================================
$unreadNotifications = 0;
$sql = "SELECT COUNT(*) AS c FROM `notifications` WHERE user_id = ? AND is_read = 0";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$unreadNotifications = (int)$rc['c'];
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
// 3. Recent Tasks (filtered by active group)
// =========================================================
$recentTasks = array();

if ($myGroup) {
    $sql = "
        SELECT id, title, status, due_date
        FROM `tasks`
        WHERE assigned_to = ? AND group_id = ?
        ORDER BY created_at DESC
        LIMIT 3
    ";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $studentID, $activeGroupID);
} else {
    $sql = "
        SELECT id, title, status, due_date
        FROM `tasks`
        WHERE assigned_to = ?
        ORDER BY created_at DESC
        LIMIT 3
    ";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $studentID);
}

mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $recentTasks[] = $row;
}
mysqli_stmt_close($stmt);

// =========================================================
// 4. Team Progress (active group)
// =========================================================
$teamProgress = 0;
$teamDone = 0;
$teamTotal = 0;

if ($myGroup) {
    $sql = "
        SELECT COUNT(*) AS total, SUM(status = 'Completed') AS done
        FROM `tasks`
        WHERE group_id = ?
    ";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rc = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);
    if ($rc) {
        $teamTotal = (int)$rc['total'];
        $teamDone = (int)$rc['done'];
        if ($teamTotal > 0) {
            $teamProgress = round($teamDone / $teamTotal * 100);
        }
    }
}

// =========================================================
// 5. Announcements（含目标 Team 与发送老师）
// =========================================================
$announcements = array();

$myCourseIds = array();
$stmt = mysqli_prepare($conn, "SELECT DISTINCT course_id FROM `course_enrollments` WHERE student_id = ?");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $myCourseIds[] = (int)$row['course_id'];
}
mysqli_stmt_close($stmt);

$myGroupIds = array();
$stmt = mysqli_prepare($conn, "SELECT DISTINCT group_id FROM `group_members` WHERE student_id = ?");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $myGroupIds[] = (int)$row['group_id'];
}
mysqli_stmt_close($stmt);

$annConditions = array();
$annParams = array();
$annTypes = '';

if (count($myCourseIds) > 0) {
    $ph = implode(',', array_fill(0, count($myCourseIds), '?'));
    $annConditions[] = "(t.target_type = 'course' AND t.target_id IN ($ph))";
    foreach ($myCourseIds as $cid) {
        $annParams[] = $cid;
        $annTypes .= 'i';
    }
}
if (count($myGroupIds) > 0) {
    $ph = implode(',', array_fill(0, count($myGroupIds), '?'));
    $annConditions[] = "(t.target_type = 'group' AND t.target_id IN ($ph))";
    foreach ($myGroupIds as $gid) {
        $annParams[] = $gid;
        $annTypes .= 'i';
    }
}
$annConditions[] = "(t.target_type = 'student' AND t.target_id = ?)";
$annParams[] = $studentID;
$annTypes .= 'i';

if (count($annConditions) > 0) {
    $annWhere = implode(' OR ', $annConditions);
    $annSql = "
        SELECT DISTINCT a.id, a.title, a.message, a.created_at,
               u.username AS teacher_name,
               t.target_type, t.target_id
        FROM `announcements` a
        INNER JOIN `announcement_targets` t ON t.announcement_id = a.id
        LEFT JOIN `teachers` tc ON tc.id = a.teacher_id
        LEFT JOIN `users` u ON u.id = tc.user_id
        WHERE a.status = 'Sent'
          AND ($annWhere)
        ORDER BY a.created_at DESC
        LIMIT 10
    ";
    $stmt = mysqli_prepare($conn, $annSql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $annTypes, ...$annParams);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($rs)) {
            $targetLabel = '';
            if ($row['target_type'] === 'group') {
                $gStmt = mysqli_prepare($conn, "SELECT name FROM `groups` WHERE id = ? LIMIT 1");
                if ($gStmt) {
                    $tid = (int)$row['target_id'];
                    mysqli_stmt_bind_param($gStmt, "i", $tid);
                    mysqli_stmt_execute($gStmt);
                    $gRs = mysqli_stmt_get_result($gStmt);
                    $gRow = mysqli_fetch_assoc($gRs);
                    mysqli_stmt_close($gStmt);
                    if ($gRow) $targetLabel = 'Team · ' . $gRow['name'];
                }
            } elseif ($row['target_type'] === 'course') {
                $cStmt = mysqli_prepare($conn, "SELECT code, name FROM `courses` WHERE id = ? LIMIT 1");
                if ($cStmt) {
                    $tid = (int)$row['target_id'];
                    mysqli_stmt_bind_param($cStmt, "i", $tid);
                    mysqli_stmt_execute($cStmt);
                    $cRs = mysqli_stmt_get_result($cStmt);
                    $cRow = mysqli_fetch_assoc($cRs);
                    mysqli_stmt_close($cStmt);
                    if ($cRow) $targetLabel = 'Course · ' . $cRow['code'];
                }
            } else {
                $targetLabel = 'Personal';
            }
            $row['target_label'] = $targetLabel;
            $announcements[] = $row;
        }
        mysqli_stmt_close($stmt);
    }
}

// 辅助函数
if (!function_exists('statusClass')) {
    function statusClass($status)
    {
        switch ($status) {
            case 'Completed':
                return 'completed';
            case 'In Progress':
                return 'in-progress';
            default:
                return 'pending';
        }
    }
}
if (!function_exists('formatDate')) {
    function formatDate($date)
    {
        if (empty($date)) return '—';
        return date('d M Y', strtotime($date));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard | TeamBox</title>

    <link rel="stylesheet" href="assets/css/student_index.css?v=<?= filemtime('assets/css/student_index.css') ?>">
    <link rel="stylesheet" href="assets/css/student_shell.css?v=<?= filemtime('assets/css/student_shell.css') ?>">
</head>

<body>

<aside class="teacher-style-sidebar" aria-label="Student navigation">
    <a href="student_profile.php" class="sidebar-user" title="View My Profile" aria-label="View My Profile">
        <div class="sidebar-avatar" aria-label="Student initials">
            <?php
            $nameParts = preg_split('/\s+/', trim($student['full_name']));
            $firstInitial = strtoupper(substr($nameParts[0], 0, 1));
            $lastInitial = count($nameParts) > 1
                    ? strtoupper(substr($nameParts[count($nameParts) - 1], 0, 1))
                    : '';
            echo htmlspecialchars($firstInitial . $lastInitial, ENT_QUOTES, 'UTF-8');
            ?>
        </div>
        <div class="sidebar-user-info">
            <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
            <span>Student</span>
        </div>
    </a>
    <nav class="sidebar-menu">
        <a class="active" href="student_index.php">Dashboard</a>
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
    <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle navigation"
            aria-expanded="false">☰
    </button>
    <div class="topbar-brand"><img src="TeamBox_logo_black.png" alt="TeamBox Logo"><strong>TeamBox</strong></div>
    <div class="topbar-actions">
        <a href="student_calendar.php" class="calendar-page-link" title="Calendar" aria-label="Open calendar page">
            <img src="cal_logo.png" alt="Calendar">
        </a>
        <div class="bell-wrap">
            <a href="student_notifications.php" class="bell-link" title="Notifications">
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

    <section class="welcome-section">
        <h1>Welcome, <?php echo htmlspecialchars($student['full_name']); ?></h1>
        <p>
            This is your TeamBox student dashboard. You can view
            your current project, assigned tasks, team progress,
            shared files and recent notifications.
        </p>
    </section>

    <section class="dashboard-grid">
        <a href="my_team.php" class="dashboard-card" aria-label="Open active projects and teams">
            <h2>Active Projects</h2>
            <p class="number"><?php echo $activeProjects; ?></p>
            <p class="description">Projects currently in progress</p>
        </a>
        <a href="student_task.php?filter=assigned" class="dashboard-card" aria-label="Open assigned tasks">
            <h2>Assigned Tasks</h2>
            <p class="number"><?php echo $assignedTasks; ?></p>
            <p class="description">Tasks assigned to you</p>
        </a>
        <a href="student_task.php?filter=completed" class="dashboard-card" aria-label="Open completed tasks">
            <h2>Completed Tasks</h2>
            <p class="number"><?php echo $completedTasks; ?></p>
            <p class="description">Tasks completed by you</p>
        </a>
        <a href="student_notifications.php" class="dashboard-card" aria-label="Open notifications">
            <h2>Notifications</h2>
            <p class="number"><?php echo $unreadNotifications; ?></p>
            <p class="description">Unread notifications</p>
        </a>
    </section>

    <!-- Announcements -->
    <section class="announcement-section">
        <h2>Announcements</h2>

        <?php if (count($announcements) === 0): ?>
            <p class="announcement-empty">No announcements at the moment.</p>
        <?php else: ?>
            <ul class="announcement-list">
                <?php foreach ($announcements as $ann): ?>
                    <li class="announcement-item">
                        <div class="announcement-left">
                            <span class="ann-title" title="<?php echo htmlspecialchars($ann['title']); ?>">
                                <?php echo htmlspecialchars($ann['title']); ?>
                            </span>
                            <div class="ann-meta-line">
                                <span class="ann-tag <?php echo $ann['target_type']; ?>">
                                    <?php
                                    if ($ann['target_type'] === 'group') {
                                        echo 'Team: ' . htmlspecialchars($ann['target_label']);
                                    } elseif ($ann['target_type'] === 'course') {
                                        echo 'Course: ' . htmlspecialchars($ann['target_label']);
                                    } else {
                                        echo 'Personal';
                                    }
                                    ?>
                                </span>
                                <span class="ann-tag">
                                    Sent by: <?php echo htmlspecialchars($ann['teacher_name'] ?: 'Teacher'); ?>
                                </span>
                            </div>
                        </div>
                        <button
                                type="button"
                                class="ann-detail-btn"
                                data-ann-id="<?php echo (int)$ann['id']; ?>"
                                data-ann-title="<?php echo htmlspecialchars($ann['title']); ?>"
                                data-ann-message="<?php echo htmlspecialchars($ann['message']); ?>"
                                data-ann-teacher="<?php echo htmlspecialchars($ann['teacher_name'] ?: 'Teacher'); ?>"
                                data-ann-time="<?php echo date('d M Y H:i', strtotime($ann['created_at'])); ?>"
                                data-ann-target="<?php echo htmlspecialchars($ann['target_label']); ?>"
                        >
                            Detail
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="information-grid">

        <div class="content-box">

            <div class="recent-tasks-header">
                <h2>Recent Tasks</h2>

                <?php if (count($myGroups) > 1): ?>
                    <!-- Multiple groups: dropdown (show team name only) -->
                    <div class="task-group-switcher">
                        <label for="taskGroupSwitcher">Group:</label>
                        <select id="taskGroupSwitcher" onchange="switchTaskGroup(this.value)">
                            <?php foreach ($myGroups as $g): ?>
                                <option value="<?php echo (int)$g['group_id']; ?>"
                                        <?php echo ((int)$g['group_id'] === $activeGroupID) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($g['group_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php elseif (count($myGroups) === 1): ?>
                    <!-- Only one group: static label (team name only, not clickable) -->
                    <span class="task-group-static"
                          title="<?php echo htmlspecialchars($myGroups[0]['group_name']); ?>">
                        <?php echo htmlspecialchars($myGroups[0]['group_name']); ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if (count($recentTasks) === 0): ?>
                <p class="muted">No tasks yet.</p>
            <?php endif; ?>

            <?php foreach ($recentTasks as $task): ?>
                <div class="task-item">
                    <div class="task-information">
                        <h3><?php echo htmlspecialchars($task['title']); ?></h3>
                        <p>Deadline: <?php echo htmlspecialchars(formatDate($task['due_date'])); ?></p>
                    </div>
                    <span class="task-status <?php echo statusClass($task['status']); ?>">
                        <?php echo htmlspecialchars($task['status']); ?>
                    </span>
                </div>
            <?php endforeach; ?>

            <div class="progress-container">
                <div class="progress-information">
                    <strong>Team Progress</strong>
                    <span><?php echo $teamProgress; ?>%</span>
                </div>
                <div class="progress-bar">
                    <div class="progress-value" style="width: <?php echo $teamProgress; ?>%;"></div>
                </div>
                <p class="progress-description">
                    <?php echo $teamDone; ?> out of <?php echo $teamTotal; ?> team tasks completed.
                </p>
            </div>
        </div>

        <div class="content-box">
            <h2>Quick Access</h2>
            <div class="quick-links">
                <a href="my_team.php" class="text-link">View My Team</a>
                <a href="student_task.php" class="text-link">View My Tasks</a>
                <a href="student_files.php" class="text-link">Open Shared Files</a>
                <a href="student_chat.php" class="text-link">Open Group Chat</a>
            </div>
            <p class="quick-note">Click any link to open the matching page.</p>
        </div>

    </section>

</main>

<!-- Announcement Detail Modal -->
<div class="ann-modal-overlay" id="annModal">
    <div class="ann-modal" role="dialog" aria-modal="true" aria-labelledby="annModalTitle">
        <div class="ann-modal-header">
            <h3 id="annModalTitle">Announcement</h3>
            <button type="button" class="ann-modal-close" id="annModalClose" aria-label="Close">✕</button>
        </div>
        <div class="ann-modal-body">
            <div class="ann-modal-meta">
                <span><strong>Target:</strong> <span id="annModalTarget">—</span></span>
                <span><strong>Teacher:</strong> <span id="annModalTeacher">—</span></span>
                <span><strong>Time:</strong> <span id="annModalTime">—</span></span>
            </div>
            <div class="ann-modal-message" id="annModalMessage">—</div>
        </div>
    </div>
</div>

<script>
    function switchTaskGroup(groupId) {
        window.location.href = 'student_index.php?group_id=' + groupId;
    }

    (function () {
        var modal = document.getElementById('annModal');
        var closeBtn = document.getElementById('annModalClose');
        var titleEl = document.getElementById('annModalTitle');
        var targetEl = document.getElementById('annModalTarget');
        var teacherEl = document.getElementById('annModalTeacher');
        var timeEl = document.getElementById('annModalTime');
        var msgEl = document.getElementById('annModalMessage');

        function openModal(btn) {
            titleEl.textContent = btn.getAttribute('data-ann-title') || 'Announcement';
            targetEl.textContent = btn.getAttribute('data-ann-target') || '—';
            teacherEl.textContent = btn.getAttribute('data-ann-teacher') || '—';
            timeEl.textContent = btn.getAttribute('data-ann-time') || '—';
            msgEl.textContent = btn.getAttribute('data-ann-message') || '—';
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeModal() {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }

        document.querySelectorAll('.ann-detail-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openModal(btn);
            });
        });

        closeBtn.addEventListener('click', closeModal);

        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('active')) {
                closeModal();
            }
        });
    })();
</script>


    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>