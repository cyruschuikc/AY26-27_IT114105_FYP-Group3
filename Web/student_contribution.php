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

/* =========================================================
   1. student_id
   ========================================================= */
$studentID   = 0;
$studentName = '';

$stmt = mysqli_prepare($conn, "
    SELECT s.id AS student_id, u.username
    FROM `students` s
    JOIN `users` u ON u.id = s.user_id
    WHERE s.user_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if (!$rc) {
    header('Location: logout.php');
    exit;
}
$studentID   = (int) $rc['student_id'];
$studentName = $rc['username'];

/* =========================================================
   1.5 Unread notifications + preview
   ========================================================= */
$unreadNotifications = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c FROM `notifications`
    WHERE user_id = ? AND is_read = 0
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$unreadNotifications = (int) $rc['c'];
mysqli_stmt_close($stmt);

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

/* =========================================================
   2. My groups (Voting / Executing)
   ========================================================= */
$myGroups = array();

$stmt = mysqli_prepare($conn, "
    SELECT
        g.id            AS group_id,
        g.name          AS group_name,
        g.status,
        g.leader_id,
        p.name          AS project_name,
        c.code          AS course_code
    FROM `group_members` gm
    JOIN `groups` g ON g.id = gm.group_id
    LEFT JOIN `projects` p ON p.id = g.project_id
    LEFT JOIN `courses`  c ON c.id = g.course_id
    WHERE gm.student_id = ?
      AND g.status IN ('Voting', 'Executing')
    ORDER BY g.created_at DESC
");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $myGroups[] = $row;
}
mysqli_stmt_close($stmt);

/* =========================================================
   3. Active group
   ========================================================= */
$activeGroupID = 0;
if (isset($_GET['group_id'])) {
    $activeGroupID = (int) $_GET['group_id'];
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
    $activeGroupID = (int) $myGroup['group_id'];
}

/* =========================================================
   4. Score = completed tasks (10 each) + approved logs
   ========================================================= */
$memberStats    = array();
$totalTeamScore = 0;
$topContributor = '—';
$topScore       = 0;
$totalMembers   = 0;

if ($myGroup) {

    /* 4.1 members */
    $members = array();
    $stmt = mysqli_prepare($conn, "
        SELECT
            s.id            AS student_id,
            s.student_number,
            u.username      AS name,
            gm.role
        FROM `group_members` gm
        JOIN `students` s ON s.id = gm.student_id
        JOIN `users`    u ON u.id = s.user_id
        WHERE gm.group_id = ?
        ORDER BY gm.role DESC, s.id
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $members[] = $row;
    }
    mysqli_stmt_close($stmt);

    /* 4.2 init stats */
    foreach ($members as $m) {
        $sid = (int)$m['student_id'];
        $memberStats[$sid] = array(
                'student_id'      => $sid,
                'student_number'  => $m['student_number'],
                'name'            => $m['name'],
                'role'            => $m['role'],
                'tasks_completed' => 0,
                'task_points'     => 0,
                'logged_approved' => 0,
                'logged_pending'  => 0,
                'logged_points'   => 0,
                'total_points'    => 0
        );
    }
    $totalMembers = count($memberStats);

    /* 4.3 completed tasks (Waiting_Confirm + Completed = 10 pts each) */
    $stmt = mysqli_prepare($conn, "
        SELECT assigned_to, COUNT(*) AS c
        FROM `tasks`
        WHERE group_id = ?
          AND status IN ('Waiting_Confirm', 'Completed')
          AND assigned_to IS NOT NULL
        GROUP BY assigned_to
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $sid = (int)$row['assigned_to'];
        if (isset($memberStats[$sid])) {
            $memberStats[$sid]['tasks_completed'] = (int)$row['c'];
            $memberStats[$sid]['task_points']     = (int)$row['c'] * 10;
        }
    }
    mysqli_stmt_close($stmt);

    /* 4.4 approved logged contributions */
    $stmt = mysqli_prepare($conn, "
        SELECT
            student_id,
            COUNT(*) AS c,
            SUM(CASE WHEN points_awarded > 0 THEN points_awarded ELSE 10 END) AS pts
        FROM `contributions`
        WHERE group_id = ?
          AND confirmation_status = 'Approved'
        GROUP BY student_id
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $sid = (int)$row['student_id'];
        if (isset($memberStats[$sid])) {
            $memberStats[$sid]['logged_approved'] = (int)$row['c'];
            $memberStats[$sid]['logged_points']   = (int)$row['pts'];
        }
    }
    mysqli_stmt_close($stmt);

    /* 4.5 pending logged contributions (info only) */
    $stmt = mysqli_prepare($conn, "
        SELECT student_id, COUNT(*) AS c
        FROM `contributions`
        WHERE group_id = ?
          AND confirmation_status = 'Pending'
        GROUP BY student_id
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $sid = (int)$row['student_id'];
        if (isset($memberStats[$sid])) {
            $memberStats[$sid]['logged_pending'] = (int)$row['c'];
        }
    }
    mysqli_stmt_close($stmt);

    /* 4.6 totals */
    foreach ($memberStats as $sid => $stat) {
        $memberStats[$sid]['total_points'] =
                $stat['task_points'] + $stat['logged_points'];
    }

    foreach ($memberStats as $sid => $stat) {
        $totalTeamScore += $stat['total_points'];
        if ($stat['total_points'] > $topScore) {
            $topScore = $stat['total_points'];
            $topContributor = $stat['name'];
        }
    }
}

/* =========================================================
   5. Summary numbers
   ========================================================= */
$averageScore = $totalMembers > 0 ? round($totalTeamScore / $totalMembers) : 0;

$balanceLabel = '—';
if ($totalMembers > 0) {
    $scores = array();
    foreach ($memberStats as $stat) {
        $scores[] = $stat['total_points'];
    }
    $maxScore = max($scores);
    $minScore = min($scores);
    $diff = $maxScore - $minScore;

    if ($diff <= 5)       $balanceLabel = 'Excellent';
    elseif ($diff <= 15)  $balanceLabel = 'Good';
    elseif ($diff <= 30)  $balanceLabel = 'Fair';
    else                  $balanceLabel = 'Uneven';
}

/* =========================================================
   6. Colours
   ========================================================= */
$palette = array(
        '#000000', '#555555', '#999999', '#cccccc',
        '#175196', '#2e9d4d', '#e0a030', '#c62828',
        '#6b21a8', '#0891b2'
);

$memberColors = array();
$colorIndex = 0;
foreach ($memberStats as $sid => $stat) {
    $memberColors[$sid] = $palette[$colorIndex % count($palette)];
    $colorIndex++;
}

/* =========================================================
   7. Completed task points history
   ========================================================= */
$completedTaskPointHistory = array();
if ($myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            t.id,
            t.title,
            t.completed_at,
            t.created_at,
            u.username AS member_name,
            s.student_number
        FROM `tasks` t
        JOIN `students` s ON s.id = t.assigned_to
        JOIN `users` u ON u.id = s.user_id
        WHERE t.group_id = ?
          AND t.status = 'Completed'
          AND t.assigned_to IS NOT NULL
        ORDER BY COALESCE(t.completed_at, t.created_at) DESC, t.id DESC
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $completedTaskPointHistory[] = $row;
    }
    mysqli_stmt_close($stmt);
}

