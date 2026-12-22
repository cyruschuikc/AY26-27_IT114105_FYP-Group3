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
            $copy = mysqli_prepare($conn, "INSERT INTO group_weekly_goals (group_id,week_start,title,notes,created_by,is_completed,source_goal_id) SELECT old.group_id, ?,old.title,old.notes,old.created_by,0,COALESCE(old.source_goal_id,old.id) FROM group_weekly_goals old WHERE old.group_id=? AND old.week_start=? AND old.is_completed=0 ON DUPLICATE KEY UPDATE group_weekly_goals.id=group_weekly_goals.id");
            mysqli_stmt_bind_param($copy, 'sis', $to, $activeGroupID, $from);
            mysqli_stmt_execute($copy);
            mysqli_stmt_close($copy);
            $steps++;
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_verify()) {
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

    <link rel="stylesheet" href="assets/css/student_weekly_goals.css?v=<?= filemtime('assets/css/student_weekly_goals.css') ?>">
    <link rel="stylesheet" href="assets/css/student_shell.css?v=<?= filemtime('assets/css/student_shell.css') ?>">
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
                                                   value="<?php echo weeklyEsc(csrf_token()); ?>"><input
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
                                                                                                  value="<?php echo weeklyEsc(csrf_token()); ?>"><input
                                type="hidden" name="action" value="delete"><input type="hidden" name="goal_id"
                                                                                  value="<?php echo (int)$g['id']; ?>">
                        <button class="weekly-btn red" type="submit">Delete</button></form><?php endif; ?>
                    </div><?php endforeach; ?>
            </section>
            <section class="weekly-panel"><h2>Add New Group Goal</h2>
                <?php if ($week === $todayMonday): ?>
                    <form method="post"><input type="hidden" name="csrf"
                                               value="<?php echo weeklyEsc(csrf_token()); ?>"><input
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

    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>
