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
    <link rel="stylesheet" href="assets/css/student_calendar.css?v=<?= filemtime('assets/css/student_calendar.css') ?>">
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
        var studentCalendarConfig = <?php echo json_encode(array(
            'monthStart' => sprintf('%04d-%02d-01', $year, $month),
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="assets/js/student_calendar.js?v=<?= filemtime('assets/js/student_calendar.js') ?>"></script>

    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>

