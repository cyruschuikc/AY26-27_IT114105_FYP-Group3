<?php
session_start();

require_once __DIR__ . '/db.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];

// =========================================================
// 未讀數（鈴檔用）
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
// 系統提示（?msg=）
// =========================================================
$systemMsg = '';
$msgType   = '';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'accepted') {
        $systemMsg = 'Invitation accepted. You have joined the group.';
        $msgType   = 'success';
    } elseif ($_GET['msg'] === 'rejected') {
        $systemMsg = 'Invitation rejected.';
        $msgType   = 'error';
    } elseif ($_GET['msg'] === 'error') {
        $systemMsg = 'Something went wrong.';
        $msgType   = 'error';
    } elseif ($_GET['msg'] === 'crossclass') {
        $systemMsg = 'This team invitation is not available to students from your class.';
        $msgType   = 'error';
    }
}

// =========================================================
// Summary 卡片統計
// =========================================================
$totalNotifications = 0;
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM `notifications` WHERE user_id = ?");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$totalNotifications = (int) $rc['c'];
mysqli_stmt_close($stmt);

$taskNotifications = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c FROM `notifications`
    WHERE user_id = ? AND type = 'task'
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$taskNotifications = (int) $rc['c'];
mysqli_stmt_close($stmt);

$deadlineNotifications = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c FROM `notifications`
    WHERE user_id = ? AND type = 'system'
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$deadlineNotifications = (int) $rc['c'];
mysqli_stmt_close($stmt);

// =========================================================
// 通知列表（帶 filter）
// =========================================================
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

$sql = "
    SELECT id, type, title, message, link, is_read, created_at
    FROM `notifications`
    WHERE user_id = ?
";

switch ($filter) {
    case 'unread':
        $sql .= " AND is_read = 0";
        break;
    case 'tasks':
        $sql .= " AND type = 'task'";
        break;
    case 'project':
        $sql .= " AND type = 'project'";
        break;
    case 'team':
        $sql .= " AND type = 'team'";
        break;
    case 'files':
        $sql .= " AND type = 'file'";
        break;
    case 'all':
    default:
        break;
}

$sql .= " ORDER BY created_at DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);

$notifications = array();
while ($row = mysqli_fetch_assoc($rs)) {
    $notifications[] = $row;
}
mysqli_stmt_close($stmt);

// =========================================================
// 辅助函数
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

if (!function_exists('typeClass')) {
    function typeClass($type) {
        switch ($type) {
            case 'task':    return 'type-task';
            case 'team':    return 'type-team';
            case 'file':    return 'type-file';
            case 'project': return 'type-project';
            default:        return 'type-alert';
        }
    }
}

if (!function_exists('typeLabel')) {
    function typeLabel($type) {
        switch ($type) {
            case 'task':    return 'Task';
            case 'team':    return 'Team';
            case 'file':    return 'File';
            case 'project': return 'Project';
            default:        return 'System';
        }
    }
}

if (!function_exists('typeIcon')) {
    function typeIcon($type) {
        switch ($type) {
            case 'task':    return 'TASK';
            case 'team':    return 'TEAM';
            case 'file':    return 'FILE';
            case 'project': return 'PROJ';
            default:        return 'SYS';
        }
    }
}

if (!function_exists('extractInviteID')) {
    function extractInviteID($link) {
        if (empty($link)) return 0;
        $q = array();
        parse_str(parse_url($link, PHP_URL_QUERY), $q);
        return isset($q['id']) ? (int)$q['id'] : 0;
    }
}

