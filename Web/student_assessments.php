<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/assessment_helpers.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int)$_SESSION['userID'];
$studentID = 0;
$studentName = '';

$stmt = mysqli_prepare($conn, "
    SELECT s.id, u.username
    FROM `students` s
    JOIN `users` u ON u.id = s.user_id
    WHERE s.user_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$student = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$student) {
    header('Location: logout.php');
    exit;
}

$studentID = (int)$student['id'];
$studentName = $student['username'];

$unreadNotifications = 0;
$unreadList = array();

$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c
    FROM `notifications`
    WHERE user_id = ? AND is_read = 0
");
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$unreadNotifications = (int)$row['c'];
mysqli_stmt_close($stmt);

$stmt = mysqli_prepare($conn, "
    SELECT id, title, message, created_at
    FROM `notifications`
    WHERE user_id = ? AND is_read = 0
    ORDER BY created_at DESC
    LIMIT 8
");
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $unreadList[] = $row;
}
mysqli_stmt_close($stmt);

$myGroups = array();
$stmt = mysqli_prepare($conn, "
    SELECT
        g.id AS group_id,
        g.name AS group_name,
        g.status AS group_status,
        g.project_id,
        p.name AS project_name,
        p.status AS project_status,
        p.period_end,
        p.completed_at,
        p.progress,
        c.code AS course_code
    FROM `group_members` gm
    JOIN `groups` g ON g.id = gm.group_id
    JOIN `projects` p ON p.id = g.project_id
    LEFT JOIN `courses` c ON c.id = g.course_id
    WHERE gm.student_id = ?
    ORDER BY p.period_end DESC, g.created_at DESC
");
mysqli_stmt_bind_param($stmt, 'i', $studentID);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $myGroups[] = $row;
}
mysqli_stmt_close($stmt);

$activeGroupID = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$myGroup = null;
foreach ($myGroups as $group) {
    if ((int)$group['group_id'] === $activeGroupID) {
        $myGroup = $group;
        break;
    }
}
if (!$myGroup && count($myGroups) > 0) {
    $myGroup = $myGroups[0];
    $activeGroupID = (int)$myGroup['group_id'];
}

$flashMsg = '';
$flashType = '';
$members = array();
$existingReviews = array();
$isProjectCompleted = false;
$isWindowOpen = false;
$isLocked = false;
$windowEnd = null;
$allSubmitted = false;

