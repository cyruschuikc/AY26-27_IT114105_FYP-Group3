<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$year  = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

if ($month < 1 || $month > 12) $month = (int)date('n');
if ($year < 1970 || $year > 2100) $year = (int)date('Y');

$firstTimestamp = mktime(0, 0, 0, $month, 1, $year);
$daysInMonth = (int)date('t', $firstTimestamp);
$firstWeekday = (int)date('w', $firstTimestamp);
$monthTitle = date('F Y', $firstTimestamp);

$prevMonth = $month - 1;
$prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }
$nextMonth = $month + 1;
$nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

$todayDay = (int)date('j');
$todayMonth = (int)date('n');
$todayYear = (int)date('Y');

// Month names shown on the previous and next navigation buttons.
$prevMonthName = date('F', mktime(0, 0, 0, $prevMonth, 1, $prevYear));
$nextMonthName = date('F', mktime(0, 0, 0, $nextMonth, 1, $nextYear));

// Current student and groups for calendar events.
$userID = (int)$_SESSION['userID'];
$studentID = 0;
$studentGroups = array();
$calendarEvents = array();
$taskDeadlines = array();
$eventFlash = '';
$eventFlashType = '';

$stmt = mysqli_prepare($conn, "SELECT id FROM `students` WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
if ($studentRow = mysqli_fetch_assoc($rs)) $studentID = (int)$studentRow['id'];
mysqli_stmt_close($stmt);

if ($studentID > 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT g.id, g.name, p.name AS project_name
        FROM `group_members` gm
        JOIN `groups` g ON g.id = gm.group_id
        JOIN `projects` p ON p.id = g.project_id
        WHERE gm.student_id = ?
        ORDER BY g.name
    ");
    mysqli_stmt_bind_param($stmt, "i", $studentID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($groupRow = mysqli_fetch_assoc($rs)) $studentGroups[] = $groupRow;
    mysqli_stmt_close($stmt);
}

// Create event. Personal events are visible only to the creator.
// Group events are visible to the creator and all current members of that group.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['createCalendarEvent'])) {
    $eventName = trim(isset($_POST['event_name']) ? $_POST['event_name'] : '');
    $eventDate = trim(isset($_POST['event_date']) ? $_POST['event_date'] : '');
    $eventType = isset($_POST['event_type']) ? $_POST['event_type'] : 'personal';
    $startTime = trim(isset($_POST['start_time']) ? $_POST['start_time'] : '');
    $endTime = trim(isset($_POST['end_time']) ? $_POST['end_time'] : '');
    $description = trim(isset($_POST['description']) ? $_POST['description'] : '');
    $groupID = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
    $validDate = DateTime::createFromFormat('Y-m-d', $eventDate);
    $dateOkay = $validDate && $validDate->format('Y-m-d') === $eventDate;

    if ($eventName === '' || !$dateOkay || !in_array($eventType, array('personal','group'), true)) {
        $eventFlash = 'Please enter a valid event name, date and event type.';
        $eventFlashType = 'error';
    } else {
        $allowedGroupID = 0;
        if ($eventType === 'group') {
            foreach ($studentGroups as $studentGroup) {
                if ((int)$studentGroup['id'] === $groupID) { $allowedGroupID = $groupID; break; }
            }
            if ($allowedGroupID <= 0) {
                $eventFlash = 'Please select one of your groups.';
                $eventFlashType = 'error';
            }
        }

        if ($eventFlash === '') {
            if ($eventType === 'personal') {
                $stmt = mysqli_prepare($conn, "
                    INSERT INTO `calendar_events`
                        (creator_user_id, group_id, event_type, event_name, event_date, start_time, end_time, description)
                    VALUES (?, NULL, 'personal', ?, ?, ?, ?, ?)
                ");
                mysqli_stmt_bind_param($stmt, "isssss", $userID, $eventName, $eventDate, $startTime, $endTime, $description);
            } else {
                $stmt = mysqli_prepare($conn, "
                    INSERT INTO `calendar_events`
                        (creator_user_id, group_id, event_type, event_name, event_date, start_time, end_time, description)
                    VALUES (?, ?, 'group', ?, ?, ?, ?, ?)
                ");
                mysqli_stmt_bind_param($stmt, "iisssss", $userID, $allowedGroupID, $eventName, $eventDate, $startTime, $endTime, $description);
            }
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                header('Location: student_calendar.php?month=' . (int)date('n', strtotime($eventDate)) . '&year=' . (int)date('Y', strtotime($eventDate)) . '&event=created');
                exit;
            }
            $eventFlash = 'Unable to create the event.';
            $eventFlashType = 'error';
            mysqli_stmt_close($stmt);
        }
    }
}
if (isset($_GET['event']) && $_GET['event'] === 'created') {
    $eventFlash = 'Event created successfully.';
    $eventFlashType = 'success';
}

// Load personal events owned by this user and group events for the user's groups.
$monthStart = sprintf('%04d-%02d-01', $year, $month);
$monthEnd = date('Y-m-t', strtotime($monthStart));
$stmt = mysqli_prepare($conn, "
    SELECT DISTINCT ce.id, ce.event_name, ce.event_date, ce.start_time, ce.end_time, ce.event_type,
           ce.description, ce.group_id, g.name AS group_name
    FROM `calendar_events` ce
    LEFT JOIN `groups` g ON g.id = ce.group_id
    LEFT JOIN `group_members` gm
           ON gm.group_id = ce.group_id AND gm.student_id = ?
    WHERE ce.event_date BETWEEN ? AND ?
      AND (
            (ce.event_type = 'personal' AND ce.creator_user_id = ?)
         OR (ce.event_type = 'group' AND gm.student_id IS NOT NULL)
      )
    ORDER BY ce.event_date, ce.start_time, ce.event_name
");
mysqli_stmt_bind_param($stmt, "issi", $studentID, $monthStart, $monthEnd, $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($eventRow = mysqli_fetch_assoc($rs)) {
    $eventDay = (int)date('j', strtotime($eventRow['event_date']));
    if (!isset($calendarEvents[$eventDay])) $calendarEvents[$eventDay] = array();
    $calendarEvents[$eventDay][] = $eventRow;
}
mysqli_stmt_close($stmt);

// Load incomplete task deadlines assigned to the logged-in student.
$stmt = mysqli_prepare($conn, "
    SELECT t.id, t.title, t.description, t.priority,
           t.due_date, t.due_time, g.name AS group_name
    FROM `tasks` t
    JOIN `groups` g ON g.id = t.group_id
    WHERE t.assigned_to = ?
      AND t.due_date BETWEEN ? AND ?
      AND t.status <> 'Completed'
    ORDER BY t.due_date, t.due_time, t.title
");
mysqli_stmt_bind_param($stmt, "iss", $studentID, $monthStart, $monthEnd);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($taskDeadlineRow = mysqli_fetch_assoc($rs)) {
    $deadlineDay = (int)date('j', strtotime($taskDeadlineRow['due_date']));
    if (!isset($taskDeadlines[$deadlineDay])) {
        $taskDeadlines[$deadlineDay] = array();
    }
    $taskDeadlines[$deadlineDay][] = $taskDeadlineRow;
}
mysqli_stmt_close($stmt);


// Notification bell data
$unreadNotifications = 0;
$unreadList = array();

$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM `notifications` WHERE user_id = ? AND is_read = 0");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($rs);
$unreadNotifications = $row ? (int)$row['c'] : 0;
mysqli_stmt_close($stmt);

$stmt = mysqli_prepare($conn, "
    SELECT id, title, message, created_at
    FROM `notifications`
    WHERE user_id = ? AND is_read = 0
    ORDER BY created_at DESC
    LIMIT 8
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $unreadList[] = $row;
}
mysqli_stmt_close($stmt);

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
    <title>Calendar | TeamBox</title>
    <style>
        * { box-sizing:border-box; margin:0; padding:0; font-family:Arial,sans-serif; }
        body { min-height:100vh; background:#f3f5f8; color:#222; }
        .navbar {
            width:100%;
            padding:15px 30px;
            background:#000;
            display:flex;
            flex-direction:column;
            gap:15px;
            box-shadow:0 3px 12px rgba(0,0,0,.2);
        }
        .navbar-top {
            position:relative;
            width:100%;
            min-height:65px;
            display:flex;
            justify-content:center;
            align-items:center;
        }
        .logo-area {
            display:flex;
            align-items:center;
            gap:12px;
            color:#fff;
        }
        .logo-area img { width:65px; height:65px; object-fit:contain; display:block; }
        .logo-area span { font-size:30px; font-weight:bold; }
        .top-actions {
            position:absolute;
            right:0;
            top:50%;
            transform:translateY(-50%);
            display:flex;
            align-items:center;
            gap:4px;
        }
        .top-icon-link {
            position:relative;
            width:44px;
            height:44px;
            padding:7px;
            display:flex;
            align-items:center;
            justify-content:center;
            border-radius:50%;
            text-decoration:none;
            transition:background .2s, transform .2s;
        }
        .top-icon-link:hover { background:rgba(255,255,255,.15); transform:scale(1.04); }
        .top-icon-link img { width:29px; height:29px; object-fit:contain; display:block; }
        .calendar-current { background:rgba(255,255,255,.12); }
        .bell-badge {
            position:absolute;
            top:1px;
            right:0;
            min-width:18px;
            height:18px;
            padding:0 5px;
            display:flex;
            align-items:center;
            justify-content:center;
            color:#fff;
            background:#d93025;
            border:2px solid #000;
            border-radius:9px;
            font-size:11px;
            font-weight:bold;
        }
        .bell-wrap { position:relative; }
        .bell-preview {
            position:absolute;
            top:calc(100% + 8px);
            right:0;
            z-index:300;
            width:340px;
            max-height:420px;
            overflow:hidden;
            display:flex;
            flex-direction:column;
            color:#222;
            background:#fff;
            border:1px solid #e0e0e0;
            border-radius:10px;
            box-shadow:0 8px 24px rgba(0,0,0,.20);
            opacity:0;
            visibility:hidden;
            transform:translateY(-6px);
            transition:.18s ease;
        }
        .bell-wrap:hover .bell-preview,
        .bell-wrap:focus-within .bell-preview { opacity:1; visibility:visible; transform:translateY(0); }
        .bell-preview-header { padding:12px 14px; background:#fafbfc; border-bottom:1px solid #eee; font-size:12px; font-weight:bold; }
        .bell-preview-list { max-height:320px; overflow-y:auto; }
        .bell-preview-item { display:block; padding:10px 14px; color:#222; border-bottom:1px solid #f2f3f5; text-decoration:none; }
        .bell-preview-item:hover { background:#f7f8fa; }
        .bell-preview-title,.bell-preview-msg,.bell-preview-time { display:block; overflow:hidden; white-space:nowrap; text-overflow:ellipsis; }
        .bell-preview-title { margin-bottom:3px; font-size:13px; font-weight:600; }
        .bell-preview-msg { margin-bottom:4px; color:#777; font-size:11.5px; }
        .bell-preview-time { color:#9aa0a6; font-size:10.5px; }
        .bell-preview-footer { padding:10px 14px; color:#175196; background:#fafbfc; border-top:1px solid #eee; text-align:center; text-decoration:none; font-size:12px; font-weight:bold; }

        .function-menu {
            width:100%;
            display:flex;
            justify-content:center;
            align-items:center;
            flex-wrap:wrap;
            gap:22px;
        }
        .nav-link {
            color:#fff;
            font-size:15px;
            text-decoration:none;
            padding:6px 2px;
            transition:color .3s;
        }
        .nav-link:hover { color:#bbb; }
        .logout-link { color:#ff8888; }
        .logout-link:hover { color:#ff4444; }
        .page { width:min(94%,900px); margin:36px auto 55px; }
        .calendar-card { background:#fff; border-radius:18px; padding:28px; box-shadow:0 12px 34px rgba(15,23,42,.12); }
        .calendar-header { display:grid; grid-template-columns:160px 1fr 160px; align-items:center; gap:14px; margin-bottom:24px; }
        .calendar-header h1 { text-align:center; font-size:28px; }
        .month-link { padding:11px 14px; color:#175196; background:#fff; border:1.5px solid #175196; border-radius:9px; text-align:center; text-decoration:none; font-size:14px; font-weight:bold; }
        .month-link:hover { color:#fff; background:#175196; }
        .weekdays,.days { display:grid; grid-template-columns:repeat(7,minmax(0,1fr)); gap:8px; }
        .weekdays { margin-bottom:8px; }
        .weekday { padding:10px 4px; color:#68707c; text-align:center; font-size:12px; font-weight:bold; text-transform:uppercase; }
        .day { min-height:88px; padding:10px; background:#fafbfc; border:1px solid #e7eaee; border-radius:10px; font-weight:bold; cursor:pointer; transition:border-color .18s, box-shadow .18s; }
        .day:not(.empty):hover { border-color:#8eb4df; box-shadow:0 5px 14px rgba(23,81,150,.10); }
        .day.empty { background:transparent; border-color:transparent; }
        .day.today { color:#fff; background:#175196; border-color:#175196; box-shadow:0 6px 16px rgba(23,81,150,.25); }
        .note { margin-top:18px; color:#777; text-align:center; font-size:13px; }
        .calendar-actions { display:flex; justify-content:flex-end; margin:0 0 18px; }
        .create-event-btn { padding:11px 17px; color:#fff; background:#175196; border:0; border-radius:9px; font-size:14px; font-weight:bold; cursor:pointer; }
        .create-event-btn:hover { background:#0f3e76; }
        .event-flash { margin-bottom:16px; padding:11px 14px; border-radius:8px; font-size:13px; }
        .event-flash.success { color:#146c2e; background:#e2f6e8; border:1px solid #b8e4c4; }
        .event-flash.error { color:#9b1c1c; background:#fdeaea; border:1px solid #f1bcbc; }
        .day-number { display:block; margin-bottom:7px; }
        .day-events { display:flex; flex-direction:column; gap:5px; }
        .calendar-event { display:flex; align-items:flex-start; gap:6px; padding:4px 5px; color:#27313b; background:#eef4fb; border-radius:5px; font-size:10.5px; font-weight:600; line-height:1.25; overflow-wrap:anywhere; }
        .calendar-event.group { background:#e9f7ef; }
        .event-dot { width:7px; height:7px; margin-top:3px; flex:0 0 7px; border-radius:50%; background:#2563eb; }
        .calendar-event.group .event-dot { background:#16824b; }
        .task-deadline{display:flex;gap:6px;padding:4px 5px;background:#fff7e6;border-radius:5px;font-size:10.5px;font-weight:600}.deadline-dot{width:7px;height:7px;margin-top:3px;flex:0 0 7px;border-radius:50%}.deadline-high .deadline-dot{background:#d93025}.deadline-medium .deadline-dot{background:#e0a030}.deadline-low .deadline-dot{background:#2e9d4d}.deadline-time{display:block;color:#64748b;font-size:9.5px;font-weight:500}
        .event-time { display:block; color:#64748b; font-size:9.5px; font-weight:500; }
        .day.today .event-time { color:#38536d; }
        .day.today .calendar-event { color:#17324f; background:rgba(255,255,255,.88); }
        .day-detail-overlay { position:fixed; inset:0; z-index:1450; display:none; align-items:center; justify-content:center; padding:20px; background:rgba(0,0,0,.58); backdrop-filter:blur(4px); }
        .day-detail-overlay.active { display:flex; }
        .day-detail-modal { width:min(94vw,520px); max-height:86vh; overflow-y:auto; padding:24px; background:#fff; border-radius:16px; box-shadow:0 24px 70px rgba(0,0,0,.3); }
        .day-detail-header { display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:16px; }
        .day-detail-header h2 { font-size:21px; }
        .day-event-list { display:flex; flex-direction:column; gap:10px; }
        .day-event-detail { padding:13px; background:#f7f9fc; border-left:4px solid #2563eb; border-radius:8px; }
        .day-event-detail.group { border-left-color:#16824b; }
        .day-event-detail h3 { margin:0 0 5px; font-size:15px; }
        .day-event-detail-meta { color:#5f6b78; font-size:12px; }
        .day-event-detail p { margin-top:8px; color:#475569; font-size:13px; white-space:pre-wrap; }
        .no-events-message { padding:20px; color:#697386; background:#f7f9fc; border-radius:8px; text-align:center; }
        .event-modal-overlay { position:fixed; inset:0; z-index:1500; display:none; align-items:center; justify-content:center; padding:20px; background:rgba(0,0,0,.58); backdrop-filter:blur(4px); }
        .event-modal-overlay.active { display:flex; }
        .event-modal { width:min(94vw,520px); max-height:90vh; overflow-y:auto; padding:24px; background:#fff; border-radius:16px; box-shadow:0 24px 70px rgba(0,0,0,.3); }
        .event-modal-header { display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:20px; }
        .event-modal-header h2 { font-size:22px; }
        .event-close-btn { width:36px; height:36px; border:1px solid #d6dae0; border-radius:8px; background:#fff; cursor:pointer; font-size:18px; }
        .event-close-btn:hover { color:#fff; background:#c62828; border-color:#c62828; }
        .event-form-group { margin-bottom:16px; }
        .event-form-group label { display:block; margin-bottom:7px; color:#333; font-size:13px; font-weight:bold; }
        .event-form-group input, .event-form-group select, .event-form-group textarea { width:100%; padding:11px 12px; border:1px solid #ccd3dc; border-radius:8px; font:inherit; outline:none; }
        .event-form-group input:focus, .event-form-group select:focus, .event-form-group textarea:focus { border-color:#175196; box-shadow:0 0 0 3px rgba(23,81,150,.12); }
        .event-form-group textarea { min-height:95px; resize:vertical; }
        .event-group-field { display:none; }
        .event-group-field.active { display:block; }
        .single-group-display { padding:11px 12px; color:#333; background:#f5f7fa; border:1px solid #dce1e7; border-radius:8px; }
        .event-form-actions { display:flex; justify-content:flex-end; gap:10px; margin-top:20px; }
        .event-cancel-btn, .event-submit-btn { padding:10px 16px; border-radius:8px; font-weight:bold; cursor:pointer; }
        .event-cancel-btn { color:#333; background:#fff; border:1px solid #cfd5dc; }
        .event-submit-btn { color:#fff; background:#175196; border:1px solid #175196; }
        .event-submit-btn:hover { background:#0f3e76; }
        @media(max-width:650px){
            .navbar { padding:15px; }
            .logo-area img { width:55px; height:55px; }
            .logo-area span { font-size:26px; }
            .top-actions { right:0; }
            .top-icon-link { width:38px; height:38px; padding:7px; }
            .top-icon-link img { width:24px; height:24px; }
            .bell-preview { position:fixed; top:75px; right:12px; width:calc(100vw - 24px); }
            .function-menu { flex-direction:column; gap:12px; }
            .page { margin-top:22px; }
            .calendar-card { padding:16px; }
            .calendar-header { grid-template-columns:1fr 1fr; }
            .calendar-header h1 { grid-column:1/-1; grid-row:1; font-size:23px; }
            .month-link { grid-row:2; }
            .day { min-height:54px; padding:7px; font-size:12px; }
            .weekdays,.days { gap:4px; }
        }

        .top-actions .logout-icon-link { width:48px; height:48px; padding:4px; }
        .top-actions .logout-icon-link img { width:40px; height:40px; max-width:none; object-fit:contain; }
        @media(max-width:650px) {
            .top-actions .logout-icon-link { width:40px; height:40px; }
            .top-actions .logout-icon-link img { width:34px; height:34px; }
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

        /* Center the calendar card in the area to the right of the sidebar. */
        main.page {width:calc(100% - 220px);max-width:none;margin:32px 0 45px 220px;padding:0 38px;min-width:0;}
        main.page>.calendar-card {width:100%;max-width:1000px;margin:0 auto;}
        @media(max-width:900px){main.page{width:100%;margin-left:0;padding:0 24px;}}
        @media(max-width:600px){main.page{padding:0 14px;}}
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
        <a href="student_calendar.php" class="calendar-page-link current-header-link" title="Calendar" aria-label="Open calendar page">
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


<main class="page">
    <section class="calendar-card">
        <div class="calendar-header">
            <a class="month-link" href="student_calendar.php?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>">← <?php echo htmlspecialchars($prevMonthName); ?></a>
            <h1><?php echo htmlspecialchars($monthTitle); ?></h1>
            <a class="month-link" href="student_calendar.php?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>"><?php echo htmlspecialchars($nextMonthName); ?> →</a>
        </div>
        <div class="calendar-actions">
            <button type="button" class="create-event-btn" id="openEventModal">+ Create event</button>
        </div>
        <?php if ($eventFlash !== ''): ?>
            <div class="event-flash <?php echo htmlspecialchars($eventFlashType); ?>"><?php echo htmlspecialchars($eventFlash); ?></div>
        <?php endif; ?>
        <div class="weekdays">
            <?php foreach (array('Sun','Mon','Tue','Wed','Thu','Fri','Sat') as $weekday): ?>
                <div class="weekday"><?php echo $weekday; ?></div>
            <?php endforeach; ?>
        </div>
        <div class="days">
            <?php for ($blank = 0; $blank < $firstWeekday; $blank++): ?>
                <div class="day empty" aria-hidden="true"></div>
            <?php endfor; ?>
            <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                <?php $isToday = ($day === $todayDay && $month === $todayMonth && $year === $todayYear); ?>
                <div class="day<?php echo $isToday ? ' today' : ''; ?>"
                     data-date="<?php echo sprintf('%04d-%02d-%02d', $year, $month, $day); ?>"
                     data-date-label="<?php echo htmlspecialchars(date('j F Y', mktime(0,0,0,$month,$day,$year))); ?>"
                        <?php echo $isToday ? ' aria-current="date"' : ''; ?>>
                    <span class="day-number"><?php echo $day; ?></span>
                    <?php if (isset($calendarEvents[$day])): ?>
                        <div class="day-events">
                            <?php foreach ($calendarEvents[$day] as $calendarEvent): ?>
                                <div class="calendar-event <?php echo $calendarEvent['event_type'] === 'group' ? 'group' : 'personal'; ?>"
                                     data-name="<?php echo htmlspecialchars($calendarEvent['event_name']); ?>"
                                     data-start="<?php echo htmlspecialchars(substr($calendarEvent['start_time'],0,5)); ?>"
                                     data-end="<?php echo htmlspecialchars(substr($calendarEvent['end_time'],0,5)); ?>"
                                     data-type="<?php echo htmlspecialchars($calendarEvent['event_type']); ?>"
                                     data-group="<?php echo htmlspecialchars($calendarEvent['group_name']); ?>"
                                     data-description="<?php echo htmlspecialchars($calendarEvent['description']); ?>">
                                    <span class="event-dot"></span>
                                    <span>
                                        <?php echo htmlspecialchars($calendarEvent['event_name']); ?>
                                        <span class="event-time"><?php echo htmlspecialchars(substr($calendarEvent['start_time'],0,5) . '–' . substr($calendarEvent['end_time'],0,5)); ?></span>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if(isset($taskDeadlines[$day])): ?><div class="day-events"><?php foreach($taskDeadlines[$day] as $td): ?>
                        <div class="task-deadline deadline-<?php echo strtolower(htmlspecialchars($td['priority'])); ?>" data-name="<?php echo htmlspecialchars($td['title']); ?>" data-time="<?php echo htmlspecialchars(substr((string)$td['due_time'],0,5)); ?>" data-priority="<?php echo htmlspecialchars($td['priority']); ?>" data-group="<?php echo htmlspecialchars($td['group_name']); ?>" data-description="<?php echo htmlspecialchars($td['description']); ?>"><span class="deadline-dot"></span><span><?php echo htmlspecialchars($td['title']); ?><span class="deadline-time">Deadline <?php echo htmlspecialchars(substr((string)$td['due_time'],0,5)); ?></span></span></div>
                    <?php endforeach; ?></div><?php endif; ?>
                </div>
            <?php endfor; ?>
        </div>
        <p class="note">Today is highlighted in blue.</p>
    </section>
</main>
<div class="day-detail-overlay" id="dayDetailModal" aria-hidden="true">
    <div class="day-detail-modal" role="dialog" aria-modal="true" aria-labelledby="dayDetailTitle">
        <div class="day-detail-header">
            <h2 id="dayDetailTitle">Day events</h2>
            <button type="button" class="event-close-btn" id="closeDayDetail" aria-label="Close">×</button>
        </div>
        <div id="dayDetailContent"></div>
    </div>
</div>
<div class="event-modal-overlay" id="eventModal" aria-hidden="true">
    <div class="event-modal" role="dialog" aria-modal="true" aria-labelledby="eventModalTitle">
        <div class="event-modal-header">
            <h2 id="eventModalTitle">Create event</h2>
            <button type="button" class="event-close-btn" id="closeEventModal" aria-label="Close">×</button>
        </div>
        <form method="post" id="eventForm">
            <div class="event-form-group">
                <label for="eventName">Event name</label>
                <input type="text" id="eventName" name="event_name" maxlength="150" required>
            </div>
            <div class="event-form-group">
                <label for="eventDate">Event date</label>
                <input type="date" id="eventDate" name="event_date" required>
            </div>
            <div class="event-form-group">
                <label>Event time</label>
                <div style="display:grid;grid-template-columns:1fr 24px 1fr;gap:8px;align-items:center;">
                    <input type="time" id="eventStartTime" name="start_time" required>
                    <span style="text-align:center;">to</span>
                    <input type="time" id="eventEndTime" name="end_time" required>
                </div>
            </div>
            <div class="event-form-group">
                <label for="eventType">Event visibility</label>
                <select id="eventType" name="event_type" required>
                    <option value="personal">Personal</option>
                    <option value="group"<?php echo count($studentGroups) === 0 ? ' disabled' : ''; ?>>Group</option>
                </select>
            </div>
            <div class="event-form-group event-group-field" id="eventGroupField">
                <label>Group</label>
                <?php if (count($studentGroups) === 1): ?>
                    <div class="single-group-display"><?php echo htmlspecialchars($studentGroups[0]['name']); ?></div>
                    <input type="hidden" name="group_id" value="<?php echo (int)$studentGroups[0]['id']; ?>">
                <?php elseif (count($studentGroups) > 1): ?>
                    <select name="group_id" id="eventGroupSelect">
                        <option value="">Select a group</option>
                        <?php foreach ($studentGroups as $studentGroup): ?>
                            <option value="<?php echo (int)$studentGroup['id']; ?>">
                                <?php echo htmlspecialchars($studentGroup['name'] . ' · ' . $studentGroup['project_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <div class="single-group-display">You are not currently in a group.</div>
                <?php endif; ?>
            </div>
            <div class="event-form-group">
                <label for="eventDescription">Description (optional)</label>
                <textarea id="eventDescription" name="description" maxlength="2000"></textarea>
            </div>
            <div class="event-form-actions">
                <button type="button" class="event-cancel-btn" id="cancelEventModal">Cancel</button>
                <button type="submit" name="createCalendarEvent" value="1" class="event-submit-btn">Create event</button>
            </div>
        </form>
    </div>
</div>
<script>
    (function () {
        var modal = document.getElementById('eventModal');
        var openBtn = document.getElementById('openEventModal');
        var closeBtn = document.getElementById('closeEventModal');
        var cancelBtn = document.getElementById('cancelEventModal');
        var eventType = document.getElementById('eventType');
        var groupField = document.getElementById('eventGroupField');
        var groupSelect = document.getElementById('eventGroupSelect');
        var eventDate = document.getElementById('eventDate');
        var startTime = document.getElementById('eventStartTime');
        var endTime = document.getElementById('eventEndTime');
        var dayModal = document.getElementById('dayDetailModal');
        var dayTitle = document.getElementById('dayDetailTitle');
        var dayContent = document.getElementById('dayDetailContent');
        var closeDay = document.getElementById('closeDayDetail');

        function updateGroupField() {
            var showGroup = eventType.value === 'group';
            groupField.classList.toggle('active', showGroup);
            if (groupSelect) groupSelect.required = showGroup;
        }
        function openModal() {
            modal.classList.add('active');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            if (!eventDate.value) eventDate.value = '<?php echo sprintf('%04d-%02d-01', $year, $month); ?>';
            if (!startTime.value) startTime.value = '09:00';
            if (!endTime.value) endTime.value = '10:00';
            document.getElementById('eventName').focus();
        }
        function closeModal() {
            modal.classList.remove('active');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }
        openBtn.addEventListener('click', openModal);
        closeBtn.addEventListener('click', closeModal);
        cancelBtn.addEventListener('click', closeModal);
        eventType.addEventListener('change', updateGroupField);
        document.querySelectorAll('.day[data-date]').forEach(function (dayBox) {
            dayBox.addEventListener('click', function () {
                dayTitle.textContent = this.getAttribute('data-date-label');
                var events = this.querySelectorAll('.calendar-event');
                var deadlines = this.querySelectorAll('.task-deadline');
                dayContent.innerHTML = '';
                if (!events.length && !deadlines.length) {
                    var empty = document.createElement('div');
                    empty.className = 'no-events-message';
                    empty.textContent = 'No event or task deadline';
                    dayContent.appendChild(empty);
                } else {
                    var list = document.createElement('div');
                    list.className = 'day-event-list';
                    events.forEach(function (eventEl) {
                        var item = document.createElement('div');
                        item.className = 'day-event-detail ' + eventEl.dataset.type;
                        var heading = document.createElement('h3');
                        heading.textContent = eventEl.dataset.name;
                        var meta = document.createElement('div');
                        meta.className = 'day-event-detail-meta';
                        meta.textContent = eventEl.dataset.start + ' to ' + eventEl.dataset.end + ' · ' +
                            (eventEl.dataset.type === 'group' ? 'Group: ' + eventEl.dataset.group : 'Personal');
                        item.appendChild(heading);
                        item.appendChild(meta);
                        if (eventEl.dataset.description) {
                            var desc = document.createElement('p');
                            desc.textContent = eventEl.dataset.description;
                            item.appendChild(desc);
                        }
                        list.appendChild(item);
                    });
                    deadlines.forEach(function (deadlineEl) {
                        var item = document.createElement('div');
                        item.className = 'day-event-detail';
                        item.style.borderLeftColor = deadlineEl.dataset.priority === 'High'
                            ? '#d93025'
                            : (deadlineEl.dataset.priority === 'Medium' ? '#e0a030' : '#2e9d4d');
                        var heading = document.createElement('h3');
                        heading.textContent = deadlineEl.dataset.name;
                        var meta = document.createElement('div');
                        meta.className = 'day-event-detail-meta';
                        meta.textContent = 'Task deadline'
                            + (deadlineEl.dataset.time ? ' at ' + deadlineEl.dataset.time : '')
                            + ' · ' + deadlineEl.dataset.priority + ' priority'
                            + ' · ' + deadlineEl.dataset.group;
                        item.appendChild(heading);
                        item.appendChild(meta);
                        if (deadlineEl.dataset.description) {
                            var desc = document.createElement('p');
                            desc.textContent = deadlineEl.dataset.description;
                            item.appendChild(desc);
                        }
                        list.appendChild(item);
                    });
                    dayContent.appendChild(list);
                }
                dayModal.classList.add('active');
                dayModal.setAttribute('aria-hidden','false');
                document.body.style.overflow = 'hidden';
            });
        });
        function closeDayModal() {
            dayModal.classList.remove('active');
            dayModal.setAttribute('aria-hidden','true');
            document.body.style.overflow = '';
        }
        closeDay.addEventListener('click', closeDayModal);
        dayModal.addEventListener('click', function(e) { if (e.target === dayModal) closeDayModal(); });
        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('active')) closeModal();
            if (e.key === 'Escape' && dayModal.classList.contains('active')) closeDayModal(); });
        document.getElementById('eventForm').addEventListener('submit', function (e) {
            if (endTime.value <= startTime.value) {
                e.preventDefault();
                alert('End time must be after start time.');
                endTime.focus();
            }
        });
        updateGroupField();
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