/* =========================================================
   7. Recent approved contribution activity
   ========================================================= */
$recentActivities = array();

if ($myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            c.id,
            c.title,
            c.notes,
            c.type,
            c.contribution_date,
            c.confirmed_at,
            c.created_at,
            c.points_awarded,
            u.username AS actor_name,
            s.student_number
        FROM `contributions` c
        LEFT JOIN `students` s ON s.id = c.student_id
        LEFT JOIN `users`    u ON u.id = s.user_id
        WHERE c.group_id = ?
          AND c.confirmation_status = 'Approved'
        ORDER BY COALESCE(c.confirmed_at, c.created_at) DESC
        LIMIT 10
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $recentActivities[] = $row;
    }
    mysqli_stmt_close($stmt);
}

/* =========================================================
   8. Helpers
   ========================================================= */
if (!function_exists('initials')) {
    function initials($name) {
        $parts = preg_split('/\s+/', trim($name));
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
        }
        return strtoupper(substr($name, 0, 2));
    }
}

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
    <title>Contribution Analysis | TeamBox</title>

    <link rel="stylesheet" href="assets/css/student_contribution.css?v=<?= filemtime('assets/css/student_contribution.css') ?>">
    <link rel="stylesheet" href="assets/css/student_shell.css?v=<?= filemtime('assets/css/student_shell.css') ?>">
