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

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: Arial, sans-serif; }
        body { min-height: 100vh; background: #f5f5f5; color: #222; }

        .navbar {
            width: 100%; padding: 15px 30px; background: black;
            display: flex; flex-direction: column; align-items: center; gap: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.2);
        }
        .navbar-top {
            position: relative; width: 100%; min-height: 65px;
            display: flex; justify-content: center; align-items: center;
        }
        .logo-area { display: flex; justify-content: center; align-items: center; gap: 12px; }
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
        .calendar-link img {
            width: 28px;
            height: 28px;
            object-fit: contain;
            display: block;
        }
        .bell-wrap {
            position: absolute;
            right: 0; top: 50%;
            transform: translateY(-50%);
            z-index: 100;
        }
        .bell-link {
            position: relative;
            display: flex; align-items: center; justify-content: center;
            width: 44px; height: 44px; border-radius: 50%;
            transition: background 0.3s;
            text-decoration: none;
        }
        .bell-link:hover { background: rgba(255, 255, 255, 0.15); }
        .bell-link img { width: 28px; height: 28px; object-fit: contain; display: block; }
        .bell-badge {
            position: absolute; top: 2px; right: 2px;
            min-width: 18px; height: 18px; padding: 0 5px;
            background: #d93025; color: white; border-radius: 9px;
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
            width: 100%; display: flex; justify-content: center; align-items: center;
            flex-wrap: wrap; gap: 22px;
        }
        .nav-link { color: white; font-size: 15px; text-decoration: none; padding: 6px 2px; transition: color 0.3s; }
        .nav-link:hover { color: #bbbbbb; }
        .nav-link.active { color: white; font-weight: bold; border-bottom: 2px solid white; }
        .logout-link { color: #ff8888; }
        .logout-link:hover { color: #ff4444; }

        .main-content { width: 90%; max-width: 1250px; margin: 40px auto; }

        .page-heading {
            padding: 30px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            display: flex; justify-content: space-between; align-items: center;
            gap: 20px; flex-wrap: wrap;
        }
        .page-heading h1 { margin-bottom: 10px; font-size: 35px; }
        .page-heading p { color: #666; font-size: 17px; line-height: 1.6; }

        .export-btn {
            min-width: 160px; height: 48px; padding: 0 20px;
            background: black; color: white;
            border: 2px solid black; border-radius: 9px;
            font-size: 15px; font-weight: bold;
            cursor: pointer; transition: 0.3s;
        }
        .export-btn:hover { background: #333; }

        .summary-grid {
            display: grid; grid-template-columns: repeat(4, 1fr);
            gap: 20px; margin-bottom: 25px;
        }
        .summary-card {
            min-height: 145px; padding: 24px;
            background: white; border-left: 5px solid black;
            border-radius: 15px; box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .summary-card:hover { transform: translateY(-5px); box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15); }
        .summary-card h2 { margin-bottom: 15px; color: #666; font-size: 16px; }
        .summary-number { color: black; font-size: 36px; font-weight: bold; }
        .summary-description { margin-top: 7px; color: #777; font-size: 13px; }

        .content-box {
            padding: 28px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .content-box h2 {
            padding-bottom: 15px; margin-bottom: 22px;
            border-bottom: 2px solid #eeeeee; font-size: 23px;
        }

        .chart-wrapper {
            display: flex; align-items: center; justify-content: center;
            gap: 50px; flex-wrap: wrap;
        }
        .pie-chart { width: 280px; height: 280px; flex-shrink: 0; }

        .chart-legend {
            display: flex; flex-direction: column; gap: 14px; min-width: 260px;
        }
        .legend-item {
            padding: 12px 14px;
            background: #fafafa; border: 1px solid #dddddd; border-radius: 10px;
            display: flex; align-items: center; gap: 12px;
        }
        .legend-color { width: 18px; height: 18px; border-radius: 4px; flex-shrink: 0; }
        .legend-info { flex: 1; }
        .legend-info h3 { font-size: 15px; margin-bottom: 3px; }
        .legend-info p { color: #777; font-size: 13px; }
        .legend-percent { font-size: 16px; font-weight: bold; white-space: nowrap; }

        .member-contrib { padding: 18px 0; border-bottom: 1px solid #eeeeee; }
        .member-contrib:last-child { border-bottom: none; }

        .member-header {
            margin-bottom: 10px;
            display: flex; justify-content: space-between; align-items: center; gap: 15px;
        }
        .member-left { display: flex; align-items: center; gap: 14px; }
        .member-avatar {
            width: 44px; height: 44px; flex-shrink: 0;
            color: white; border-radius: 50%;
            display: flex; justify-content: center; align-items: center;
            font-size: 15px; font-weight: bold;
        }
        .member-info h3 { font-size: 16px; margin-bottom: 4px; }
        .member-info p { color: #777; font-size: 13px; }
        .member-score { font-size: 22px; font-weight: bold; white-space: nowrap; }

        .contrib-bar {
            width: 100%; height: 14px;
            background: #dddddd; border-radius: 10px; overflow: hidden;
        }
        .contrib-value { height: 100%; border-radius: 10px; }

        .contrib-details {
            margin-top: 8px;
            display: flex; justify-content: space-between;
            color: #777; font-size: 12px;
            flex-wrap: wrap;
            gap: 6px 18px;
        }
        .contrib-details strong { color: #222; }

        .activity-item {
            padding: 15px 0; border-bottom: 1px solid #eeeeee;
            display: flex; gap: 14px;
        }
        .activity-item:last-child { border-bottom: none; }

        .activity-icon {
            width: 32px; height: 32px; flex-shrink: 0;
            background: black; color: white; border-radius: 50%;
            display: flex; justify-content: center; align-items: center;
            font-size: 14px; font-weight: bold;
        }

        .activity-content { flex: 1; }
        .activity-content h3 { margin-bottom: 5px; font-size: 15px; }
        .activity-content p { color: #777; font-size: 13px; line-height: 1.5; }
        .activity-time { font-size: 12px; color: #aaa; white-space: nowrap; }
        .activity-points {
            font-size: 13px; font-weight: bold;
            color: #176b2c; white-space: nowrap;
        }

        .info-note {
            padding: 18px;
            background: #f7f7f7; border-left: 5px solid black; border-radius: 8px;
            color: #666; font-size: 14px; line-height: 1.6;
        }

        .empty-state {
            padding: 60px 40px; background: white;
            border-radius: 15px; border-left: 6px solid black;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        .empty-state h2 { font-size: 24px; margin-bottom: 12px; }
        .empty-state p { color: #666; font-size: 15px; line-height: 1.6; max-width: 560px; margin: 0 auto 28px; }
        .empty-state .create-group-btn {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 200px; height: 50px; padding: 0 24px;
            background: black; color: white;
            border: 2px solid black; border-radius: 9px;
            font-size: 16px; font-weight: bold;
            text-decoration: none; cursor: pointer; transition: 0.3s;
        }
        .empty-state .create-group-btn:hover { background: #333; }

        .group-switcher {
            padding: 20px 24px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            border-left: 6px solid #245889;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
        }
        .group-switcher label { font-size: 15px; color: #333; font-weight: bold; }
        .group-switcher select {
            flex: 1; min-width: 260px; height: 45px; padding: 0 14px;
            background: white; color: #222;
            border: 2px solid #cccccc; border-radius: 8px;
            font-size: 14px; cursor: pointer; outline: none;
        }
        .group-switcher select:focus { border-color: black; }

        .muted { color: #777; font-size: 14px; }

        @media (max-width: 1000px) {
            .summary-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 650px) {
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
            .page-heading { flex-direction: column; align-items: flex-start; }
            .export-btn { width: 100%; }
            .summary-grid { grid-template-columns: 1fr; }
            .chart-wrapper { gap: 30px; }
            .pie-chart { width: 220px; height: 220px; }
            .chart-legend { min-width: 100%; }
            .group-switcher { flex-direction: column; align-items: stretch; }
            .group-switcher select { min-width: 100%; }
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


        /* Index navigation shell, isolated from the page's original components. */
        .teacher-style-sidebar { width:220px; min-width:220px; max-width:220px; overflow:hidden; }
        .teacher-style-sidebar nav.sidebar-menu {display:flex;flex-direction:column;flex-wrap:nowrap;align-items:stretch;justify-content:flex-start;gap:0;flex:1 1 auto;min-height:0;width:100%;overflow-y:auto;overflow-x:hidden;padding:12px 0;}
        .teacher-style-sidebar nav.sidebar-menu > a {display:block;flex:0 0 auto;width:calc(100% - 20px);margin:2px 10px;padding:12px 16px;border:0;border-radius:8px;text-align:left;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:14px;color:#aeb4bf;}
        .teacher-style-sidebar nav.sidebar-menu > a.active {background:#2a2f3a;color:#fff;font-weight:bold;}
        .teacher-style-sidebar .sidebar-footer {flex:0 0 auto;}
        .student-teacher-topbar .topbar-actions {display:flex;flex-direction:row;flex-wrap:nowrap;align-items:center;gap:10px;position:absolute;top:50%;right:28px;transform:translateY(-50%);}
        .student-teacher-topbar .topbar-actions > .calendar-page-link,
        .student-teacher-topbar .topbar-actions > .bell-wrap,
        .student-teacher-topbar .topbar-actions > .topbar-logout {position:relative;top:auto;right:auto;bottom:auto;left:auto;transform:none;width:44px;height:44px;flex:0 0 44px;padding:0;margin:0;display:flex;align-items:center;justify-content:center;border-radius:50%;background:transparent;}
        .student-teacher-topbar .topbar-actions .bell-link {width:44px;height:44px;display:flex;align-items:center;justify-content:center;}
        .student-teacher-topbar .topbar-actions > .calendar-page-link img,
        .student-teacher-topbar .topbar-actions .bell-link img {width:28px;height:28px;max-width:28px;max-height:28px;object-fit:contain;display:block;border:0;background:transparent;}
        .student-teacher-topbar .topbar-actions > .topbar-logout img {width:40px;height:40px;max-width:40px;max-height:40px;object-fit:contain;display:block;border:0;background:transparent;}
        .student-teacher-topbar .topbar-actions .bell-preview {position:absolute;top:calc(100% + 8px);right:0;left:auto;width:340px;max-width:calc(100vw - 20px);z-index:300;}
        .student-teacher-topbar .topbar-actions .bell-wrap:hover .bell-preview,
        .student-teacher-topbar .topbar-actions .bell-wrap:focus-within .bell-preview {opacity:1;visibility:visible;transform:translateY(0);}
        main.main-content, main.main {width:calc(100% - 220px);max-width:none;margin:32px 0 40px 220px;padding:0 38px;min-width:0;}
        main.main-content > *, main.main > * {max-width:1250px;margin-left:auto;margin-right:auto;}
        @media(min-width:901px){body.sidebar-collapsed main.main-content,body.sidebar-collapsed main.main{width:100%;margin-left:0;}}
        @media(max-width:900px){main.main-content,main.main{width:100%;margin-left:0;padding:0 24px;}}
        @media(max-width:600px){main.main-content,main.main{padding:0 14px;}.student-teacher-topbar .topbar-actions{right:8px;gap:2px;}.student-teacher-topbar .topbar-actions > .calendar-page-link,.student-teacher-topbar .topbar-actions > .bell-wrap,.student-teacher-topbar .topbar-actions > .topbar-logout,.student-teacher-topbar .topbar-actions .bell-link{width:34px;height:34px;flex-basis:34px;}.student-teacher-topbar .topbar-actions > .calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img{width:23px;height:23px;max-width:23px;max-height:23px;}.student-teacher-topbar .topbar-actions > .topbar-logout img{width:30px;height:30px;max-width:30px;max-height:30px;}}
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