if ($myGroup) {
    $projectID = (int)$myGroup['project_id'];
    $completionState = teamboxAssessmentCompletionState(
            $conn,
            $projectID,
            $myGroup['project_status'],
            $myGroup['progress']
    );
    $isProjectCompleted = $completionState['is_project_completed'];
    $assessmentWindow = teamboxAssessmentWindow($isProjectCompleted, $myGroup['completed_at']);
    $windowEnd = $assessmentWindow['ends_at'];
    $isWindowOpen = $assessmentWindow['is_open'];

    $stmt = mysqli_prepare($conn, "
        SELECT s.id AS student_id, s.student_number, u.username, gm.role
        FROM `group_members` gm
        JOIN `students` s ON s.id = gm.student_id
        JOIN `users` u ON u.id = s.user_id
        WHERE gm.group_id = ? AND gm.student_id <> ?
        ORDER BY (gm.role = 'leader') DESC, u.username
    ");
    mysqli_stmt_bind_param($stmt, 'ii', $activeGroupID, $studentID);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $members[(int)$row['student_id']] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "
        SELECT reviewee_student_id, score, comment, is_submitted, submitted_at
        FROM `peer_assessment_scores`
        WHERE project_id = ? AND group_id = ? AND reviewer_student_id = ?
    ");
    mysqli_stmt_bind_param($stmt, 'iii', $projectID, $activeGroupID, $studentID);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $existingReviews[(int)$row['reviewee_student_id']] = $row;
    }
    mysqli_stmt_close($stmt);

    $allSubmitted = count($members) > 0;
    foreach ($members as $memberID => $member) {
        if (empty($existingReviews[$memberID]['is_submitted'])) {
            $allSubmitted = false;
            break;
        }
    }
    $isLocked = $allSubmitted || !$isProjectCompleted || !$isWindowOpen;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $myGroup) {
    $projectID = (int)$myGroup['project_id'];
    $action = isset($_POST['assessmentAction']) ? $_POST['assessmentAction'] : 'save';
    $submitNow = $action === 'submit';

    if (!$isProjectCompleted) {
        $flashMsg = 'Peer assessment opens only after the project is Completed at 100% and every milestone is Completed.';
        $flashType = 'error';
    } elseif (!$isWindowOpen) {
        $flashMsg = 'The seven-day submission window after project completion has ended.';
        $flashType = 'error';
    } elseif ($allSubmitted) {
        $flashMsg = 'This peer assessment is locked.';
        $flashType = 'error';
    } else {
        $scores = isset($_POST['score']) && is_array($_POST['score']) ? $_POST['score'] : array();
        $comments = isset($_POST['comment']) && is_array($_POST['comment']) ? $_POST['comment'] : array();
        $valid = true;

        foreach ($members as $memberID => $member) {
            $score = isset($scores[$memberID]) ? (int)$scores[$memberID] : 0;
            if ($score < 1 || $score > 10) {
                $valid = false;
                break;
            }
        }

        if (!$valid) {
            $flashMsg = 'Give every groupmate a score from 1 to 10.';
            $flashType = 'error';
        } else {
            mysqli_begin_transaction($conn);
            $saved = true;

            foreach ($members as $memberID => $member) {
                $score = (int)$scores[$memberID];
                $comment = trim(isset($comments[$memberID]) ? $comments[$memberID] : '');
                if (strlen($comment) > 2000) {
                    $comment = substr($comment, 0, 2000);
                }
                $submittedValue = $submitNow ? 1 : 0;

                $stmt = mysqli_prepare($conn, "
                    INSERT INTO `peer_assessment_scores`
                        (project_id, group_id, reviewer_student_id, reviewee_student_id,
                         score, comment, is_submitted, submitted_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, IF(? = 1, NOW(), NULL))
                    ON DUPLICATE KEY UPDATE
                        score = VALUES(score),
                        comment = VALUES(comment),
                        is_submitted = VALUES(is_submitted),
                        submitted_at = IF(VALUES(is_submitted) = 1, NOW(), submitted_at)
                ");
                mysqli_stmt_bind_param(
                        $stmt,
                        'iiiiisii',
                        $projectID,
                        $activeGroupID,
                        $studentID,
                        $memberID,
                        $score,
                        $comment,
                        $submittedValue,
                        $submittedValue
                );
                if (!mysqli_stmt_execute($stmt)) {
                    $saved = false;
                }
                mysqli_stmt_close($stmt);
            }

            if ($saved) {
                mysqli_commit($conn);
                header(
                        'Location: student_assessments.php?group_id=' . $activeGroupID
                        . '&msg=' . ($submitNow ? 'submitted' : 'saved')
                );
                exit;
            }

            mysqli_rollback($conn);
            $flashMsg = 'Unable to save the peer assessment.';
            $flashType = 'error';
        }
    }
}

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'saved') {
        $flashMsg = 'Draft saved. You can continue editing during the project.';
        $flashType = 'success';
    } elseif ($_GET['msg'] === 'submitted') {
        $flashMsg = 'Peer assessment submitted. It is now locked.';
        $flashType = 'success';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assessments | TeamBox</title>
    <link rel="stylesheet" href="assets/css/student_assessments.css?v=<?= filemtime('assets/css/student_assessments.css') ?>">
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
        <a href="student_contribution.php">Contribution</a>
        <a class="active" href="student_assessments.php">Assessments</a>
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
        <h1>Peer Assessments</h1>
        <p>Score only your groupmates from 1 to 10 and add an optional comment.</p>
    </section>

    <?php if (count($myGroups) === 0): ?>
        <div class="empty-state">
            <h2>No project group available</h2>
            <p>Peer assessment becomes available after you join a project group.</p>
        </div>
    <?php else: ?>
        <section class="group-switcher">
            <label for="groupSwitcher">My Team &amp; Project:</label>
            <select id="groupSwitcher" onchange="switchAssessmentGroup(this.value)">
                <?php foreach ($myGroups as $group): ?>
                    <option
                            value="<?php echo (int)$group['group_id']; ?>"
                            <?php echo (int)$group['group_id'] === $activeGroupID ? 'selected' : ''; ?>
                    >
                        <?php
                        echo htmlspecialchars(
                                ($group['course_code'] ? $group['course_code'] . ' - ' : '')
                                . $group['project_name'] . ' / ' . $group['group_name']
                        );
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </section>

        <?php if ($flashMsg !== ''): ?>
            <div class="alert <?php echo $flashType === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <?php echo htmlspecialchars($flashMsg); ?>
            </div>
        <?php endif; ?>

        <div class="status-note">
            <?php if ($allSubmitted): ?>
                <strong>Submitted and locked.</strong> You have completed this peer assessment.
            <?php elseif (!$isProjectCompleted): ?>
                <strong>Not open yet:</strong> Peer assessment opens after the project is Completed at 100% and every milestone is Completed.
            <?php elseif ($windowEnd === null): ?>
                <strong>Not open yet:</strong> The project completion time has not been recorded.
            <?php elseif (!$isWindowOpen): ?>
                <strong>Closed:</strong> The seven-day assessment period after project completion has ended on <?php echo date('d M Y H:i', $windowEnd); ?>.
            <?php elseif ($isWindowOpen): ?>
                <strong>Submission period:</strong> The project was completed on
                <?php echo date('d M Y H:i', strtotime($myGroup['completed_at'])); ?>.
                You can save drafts and submit until <?php echo date('d M Y H:i', $windowEnd); ?>.
            <?php else: ?>
                <strong>Closed:</strong> The seven-day assessment period has ended.
            <?php endif; ?>
            <span class="privacy-note">Your scores and comments are visible only to your teacher. Classmates cannot see who submitted each review.</span>
        </div>

        <section class="assessment-panel">
            <?php if (count($members) === 0): ?>
                <div class="empty-state">
                    <h2>No groupmates to assess</h2>
                    <p>Your own account is not included in the assessment list.</p>
                </div>
            <?php else: ?>
                <form method="post" id="assessmentForm">
                    <?php foreach ($members as $memberID => $member): ?>
                        <?php
                        $review = isset($existingReviews[$memberID]) ? $existingReviews[$memberID] : array();
                        $savedScore = isset($review['score']) ? (int)$review['score'] : 0;
                        $savedComment = isset($review['comment']) ? $review['comment'] : '';
                        ?>
                        <article class="member-card">
                            <div class="member-head">
                                <div>
                                    <h2>
                                        <?php echo htmlspecialchars($member['username']); ?>
                                        <?php if ($member['role'] === 'leader'): ?>
                                            <small>(Leader)</small>
                                        <?php endif; ?>
                                    </h2>
                                    <p><?php echo htmlspecialchars($member['student_number']); ?></p>
                                </div>
                            </div>
                            <div class="score-row">
                                <div class="score-field">
                                    <label for="score_<?php echo $memberID; ?>">Score (1-10)</label>
                                    <select
                                            id="score_<?php echo $memberID; ?>"
                                            name="score[<?php echo $memberID; ?>]"
                                            required
                                            <?php echo $isLocked ? 'disabled' : ''; ?>
                                    >
                                        <option value="">Select</option>
                                        <?php for ($score = 1; $score <= 10; $score++): ?>
                                            <option value="<?php echo $score; ?>" <?php echo $savedScore === $score ? 'selected' : ''; ?>>
                                                <?php echo $score; ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="comment-field">
                                    <label for="comment_<?php echo $memberID; ?>">Comment (optional)</label>
                                    <textarea
                                            id="comment_<?php echo $memberID; ?>"
                                            name="comment[<?php echo $memberID; ?>]"
                                            maxlength="2000"
                                            placeholder="Write constructive feedback"
                                        <?php echo $isLocked ? 'disabled' : ''; ?>
                                    ><?php echo htmlspecialchars($savedComment); ?></textarea>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>

                    <div class="assessment-actions">
                        <button
                                type="submit"
                                name="assessmentAction"
                                value="save"
                                class="save-btn"
                                <?php echo $isLocked ? 'disabled' : ''; ?>
                        >Save Draft</button>
                        <button
                                type="submit"
                                name="assessmentAction"
                                value="submit"
                                class="submit-btn"
                                <?php echo $isLocked ? 'disabled' : ''; ?>
                                onclick="return confirm('Submit all peer assessments? You cannot edit them afterward.');"
                        >Submit Final Assessment</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<script>
    function switchAssessmentGroup(groupID) {
        window.location.href = window.location.pathname + '?group_id=' + encodeURIComponent(groupID);
    }
</script>

    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>