</head>

<body>

<aside class="teacher-style-sidebar" aria-label="Student navigation">
    <a href="student_profile.php" class="sidebar-user" title="View My Profile" aria-label="View My Profile">
        <div class="sidebar-avatar" aria-label="Student initials">
            <?php
            $nameParts = preg_split('/\s+/', trim($studentName));
            $firstInitial = strtoupper(substr($nameParts[0], 0, 1));
            $lastInitial = count($nameParts) > 1
                    ? strtoupper(substr($nameParts[count($nameParts) - 1], 0, 1))
                    : '';
            echo htmlspecialchars($firstInitial . $lastInitial, ENT_QUOTES, 'UTF-8');
            ?>
        </div>
        <div class="sidebar-user-info">
            <strong><?php echo htmlspecialchars($studentName); ?></strong>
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
        <a class="active" href="student_contribution.php">Contribution</a>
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

    <?php if (count($myGroups) === 0): ?>

        <section class="page-heading">
            <div>
                <h1>Contribution Analysis</h1>
                <p>You don't have an active team yet.</p>
            </div>
        </section>

        <div class="empty-state">
            <h2>No active team</h2>
            <p>
                Contribution analysis is only available after your team
                has been submitted to your supervisor.
            </p>
            <a href="student_create_group.php" class="create-group-btn">
                Go to Create Group
            </a>
        </div>

    <?php else: ?>

    <?php if (count($myGroups) > 1): ?>
        <div class="group-switcher">
            <label for="groupSwitcher">Switch Project / Group:</label>
            <select id="groupSwitcher" onchange="switchGroup(this.value)">
                <?php foreach ($myGroups as $g): ?>
                    <option value="<?php echo (int)$g['group_id']; ?>"
                            <?php echo ((int)$g['group_id'] === $activeGroupID) ? 'selected' : ''; ?>>
                        <?php
                        echo htmlspecialchars(
                                ($g['course_code'] ? $g['course_code'] . ' - ' : '')
                                . $g['project_name']
                                . ' / ' . $g['group_name']
                        );
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <script>
            function switchGroup(groupId) {
                window.location.href = 'student_contribution.php?group_id=' + groupId;
            }
        </script>
    <?php endif; ?>

        <section class="page-heading">
            <div>
                <h1>Contribution Analysis</h1>
                <p>
                    Track each member's participation. Contribution scores combine
                    completed tasks (10 points each) and voluntary contribution logs
                    that every other groupmate has approved (10 points each).
                </p>
            </div>
            <button type="button" class="export-btn">Export Report (PDF)</button>
        </section>

        <!-- Summary Cards -->
        <section class="summary-grid">
            <div class="summary-card">
                <h2>Total Team Score</h2>
                <p class="summary-number"><?php echo $totalTeamScore; ?></p>
                <p class="summary-description">Combined contribution points</p>
            </div>

            <div class="summary-card">
                <h2>Average Score</h2>
                <p class="summary-number"><?php echo $averageScore; ?></p>
                <p class="summary-description">Average per member</p>
            </div>

            <div class="summary-card">
                <h2>Top Contributor</h2>
                <p class="summary-number"><?php echo $topScore; ?></p>
                <p class="summary-description"><?php echo htmlspecialchars($topContributor); ?></p>
            </div>

            <div class="summary-card">
                <h2>Team Balance</h2>
                <p class="summary-number"><?php echo htmlspecialchars($balanceLabel); ?></p>
                <p class="summary-description">Distribution of contribution points</p>
            </div>
        </section>

        <!-- Pie Chart -->
        <section class="content-box">
            <h2>Contribution Distribution</h2>

            <div class="chart-wrapper">
                <?php
                $offset = 25;
                $chartSegments = array();
                foreach ($memberStats as $sid => $stat) {
                    $pct  = $totalTeamScore > 0 ? ($stat['total_points'] / $totalTeamScore) * 100 : 0;
                    $dash = round($pct, 2);
                    $gap  = round(100 - $pct, 2);
                    $chartSegments[] = array(
                            'color'  => $memberColors[$sid],
                            'dash'   => $dash,
                            'gap'    => $gap,
                            'offset' => $offset,
                            'name'   => $stat['name'],
                            'points' => $stat['total_points'],
                            'pct'    => round($pct, 1)
                    );
                    $offset -= $pct;
                }
                ?>
                <svg class="pie-chart" viewBox="0 0 42 42">
                    <circle cx="21" cy="21" r="15.915"
                            fill="transparent" stroke="#eeeeee" stroke-width="8"></circle>

                    <?php if ($totalTeamScore > 0): ?>
                        <?php foreach ($chartSegments as $seg): ?>
                            <?php if ($seg['dash'] > 0): ?>
                                <circle cx="21" cy="21" r="15.915"
                                        fill="transparent"
                                        stroke="<?php echo htmlspecialchars($seg['color']); ?>"
                                        stroke-width="8"
                                        stroke-dasharray="<?php echo $seg['dash']; ?> <?php echo $seg['gap']; ?>"
                                        stroke-dashoffset="<?php echo $seg['offset']; ?>">
                                    <title><?php echo htmlspecialchars($seg['name']); ?> · <?php echo $seg['points']; ?> pts (<?php echo $seg['pct']; ?>%)</title>
                                </circle>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <text x="21" y="20" text-anchor="middle" font-size="4" font-weight="bold" fill="#222">
                        <?php echo $totalTeamScore; ?>
                    </text>
                    <text x="21" y="24.5" text-anchor="middle" font-size="2.2" fill="#777">
                        Total Points
                    </text>
                </svg>

                <div class="chart-legend">
                    <?php if (count($chartSegments) === 0): ?>
                        <p class="muted">No contribution data yet.</p>
                    <?php endif; ?>

                    <?php foreach ($chartSegments as $seg): ?>
                        <div class="legend-item">
                            <div class="legend-color" style="background: <?php echo htmlspecialchars($seg['color']); ?>;"></div>
                            <div class="legend-info">
                                <h3><?php echo htmlspecialchars($seg['name']); ?></h3>
                                <p><?php echo (int)$seg['points']; ?> points</p>
                            </div>
                            <div class="legend-percent"><?php echo $seg['pct']; ?>%</div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <!-- Member Contribution Details -->
        <section class="content-box">
            <h2>Member Contribution Details</h2>

            <?php if (count($memberStats) === 0): ?>
                <p class="muted">No members in this group yet.</p>
            <?php endif; ?>

            <?php
            $maxMemberScore = 0;
            foreach ($memberStats as $stat) {
                if ($stat['total_points'] > $maxMemberScore) $maxMemberScore = $stat['total_points'];
            }
            ?>

            <?php foreach ($memberStats as $sid => $stat): ?>
                <?php
                $barWidth    = $maxMemberScore > 0 ? round(($stat['total_points'] / $maxMemberScore) * 100) : 0;
                $avatarColor = $memberColors[$sid];
                ?>
                <div class="member-contrib">
                    <div class="member-header">
                        <div class="member-left">
                            <div class="member-avatar" style="background: <?php echo htmlspecialchars($avatarColor); ?>;">
                                <?php echo htmlspecialchars(initials($stat['name'])); ?>
                            </div>
                            <div class="member-info">
                                <h3>
                                    <?php echo htmlspecialchars($stat['name']); ?>
                                    <?php if ($stat['role'] === 'leader'): ?>
                                        (Leader)
                                    <?php endif; ?>
                                </h3>
                                <p>Student ID: <?php echo htmlspecialchars($stat['student_number']); ?></p>
                            </div>
                        </div>
                        <div class="member-score"><?php echo $stat['total_points']; ?> pts</div>
                    </div>

                    <div class="contrib-bar">
                        <div class="contrib-value" style="width: <?php echo $barWidth; ?>%; background: <?php echo htmlspecialchars($avatarColor); ?>;"></div>
                    </div>

                    <div class="contrib-details">
                        <span>
                            Tasks Completed: <?php echo (int)$stat['tasks_completed']; ?>
                            (<?php echo (int)$stat['task_points']; ?> pts)
                        </span>
                        <span>
                            Logged Contributions: <?php echo (int)$stat['logged_approved']; ?>
                            (<?php echo (int)$stat['logged_points']; ?> pts)
                            <?php if ($stat['logged_pending'] > 0): ?>
                                · <?php echo (int)$stat['logged_pending']; ?> pending
                            <?php endif; ?>
                        </span>
                        <span>Total: <strong><?php echo (int)$stat['total_points']; ?> pts</strong></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>

        <!-- Completed tasks that earned contribution points -->
        <section class="content-box">
            <h2>Completed Task Points History</h2>
            <?php if (count($completedTaskPointHistory) === 0): ?>
                <p class="muted">No completed tasks have earned contribution points yet.</p>
            <?php endif; ?>
            <?php foreach ($completedTaskPointHistory as $taskHistory): ?>
                <div class="activity-item">
                    <div class="activity-icon">✓</div>
                    <div class="activity-content">
                        <h3><?php echo htmlspecialchars($taskHistory['member_name']); ?></h3>
                        <p>
                            Completed task: <?php echo htmlspecialchars($taskHistory['title']); ?>
                            <?php if (!empty($taskHistory['student_number'])): ?>
                                · <?php echo htmlspecialchars($taskHistory['student_number']); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="activity-points">+10 pts</div>
                    <div class="activity-time"><?php echo timeAgo($taskHistory['completed_at'] ?: $taskHistory['created_at']); ?></div>
                </div>
            <?php endforeach; ?>
        </section>

        <!-- Recent activity (approved logs only) -->
        <section class="content-box">
            <h2>Recent Contribution Activity</h2>

            <?php if (count($recentActivities) === 0): ?>
                <p class="muted">No approved contribution logs yet.</p>
            <?php endif; ?>

            <?php foreach ($recentActivities as $a): ?>
                <?php
                $pts = (int)$a['points_awarded'];
                if ($pts <= 0) $pts = 10;
                ?>
                <div class="activity-item">
                    <div class="activity-icon">✓</div>
                    <div class="activity-content">
                        <h3><?php echo htmlspecialchars($a['actor_name'] ?: 'System'); ?></h3>
                        <p>
                            <?php if (!empty($a['type'])): ?>
                                [<?php echo htmlspecialchars($a['type']); ?>]
                            <?php endif; ?>
                            <?php echo htmlspecialchars($a['title']); ?>
                        </p>
                        <?php if (!empty($a['notes'])): ?>
                            <p style="margin-top:4px; color:#999; font-size:12px; font-style:italic;">
                                <?php echo htmlspecialchars($a['notes']); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                    <div class="activity-points">+<?php echo $pts; ?> pts</div>
                    <div class="activity-time">
                        <?php echo timeAgo($a['confirmed_at'] ?: $a['created_at']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>

        <!-- Info note -->
        <div class="info-note">
            The contribution score is calculated automatically by the system.
            It includes two parts: (1) completed tasks confirmed by the assigner
            (10 points each), and (2) voluntary contribution logs that have been
            approved by groupmates (10 points each). File uploads and chat
            messages do not contribute to the score.
        </div>

    <?php endif; ?>

</main>


    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>