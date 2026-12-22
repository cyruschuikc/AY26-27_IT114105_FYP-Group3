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
// Unread notifications
// =========================================================
$unreadNotifications = 0;

$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c
    FROM `notifications`
    WHERE user_id = ?
      AND is_read = 0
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
// 1. Get student_id
// =========================================================
$studentID = 0;

$stmt = mysqli_prepare($conn, "SELECT id FROM `students` WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if ($rc) {
    $studentID = (int) $rc['id'];
} else {
    header('Location: logout.php');
    exit;
}

// =========================================================
// 2. Get all groups this student has joined
// =========================================================
$myGroups = array();

$stmt = mysqli_prepare($conn, "
    SELECT
        g.id            AS group_id,
        g.name          AS group_name,
        g.status,
        g.max_members,
        g.project_id,
        g.course_id,
        g.leader_id,
        g.creator_id,
        g.created_at,
        p.name          AS project_name,
        p.supervisor_id AS supervisor_id,
            p.post_deadline_action,
            p.team_deadline,
        t.user_id       AS supervisor_user_id,
        tu.username     AS supervisor_name,
        c.code          AS course_code,
        c.name          AS course_name,
        (SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.group_id = g.id) AS member_count
    FROM `group_members` gm
    JOIN `groups` g ON g.id = gm.group_id
    LEFT JOIN `projects` p  ON p.id = g.project_id
    LEFT JOIN `teachers` t  ON t.id = p.supervisor_id
    LEFT JOIN `users`    tu ON tu.id = t.user_id
    LEFT JOIN `courses`  c  ON c.id = g.course_id
    WHERE gm.student_id = ?
      AND g.status <> 'Completed'
    ORDER BY g.created_at DESC
");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);

while ($row = mysqli_fetch_assoc($rs)) {
    $myGroups[] = $row;
}
mysqli_stmt_close($stmt);

// =========================================================
// 3. Decide active group
// =========================================================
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

// =========================================================
// 3.5 檢查投票超時（48 小時）
// =========================================================
if ($myGroup && $myGroup['status'] === 'Voting') {
    require_once __DIR__ . '/check_voting_timeout.php';
    finalizeGroupVoting($conn, (int)$myGroup['group_id']);

    $stmtRefresh = mysqli_prepare($conn, "
        SELECT
            g.id            AS group_id,
            g.name          AS group_name,
            g.status,
            g.max_members,
            g.project_id,
            g.course_id,
            g.leader_id,
            g.creator_id,
            g.created_at,
            p.name          AS project_name,
            p.supervisor_id AS supervisor_id,
            p.post_deadline_action,
            p.team_deadline,
            t.user_id       AS supervisor_user_id,
            tu.username     AS supervisor_name,
            c.code          AS course_code,
            c.name          AS course_name,
            (SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.group_id = g.id) AS member_count
        FROM `groups` g
        LEFT JOIN `projects` p  ON p.id = g.project_id
        LEFT JOIN `teachers` t  ON t.id = p.supervisor_id
        LEFT JOIN `users`    tu ON tu.id = t.user_id
        LEFT JOIN `courses`  c  ON c.id = g.course_id
        WHERE g.id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmtRefresh, "i", $myGroup['group_id']);
    mysqli_stmt_execute($stmtRefresh);
    $rsRefresh = mysqli_stmt_get_result($stmtRefresh);
    $refreshed = mysqli_fetch_assoc($rsRefresh);
    mysqli_stmt_close($stmtRefresh);

    if ($refreshed) {
        $myGroup = $refreshed;

        foreach ($myGroups as $idx => $g) {
            if ((int)$g['group_id'] === (int)$myGroup['group_id']) {
                $myGroups[$idx] = $myGroup;
                break;
            }
        }
    }
}

// =========================================================
// 4. Group members
// =========================================================
$groupMembers = array();

if ($myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            s.id AS student_id,
            s.student_number,
            u.username,
            gm.role,
            gm.joined_at
        FROM `group_members` gm
        JOIN `students` s ON s.id = gm.student_id
        JOIN `users`    u ON u.id = s.user_id
        WHERE gm.group_id = ?
        ORDER BY gm.joined_at
    ");
    mysqli_stmt_bind_param($stmt, "i", $myGroup['group_id']);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($rs)) {
        $groupMembers[] = $row;
    }
    mysqli_stmt_close($stmt);
}

