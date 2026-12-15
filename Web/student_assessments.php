<?php
session_start();
require_once __DIR__ . '/db.php';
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
    $projectEnd = !empty($myGroup['period_end']) ? strtotime($myGroup['period_end'] . ' 23:59:59') : false;
    $isProjectCompleted = $myGroup['project_status'] === 'Completed'
            || (int)$myGroup['progress'] >= 100
            || ($projectEnd !== false && time() > $projectEnd);

    if ($projectEnd !== false) {
        $windowEnd = strtotime('+7 days', $projectEnd);
    }

    // During the project students can save and edit. After completion, they have seven days to submit.
    $isWindowOpen = !$isProjectCompleted || $windowEnd === null || time() <= $windowEnd;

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

    $projectID = (int)$myGroup['project_id'];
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
    $isLocked = $allSubmitted || ($isProjectCompleted && !$isWindowOpen);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $myGroup) {
    $projectID = (int)$myGroup['project_id'];
    $action = isset($_POST['assessmentAction']) ? $_POST['assessmentAction'] : 'save';
    $submitNow = $action === 'submit';

    if ($isLocked) {
        $flashMsg = 'This peer assessment is locked.';
        $flashType = 'error';
    } elseif ($submitNow && !$isProjectCompleted) {
        $flashMsg = 'You can submit only after the project is completed. Your draft can still be edited.';
        $flashType = 'error';
    } elseif (!$isWindowOpen) {
        $flashMsg = 'The submission window closed seven days after the project end date.';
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
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: Arial, sans-serif; }
        body { min-height: 100vh; color: #222; background: #f5f5f5; }
        .navbar { width: 100%; padding: 15px 30px; background: #000; box-shadow: 0 3px 12px rgba(0,0,0,.2); }
        .navbar-top { position: relative; min-height: 65px; display: flex; align-items: center; justify-content: center; }
        .logo-area { display: flex; align-items: center; gap: 12px; }
        .logo-area img { width: 65px; height: 65px; object-fit: contain; }
        .logo-area span { color: #fff; font-size: 30px; font-weight: bold; }
        .calendar-link { position: absolute; right: 52px; top: 50%; width: 44px; height: 44px; padding: 7px; display: flex; align-items: center; justify-content: center; transform: translateY(-50%); border-radius: 50%; }
        .calendar-link:hover, .bell-link:hover { background: rgba(255,255,255,.15); }
        .calendar-link img, .bell-link img { width: 28px; height: 28px; object-fit: contain; }
        .bell-wrap { position: absolute; right: 0; top: 50%; z-index: 100; transform: translateY(-50%); }
        .bell-link { position: relative; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; border-radius: 50%; }
        .bell-badge { position: absolute; top: 2px; right: 2px; min-width: 18px; height: 18px; padding: 0 5px; display: flex; align-items: center; justify-content: center; color: #fff; background: #d93025; border: 2px solid #000; border-radius: 9px; font-size: 11px; font-weight: bold; }
        .bell-preview { position: absolute; top: calc(100% + 8px); right: 0; width: 340px; max-height: 420px; overflow: hidden; visibility: hidden; opacity: 0; color: #222; background: #fff; border: 1px solid #ddd; border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,.18); transform: translateY(-6px); transition: .18s; }
        .bell-wrap:hover .bell-preview { visibility: visible; opacity: 1; transform: translateY(0); }
        .bell-preview-header { padding: 12px 14px; background: #fafbfc; border-bottom: 1px solid #eee; font-size: 12px; font-weight: bold; }
        .bell-preview-list { max-height: 320px; overflow-y: auto; }
        .bell-preview-item { display: block; padding: 10px 14px; color: inherit; border-bottom: 1px solid #f1f1f1; text-decoration: none; }
        .bell-preview-title { display: block; font-size: 13px; font-weight: bold; }
        .bell-preview-msg { display: block; margin-top: 3px; color: #777; font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .bell-preview-footer { display: block; padding: 10px; color: #175196; background: #fafbfc; text-align: center; text-decoration: none; font-size: 12px; font-weight: bold; }
        .function-menu { margin-top: 15px; display: flex; justify-content: center; align-items: center; gap: 22px; flex-wrap: wrap; }
        .nav-link { padding: 6px 2px; color: #fff; text-decoration: none; font-size: 15px; }
        .nav-link.active { font-weight: bold; border-bottom: 2px solid #fff; }
        .logout-link { color: #f88; }
        .main-content { width: 90%; max-width: 1150px; margin: 40px auto; }
        .page-heading, .group-switcher, .assessment-panel { padding: 28px; margin-bottom: 24px; background: #fff; border-radius: 15px; box-shadow: 0 3px 12px rgba(0,0,0,.1); }
        .page-heading h1 { margin-bottom: 10px; font-size: 35px; }
        .page-heading p { color: #666; line-height: 1.6; }
        .group-switcher { display: flex; align-items: center; gap: 15px; border-left: 6px solid #245889; }
        .group-switcher label { font-weight: bold; }
        .group-switcher select { flex: 1; min-width: 260px; height: 45px; padding: 0 13px; border: 2px solid #ccc; border-radius: 8px; }
        .status-note { padding: 16px 18px; margin-bottom: 22px; border-left: 5px solid #245889; background: #eef5fc; border-radius: 8px; line-height: 1.6; }
        .alert { padding: 14px 18px; margin-bottom: 20px; border-left: 4px solid; border-radius: 8px; }
        .alert-success { color: #176b2c; background: #eaf7ee; border-color: #2e9d4d; }
        .alert-error { color: #a21b1b; background: #fdeeee; border-color: #d32f2f; }
        .member-card { padding: 20px; margin-bottom: 16px; background: #fafafa; border: 1px solid #ddd; border-left: 5px solid #245889; border-radius: 11px; }
        .member-head { margin-bottom: 16px; display: flex; align-items: flex-start; justify-content: space-between; gap: 15px; }
        .member-head h2 { margin-bottom: 5px; font-size: 19px; }
        .member-head p { color: #777; font-size: 13px; }
        .score-row { display: grid; grid-template-columns: 180px minmax(0,1fr); gap: 16px; align-items: start; }
        .score-field label, .comment-field label { display: block; margin-bottom: 7px; font-size: 13px; font-weight: bold; }
        .score-field select, .comment-field textarea { width: 100%; border: 2px solid #ccc; border-radius: 8px; font-size: 14px; }
        .score-field select { height: 45px; padding: 0 12px; }
        .comment-field textarea { min-height: 90px; padding: 11px 12px; resize: vertical; }
        .assessment-actions { display: flex; justify-content: flex-end; gap: 12px; flex-wrap: wrap; }
        .save-btn, .submit-btn { min-width: 150px; height: 46px; padding: 0 16px; border: 2px solid #000; border-radius: 8px; font-weight: bold; cursor: pointer; }
        .save-btn { color: #000; background: #fff; }
        .submit-btn { color: #fff; background: #000; }
        .save-btn:disabled, .submit-btn:disabled { color: #777; background: #ddd; border-color: #ccc; cursor: not-allowed; }
        .empty-state { padding: 55px 30px; background: #fff; border-radius: 15px; text-align: center; box-shadow: 0 3px 12px rgba(0,0,0,.1); }
        .empty-state h2 { margin-bottom: 10px; }
        .empty-state p { color: #777; }
        @media (max-width: 700px) {
            .navbar { padding: 15px; }
            .function-menu { flex-direction: column; gap: 12px; }
            .main-content { width: 94%; margin: 25px auto; }
            .group-switcher { align-items: stretch; flex-direction: column; }
            .group-switcher select { min-width: 100%; }
            .score-row { grid-template-columns: 1fr; }
            .assessment-actions { flex-direction: column; }
            .save-btn, .submit-btn { width: 100%; }
        }

        .calendar-link { right:104px; }
        .bell-wrap { right:52px; }
        .logout-icon-link { position:absolute; right:0; top:50%; transform:translateY(-50%); width:48px; height:48px; padding:4px; display:flex; align-items:center; justify-content:center; border-radius:50%; text-decoration:none; }
        .logout-icon-link img { width:40px; height:40px; max-width:none; object-fit:contain; display:block; }
        .logout-icon-link:hover { background:rgba(255,255,255,.15); }
        @media(max-width:700px) {
            .calendar-link { right:88px; }
            .bell-wrap { right:44px; }
            .logout-icon-link { width:40px; height:40px; }
            .logout-icon-link img { width:34px; height:34px; }
        }
    </style>
</head>
<body>
<nav class="navbar">
    <div class="navbar-top">
        <div class="logo-area">
            <img src="TeamBox_logo_black.png" alt="TeamBox Logo">
            <span>TeamBox</span>
        </div>
        <a href="student_calendar.php" class="calendar-link" title="Calendar">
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
                    <div class="bell-preview-header">Unread Notifications</div>
                    <div class="bell-preview-list">
                        <?php foreach ($unreadList as $notification): ?>
                            <a href="student_notifications.php" class="bell-preview-item">
                                <span class="bell-preview-title"><?php echo htmlspecialchars($notification['title']); ?></span>
                                <span class="bell-preview-msg"><?php echo htmlspecialchars($notification['message']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <a href="student_notifications.php" class="bell-preview-footer">View all notifications</a>
                </div>
            <?php endif; ?>
        </div>
        <a href="logout.php" class="logout-icon-link" title="Log Out" aria-label="Log Out">
            <img src="logout.png" alt="Log Out">
        </a>
    </div>
    <div class="function-menu">
        <a href="student_index.php" class="nav-link">Dashboard</a>
        <a href="student_courses.php" class="nav-link">Courses</a>
        <a href="student_create_group.php" class="nav-link">Create Group</a>
        <a href="my_team.php" class="nav-link">My Team</a>
        <a href="student_task.php" class="nav-link">Tasks</a>
        <a href="student_files.php" class="nav-link">Files</a>
        <a href="student_tools.php" class="nav-link">Tools</a>
        <a href="student_wiki.php" class="nav-link">Notes</a>
        <a href="student_chat.php" class="nav-link">Group Chat</a>
        <a href="student_contribution.php" class="nav-link">Contribution</a>
        <a href="student_assessments.php" class="nav-link active">Assessments</a>
        <a href="student_profile.php" class="nav-link">Profile</a>

    </div>
</nav>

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
                <strong>Draft period:</strong> You can save and change scores throughout the project. Final submission opens when the project is completed.
            <?php elseif ($isWindowOpen): ?>
                <strong>Submission period:</strong> The project is completed. You can edit and submit until
                <?php echo $windowEnd ? date('d M Y H:i', $windowEnd) : 'the submission deadline'; ?>.
            <?php else: ?>
                <strong>Closed:</strong> The seven-day assessment period has ended.
            <?php endif; ?>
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
                                <?php echo (!$isProjectCompleted || !$isWindowOpen || $isLocked) ? 'disabled' : ''; ?>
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
</body>
</html>