// Name shown in the shared student sidebar.
$sidebarStudentName = 'Student';
$sidebarNameStmt = mysqli_prepare($conn, "SELECT username FROM `users` WHERE id=? LIMIT 1");
if ($sidebarNameStmt) {
    mysqli_stmt_bind_param($sidebarNameStmt, 'i', $userID);
    if (mysqli_stmt_execute($sidebarNameStmt)) {
        $sidebarNameRs = mysqli_stmt_get_result($sidebarNameStmt);
        $sidebarNameRow = mysqli_fetch_assoc($sidebarNameRs);
        if ($sidebarNameRow) $sidebarStudentName = $sidebarNameRow['username'];
    }
    mysqli_stmt_close($sidebarNameStmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | TeamBox</title>

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: Arial, sans-serif; }
        body { min-height: 100vh; background: #f5f5f5; color: #222; }

        .navbar {
            width: 100%; padding: 15px 30px; background: black;
            display: flex; flex-direction: column; gap: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.2);
        }
        .navbar-top {
            position: relative; width: 100%; min-height: 65px;
            display: flex; justify-content: center; align-items: center;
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
            width: 100%; display: flex; justify-content: center; align-items: center;
            flex-wrap: wrap; gap: 22px;
        }
        .nav-link { color: white; font-size: 15px; text-decoration: none; padding: 6px 2px; transition: color 0.3s; }
        .nav-link:hover { color: #bbbbbb; }
        .nav-link.active { color: white; font-weight: bold; border-bottom: 2px solid white; }
        .logout-link { color: #ff8888; }
        .logout-link:hover { color: #ff4444; }

        .main-content { width: 90%; max-width: 1200px; margin: 40px auto; }

        .page-heading {
            padding: 30px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .page-heading h1 { margin-bottom: 10px; font-size: 35px; }
        .page-heading p { color: #666; font-size: 17px; line-height: 1.6; }

        .alert {
            padding: 14px 18px; margin-bottom: 20px;
            border-radius: 8px; font-size: 14px;
            border-left: 4px solid;
        }
        .alert-success { background: #eaf7ee; color: #176b2c; border-color: #2e9d4d; }
        .alert-error   { background: #fdeeee; color: #a21b1b; border-color: #d32f2f; }

        .summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 25px; }
        .summary-card {
            min-height: 140px; padding: 24px;
            background: white; border-left: 5px solid black;
            border-radius: 15px; box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .summary-card:hover { transform: translateY(-5px); box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15); }
        .summary-card h2 { margin-bottom: 14px; color: #666; font-size: 16px; }
        .summary-number { font-size: 38px; font-weight: bold; }
        .summary-description { margin-top: 7px; color: #777; font-size: 13px; }

        .notification-section {
            padding: 28px; background: white; border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .section-header {
            padding-bottom: 18px; margin-bottom: 22px;
            border-bottom: 2px solid #eeeeee;
            display: flex; justify-content: space-between; align-items: center;
            gap: 20px;
        }
        .section-header h2 { font-size: 24px; }
        .header-actions { display: flex; align-items: center; gap: 10px; }

        .filter-select {
            min-width: 165px; height: 43px; padding: 0 12px;
            background: white; color: black;
            border: 2px solid #cccccc; border-radius: 8px;
            font-size: 14px; outline: none; cursor: pointer;
        }
        .filter-select:focus { border-color: black; }

        .mark-read-btn {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 155px; height: 43px; padding: 0 14px;
            background: white; color: black;
            border: 2px solid black; border-radius: 8px;
            font-size: 14px;
            text-decoration: none;
            cursor: pointer; transition: 0.3s;
        }
        .mark-read-btn:hover { background: black; color: white; }

        .notification-tabs { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 22px; }

        .tab-btn {
            min-width: 100px; height: 40px; padding: 0 14px;
            background: white; color: black;
            border: 1px solid #bbbbbb; border-radius: 20px;
            font-size: 14px;
            text-decoration: none;
            display: inline-flex; align-items: center; justify-content: center;
            transition: 0.3s;
        }
        .tab-btn:hover,
        .tab-btn.active {
            background: black; color: white; border-color: black;
        }

        .notification-list { display: flex; flex-direction: column; gap: 14px; }

        .notification-item {
            padding: 20px;
            background: #fafafa;
            border: 1px solid #dddddd;
            border-radius: 12px;

            display: grid;
            grid-template-columns: 54px 1fr auto;
            align-items: center;
            gap: 17px;

            transition: transform 0.3s, box-shadow 0.3s, background 0.4s, border-left 0.4s;
        }
        .notification-item:hover { transform: translateY(-2px); box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1); }
        .notification-item.unread { background: white; border-left: 6px solid black; }

        .notification-icon {
            width: 50px; height: 50px;
            background: black; color: white; border-radius: 50%;
            display: flex; justify-content: center; align-items: center;
            font-size: 13px; font-weight: bold;
        }
        .read-icon { background: #777777; }

        .notification-content h3 { margin-bottom: 7px; font-size: 17px; }
        .notification-content p { color: #666; font-size: 14px; line-height: 1.5; }
        .notification-time { display: block; margin-top: 8px; color: #888; font-size: 12px; }

        .notification-actions { display: flex; flex-direction: column; align-items: flex-end; gap: 9px; }

        .unread-dot {
            width: 11px; height: 11px;
            background: black; border-radius: 50%;
        }

        .notification-btn {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 130px; height: 38px; padding: 0 12px;
            background: white; color: black;
            border: 2px solid black; border-radius: 7px;
            font-size: 13px;
            text-decoration: none;
            cursor: pointer; transition: 0.3s;
        }
        .notification-btn:hover { background: black; color: white; }

        .notification-type {
            display: inline-block; padding: 5px 9px; margin-top: 9px;
            background: #eeeeee; color: #555; border-radius: 15px;
            font-size: 12px; font-weight: bold;
        }
        .type-task    { background: #fff1c2; color: #765900; }
        .type-team    { background: #e5f0ff; color: #245889; }
        .type-file    { background: #e9e1ff; color: #553192; }
        .type-project { background: #d9f5df; color: #176b2c; }
        .type-alert   { background: #ffe1e1; color: #a21b1b; }

        .muted { color: #777; font-size: 14px; }

        .notification-note {
            padding: 18px; margin-top: 22px;
            background: #f7f7f7; border-left: 5px solid black;
            border-radius: 8px;
            color: #666; font-size: 14px; line-height: 1.6;
        }

        /* Modal */
        .modal-overlay {
            position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.55);
            display: none; justify-content: center; align-items: center;
            padding: 20px; z-index: 1000; overflow-y: auto;
        }
        .modal-overlay.active { display: flex; }

        .modal-box {
            width: 100%; max-width: 480px;
            background: white; border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            animation: modalFadeIn 0.25s ease;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: translateY(-15px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .modal-header {
            padding: 22px 28px;
            border-bottom: 2px solid #eeeeee;
            display: flex; justify-content: space-between; align-items: center;
        }
        .modal-header h2 { font-size: 22px; }

        .modal-close {
            width: 38px; height: 38px;
            background: white; color: #555;
            border: 2px solid #cccccc; border-radius: 8px;
            font-size: 20px; font-weight: bold; cursor: pointer;
            display: flex; justify-content: center; align-items: center;
            transition: 0.3s;
        }
        .modal-close:hover { background: #c62828; color: white; border-color: #c62828; }

        .modal-body {
            padding: 28px;
            font-size: 15px;
            line-height: 1.6;
            color: #444;
        }
        .modal-body .muted { margin-top: 10px; color: #777; font-size: 14px; }

        .invite-details {
            margin-top: 16px;
            padding: 14px 16px;
            background: #f7f8fa;
            border-radius: 10px;
            border: 1px solid #e6e8eb;
        }

        .invite-detail-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 8px 0;
            font-size: 14px;
            border-bottom: 1px solid #eef0f3;
        }
        .invite-detail-row:last-child { border-bottom: none; }

        .invite-detail-label {
            color: #6b6f78;
            font-weight: 500;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .invite-detail-value {
            color: #2c2f36;
            font-weight: 600;
            text-align: right;
            word-break: break-word;
        }

        .modal-footer {
            padding: 20px 28px;
            border-top: 2px solid #eeeeee;
            display: flex; justify-content: flex-end; gap: 12px;
        }

        .modal-btn {
            min-width: 120px; height: 46px; padding: 0 18px;
            border-radius: 8px;
            font-size: 15px; font-weight: bold;
            cursor: pointer; transition: 0.3s;
        }
        .modal-btn-agree {
            background: black; color: white;
            border: 2px solid black;
        }
        .modal-btn-agree:hover { background: #333; }

        .modal-btn-reject {
            background: white; color: #c62828;
            border: 2px solid #c62828;
        }
        .modal-btn-reject:hover { background: #c62828; color: white; }

        @media (max-width: 950px) {
            .summary-grid { grid-template-columns: repeat(2, 1fr); }
            .section-header { align-items: flex-start; flex-direction: column; }
            .header-actions { width: 100%; }
            .filter-select, .mark-read-btn { flex: 1; }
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
            .summary-grid { grid-template-columns: 1fr; }
            .header-actions { align-items: stretch; flex-direction: column; }
            .filter-select, .mark-read-btn { width: 100%; }
            .notification-item { grid-template-columns: 48px 1fr; align-items: flex-start; }
            .notification-icon { width: 45px; height: 45px; }
            .notification-actions { grid-column: 1 / -1; align-items: stretch; }
            .notification-btn { width: 100%; }

            .modal-footer { flex-direction: column; }
            .modal-btn    { width: 100%; }
        }

        /* Top-right Calendar, Notifications and Logout */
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
        @media (max-width: 650px) {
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


        /* Student Index navigation: scoped styles to prevent old navbar rules interfering. */
        .teacher-style-sidebar {width:220px;min-width:220px;max-width:220px;overflow:hidden;}
        .teacher-style-sidebar nav.sidebar-menu {display:flex;flex-direction:column;flex-wrap:nowrap;align-items:stretch;justify-content:flex-start;gap:0;flex:1 1 auto;min-height:0;width:100%;overflow-y:auto;overflow-x:hidden;padding:12px 0;}
        .teacher-style-sidebar nav.sidebar-menu>a {display:block;flex:0 0 auto;width:calc(100% - 20px);margin:2px 10px;padding:12px 16px;border:0;border-radius:8px;text-align:left;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:14px;color:#aeb4bf;text-decoration:none;}
        .teacher-style-sidebar nav.sidebar-menu>a:hover {background:#1f232b;color:white;}
        .teacher-style-sidebar .sidebar-footer {flex:0 0 auto;}
        .student-teacher-topbar .topbar-actions {display:flex;flex-direction:row;flex-wrap:nowrap;align-items:center;gap:10px;position:absolute;top:50%;right:28px;transform:translateY(-50%);}
        .student-teacher-topbar .topbar-actions>.calendar-page-link,.student-teacher-topbar .topbar-actions>.bell-wrap,.student-teacher-topbar .topbar-actions>.topbar-logout {position:relative;top:auto;right:auto;bottom:auto;left:auto;transform:none;width:44px;height:44px;flex:0 0 44px;padding:0;margin:0;display:flex;align-items:center;justify-content:center;border-radius:50%;background:transparent;}
        .student-teacher-topbar .topbar-actions .bell-link {width:44px;height:44px;display:flex;align-items:center;justify-content:center;}
        .student-teacher-topbar .topbar-actions>.calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img {width:28px;height:28px;max-width:28px;max-height:28px;object-fit:contain;display:block;border:0;background:transparent;}
        .student-teacher-topbar .topbar-actions>.topbar-logout img {width:40px;height:40px;max-width:40px;max-height:40px;object-fit:contain;display:block;border:0;background:transparent;}
        .student-teacher-topbar .topbar-actions .bell-preview {position:absolute;top:calc(100% + 8px);right:0;left:auto;width:340px;max-width:calc(100vw - 20px);z-index:300;}
        .student-teacher-topbar .topbar-actions .bell-wrap:hover .bell-preview,.student-teacher-topbar .topbar-actions .bell-wrap:focus-within .bell-preview {opacity:1;visibility:visible;transform:translateY(0);}
        .student-teacher-topbar .topbar-actions .current-header-link {background:rgba(255,255,255,.12);border-radius:50%;}
        @media(min-width:901px){body.sidebar-collapsed main.page,body.sidebar-collapsed main.main-content{width:100%;margin-left:0;}}
        @media(max-width:900px){main.page,main.main-content{width:100%;margin-left:0;padding:0 24px;}}
        @media(max-width:600px){main.page,main.main-content{padding:0 14px;}.student-teacher-topbar .topbar-actions{right:8px;gap:2px;}.student-teacher-topbar .topbar-actions>.calendar-page-link,.student-teacher-topbar .topbar-actions>.bell-wrap,.student-teacher-topbar .topbar-actions>.topbar-logout,.student-teacher-topbar .topbar-actions .bell-link{width:34px;height:34px;flex-basis:34px;}.student-teacher-topbar .topbar-actions>.calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img{width:23px;height:23px;max-width:23px;max-height:23px;}.student-teacher-topbar .topbar-actions>.topbar-logout img{width:30px;height:30px;max-width:30px;max-height:30px;}}

        main.main-content {width:calc(100% - 220px);max-width:none;margin:32px 0 40px 220px;padding:0 38px;min-width:0;}
        main.main-content>* {max-width:1250px;margin-left:auto;margin-right:auto;}
        @media(max-width:900px){main.main-content{width:100%;margin-left:0;padding:0 24px;}}
        @media(max-width:600px){main.main-content{padding:0 14px;}}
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
            <a href="student_notifications.php" class="bell-link current-header-link" title="Notifications">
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
        <h1>Notifications</h1>
        <p>
            View your task reminders, project updates, team activities,
            file notifications and important deadline alerts.
        </p>
    </section>

    <?php if ($systemMsg !== ''): ?>
        <div class="alert <?php echo $msgType === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?php echo htmlspecialchars($systemMsg); ?>
        </div>
    <?php endif; ?>

    <section class="summary-grid">
        <div class="summary-card">
            <h2>All Notifications</h2>
            <p class="summary-number"><?php echo $totalNotifications; ?></p>
            <p class="summary-description">Total notifications received</p>
        </div>
        <div class="summary-card">
            <h2>Unread</h2>
            <p class="summary-number" id="summaryUnread"><?php echo $unreadNotifications; ?></p>
            <p class="summary-description">Notifications not yet read</p>
        </div>
        <div class="summary-card">
            <h2>Task Alerts</h2>
            <p class="summary-number"><?php echo $taskNotifications; ?></p>
            <p class="summary-description">Task assignments and reminders</p>
        </div>
        <div class="summary-card">
            <h2>System Alerts</h2>
            <p class="summary-number"><?php echo $deadlineNotifications; ?></p>
            <p class="summary-description">System and deadline alerts</p>
        </div>
    </section>

    <section class="notification-section">

        <div class="section-header">
            <h2>Recent Notifications</h2>

            <div class="header-actions">
                <form method="get" action="student_notifications.php" style="margin:0;">
                    <select name="filter" class="filter-select" onchange="this.form.submit()">
                        <option value="all"     <?php echo $filter==='all'     ? 'selected' : ''; ?>>All Notifications</option>
                        <option value="unread"  <?php echo $filter==='unread'  ? 'selected' : ''; ?>>Unread Only</option>
                        <option value="tasks"   <?php echo $filter==='tasks'   ? 'selected' : ''; ?>>Task Notifications</option>
                        <option value="project" <?php echo $filter==='project' ? 'selected' : ''; ?>>Project Updates</option>
                        <option value="team"    <?php echo $filter==='team'    ? 'selected' : ''; ?>>Team Activities</option>
                        <option value="files"   <?php echo $filter==='files'   ? 'selected' : ''; ?>>File Updates</option>
                    </select>
                </form>

                <a href="mark_all_read.php" class="mark-read-btn">Mark All as Read</a>
            </div>
        </div>

        <div class="notification-tabs">
            <a href="student_notifications.php?filter=all"     class="tab-btn <?php echo $filter==='all'     ? 'active' : ''; ?>">All</a>
            <a href="student_notifications.php?filter=tasks"   class="tab-btn <?php echo $filter==='tasks'   ? 'active' : ''; ?>">Tasks</a>
            <a href="student_notifications.php?filter=project" class="tab-btn <?php echo $filter==='project' ? 'active' : ''; ?>">Projects</a>
            <a href="student_notifications.php?filter=team"    class="tab-btn <?php echo $filter==='team'    ? 'active' : ''; ?>">Team</a>
            <a href="student_notifications.php?filter=files"   class="tab-btn <?php echo $filter==='files'   ? 'active' : ''; ?>">Files</a>
        </div>

        <div class="notification-list">

            <?php if (count($notifications) === 0): ?>
                <p class="muted">No notifications yet.</p>
            <?php endif; ?>

            <?php foreach ($notifications as $n): ?>
                <?php
                $isInvite = ($n['type'] === 'team'
                        && !empty($n['link'])
                        && strpos($n['link'], 'accept_invite.php') === 0);

                $inviteID = $isInvite ? extractInviteID($n['link']) : 0;
                ?>

                <article class="notification-item <?php echo ((int)$n['is_read'] === 0) ? 'unread' : ''; ?>"
                         data-notif-id="<?php echo (int)$n['id']; ?>">

                    <div class="notification-icon <?php echo ((int)$n['is_read'] === 1) ? 'read-icon' : ''; ?>">
                        <?php echo htmlspecialchars(typeIcon($n['type'])); ?>
                    </div>

                    <div class="notification-content">
                        <h3><?php echo htmlspecialchars($n['title']); ?></h3>
                        <p><?php echo htmlspecialchars($n['message']); ?></p>

                        <span class="notification-type <?php echo typeClass($n['type']); ?>">
                            <?php echo htmlspecialchars(typeLabel($n['type'])); ?>
                        </span>

                        <span class="notification-time">
                            <?php echo htmlspecialchars(timeAgo($n['created_at'])); ?>
                        </span>
                    </div>

                    <div class="notification-actions">
                        <?php if ((int)$n['is_read'] === 0): ?>
                            <span class="unread-dot" title="Unread"></span>
                        <?php endif; ?>

                        <?php if ($isInvite && $inviteID > 0): ?>
                            <button
                                    type="button"
                                    class="notification-btn"
                                    onclick="openInviteModal(<?php echo (int)$inviteID; ?>, <?php echo (int)$n['id']; ?>);"
                            >
                                View Invitation
                            </button>
                        <?php elseif (!empty($n['link'])): ?>
                            <a href="<?php echo htmlspecialchars($n['link']); ?>" class="notification-btn">
                                Open
                            </a>
                        <?php else: ?>
                            <a href="student_notifications.php" class="notification-btn">
                                View
                            </a>
                        <?php endif; ?>
                    </div>

                </article>
            <?php endforeach; ?>

        </div>

        <div class="notification-note">
            Notifications are loaded from the database.
            Click "Mark All as Read" to clear the unread badge.
            <br>
            <strong>Tip:</strong> Unread notifications are auto-marked as read after 2 seconds on this page.
        </div>

    </section>

</main>

<!-- =========================================================
     Invitation Modal
     ========================================================= -->
<div class="modal-overlay" id="inviteModal">

    <div class="modal-box">

        <div class="modal-header">
            <h2>Group Invitation</h2>
            <button type="button" class="modal-close" onclick="closeInviteModal();">✕</button>
        </div>

        <div class="modal-body">
            <p>Do you want to join this group?</p>

            <div class="invite-details">
                <div class="invite-detail-row">
                    <span class="invite-detail-label">Project</span>
                    <span class="invite-detail-value" id="inviteProject">—</span>
                </div>
                <div class="invite-detail-row">
                    <span class="invite-detail-label">Group</span>
                    <span class="invite-detail-value" id="inviteGroup">—</span>
                </div>
                <div class="invite-detail-row">
                    <span class="invite-detail-label">Course</span>
                    <span class="invite-detail-value" id="inviteCourse">—</span>
                </div>
                <div class="invite-detail-row">
                    <span class="invite-detail-label">Invited by</span>
                    <span class="invite-detail-value" id="inviteInviter">—</span>
                </div>
            </div>

            <p class="muted" style="margin-top: 16px;">
                Click <strong>Agree</strong> to join, or <strong>Reject</strong> to decline.
            </p>
        </div>

        <div class="modal-footer">
            <button type="button" class="modal-btn modal-btn-reject" onclick="rejectInvitation();">
                Reject
            </button>
            <button type="button" class="modal-btn modal-btn-agree" onclick="agreeInvitation();">
                Agree
            </button>
        </div>

    </div>

</div>

<script>
    var currentInviteID = 0;

    function openInviteModal(inviteID, notifID) {
        currentInviteID = inviteID;
        document.getElementById('inviteModal').classList.add('active');
        document.body.style.overflow = 'hidden';

        // 立刻把這條通知標記為已讀（因為用戶已經在看詳情）
        if (notifID && notifID > 0) {
            markNotificationsAjax([notifID], function () {
                var el = document.querySelector('.notification-item[data-notif-id="' + notifID + '"]');
                if (el) {
                    el.classList.remove('unread');
                    var dot = el.querySelector('.unread-dot');
                    if (dot) dot.remove();
                    var icon = el.querySelector('.notification-icon');
                    if (icon) icon.classList.add('read-icon');
                }
                updateUnreadSummary();
            });
        }

        // Reset fields
        document.getElementById('inviteProject').textContent = 'Loading...';
        document.getElementById('inviteGroup').textContent   = 'Loading...';
        document.getElementById('inviteCourse').textContent  = 'Loading...';
        document.getElementById('inviteInviter').textContent = 'Loading...';

        fetch('get_invite_details.php?id=' + inviteID)
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.error) {
                    document.getElementById('inviteProject').textContent = '—';
                    document.getElementById('inviteGroup').textContent   = '—';
                    document.getElementById('inviteCourse').textContent  = '—';
                    document.getElementById('inviteInviter').textContent = '—';
                    return;
                }

                document.getElementById('inviteProject').textContent =
                    data.project_name || '—';

                document.getElementById('inviteGroup').textContent =
                    data.group_name || '—';

                if (data.course_code || data.course_name) {
                    document.getElementById('inviteCourse').textContent =
                        (data.course_code ? data.course_code + ' - ' : '') + (data.course_name || '');
                } else {
                    document.getElementById('inviteCourse').textContent = '—';
                }

                document.getElementById('inviteInviter').textContent =
                    data.inviter_name || '—';
            })
            .catch(function () {
                document.getElementById('inviteProject').textContent = '—';
                document.getElementById('inviteGroup').textContent   = '—';
                document.getElementById('inviteCourse').textContent  = '—';
                document.getElementById('inviteInviter').textContent = '—';
            });
    }

    function closeInviteModal() {
        document.getElementById('inviteModal').classList.remove('active');
        document.body.style.overflow = '';
        currentInviteID = 0;
    }

    function agreeInvitation() {
        if (currentInviteID > 0) {
            window.location.href = 'accept_invite.php?id=' + currentInviteID;
        }
    }

    function rejectInvitation() {
        if (currentInviteID > 0) {
            window.location.href = 'reject_invite.php?id=' + currentInviteID;
        }
    }

    document.getElementById('inviteModal').addEventListener('click', function (e) {
        if (e.target === this) {
            closeInviteModal();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeInviteModal();
        }
    });

    // =========================================================
    // 修復 B：自動把可見的未讀通知標記為已讀
    // =========================================================
    function markNotificationsAjax(ids, callback) {
        if (!ids || ids.length === 0) {
            if (callback) callback();
            return;
        }

        var formData = new FormData();
        formData.append('markIds', ids.join(','));

        fetch('mark_notifications_ajax.php', {
            method: 'POST',
            body: formData
        })
            .then(function (r) { return r.json(); })
            .then(function () {
                if (callback) callback();
            })
            .catch(function () {
                if (callback) callback();
            });
    }

    function updateUnreadSummary() {
        // 更新 summary 卡片上的 Unread 數字
        var unreadNum = document.getElementById('summaryUnread');
        if (!unreadNum) return;

        var remainingUnread = document.querySelectorAll('.notification-item.unread').length;
        unreadNum.textContent = remainingUnread;

        // 同時更新 navbar bell badge
        var bellBadge = document.getElementById('bellBadge');
        if (remainingUnread <= 0) {
            if (bellBadge) bellBadge.remove();
            // 同時隱藏預覽卡片（因為已全部已讀）
            var preview = document.getElementById('bellPreview');
            if (preview) preview.style.display = 'none';
        } else {
            if (bellBadge) {
                bellBadge.textContent = remainingUnread;
            } else {
                var bellLink = document.querySelector('.bell-link');
                if (bellLink) {
                    var badge = document.createElement('span');
                    badge.className = 'bell-badge';
                    badge.id = 'bellBadge';
                    badge.textContent = remainingUnread;
                    bellLink.appendChild(badge);
                }
            }
        }
    }

    (function () {
        var unreadItems = document.querySelectorAll('.notification-item.unread');
        if (unreadItems.length === 0) return;

        // 收集目前頁面上可見的未讀通知 ID
        var ids = [];
        unreadItems.forEach(function (el) {
            var id = el.getAttribute('data-notif-id');
            if (id) ids.push(id);
        });

        if (ids.length === 0) return;

        // 2 秒後自動標記為已讀
        var timer = setTimeout(function () {
            markNotificationsAjax(ids, function () {
                // 視覺上移除未讀樣式
                unreadItems.forEach(function (el) {
                    el.classList.remove('unread');
                    var dot = el.querySelector('.unread-dot');
                    if (dot) dot.remove();
                    var icon = el.querySelector('.notification-icon');
                    if (icon) icon.classList.add('read-icon');
                });
                updateUnreadSummary();
            });
        }, 2000);

        // 用戶太快離開頁面 → beforeunload 也觸發一次
        window.addEventListener('beforeunload', function () {
            clearTimeout(timer);
            if (ids.length > 0) {
                var formData = new FormData();
                formData.append('markIds', ids.join(','));
                if (navigator.sendBeacon) {
                    navigator.sendBeacon('mark_notifications_ajax.php', formData);
                }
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