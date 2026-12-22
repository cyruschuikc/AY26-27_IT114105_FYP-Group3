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
        .privacy-note { display: block; margin-top: 8px; color: #4d627a; font-size: 13px; }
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
        /* Teacher-style student dashboard shell */
        body { background: #f0f1f3; color: #2c2f36; }
        .teacher-style-sidebar {
            position: fixed; top: 0; left: 0; bottom: 0; width: 220px;
            background: #16181d; color: white; z-index: 90;
            display: flex; flex-direction: column; overflow-y: auto; padding: 20px 0;
        }
        .teacher-style-sidebar .sidebar-user {
            display: flex; align-items: center; gap: 12px; padding: 10px 12px;
            margin: 0 10px 18px; border-radius: 9px;
        }
        .teacher-style-sidebar .sidebar-avatar {
            display: flex; align-items: center; justify-content: center;
            flex: 0 0 44px; height: 44px; border-radius: 50%;
            background: #dce5f2; color: #243449; font-weight: bold;
        }
        .teacher-style-sidebar .sidebar-user-info { min-width: 0; }
        .teacher-style-sidebar .sidebar-user-info strong { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 14px; }
        .teacher-style-sidebar .sidebar-user-info span { display: block; color: #8b8f98; font-size: 12px; margin-top: 4px; }
        .teacher-style-sidebar .sidebar-menu {
            display: flex; flex-direction: column; border-top: 1px solid #23272f; padding-top: 10px;
        }
        .teacher-style-sidebar .sidebar-menu a {
            display: block; margin: 2px 10px; padding: 12px 16px; border-radius: 8px;
            color: #aeb4bf; font-size: 14px; text-decoration: none;
        }
        .teacher-style-sidebar .sidebar-menu a:hover { background: #1f232b; color: white; }
        .teacher-style-sidebar .sidebar-menu a.active { background: #2a2f3a; color: white; font-weight: bold; }
        .teacher-style-sidebar .sidebar-footer { margin-top: auto; padding: 16px 24px; border-top: 1px solid #23272f; }
        .teacher-style-sidebar .sidebar-footer a { color: #e4a1a1; text-decoration: none; font-size: 14px; }
        .student-teacher-topbar {
            position: relative; margin-left: 220px; height: 78px; padding: 0 35px;
            display: flex; align-items: center; justify-content: center;
            background: white; border-bottom: 1px solid #e5e7eb;
        }
        .topbar-brand { display: flex; align-items: center; gap: 9px; font-size: 22px; }
        .topbar-brand img { width: 46px; height: 46px; object-fit: contain; background: #111; border-radius: 8px; }
        .topbar-actions { position: absolute; right: 28px; top: 50%; transform: translateY(-50%); display: flex; align-items: center; gap: 10px; }
        .topbar-actions .calendar-page-link, .topbar-actions .bell-wrap, .topbar-actions .logout-icon-link {
            position: relative; top: auto; right: auto; transform: none; flex-shrink: 0;
        }
        .topbar-actions .calendar-page-link:hover { transform: none; background: #eef0f3; }
        .topbar-actions .bell-link:hover, .topbar-actions .logout-icon-link:hover { background: #eef0f3; }
        .topbar-actions .bell-preview { right: 0; z-index: 200; }
        .topbar-actions .logout-icon-link img { width: 34px; height: 34px; }
        .sidebar-toggle { position: absolute; left: 24px; border: 1px solid #dce1e7; border-radius: 8px; background: white; padding: 8px 12px; cursor: pointer; font-size: 19px; }
        .sidebar-backdrop { display: none; }
        .main-content { margin: 36px auto 40px 220px; padding: 0 38px; width: calc(100% - 220px); max-width: none; }
        .main-content > * { max-width: 1250px; margin-left: auto; margin-right: auto; }
        .welcome-section, .dashboard-card, .content-box, .announcement-section { border: 1px solid #e6e8eb; box-shadow: none; }
        @media (max-width: 900px) {
            .teacher-style-sidebar { transform: translateX(-100%); transition: transform .2s; }
            body.sidebar-open .teacher-style-sidebar { transform: translateX(0); }
            .student-teacher-topbar { margin-left: 0; }
            .main-content { width: 100%; margin-left: 0; padding: 0 24px; }
            body.sidebar-open .sidebar-backdrop { display: block; position: fixed; inset: 0; background: #0007; z-index: 80; }
        }
        @media (min-width: 901px) {
            body.sidebar-collapsed .teacher-style-sidebar { transform: translateX(-100%); }
            body.sidebar-collapsed .student-teacher-topbar { margin-left: 0; }
            body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; }
        }
        @media (max-width: 600px) {
            .topbar-brand { font-size: 17px; }
            .topbar-brand img { width: 32px; height: 32px; }
            .topbar-actions { right: 8px; gap: 2px; }
            .topbar-actions .calendar-page-link, .topbar-actions .bell-link, .topbar-actions .logout-icon-link { width: 32px; height: 34px; padding: 4px; }
            .topbar-actions .calendar-page-link img, .topbar-actions .bell-link img { width: 23px; height: 23px; }
            .topbar-actions .logout-icon-link img { width: 28px; height: 28px; }
            .sidebar-toggle { left: 8px; padding: 6px 9px; }
            .main-content { padding: 0 14px; }
        }

        /* Black navigation, white TeamBox wordmark, initials avatar and bottom logout */
        .teacher-style-sidebar { background: #000; }
        .student-teacher-topbar { background: #000; border-bottom: 1px solid #282828; }
        .topbar-brand strong { color: #fff; }
        .topbar-brand img { background: #000; }
        .teacher-style-sidebar .sidebar-user {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 14px 10px 22px;
            margin: 0 10px 12px;
            border-bottom: 1px solid #292929;
        }
        .teacher-style-sidebar .sidebar-avatar {
            width: 62px;
            height: 62px;
            flex: 0 0 62px;
            border-radius: 50%;
            background: #000;
            color: #fff;
            border: 2px solid #fff;
            font-size: 23px;
            font-weight: 700;
            letter-spacing: .4px;
        }
        .teacher-style-sidebar .sidebar-user-info strong { color: #fff; }
        .teacher-style-sidebar .sidebar-user-info span { color: #bfc4ce; }
        .teacher-style-sidebar .sidebar-footer { margin-top: auto; }
        .teacher-style-sidebar .sidebar-logout {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #fff;
            text-decoration: none;
            padding: 8px 0;
            font-weight: 600;
        }
        .teacher-style-sidebar .sidebar-logout img {
            width: 34px;
            height: 34px;
            object-fit: contain;
        }
        .teacher-style-sidebar .sidebar-logout:hover { color: #ffb2b2; }
        .student-teacher-topbar .sidebar-toggle {
            color: #fff;
            background: #161616;
            border-color: #4a4a4a;
        }
        .student-teacher-topbar .sidebar-toggle:hover { background: #292929; }
        .topbar-actions .calendar-page-link:hover,
        .topbar-actions .bell-link:hover { background: #252525; }
        @media(max-width:600px) {
            .teacher-style-sidebar .sidebar-avatar {
                width: 54px;
                height: 54px;
                flex-basis: 54px;
                font-size: 20px;
            }
        }

        /* Keep student identity and logout fixed while only menu links scroll. */
        .teacher-style-sidebar {
            display: flex;
            flex-direction: column;
            height: 100vh;
            height: 100dvh;
            overflow: hidden;
            padding: 0;
        }
        .teacher-style-sidebar .sidebar-user {
            flex: 0 0 auto;
            margin: 0;
            padding: 24px 12px 18px;
            background: #000;
            border-bottom: 1px solid #292929;
        }
        .teacher-style-sidebar .sidebar-menu {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            overflow-x: hidden;
            overscroll-behavior: contain;
            padding: 12px 0;
            scrollbar-width: thin;
            scrollbar-color: #555 #000;
        }
        .teacher-style-sidebar .sidebar-footer {
            flex: 0 0 auto;
            margin: 0;
            padding: 12px 24px;
            background: #000;
            border-top: 1px solid #292929;
        }
        .teacher-style-sidebar .sidebar-logout {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #fff;
        }
        .teacher-style-sidebar .sidebar-logout img {
            width: 40px;
            height: 40px;
            object-fit: contain;
        }
        /* Keep TeamBox wordmark in its original top-center position. */
        .student-teacher-topbar .topbar-brand {
            position: static;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Additional logout icon beside notification bell, rightmost in header. */
        .topbar-actions .topbar-logout {
            position: relative;
            top: auto;
            right: auto;
            transform: none;
            flex: 0 0 48px;
            width: 48px;
            height: 48px;
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }
        .topbar-actions .topbar-logout img {
            width: 40px;
            height: 40px;
            max-width: none;
            object-fit: contain;
        }
        .topbar-actions .topbar-logout:hover { background: #252525; }
        @media(max-width:600px) {
            .topbar-actions .topbar-logout { flex-basis: 34px; width: 34px; height: 34px; padding: 2px; }
            .topbar-actions .topbar-logout img { width: 30px; height: 30px; }
        }

        /* Align sidebar identity and TeamBox branding on one horizontal header line. */
        :root { --student-header-height: 84px; }
        .student-teacher-topbar {
            height: var(--student-header-height);
            min-height: var(--student-header-height);
        }
        .teacher-style-sidebar .sidebar-user,
        .teacher-style-sidebar a.sidebar-user {
            height: var(--student-header-height);
            min-height: var(--student-header-height);
            flex: 0 0 var(--student-header-height);
            padding: 0 15px;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid #292929;
        }
        .teacher-style-sidebar .sidebar-avatar {
            width: 48px;
            height: 48px;
            flex: 0 0 48px;
            font-size: 19px;
        }
        .teacher-style-sidebar .sidebar-user-info strong { font-size: 15px; }
        .teacher-style-sidebar .sidebar-user-info span { font-size: 12px; }
        .student-teacher-topbar .topbar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 24px;
            line-height: 1;
        }
        .student-teacher-topbar .topbar-brand img {
            width: 46px;
            height: 46px;
        }
        @media (max-width: 600px) {
            :root { --student-header-height: 76px; }
            .teacher-style-sidebar .sidebar-avatar {
                width: 48px;
                height: 48px;
                flex-basis: 48px;
                font-size: 18px;
            }
            .student-teacher-topbar .topbar-brand {
                font-size: 20px;
                gap: 7px;
            }
            .student-teacher-topbar .topbar-brand img {
                width: 40px;
                height: 40px;
            }
        }

        /* Click student name or initials to open Profile. */
        .teacher-style-sidebar a.sidebar-user {
            color: inherit;
            text-decoration: none;
            cursor: pointer;
        }
        .teacher-style-sidebar a.sidebar-user:hover {
            background: #151515;
        }
        .teacher-style-sidebar a.sidebar-user:focus-visible {
            outline: 2px solid #fff;
            outline-offset: -3px;
        }


        /* Index navigation style with scoped sizing to avoid conflicts. */
        .teacher-style-sidebar{width:220px;min-width:220px;max-width:220px;overflow:hidden;}
        .teacher-style-sidebar nav.sidebar-menu{display:flex;flex-direction:column;flex-wrap:nowrap;align-items:stretch;justify-content:flex-start;gap:0;flex:1 1 auto;min-height:0;width:100%;overflow-y:auto;overflow-x:hidden;padding:12px 0;}
        .teacher-style-sidebar nav.sidebar-menu>a{display:block;flex:0 0 auto;width:calc(100% - 20px);margin:2px 10px;padding:12px 16px;border:0;border-radius:8px;text-align:left;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:14px;color:#aeb4bf;}
        .teacher-style-sidebar nav.sidebar-menu>a.active{background:#2a2f3a;color:#fff;font-weight:bold;}
        .teacher-style-sidebar .sidebar-footer{flex:0 0 auto;}
        .student-teacher-topbar .topbar-actions{display:flex;flex-direction:row;flex-wrap:nowrap;align-items:center;gap:10px;position:absolute;top:50%;right:28px;transform:translateY(-50%);}
        .student-teacher-topbar .topbar-actions>.calendar-page-link,.student-teacher-topbar .topbar-actions>.bell-wrap,.student-teacher-topbar .topbar-actions>.topbar-logout{position:relative;top:auto;right:auto;bottom:auto;left:auto;transform:none;width:44px;height:44px;flex:0 0 44px;padding:0;margin:0;display:flex;align-items:center;justify-content:center;border-radius:50%;background:transparent;}
        .student-teacher-topbar .topbar-actions .bell-link{width:44px;height:44px;display:flex;align-items:center;justify-content:center;}
        .student-teacher-topbar .topbar-actions>.calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img{width:28px;height:28px;max-width:28px;max-height:28px;object-fit:contain;display:block;border:0;background:transparent;}
        .student-teacher-topbar .topbar-actions>.topbar-logout img{width:40px;height:40px;max-width:40px;max-height:40px;object-fit:contain;display:block;border:0;background:transparent;}
        .student-teacher-topbar .topbar-actions .bell-preview{position:absolute;top:calc(100% + 8px);right:0;left:auto;width:340px;max-width:calc(100vw - 20px);z-index:300;}
        .student-teacher-topbar .topbar-actions .bell-wrap:hover .bell-preview,.student-teacher-topbar .topbar-actions .bell-wrap:focus-within .bell-preview{opacity:1;visibility:visible;transform:translateY(0);}
        main.main-content{width:calc(100% - 220px);max-width:none;margin:32px 0 40px 220px;padding:0 38px;min-width:0;}
        main.main-content>*{max-width:1250px;margin-left:auto;margin-right:auto;}
        @media(min-width:901px){body.sidebar-collapsed main.main-content{width:100%;margin-left:0;}}
        @media(max-width:900px){main.main-content{width:100%;margin-left:0;padding:0 24px;}}
        @media(max-width:600px){main.main-content{padding:0 14px;}.student-teacher-topbar .topbar-actions{right:8px;gap:2px;}.student-teacher-topbar .topbar-actions>.calendar-page-link,.student-teacher-topbar .topbar-actions>.bell-wrap,.student-teacher-topbar .topbar-actions>.topbar-logout,.student-teacher-topbar .topbar-actions .bell-link{width:34px;height:34px;flex-basis:34px;}.student-teacher-topbar .topbar-actions>.calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img{width:23px;height:23px;max-width:23px;max-height:23px;}.student-teacher-topbar .topbar-actions>.topbar-logout img{width:30px;height:30px;max-width:30px;max-height:30px;}}
    </style>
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
<script>
    (function () {
        var toggle = document.getElementById('sidebarToggle');
        var backdrop = document.getElementById('sidebarBackdrop');
        function closeMenu() {
            document.body.classList.remove('sidebar-open');
            toggle.setAttribute('aria-expanded', 'false');
        }
        toggle.addEventListener('click', function () {
            if (window.innerWidth <= 900) {
                var open = document.body.classList.toggle('sidebar-open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            } else {
                document.body.classList.toggle('sidebar-collapsed');
            }
        });
        backdrop.addEventListener('click', closeMenu);
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') closeMenu();
        });
    })();
</script>
</body>
</html>