// =========================================================
// 5. Invitations
// =========================================================
$invitations = array();

if ($myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            i.id,
            i.status,
            i.sent_at,
            i.responded_at,
            s.id AS invitee_student_id,
            s.student_number,
            u.username
        FROM `invitations` i
        JOIN `students` s ON s.id = i.invitee_id
        JOIN `users`    u ON u.id = s.user_id
        WHERE i.group_id = ?
        ORDER BY i.sent_at DESC
    ");
    mysqli_stmt_bind_param($stmt, "i", $myGroup['group_id']);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($rs)) {
        $invitations[] = $row;
    }
    mysqli_stmt_close($stmt);
}

// =========================================================
// 5.5 Pending teacher approval for active group
// =========================================================
$hasPendingApproval = false;
if ($myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT 1 FROM `group_requests`
        WHERE project_id = ? AND group_name = ? AND status = 'Pending'
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "is", $myGroup['project_id'], $myGroup['group_name']);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $hasPendingApproval = (mysqli_fetch_assoc($rs) !== null);
    mysqli_stmt_close($stmt);
}
// =========================================================
// 6. Vote results
// =========================================================
$voteResults = array();

if ($myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            s.id AS student_id,
            s.student_number,
            u.username,
            COUNT(v.id) AS vote_count
        FROM `leader_votes` v
        JOIN `students` s ON s.id = v.candidate_id
        JOIN `users`    u ON u.id = s.user_id
        WHERE v.group_id = ?
        GROUP BY s.id, s.student_number, u.username
        ORDER BY vote_count DESC
    ");
    mysqli_stmt_bind_param($stmt, "i", $myGroup['group_id']);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($rs)) {
        $voteResults[] = $row;
    }
    mysqli_stmt_close($stmt);
}

// =========================================================
// 6.5 總票數 + 投票截止時間
// =========================================================
$totalVotes = 0;
foreach ($voteResults as $vr) {
    $totalVotes += (int)$vr['vote_count'];
}

$votingDeadline = null;

if ($myGroup && $myGroup['status'] === 'Voting') {
    $stmt = mysqli_prepare($conn, "
        SELECT formed_at FROM `groups` WHERE id = ? LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "i", $myGroup['group_id']);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rowTime = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);

    if ($rowTime && !empty($rowTime['formed_at'])) {
        $startTs  = strtotime($rowTime['formed_at']);
        $deadline = $startTs + 48 * 3600;
        $votingDeadline = date('d M Y, H:i', $deadline);
    }
}

// =========================================================
// 6.6 查自己投咗邊個
// =========================================================
$myVoteCandidateID = 0;

if ($myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT candidate_id
        FROM `leader_votes`
        WHERE group_id = ? AND voter_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "ii", $myGroup['group_id'], $studentID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rowMyVote = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);

    if ($rowMyVote) {
        $myVoteCandidateID = (int)$rowMyVote['candidate_id'];
    }
}

$hasVoted = ($myVoteCandidateID > 0);

// =========================================================
// 7. Helper functions
// =========================================================
if (!function_exists('initials')) {
    function initials($name) {
        $parts = preg_split('/\s+/', trim($name));
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
        }
        return strtoupper(substr($name, 0, 2));
    }
}

