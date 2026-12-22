<?php
session_start();

require_once __DIR__ . '/db.php';
/** @var mysqli $conn */

if (!isset($conn) || !$conn) {
    die('Database connection not available. Check db.php.');
}

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];

// =========================================================
// 0. 未讀通知數量 + 預覽列表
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
// 1. 取 student + user 資料
// =========================================================
$student = array(
        'student_id'     => 0,
        'student_number' => '',
        'full_name'      => '',
        'email'          => '',
        'major'          => '',
        'grade_level'    => '',
        'role'           => '',
        'created_at'     => '',
);

$stmt = mysqli_prepare($conn, "
    SELECT
        s.id             AS student_id,
        s.student_number,
        s.major,
        s.grade_level,
        u.username       AS full_name,
        u.email,
        u.role,
        u.created_at
    FROM `students` s
    JOIN `users` u ON u.id = s.user_id
    WHERE u.id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if (!$row) {
    header('Location: logout.php');
    exit;
}

$student = $row;
$studentID = (int) $student['student_id'];

// =========================================================
// 2. Change Password
// =========================================================
$pwdMsg  = '';
$pwdType = '';

if (isset($_POST['savePassword'])) {

    $current = isset($_POST['currentPassword']) ? $_POST['currentPassword'] : '';
    $new     = isset($_POST['newPassword'])     ? $_POST['newPassword']     : '';
    $confirm = isset($_POST['confirmPassword']) ? $_POST['confirmPassword'] : '';

    if ($current === '' || $new === '' || $confirm === '') {
        $pwdMsg  = 'Please fill in all password fields.';
        $pwdType = 'error';
    } elseif ($new !== $confirm) {
        $pwdMsg  = 'New passwords do not match.';
        $pwdType = 'error';
    } elseif (strlen($new) < 6) {
        $pwdMsg  = 'New password must be at least 6 characters.';
        $pwdType = 'error';
    } else {
        $stmt = mysqli_prepare($conn, "SELECT password_hash FROM `users` WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "i", $userID);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        $rowPwd = mysqli_fetch_assoc($rs);
        mysqli_stmt_close($stmt);

        if (!$rowPwd || $current !== $rowPwd['password_hash']) {
            $pwdMsg  = 'Current password is incorrect.';
            $pwdType = 'error';
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE `users` SET password_hash = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "si", $new, $userID);

            if (mysqli_stmt_execute($stmt)) {
                $pwdMsg  = 'Password updated successfully.';
                $pwdType = 'success';
            } else {
                $pwdMsg  = 'Update failed: ' . mysqli_error($conn);
                $pwdType = 'error';
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// =========================================================
// 3. 統計數字
// =========================================================
$activeProjects = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(DISTINCT g.project_id) AS c
    FROM `group_members` gm
    JOIN `groups` g ON g.id = gm.group_id
    WHERE gm.student_id = ?
      AND g.status IN ('Voting', 'Executing')
");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$activeProjects = (int)$rc['c'];
mysqli_stmt_close($stmt);

$completedTasks = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c FROM `tasks`
    WHERE assigned_to = ? AND status = 'Completed'
");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$completedTasks = (int)$rc['c'];
mysqli_stmt_close($stmt);

$filesUploaded = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c FROM `files` WHERE uploader_id = ?
");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$filesUploaded = (int)$rc['c'];
mysqli_stmt_close($stmt);

$teamContribution = 0;
$stmt = mysqli_prepare($conn, "
    SELECT
        (SELECT COUNT(*) FROM `tasks` t
            WHERE t.group_id IN (
                SELECT group_id FROM `group_members` WHERE student_id = ?
            )
              AND t.status = 'Completed') AS team_done,
        (SELECT COUNT(*) FROM `tasks` t2
            WHERE t2.group_id IN (
                SELECT group_id FROM `group_members` WHERE student_id = ?
            )) AS team_total
");
mysqli_stmt_bind_param($stmt, "ii", $studentID, $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

$teamDone  = (int)$rc['team_done'];
$teamTotal = (int)$rc['team_total'];
if ($teamTotal > 0) {
    $teamContribution = (int) round($teamDone / $teamTotal * 100);
}

// =========================================================
// 4. Academic Info — 拎所有已 submit 嘅 group
// =========================================================
$myProjectGroups = array();

$stmt = mysqli_prepare($conn, "
    SELECT
        g.id            AS group_id,
        g.name          AS team_name,
        p.id            AS project_id,
        p.name          AS project_name
    FROM `group_members` gm
    JOIN `groups` g ON g.id = gm.group_id
    LEFT JOIN `projects` p ON p.id = g.project_id
    WHERE gm.student_id = ?
      AND g.status IN ('Voting', 'Executing')
    ORDER BY g.created_at DESC
");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($rowG = mysqli_fetch_assoc($rs)) {
    $myProjectGroups[] = $rowG;
}
mysqli_stmt_close($stmt);

// -------- 當前選擇 --------
$selectedGroupID = 0;

if (isset($_GET['project_group'])) {
    $selectedGroupID = (int) $_GET['project_group'];
}

$currentProjectGroup = null;

if ($selectedGroupID > 0) {
    foreach ($myProjectGroups as $g) {
        if ((int)$g['group_id'] === $selectedGroupID) {
            $currentProjectGroup = $g;
            break;
        }
    }
}

if (!$currentProjectGroup && count($myProjectGroups) > 0) {
    $currentProjectGroup = $myProjectGroups[0];
    $selectedGroupID     = (int) $currentProjectGroup['group_id'];
}

$currentProject = '—';
$currentTeam    = '—';

if ($currentProjectGroup) {
    $currentProject = $currentProjectGroup['project_name'] ?: '—';
    $currentTeam    = $currentProjectGroup['team_name']    ?: '—';
}

// =========================================================
// 5. 顏色 palette
// =========================================================
$colorPalette = array(
    // [project_bg, project_fg, team_bg, team_fg]
        array('#dbeafe', '#1e40af', '#bfdbfe', '#1e3a8a'), // 藍
        array('#dcfce7', '#166534', '#bbf7d0', '#14532d'), // 綠
        array('#fef3c7', '#92400e', '#fde68a', '#78350f'), // 黃
        array('#fce7f3', '#9d174d', '#fbcfe8', '#831843'), // 粉紅
        array('#e9d5ff', '#6b21a8', '#d8b4fe', '#581c87'), // 紫
        array('#ffedd5', '#9a3412', '#fed7aa', '#7c2d12'), // 橙
        array('#cffafe', '#155e75', '#a5f3fc', '#164e63'), // 青
        array('#f3e8ff', '#7e22ce', '#e9d5ff', '#6b21a8'), // 淡紫
);

$groupColors = array();
foreach ($myProjectGroups as $i => $g) {
    $groupColors[(int)$g['group_id']] = $colorPalette[$i % count($colorPalette)];
}

$defaultColors = array('#f0f0f0', '#555', '#f0f0f0', '#555');

// =========================================================
// 6. Academic Year / Programme / Department
// =========================================================
$academicYear = '—';
if (!empty($student['grade_level'])) {
    $gl = (int)$student['grade_level'];
    $yearNum = ($gl >= 12) ? ($gl - 12 + 1) : $gl;
    $academicYear = '2026/2027 · Year ' . $yearNum;
}

$programme  = !empty($student['major']) ? $student['major'] : '—';
$department = 'Department of AI & Data';
$accountStatus = 'Active';

$nameParts = preg_split('/\s+/', trim($student['full_name']));
$initials  = '';
if (count($nameParts) >= 2) {
    $initials = strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[count($nameParts) - 1], 0, 1));
} elseif (count($nameParts) === 1) {
    $initials = strtoupper(substr($nameParts[0], 0, 2));
}

// =========================================================
// 7. Recent Account Activity（連 project / group）
// =========================================================
$accountActivities = array();

$stmt = mysqli_prepare($conn, "
    SELECT
        a.action,
        a.detail,
        a.created_at,
        a.project_id,
        a.group_id,
        p.name AS project_name,
        g.name AS team_name
    FROM `activities` a
    LEFT JOIN `projects` p ON p.id = a.project_id
    LEFT JOIN `groups`   g ON g.id = a.group_id
    WHERE a.actor_id = ?
    ORDER BY a.created_at DESC
    LIMIT 5
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($rowA = mysqli_fetch_assoc($rs)) {
    $accountActivities[] = $rowA;
}
mysqli_stmt_close($stmt);

// =========================================================
// 8. Helper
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Profile | TeamBox</title>

    <link rel="stylesheet" href="assets/css/student_profile.css?v=<?= filemtime('assets/css/student_profile.css') ?>">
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
        <a class="active" href="student_profile.php">Profile</a>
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

    <section class="page-heading">
        <h1>Student Profile</h1>
        <p>
            View your personal information, academic details,
            account security and TeamBox activities.
        </p>
    </section>

    <!-- Profile Header -->
    <section class="profile-header">
        <div class="profile-avatar">
            <?php echo htmlspecialchars($initials ?: 'ST'); ?>
        </div>
        <div class="profile-summary">
            <h2><?php echo htmlspecialchars($student['full_name']); ?></h2>
            <p>Student ID: <?php echo htmlspecialchars($student['student_number']); ?></p>
            <p><?php echo htmlspecialchars($programme); ?></p>
            <span class="account-status">
                <?php echo htmlspecialchars($accountStatus); ?> Account
            </span>
        </div>
    </section>

    <!-- Summary -->
    <section class="summary-grid">
        <div class="summary-card">
            <h3>Active Projects</h3>
            <p class="summary-number"><?php echo $activeProjects; ?></p>
            <p class="summary-description">Current project participation</p>
        </div>
        <div class="summary-card">
            <h3>Completed Tasks</h3>
            <p class="summary-number"><?php echo $completedTasks; ?></p>
            <p class="summary-description">Tasks completed by you</p>
        </div>
        <div class="summary-card">
            <h3>Team Contributions</h3>
            <p class="summary-number"><?php echo $teamContribution; ?>%</p>
            <p class="summary-description">Current project contribution</p>
        </div>
        <div class="summary-card">
            <h3>Files Uploaded</h3>
            <p class="summary-number"><?php echo $filesUploaded; ?></p>
            <p class="summary-description">Files shared with your team</p>
        </div>
    </section>

    <!-- Personal + Academic -->
    <section class="information-grid">
        <div class="content-box">
            <h2>Personal Information</h2>

            <div class="profile-detail">
                <strong>Full Name</strong>
                <span><?php echo htmlspecialchars($student['full_name']); ?></span>
            </div>
            <div class="profile-detail">
                <strong>Student ID</strong>
                <span><?php echo htmlspecialchars($student['student_number']); ?></span>
            </div>
            <div class="profile-detail">
                <strong>Email Address</strong>
                <span><?php echo htmlspecialchars($student['email']); ?></span>
            </div>
            <div class="profile-detail">
                <strong>Account Role</strong>
                <span><?php echo htmlspecialchars(ucfirst($student['role'])); ?></span>
            </div>
            <div class="profile-detail">
                <strong>Account Status</strong>
                <span><?php echo htmlspecialchars($accountStatus); ?></span>
            </div>
        </div>

        <div class="content-box">
            <h2>Academic Information</h2>

            <div class="profile-detail">
                <strong>Programme</strong>
                <span><?php echo htmlspecialchars($programme); ?></span>
            </div>
            <div class="profile-detail">
                <strong>Department</strong>
                <span><?php echo htmlspecialchars($department); ?></span>
            </div>
            <div class="profile-detail">
                <strong>Academic Year</strong>
                <span><?php echo htmlspecialchars($academicYear); ?></span>
            </div>
            <div class="profile-detail">
                <strong>Current Project</strong>
                <span><?php echo htmlspecialchars($currentProject); ?></span>
            </div>
            <div class="profile-detail">
                <strong>Team</strong>
                <span><?php echo htmlspecialchars($currentTeam); ?></span>
            </div>
        </div>
    </section>

    <!-- Change Password -->
    <section class="content-box" style="margin-bottom: 25px;">
        <h2>Change Password</h2>

        <div class="password-information">
            For your account security, choose a strong password with at
            least 6 characters, including letters and numbers.
        </div>

        <?php if ($pwdMsg !== ''): ?>
            <div class="alert <?php echo $pwdType === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <?php echo htmlspecialchars($pwdMsg); ?>
            </div>
        <?php endif; ?>

        <form action="student_profile.php" method="post">
            <div class="form-row">
                <div class="form-group">
                    <label for="currentPassword">Current Password</label>
                    <input type="password" id="currentPassword" name="currentPassword"
                           placeholder="Enter current password" required>
                </div>
                <div class="form-group">
                    <label for="newPassword">New Password</label>
                    <input type="password" id="newPassword" name="newPassword"
                           placeholder="Enter new password" required>
                </div>
            </div>

            <div class="form-group">
                <label for="confirmPassword">Confirm New Password</label>
                <input type="password" id="confirmPassword" name="confirmPassword"
                       placeholder="Re-enter new password" required>
            </div>

            <div class="form-actions">
                <button type="submit" name="savePassword" class="form-btn save-btn">
                    Update Password
                </button>
            </div>
        </form>
    </section>

    <!-- =========================================================
         Recent Activity（每條右邊有 project + team chip）
         ========================================================= -->
    <section class="content-box" style="margin-bottom: 25px;">
        <h2>Recent Account Activity</h2>

        <?php if (count($accountActivities) === 0): ?>
            <p class="muted">No recent activity.</p>
        <?php endif; ?>

        <?php foreach ($accountActivities as $a): ?>
            <?php
            // 拎對應顏色（如果有 group_id）
            $gid = (int)$a['group_id'];
            $colors = isset($groupColors[$gid]) ? $groupColors[$gid] : $defaultColors;
            ?>
            <div class="activity-item">
                <div class="activity-left">
                    <div class="activity-dot"></div>
                    <div class="activity-content">
                        <h3><?php echo htmlspecialchars($a['action']); ?></h3>
                        <p>
                            <?php echo htmlspecialchars($a['detail']); ?>
                            · <span class="muted"><?php echo timeAgo($a['created_at']); ?></span>
                        </p>
                    </div>
                </div>

                <!-- 右邊：project chip + team chip -->
                <div class="activity-chips">

                    <?php if (!empty($a['project_name'])): ?>
                        <span class="activity-chip"
                              style="background: <?php echo $colors[0]; ?>;
                                      color: <?php echo $colors[1]; ?>;
                                      border-color: <?php echo $colors[1]; ?>;">

                            <?php echo htmlspecialchars($a['project_name']); ?>
                        </span>
                    <?php endif; ?>

                    <?php if (!empty($a['team_name'])): ?>
                        <span class="activity-chip"
                              style="background: <?php echo $colors[2]; ?>;
                                      color: <?php echo $colors[3]; ?>;
                                      border-color: <?php echo $colors[3]; ?>;">
                            <?php echo htmlspecialchars($a['team_name']); ?>
                        </span>
                    <?php endif; ?>

                </div>
            </div>
        <?php endforeach; ?>
    </section>

</main>


    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>