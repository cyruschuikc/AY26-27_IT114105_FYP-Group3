<?php
session_start();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/topic_helpers.php';
/** @var mysqli $conn */

if (!isset($conn) || !$conn) {
    die('Database connection not available. Check db.php.');
}

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];

$studentID = 0;
$stmt = mysqli_prepare($conn, "SELECT id FROM `students` WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if (!$rc) {
    header('Location: logout.php');
    exit;
}
$studentID = (int) $rc['id'];

// =========================================================
// Unread notifications + preview
// =========================================================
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
        g.formed_at,
        g.created_at,
        p.name          AS project_name,
        p.category      AS project_category,
        p.topic_mode,
        p.period_start,
        p.period_end,
        p.progress      AS project_progress,
        p.description   AS project_description,
        p.allow_extension,
        p.supervisor_id,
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

$pendingGroupCount = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c
    FROM `group_members` gm
    JOIN `groups` g ON g.id = gm.group_id
    WHERE gm.student_id = ?
      AND g.status IN ('Recruiting', 'Waiting_Send')
");
mysqli_stmt_bind_param($stmt, "i", $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$pendingGroupCount = (int) $rc['c'];
mysqli_stmt_close($stmt);

$activeGroupID = 0;
if (isset($_GET['group_id'])) {
    $activeGroupID = (int) $_GET['group_id'];
}

$myGroup = null;
if ($activeGroupID > 0) {
    foreach ($myGroups as $g) {
        if ((int) $g['group_id'] === $activeGroupID) {
            $myGroup = $g;
            break;
        }
    }
}
if (!$myGroup && count($myGroups) > 0) {
    $myGroup = $myGroups[0];
    $activeGroupID = (int) $myGroup['group_id'];
}

$pendingExtension = null;

if ($myGroup) {
    $teamTopic = latestTeamTopicProposal($conn, (int) $myGroup['group_id']);
    $teamTopicOptions = activeProjectTopics($conn, (int) $myGroup['project_id']);
    $fixedTeamTopic = ($myGroup['topic_mode'] === 'Fixed' && count($teamTopicOptions) > 0)
            ? $teamTopicOptions[0]
            : null;

    $stmt = mysqli_prepare($conn, "
        SELECT id, requested_end, status
        FROM `project_extension_requests`
        WHERE project_id = ? AND student_id = ? AND status = 'Pending'
        ORDER BY created_at DESC
        LIMIT 1
    ");
    $pid = (int) $myGroup['project_id'];
    mysqli_stmt_bind_param($stmt, "ii", $pid, $studentID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $pendingExtension = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);
}

$groupMembers = array();
$tasks        = array();
$activities   = array();
$progress     = array(
        'total' => 0,
        'done'  => 0,
        'pct'   => 0,
);

if ($myGroup) {

    $groupID = (int) $myGroup['group_id'];

    $stmt = mysqli_prepare($conn, "
        SELECT
            s.id            AS student_id,
            s.student_number,
            s.major,
            s.grade_level,
            u.username      AS name,
            gm.role,
            gm.joined_at,
            (SELECT COUNT(*) FROM `tasks` t
                WHERE t.assigned_to = s.id
                  AND t.status = 'Completed') AS done_tasks,
            (SELECT COUNT(*) FROM `tasks` t2
                WHERE t2.assigned_to = s.id) AS total_tasks
        FROM `group_members` gm
        JOIN `students` s ON s.id = gm.student_id
        JOIN `users`    u ON u.id = s.user_id
        WHERE gm.group_id = ?
        ORDER BY gm.role DESC, s.id
    ");
    mysqli_stmt_bind_param($stmt, "i", $groupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $groupMembers[] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "
        SELECT
            t.id,
            t.title,
            t.status,
            t.priority,
            t.due_date,
            t.completed_at,
            t.assigned_to,
            au.username AS owner_name
        FROM `tasks` t
        LEFT JOIN `students` s ON s.id = t.assigned_to
        LEFT JOIN `users`    au ON au.id = s.user_id
        WHERE t.group_id = ?
        ORDER BY
            CASE t.status
                WHEN 'In Progress' THEN 1
                WHEN 'Pending'     THEN 2
                WHEN 'Completed'   THEN 3
                ELSE 4
            END,
            t.due_date
    ");
    mysqli_stmt_bind_param($stmt, "i", $groupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $tasks[] = $row;
        $progress['total']++;
        if ($row['status'] === 'Completed') {
            $progress['done']++;
        }
    }
    mysqli_stmt_close($stmt);

    if ($progress['total'] > 0) {
        $progress['pct'] = (int) round($progress['done'] / $progress['total'] * 100);
    }

    $stmt = mysqli_prepare($conn, "
        SELECT
            a.action,
            a.detail,
            a.created_at,
            u.username AS actor_name
        FROM `activities` a
        LEFT JOIN `users` u ON u.id = a.actor_id
        WHERE a.group_id = ?
        ORDER BY a.created_at DESC
        LIMIT 6
    ");
    mysqli_stmt_bind_param($stmt, "i", $groupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $activities[] = $row;
    }
    mysqli_stmt_close($stmt);
}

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

// Sidebar identity (display only; does not change team data).
$sidebarStudentName = 'Student';
$sidebarNameStmt = mysqli_prepare($conn, "SELECT username FROM `users` WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($sidebarNameStmt, 'i', $userID);
mysqli_stmt_execute($sidebarNameStmt);
$sidebarNameRow = mysqli_fetch_assoc(mysqli_stmt_get_result($sidebarNameStmt));
if ($sidebarNameRow) $sidebarStudentName = $sidebarNameRow['username'];
mysqli_stmt_close($sidebarNameStmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Team &amp; Project | TeamBox</title>

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: Arial, sans-serif; }
        body { min-height: 100vh; background: #f5f5f5; color: #222; }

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

        .logo-area { display: flex; align-items: center; gap: 12px; }
        .logo-area img { width: 65px; height: 65px; object-fit: contain; display: block; }
        .logo-area span { color: white; font-size: 30px; font-weight: bold; }

        /* Calendar logo beside notification bell */
        .calendar-link {
            position: absolute;
            right: 52px;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            padding: 7px;
            border-radius: 50%;
            text-decoration: none;
            transition: background 0.3s;
        }
        .calendar-link:hover { background: rgba(255, 255, 255, 0.15); }
        .calendar-link img { width: 28px; height: 28px; object-fit: contain; display: block; }
        /* =========================================================
           鈴鐺 + 未讀通知預覽
           ========================================================= */
        .bell-wrap {
            position: absolute;
            right: 0; top: 50%;
            transform: translateY(-50%);
            z-index: 100;
        }
        .bell-link {
            position: relative;
            display: flex; align-items: center; justify-content: center;
            width: 44px; height: 44px;
            border-radius: 50%;
            transition: background 0.3s;
            text-decoration: none;
        }
        .bell-link:hover { background: rgba(255, 255, 255, 0.15); }
        .bell-link img { width: 28px; height: 28px; object-fit: contain; display: block; }
        .bell-badge {
            position: absolute; top: 2px; right: 2px;
            min-width: 18px; height: 18px; padding: 0 5px;
            background: #d93025; color: white;
            border-radius: 9px;
            font-size: 11px; font-weight: bold;
            display: flex; align-items: center; justify-content: center;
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
        .bell-preview-item:hover { background: #f7f8fa; }
        .bell-preview-item:last-child { border-bottom: none; }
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
        .bell-preview-footer:hover { background: #f0f6fd; }

        .function-menu {
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 22px;
        }

        .nav-link {
            color: white; font-size: 15px; text-decoration: none;
            padding: 6px 2px; transition: color 0.3s;
        }
        .nav-link:hover { color: #bbbbbb; }
        .nav-link.active { color: white; font-weight: bold; border-bottom: 2px solid white; }
        .logout-link { color: #ff8888; }
        .logout-link:hover { color: #ff4444; }

        .main-content { width: 90%; max-width: 1250px; margin: 40px auto; }

        .page-heading {
            padding: 30px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .page-heading h1 { margin-bottom: 10px; font-size: 35px; }
        .page-heading p { color: #666; font-size: 17px; line-height: 1.6; }

        .group-switcher {
            padding: 20px 24px;
            margin-bottom: 25px;
            background: white;
            border-radius: 15px;
            border-left: 6px solid #245889;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .group-switcher label { font-size: 15px; color: #333; font-weight: bold; }
        .group-switcher select {
            flex: 1; min-width: 260px; height: 45px; padding: 0 14px;
            background: white; color: #222;
            border: 2px solid #cccccc; border-radius: 8px;
            font-size: 14px; cursor: pointer; outline: none;
        }
        .group-switcher select:focus { border-color: black; }

        .empty-state {
            padding: 60px 40px;
            background: white;
            border-radius: 15px;
            border-left: 6px solid black;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        .empty-state .empty-icon {
            width: 70px; height: 70px; margin: 0 auto 20px;
            background: #f0f0f0; color: #555;
            border-radius: 50%;
            display: flex; justify-content: center; align-items: center;
            font-size: 30px; font-weight: bold;
        }
        .empty-state h2 { font-size: 24px; margin-bottom: 12px; color: #222; }
        .empty-state p {
            color: #666; font-size: 15px; line-height: 1.6;
            max-width: 560px; margin: 0 auto 28px;
        }
        .empty-state .create-group-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 200px; height: 50px; padding: 0 24px;
            background: black; color: white;
            border: 2px solid black; border-radius: 9px;
            font-size: 16px; font-weight: bold;
            text-decoration: none;
            cursor: pointer; transition: 0.3s;
        }
        .empty-state .create-group-btn:hover { background: #333; }

        .team-overview {
            padding: 30px; margin-bottom: 25px;
            background: white; border-left: 6px solid black;
            border-radius: 15px; box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .team-header {
            margin-bottom: 25px;
            display: flex; justify-content: space-between;
            align-items: flex-start; gap: 20px;
        }
        .team-title h2 { margin-bottom: 8px; font-size: 28px; }
        .team-title p { color: #666; font-size: 16px; line-height: 1.6; }

        .team-info-grid {
            display: grid; grid-template-columns: repeat(4, 1fr);
            gap: 18px; margin-bottom: 28px;
        }
        .team-info-card {
            padding: 20px; background: #f7f7f7;
            border: 1px solid #dddddd; border-radius: 10px;
        }
        .team-info-card h3 { margin-bottom: 10px; color: #777; font-size: 14px; }
        .team-info-card p { color: #222; font-size: 17px; font-weight: bold; }

        .team-topic-summary {
            display: flex; align-items: center; justify-content: space-between;
            gap: 18px; margin: -8px 0 26px; padding: 18px 20px;
            background: #f7f9fc; border: 1px solid #e1e6ec;
            border-left: 4px solid #245889; border-radius: 10px;
        }
        .team-topic-summary h3 { margin-bottom: 5px; color: #222; font-size: 17px; }
        .team-topic-summary p { color: #666; font-size: 13px; line-height: 1.55; }
        .team-topic-link {
            flex: 0 0 auto; padding: 9px 13px; border: 1px solid #245889;
            border-radius: 7px; color: #245889; font-size: 12px; font-weight: bold;
            text-decoration: none; background: #fff;
        }
        .team-topic-link:hover { background: #edf3f9; }
        button.team-topic-link { cursor: pointer; font-family: inherit; }

        .project-section {
            padding: 30px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            border-left: 6px solid black;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .project-section h2 {
            padding-bottom: 15px; margin-bottom: 22px;
            border-bottom: 2px solid #eeeeee; font-size: 23px;
        }
        .info-grid {
            display: grid; grid-template-columns: repeat(3, 1fr);
            gap: 20px; margin-bottom: 25px;
        }
        .info-box {
            padding: 20px; background: #fafafa;
            border: 1px solid #eeeeee; border-radius: 12px;
        }
        .info-box h3 {
            color: #555; font-size: 14px;
            text-transform: uppercase; letter-spacing: 0.5px;
            margin-bottom: 10px;
        }
        .info-box p { font-size: 17px; font-weight: bold; }

        .project-description {
            padding-top: 20px; border-top: 2px solid #eeeeee;
            color: #666; font-size: 15px; line-height: 1.7;
        }

        .team-progress { padding-top: 22px; border-top: 2px solid #eeeeee; }
        .progress-heading {
            margin-bottom: 12px;
            display: flex; justify-content: space-between; align-items: center;
        }
        .progress-heading strong { font-size: 18px; }
        .progress-heading span { font-size: 17px; font-weight: bold; }
        .progress-bar {
            width: 100%; height: 16px;
            background: #dddddd; border-radius: 12px; overflow: hidden;
        }
        .progress-value {
            height: 100%; background: black; border-radius: 12px;
        }
        .progress-note { margin-top: 10px; color: #777; font-size: 14px; }

        .information-grid {
            display: grid; grid-template-columns: 2fr 1fr;
            gap: 25px; margin-bottom: 25px;
        }
        .content-box {
            padding: 28px; background: white;
            border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .content-box h2 {
            padding-bottom: 15px; margin-bottom: 20px;
            border-bottom: 2px solid #eeeeee; font-size: 23px;
        }

        .member-list {
            display: grid; grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }
        .member-card {
            padding: 20px; background: #f8f8f8;
            border: 1px solid #dddddd; border-radius: 12px;
            display: flex; align-items: center; gap: 15px;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .member-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 12px rgba(0, 0, 0, 0.1);
        }
        .member-avatar {
            width: 52px; height: 52px; flex-shrink: 0;
            background: black; color: white; border-radius: 50%;
            display: flex; justify-content: center; align-items: center;
            font-size: 18px; font-weight: bold;
        }
        .member-information { flex: 1; min-width: 0; }
        .member-information h3 {
            margin-bottom: 5px; font-size: 17px;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .member-information p { margin-bottom: 4px; color: #777; font-size: 13px; }
        .member-role {
            display: inline-block; padding: 5px 9px; margin-top: 4px;
            background: #eeeeee; color: #555; border-radius: 15px;
            font-size: 12px; font-weight: bold;
        }
        .leader-role { background: black; color: white; }

        .detail-item { margin-bottom: 20px; }
        .detail-item:last-child { margin-bottom: 0; }
        .detail-item h3 { margin-bottom: 7px; color: #555; font-size: 15px; }
        .detail-item p { color: #222; font-size: 16px; line-height: 1.5; }

        .task-list { display: flex; flex-direction: column; }
        .task-item {
            padding: 17px 0; border-bottom: 1px solid #eeeeee;
            display: flex; justify-content: space-between;
            align-items: center; gap: 20px;
        }
        .task-item:last-child { border-bottom: none; }
        .task-information { flex: 1; min-width: 0; }
        .task-information h3 { margin-bottom: 6px; font-size: 17px; }
        .task-information p { margin-bottom: 5px; color: #777; font-size: 14px; }
        .task-status {
            padding: 7px 12px; border-radius: 20px;
            font-size: 13px; font-weight: bold; white-space: nowrap;
        }
        .status-completed { background: #d9f5df; color: #176b2c; }
        .status-progress  { background: #fff1c2; color: #765900; }
        .status-pending   { background: #eeeeee; color: #555; }

        .activity-item {
            padding: 15px 0; border-bottom: 1px solid #eeeeee;
            display: flex; gap: 15px;
        }
        .activity-item:last-child { border-bottom: none; }
        .activity-dot {
            width: 13px; height: 13px; margin-top: 5px; flex-shrink: 0;
            background: black; border-radius: 50%;
        }
        .activity-information h3 { margin-bottom: 5px; font-size: 15px; }
        .activity-information p { color: #777; font-size: 13px; line-height: 1.5; }

        .muted { color: #777; font-size: 14px; }

        @media (max-width: 1000px) {
            .team-info-grid { grid-template-columns: repeat(2, 1fr); }
            .info-grid { grid-template-columns: repeat(2, 1fr); }
            .information-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 700px) {
            .navbar { padding: 15px; }
            .logo-area img { width: 55px; height: 55px; }
            .logo-area span { font-size: 26px; }
            .calendar-link { right: 44px; width: 38px; height: 38px; }
            .calendar-link img { width: 22px; height: 22px; }
            .bell-link { width: 38px; height: 38px; }
            .bell-link img { width: 22px; height: 22px; }
            .bell-preview { width: calc(100vw - 40px); right: -8px; }
            .function-menu { flex-direction: column; gap: 12px; }
            .main-content { width: 94%; margin: 25px auto; }
            .page-heading h1 { font-size: 28px; }

            .group-switcher { flex-direction: column; align-items: stretch; }
            .group-switcher select { min-width: 100%; }

            .team-header { flex-direction: column; }
            .team-topic-summary { flex-direction: column; align-items: flex-start; }
            .team-info-grid,
            .info-grid,
            .member-list { grid-template-columns: 1fr; }
            .task-item { align-items: flex-start; flex-direction: column; }
        }

        /* ---------- Deadline extension ---------- */
        .extension-box {
            margin-top: 18px;
            border: 1px solid #e6e8eb;
            border-radius: 10px;
            padding: 16px 18px;
            background: #fafbfc;
        }
        .extension-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 6px;
        }
        .extension-head h3 { font-size: 14px; }
        .extension-pending {
            font-size: 11px;
            font-weight: 600;
            color: #9a6a13;
            background: #fdf3e2;
            padding: 3px 9px;
            border-radius: 999px;
        }
        .extension-note {
            font-size: 12px;
            color: #6b6f78;
            line-height: 1.5;
            margin-bottom: 10px;
        }
        .extension-form {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 10px;
        }
        .extension-form label {
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: 11px;
            color: #6b6f78;
        }
        .extension-form input {
            padding: 7px 9px;
            border: 1px solid #dfe2e6;
            border-radius: 6px;
            font-size: 12px;
            min-width: 190px;
        }
        .extension-form button {
            padding: 8px 14px;
            border: none;
            border-radius: 7px;
            background: #175196;
            color: #fff;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .team-flash {
            margin: 10px 0 18px;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 12.5px;
        }
        .team-flash.success {
            background: #e8f6ee;
            border: 1px solid #bfe4cd;
            color: #256b3f;
        }
        .team-flash.error {
            background: #fdecec;
            border: 1px solid #f5c2c2;
            color: #a61b1b;
        }

        /* ===== Topic Modal ===== */
        .topic-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .topic-modal-overlay.active { display: flex; }
        .topic-modal {
            background: white;
            border-radius: 14px;
            width: 100%;
            max-width: 900px;
            height: 85vh;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.25);
            overflow: hidden;
            animation: topicFadeIn 0.2s ease;
        }
        @keyframes topicFadeIn {
            from { opacity: 0; transform: translateY(-12px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .topic-modal-header {
            padding: 16px 22px;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-shrink: 0;
        }
        .topic-modal-header h3 {
            margin: 0;
            font-size: 18px;
            color: #222;
        }
        .topic-modal-close {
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
            flex-shrink: 0;
        }
        .topic-modal-close:hover {
            background: #c62828;
            color: white;
            border-color: #c62828;
        }
        .topic-modal-body {
            flex: 1;
            min-height: 0;
            background: #f5f5f5;
        }
        .topic-modal-body iframe {
            width: 100%;
            height: 100%;
            border: none;
            display: block;
        }

        @media (max-width: 700px) {
            .topic-modal { height: 92vh; max-height: 92vh; }
            .topic-modal-header { padding: 12px 16px; }
            .topic-modal-header h3 { font-size: 16px; }
        }
        /* Team task Gantt chart */
        .gantt-section { padding: 28px; margin-bottom: 25px; background: #fff; border-radius: 15px; border-left: 6px solid #245889; box-shadow: 0 3px 12px rgba(0,0,0,.1); }
        .gantt-section h2 { font-size: 23px; padding-bottom: 15px; margin-bottom: 12px; border-bottom: 2px solid #eee; }
        .gantt-note { color: #666; font-size: 13px; line-height: 1.6; margin-bottom: 18px; }
        .gantt-legend { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; font-size: 12px; color: #555; }
        .gantt-key { display: inline-flex; align-items: center; gap: 6px; }
        .gantt-swatch { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
        .gantt-scroll { overflow-x: auto; border: 1px solid #e5e7eb; border-radius: 10px; }
        .gantt-board { min-width: 740px; }
        .gantt-row { display: grid; grid-template-columns: 230px minmax(0,1fr); border-bottom: 1px solid #eee; min-height: 58px; }
        .gantt-row:last-child { border-bottom: 0; }
        .gantt-label { padding: 11px 14px; border-right: 1px solid #e5e7eb; min-width: 0; }
        .gantt-label strong { display: block; font-size: 13px; overflow-wrap: anywhere; }
        .gantt-label small { display: block; margin-top: 5px; font-size: 11px; color: #777; }
        .gantt-track { position: relative; background: repeating-linear-gradient(to right, #fff 0, #fff calc(12.5% - 1px), #edf0f4 calc(12.5% - 1px), #edf0f4 12.5%); }
        .gantt-header .gantt-label, .gantt-header .gantt-track { background-color: #f7f9fc; font-weight: bold; }
        .gantt-header { min-height: 43px; }
        .gantt-tick { position: absolute; top: 13px; transform: translateX(-50%); font-size: 10px; color: #555; white-space: nowrap; }
        .gantt-tick:first-child { transform: none; }
        .gantt-tick:last-child { transform: translateX(-100%); }
        .gantt-bar { position: absolute; top: 19px; height: 20px; border-radius: 5px; min-width: 5px; opacity: .9; }
        .gantt-bar.completed { background: #259653; }
        .gantt-bar.in-progress { background: #e5a500; }
        .gantt-bar.pending { background: #6287b7; }
        .gantt-due { position: absolute; top: 14px; height: 30px; width: 2px; background: #25364d; }
        .gantt-unscheduled { padding: 19px 12px; color: #777; font-size: 12px; }
        .gantt-today { position: absolute; top: 0; bottom: 0; border-left: 2px dashed #d93025; z-index: 2; pointer-events: none; }
        @media(max-width:700px) { .gantt-section { padding: 18px; } }

        /* Header actions: Calendar, Notifications, Log Out */
        .calendar-link { right: 104px; }
        .bell-wrap { right: 52px; }
        .logout-icon-link {
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            padding: 4px;
            border-radius: 50%;
            text-decoration: none;
        }
        .logout-icon-link img {
            display: block;
            width: 40px;
            height: 40px;
            max-width: none;
            object-fit: contain;
        }
        .logout-icon-link:hover { background: rgba(255,255,255,.15); }
        .logout-icon-link:focus-visible { outline: 2px solid white; outline-offset: 2px; }
        @media (max-width: 700px) {
            .calendar-link { right: 88px; }
            .bell-wrap { right: 44px; }
            .logout-icon-link { width: 40px; height: 40px; }
            .logout-icon-link img { width: 34px; height: 34px; }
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


        /* Keep index sidebar single-column; avoid inherited horizontal navigation rules. */
        .teacher-style-sidebar nav.sidebar-menu { display:flex; flex-direction:column; flex-wrap:nowrap; align-items:stretch; justify-content:flex-start; gap:0; width:100%; flex:1 1 auto; min-height:0; overflow-y:auto; overflow-x:hidden; padding:12px 0; }
        .teacher-style-sidebar nav.sidebar-menu > a { display:block; flex:0 0 auto; margin:2px 10px; padding:12px 16px; border:0; border-radius:8px; text-align:left; white-space:nowrap; font-size:14px; color:#aeb4bf; }
        .teacher-style-sidebar nav.sidebar-menu > a.active { background:#2a2f3a; color:white; font-weight:bold; }
        .teacher-style-sidebar .sidebar-user { color:white; }
        .teacher-style-sidebar .sidebar-footer { flex:0 0 auto; }
        /* The original content uses .main-content. Offset it to the right of the sidebar. */
        main.main-content { width:calc(100% - 220px); max-width:none; margin:32px 0 40px 220px; padding:0 38px; }
        main.main-content > * { max-width:1250px; margin-left:auto; margin-right:auto; }
        @media(max-width:900px) { main.main-content { width:100%; margin-left:0; padding:0 24px; } }
        @media(max-width:600px) { main.main-content { padding:0 14px; } }

        /* FIX: constrain calendar icon and all topbar actions to their intended sizes. */
        .student-teacher-topbar .topbar-actions { display:flex; align-items:center; gap:10px; }
        .student-teacher-topbar .topbar-actions > .calendar-page-link,
        .student-teacher-topbar .topbar-actions > .bell-wrap,
        .student-teacher-topbar .topbar-actions > .topbar-logout {
            position:relative; top:auto; right:auto; left:auto; bottom:auto;
            transform:none; width:44px; height:44px; flex:0 0 44px;
            padding:0; margin:0; display:flex; align-items:center; justify-content:center;
            border-radius:50%; background:transparent;
        }
        .student-teacher-topbar .topbar-actions > .calendar-page-link img,
        .student-teacher-topbar .topbar-actions .bell-link img,
        .student-teacher-topbar .topbar-actions > .topbar-logout img {
            display:block; width:28px; height:28px; max-width:28px; max-height:28px;
            object-fit:contain; border:0; border-radius:0; background:transparent;
        }
        .student-teacher-topbar .topbar-actions > .topbar-logout img { width:40px; height:40px; max-width:40px; max-height:40px; }
        .student-teacher-topbar .topbar-actions .bell-link { width:44px; height:44px; }
        @media(max-width:600px) {
            .student-teacher-topbar .topbar-actions { gap:2px; }
            .student-teacher-topbar .topbar-actions > .calendar-page-link,
            .student-teacher-topbar .topbar-actions > .bell-wrap,
            .student-teacher-topbar .topbar-actions > .topbar-logout { width:34px; height:34px; flex-basis:34px; }
            .student-teacher-topbar .topbar-actions > .calendar-page-link img,
            .student-teacher-topbar .topbar-actions .bell-link img { width:23px; height:23px; max-width:23px; max-height:23px; }
            .student-teacher-topbar .topbar-actions > .topbar-logout img { width:30px; height:30px; max-width:30px; max-height:30px; }
            .student-teacher-topbar .topbar-actions .bell-link { width:34px; height:34px; }
        }
    </style>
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
        <a class="active" href="my_team.php">My Team</a>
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
        <h1>My Team &amp; Project</h1>

        <?php
        $teamMsg = '';
        $teamMsgType = 'success';
        if (isset($_GET['msg'])) {
            if ($_GET['msg'] === 'extension_requested') {
                $teamMsg = 'Extension request sent to your supervisor.';
            } elseif ($_GET['msg'] === 'extension_pending') {
                $teamMsg = 'You already have a pending extension request for this project.';
                $teamMsgType = 'error';
            } elseif ($_GET['msg'] === 'extension_error') {
                $teamMsg = 'The extension request could not be submitted. Check the new deadline and try again.';
                $teamMsgType = 'error';
            }
        }
        ?>
        <?php if ($teamMsg !== ''): ?>
            <div class="team-flash <?= $teamMsgType ?>"><?= htmlspecialchars($teamMsg) ?></div>
        <?php endif; ?>
        <p>
            View your team information, project details, members, current
            progress, assigned tasks and recent team activities — all in
            one page.
        </p>
    </section>

    <?php if (count($myGroups) === 0): ?>

        <div class="empty-state">
            <div class="empty-icon">+</div>

            <?php if ($pendingGroupCount > 0): ?>

                <h2>Your team has not been submitted yet</h2>
                <p>
                    You have a team, but it has not been sent to your
                    supervisor. Once the group creator sends it to the
                    supervisor, your team will appear here automatically.
                    Go to <strong>Create Group</strong> to manage your
                    team and submit it.
                </p>
                <a href="student_create_group.php" class="create-group-btn">
                    Manage My Group
                </a>

            <?php else: ?>

                <h2>You are not in any group yet</h2>
                <p>
                    You haven't joined or created a group for this course.
                    Create a new group to start your final year project,
                    invite classmates and submit to your supervisor.
                </p>
                <a href="student_create_group.php" class="create-group-btn">
                    Create Group
                </a>

            <?php endif; ?>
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
                window.location.href = 'my_team.php?group_id=' + groupId;
            }
        </script>
    <?php endif; ?>

        <section class="team-overview">
            <div class="team-header">
                <div class="team-title">
                    <h2><?php echo htmlspecialchars($myGroup['group_name']); ?></h2>
                    <p>
                        <?php echo htmlspecialchars($myGroup['project_name'] ?: '—'); ?>
                        <?php if (!empty($myGroup['project_description'])): ?>
                            · <?php echo htmlspecialchars($myGroup['project_description']); ?>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <div class="team-info-grid">
                <div class="team-info-card">
                    <h3>Project</h3>
                    <p><?php echo htmlspecialchars($myGroup['project_name'] ?: '—'); ?></p>
                </div>
                <div class="team-info-card">
                    <h3>Team Leader</h3>
                    <p>
                        <?php
                        $leaderName = '—';
                        foreach ($groupMembers as $m) {
                            if ((int)$m['student_id'] === (int)$myGroup['leader_id']) {
                                $leaderName = $m['name'];
                                break;
                            }
                        }
                        echo htmlspecialchars($leaderName);
                        ?>
                    </p>
                </div>
                <div class="team-info-card">
                    <h3>Team Members</h3>
                    <p><?php echo count($groupMembers); ?> Members</p>
                </div>
                <div class="team-info-card">
                    <h3>Supervisor</h3>
                    <p><?php echo htmlspecialchars($myGroup['supervisor_name'] ?: '—'); ?></p>
                </div>
            </div>

            <div class="team-topic-summary">
                <div>
                    <h3><?= $myGroup['topic_mode'] === 'Self' ? 'Project Title' : 'Team Topic' ?></h3>
                    <?php if ($myGroup['topic_mode'] === 'Fixed' && $fixedTeamTopic): ?>
                        <p><?= htmlspecialchars($fixedTeamTopic['title']) ?> · Teacher assigned</p>
                    <?php elseif ($teamTopic): ?>
                        <p>
                            <?= htmlspecialchars($teamTopic['topic_title']) ?> ·
                            <?= htmlspecialchars(topicProposalStatusLabel($teamTopic['status'])) ?> ·
                            Version <?= (int) $teamTopic['version'] ?>
                        </p>
                    <?php else: ?>
                        <p><?= htmlspecialchars(topicModeLabel($myGroup['topic_mode'])) ?> · No topic submitted yet</p>
                    <?php endif; ?>
                </div>
                <button type="button"
                        class="team-topic-link"
                        onclick="openTopicModal(<?= (int) $myGroup['group_id'] ?>)">
                    <?= $myGroup['topic_mode'] === 'Self' ? 'Open Project Title' : 'Open Topic' ?>
                </button>
            </div>

            <div class="team-progress">
                <div class="progress-heading">
                    <strong>Overall Team Progress</strong>
                    <span><?php echo $progress['pct']; ?>%</span>
                </div>
                <div class="progress-bar">
                    <div class="progress-value" style="width: <?php echo $progress['pct']; ?>%;"></div>
                </div>
                <p class="progress-note">
                    <?php echo $progress['done']; ?> out of <?php echo $progress['total']; ?> team tasks have been completed.
                </p>
            </div>
        </section>

        <section class="project-section">
            <h2>Project Details</h2>

            <div class="info-grid">
                <div class="info-box">
                    <h3>Project ID</h3>
                    <p>PRJ-<?php echo str_pad((int)$myGroup['project_id'], 4, '0', STR_PAD_LEFT); ?></p>
                </div>
                <div class="info-box">
                    <h3>Course</h3>
                    <p>
                        <?php
                        echo htmlspecialchars(
                                !empty($myGroup['course_code'])
                                        ? $myGroup['course_code'] . ' - ' . $myGroup['course_name']
                                        : '—'
                        );
                        ?>
                    </p>
                </div>
                <div class="info-box">
                    <h3>Supervisor</h3>
                    <p><?php echo htmlspecialchars($myGroup['supervisor_name'] ?: '—'); ?></p>
                </div>
                <div class="info-box">
                    <h3>Start Date</h3>
                    <p><?php echo $myGroup['period_start'] ? date('d M Y', strtotime($myGroup['period_start'])) : '—'; ?></p>
                </div>
                <div class="info-box">
                    <h3>Deadline</h3>
                    <p><?php echo $myGroup['period_end'] ? date('d M Y', strtotime($myGroup['period_end'])) : '—'; ?></p>
                </div>
                <div class="info-box">
                    <h3>Members</h3>
                    <p><?php echo count($groupMembers); ?> Students</p>
                </div>
            </div>

            <?php if (!empty($myGroup['project_description'])): ?>
                <p class="project-description">
                    <?php echo htmlspecialchars($myGroup['project_description']); ?>
                </p>
            <?php endif; ?>

            <?php if (!empty($myGroup['allow_extension'])): ?>
                <div class="extension-box">
                    <div class="extension-head">
                        <h3>Deadline Extension</h3>
                        <?php if ($pendingExtension): ?>
                            <span class="extension-pending">
                                Pending · requested for <?= date('d M Y', strtotime($pendingExtension['requested_end'])) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if ($pendingExtension): ?>
                        <p class="extension-note">
                            Your request has been sent to the supervisor and is waiting for review.
                        </p>
                    <?php else: ?>
                        <p class="extension-note">
                            If your team needs more time, request a new deadline. The supervisor must approve it.
                        </p>
                        <form method="post" action="project_extension_request.php" class="extension-form">
                            <input type="hidden" name="projectId" value="<?= (int) $myGroup['project_id'] ?>">
                            <input type="hidden" name="groupId" value="<?= (int) $myGroup['group_id'] ?>">

                            <label>
                                New deadline
                                <input type="date" name="requestedEnd" required
                                       min="<?= $myGroup['period_end'] ? date('Y-m-d', strtotime($myGroup['period_end'] . ' +1 day')) : date('Y-m-d', strtotime('+1 day')) ?>">
                            </label>
                            <label>
                                Reason
                                <input type="text" name="reason" maxlength="300" placeholder="Why do you need more time?">
                            </label>
                            <button type="submit">Request Extension</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="information-grid">

            <div class="content-box">
                <h2>Team Members</h2>

                <?php if (count($groupMembers) === 0): ?>
                    <p class="muted">No members yet.</p>
                <?php endif; ?>

                <div class="member-list">
                    <?php foreach ($groupMembers as $m): ?>
                        <div class="member-card">
                            <div class="member-avatar">
                                <?php echo htmlspecialchars(initials($m['name'])); ?>
                            </div>
                            <div class="member-information">
                                <h3><?php echo htmlspecialchars($m['name']); ?></h3>
                                <p>Student ID: <?php echo htmlspecialchars($m['student_number']); ?></p>
                                <?php if ($m['role'] === 'leader'): ?>
                                    <span class="member-role leader-role">Team Leader</span>
                                <?php else: ?>
                                    <span class="member-role">Team Member</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="content-box">
                <h2>Team Details</h2>

                <div class="detail-item">
                    <h3>Team Created</h3>
                    <p><?php echo $myGroup['created_at'] ? date('d M Y', strtotime($myGroup['created_at'])) : '—'; ?></p>
                </div>

                <div class="detail-item">
                    <h3>Leader Election</h3>
                    <p>
                        <?php
                        if (!empty($myGroup['leader_id'])) {
                            echo 'Completed';
                        } else {
                            echo 'In Progress';
                        }
                        ?>
                    </p>
                </div>

                <div class="detail-item">
                    <h3>Formed At</h3>
                    <p><?php echo $myGroup['formed_at'] ? date('d M Y H:i', strtotime($myGroup['formed_at'])) : '—'; ?></p>
                </div>
            </div>

        </section>

    <?php
    // The tasks query provides due_date but no start_date. Use the project start
    // as a clearly labelled planning baseline, not as an actual task start.
    $ganttStart = !empty($myGroup['period_start']) ? strtotime(substr($myGroup['period_start'], 0, 10)) : false;
    $ganttEnd = !empty($myGroup['period_end']) ? strtotime(substr($myGroup['period_end'], 0, 10)) : false;
    $ganttDues = array();
    foreach ($tasks as $gt) {
        if (!empty($gt['due_date'])) {
            $gd = strtotime(substr($gt['due_date'], 0, 10));
            if ($gd !== false) $ganttDues[] = $gd;
        }
    }
    if ($ganttStart === false && count($ganttDues)) $ganttStart = min($ganttDues);
    if ($ganttEnd === false && count($ganttDues)) $ganttEnd = max($ganttDues);
    if ($ganttStart !== false && count($ganttDues)) $ganttStart = min($ganttStart, min($ganttDues));
    if ($ganttEnd !== false && count($ganttDues)) $ganttEnd = max($ganttEnd, max($ganttDues));
    if ($ganttStart !== false && $ganttEnd === false) $ganttEnd = $ganttStart;
    if ($ganttEnd !== false && $ganttStart === false) $ganttStart = $ganttEnd;
    $ganttSpan = ($ganttStart !== false && $ganttEnd !== false) ? max(86400, $ganttEnd - $ganttStart) : 86400;
    $ganttToday = strtotime(date('Y-m-d'));
    ?>
        <section class="gantt-section" aria-labelledby="ganttTitle">
            <h2 id="ganttTitle">Team Gantt Chart</h2>
            <p class="gantt-note">Task schedule by deadline. Bars run from the project start date to each task's deadline as a planning reference, not the actual task start date. The dark marker shows the deadline.</p>
            <div class="gantt-legend">
                <span class="gantt-key"><i class="gantt-swatch" style="background:#259653"></i>Completed</span>
                <span class="gantt-key"><i class="gantt-swatch" style="background:#e5a500"></i>In Progress</span>
                <span class="gantt-key"><i class="gantt-swatch" style="background:#6287b7"></i>Pending</span>
                <span class="gantt-key"><i class="gantt-swatch" style="background:#d93025"></i>Today (dashed line)</span>
            </div>
            <?php if (count($tasks) === 0): ?>
                <p class="muted">No tasks assigned yet.</p>
            <?php elseif ($ganttStart === false): ?>
                <p class="muted">Add a project date or task deadline to display the timeline.</p>
            <?php else: ?>
                <div class="gantt-scroll" role="region" aria-label="Task timeline" tabindex="0">
                    <div class="gantt-board">
                        <div class="gantt-row gantt-header">
                            <div class="gantt-label">Task / Assignee</div>
                            <div class="gantt-track">
                                <?php for ($i = 0; $i <= 8; $i++):
                                    $tick = $ganttStart + (int) round($ganttSpan * $i / 8);
                                    ?>
                                    <span class="gantt-tick" style="left: <?= $i * 12.5 ?>% "><?= htmlspecialchars(date('d M Y', $tick)) ?></span>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <?php foreach ($tasks as $gt):
                            $due = !empty($gt['due_date']) ? strtotime(substr($gt['due_date'], 0, 10)) : false;
                            $statusClass = $gt['status'] === 'Completed' ? 'completed' : ($gt['status'] === 'In Progress' ? 'in-progress' : 'pending');
                            $duePct = $due !== false ? max(0, min(100, ($due - $ganttStart) / $ganttSpan * 100)) : 0;
                            ?>
                            <div class="gantt-row">
                                <div class="gantt-label">
                                    <strong><?= htmlspecialchars($gt['title']) ?></strong>
                                    <small><?= htmlspecialchars($gt['owner_name'] ?: 'Unassigned') ?> · <?= htmlspecialchars($gt['status']) ?></small>
                                </div>
                                <div class="gantt-track">
                                    <?php if ($ganttToday >= $ganttStart && $ganttToday <= $ganttStart + $ganttSpan): ?>
                                        <span class="gantt-today" style="left: <?= ($ganttToday - $ganttStart) / $ganttSpan * 100 ?>%"></span>
                                    <?php endif; ?>
                                    <?php if ($due !== false): ?>
                                        <span class="gantt-bar <?= $statusClass ?>" style="left:0;width:<?= $duePct ?>%" title="<?= htmlspecialchars($gt['title'] . ' | Deadline: ' . date('d M Y', $due) . ' | ' . $gt['status'], ENT_QUOTES) ?>"></span>
                                        <span class="gantt-due" style="left:<?= $duePct ?>%" title="Deadline: <?= date('d M Y', $due) ?>"></span>
                                    <?php else: ?>
                                        <span class="gantt-unscheduled">No deadline set</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
        <section class="information-grid">

            <div class="content-box">
                <h2>Team Tasks</h2>

                <?php if (count($tasks) === 0): ?>
                    <p class="muted">No tasks assigned yet.</p>
                <?php endif; ?>

                <div class="task-list">
                    <?php foreach ($tasks as $t): ?>
                        <?php
                        if ($t['status'] === 'Completed')      { $cls = 'status-completed'; }
                        elseif ($t['status'] === 'In Progress') { $cls = 'status-progress'; }
                        else                                     { $cls = 'status-pending'; }
                        ?>
                        <div class="task-item">
                            <div class="task-information">
                                <h3><?php echo htmlspecialchars($t['title']); ?></h3>
                                <p>Deadline: <?php echo $t['due_date'] ? date('d M Y', strtotime($t['due_date'])) : '—'; ?></p>
                                <p>Assigned to: <?php echo htmlspecialchars($t['owner_name'] ?: '—'); ?></p>
                            </div>
                            <span class="task-status <?php echo $cls; ?>">
                                <?php echo htmlspecialchars($t['status']); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="content-box">
                <h2>Recent Activity</h2>

                <?php if (count($activities) === 0): ?>
                    <p class="muted">No activity yet.</p>
                <?php endif; ?>

                <?php foreach ($activities as $a): ?>
                    <div class="activity-item">
                        <div class="activity-dot"></div>
                        <div class="activity-information">
                            <h3>
                                <?php if (!empty($a['actor_name'])): ?>
                                    <?php echo htmlspecialchars($a['actor_name']); ?>
                                <?php else: ?>
                                    System
                                <?php endif; ?>
                            </h3>
                            <p>
                                <?php echo htmlspecialchars($a['detail']); ?>
                                <br>
                                <span class="muted"><?php echo timeAgo($a['created_at']); ?></span>
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        </section>

    <?php endif; ?>

</main>

<!-- Topic Modal (iframe) -->
<div class="topic-modal-overlay" id="topicModal" aria-hidden="true">
    <div class="topic-modal" role="dialog" aria-modal="true" aria-labelledby="topicModalTitle">
        <div class="topic-modal-header">
            <h3 id="topicModalTitle">Team Topic</h3>
            <button type="button" class="topic-modal-close" id="topicModalClose" aria-label="Close">✕</button>
        </div>
        <div class="topic-modal-body">
            <iframe id="topicModalIframe" src="about:blank" title="Team Topic"></iframe>
        </div>
    </div>
</div>

<script>
    (function () {
        var modal  = document.getElementById('topicModal');
        var iframe = document.getElementById('topicModalIframe');
        var close  = document.getElementById('topicModalClose');
        if (!modal || !iframe) return;

        window.openTopicModal = function (groupId) {
            iframe.src = 'student_topic.php?group_id=' + encodeURIComponent(groupId) + '&embed=1';
            modal.classList.add('active');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        };

        window.closeTopicModal = function () {
            modal.classList.remove('active');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            setTimeout(function () {
                iframe.src = 'about:blank';
            }, 200);
        };

        if (close) {
            close.addEventListener('click', window.closeTopicModal);
        }

        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                window.closeTopicModal();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('active')) {
                window.closeTopicModal();
            }
        });
    })();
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