if (!function_exists('statusClass')) {
    function statusClass($status) {
        switch ($status) {
            case 'Accepted':  return 'status-accepted';
            case 'Rejected':  return 'status-rejected';
            case 'Cancelled': return 'status-cancelled';
            case 'Leave':     return 'status-leave';
            default:          return 'status-pending';
        }
    }
}

// Student display name for shared sidebar.
$sidebarStudentName = 'Student';
$stmtSidebarName = mysqli_prepare($conn, "SELECT username FROM `users` WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($stmtSidebarName, 'i', $userID);
mysqli_stmt_execute($stmtSidebarName);
$sidebarNameRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtSidebarName));
if ($sidebarNameRow) {
    $sidebarStudentName = $sidebarNameRow['username'];
}
mysqli_stmt_close($stmtSidebarName);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Group | TeamBox</title>

    <link rel="stylesheet" href="assets/css/student_create_group.css?v=<?= filemtime('assets/css/student_create_group.css') ?>">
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
        <a class="active" href="student_create_group.php">Create Group</a>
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
        <h1>Create Group</h1>
        <p>
            Name your group, choose the course and project,
            invite classmates by Student ID, then send the group
            when the team is full. Depending on the project rule, voting starts immediately after notifying the teacher or after teacher approval.
        </p>
    </section>

    <?php if (isset($_GET['msg'])): ?>
        <?php if ($_GET['msg'] === 'accepted'): ?>
            <div class="alert alert-success">Invitation accepted. You have joined the group.</div>
        <?php elseif ($_GET['msg'] === 'created'): ?>
            <div class="alert alert-success">Group created successfully.</div>
        <?php elseif ($_GET['msg'] === 'invited'): ?>
            <div class="alert alert-success">Invitation sent.</div>
        <?php elseif ($_GET['msg'] === 'cancel'): ?>
            <div class="alert alert-success">Invitation cancelled.</div>
        <?php elseif ($_GET['msg'] === 'locked'): ?>
            <div class="alert alert-error">This group has been locked. Invitations are no longer allowed.</div>
        <?php elseif ($_GET['msg'] === 'full'): ?>
            <div class="alert alert-error">This group is already full. You cannot send more invitations.</div>
        <?php elseif ($_GET['msg'] === 'voted'): ?>
            <div class="alert alert-success">Your vote has been recorded.</div>
        <?php elseif ($_GET['msg'] === 'sent'): ?>
            <div class="alert alert-success">Teacher notified. Group leader voting is now open for 48 hours.</div>
        <?php elseif ($_GET['msg'] === 'approvalpending'): ?>
            <div class="alert alert-success">Group submitted for teacher approval. Voting will open after the teacher confirms.</div>
        <?php elseif ($_GET['msg'] === 'alreadyrequested'): ?>
            <div class="alert alert-error">This group already has a pending teacher approval request.</div>
        <?php elseif ($_GET['msg'] === 'notfound'): ?>
            <div class="alert alert-error">Student ID not found.</div>
        <?php elseif ($_GET['msg'] === 'notfull'): ?>
            <div class="alert alert-error">Team is not full yet.</div>
        <?php elseif ($_GET['msg'] === 'notenrolled'): ?>
            <div class="alert alert-error">You are not enrolled in this course.</div>
        <?php elseif ($_GET['msg'] === 'notfree'): ?>
            <div class="alert alert-error">This project no longer allows student-created teams, or its team deadline has passed.</div>
        <?php elseif ($_GET['msg'] === 'invalidteam'): ?>
            <div class="alert alert-error">The team size configured by the teacher is invalid.</div>
        <?php elseif ($_GET['msg'] === 'alreadyinproject'): ?>
            <div class="alert alert-error">You are already in a team for this project.</div>
        <?php elseif ($_GET['msg'] === 'crossclass'): ?>
            <div class="alert alert-error">This student is not in the home class or an approved partner class for this project.</div>
        <?php elseif ($_GET['msg'] === 'notcreator'): ?>
            <div class="alert alert-error">Only the group creator can send to supervisor.</div>
        <?php elseif ($_GET['msg'] === 'notwaiting'): ?>
            <div class="alert alert-error">The group is not in the correct state to send to supervisor.</div>
        <?php elseif ($_GET['msg'] === 'left'): ?>
            <div class="alert alert-success">You have left the group.</div>
        <?php elseif ($_GET['msg'] === 'cantleave'): ?>
            <div class="alert alert-error">You cannot leave the group at this stage.</div>
        <?php elseif ($_GET['msg'] === 'creatorcannotleave'): ?>
            <div class="alert alert-error">The group creator cannot leave the group.</div>
        <?php elseif ($_GET['msg'] === 'error'): ?>
            <div class="alert alert-error">Something went wrong. Please try again.</div>
        <?php endif; ?>
    <?php endif; ?>

    <section class="create-group-section">

        <h2>Create Group</h2>

        <form action="create_group_process.php" method="post">

            <div class="create-group-grid">

                <div class="form-group">
                    <label for="newGroupName">Group Name</label>
                    <input type="text" id="newGroupName" name="newGroupName"
                           placeholder="e.g. Team A" required>
                </div>

                <div class="form-group">
                    <label for="courseID">Course</label>
                    <select id="courseID" name="courseID" required>
                        <option value="">-- Select Course --</option>
                        <?php
                        $stmtCourse = mysqli_prepare($conn, "
                            SELECT c.id, c.code, c.name
                            FROM `course_enrollments` ce
                            JOIN `courses` c ON c.id = ce.course_id
                            WHERE ce.student_id = ?
                            ORDER BY c.code
                        ");
                        mysqli_stmt_bind_param($stmtCourse, "i", $studentID);
                        mysqli_stmt_execute($stmtCourse);
                        $rsCourse = mysqli_stmt_get_result($stmtCourse);

                        while ($c = mysqli_fetch_assoc($rsCourse)) {
                            echo '<option value="' . (int)$c['id'] . '">'
                                    . htmlspecialchars($c['code'] . ' - ' . $c['name'])
                                    . '</option>';
                        }
                        mysqli_stmt_close($stmtCourse);
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="projectID">Project</label>
                    <select id="projectID" name="projectID" required>
                        <option value="">-- Select Project --</option>
                        <?php
                        $stmtProj = mysqli_prepare($conn, "
                            SELECT
                                p.id,
                                p.name,
                                p.topic_mode,
                                p.default_max_members,
                                c.code AS course_code
                            FROM `projects` p
                            INNER JOIN `students` st ON st.id = ?
                            LEFT JOIN `courses` c ON c.id = p.course_id
                            WHERE p.status <> 'Archived'
                              AND p.is_draft = 0
                              AND p.team_mode = 'Free'
                              AND (p.team_deadline IS NULL OR p.team_deadline >= CURDATE())
                              AND (
                                  p.class_id IS NULL
                                  OR p.class_id = st.class_id
                                  OR (
                                      p.allow_cross_class = 1
                                      AND EXISTS (
                                          SELECT 1 FROM `project_cross_classes` pcc
                                          WHERE pcc.project_id = p.id
                                            AND pcc.class_id = st.class_id
                                      )
                                  )
                              )
                              AND NOT EXISTS (
                                  SELECT 1
                                  FROM `group_members` existing_gm
                                  INNER JOIN `groups` existing_g
                                          ON existing_g.id = existing_gm.group_id
                                  WHERE existing_gm.student_id = st.id
                                    AND existing_g.project_id = p.id
                              )
                              AND (
                                    p.visibility = 'All'
                                    OR p.course_id IN (
                                        SELECT ce.course_id
                                        FROM `course_enrollments` ce
                                        WHERE ce.student_id = ?
                                    )
                                  )
                            ORDER BY p.name
                        ");
                        mysqli_stmt_bind_param($stmtProj, "ii", $studentID, $studentID);
                        mysqli_stmt_execute($stmtProj);
                        $rsProj = mysqli_stmt_get_result($stmtProj);
                        $availableProjects = array();
                        while ($p = mysqli_fetch_assoc($rsProj)) {
                            $availableProjects[] = $p;
                        }
                        mysqli_stmt_close($stmtProj);
                        if (count($availableProjects) === 0) {
                            echo '<option value="" disabled>No eligible project available</option>';
                        }
                        foreach ($availableProjects as $p) {
                            echo '<option value="' . (int)$p['id'] . '" data-max-members="' . (int)$p['default_max_members'] . '" data-topic-mode="' . htmlspecialchars($p['topic_mode']) . '">'
                                    . htmlspecialchars($p['name'] . ($p['course_code'] ? ' (' . $p['course_code'] . ')' : ''))
                                    . '</option>';
                        }
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Team Size</label>
                    <div id="teamSizeReadout" class="team-rule-readout">
                        Select a project to see the team size set by your teacher.
                    </div>
                    <span class="field-help">Only projects with free team formation are available here.</span>
                </div>

            </div>

            <?php if (count($availableProjects) === 0): ?>

            <?php endif; ?>

            <button type="submit" class="primary-btn" <?= count($availableProjects) === 0 ? 'disabled' : '' ?>>Create Group</button>

        </form>

    </section>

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
                                . ' (' . $g['status'] . ')'
                        );
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>


    <?php endif; ?>

    <?php if ($myGroup): ?>

        <section class="section-grid">

            <!-- Invite -->
            <div class="content-box">

                <?php
                $memberCount  = count($groupMembers);
                $maxMembers   = (int)$myGroup['max_members'];

                $pendingCount = 0;
                foreach ($invitations as $inv) {
                    if ($inv['status'] === 'Pending') {
                        $pendingCount++;
                    }
                }

                $slotsLeft    = $maxMembers - $memberCount - $pendingCount;
                $isFull       = ($memberCount >= $maxMembers);
                $isRecruiting = ($myGroup['status'] === 'Recruiting');
                $canInvite    = ($isRecruiting && !$isFull && $slotsLeft > 0);
                $pct          = $maxMembers > 0 ? round($memberCount / $maxMembers * 100) : 0;
                ?>

                <h2>Invite Classmate</h2>

                <div class="invite-progress">
                    <div class="invite-progress-header">
                        <span>Members</span>
                        <strong><?php echo $memberCount; ?> / <?php echo $maxMembers; ?></strong>
                    </div>
                    <div class="invite-progress-bar">
                        <div class="invite-progress-fill <?php echo $isFull ? 'full' : ''; ?>"
                             style="width: <?php echo $pct; ?>%;"></div>
                    </div>
                    <?php if ($isRecruiting): ?>
                        <p class="invite-progress-note">
                            <?php if ($slotsLeft > 0): ?>
                                <?php echo $slotsLeft; ?> slot<?php echo $slotsLeft > 1 ? 's' : ''; ?> left
                            <?php else: ?>
                                All slots reserved
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>

                <?php if (!$canInvite): ?>
                    <div class="invite-locked-note">
                        <?php if ($isFull): ?>
                            <strong>🔒 Group is full.</strong>
                            You cannot invite more members
                            (<?php echo $memberCount; ?> / <?php echo $maxMembers; ?>).
                        <?php elseif ($slotsLeft <= 0): ?>
                            <strong>🔒 All slots reserved.</strong>
                            You have pending invitations for all remaining slots.
                        <?php else: ?>
                            <strong>🔒 Group is locked.</strong>
                            Invitations are no longer allowed.
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form action="invite_process.php" method="post"
                      class="invite-form <?php echo $canInvite ? '' : 'disabled'; ?>">

                    <input type="hidden" name="groupID" value="<?php echo (int)$myGroup['group_id']; ?>">

                    <div class="invite-form-row two-cols">

                        <div class="form-group">
                            <label for="inviteStudentNo">Student ID</label>
                            <input type="text" id="inviteStudentNo" name="inviteStudentNo"
                                   placeholder="<?php echo $canInvite ? 'e.g. S15942736' : 'Locked'; ?>"
                                   autocomplete="off"
                                    <?php echo $canInvite ? 'required' : 'disabled'; ?>>
                        </div>

                        <div class="form-group">
                            <label for="inviteStudentName">Student Name</label>
                            <input type="text" id="inviteStudentName" name="inviteStudentName"
                                   placeholder=""
                                   class="readonly-input"
                                   readonly
                                   disabled>
                        </div>

                    </div>

                    <button type="submit" class="invite-btn-main"
                            <?php echo $canInvite ? '' : 'disabled'; ?>>
                        <?php echo $canInvite ? 'Invite to Group' : 'Invitation Locked'; ?>
                    </button>

                </form>

                <p class="invite-history-title">Invitation History</p>

                <div class="invite-history">

                    <?php if (count($invitations) === 0): ?>
                        <p class="muted">No invitations yet.</p>
                    <?php endif; ?>

                    <?php foreach ($invitations as $inv): ?>
                        <div class="invite-item">
                            <div class="invite-avatar">
                                <?php echo htmlspecialchars(initials($inv['username'])); ?>
                            </div>

                            <div class="invite-info">
                                <h3><?php echo htmlspecialchars($inv['username']); ?></h3>
                                <p>Student ID: <?php echo htmlspecialchars($inv['student_number']); ?></p>
                            </div>

                            <span class="invite-status <?php echo statusClass($inv['status']); ?>">
                                <?php echo htmlspecialchars($inv['status']); ?>
                            </span>

                            <?php if ($inv['status'] === 'Pending'): ?>
                                <form action="cancel_invite_process.php" method="post" style="margin:0;">
                                    <input type="hidden" name="inviteID" value="<?php echo (int)$inv['id']; ?>">
                                    <button type="submit" class="cancel-invite-btn">Cancel</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                </div>

            </div>

            <!-- Current Group -->
            <div class="content-box">

                <h2>Current Group</h2>

                <div class="group-info">
                    <strong>Group Name:</strong>
                    <?php echo htmlspecialchars($myGroup['group_name']); ?><br>

                    <strong>Course:</strong>
                    <?php
                    echo htmlspecialchars(
                            !empty($myGroup['course_code'])
                                    ? $myGroup['course_code'] . ' - ' . $myGroup['course_name']
                                    : '-'
                    );
                    ?><br>

                    <strong>Project:</strong>
                    <?php echo htmlspecialchars($myGroup['project_name']); ?><br>

                    <strong>Supervisor:</strong>
                    <?php echo htmlspecialchars($myGroup['supervisor_name'] ? $myGroup['supervisor_name'] : '-'); ?><br>

                    <strong>Maximum Members:</strong>
                    <?php echo (int)$myGroup['max_members']; ?><br>

                    <strong>Members:</strong>
                    <?php echo count($groupMembers); ?> / <?php echo (int)$myGroup['max_members']; ?><br>

                    <strong>Status:</strong>
                    <span class="status-badge"><?php echo htmlspecialchars($myGroup['status']); ?></span>
                </div>

                <?php foreach ($groupMembers as $m): ?>
                    <?php
                    $isThisCreator = ((int)$m['student_id'] === (int)$myGroup['creator_id']);
                    $isThisLeader  = ((int)$m['student_id'] === (int)$myGroup['leader_id']);
                    $isMe          = ((int)$m['student_id'] === (int)$studentID);

                    $canLeave = (
                            $isMe
                            && !$isThisCreator
                            && in_array($myGroup['status'], array('Recruiting', 'Waiting_Send'), true)
                    );
                    ?>
                    <div class="member-item">
                        <div>
                            <h3><?php echo htmlspecialchars($m['username']); ?></h3>
                            <p>Student ID: <?php echo htmlspecialchars($m['student_number']); ?></p>
                        </div>

                        <div style="display:flex; align-items:center; gap:10px;">
                            <span class="member-status
                                <?php
                            if ($isThisCreator) {
                                echo 'status-creator';
                            } elseif ($isThisLeader) {
                                echo 'status-leader';
                            } else {
                                echo 'status-accepted-member';
                            }
                            ?>">
                                <?php
                                if ($isThisCreator) {
                                    echo 'Creator';
                                } elseif ($isThisLeader) {
                                    echo 'Leader';
                                } else {
                                    echo 'Member';
                                }
                                ?>
                            </span>

                            <?php if ($canLeave): ?>
                                <button
                                        type="button"
                                        class="leave-group-btn"
                                        onclick="confirmLeaveGroup(<?php echo (int)$myGroup['group_id']; ?>);"
                                >
                                    Leave
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php
                $isFullNow = (count($groupMembers) >= (int)$myGroup['max_members']);
                $isCreator = ((int)$myGroup['creator_id'] === (int)$studentID);
                ?>

                <?php if (!$isFullNow): ?>

                    <button type="button" class="primary-btn" disabled style="margin-top: 20px;">
                        Waiting for Members
                        (<?php echo count($groupMembers); ?> / <?php echo (int)$myGroup['max_members']; ?>)
                    </button>
                    <p class="muted" style="margin-top: 12px; font-size: 13px;">
                        The group will be locked automatically once it is full.
                    </p>

                <?php elseif ($myGroup['status'] === 'Waiting_Send' && $isCreator): ?>
                    <?php $requiresApproval = ($myGroup['post_deadline_action'] === 'Lock'); ?>
                    <?php if ($requiresApproval && $hasPendingApproval): ?>
                        <button type="button" class="primary-btn" disabled style="margin-top:20px;">
                            Approval Request Submitted
                        </button>
                        <p class="muted" style="margin-top:12px;font-size:13px;">
                            Waiting for teacher approval. Voting remains locked.
                        </p>
                    <?php else: ?>
                        <button type="button" class="primary-btn" disabled style="margin-top:20px;">
                            🔒 Team Full — Ready to Submit
                        </button>
                        <form action="send_to_supervisor_process.php" method="post" style="margin-top:12px;"
                              onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Sending...';">
                            <input type="hidden" name="groupID" value="<?php echo (int)$myGroup['group_id']; ?>">
                            <button type="submit" class="primary-btn">
                                <?php echo $requiresApproval ? 'Submit for Teacher Approval' : 'Notify Teacher & Start Voting'; ?>
                                <?php if (!empty($myGroup['supervisor_name'])): ?>
                                    (<?php echo htmlspecialchars($myGroup['supervisor_name']); ?>)
                                <?php endif; ?>
                            </button>
                        </form>
                        <p class="muted" style="margin-top:10px;font-size:13px;">
                            <?php echo $requiresApproval
                                    ? 'Voting remains locked until the teacher approves this team.'
                                    : 'The teacher is notified and voting starts immediately.'; ?>
                        </p>
                    <?php endif; ?>

                <?php elseif ($myGroup['status'] === 'Waiting_Send' && !$isCreator): ?>

                    <button type="button" class="primary-btn" disabled style="margin-top: 20px;">
                        🔒 Team Full — Waiting for Creator
                    </button>
                    <p class="muted" style="margin-top: 12px; font-size: 13px;">
                        Only the group creator can send the group to the supervisor.
                        Voting follows the project approval rule shown to the creator.
                    </p>

                <?php endif; ?>

            </div>

        </section>

        <!-- =========================================================
             Vote Group Leader + Vote Result（並排）
        ========================================================= -->
        <?php
        $hasVoteForm   = ($myGroup['status'] === 'Voting');
        $hasVoteResult = ($hasVoted && $totalVotes > 0);
        $boxCount      = ($hasVoteForm ? 1 : 0) + ($hasVoteResult ? 1 : 0);

        $gridCols = '1fr';
        if ($boxCount === 2) {
            $gridCols = '1fr 1fr';
        }
        ?>

        <?php if ($boxCount > 0): ?>

            <section class="section-grid" style="grid-template-columns: <?php echo $gridCols; ?>;">

                <?php if ($hasVoteForm): ?>

                    <!-- =========================================================
                         Vote Group Leader
                    ========================================================= -->
                    <div class="content-box">

                        <h2>Vote Group Leader</h2>

                        <?php if ($votingDeadline): ?>
                            <div class="voting-countdown">
                                <strong>Voting closes at:</strong> <?php echo htmlspecialchars($votingDeadline); ?>
                                <br>
                                <span style="font-size: 13px;">
                                    If not all members vote within 48 hours:
                                    <br>
                                    · If no one has voted → the group creator becomes leader.
                                    <br>
                                    · If some voted → the member with the most votes becomes leader.
                                    <br>
                                    · Ties are broken randomly.
                                </span>
                            </div>
                        <?php endif; ?>

                        <p style="margin-bottom: 18px; color: #666; font-size: 14px;">
                            Each member casts <strong>one anonymous vote</strong>. The member
                            with the most votes becomes the group leader.
                        </p>

                        <form action="vote_leader_process.php" method="post">

                            <input type="hidden" name="groupID" value="<?php echo (int)$myGroup['group_id']; ?>">

                            <?php foreach ($groupMembers as $m): ?>
                                <?php $isMyVote = ((int)$m['student_id'] === $myVoteCandidateID); ?>
                                <label class="vote-option <?php echo $hasVoted ? 'disabled' : ''; ?> <?php echo $isMyVote ? 'my-vote' : ''; ?>">
                                    <input type="radio" name="candidateID"
                                           value="<?php echo (int)$m['student_id']; ?>"
                                            <?php echo $isMyVote ? 'checked' : ''; ?>
                                            <?php echo $hasVoted ? 'disabled' : 'required'; ?>>

                                    <div class="vote-option-info">
                                        <h3><?php echo htmlspecialchars($m['username']); ?></h3>
                                        <p>Student ID: <?php echo htmlspecialchars($m['student_number']); ?></p>
                                    </div>
                                </label>
                            <?php endforeach; ?>

                            <?php if (!$hasVoted): ?>
                                <button type="submit" class="primary-btn" style="margin-top: 10px;">
                                    Submit My Vote
                                </button>
                            <?php endif; ?>

                        </form>

                    </div>

                <?php endif; ?>

                <?php if ($hasVoteResult): ?>

                    <!-- =========================================================
                         Vote Result
                    ========================================================= -->
                    <div class="content-box">

                        <h2>Vote Result</h2>

                        <?php foreach ($voteResults as $vr): ?>
                            <?php
                            $pct = $totalVotes > 0 ? round($vr['vote_count'] / $totalVotes * 100) : 0;
                            ?>
                            <div class="result-item">
                                <div class="result-header">
                                    <strong><?php echo htmlspecialchars($vr['username']); ?></strong>
                                    <span><?php echo (int)$vr['vote_count']; ?> votes</span>
                                </div>
                                <div class="result-bar">
                                    <div class="result-value" style="width: <?php echo $pct; ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

        <?php endif; ?>

    <?php endif; ?>

</main>

<!-- Hidden form for leaving group -->
<form id="leaveGroupForm" action="leave_group_process.php" method="post" style="display:none;">
    <input type="hidden" name="groupID" id="leaveGroupID" value="">
</form>




        <script src="assets/js/student_create_group.js?v=<?= filemtime('assets/js/student_create_group.js') ?>"></script>

    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>
