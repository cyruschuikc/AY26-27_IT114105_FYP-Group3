<?php
session_start();
require_once __DIR__ . '/db.php';
if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}
$userID = (int)$_SESSION['userID'];
function weeklyEsc($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function weeklyRedirect($groupId, $week)
{
    header('Location: student_weekly_goals.php?group_id=' . (int)$groupId . '&week=' . urlencode($week));
    exit;
}

$stmt = mysqli_prepare($conn, 'SELECT s.id, u.username FROM students s JOIN users u ON u.id=s.user_id WHERE s.user_id=? LIMIT 1');
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$studentRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$studentRow) {
    header('Location: logout.php');
    exit;
}
$studentID = (int)$studentRow['id'];
$student = array('full_name' => $studentRow['username']);
$myGroups = array();
$stmt = mysqli_prepare($conn, "SELECT g.id AS group_id, g.name AS group_name, p.name AS project_name, c.code AS course_code FROM group_members gm JOIN groups g ON g.id=gm.group_id LEFT JOIN projects p ON p.id=g.project_id LEFT JOIN courses c ON c.id=g.course_id WHERE gm.student_id=? AND g.status IN ('Voting','Executing') ORDER BY g.created_at DESC");
mysqli_stmt_bind_param($stmt, 'i', $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($r = mysqli_fetch_assoc($rs)) $myGroups[] = $r;
mysqli_stmt_close($stmt);
$activeGroupID = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;
$myGroup = null;
foreach ($myGroups as $g) if ((int)$g['group_id'] === $activeGroupID) {
    $myGroup = $g;
    break;
}
if (!$myGroup && count($myGroups)) {
    $myGroup = $myGroups[0];
    $activeGroupID = (int)$myGroup['group_id'];
}
$todayMonday = date('Y-m-d', strtotime('monday this week'));
$week = $todayMonday;
if (isset($_GET['week']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['week'])) {
    $candidate = $_GET['week'];
    if (date('Y-m-d', strtotime($candidate)) === $candidate && date('N', strtotime($candidate)) === '1') $week = $candidate;
}
$unreadNotifications = 0;
$unreadList = array();
$stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS c FROM notifications WHERE user_id=? AND is_read=0');
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$unreadNotifications = (int)$r['c'];
mysqli_stmt_close($stmt);
$stmt = mysqli_prepare($conn, 'SELECT id,type,title,message,created_at FROM notifications WHERE user_id=? AND is_read=0 ORDER BY created_at DESC LIMIT 8');
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($r = mysqli_fetch_assoc($rs)) $unreadList[] = $r;
mysqli_stmt_close($stmt);
$error = '';
$goals = array();
if ($myGroup) {
    // Materialize unfinished goals week by week up to the current week, at most 104 weeks.
    // A unique key prevents duplicate copies if two members open the page together.
    $stmt = mysqli_prepare($conn, 'SELECT MIN(week_start) AS first_week FROM group_weekly_goals WHERE group_id=?');
    mysqli_stmt_bind_param($stmt, 'i', $activeGroupID);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    $first = $row && $row['first_week'] ? $row['first_week'] : $todayMonday;
    $cursor = strtotime($first);
    $now = strtotime($todayMonday);
    if ($cursor !== false && $cursor < $now) {
        $steps = 0;
        while ($cursor < $now && $steps < 104) {
            $from = date('Y-m-d', $cursor);
            $cursor = strtotime('+7 days', $cursor);
            $to = date('Y-m-d', $cursor);
            $copy = mysqli_prepare($conn, "INSERT INTO group_weekly_goals (group_id,week_start,title,notes,created_by,is_completed,source_goal_id) SELECT old.group_id, ?,old.title,old.notes,old.created_by,0,COALESCE(old.source_goal_id,old.id) FROM group_weekly_goals old WHERE old.group_id=? AND old.week_start=? AND old.is_completed=0 ON DUPLICATE KEY UPDATE id=id");
            mysqli_stmt_bind_param($copy, 'sis', $to, $activeGroupID, $from);
            mysqli_stmt_execute($copy);
            mysqli_stmt_close($copy);
            $steps++;
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!isset($_POST['csrf']) || !isset($_SESSION['weekly_csrf']) || !hash_equals($_SESSION['weekly_csrf'], $_POST['csrf'])) {
            $error = 'Security check failed. Refresh and try again.';
        } elseif ($week !== $todayMonday) {
            $error = 'You can only change goals in the current week.';
        } else {
            $action = isset($_POST['action']) ? $_POST['action'] : '';
            if ($action === 'add') {
                $title = isset($_POST['title']) ? trim($_POST['title']) : '';
                $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
                if ($title === '' || strlen($title) > 200 || strlen($notes) > 3000) $error = 'Enter a goal title (up to 200 characters) and shorter notes.';
                else {
                    $stmt = mysqli_prepare($conn, 'INSERT INTO group_weekly_goals (group_id,week_start,title,notes,created_by) VALUES (?,?,?,?,?)');
                    mysqli_stmt_bind_param($stmt, 'isssi', $activeGroupID, $week, $title, $notes, $studentID);
                    if (!mysqli_stmt_execute($stmt)) $error = 'Unable to save goal.';
                    mysqli_stmt_close($stmt);
                    if ($error === '') weeklyRedirect($activeGroupID, $week);
                }
            } elseif ($action === 'toggle' || $action === 'delete') {
                $id = isset($_POST['goal_id']) ? (int)$_POST['goal_id'] : 0;
                if ($action === 'toggle') {
                    $stmt = mysqli_prepare($conn, 'UPDATE group_weekly_goals SET is_completed=IF(is_completed=1,0,1),completed_by=IF(is_completed=1,?,NULL),completed_at=IF(is_completed=1,NOW(),NULL) WHERE id=? AND group_id=? AND week_start=?');
                    mysqli_stmt_bind_param($stmt, 'iiis', $studentID, $id, $activeGroupID, $week);
                } else {
                    $stmt = mysqli_prepare($conn, 'DELETE FROM group_weekly_goals WHERE id=? AND group_id=? AND week_start=?');
                    mysqli_stmt_bind_param($stmt, 'iis', $id, $activeGroupID, $week);
                }
                if (!mysqli_stmt_execute($stmt)) $error = 'Unable to update goal.';
                mysqli_stmt_close($stmt);
                if ($error === '') weeklyRedirect($activeGroupID, $week);
            }
        }
    }
    $stmt = mysqli_prepare($conn, 'SELECT w.id,w.title,w.notes,w.is_completed,w.source_goal_id,w.created_at,u.username AS creator FROM group_weekly_goals w LEFT JOIN students s ON s.id=w.created_by LEFT JOIN users u ON u.id=s.user_id WHERE w.group_id=? AND w.week_start=? ORDER BY w.is_completed ASC,w.id DESC');
    mysqli_stmt_bind_param($stmt, 'is', $activeGroupID, $week);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($rs)) $goals[] = $r;
    mysqli_stmt_close($stmt);
}
if (!isset($_SESSION['weekly_csrf'])) $_SESSION['weekly_csrf'] = bin2hex(openssl_random_pseudo_bytes(16));
$done = 0;
foreach ($goals as $g) if ($g['is_completed']) $done++;
$total = count($goals);
$percent = $total ? round($done * 100 / $total) : 0;
$prev = date('Y-m-d', strtotime($week . ' -7 days'));
$next = date('Y-m-d', strtotime($week . ' +7 days'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Group Weekly Goals | TeamBox</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            background: #f5f5f5;
            color: #222;
        }

        .navbar {
            width: 100%;
            padding: 15px 30px;
            background: black;
            display: flex;
            flex-direction: column;
            gap: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.2);
        }

        .navbar-top {
            position: relative;
            width: 100%;
            min-height: 65px;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .logo-area {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .logo-area img {
            width: 65px;
            height: 65px;
            object-fit: contain;
            display: block;
        }

        .logo-area span {
            color: white;
            font-size: 30px;
            font-weight: bold;
        }

        .calendar-page-link {
            position: absolute;
            right: 104px;
            top: 50%;
            transform: translateY(-50%);
            width: 44px;
            height: 44px;
            padding: 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            text-decoration: none;
            transition: background .2s ease, transform .2s ease;
        }

        .calendar-page-link:hover {
            background: rgba(255, 255, 255, .15);
            transform: translateY(-50%) scale(1.04);
        }

        .calendar-page-link:focus-visible {
            outline: 2px solid white;
            outline-offset: 2px;
        }

        .calendar-page-link img {
            width: 28px;
            height: 28px;
            object-fit: contain;
            display: block;
        }

        @media (max-width: 600px) {
            .calendar-page-link {
                right: 88px;
                width: 38px;
                height: 38px;
            }

            .calendar-page-link img {
                width: 22px;
                height: 22px;
            }
        }

        /* =========================================================
           鈴鐺 + 未讀通知預覽
           ========================================================= */
        .bell-wrap {
            position: absolute;
            right: 52px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 100;
        }

        .bell-link {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            transition: background 0.3s;
            text-decoration: none;
        }

        .bell-link:hover {
            background: rgba(255, 255, 255, 0.15);
        }

        .bell-link img {
            width: 28px;
            height: 28px;
            object-fit: contain;
            display: block;
        }

        .bell-badge {
            position: absolute;
            top: 2px;
            right: 2px;
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            background: #d93025;
            color: white;
            border-radius: 9px;
            font-size: 11px;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid black;
        }

        .bell-preview {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: 340px;
            max-height: 420px;
            background: white;
            color: #222;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18);
            opacity: 0;
            visibility: hidden;
            transform: translateY(-6px);
            transition: opacity 0.18s ease, transform 0.18s ease, visibility 0.18s;
            overflow: hidden;
            z-index: 200;
            display: flex;
            flex-direction: column;
        }

        .bell-wrap:hover .bell-preview {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .bell-preview::before {
            content: "";
            position: absolute;
            top: -6px;
            right: 18px;
            width: 12px;
            height: 12px;
            background: white;
            border-left: 1px solid #e0e0e0;
            border-top: 1px solid #e0e0e0;
            transform: rotate(45deg);
        }

        .bell-preview-header {
            padding: 12px 14px;
            border-bottom: 1px solid #eeeeee;
            font-size: 12px;
            font-weight: 700;
            color: #333;
            background: #fafbfc;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            flex-shrink: 0;
        }

        .bell-preview-list {
            flex: 1;
            min-height: 0;
            overflow-y: auto;
            max-height: 320px;
        }

        .bell-preview-item {
            display: block;
            padding: 10px 14px;
            border-bottom: 1px solid #f2f3f5;
            text-decoration: none;
            color: inherit;
            transition: background 0.15s;
        }

        .bell-preview-item:hover {
            background: #f7f8fa;
        }

        .bell-preview-item:last-child {
            border-bottom: none;
        }

        .bell-preview-title {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #222;
            margin-bottom: 3px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .bell-preview-msg {
            display: block;
            font-size: 11.5px;
            color: #777;
            line-height: 1.4;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 4px;
        }

        .bell-preview-time {
            display: block;
            font-size: 10.5px;
            color: #9aa0a6;
        }

        .bell-preview-footer {
            padding: 10px 14px;
            text-align: center;
            background: #fafbfc;
            border-top: 1px solid #eeeeee;
            font-size: 12px;
            font-weight: 700;
            color: #175196;
            text-decoration: none;
            flex-shrink: 0;
        }

        .bell-preview-footer:hover {
            background: #f0f6fd;
        }

        .function-menu {
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 22px;
        }

        .nav-link {
            color: white;
            font-size: 15px;
            text-decoration: none;
            padding: 6px 2px;
            transition: color 0.3s;
        }

        .nav-link:hover {
            color: #bbbbbb;
        }

        .nav-link.active {
            color: white;
            font-weight: bold;
            border-bottom: 2px solid white;
        }

        .logout-link {
            color: #ff8888;
        }

        .logout-link:hover {
            color: #ff4444;
        }

        .main-content {
            width: 90%;
            max-width: 1250px;
            margin: 40px auto;
        }

        .welcome-section {
            padding: 30px;
            margin-bottom: 30px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }

        .welcome-section h1 {
            margin-bottom: 10px;
            font-size: 35px;
        }

        .welcome-section p {
            color: #666;
            font-size: 17px;
            line-height: 1.6;
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .dashboard-card {
            display: block;
            color: inherit;
            text-decoration: none;
            cursor: pointer;
            min-height: 155px;
            padding: 25px;
            background: white;
            border-left: 5px solid black;
            border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15);
        }

        .dashboard-card:focus-visible {
            outline: 3px solid #175196;
            outline-offset: 3px;
        }

        .dashboard-card h2 {
            margin-bottom: 18px;
            color: #555;
            font-size: 17px;
        }

        .dashboard-card .number {
            color: black;
            font-size: 38px;
            font-weight: bold;
        }

        .dashboard-card .description {
            margin-top: 8px;
            color: #777;
            font-size: 14px;
        }

        /* Announcement list */
        .announcement-section {
            padding: 26px 28px;
            margin-bottom: 25px;
            background: white;
            border-radius: 15px;
            border-left: 6px solid #175196;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }

        .announcement-section h2 {
            font-size: 22px;
            margin-bottom: 18px;
            padding-bottom: 12px;
            border-bottom: 2px solid #eeeeee;
        }

        .announcement-list {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .announcement-item {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            padding: 14px 16px;
            background: #fafbfc;
            border: 1px solid #eef0f2;
            border-radius: 8px;
        }

        .announcement-left {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .ann-title {
            font-size: 14px;
            font-weight: 600;
            color: #2c2f36;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .ann-meta-line {
            font-size: 12px;
            color: #777;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .ann-meta-line .ann-tag {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .ann-meta-line .ann-tag.team {
            color: #175196;
        }

        .ann-meta-line .ann-tag.course {
            color: #765900;
        }

        .ann-meta-line .ann-tag.personal {
            color: #176b2c;
        }

        .ann-detail-btn {
            flex-shrink: 0;
            padding: 6px 14px;
            background: white;
            color: #175196;
            border: 1.5px solid #175196;
            border-radius: 6px;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
        }

        .ann-detail-btn:hover {
            background: #175196;
            color: white;
        }

        .announcement-empty {
            padding: 18px 0;
            color: #8b8f98;
            font-size: 13px;
            text-align: center;
        }

        /* Modal */
        .ann-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .ann-modal-overlay.active {
            display: flex;
        }

        .ann-modal {
            background: white;
            border-radius: 14px;
            width: 100%;
            max-width: 620px;
            max-height: 85vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.25);
            animation: annFadeIn 0.2s ease;
        }

        @keyframes annFadeIn {
            from {
                opacity: 0;
                transform: translateY(-12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .ann-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
        }

        .ann-modal-header h3 {
            font-size: 18px;
            color: #222;
            line-height: 1.4;
            word-break: break-word;
        }

        .ann-modal-close {
            flex-shrink: 0;
            width: 34px;
            height: 34px;
            background: white;
            color: #555;
            border: 1.5px solid #cccccc;
            border-radius: 7px;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: 0.2s;
        }

        .ann-modal-close:hover {
            background: #c62828;
            color: white;
            border-color: #c62828;
        }

        .ann-modal-body {
            padding: 22px 24px;
            overflow-y: auto;
            flex: 1;
        }

        .ann-modal-meta {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 18px;
            padding-bottom: 14px;
            border-bottom: 1px solid #f0f0f0;
            font-size: 13px;
            color: #777;
        }

        .ann-modal-meta strong {
            color: #333;
            font-weight: 600;
        }

        .ann-modal-message {
            font-size: 14.5px;
            line-height: 1.7;
            color: #333;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .information-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 25px;
        }

        .content-box {
            padding: 28px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }

        .content-box h2 {
            padding-bottom: 15px;
            margin-bottom: 20px;
            border-bottom: 2px solid #eeeeee;
            font-size: 23px;
        }

        /* Recent Tasks header + group switcher */
        .recent-tasks-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            padding-bottom: 15px;
            margin-bottom: 20px;
            border-bottom: 2px solid #eeeeee;
        }

        .recent-tasks-header h2 {
            padding: 0;
            margin: 0;
            border-bottom: none;
            font-size: 23px;
        }

        .task-group-switcher {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .task-group-switcher label {
            font-size: 12px;
            color: #6b6f78;
            font-weight: 600;
            white-space: nowrap;
        }

        .task-group-switcher select {
            height: 38px;
            max-width: 260px;
            padding: 0 12px;
            background: white;
            color: #222;
            border: 2px solid #cccccc;
            border-radius: 8px;
            font-size: 13px;
            cursor: pointer;
            outline: none;
            transition: border-color 0.2s;
        }

        .task-group-switcher select:focus {
            border-color: black;
        }

        .task-group-static {
            display: inline-flex;
            align-items: center;
            height: 38px;
            max-width: 260px;
            padding: 0 12px;
            background: #f7f8fa;
            color: #4d5661;
            border: 2px solid #e6e8eb;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .task-item {
            padding: 16px 0;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
        }

        .task-item:last-of-type {
            border-bottom: none;
        }

        .task-information h3 {
            margin-bottom: 6px;
            font-size: 17px;
        }

        .task-information p {
            color: #777;
            font-size: 14px;
        }

        .task-status {
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
            white-space: nowrap;
        }

        .in-progress {
            background: #fff1c2;
            color: #765900;
        }

        .completed {
            background: #d9f5df;
            color: #176b2c;
        }

        .pending {
            background: #eeeeee;
            color: #555;
        }

        .muted {
            color: #777;
            font-size: 14px;
        }

        .progress-container {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 2px solid #eeeeee;
        }

        .progress-information {
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .progress-information strong {
            font-size: 17px;
        }

        .progress-information span {
            font-weight: bold;
        }

        .progress-bar {
            width: 100%;
            height: 15px;
            background: #dddddd;
            border-radius: 10px;
            overflow: hidden;
        }

        .progress-value {
            height: 100%;
            background: black;
            border-radius: 10px;
        }

        .progress-description {
            margin-top: 10px;
            color: #777;
            font-size: 14px;
        }

        .quick-links {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .text-link {
            color: black;
            font-size: 16px;
            text-decoration: underline;
            transition: color 0.3s;
        }

        .text-link:hover {
            color: #555555;
        }

        .quick-note {
            margin-top: 16px;
            color: #777;
            font-size: 13px;
            line-height: 1.5;
        }

        @media (max-width: 900px) {
            .dashboard-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .information-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .navbar {
                padding: 15px;
            }

            .logo-area img {
                width: 55px;
                height: 55px;
            }

            .logo-area span {
                font-size: 26px;
            }

            .bell-link {
                width: 38px;
                height: 38px;
            }

            .bell-link img {
                width: 22px;
                height: 22px;
            }

            .bell-preview {
                width: calc(100vw - 40px);
                right: -8px;
            }

            .function-menu {
                flex-direction: column;
                gap: 12px;
            }

            .dashboard-grid {
                grid-template-columns: 1fr;
            }

            .main-content {
                width: 94%;
                margin: 25px auto;
            }

            .welcome-section h1 {
                font-size: 28px;
            }

            .task-item {
                align-items: flex-start;
                flex-direction: column;
            }

            .announcement-item {
                flex-direction: column;
                align-items: stretch;
            }

            .ann-detail-btn {
                align-self: flex-end;
            }

            .recent-tasks-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .task-group-switcher {
                width: 100%;
            }

            .task-group-switcher select,
            .task-group-static {
                max-width: 100%;
                width: 100%;
            }
        }

        .logout-icon-link {
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 44px;
            height: 44px;
            padding: 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            text-decoration: none;
        }

        .logout-icon-link:hover {
            background: rgba(255, 255, 255, .15);
        }

        .logout-icon-link:focus-visible {
            outline: 2px solid white;
            outline-offset: 2px;
        }

        .logout-icon-link img {
            width: 40px;
            height: 40px;
            object-fit: contain;
            display: block;
            max-width: none;
        }

        @media (max-width: 600px) {
            .bell-wrap {
                right: 44px;
            }

            .logout-icon-link {
                width: 38px;
                height: 38px;
            }

            .logout-icon-link img {
                width: 34px;
                height: 34px;
            }
        }

        /* Teacher-style student dashboard shell */
        body {
            background: #f0f1f3;
            color: #2c2f36;
        }

        .teacher-style-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            width: 220px;
            background: #16181d;
            color: white;
            z-index: 90;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            padding: 20px 0;
        }

        .teacher-style-sidebar .sidebar-user {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            margin: 0 10px 18px;
            border-radius: 9px;
        }

        .teacher-style-sidebar .sidebar-avatar {
            display: flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 44px;
            height: 44px;
            border-radius: 50%;
            background: #dce5f2;
            color: #243449;
            font-weight: bold;
        }

        .teacher-style-sidebar .sidebar-user-info {
            min-width: 0;
        }

        .teacher-style-sidebar .sidebar-user-info strong {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 14px;
        }

        .teacher-style-sidebar .sidebar-user-info span {
            display: block;
            color: #8b8f98;
            font-size: 12px;
            margin-top: 4px;
        }

        .teacher-style-sidebar .sidebar-menu {
            display: flex;
            flex-direction: column;
            border-top: 1px solid #23272f;
            padding-top: 10px;
        }

        .teacher-style-sidebar .sidebar-menu a {
            display: block;
            margin: 2px 10px;
            padding: 12px 16px;
            border-radius: 8px;
            color: #aeb4bf;
            font-size: 14px;
            text-decoration: none;
        }

        .teacher-style-sidebar .sidebar-menu a:hover {
            background: #1f232b;
            color: white;
        }

        .teacher-style-sidebar .sidebar-menu a.active {
            background: #2a2f3a;
            color: white;
            font-weight: bold;
        }

        .teacher-style-sidebar .sidebar-footer {
            margin-top: auto;
            padding: 16px 24px;
            border-top: 1px solid #23272f;
        }

        .teacher-style-sidebar .sidebar-footer a {
            color: #e4a1a1;
            text-decoration: none;
            font-size: 14px;
        }

        .student-teacher-topbar {
            position: relative;
            margin-left: 220px;
            height: 78px;
            padding: 0 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            border-bottom: 1px solid #e5e7eb;
        }

        .topbar-brand {
            display: flex;
            align-items: center;
            gap: 9px;
            font-size: 22px;
        }

        .topbar-brand img {
            width: 46px;
            height: 46px;
            object-fit: contain;
            background: #111;
            border-radius: 8px;
        }

        .topbar-actions {
            position: absolute;
            right: 28px;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .topbar-actions .calendar-page-link, .topbar-actions .bell-wrap, .topbar-actions .logout-icon-link {
            position: relative;
            top: auto;
            right: auto;
            transform: none;
            flex-shrink: 0;
        }

        .topbar-actions .calendar-page-link:hover {
            transform: none;
            background: #eef0f3;
        }

        .topbar-actions .bell-link:hover, .topbar-actions .logout-icon-link:hover {
            background: #eef0f3;
        }

        .topbar-actions .bell-preview {
            right: 0;
            z-index: 200;
        }

        .topbar-actions .logout-icon-link img {
            width: 34px;
            height: 34px;
        }

        .sidebar-toggle {
            position: absolute;
            left: 24px;
            border: 1px solid #dce1e7;
            border-radius: 8px;
            background: white;
            padding: 8px 12px;
            cursor: pointer;
            font-size: 19px;
        }

        .sidebar-backdrop {
            display: none;
        }

        .main-content {
            margin: 36px auto 40px 220px;
            padding: 0 38px;
            width: calc(100% - 220px);
            max-width: none;
        }

        .main-content > * {
            max-width: 1250px;
            margin-left: auto;
            margin-right: auto;
        }

        .welcome-section, .dashboard-card, .content-box, .announcement-section {
            border: 1px solid #e6e8eb;
            box-shadow: none;
        }

        @media (max-width: 900px) {
            .teacher-style-sidebar {
                transform: translateX(-100%);
                transition: transform .2s;
            }

            body.sidebar-open .teacher-style-sidebar {
                transform: translateX(0);
            }

            .student-teacher-topbar {
                margin-left: 0;
            }

            .main-content {
                width: 100%;
                margin-left: 0;
                padding: 0 24px;
            }

            body.sidebar-open .sidebar-backdrop {
                display: block;
                position: fixed;
                inset: 0;
                background: #0007;
                z-index: 80;
            }
        }

        @media (min-width: 901px) {
            body.sidebar-collapsed .teacher-style-sidebar {
                transform: translateX(-100%);
            }

            body.sidebar-collapsed .student-teacher-topbar {
                margin-left: 0;
            }

            body.sidebar-collapsed .main-content {
                margin-left: 0;
                width: 100%;
            }
        }

        @media (max-width: 600px) {
            .topbar-brand {
                font-size: 17px;
            }

            .topbar-brand img {
                width: 32px;
                height: 32px;
            }

            .topbar-actions {
                right: 8px;
                gap: 2px;
            }

            .topbar-actions .calendar-page-link, .topbar-actions .bell-link, .topbar-actions .logout-icon-link {
                width: 32px;
                height: 34px;
                padding: 4px;
            }

            .topbar-actions .calendar-page-link img, .topbar-actions .bell-link img {
                width: 23px;
                height: 23px;
            }

            .topbar-actions .logout-icon-link img {
                width: 28px;
                height: 28px;
            }

            .sidebar-toggle {
                left: 8px;
                padding: 6px 9px;
            }

            .main-content {
                padding: 0 14px;
            }
        }

        /* Black navigation, white TeamBox wordmark, initials avatar and bottom logout */
        .teacher-style-sidebar {
            background: #000;
        }

        .student-teacher-topbar {
            background: #000;
            border-bottom: 1px solid #282828;
        }

        .topbar-brand strong {
            color: #fff;
        }

        .topbar-brand img {
            background: #000;
        }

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

        .teacher-style-sidebar .sidebar-user-info strong {
            color: #fff;
        }

        .teacher-style-sidebar .sidebar-user-info span {
            color: #bfc4ce;
        }

        .teacher-style-sidebar .sidebar-footer {
            margin-top: auto;
        }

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

        .teacher-style-sidebar .sidebar-logout:hover {
            color: #ffb2b2;
        }

        .student-teacher-topbar .sidebar-toggle {
            color: #fff;
            background: #161616;
            border-color: #4a4a4a;
        }

        .student-teacher-topbar .sidebar-toggle:hover {
            background: #292929;
        }

        .topbar-actions .calendar-page-link:hover,
        .topbar-actions .bell-link:hover {
            background: #252525;
        }

        @media (max-width: 600px) {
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

        .topbar-actions .topbar-logout:hover {
            background: #252525;
        }

        @media (max-width: 600px) {
            .topbar-actions .topbar-logout {
                flex-basis: 34px;
                width: 34px;
                height: 34px;
                padding: 2px;
            }

            .topbar-actions .topbar-logout img {
                width: 30px;
                height: 30px;
            }
        }

        /* Align sidebar identity and TeamBox branding on one horizontal header line. */
        :root {
            --student-header-height: 84px;
        }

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

        .teacher-style-sidebar .sidebar-user-info strong {
            font-size: 15px;
        }

        .teacher-style-sidebar .sidebar-user-info span {
            font-size: 12px;
        }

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
            :root {
                --student-header-height: 76px;
            }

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

        .weekly-heading, .weekly-panel, .weekly-switch, .weekly-stats {
            background: #fff;
            border-radius: 15px;
            padding: 26px;
            margin-bottom: 22px;
            box-shadow: 0 3px 12px #00000012
        }

        .weekly-heading h1 {
            font-size: 32px;
            margin-bottom: 10px
        }

        .weekly-heading p, .weekly-muted {
            color: #667085;
            line-height: 1.6
        }

        .weekly-switch {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            border-left: 6px solid #245889
        }

        .weekly-switch select {
            flex: 1;
            min-width: 200px;
            max-width: 100%;
            padding: 13px;
            border: 2px solid #ddd;
            border-radius: 8px;
            background: white
        }

        .weekly-week {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 20px
        }

        .weekly-week strong {
            margin-right: auto;
            font-size: 18px
        }

        .weekly-btn {
            display: inline-block;
            padding: 11px 16px;
            border: 1px solid #175196;
            background: #175196;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
            font-size: 14px
        }

        .weekly-btn.outline {
            background: white;
            color: #175196
        }

        .weekly-btn.red {
            background: white;
            color: #a92331;
            border-color: #edc1c1
        }

        .weekly-stats {
            display: flex;
            align-items: center;
            gap: 22px;
            flex-wrap: wrap
        }

        .weekly-stat {
            font-weight: bold;
            font-size: 20px
        }

        .weekly-track {
            flex: 1;
            min-width: 140px;
            background: #e4e8ee;
            height: 14px;
            border-radius: 10px;
            overflow: hidden
        }

        .weekly-fill {
            height: 100%;
            background: #268254
        }

        .weekly-columns {
            display: grid;
            grid-template-columns:1.4fr 1fr;
            gap: 22px
        }

        .weekly-panel h2 {
            font-size: 22px;
            margin-bottom: 16px
        }

        .weekly-goal {
            padding: 16px 0;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            gap: 12px;
            align-items: flex-start
        }

        .weekly-goal:last-child {
            border: 0
        }

        .weekly-goal input[type=checkbox] {
            width: 20px;
            height: 20px;
            accent-color: #175196;
            cursor: pointer
        }

        .weekly-goal-text {
            flex: 1;
            min-width: 0;
            overflow-wrap: anywhere
        }

        .weekly-goal-text strong {
            display: block
        }

        .weekly-goal-text p {
            color: #6b7280;
            margin-top: 6px;
            font-size: 13px
        }

        .weekly-goal.done strong {
            text-decoration: line-through;
            color: #8b929e
        }

        .weekly-tag {
            display: inline-block;
            margin-top: 7px;
            font-size: 12px;
            color: #925e11;
            background: #fff1d6;
            padding: 4px 9px;
            border-radius: 15px
        }

        .weekly-field {
            display: block;
            font-size: 14px;
            font-weight: bold;
            margin: 14px 0 6px
        }

        .weekly-input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cdd2da;
            border-radius: 8px;
            font: inherit
        }

        .weekly-error {
            background: #fff0f0;
            color: #a32323;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 16px
        }

        .weekly-note {
            color: #6b7280;
            font-size: 13px;
            line-height: 1.5
        }

        .weekly-actions {
            display: flex;
            gap: 10px;
            align-items: center
        }

        .weekly-actions form {
            margin: 0
        }

        @media (max-width: 850px) {
            .weekly-columns {
                grid-template-columns:1fr
            }
        }

        @media (max-width: 600px) {
            .weekly-heading, .weekly-panel, .weekly-switch, .weekly-stats {
                padding: 18px
            }

            .weekly-heading h1 {
                font-size: 26px
            }
        }
    </style>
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
        <a class="active" href="student_weekly_goals.php">Group Weekly Goals</a>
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
    <section class="weekly-heading"><h1>Group Weekly Goals</h1>
        <p>Set goals together with your group. Unfinished goals automatically carry over to the next week.</p></section>
    <?php if (!$myGroup): ?>
        <section class="weekly-panel"><h2>No active group</h2>
            <p class="weekly-muted">Join or create a group to start setting weekly goals.</p><a class="weekly-btn"
                                                                                                href="student_create_group.php">Create
                Group</a></section>
    <?php else: ?>
        <section class="weekly-switch"><label for="groupSwitcher"><strong>Switch Project / Group:</strong></label>
            <?php if (count($myGroups) > 1): ?><select id="groupSwitcher"
                                                       onchange="location.href='student_weekly_goals.php?group_id='+encodeURIComponent(this.value)">
                <?php foreach ($myGroups as $g): ?>
                    <option
                    value="<?php echo (int)$g['group_id']; ?>" <?php if ((int)$g['group_id'] === $activeGroupID) echo 'selected'; ?>><?php echo weeklyEsc(($g['course_code'] ? $g['course_code'] . ' - ' : '') . $g['project_name'] . ' / ' . $g['group_name']); ?></option><?php endforeach; ?>
                </select><?php else: ?><strong><?php echo weeklyEsc($myGroup['group_name']); ?></strong><?php endif; ?>
        </section>
        <div class="weekly-week"><strong><?php echo date('d M Y', strtotime($week)); ?>
                - <?php echo date('d M Y', strtotime($week . ' +6 days')); ?></strong>
            <a class="weekly-btn outline" href="?group_id=<?php echo $activeGroupID; ?>&amp;week=<?php echo $prev; ?>">&larr;
                Previous</a>
            <a class="weekly-btn outline"
               href="?group_id=<?php echo $activeGroupID; ?>&amp;week=<?php echo $todayMonday; ?>">This Week</a>
            <?php if ($week < $todayMonday): ?><a class="weekly-btn outline"
                                                  href="?group_id=<?php echo $activeGroupID; ?>&amp;week=<?php echo $next; ?>">
                    Next &rarr;</a><?php endif; ?></div>
        <?php if ($error !== ''): ?>
            <div class="weekly-error"><?php echo weeklyEsc($error); ?></div><?php endif; ?>
        <section class="weekly-stats">
            <div class="weekly-stat">Total: <?php echo $total; ?></div>
            <div class="weekly-stat">Completed: <?php echo $done; ?></div>
            <div class="weekly-stat"><?php echo $percent; ?>%</div>
            <div class="weekly-track">
                <div class="weekly-fill" style="width:<?php echo $percent; ?>%"></div>
            </div>
        </section>
        <div class="weekly-columns">
            <section class="weekly-panel"><h2>Goals for This Week</h2>
                <?php if (!$goals): ?><p class="weekly-muted">No goals yet. Add the first group goal.</p><?php endif; ?>
                <?php foreach ($goals as $g): ?>
                    <div class="weekly-goal <?php echo $g['is_completed'] ? 'done' : ''; ?>">
                    <?php if ($week === $todayMonday): ?>
                        <form method="post"><input type="hidden" name="csrf"
                                                   value="<?php echo weeklyEsc($_SESSION['weekly_csrf']); ?>"><input
                                type="hidden" name="action" value="toggle"><input type="hidden" name="goal_id"
                                                                                  value="<?php echo (int)$g['id']; ?>"><input
                                type="checkbox"
                                aria-label="Complete goal" <?php if ($g['is_completed']) echo 'checked'; ?>
                                onchange="this.form.submit()"></form><?php else: ?>
                        <span><?php echo $g['is_completed'] ? '&#10003;' : '&#9633;'; ?></span><?php endif; ?>
                    <div class="weekly-goal-text">
                        <strong><?php echo weeklyEsc($g['title']); ?></strong><?php if ($g['notes'] !== ''): ?>
                            <p><?php echo nl2br(weeklyEsc($g['notes'])); ?></p><?php endif; ?><p>Added
                            by <?php echo weeklyEsc($g['creator'] ? $g['creator'] : 'Group member'); ?></p><?php if ($g['source_goal_id']): ?>
                            <span class="weekly-tag">Carried over from previous week</span><?php endif; ?></div>
                    <?php if ($week === $todayMonday): ?>
                        <form method="post" onsubmit="return confirm('Delete this goal?')"><input type="hidden"
                                                                                                  name="csrf"
                                                                                                  value="<?php echo weeklyEsc($_SESSION['weekly_csrf']); ?>"><input
                                type="hidden" name="action" value="delete"><input type="hidden" name="goal_id"
                                                                                  value="<?php echo (int)$g['id']; ?>">
                        <button class="weekly-btn red" type="submit">Delete</button></form><?php endif; ?>
                    </div><?php endforeach; ?>
            </section>
            <section class="weekly-panel"><h2>Add New Group Goal</h2>
                <?php if ($week === $todayMonday): ?>
                    <form method="post"><input type="hidden" name="csrf"
                                               value="<?php echo weeklyEsc($_SESSION['weekly_csrf']); ?>"><input
                            type="hidden" name="action" value="add"><label class="weekly-field" for="goalTitle">Goal
                        Title</label><input class="weekly-input" id="goalTitle" name="title" maxlength="200" required
                                            placeholder="e.g. Finish project research"><label class="weekly-field"
                                                                                              for="goalNotes">Notes
                        (optional)</label><textarea class="weekly-input" id="goalNotes" name="notes" maxlength="3000"
                                                    rows="5" placeholder="Describe the goal"></textarea>
                    <p class="weekly-note">All members of this group can view, add and complete group goals. No category
                        or target date needed.</p>
                    <button class="weekly-btn" type="submit">+ Add Goal</button></form>
                <?php else: ?><p class="weekly-muted">Past weeks are read-only. Return to this week to add or update
                    goals.</p><?php endif; ?></section>
        </div>
    <?php endif; ?></main>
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
