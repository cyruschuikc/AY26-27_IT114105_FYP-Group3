<?php
$active = 'teams';

// ===== session + 数据库 =====
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/topic_helpers.php';
/** @var mysqli $conn */

$teamId = isset($_GET['id']) ? (int)$_GET['id'] : 1;

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];
$teacherId = 0;
$stmtTeacher = mysqli_prepare($conn, "SELECT id FROM `teachers` WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmtTeacher, "i", $userID);
mysqli_stmt_execute($stmtTeacher);
$rsTeacher = mysqli_stmt_get_result($stmtTeacher);
$rowTeacher = mysqli_fetch_assoc($rsTeacher);
mysqli_stmt_close($stmtTeacher);
if ($rowTeacher) {
    $teacherId = (int) $rowTeacher['id'];
}

if ($teacherId <= 0) {
    header('Location: login.php');
    exit;
}


// =========================================================
// 1. Team + Project 信息
// =========================================================
$team = null;

$sql = "
    SELECT
        g.id,
        g.name            AS team_name,
        g.status,
        g.max_members,
        g.formed_at,
        g.leader_id,
        p.id              AS project_id,
        p.name            AS project_name,
        p.category        AS project_category,
        p.topic_mode,
        p.period_start,
        p.period_end,
        p.supervisor_id,
        c.code            AS course_code,
        c.name            AS course_name,
        (SELECT COUNT(*) FROM `group_requests` r
            WHERE r.project_id = g.project_id
              AND r.group_name = g.name
              AND r.status = 'Pending') AS pending_requests,
        tu.username       AS project_supervisor
    FROM `Groups` g
    LEFT JOIN `Projects` p ON p.id = g.project_id
    LEFT JOIN `Teachers` t ON t.id = p.supervisor_id
    LEFT JOIN `Users`    tu ON tu.id = t.user_id
    LEFT JOIN `Courses`  c ON c.id = p.course_id
    WHERE g.id = ? AND p.supervisor_id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "ii", $teamId, $teacherId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$team = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if (!$team) {
    // 找不到 team → 回列表
    header('Location: teacher_teams.php');
    exit;
}

$teamTopic = latestTeamTopicProposal($conn, $teamId);
$projectTopicOptions = activeProjectTopics($conn, (int) $team['project_id']);
$assignedFixedTopic = ($team['topic_mode'] === 'Fixed' && count($projectTopicOptions) > 0)
        ? $projectTopicOptions[0]
        : null;

$isPending = ((int) $team['pending_requests'] > 0);

if ($isPending) {
    $statusLabel = 'Awaiting Approval';
    $statusClass = 'pending';
} elseif ($team['status'] === 'Waiting_Send') {
    $statusLabel = 'Ready to Submit';
    $statusClass = 'waiting';
} elseif ($team['status'] === 'Voting') {
    $statusLabel = 'Choosing Leader';
    $statusClass = 'voting';
} elseif ($team['status'] === 'Executing') {
    $statusLabel = 'Active';
    $statusClass = 'executing';
} else {
    $statusLabel = $team['status'];
    $statusClass = strtolower($team['status']);
}

$canMessage = (!$isPending
        && in_array($team['status'], array('Voting', 'Executing'), true));

$currentPhase = null;
$stmt = mysqli_prepare($conn, "
    SELECT name, start_date, end_date, status
    FROM `Milestones`
    WHERE project_id = ?
      AND status <> 'Completed'
    ORDER BY
        CASE
            WHEN CURDATE() BETWEEN start_date AND end_date THEN 0
            WHEN start_date > CURDATE() THEN 1
            ELSE 2
        END,
        start_date ASC
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $team['project_id']);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$currentPhase = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

$projectMilestones = array();
$stmt = mysqli_prepare($conn, "
    SELECT name, start_date, end_date, status, progress
    FROM `Milestones`
    WHERE project_id = ?
    ORDER BY start_date ASC
");
mysqli_stmt_bind_param($stmt, "i", $team['project_id']);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($milestone = mysqli_fetch_assoc($rs)) {
    $projectMilestones[] = $milestone;
}
mysqli_stmt_close($stmt);

$projectDaysLeft = null;
$projectDeadlineLabel = '';
if (!empty($team['period_end'])) {
    $projectDaysLeft = (int) floor(
            (strtotime($team['period_end']) - strtotime(date('Y-m-d'))) / 86400
    );
    if ($projectDaysLeft > 0) {
        $projectDeadlineLabel = $projectDaysLeft . ' days left';
    } elseif ($projectDaysLeft === 0) {
        $projectDeadlineLabel = 'Due today';
    } else {
        $projectDeadlineLabel = 'Overdue ' . abs($projectDaysLeft) . 'd';
    }
}

$phaseTiming = '';
if ($currentPhase) {
    $todayTs = strtotime(date('Y-m-d'));
    $startTs = strtotime($currentPhase['start_date']);
    $endTs   = strtotime($currentPhase['end_date']);

    if ($todayTs < $startTs) {
        $phaseTiming = 'starts ' . date('d M', $startTs);
    } elseif ($todayTs > $endTs) {
        $phaseTiming = 'overdue since ' . date('d M', $endTs);
    } else {
        $phaseTiming = 'ends ' . date('d M', $endTs);
    }
}

// =========================================================
// 1b. Weekly goals (read-only)
// =========================================================
$weeklyGoals = array();
$stmt = mysqli_prepare($conn, "
    SELECT
        w.id,
        w.week_start,
        w.title,
        w.notes,
        w.is_completed,
        w.completed_at,
        w.source_goal_id,
        w.created_at,
        cu.username AS creator_name,
        du.username AS completed_by_name
    FROM `group_weekly_goals` w
    LEFT JOIN `students` cs ON cs.id = w.created_by
    LEFT JOIN `users` cu ON cu.id = cs.user_id
    LEFT JOIN `students` ds ON ds.id = w.completed_by
    LEFT JOIN `users` du ON du.id = ds.user_id
    WHERE w.group_id = ?
    ORDER BY w.week_start DESC, w.is_completed ASC, w.id DESC
");
mysqli_stmt_bind_param($stmt, 'i', $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($goal = mysqli_fetch_assoc($rs)) {
    $weeklyGoals[] = $goal;
}
mysqli_stmt_close($stmt);

$weeklyGoalTotal = count($weeklyGoals);
$weeklyGoalCompleted = 0;
$weeklyGoalWeeks = array();
foreach ($weeklyGoals as $goal) {
    if ((int) $goal['is_completed'] === 1) {
        $weeklyGoalCompleted++;
    }
    $weeklyGoalWeeks[$goal['week_start']] = true;
}
$weeklyGoalIncomplete = $weeklyGoalTotal - $weeklyGoalCompleted;
$weeklyGoalPercent = $weeklyGoalTotal > 0
    ? (int) round($weeklyGoalCompleted / $weeklyGoalTotal * 100)
    : 0;
$weeklyGoalWeeks = array_keys($weeklyGoalWeeks);
sort($weeklyGoalWeeks);
$weeklyGoalWeeks = array_reverse($weeklyGoalWeeks);

$goalWeek = isset($_GET['goal_week']) ? trim((string) $_GET['goal_week']) : '';
if (!in_array($goalWeek, $weeklyGoalWeeks, true)) {
    $goalWeek = '';
}
$goalStatus = isset($_GET['goal_status']) ? trim((string) $_GET['goal_status']) : 'all';
if (!in_array($goalStatus, array('all', 'completed', 'incomplete'), true)) {
    $goalStatus = 'all';
}

$filteredWeeklyGoals = array();
$groupedWeeklyGoals = array();
foreach ($weeklyGoals as $goal) {
    if ($goalWeek !== '' && $goal['week_start'] !== $goalWeek) {
        continue;
    }
    if ($goalStatus === 'completed' && (int) $goal['is_completed'] !== 1) {
        continue;
    }
    if ($goalStatus === 'incomplete' && (int) $goal['is_completed'] === 1) {
        continue;
    }
    $filteredWeeklyGoals[] = $goal;
    $groupedWeeklyGoals[$goal['week_start']][] = $goal;
}

$weeklyGoalHasFilters = ($goalWeek !== '' || $goalStatus !== 'all');

// =========================================================
// 1c. Project notes / wiki (group notes only, read-only)
// =========================================================
$projectNotes = array();
$stmt = mysqli_prepare($conn, "
    SELECT
        n.id,
        n.category,
        n.title,
        n.content,
        n.reference_url,
        n.created_at,
        n.updated_at,
        u.username AS author
    FROM `project_notes` n
    INNER JOIN `users` u ON u.id = n.owner_user_id
    WHERE n.group_id = ? AND n.note_type = 'group'
    ORDER BY n.updated_at DESC, n.id DESC
");
mysqli_stmt_bind_param($stmt, 'i', $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($note = mysqli_fetch_assoc($rs)) {
    $projectNotes[] = $note;
}
mysqli_stmt_close($stmt);

$noteCategories = array('Idea', 'Meeting', 'Task Agreement', 'Reference', 'Memo');
$projectNoteCategoryCounts = array_fill_keys($noteCategories, 0);
foreach ($projectNotes as $note) {
    if (isset($projectNoteCategoryCounts[$note['category']])) {
        $projectNoteCategoryCounts[$note['category']]++;
    }
}
$projectNoteTotal = count($projectNotes);
$noteCategory = isset($_GET['note_category']) ? trim((string) $_GET['note_category']) : 'all';
if ($noteCategory !== 'all' && !in_array($noteCategory, $noteCategories, true)) {
    $noteCategory = 'all';
}
$noteSearch = isset($_GET['note_search']) ? trim((string) $_GET['note_search']) : '';
if (function_exists('mb_substr')) {
    $noteSearch = mb_substr($noteSearch, 0, 100);
} else {
    $noteSearch = substr($noteSearch, 0, 100);
}
$projectNoteHasFilters = ($noteCategory !== 'all' || $noteSearch !== '');
$filteredProjectNotes = array();
foreach ($projectNotes as $note) {
    if ($noteCategory !== 'all' && $note['category'] !== $noteCategory) {
        continue;
    }
    if ($noteSearch !== '') {
        $haystack = $note['title'] . "\n" . $note['content'] . "\n" . $note['author'];
        $matched = function_exists('mb_stripos')
            ? mb_stripos($haystack, $noteSearch) !== false
            : stripos($haystack, $noteSearch) !== false;
        if (!$matched) {
            continue;
        }
    }
    $filteredProjectNotes[] = $note;
}


// =========================================================
// 2. Members
// =========================================================
$members = array();

$sql = "
    SELECT
        s.id            AS student_id,
        s.student_number,
        s.major,
        s.grade_level,
        c.class_code,
        u.username      AS name,
        gm.role,
        (SELECT COUNT(*) FROM `Tasks` t
            WHERE t.assigned_to = s.id
              AND t.status = 'Completed') AS done_tasks,
        (SELECT COUNT(*) FROM `Tasks` t2
            WHERE t2.assigned_to = s.id) AS total_tasks,
        (SELECT COUNT(DISTINCT CONCAT(
                LOWER(TRIM(f.file_name)), '|', COALESCE(f.task_id, 0)
            ))
            FROM `Files` f
            WHERE f.uploader_id = s.id
              AND f.task_id IS NOT NULL) AS deliverables,
        GREATEST(
            COALESCE((
                SELECT MAX(f2.uploaded_at)
                FROM `Files` f2
                WHERE f2.uploader_id = s.id AND f2.task_id IS NOT NULL
            ), '1970-01-01 00:00:00'),
            COALESCE((
                SELECT MAX(t3.completed_at)
                FROM `Tasks` t3
                WHERE t3.assigned_to = s.id AND t3.completed_at IS NOT NULL
            ), '1970-01-01 00:00:00')
        ) AS last_active
    FROM `Group_Members` gm
    INNER JOIN `Students` s ON s.id = gm.student_id
    INNER JOIN `Users`    u ON u.id = s.user_id
    LEFT JOIN `classes`   c ON c.id = s.class_id
    WHERE gm.group_id = ?
    ORDER BY gm.role ASC, s.id
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $members[] = $row;
}
mysqli_stmt_close($stmt);

$leaderName = '';
foreach ($members as $member) {
    if ($member['role'] === 'leader') {
        $leaderName = $member['name'];
        break;
    }
}


// =========================================================
// 3. Progress
// =========================================================

// Overall：完成任务 / 总任务
$doneTasks = 0;
$rs = mysqli_query($conn, "SELECT COUNT(*) AS c FROM `Tasks` WHERE group_id = " . $teamId . " AND status = 'Completed'");
if ($rs) { $rc = mysqli_fetch_assoc($rs); $doneTasks = (int)$rc['c']; mysqli_free_result($rs); }

$totalTasks = 0;
$rs = mysqli_query($conn, "SELECT COUNT(*) AS c FROM `Tasks` WHERE group_id = " . $teamId);
if ($rs) { $rc = mysqli_fetch_assoc($rs); $totalTasks = (int)$rc['c']; mysqli_free_result($rs); }

$overallPercent = $totalTasks > 0 ? (int)round($doneTasks / $totalTasks * 100) : 0;

$overdueTaskCount = 0;
$stmt = mysqli_prepare($conn, "
    SELECT COUNT(*) AS c
    FROM `Tasks`
    WHERE group_id = ?
      AND status <> 'Completed'
      AND due_date < CURDATE()
");
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($rs);
$overdueTaskCount = (int) $row['c'];
mysqli_stmt_close($stmt);

// Roster Locked：有 leader 就认为锁了
$rosterLocked = !empty($team['leader_id']) ? $team['formed_at'] : null;

// Leader Elected：从 Activities 里找 'elected' 记录
$leaderElectedAt = null;
$stmt = mysqli_prepare($conn, "
    SELECT created_at FROM `Activities`
    WHERE group_id = ? AND action = 'elected'
    ORDER BY created_at DESC LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($rs);
if ($row) { $leaderElectedAt = $row['created_at']; }
mysqli_stmt_close($stmt);

// Last Activity
$lastActivity = null;
$stmt = mysqli_prepare($conn, "
    SELECT MAX(created_at) AS last_at FROM `Activities` WHERE group_id = ?
");
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($rs);
if ($row && !empty($row['last_at'])) { $lastActivity = $row['last_at']; }
mysqli_stmt_close($stmt);

// =========================================================
// 4. Tasks
// =========================================================
$tasks = array();

$sql = "
    SELECT
        t.id,
        t.title,
        t.priority,
        t.status,
        t.due_date,
        t.assigned_to,
        (SELECT COUNT(*) FROM `Files` f WHERE f.task_id = t.id) AS attachment_count,
        au.username AS owner_name
    FROM `Tasks` t
    LEFT JOIN `Students` s ON s.id = t.assigned_to
    LEFT JOIN `Users`    au ON au.id = s.user_id
    WHERE t.group_id = ?
    ORDER BY
        CASE t.status
            WHEN 'In Progress' THEN 1
            WHEN 'Pending'     THEN 2
            WHEN 'Completed'   THEN 3
            ELSE 4
        END,
        t.due_date
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $tasks[] = $row;
}
mysqli_stmt_close($stmt);

$openTasks = array();
$completedTasks = array();
foreach ($tasks as $task) {
    if ($task['status'] === 'Completed') {
        $completedTasks[] = $task;
    } else {
        $openTasks[] = $task;
    }
}

usort($completedTasks, function ($a, $b) {
    $ad = $a['due_date'] ? strtotime($a['due_date']) : 0;
    $bd = $b['due_date'] ? strtotime($b['due_date']) : 0;

    if ($bd == $ad) {
        return 0;
    }

    return ($bd > $ad) ? 1 : -1;
});


// =========================================================
// 5. Files
// =========================================================
$files = array();

$sql = "
    SELECT
        f.id,
        f.file_name,
        f.file_size,
        f.uploaded_at,
        f.status,
        f.task_id,
        f.uploader_id,
        t.title AS task_title,
        u.username AS owner_name
    FROM `Files` f
    INNER JOIN `Tasks` t ON t.id = f.task_id
    LEFT JOIN `Students` s ON s.id = f.uploader_id
    LEFT JOIN `Users`    u ON u.id = s.user_id
    WHERE f.group_id = ?
      AND f.task_id IS NOT NULL
    ORDER BY f.uploaded_at DESC, f.id DESC
    LIMIT 30
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $files[] = $row;
}
mysqli_stmt_close($stmt);

$attachmentGroups = array();
foreach ($files as $f) {
    $key = strtolower(trim($f['file_name'])) . '|' . (int) $f['uploader_id'] . '|' . (int) $f['task_id'];
    if (!isset($attachmentGroups[$key])) {
        $f['version_count'] = 1;
        $attachmentGroups[$key] = $f;
    } else {
        $attachmentGroups[$key]['version_count']++;
    }
}
$attachmentGroups = array_values($attachmentGroups);


// =========================================================
// 6. Recent Activity
// =========================================================
$activities = array();

$sql = "
    SELECT
        a.id,
        a.actor_id,
        a.group_id,
        a.project_id,
        a.detail,
        a.action,
        a.created_at,
        u.username AS actor_name,
        g.name     AS team_name,
        p.name     AS project_name
    FROM `Activities` a
    LEFT JOIN `Users` u ON u.id = a.actor_id
    LEFT JOIN `Groups` g ON g.id = a.group_id
    LEFT JOIN `Projects` p ON p.id = a.project_id
    WHERE a.group_id = ?
    ORDER BY a.created_at DESC, a.id DESC
    LIMIT 300
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $activities[] = $row;
}
mysqli_stmt_close($stmt);

// Files and tasks used to resolve activity objects.
$activityFileMap = array();
$stmt = mysqli_prepare($conn, "
    SELECT id, file_name, uploaded_at, task_id
    FROM `Files`
    WHERE group_id = ?
    ORDER BY uploaded_at DESC, id DESC
");
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($file = mysqli_fetch_assoc($rs)) {
    $key = strtolower(trim($file['file_name']));
    $activityFileMap[$key][] = $file;
}
mysqli_stmt_close($stmt);

$activityTaskMap = array();
$stmt = mysqli_prepare($conn, "SELECT id, title FROM `Tasks` WHERE group_id = ?");
mysqli_stmt_bind_param($stmt, "i", $teamId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($task = mysqli_fetch_assoc($rs)) {
    $activityTaskMap[strtolower(trim($task['title']))] = array(
            'id'    => (int) $task['id'],
            'title' => $task['title'],
    );
}
mysqli_stmt_close($stmt);

if (!function_exists('parseTeamActivity')) {
    function parseTeamActivity($activity, $fileMap, $taskMap)
    {
        $detail = (string) $activity['detail'];
        $action = strtolower((string) $activity['action']);
        $createdTs = strtotime($activity['created_at']);

        $fileNames = array();
        $taskTitle = null;
        $status = null;

        if (preg_match('/uploaded\s+(.+?)\s+to\s+task\s+"/i', $detail, $m)) {
            $fileNames[] = trim($m[1], "\" '");
        }
        if (preg_match('/task file\s+"([^"]+)"/i', $detail, $m)) {
            $fileNames[] = trim($m[1]);
        }
        if (preg_match('/uploaded\s+shared file\s+"([^"]+)"/i', $detail, $m)) {
            $fileNames[] = trim($m[1]);
        }
        if (preg_match('/marked file\s+(.+?)\s+as\s+(accepted|rejected)/i', $detail, $m)) {
            $fileNames[] = trim($m[1], "\" '");
            $status = ucfirst(strtolower($m[2]));
        }
        if (count($fileNames) === 0 && preg_match('/^uploaded\s+(.+)$/i', $detail, $m)) {
            $fileNames[] = trim($m[1], "\" '");
        }
        if (count($fileNames) === 0 && preg_match('/file\s+"([^"]+)"/i', $detail, $m)) {
            $fileNames[] = trim($m[1]);
        }
        if (count($fileNames) === 0) {
            foreach ($fileMap as $rows) {
                if (!empty($rows[0]['file_name'])
                        && stripos($detail, $rows[0]['file_name']) !== false) {
                    $fileNames[] = $rows[0]['file_name'];
                    break;
                }
            }
        }

        if (preg_match('/task\s+"([^"]+)"/i', $detail, $m)) {
            $taskTitle = $m[1];
        } else {
            foreach ($taskMap as $taskData) {
                if ($taskData['title'] !== ''
                        && stripos($detail, $taskData['title']) !== false) {
                    $taskTitle = $taskData['title'];
                    break;
                }
            }
        }

        $file = null;
        foreach ($fileNames as $name) {
            $key = strtolower(trim($name));
            $candidates = isset($fileMap[$key]) ? $fileMap[$key] : null;

            if ($candidates === null) {
                $base = strtolower(pathinfo($name, PATHINFO_FILENAME));
                foreach ($fileMap as $rows) {
                    if (!empty($rows[0]['file_name'])
                            && strtolower(pathinfo($rows[0]['file_name'], PATHINFO_FILENAME)) === $base) {
                        $candidates = $rows;
                        break;
                    }
                }
            }

            if ($candidates === null) {
                continue;
            }

            $best = null;
            $bestDiff = PHP_INT_MAX;
            foreach ($candidates as $candidate) {
                $diff = abs(strtotime($candidate['uploaded_at']) - $createdTs);
                if ($diff < $bestDiff) {
                    $bestDiff = $diff;
                    $best = $candidate;
                }
            }
            if ($best) {
                $file = $best;
                break;
            }
        }

        $taskId = null;
        if ($taskTitle !== null) {
            $taskKey = strtolower(trim($taskTitle));
            if (isset($taskMap[$taskKey])) {
                $taskId = (int) $taskMap[$taskKey]['id'];
            }
        }

        if ($action === 'deleted' || stripos($detail, 'deleted ') === 0) {
            $category = 'cleanup';
        } elseif ($status !== null || stripos($detail, 'marked file') !== false) {
            $category = 'reviews';
        } elseif (count($fileNames) > 0 || $action === 'uploaded') {
            $category = 'files';
        } elseif ($taskTitle !== null || preg_match('/\btask\b/i', $detail)) {
            $category = 'tasks';
        } else {
            $category = 'team';
        }

        return array(
                'raw'         => $activity,
                'category'    => $category,
                'file'        => $file,
                'file_name'   => $file ? $file['file_name'] : (isset($fileNames[0]) ? $fileNames[0] : ''),
                'task_id'     => $taskId,
                'task_title'  => $taskTitle,
                'status'      => $status,
                'actor_id'    => (int) $activity['actor_id'],
                'actor_name'  => $activity['actor_name'] ?: 'Unknown',
                'created_at'  => $activity['created_at'],
                'group_id'    => (int) $activity['group_id'],
                'project_id'  => (int) $activity['project_id'],
                'team_name'   => $activity['team_name'] ?: '',
                'project_name'=> $activity['project_name'] ?: '',
        );
    }
}

if (!function_exists('mergeActivityItems')) {
    function mergeActivityItems($items)
    {
        $merged = array();
        foreach ($items as $item) {
            $lastIndex = count($merged) - 1;
            $isUpload  = ($item['category'] === 'files'
                    && strtolower((string) $item['raw']['action']) === 'uploaded');

            if ($isUpload && $lastIndex >= 0
                    && $merged[$lastIndex]['category'] === 'files'
                    && strtolower((string) $merged[$lastIndex]['raw']['action']) === 'uploaded'
                    && $merged[$lastIndex]['actor_id'] === $item['actor_id']) {
                $merged[$lastIndex]['uploads'][] = $item;
            } else {
                $item['uploads'] = array($item);
                $merged[] = $item;
            }
        }
        return $merged;
    }
}

$parsedActivities = array();
$cleanupActivities = array();

foreach ($activities as $activity) {
    $parsed = parseTeamActivity($activity, $activityFileMap, $activityTaskMap);
    if ($parsed['category'] === 'cleanup') {
        $cleanupActivities[] = $parsed;
    } else {
        $parsedActivities[] = $parsed;
    }
}

$activityType = isset($_GET['atype']) ? trim($_GET['atype']) : 'all';
$validActivityTypes = array('all', 'files', 'tasks', 'reviews', 'team');
if (!in_array($activityType, $validActivityTypes, true)) {
    $activityType = 'all';
}

$categories = array('files', 'tasks', 'reviews', 'team');
$categoryItems = array('files' => array(), 'tasks' => array(), 'reviews' => array(), 'team' => array());
foreach ($parsedActivities as $item) {
    $categoryItems[$item['category']][] = $item;
}

$activityCounts = array('all' => count(mergeActivityItems($parsedActivities)));
foreach ($categories as $category) {
    $activityCounts[$category] = count(mergeActivityItems($categoryItems[$category]));
}

$mergedActivities = mergeActivityItems($parsedActivities);

if (!function_exists('taskDueInfo')) {
    function taskDueInfo($dueDate, $status)
    {
        if (empty($dueDate)) {
            return array('date' => '—', 'label' => '', 'class' => '');
        }

        $days = (int) round(
                (strtotime($dueDate) - strtotime(date('Y-m-d'))) / 86400
        );

        $label = '';
        $class = '';

        if ($status !== 'Completed') {
            if ($days < 0) {
                $label = 'Overdue ' . abs($days) . 'd';
                $class = 'overdue';
            } elseif ($days === 0) {
                $label = 'Today';
                $class = 'today';
            } elseif ($days === 1) {
                $label = 'Tomorrow';
                $class = 'soon';
            } else {
                $label = 'In ' . $days . 'd';
                $class = 'soon';
            }
        }

        return array(
                'date'  => date('d M Y', strtotime($dueDate)),
                'label' => $label,
                'class' => $class,
        );
    }
}

$memberPalette = array('#EFEDE8', '#E4E1DB', '#DAD6CF');

if (!function_exists('memberInitials')) {
    function memberInitials($name)
    {
        $parts = preg_split('/\s+/', trim((string) $name));
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
        }
        return strtoupper(substr((string) $name, 0, 2));
    }
}

if (!function_exists('memberAvatarBg')) {
    function memberAvatarBg($name, $palette)
    {
        return $palette[abs(crc32((string) $name)) % count($palette)];
    }
}

$selectedMemberId = isset($_GET['member']) ? (int) $_GET['member'] : 0;
$selectedMember   = null;

foreach ($members as $m) {
    if ((int) $m['student_id'] === $selectedMemberId) {
        $selectedMember = $m;
        break;
    }
}

if (!$selectedMember && count($members) > 0) {
    foreach ($members as $m) {
        if ($m['role'] === 'leader') {
            $selectedMember = $m;
            break;
        }
    }
    if (!$selectedMember) {
        $selectedMember = $members[0];
    }
    $selectedMemberId = (int) $selectedMember['student_id'];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($team['team_name']); ?> | TeamBox</title>
    <link rel="stylesheet" href="teacher.css?v=<?= filemtime('teacher.css') ?>">
    <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime('assets/css/theme.css') ?>">
    <link rel="stylesheet" href="assets/css/soft-glass.css?v=<?= filemtime('assets/css/soft-glass.css') ?>">
    <link rel="stylesheet" href="assets/css/team_detail.css?v=<?= filemtime('assets/css/team_detail.css') ?>">
    <link rel="stylesheet" href="teacher_ui.css?v=<?= filemtime('teacher_ui.css') ?>">

</head>
<body class="sg-teacher">

<?php include 'teacher_nav.php'; ?>

<main class="main">
    <div class="content">

        <a href="teacher_teams.php" class="back">← Back to Teams</a>

        <div class="page-head">
            <div>
                <h1><?php echo htmlspecialchars($team['team_name']); ?></h1>
                <div class="meta">
                    Leader: <?php echo htmlspecialchars($leaderName ?: '—'); ?>
                    · <?php echo count($members); ?> / <?php echo (int) $team['max_members']; ?> members
                </div>
            </div>
            <div class="page-head-actions">
                <span class="status-label status-<?php echo $statusClass; ?>">
                    <?php echo htmlspecialchars($statusLabel); ?>
                </span>
                <?php if ($isPending): ?>
                    <a href="teacher_review.php#requests" class="btn-secondary">Review Request</a>
                <?php elseif ($canMessage): ?>
                    <a href="teacher_messages.php?group_id=<?php echo (int) $team['id']; ?>"
                       class="btn-secondary">Message Team</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($isPending): ?>
            <div class="team-notice">
                This team is waiting for your approval. Group chat becomes available after the request is accepted.
            </div>
        <?php endif; ?>

        <?php
        $courseLine = trim(
                (!empty($team['course_code']) ? $team['course_code'] . ' · ' : '')
                . (!empty($team['course_name']) ? $team['course_name'] : '')
        );
        ?>
        <div class="overview-pair">
            <section>
                <h2>Project</h2>
                <div class="card project-card">
                    <div class="project-head">
                        <div>
                            <a class="project-title" href="project_detail.php?id=<?php echo (int) $team['project_id']; ?>">
                                <?php echo htmlspecialchars($team['project_name']); ?>
                            </a>
                            <div class="project-subtitle">
                                <?php echo htmlspecialchars($team['project_category']); ?>
                                <?php if ($courseLine !== ''): ?>
                                    · <?php echo htmlspecialchars($courseLine); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <a class="project-open" href="project_detail.php?id=<?php echo (int) $team['project_id']; ?>">
                            Open
                        </a>
                    </div>

                    <div class="project-facts">
                        <div class="project-fact">
                            <span>Supervisor</span>
                            <strong><?php echo htmlspecialchars($team['project_supervisor'] ?: '—'); ?></strong>
                        </div>
                        <div class="project-fact">
                            <span>Period</span>
                            <strong>
                                <?php echo date('M Y', strtotime($team['period_start'])); ?>
                                – <?php echo date('M Y', strtotime($team['period_end'])); ?>
                            </strong>
                        </div>
                        <div class="project-fact">
                            <span>Deadline</span>
                            <strong>
                                <?php echo date('d M Y', strtotime($team['period_end'])); ?>
                                <?php if ($projectDeadlineLabel !== ''): ?>
                                    <small><?php echo htmlspecialchars($projectDeadlineLabel); ?></small>
                                <?php endif; ?>
                            </strong>
                        </div>
                        <div class="project-fact">
                            <span>Current phase</span>
                            <strong>
                                <?php echo $currentPhase ? htmlspecialchars($currentPhase['name']) : '—'; ?>
                                <?php if ($phaseTiming !== ''): ?>
                                    <small><?php echo htmlspecialchars($phaseTiming); ?></small>
                                <?php endif; ?>
                            </strong>
                        </div>
                    </div>
                </div>
            </section>

            <section>
                <h2>Members</h2>
                <p class="member-note">Counts are context, not a score.</p>

                <?php if (count($members) === 0): ?>
                    <div class="card attachment-empty">No members yet.</div>
                <?php else: ?>
                    <div class="card members-card">
                        <div class="members-layout">
                            <div class="member-switcher">
                                <?php foreach ($members as $m): ?>
                                    <?php
                                    $memberId   = (int) $m['student_id'];
                                    $isActive   = ($memberId === $selectedMemberId);
                                    $nameParts  = preg_split('/\s+/', trim($m['name']));
                                    $shortName  = $nameParts[0];
                                    $avatarBg   = memberAvatarBg($m['name'], $memberPalette);
                                    ?>
                                    <button type="button"
                                            class="member-switch <?php echo $isActive ? 'active' : ''; ?>"
                                            data-member="<?php echo $memberId; ?>"
                                            aria-pressed="<?php echo $isActive ? 'true' : 'false'; ?>">
                        <span class="member-switch-avatar" style="background: <?php echo $avatarBg; ?>;">
                            <?php echo htmlspecialchars(memberInitials($m['name'])); ?>
                        </span>
                                        <span class="member-switch-name" title="<?php echo htmlspecialchars($m['name']); ?>">
                            <?php echo htmlspecialchars($shortName); ?>
                        </span>
                                        <?php if ($m['role'] === 'leader'): ?>
                                            <span class="member-switch-role">Leader</span>
                                        <?php endif; ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <div class="member-detail">
                                <?php foreach ($members as $m): ?>
                                    <?php
                                    $memberId  = (int) $m['student_id'];
                                    $isActive  = ($memberId === $selectedMemberId);
                                    $done      = (int) $m['done_tasks'];
                                    $total     = (int) $m['total_tasks'];
                                    $pct       = $total > 0 ? (int) round($done / $total * 100) : 0;
                                    $lastAt    = (string) $m['last_active'];
                                    $lastLabel = ($lastAt === '' || strpos($lastAt, '1970-') === 0)
                                            ? '—'
                                            : timeAgo($lastAt);
                                    ?>
                                    <div class="member-panel"
                                         data-member-panel="<?php echo $memberId; ?>"
                                            <?php echo $isActive ? '' : 'hidden'; ?>>
                                        <div class="member-panel-head">
                                            <div class="member-avatar-lg"
                                                 style="background: <?php echo memberAvatarBg($m['name'], $memberPalette); ?>;">
                                                <?php echo htmlspecialchars(memberInitials($m['name'])); ?>
                                            </div>
                                            <div>
                                                <h3>
                                                    <?php echo htmlspecialchars($m['name']); ?>
                                                    <?php if ($m['role'] === 'leader'): ?>
                                                        <span class="member-role">Leader</span>
                                                    <?php endif; ?>
                                                </h3>
                                                <p>
                                                    <?php echo htmlspecialchars($m['student_number']); ?>
                                                    · <?php echo htmlspecialchars(formatClass($m['major'], $m['grade_level'], isset($m['class_code']) ? $m['class_code'] : null)); ?>
                                                </p>
                                            </div>
                                        </div>

                                        <div class="member-metrics">
                                            <div class="member-metric">
                                                <span>Tasks Completed</span>
                                                <strong><?php echo $done; ?> / <?php echo $total; ?></strong>
                                                <div class="member-bar">
                                                    <i style="width: <?php echo $pct; ?>%;"></i>
                                                </div>
                                            </div>
                                            <div class="member-metric">
                                                <span>Deliverables</span>
                                                <strong><?php echo (int) $m['deliverables']; ?></strong>
                                            </div>
                                            <div class="member-metric">
                                                <span>Last Active</span>
                                                <strong><?php echo htmlspecialchars($lastLabel); ?></strong>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

            </section>

            <section>
                <h2>Team Overview</h2>
                <div class="card team-overview-card">
                    <div class="overview-metrics">
                        <div class="overview-metric">
                            <div class="metric-label">Overall</div>
                            <div class="metric-value"><?php echo $overallPercent; ?>%</div>
                            <div class="metric-bar">
                                <span style="width: <?php echo $overallPercent; ?>%;"></span>
                            </div>
                        </div>
                        <div class="overview-metric">
                            <div class="metric-label">Tasks Completed</div>
                            <div class="metric-value"><?php echo $doneTasks; ?> / <?php echo $totalTasks; ?></div>
                        </div>
                        <div class="overview-metric <?php echo $overdueTaskCount > 0 ? 'danger' : ''; ?>">
                            <div class="metric-label">Overdue Tasks</div>
                            <div class="metric-value"><?php echo $overdueTaskCount; ?></div>
                        </div>
                        <div class="overview-metric">
                            <div class="metric-label">Members</div>
                            <div class="metric-value">
                                <?php echo count($members); ?> / <?php echo (int) $team['max_members']; ?>
                            </div>
                        </div>
                    </div>

                    <div class="team-overview-meta">
                        <span><strong>Team ID</strong> #<?php echo (int) $team['id']; ?></span>
                        <span>
                            <strong>Formed</strong>
                            <?php echo $team['formed_at'] ? date('d M Y', strtotime($team['formed_at'])) : '—'; ?>
                        </span>
                        <span>
                            <strong>Roster locked</strong>
                            <?php echo $rosterLocked ? date('d M Y', strtotime($rosterLocked)) : '—'; ?>
                        </span>
                        <span>
                            <strong>Leader elected</strong>
                            <?php echo $leaderElectedAt ? date('d M Y', strtotime($leaderElectedAt)) : '—'; ?>
                        </span>
                        <span><strong>Last activity</strong> <?php echo htmlspecialchars(timeAgo($lastActivity)); ?></span>
                    </div>
                </div>
            </section>
        </div>

        <h2><?= $team['topic_mode'] === 'Self' ? 'Project Title' : 'Team Topic' ?></h2>
        <p class="muted" style="margin-bottom: 12px;">
            <?= $team['topic_mode'] === 'Self'
                    ? 'The latest project title submitted by this team.'
                    : 'Topic rule from the project and this team’s latest selection.' ?>
        </p>
        <div class="team-topic-card">
            <div>
                <?php if ($team['topic_mode'] === 'Fixed' && $assignedFixedTopic): ?>
                    <h3><?= htmlspecialchars($assignedFixedTopic['title']) ?></h3>
                    <p><?= nl2br(htmlspecialchars((string) $assignedFixedTopic['description'])) ?></p>
                    <p class="assigned-note">Teacher-assigned topic · no approval required</p>
                <?php elseif ($teamTopic): ?>
                    <h3><?= htmlspecialchars($teamTopic['topic_title']) ?></h3>
                    <p><?= nl2br(htmlspecialchars((string) $teamTopic['topic_description'])) ?></p>
                    <p style="margin-top:6px;">
                        Version <?= (int) $teamTopic['version'] ?> ·
                        <?= htmlspecialchars(topicProposalStatusLabel($teamTopic['status'])) ?>
                        · Submitted <?= date('d M Y H:i', strtotime($teamTopic['submitted_at'])) ?>
                    </p>
                    <?php if (!empty($teamTopic['review_note'])): ?>
                        <p class="feedback-note"><strong>Teacher feedback:</strong> <?= nl2br(htmlspecialchars($teamTopic['review_note'])) ?></p>
                    <?php endif; ?>
                <?php elseif ($team['topic_mode'] === 'Fixed'): ?>
                    <h3>Fixed topic not configured</h3>
                    <p>The supervisor has not added the fixed project topic yet.</p>
                <?php else: ?>
                    <h3>No topic submitted</h3>
                    <p>The team leader has not submitted a topic proposal yet.</p>
                <?php endif; ?>
            </div>
            <span class="team-topic-mode"><?= htmlspecialchars(topicModeLabel($team['topic_mode'])) ?></span>
        </div>

        <!-- Project milestones (teacher, read-only) -->
        <h2>Project Milestones</h2>
        <p class="muted" style="margin-bottom: 12px;">
            Read-only project phases set by the supervisor.
        </p>
        <div class="card milestone-card">
            <?php if (count($projectMilestones) === 0): ?>
                <div class="milestone-empty">No project milestones yet.</div>
            <?php else: ?>
                <div class="milestone-head">
                    <span>Milestone</span>
                    <span>Dates</span>
                    <span>Progress</span>
                    <span>Status</span>
                </div>
                <?php foreach ($projectMilestones as $milestone): ?>
                    <?php
                    $milestoneClass = strtolower(str_replace(
                            array(' ', '_'),
                            '-',
                            $milestone['status']
                    ));
                    ?>
                    <div class="milestone-row">
                        <div class="milestone-name"><?php echo htmlspecialchars($milestone['name']); ?></div>
                        <div class="milestone-dates">
                            <?php echo date('d M Y', strtotime($milestone['start_date'])); ?>
                            – <?php echo date('d M Y', strtotime($milestone['end_date'])); ?>
                        </div>
                        <div class="milestone-progress">
                            <span class="milestone-bar">
                                <i style="width: <?php echo (int) $milestone['progress']; ?>%;"></i>
                            </span>
                            <span><?php echo (int) $milestone['progress']; ?>%</span>
                        </div>
                        <div>
                            <span class="milestone-status status-dot <?php echo $milestoneClass; ?>" data-state="<?php echo htmlspecialchars($milestoneClass); ?>">
                                <?php echo htmlspecialchars($milestone['status']); ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Weekly goals (teacher, read-only) -->
        <h2 id="weekly-goals">Weekly Goals</h2>
        <p class="muted" style="margin-bottom: 12px;">
            Read-only goals created by this team. Unfinished goals carry over automatically each week.
        </p>

        <div class="team-weekly-summary">
            <div><span>Total</span><strong><?= $weeklyGoalTotal ?></strong></div>
            <div><span>Completed</span><strong><?= $weeklyGoalCompleted ?></strong></div>
            <div><span>Incomplete</span><strong><?= $weeklyGoalIncomplete ?></strong></div>
            <div><span>Completion</span><strong><?= $weeklyGoalPercent ?>%</strong></div>
        </div>

        <?php if ($weeklyGoalTotal > 0): ?>
            <form method="get" action="team_detail.php#weekly-goals" class="team-weekly-filters">
                <input type="hidden" name="id" value="<?= (int) $teamId ?>">
                <?php if ($activityType !== 'all'): ?>
                    <input type="hidden" name="atype" value="<?= htmlspecialchars($activityType, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <?php if ($noteCategory !== 'all'): ?>
                    <input type="hidden" name="note_category" value="<?= htmlspecialchars($noteCategory, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <?php if ($noteSearch !== ''): ?>
                    <input type="hidden" name="note_search" value="<?= htmlspecialchars($noteSearch, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <label>
                    <span>Week</span>
                    <select name="goal_week">
                        <option value="">All weeks</option>
                        <?php foreach ($weeklyGoalWeeks as $weekOption): ?>
                            <option value="<?= htmlspecialchars($weekOption, ENT_QUOTES, 'UTF-8') ?>" <?= $goalWeek === $weekOption ? 'selected' : '' ?>>
                                <?= date('d M', strtotime($weekOption)) ?> – <?= date('d M Y', strtotime($weekOption . ' +6 days')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span>Status</span>
                    <select name="goal_status">
                        <option value="all" <?= $goalStatus === 'all' ? 'selected' : '' ?>>All</option>
                        <option value="completed" <?= $goalStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="incomplete" <?= $goalStatus === 'incomplete' ? 'selected' : '' ?>>Incomplete</option>
                    </select>
                </label>
                <button type="submit" class="btn-secondary">Apply</button>
                <?php if ($weeklyGoalHasFilters): ?>
                    <a class="btn-secondary team-weekly-reset" href="team_detail.php?id=<?= (int) $teamId ?>#weekly-goals">Reset</a>
                <?php endif; ?>
            </form>
        <?php endif; ?>

        <div class="card team-weekly-card">
            <?php if ($weeklyGoalTotal === 0): ?>
                <div class="team-weekly-empty">
                    <strong>No weekly goals yet</strong>
                    <p>This team has not created any weekly goals.</p>
                </div>
            <?php elseif (count($filteredWeeklyGoals) === 0): ?>
                <div class="team-weekly-empty">
                    <strong>No goals match these filters</strong>
                    <p>Try another week or status.</p>
                </div>
            <?php else: ?>
                <?php foreach ($groupedWeeklyGoals as $weekStart => $weekGoals): ?>
                    <?php
                    $weekDone = 0;
                    foreach ($weekGoals as $weekGoal) {
                        if ((int) $weekGoal['is_completed'] === 1) {
                            $weekDone++;
                        }
                    }
                    ?>
                    <section class="team-week-group">
                        <header class="team-week-head">
                            <strong>
                                <?= date('d M', strtotime($weekStart)) ?> – <?= date('d M Y', strtotime($weekStart . ' +6 days')) ?>
                            </strong>
                            <span><?= $weekDone ?> / <?= count($weekGoals) ?> completed</span>
                        </header>
                        <?php foreach ($weekGoals as $goal): ?>
                            <article class="team-weekly-goal <?= (int) $goal['is_completed'] === 1 ? 'completed' : 'incomplete' ?>">
                                <div class="team-weekly-goal-main">
                                    <div class="team-weekly-goal-title">
                                        <h3><?= htmlspecialchars($goal['title']) ?></h3>
                                        <span class="team-goal-status <?= (int) $goal['is_completed'] === 1 ? 'completed' : 'incomplete' ?>">
                                            <?= (int) $goal['is_completed'] === 1 ? 'Completed' : 'Incomplete' ?>
                                        </span>
                                        <?php if (!empty($goal['source_goal_id'])): ?>
                                            <span class="team-goal-carried">Carried over</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($goal['notes'])): ?>
                                        <p><?= nl2br(htmlspecialchars($goal['notes'])) ?></p>
                                    <?php endif; ?>
                                    <small>
                                        Created by <?= htmlspecialchars($goal['creator_name'] ?: 'Group member') ?>
                                        <?php if ((int) $goal['is_completed'] === 1): ?>
                                            · Completed by <?= htmlspecialchars($goal['completed_by_name'] ?: 'Group member') ?>
                                            <?php if (!empty($goal['completed_at'])): ?>
                                                · <?= date('d M Y H:i', strtotime($goal['completed_at'])) ?>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </small>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Project notes / wiki (group notes only, read-only) -->
        <h2 id="project-notes">Project Notes</h2>
        <p class="muted" style="margin-bottom: 12px;">
            Read-only group notes shared by this team. Private student memos are not visible to teachers.
        </p>

        <div class="team-notes-toolbar">
            <span><strong><?= $projectNoteTotal ?></strong> group note<?= $projectNoteTotal === 1 ? '' : 's' ?></span>
            <span class="team-notes-categories">
                <?php foreach ($noteCategories as $category): ?>
                    <span><?= htmlspecialchars($category) ?>: <?= (int) $projectNoteCategoryCounts[$category] ?></span>
                <?php endforeach; ?>
            </span>
        </div>

        <?php if ($projectNoteTotal > 0): ?>
            <form method="get" action="team_detail.php#project-notes" class="team-notes-filters">
                <input type="hidden" name="id" value="<?= (int) $teamId ?>">
                <?php if ($activityType !== 'all'): ?>
                    <input type="hidden" name="atype" value="<?= htmlspecialchars($activityType, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <?php if ($goalWeek !== ''): ?>
                    <input type="hidden" name="goal_week" value="<?= htmlspecialchars($goalWeek, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <?php if ($goalStatus !== 'all'): ?>
                    <input type="hidden" name="goal_status" value="<?= htmlspecialchars($goalStatus, ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <label>
                    <span>Category</span>
                    <select name="note_category">
                        <option value="all" <?= $noteCategory === 'all' ? 'selected' : '' ?>>All</option>
                        <?php foreach ($noteCategories as $category): ?>
                            <option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>" <?= $noteCategory === $category ? 'selected' : '' ?>>
                                <?= htmlspecialchars($category) ?> (<?= (int) $projectNoteCategoryCounts[$category] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="team-notes-search">
                    <span>Search</span>
                    <input type="search" name="note_search" maxlength="100" value="<?= htmlspecialchars($noteSearch, ENT_QUOTES, 'UTF-8') ?>" placeholder="Title, content, or author">
                </label>
                <button type="submit" class="btn-secondary">Apply</button>
                <?php if ($projectNoteHasFilters): ?>
                    <a class="btn-secondary team-weekly-reset" href="team_detail.php?id=<?= (int) $teamId ?>#project-notes">Reset</a>
                <?php endif; ?>
            </form>
        <?php endif; ?>

        <?php if ($projectNoteTotal === 0): ?>
            <div class="card team-notes-empty">
                <strong>No group notes yet</strong>
                <p>This team has not added any shared project notes.</p>
            </div>
        <?php elseif (count($filteredProjectNotes) === 0): ?>
            <div class="card team-notes-empty">
                <strong>No notes match these filters</strong>
                <p>Try another category or search phrase.</p>
            </div>
        <?php else: ?>
            <div class="team-notes-grid">
                <?php foreach ($filteredProjectNotes as $note): ?>
                    <?php
                    $categoryClass = strtolower(str_replace(' ', '-', $note['category']));
                    ?>
                    <article class="card team-note-card">
                        <span class="team-note-category category-<?= htmlspecialchars($categoryClass, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($note['category']) ?>
                        </span>
                        <h3><?= htmlspecialchars($note['title']) ?></h3>
                        <div class="team-note-content"><?= nl2br(htmlspecialchars($note['content'])) ?></div>
                        <?php if (!empty($note['reference_url'])): ?>
                            <a class="team-note-reference" href="<?= htmlspecialchars($note['reference_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                                Open reference ↗
                            </a>
                        <?php endif; ?>
                        <footer>
                            By <?= htmlspecialchars($note['author']) ?>
                            · Updated <?= date('d M Y H:i', strtotime($note['updated_at'])) ?>
                        </footer>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($isPending): ?>
            <div class="pending-lock">
                <strong>Approval required</strong>
                <p>Team tasks, attachments and activity are locked until this group is approved.</p>
            </div>
        <?php else: ?>

            <!-- Tasks -->
            <h2 id="tasks">Tasks</h2>
            <div class="task-toolbar">
                <span><strong><?php echo count($openTasks); ?></strong> open</span>
                <span class="task-dot">·</span>
                <span class="<?php echo $overdueTaskCount > 0 ? 'danger' : ''; ?>">
                <strong><?php echo $overdueTaskCount; ?></strong> overdue
            </span>
                <span class="task-dot">·</span>
                <span><strong><?php echo count($completedTasks); ?></strong> completed</span>
            </div>

            <div class="card task-card">
                <?php if (count($openTasks) === 0): ?>
                    <div class="muted" style="text-align: center; padding: 30px;">
                        No open tasks — all tasks are completed.
                    </div>
                <?php else: ?>
                    <div class="task-head-row">
                        <span>Task</span>
                        <span>Due</span>
                        <span>Files</span>
                        <span>Status</span>
                    </div>

                    <?php foreach ($openTasks as $t): ?>
                        <?php
                        $due          = taskDueInfo($t['due_date'], $t['status']);
                        $statusClass  = strtolower(str_replace(array(' ', '_'), '-', $t['status']));
                        $isOverdue    = ($due['class'] === 'overdue');
                        ?>
                        <div class="task-row <?php echo $isOverdue ? 'is-overdue' : ''; ?>">
                            <div class="task-main">
                                <div class="task-name"><?php echo htmlspecialchars($t['title']); ?></div>
                                <div class="task-owner">
                                    Assigned to <?php echo htmlspecialchars($t['owner_name'] ?: 'Unassigned'); ?>
                                </div>
                            </div>
                            <div class="task-due">
                                <div class="task-due-date"><?php echo htmlspecialchars($due['date']); ?></div>
                                <?php if ($due['label'] !== ''): ?>
                                    <span class="task-due-label <?php echo $due['class']; ?>">
                                    <?php echo htmlspecialchars($due['label']); ?>
                                </span>
                                <?php endif; ?>
                            </div>
                            <div class="task-files">
                                <a href="#task-attachments" title="Task attachments">
                                    📎 <?php echo (int) $t['attachment_count']; ?>
                                </a>
                            </div>
                            <div>
                            <span class="task-status-pill status-dot <?php echo $statusClass; ?>" data-state="<?php echo htmlspecialchars($statusClass); ?>">
                                <?php echo htmlspecialchars($t['status']); ?>
                            </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if (count($completedTasks) > 0): ?>
                <details class="completed-tasks">
                    <summary>
                        Completed Tasks
                        <span><?php echo count($completedTasks); ?></span>
                    </summary>

                    <div class="completed-list">
                        <div class="completed-head">
                            <span>Task</span>
                            <span>Assigned To</span>
                            <span>Due</span>
                            <span>Files</span>
                        </div>

                        <?php foreach ($completedTasks as $t): ?>
                            <div class="completed-row">
                                <div class="completed-task-name"><?php echo htmlspecialchars($t['title']); ?></div>
                                <div class="muted"><?php echo htmlspecialchars($t['owner_name'] ?: 'Unassigned'); ?></div>
                                <div class="muted">
                                    <?php echo $t['due_date'] ? date('d M Y', strtotime($t['due_date'])) : '—'; ?>
                                </div>
                                <div class="completed-files">
                                    <a href="#task-attachments">📎 <?php echo (int) $t['attachment_count']; ?></a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>

            <!-- Task attachments -->
            <h2>Task Attachments</h2>
            <div class="card attachment-card">
                <?php if (count($attachmentGroups) === 0): ?>
                    <div class="attachment-empty">No task attachments uploaded yet.</div>
                <?php else: ?>
                    <div class="attachment-head">
                        <span>File</span>
                        <span>Task</span>
                        <span>Status</span>
                        <span>Updated</span>
                    </div>

                    <?php foreach ($attachmentGroups as $f): ?>
                        <div class="attachment-row">
                            <div class="attachment-file">
                                <a href="file_view.php?id=<?php echo (int) $f['id']; ?>"
                                   title="Uploaded by <?php echo htmlspecialchars($f['owner_name']); ?> · <?php echo htmlspecialchars($f['file_size']); ?>">
                                    <?php echo htmlspecialchars($f['file_name']); ?>
                                </a>
                                <?php if ((int) $f['version_count'] > 1): ?>
                                    <span class="attachment-version">v<?php echo (int) $f['version_count']; ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="attachment-task" title="<?php echo htmlspecialchars($f['task_title']); ?>">
                                <?php echo htmlspecialchars($f['task_title']); ?>
                            </div>
                            <div class="attachment-status">
                                <i class="dot-<?php echo strtolower($f['status']); ?>"></i>
                                <?php echo htmlspecialchars($f['status']); ?>
                            </div>
                            <div class="attachment-time"><?php echo timeAgo($f['uploaded_at']); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Activity -->
            <h2>Activity</h2>

            <?php
            $activityChipDefs = array(
                    'all'     => 'All',
                    'files'   => 'Files',
                    'tasks'   => 'Tasks',
                    'reviews' => 'Reviews',
                    'team'    => 'Team changes',
            );
            ?>
            <div class="activity-filters">
                <?php foreach ($activityChipDefs as $key => $label): ?>
                    <button type="button"
                            class="activity-filter <?php echo $activityType === $key ? 'active' : ''; ?>"
                            data-filter="<?php echo htmlspecialchars($key); ?>"
                            aria-pressed="<?php echo $activityType === $key ? 'true' : 'false'; ?>">
                        <?php echo htmlspecialchars($label); ?>
                        <span><?php echo (int) $activityCounts[$key]; ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="card activity-card">
                <?php if (count($mergedActivities) === 0): ?>
                    <div class="activity-empty">No activity in this category.</div>
                <?php endif; ?>

                <?php foreach ($mergedActivities as $index => $item): ?>
                    <?php
                    $uploads     = $item['uploads'];
                    $uploadCount = count($uploads);
                    $isUpload    = ($item['category'] === 'files'
                            && strtolower((string) $item['raw']['action']) === 'uploaded');
                    $actorName   = $item['actor_name'];
                    $initials    = memberInitials($actorName);
                    $avatarBg    = memberAvatarBg($actorName, $memberPalette);
                    $detailHtml  = htmlspecialchars($item['raw']['detail']);
                    $taskUrl     = 'team_detail.php?id=' . $teamId . '#tasks';
                    $fullTime    = date('d M Y H:i', strtotime($item['created_at']));
                    $showTaskMeta = !empty($item['task_title']);

                    if ($isUpload && $uploadCount > 1) {
                        $uploadTaskIds = array();
                        foreach ($uploads as $upload) {
                            $uploadTaskIds[] = (int) $upload['task_id'];
                        }
                        $uploadTaskIds = array_unique($uploadTaskIds);
                        $showTaskMeta = (count($uploadTaskIds) === 1 && !empty($item['task_id']));
                    }

                    $fileHtml = 'a file';
                    if ($item['file']) {
                        $fileHtml = '<a href="file_view.php?id=' . (int) $item['file']['id'] . '">'
                                . htmlspecialchars($item['file']['file_name']) . '</a>';
                    } elseif ($item['file_name'] !== '') {
                        $fileHtml = htmlspecialchars($item['file_name']);
                    }

                    if ($item['category'] === 'tasks' && !empty($item['task_title'])) {
                        $linkedTask = '<a href="' . $taskUrl . '">'
                                . htmlspecialchars($item['task_title']) . '</a>';
                        $detailHtml = str_replace(
                                htmlspecialchars($item['task_title']),
                                $linkedTask,
                                $detailHtml
                        );
                    }
                    ?>
                    <div class="activity-item"
                         data-category="<?php echo htmlspecialchars($item['category']); ?>">
                        <div class="activity-avatar" style="background: <?php echo $avatarBg; ?>;">
                            <?php echo htmlspecialchars($initials); ?>
                        </div>

                        <div class="activity-main">
                            <div class="activity-line">
                                <strong><?php echo htmlspecialchars($actorName); ?></strong>
                                <?php if ($isUpload): ?>
                                    uploaded
                                    <?php if ($uploadCount > 1): ?>
                                        <?php echo $uploadCount; ?> files
                                    <?php else: ?>
                                        <?php echo $fileHtml; ?>
                                    <?php endif; ?>
                                <?php elseif ($item['category'] === 'reviews'): ?>
                                    reviewed <?php echo $fileHtml; ?>
                                    <?php if ($item['status']): ?>
                                        <span class="activity-review <?php echo strtolower($item['status']); ?>">
                                        <?php echo htmlspecialchars($item['status']); ?>
                                    </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php echo $detailHtml; ?>
                                <?php endif; ?>
                            </div>

                            <?php if ($isUpload && $uploadCount > 1): ?>
                                <div class="activity-uploads">
                                    <?php foreach ($uploads as $upload): ?>
                                        <?php if ($upload['file']): ?>
                                            <a href="file_view.php?id=<?php echo (int) $upload['file']['id']; ?>"
                                                    <?php if (!empty($upload['task_title'])): ?>
                                                        title="Task: <?php echo htmlspecialchars($upload['task_title']); ?>"
                                                    <?php endif; ?>>
                                                <?php echo htmlspecialchars($upload['file']['file_name']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span><?php echo htmlspecialchars($upload['file_name'] ?: 'File'); ?></span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="activity-meta">
                                <?php if (!empty($item['team_name'])): ?>
                                    <a href="team_detail.php?id=<?php echo (int) $item['group_id']; ?>">
                                        <?php echo htmlspecialchars($item['team_name']); ?>
                                    </a>
                                <?php endif; ?>
                                <?php if (!empty($item['project_name'])): ?>
                                    · <a href="project_detail.php?id=<?php echo (int) $item['project_id']; ?>">
                                        <?php echo htmlspecialchars($item['project_name']); ?>
                                    </a>
                                <?php endif; ?>
                                <?php if ($showTaskMeta): ?>
                                    · <a href="<?php echo $taskUrl; ?>">
                                        <?php echo htmlspecialchars($item['task_title']); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="activity-time" title="<?php echo htmlspecialchars($fullTime); ?>">
                            <?php echo timeAgo($item['created_at']); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (count($mergedActivities) > 5): ?>
                <button type="button" class="activity-show-more" id="activityShowMore">
                    Show more (<?php echo count($mergedActivities) - 5; ?>)
                </button>
            <?php endif; ?>

            <?php if (count($cleanupActivities) > 0): ?>
                <details class="system-cleanup">
                    <summary>
                        System cleanup
                        <span><?php echo count($cleanupActivities); ?></span>
                    </summary>
                    <div class="cleanup-list">
                        <?php foreach ($cleanupActivities as $item): ?>
                            <div class="cleanup-item">
                            <span>
                                <strong><?php echo htmlspecialchars($item['actor_name']); ?></strong>
                                <?php echo htmlspecialchars($item['raw']['detail']); ?>
                            </span>
                                <span title="<?php echo htmlspecialchars(date('d M Y H:i', strtotime($item['created_at']))); ?>">
                                <?php echo timeAgo($item['created_at']); ?>
                            </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>

        <?php endif; ?>

    </div>
</main>

<script>
    (function () {
        var buttons = Array.prototype.slice.call(document.querySelectorAll('.member-switch'));
        var panels  = Array.prototype.slice.call(document.querySelectorAll('.member-panel'));

        function activate(memberId) {
            buttons.forEach(function (button) {
                var active = button.getAttribute('data-member') === memberId;
                button.classList.toggle('active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            panels.forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-member-panel') !== memberId;
            });

            var url = new URL(window.location.href);
            url.searchParams.set('member', memberId);
            history.replaceState(null, '', url.pathname + '?' + url.searchParams.toString());
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                activate(button.getAttribute('data-member'));
            });
        });
    })();
</script>

<script>
    (function () {
        var filters = Array.prototype.slice.call(document.querySelectorAll('.activity-filter'));
        var items   = Array.prototype.slice.call(document.querySelectorAll('.activity-item'));
        var more    = document.getElementById('activityShowMore');
        var current = <?php echo json_encode($activityType); ?>;

        function matching(filter) {
            return items.filter(function (item) {
                return filter === 'all' || item.getAttribute('data-category') === filter;
            });
        }

        function applyFilter(filter) {
            current = filter;

            filters.forEach(function (button) {
                var active = button.getAttribute('data-filter') === filter;
                button.classList.toggle('active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            items.forEach(function (item) {
                item.hidden = true;
            });

            var visibleItems = matching(filter);
            visibleItems.forEach(function (item, index) {
                item.hidden = index >= 5;
            });

            if (more) {
                if (visibleItems.length > 5) {
                    more.hidden = false;
                    more.textContent = 'Show more (' + (visibleItems.length - 5) + ')';
                } else {
                    more.hidden = true;
                }
            }

            var url = new URL(window.location.href);
            url.searchParams.set('atype', filter);
            history.replaceState(null, '', url.pathname + '?' + url.searchParams.toString());
        }

        filters.forEach(function (button) {
            button.addEventListener('click', function () {
                applyFilter(button.getAttribute('data-filter'));
            });
        });

        if (more) {
            more.addEventListener('click', function () {
                matching(current).forEach(function (item) {
                    item.hidden = false;
                });
                more.hidden = true;
            });
        }

        applyFilter(current);
    })();
</script>

<script src="teacher_ui.js?v=<?= filemtime('teacher_ui.js') ?>"></script>
</body>
</html>
