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

// =========================================================
// 1. 取 student_id
// =========================================================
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

// =========================================================
// 2. 未讀通知數量 + 預覽列表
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

// =========================================================
// 3. 取我所有 group
// =========================================================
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

// =========================================================
// 4. 決定 active group
// =========================================================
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

// =========================================================
// 5. Flash message
// =========================================================
$flashMsg  = '';
$flashType = '';
$isLeader = ($myGroup && (int)$myGroup['leader_id'] === $studentID);

if (isset($_GET['msg'])) {
    switch ($_GET['msg']) {
        case 'uploaded':
            $flashMsg  = 'File uploaded successfully.';
            $flashType = 'success';
            break;
        case 'deleted':
            $flashMsg  = 'File deleted successfully.';
            $flashType = 'success';
            break;
        case 'nofile':
            $flashMsg  = 'Please select a file to upload.';
            $flashType = 'error';
            break;
        case 'badext':
            $flashMsg  = 'File type not allowed.';
            $flashType = 'error';
            break;
        case 'uploadfail':
            $flashMsg  = 'Upload failed. Please try again.';
            $flashType = 'error';
            break;
        case 'error':
            $flashMsg  = 'You are not allowed to perform this action.';
            $flashType = 'error';
            break;
        case 'waiting_confirm':
            $flashMsg  = 'Task submitted. Waiting for any other groupmate to confirm.';
            $flashType = 'success';
            break;
        case 'confirmed':
            $flashMsg  = 'Task confirmed by a groupmate and completed. +10 contribution points awarded.';
            $flashType = 'success';
            break;
        case 'rejected':
            $flashMsg  = 'Task rejected. The assignee needs to redo it.';
            $flashType = 'error';
            break;
    }
}

// =========================================================
// 6. 處理 POST
// =========================================================

// Task deletion is disabled after creation.
// -------- 6.1 Create Task（移除 self 選項） --------
if (isset($_POST['createTask']) && $myGroup && $isLeader) {

    $title       = trim(isset($_POST['taskTitle'])       ? $_POST['taskTitle']       : '');
    $description = trim(isset($_POST['taskDescription']) ? $_POST['taskDescription'] : '');
    $assignmentMode = isset($_POST['assignmentMode']) ? $_POST['assignmentMode'] : 'leader';
    $assignedTo  = isset($_POST['assignedTo']) ? $_POST['assignedTo'] : '';
    $deadline    = trim(isset($_POST['taskDeadline'])    ? $_POST['taskDeadline']    : '');
    $deadlineTime = trim(isset($_POST['taskDeadlineTime']) ? $_POST['taskDeadlineTime'] : '');
    $priority    = trim(isset($_POST['taskPriority'])    ? $_POST['taskPriority']    : 'Medium');

    $assignedToID = ($assignmentMode === 'free') ? 0 : (int) $assignedTo;

    if ($title === '' || $description === '' || $deadline === '' || $deadlineTime === '' || !in_array($assignmentMode, array('leader','free'), true) || ($assignmentMode === 'leader' && $assignedToID === 0)) {
        $flashMsg  = 'Please fill in all required fields.';
        $flashType = 'error';
    } elseif (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $deadlineTime)) {
        $flashMsg = 'Please enter a valid deadline time.';
        $flashType = 'error';
    } elseif (!in_array($priority, array('Low', 'Medium', 'High'), true)) {
        $priority = 'Medium';
    } else {
        $validAssignee = false;

        $stmt = mysqli_prepare($conn, "
            SELECT 1 FROM `group_members`
            WHERE group_id = ? AND student_id = ?
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $activeGroupID, $assignedToID);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        if (mysqli_fetch_assoc($rs)) {
            $validAssignee = true;
        }
        mysqli_stmt_close($stmt);

        if ($assignmentMode === 'leader' && !$validAssignee) {
            $flashMsg  = 'Please select a valid team member.';
            $flashType = 'error';
        } else {
            $stmt = mysqli_prepare($conn, "
                INSERT INTO `tasks`
                    (project_id, group_id, title, description, assigned_to, created_by, status, priority, due_date, due_time)
                VALUES (?, ?, ?, ?, NULLIF(?, 0), ?, 'Pending', ?, ?, ?)
            ");
            $projectId = (int) $myGroup['project_id'];

            mysqli_stmt_bind_param(
                    $stmt, "iissiisss",
                    $projectId, $activeGroupID, $title, $description,
                    $assignedToID, $userID, $priority, $deadline, $deadlineTime
            );

            if (mysqli_stmt_execute($stmt)) {
                $newTaskID = (int) mysqli_insert_id($conn);

                $stmt2 = mysqli_prepare($conn, "
                    INSERT INTO `activities` (project_id, group_id, actor_id, action, detail)
                    VALUES (?, ?, ?, 'created', ?)
                ");
                $detail = $assignmentMode === 'free'
                        ? 'created free-claim task "' . $title . '"'
                        : 'created assigned task "' . $title . '"';
                mysqli_stmt_bind_param($stmt2, "iiis", $projectId, $activeGroupID, $userID, $detail);
                mysqli_stmt_execute($stmt2);
                mysqli_stmt_close($stmt2);

                if ($assignmentMode === 'leader' && $assignedToID !== $studentID) {
                    $stmt3 = mysqli_prepare($conn, "
                        SELECT user_id FROM `students` WHERE id = ? LIMIT 1
                    ");
                    mysqli_stmt_bind_param($stmt3, "i", $assignedToID);
                    mysqli_stmt_execute($stmt3);
                    $rs3 = mysqli_stmt_get_result($stmt3);
                    $rc3 = mysqli_fetch_assoc($rs3);
                    mysqli_stmt_close($stmt3);

                    if ($rc3) {
                        $targetUserID = (int) $rc3['user_id'];
                        $notifyTitle = 'New Task Assigned';
                        $notifyMsg   = 'You have been assigned "' . $title . '".';
                        $notifyLink  = 'student_task.php?group_id=' . $activeGroupID;

                        $stmt4 = mysqli_prepare($conn, "
                            INSERT INTO `notifications` (user_id, type, title, message, link, is_read)
                            VALUES (?, 'task', ?, ?, ?, 0)
                        ");
                        mysqli_stmt_bind_param($stmt4, "isss", $targetUserID, $notifyTitle, $notifyMsg, $notifyLink);
                        mysqli_stmt_execute($stmt4);
                        mysqli_stmt_close($stmt4);
                    }
                }

                $flashMsg  = $assignmentMode === 'free' ? 'Free-claim task created successfully.' : 'Assigned task created successfully.';
                $flashType = 'success';
            } else {
                $flashMsg  = 'Failed to create task: ' . mysqli_error($conn);
                $flashType = 'error';
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// -------- 6.2 Claim a free task --------
if (isset($_POST['claimTask']) && $myGroup) {
    $taskID = (int)(isset($_POST['taskID']) ? $_POST['taskID'] : 0);
    if ($taskID > 0) {
        $stmt = mysqli_prepare($conn, "UPDATE `tasks` SET assigned_to = ?, status = 'In Progress' WHERE id = ? AND group_id = ? AND assigned_to IS NULL AND status = 'Pending'");
        mysqli_stmt_bind_param($stmt, "iii", $studentID, $taskID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        if (mysqli_stmt_affected_rows($stmt) > 0) {
            $flashMsg = 'You claimed this task. Its status is now In Progress.';
            $flashType = 'success';
        } else {
            $flashMsg = 'This task has already been claimed or is no longer available.';
            $flashType = 'error';
        }
        mysqli_stmt_close($stmt);
    }
}

// -------- 6.2 Start own assigned task --------
if (isset($_POST['startTask']) && $myGroup) {
    $taskID = (int)(isset($_POST['taskID']) ? $_POST['taskID'] : 0);
    if ($taskID > 0) {
        $stmt = mysqli_prepare($conn, "UPDATE `tasks` SET status = 'In Progress' WHERE id = ? AND group_id = ? AND assigned_to = ? AND status = 'Pending'");
        mysqli_stmt_bind_param($stmt, "iii", $taskID, $activeGroupID, $studentID);
        mysqli_stmt_execute($stmt);
        if (mysqli_stmt_affected_rows($stmt) > 0) {
            $flashMsg = 'Task started. You can now update your work and submit it for confirmation.';
            $flashType = 'success';
        } else {
            $flashMsg = 'Unable to start task. Only the assigned student can start a pending task.';
            $flashType = 'error';
        }
        mysqli_stmt_close($stmt);
    }
}

// -------- 6.2 Assignee marks task as Completed --------
if (isset($_POST['markCompleted']) && $myGroup) {

    $taskID = (int) (isset($_POST['taskID']) ? $_POST['taskID'] : 0);

    if ($taskID > 0) {
        $stmt = mysqli_prepare($conn, "
            UPDATE `tasks`
            SET status = 'Waiting_Confirm'
            WHERE id = ? AND group_id = ? AND assigned_to = ? AND status IN ('Pending', 'In Progress')
        ");
        mysqli_stmt_bind_param($stmt, "iii", $taskID, $activeGroupID, $studentID);

        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
            $flashMsg  = 'Task submitted. Waiting for any other groupmate to confirm.';
            $flashType = 'success';

            $stmtT = mysqli_prepare($conn, "SELECT title, created_by FROM `tasks` WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtT, "i", $taskID);
            mysqli_stmt_execute($stmtT);
            $rsT = mysqli_stmt_get_result($stmtT);
            $taskRow = mysqli_fetch_assoc($rsT);
            mysqli_stmt_close($stmtT);

            if ($taskRow) {
                $taskTitle = $taskRow['title'];
                $notifyTitle = 'Task Needs Groupmate Confirmation';
                $notifyMsg = $studentName . ' submitted "' . $taskTitle . '". Any one groupmate can confirm it.';
                $notifyLink = 'student_task.php?group_id=' . $activeGroupID;
                $stmtN = mysqli_prepare($conn, "
                    INSERT INTO `notifications` (user_id, type, title, message, link, is_read)
                    SELECT s.user_id, 'task', ?, ?, ?, 0
                    FROM `group_members` gm
                    JOIN `students` s ON s.id = gm.student_id
                    WHERE gm.group_id = ? AND gm.student_id <> ?
                ");
                mysqli_stmt_bind_param($stmtN, "sssii", $notifyTitle, $notifyMsg, $notifyLink, $activeGroupID, $studentID);
                mysqli_stmt_execute($stmtN);
                mysqli_stmt_close($stmtN);
            }
        } else {
            $flashMsg  = 'Unable to submit task. It may already be completed or you are not the assignee.';
            $flashType = 'error';
        }
        mysqli_stmt_close($stmt);
    }
}

// -------- 6.3 Assign From confirms or rejects --------
if (isset($_POST['confirmTask']) && $myGroup) {

    $taskID     = (int) (isset($_POST['taskID']) ? $_POST['taskID'] : 0);
    $decision   = trim(isset($_POST['decision']) ? $_POST['decision'] : '');

    if ($taskID > 0 && $decision === 'confirm') {

        $stmt = mysqli_prepare($conn, "
            SELECT id, title, created_by, assigned_to
            FROM `tasks`
            WHERE id = ? AND group_id = ? AND status = 'Waiting_Confirm'
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $taskID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        $taskRow = mysqli_fetch_assoc($rs);
        mysqli_stmt_close($stmt);

        if (!$taskRow) {
            $flashMsg  = 'Task not found, already confirmed, or you cannot confirm your own submission.';
            $flashType = 'error';
        } else {
            $taskTitle  = $taskRow['title'];
            $assigneeID = (int) $taskRow['assigned_to'];

            if ($decision === 'confirm') {
                $stmtU = mysqli_prepare($conn, "
                    UPDATE `tasks`
                    SET status = 'Completed', completed_at = NOW()
                    WHERE id = ? AND group_id = ? AND status = 'Waiting_Confirm'
                ");
                mysqli_stmt_bind_param($stmtU, "ii", $taskID, $activeGroupID);
                mysqli_stmt_execute($stmtU);
                mysqli_stmt_close($stmtU);

                $contribTitle = 'Completed task: ' . $taskID;
                $checkStmt = mysqli_prepare($conn, "
                    SELECT id FROM `contributions`
                    WHERE group_id = ? AND student_id = ? AND title = ?
                    LIMIT 1
                ");
                mysqli_stmt_bind_param($checkStmt, "iis", $activeGroupID, $assigneeID, $contribTitle);
                mysqli_stmt_execute($checkStmt);
                $checkRs = mysqli_stmt_get_result($checkStmt);
                $exists  = mysqli_fetch_assoc($checkRs);
                mysqli_stmt_close($checkStmt);

                if (!$exists) {
                    $stmtC = mysqli_prepare($conn, "
                        INSERT INTO `contributions`
                            (group_id, student_id, title, type, notes, contribution_date)
                        VALUES (?, ?, ?, 'Development', ?, CURDATE())
                    ");
                    $note = 'Auto-recorded when task "' . $taskTitle . '" was confirmed by a groupmate.';
                    mysqli_stmt_bind_param($stmtC, "iiss", $activeGroupID, $assigneeID, $contribTitle, $note);
                    mysqli_stmt_execute($stmtC);
                    mysqli_stmt_close($stmtC);
                }

                $flashMsg  = 'Task confirmed by a groupmate and completed. +10 contribution points awarded.';
                $flashType = 'success';

                $stmtUser = mysqli_prepare($conn, "SELECT user_id FROM `students` WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmtUser, "i", $assigneeID);
                mysqli_stmt_execute($stmtUser);
                $rsUser = mysqli_stmt_get_result($stmtUser);
                $assigneeUser = mysqli_fetch_assoc($rsUser);
                mysqli_stmt_close($stmtUser);

                if ($assigneeUser) {
                    $targetUID = (int) $assigneeUser['user_id'];
                    $nTitle = 'Task Confirmed';
                    $nMsg   = 'Your task "' . $taskTitle . '" has been confirmed. +10 contribution points.';
                    $nLink  = 'student_task.php?group_id=' . $activeGroupID;

                    $stmtN = mysqli_prepare($conn, "
                        INSERT INTO `notifications` (user_id, type, title, message, link, is_read)
                        VALUES (?, 'task', ?, ?, ?, 0)
                    ");
                    mysqli_stmt_bind_param($stmtN, "isss", $targetUID, $nTitle, $nMsg, $nLink);
                    mysqli_stmt_execute($stmtN);
                    mysqli_stmt_close($stmtN);
                }

            } else {
                $stmtU = mysqli_prepare($conn, "
                    UPDATE `tasks`
                    SET status = 'Pending'
                    WHERE id = ? AND group_id = ?
                ");
                mysqli_stmt_bind_param($stmtU, "ii", $taskID, $activeGroupID);
                mysqli_stmt_execute($stmtU);
                mysqli_stmt_close($stmtU);

                $flashMsg  = 'Task rejected. The assignee needs to redo it.';
                $flashType = 'error';

                $stmtUser = mysqli_prepare($conn, "SELECT user_id FROM `students` WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmtUser, "i", $assigneeID);
                mysqli_stmt_execute($stmtUser);
                $rsUser = mysqli_stmt_get_result($stmtUser);
                $assigneeUser = mysqli_fetch_assoc($rsUser);
                mysqli_stmt_close($stmtUser);

                if ($assigneeUser) {
                    $targetUID = (int) $assigneeUser['user_id'];
                    $nTitle = 'Task Rejected - Please Redo';
                    $nMsg   = 'Your task "' . $taskTitle . '" was not confirmed. Please redo it.';
                    $nLink  = 'student_task.php?group_id=' . $activeGroupID;

                    $stmtN = mysqli_prepare($conn, "
                        INSERT INTO `notifications` (user_id, type, title, message, link, is_read)
                        VALUES (?, 'task', ?, ?, ?, 0)
                    ");
                    mysqli_stmt_bind_param($stmtN, "isss", $targetUID, $nTitle, $nMsg, $nLink);
                    mysqli_stmt_execute($stmtN);
                    mysqli_stmt_close($stmtN);
                }
            }
        }
    }
}

// -------- 6.4 Confirm another groupmate's contribution --------
if (isset($_POST['voteContribution']) && $myGroup) {
    $contributionID = (int)(isset($_POST['contributionID']) ? $_POST['contributionID'] : 0);
    $vote = isset($_POST['vote']) ? $_POST['vote'] : '';

    if ($contributionID <= 0 || !in_array($vote, array('agree', 'disagree'), true)) {
        $flashMsg = 'Invalid confirmation request.';
        $flashType = 'error';
    } else {
        $stmt = mysqli_prepare($conn, "
            SELECT c.id, c.student_id, c.confirmation_status
            FROM `contributions` c
            JOIN `group_members` gm
              ON gm.group_id = c.group_id AND gm.student_id = ?
            WHERE c.id = ? AND c.group_id = ?
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "iii", $studentID, $contributionID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        $contribution = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$contribution || (int)$contribution['student_id'] === $studentID) {
            $flashMsg = 'You cannot confirm this contribution.';
            $flashType = 'error';
        } elseif ($contribution['confirmation_status'] !== 'Pending') {
            $flashMsg = 'This contribution has already been decided.';
            $flashType = 'error';
        } else {
            $stmt = mysqli_prepare($conn, "
                INSERT INTO `contribution_votes` (contribution_id, voter_student_id, vote)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE vote = VALUES(vote), voted_at = CURRENT_TIMESTAMP
            ");
            mysqli_stmt_bind_param($stmt, "iis", $contributionID, $studentID, $vote);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // The owner does not vote. A decision is made only after every other groupmate votes.
            $stmt = mysqli_prepare($conn, "
                SELECT
                    (SELECT COUNT(*) FROM `group_members` WHERE group_id = ?) - 1 AS required_votes,
                    COUNT(*) AS total_votes,
                    SUM(vote = 'agree') AS agree_votes,
                    SUM(vote = 'disagree') AS disagree_votes
                FROM `contribution_votes`
                WHERE contribution_id = ?
            ");
            mysqli_stmt_bind_param($stmt, "ii", $activeGroupID, $contributionID);
            mysqli_stmt_execute($stmt);
            $result = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            $required = max(0, (int)$result['required_votes']);
            $total = (int)$result['total_votes'];
            $agree = (int)$result['agree_votes'];
            $disagree = (int)$result['disagree_votes'];

            if ($required > 0 && $total >= $required) {
                // Tie, majority agree, or unanimous agree: award 10 points.
                // Majority disagree or unanimous disagree: award 0 points.
                $approved = ($agree >= $disagree);
                $status = $approved ? 'Approved' : 'Rejected';
                $points = $approved ? 10 : 0;
                $stmt = mysqli_prepare($conn, "
                    UPDATE `contributions`
                    SET confirmation_status = ?, points_awarded = ?, confirmed_at = NOW()
                    WHERE id = ? AND confirmation_status = 'Pending'
                ");
                mysqli_stmt_bind_param($stmt, "sii", $status, $points, $contributionID);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $flashMsg = $approved
                        ? 'All groupmates confirmed. This contribution received 10 points.'
                        : 'All groupmates confirmed. This contribution received 0 points.';
            } else {
                $flashMsg = 'Your confirmation was recorded.';
            }
            $flashType = 'success';
        }
    }
}

// -------- 6.4 Log My Contribution + optional attachment --------
if (isset($_POST['logContribution']) && $myGroup) {
    $title = trim(isset($_POST['contributionTitle']) ? $_POST['contributionTitle'] : '');
    $type  = trim(isset($_POST['contributionType']) ? $_POST['contributionType'] : '');
    $date  = trim(isset($_POST['contributionDate']) ? $_POST['contributionDate'] : '');
    $notes = trim(isset($_POST['contributionNotes']) ? $_POST['contributionNotes'] : '');

    $allowedExtensions = array('pdf','doc','docx','ppt','pptx','xls','xlsx','png','jpg','jpeg','txt','zip','fig','sql','ipynb');
    $hasFile = isset($_FILES['contributionFile'])
            && isset($_FILES['contributionFile']['error'])
            && $_FILES['contributionFile']['error'] !== UPLOAD_ERR_NO_FILE;

    if ($title === '' || $type === '' || $date === '') {
        $flashMsg = 'Please fill in all required contribution fields.';
        $flashType = 'error';
    } elseif ($hasFile && $_FILES['contributionFile']['error'] !== UPLOAD_ERR_OK) {
        $flashMsg = 'The attachment could not be uploaded.';
        $flashType = 'error';
    } else {
        $originalName = '';
        $extension = '';
        if ($hasFile) {
            $originalName = basename($_FILES['contributionFile']['name']);
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if (!in_array($extension, $allowedExtensions, true)) {
                $flashMsg = 'File type not allowed.';
                $flashType = 'error';
            } elseif ((int)$_FILES['contributionFile']['size'] > 10 * 1024 * 1024) {
                $flashMsg = 'The attachment must not exceed 10 MB.';
                $flashType = 'error';
            }
        }

        if ($flashMsg === '') {
            mysqli_begin_transaction($conn);
            $storedName = '';
            $savedPath = '';
            try {
                $stmt = mysqli_prepare($conn, "
                    INSERT INTO `contributions`
                        (group_id, student_id, title, type, notes, contribution_date)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                mysqli_stmt_bind_param($stmt, "iissss", $activeGroupID, $studentID, $title, $type, $notes, $date);
                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(mysqli_stmt_error($stmt));
                }
                $contributionID = (int)mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);

                if ($hasFile) {
                    $uploadDir = __DIR__ . '/uploads/chat_files/';
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
                        throw new Exception('Cannot create upload directory.');
                    }
                    $storedName = 'contribution_' . $contributionID . '_' . (function_exists('random_bytes') ? bin2hex(random_bytes(8)) : str_replace('.', '', uniqid('', true))) . '.' . $extension;
                    $savedPath = $uploadDir . $storedName;
                    if (!move_uploaded_file($_FILES['contributionFile']['tmp_name'], $savedPath)) {
                        throw new Exception('Cannot save uploaded file.');
                    }

                    $bytes = (int)$_FILES['contributionFile']['size'];
                    $fileSize = $bytes >= 1048576
                            ? round($bytes / 1048576, 2) . ' MB'
                            : round($bytes / 1024, 2) . ' KB';
                    $fileType = strtoupper($extension);
                    $projectID = (int)$myGroup['project_id'];

                    $stmtF = mysqli_prepare($conn, "
                        INSERT INTO `files`
                            (project_id, group_id, task_id, contribution_id, uploader_id,
                             file_name, display_name, stored_name, file_size, file_type, status)
                        VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, 'Unviewed')
                    ");
                    mysqli_stmt_bind_param($stmtF, "iiiisssss", $projectID, $activeGroupID,
                            $contributionID, $studentID, $originalName, $originalName,
                            $storedName, $fileSize, $fileType);
                    if (!mysqli_stmt_execute($stmtF)) {
                        throw new Exception(mysqli_stmt_error($stmtF));
                    }
                    mysqli_stmt_close($stmtF);
                }

                $projectID = (int)$myGroup['project_id'];
                $detail = 'logged contribution "' . $title . '"';
                $stmtA = mysqli_prepare($conn, "
                    INSERT INTO `activities` (project_id, group_id, actor_id, action, detail)
                    VALUES (?, ?, ?, 'contributed', ?)
                ");
                mysqli_stmt_bind_param($stmtA, "iiis", $projectID, $activeGroupID, $userID, $detail);
                mysqli_stmt_execute($stmtA);
                mysqli_stmt_close($stmtA);

                mysqli_commit($conn);
                $flashMsg = $hasFile
                        ? 'Contribution and attachment saved successfully.'
                        : 'Contribution logged successfully.';
                $flashType = 'success';
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                if ($savedPath !== '' && is_file($savedPath)) @unlink($savedPath);
                $flashMsg = 'Failed to log contribution: ' . $e->getMessage();
                $flashType = 'error';
            }
        }
    }
}

// Download all files for one milestone submission as a ZIP after checking group membership.
if ($myGroup && isset($_GET['downloadMilestoneZip'])) {
    $milestoneID = (int)$_GET['downloadMilestoneZip'];
    $stmt = mysqli_prepare($conn, "SELECT m.name AS milestone_name, ms.id AS submission_id FROM `milestone_submissions` ms JOIN `milestones` m ON m.id=ms.milestone_id WHERE ms.milestone_id=? AND ms.group_id=? AND ms.project_id=? LIMIT 1");
    $projectID = (int)$myGroup['project_id'];
    mysqli_stmt_bind_param($stmt, "iii", $milestoneID, $activeGroupID, $projectID);
    mysqli_stmt_execute($stmt);
    $zipSubmission = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($zipSubmission && class_exists('ZipArchive')) {
        $submissionID = (int)$zipSubmission['submission_id'];
        $stmt = mysqli_prepare($conn, "SELECT file_name, stored_name FROM `milestone_submission_files` WHERE submission_id=? ORDER BY uploaded_at ASC, id ASC");
        mysqli_stmt_bind_param($stmt, "i", $submissionID);
        mysqli_stmt_execute($stmt);
        $rsZip = mysqli_stmt_get_result($stmt);
        $zipFiles = array();
        while ($zipRow = mysqli_fetch_assoc($rsZip)) $zipFiles[] = $zipRow;
        mysqli_stmt_close($stmt);

        if (count($zipFiles) > 0) {
            $tmpZip = tempnam(sys_get_temp_dir(), 'teambox_milestone_');
            $zip = new ZipArchive();
            if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                $usedNames = array();
                foreach ($zipFiles as $zipFile) {
                    $diskPath = __DIR__ . '/uploads/milestone_submissions/' . basename($zipFile['stored_name']);
                    if (!is_file($diskPath)) continue;
                    $entryName = basename($zipFile['file_name']);
                    $base = pathinfo($entryName, PATHINFO_FILENAME);
                    $ext = pathinfo($entryName, PATHINFO_EXTENSION);
                    $candidate = $entryName;
                    $number = 2;
                    while (isset($usedNames[strtolower($candidate)])) {
                        $candidate = $base . '_' . $number . ($ext !== '' ? '.' . $ext : '');
                        $number++;
                    }
                    $usedNames[strtolower($candidate)] = true;
                    $zip->addFile($diskPath, $candidate);
                }
                $zip->close();
                if (is_file($tmpZip) && filesize($tmpZip) > 0) {
                    $safeMilestone = preg_replace('/[^A-Za-z0-9_-]+/', '_', $zipSubmission['milestone_name']);
                    $zipName = ($safeMilestone !== '' ? $safeMilestone : 'milestone') . '_submission.zip';
                    header('Content-Type: application/zip');
                    header('Content-Disposition: attachment; filename="' . $zipName . '"');
                    header('Content-Length: ' . filesize($tmpZip));
                    readfile($tmpZip);
                    @unlink($tmpZip);
                    exit;
                }
            }
            if (is_file($tmpZip)) @unlink($tmpZip);
        }
        $flashMsg = 'There are no milestone files available for ZIP download.'; $flashType = 'error';
    } elseif (!class_exists('ZipArchive')) {
        $flashMsg = 'ZIP download requires the PHP zip extension.'; $flashType = 'error';
    } else {
        $flashMsg = 'Milestone submission was not found.'; $flashType = 'error';
    }
}

// Download a milestone submission file after checking group membership.
if ($myGroup && isset($_GET['downloadMilestoneFile'])) {
    $milestoneFileID = (int)$_GET['downloadMilestoneFile'];
    $stmt = mysqli_prepare($conn, "SELECT f.file_name, f.stored_name FROM `milestone_submission_files` f JOIN `milestone_submissions` ms ON ms.id=f.submission_id WHERE f.id=? AND ms.group_id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ii", $milestoneFileID, $activeGroupID);
    mysqli_stmt_execute($stmt);
    $downloadFile = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($downloadFile) {
        $downloadPath = __DIR__ . '/uploads/milestone_submissions/' . basename($downloadFile['stored_name']);
        if (is_file($downloadPath)) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . str_replace('"', '', basename($downloadFile['file_name'])) . '"');
            header('Content-Length: ' . filesize($downloadPath));
            readfile($downloadPath);
            exit;
        }
    }
    $flashMsg = 'Milestone file was not found.'; $flashType = 'error';
}

// Add files from selected completed tasks into a milestone draft submission.
if ($myGroup && isset($_POST['addCompletedTaskFiles'])) {
    $milestoneID = (int)(isset($_POST['milestoneID']) ? $_POST['milestoneID'] : 0);
    $selectedTaskIDs = isset($_POST['completedTaskIDs']) && is_array($_POST['completedTaskIDs']) ? $_POST['completedTaskIDs'] : array();
    $selectedTaskIDs = array_values(array_unique(array_filter(array_map('intval', $selectedTaskIDs))));
    $projectID = (int)$myGroup['project_id'];

    $stmt = mysqli_prepare($conn, "SELECT id FROM `milestones` WHERE id=? AND project_id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ii", $milestoneID, $projectID);
    mysqli_stmt_execute($stmt);
    $validMilestone = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$validMilestone || count($selectedTaskIDs) === 0) {
        $flashMsg = 'Select at least one completed task.'; $flashType = 'error';
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO `milestone_submissions` (milestone_id, project_id, group_id, status) VALUES (?, ?, ?, 'Draft') ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
        mysqli_stmt_bind_param($stmt, "iii", $milestoneID, $projectID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        $submissionID = (int)mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "SELECT status FROM `milestone_submissions` WHERE id=? AND group_id=? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "ii", $submissionID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        $submissionRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$submissionRow || $submissionRow['status'] !== 'Draft') {
            $flashMsg = 'Submitted milestone files are locked.'; $flashType = 'error';
        } else {
            $addedFiles = 0;
            $uploadDir = __DIR__ . '/uploads/milestone_submissions/';
            if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);

            foreach ($selectedTaskIDs as $selectedTaskID) {
                // Security: task must belong to this group and already be completed.
                $stmt = mysqli_prepare($conn, "SELECT id, title FROM `tasks` WHERE id=? AND group_id=? AND status='Completed' LIMIT 1");
                mysqli_stmt_bind_param($stmt, "ii", $selectedTaskID, $activeGroupID);
                mysqli_stmt_execute($stmt);
                $completedTask = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$completedTask) continue;

                $stmt = mysqli_prepare($conn, "SELECT id, file_name, stored_name, file_size, file_type FROM `files` WHERE task_id=? ORDER BY uploaded_at ASC, id ASC");
                mysqli_stmt_bind_param($stmt, "i", $selectedTaskID);
                mysqli_stmt_execute($stmt);
                $taskFileRs = mysqli_stmt_get_result($stmt);
                while ($taskFile = mysqli_fetch_assoc($taskFileRs)) {
                    $sourcePath = __DIR__ . '/uploads/chat_files/' . basename($taskFile['stored_name']);
                    if (!is_file($sourcePath)) continue;
                    $sourceFileID = (int)$taskFile['id'];
                    // Do not copy the same source task file into the same milestone twice.
                    $stmtCheck = mysqli_prepare($conn, "SELECT id FROM `milestone_submission_files` WHERE submission_id=? AND source_file_id=? LIMIT 1");
                    mysqli_stmt_bind_param($stmtCheck, "ii", $submissionID, $sourceFileID);
                    mysqli_stmt_execute($stmtCheck);
                    $alreadyAdded = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCheck));
                    mysqli_stmt_close($stmtCheck);
                    if ($alreadyAdded) continue;

                    $extension = strtolower(pathinfo($taskFile['file_name'], PATHINFO_EXTENSION));
                    $newStored = 'milestone_' . $submissionID . '_task_' . $selectedTaskID . '_file_' . $sourceFileID . '_' . str_replace('.', '', uniqid('', true)) . ($extension !== '' ? '.' . $extension : '');
                    if (!copy($sourcePath, $uploadDir . $newStored)) continue;
                    $displayName = $completedTask['title'] . ' - ' . $taskFile['file_name'];
                    $stmtInsert = mysqli_prepare($conn, "INSERT IGNORE INTO `milestone_submission_files` (submission_id, uploader_id, source_task_id, source_file_id, file_name, stored_name, file_size, file_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stmtInsert, "iiiissss", $submissionID, $studentID, $selectedTaskID, $sourceFileID, $displayName, $newStored, $taskFile['file_size'], $taskFile['file_type']);
                    mysqli_stmt_execute($stmtInsert);
                    if (mysqli_stmt_affected_rows($stmtInsert) > 0) {
                        $addedFiles++;
                    } else {
                        // Another request added it first; remove the unused copied file.
                        @unlink($uploadDir . $newStored);
                    }
                    mysqli_stmt_close($stmtInsert);
                }
                mysqli_stmt_close($stmt);
            }
            $flashMsg = $addedFiles > 0 ? $addedFiles . ' completed-task file(s) added to the milestone.' : 'No new files were added. The task files may already exist in this milestone.';
            $flashType = $addedFiles > 0 ? 'success' : 'error';
        }
    }
}

// -------- 6.5 Milestone file upload and submission to teacher --------
if ($myGroup && isset($_POST['uploadMilestoneFile'])) {
    $milestoneID = (int)(isset($_POST['milestoneID']) ? $_POST['milestoneID'] : 0);
    $validMilestone = null;
    $stmt = mysqli_prepare($conn, "SELECT id, name, end_date FROM `milestones` WHERE id = ? AND project_id = ? LIMIT 1");
    $projectID = (int)$myGroup['project_id'];
    mysqli_stmt_bind_param($stmt, "ii", $milestoneID, $projectID);
    mysqli_stmt_execute($stmt);
    $validMilestone = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$validMilestone || !isset($_FILES['milestoneFile']) || $_FILES['milestoneFile']['error'] !== UPLOAD_ERR_OK) {
        $flashMsg = 'Please choose a valid milestone file.'; $flashType = 'error';
    } else {
        $allowed = array('pdf','doc','docx','ppt','pptx','xls','xlsx','zip','png','jpg','jpeg','txt','sql','ipynb');
        $original = basename($_FILES['milestoneFile']['name']);
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true) || (int)$_FILES['milestoneFile']['size'] > 20 * 1024 * 1024) {
            $flashMsg = 'File type is not allowed or exceeds 20 MB.'; $flashType = 'error';
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO `milestone_submissions` (milestone_id, project_id, group_id, status) VALUES (?, ?, ?, 'Draft') ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
            mysqli_stmt_bind_param($stmt, "iii", $milestoneID, $projectID, $activeGroupID);
            mysqli_stmt_execute($stmt);
            $submissionID = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            $dir = __DIR__ . '/uploads/milestone_submissions/';
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            $stored = 'milestone_' . $submissionID . '_' . str_replace('.', '', uniqid('', true)) . '.' . $ext;
            if (move_uploaded_file($_FILES['milestoneFile']['tmp_name'], $dir . $stored)) {
                $bytes = (int)$_FILES['milestoneFile']['size'];
                $size = $bytes >= 1048576 ? round($bytes/1048576,2).' MB' : round($bytes/1024,2).' KB';
                $type = strtoupper($ext);
                $stmt = mysqli_prepare($conn, "INSERT INTO `milestone_submission_files` (submission_id, uploader_id, file_name, stored_name, file_size, file_type) VALUES (?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, "iissss", $submissionID, $studentID, $original, $stored, $size, $type);
                mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
                $flashMsg = 'Milestone file uploaded.'; $flashType = 'success';
            } else { $flashMsg = 'Could not save milestone file.'; $flashType = 'error'; }
        }
    }
}
if ($myGroup && isset($_POST['deleteMilestoneFile'])) {
    $milestoneFileID = (int)(isset($_POST['milestoneFileID']) ? $_POST['milestoneFileID'] : 0);
    $stmt = mysqli_prepare($conn, "SELECT f.stored_name FROM `milestone_submission_files` f JOIN `milestone_submissions` ms ON ms.id=f.submission_id WHERE f.id=? AND ms.group_id=? AND ms.status='Draft' LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ii", $milestoneFileID, $activeGroupID);
    mysqli_stmt_execute($stmt);
    $deleteFile = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($deleteFile) {
        $stmt = mysqli_prepare($conn, "DELETE f FROM `milestone_submission_files` f JOIN `milestone_submissions` ms ON ms.id=f.submission_id WHERE f.id=? AND ms.group_id=? AND ms.status='Draft'");
        mysqli_stmt_bind_param($stmt, "ii", $milestoneFileID, $activeGroupID);
        mysqli_stmt_execute($stmt); $deleted = mysqli_stmt_affected_rows($stmt)>0; mysqli_stmt_close($stmt);
        if ($deleted) {
            $path = __DIR__ . '/uploads/milestone_submissions/' . basename($deleteFile['stored_name']);
            if (is_file($path)) @unlink($path);
            $flashMsg='Milestone file deleted.'; $flashType='success';
        }
    } else { $flashMsg='Submitted files cannot be deleted.'; $flashType='error'; }
}

if ($myGroup && isset($_POST['submitMilestone'])) {
    $milestoneID = (int)(isset($_POST['milestoneID']) ? $_POST['milestoneID'] : 0);
    $projectID = (int)$myGroup['project_id'];
    $stmt = mysqli_prepare($conn, "UPDATE `milestone_submissions` ms JOIN `milestones` m ON m.id=ms.milestone_id SET ms.status='Submitted', ms.submitted_by=?, ms.submitted_at=NOW() WHERE ms.milestone_id=? AND ms.project_id=? AND ms.group_id=? AND ms.status='Draft' AND EXISTS (SELECT 1 FROM `milestone_submission_files` f WHERE f.submission_id=ms.id)");
    mysqli_stmt_bind_param($stmt, "iiii", $studentID, $milestoneID, $projectID, $activeGroupID);
    mysqli_stmt_execute($stmt); $ok = mysqli_stmt_affected_rows($stmt)>0; mysqli_stmt_close($stmt);
    $flashMsg = $ok ? 'Milestone submitted to teacher.' : 'Upload at least one file, or this milestone was already submitted.';
    $flashType = $ok ? 'success' : 'error';
}
// Auto-submit draft milestone files when the due date has passed. Runs when Tasks is opened/refreshed.
if ($myGroup) {
    $projectID = (int)$myGroup['project_id'];
    $stmt = mysqli_prepare($conn, "UPDATE `milestone_submissions` ms JOIN `milestones` m ON m.id=ms.milestone_id SET ms.status='Auto_Submitted', ms.submitted_at=NOW() WHERE ms.project_id=? AND ms.group_id=? AND ms.status='Draft' AND m.end_date < CURDATE() AND EXISTS (SELECT 1 FROM `milestone_submission_files` f WHERE f.submission_id=ms.id)");
    mysqli_stmt_bind_param($stmt, "ii", $projectID, $activeGroupID); mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
}

// =========================================================
// 6.5 Auto-assign unclaimed free tasks 48 hours before deadline
// Includes every group member, including the team leader.
// The member with the fewest active tasks is selected. Ties use student_id.
// =========================================================
if ($myGroup) {
    $expiredFreeTasks = array();
    $stmtAuto = mysqli_prepare($conn, "
        SELECT id, title
        FROM `tasks`
        WHERE group_id = ?
          AND assigned_to IS NULL
          AND status = 'Pending'
          AND TIMESTAMP(due_date, due_time) <= DATE_ADD(NOW(), INTERVAL 48 HOUR)
        ORDER BY TIMESTAMP(due_date, due_time) ASC, id ASC
    ");
    mysqli_stmt_bind_param($stmtAuto, "i", $activeGroupID);
    mysqli_stmt_execute($stmtAuto);
    $autoRs = mysqli_stmt_get_result($stmtAuto);
    while ($autoTask = mysqli_fetch_assoc($autoRs)) {
        $expiredFreeTasks[] = $autoTask;
    }
    mysqli_stmt_close($stmtAuto);

    foreach ($expiredFreeTasks as $autoTask) {
        // Count assigned tasks that are not completed. The leader is not excluded.
        $stmtCandidate = mysqli_prepare($conn, "
            SELECT
                gm.student_id,
                s.user_id,
                u.username,
                COUNT(t.id) AS active_task_count
            FROM `group_members` gm
            JOIN `students` s ON s.id = gm.student_id
            JOIN `users` u ON u.id = s.user_id
            LEFT JOIN `tasks` t
              ON t.group_id = gm.group_id
             AND t.assigned_to = gm.student_id
             AND t.status IN ('Pending', 'In Progress', 'Waiting_Confirm')
            WHERE gm.group_id = ?
            GROUP BY gm.student_id, s.user_id, u.username
            ORDER BY active_task_count ASC, gm.student_id ASC
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmtCandidate, "i", $activeGroupID);
        mysqli_stmt_execute($stmtCandidate);
        $candidateRs = mysqli_stmt_get_result($stmtCandidate);
        $candidate = mysqli_fetch_assoc($candidateRs);
        mysqli_stmt_close($stmtCandidate);

        if ($candidate) {
            $candidateStudentID = (int)$candidate['student_id'];
            $candidateUserID = (int)$candidate['user_id'];
            $autoTaskID = (int)$autoTask['id'];

            // Atomic update prevents two page requests assigning the same task twice.
            $stmtAssign = mysqli_prepare($conn, "
                UPDATE `tasks`
                SET assigned_to = ?, status = 'Pending'
                WHERE id = ?
                  AND group_id = ?
                  AND assigned_to IS NULL
                  AND status = 'Pending'
            ");
            mysqli_stmt_bind_param($stmtAssign, "iii", $candidateStudentID, $autoTaskID, $activeGroupID);
            mysqli_stmt_execute($stmtAssign);
            $wasAssigned = mysqli_stmt_affected_rows($stmtAssign) > 0;
            mysqli_stmt_close($stmtAssign);

            if ($wasAssigned) {
                $notifyTitle = 'Free Task Automatically Assigned';
                $notifyMsg = 'The free task "' . $autoTask['title'] . '" was still unclaimed 48 hours before its deadline, so it was assigned to you because you had the fewest active tasks.';
                $notifyLink = 'student_task.php?group_id=' . $activeGroupID;
                $stmtNotify = mysqli_prepare($conn, "
                    INSERT INTO `notifications` (user_id, type, title, message, link, is_read)
                    VALUES (?, 'task', ?, ?, ?, 0)
                ");
                mysqli_stmt_bind_param($stmtNotify, "isss", $candidateUserID, $notifyTitle, $notifyMsg, $notifyLink);
                mysqli_stmt_execute($stmtNotify);
                mysqli_stmt_close($stmtNotify);

                $projectID = (int)$myGroup['project_id'];
                $detail = 'automatically assigned free task "' . $autoTask['title'] . '" to ' . $candidate['username'] . ' 48 hours before deadline';
                $stmtActivity = mysqli_prepare($conn, "
                    INSERT INTO `activities` (project_id, group_id, actor_id, action, detail)
                    VALUES (?, ?, ?, 'assigned', ?)
                ");
                mysqli_stmt_bind_param($stmtActivity, "iiis", $projectID, $activeGroupID, $userID, $detail);
                mysqli_stmt_execute($stmtActivity);
                mysqli_stmt_close($stmtActivity);
            }
        }
    }
}

// =========================================================
// 7. 拎 group 資料
// =========================================================
$groupMembers = array();
$groupTasks   = array();
$openTasks    = array();
$freeClaimTasks = array();
$waitingTasks = array();
$activeTasks = array();
$displayOpenTasks = array();
$leaderMyTasks = array();
$leaderOtherTasks = array();
$teamInProgressTasks = array();
$personalWorkspaceTasks = array();
$completedTasks = array();
$taskFiles    = array();
$progress     = array('total' => 0, 'pending' => 0, 'in_progress' => 0, 'waiting' => 0, 'completed' => 0, 'pct' => 0);

if ($myGroup) {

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
        $groupMembers[] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "
        SELECT
            t.id,
            t.title,
            t.description,
            t.status,
            t.priority,
            t.due_date,
            t.due_time,
            t.assigned_to,
            t.completed_at,
            t.created_by,
            au.username AS owner_name,
            cu.username AS creator_name
        FROM `tasks` t
        LEFT JOIN `students` s  ON s.id = t.assigned_to
        LEFT JOIN `users`    au ON au.id = s.user_id
        LEFT JOIN `users`    cu ON cu.id = t.created_by
        WHERE t.group_id = ?
        ORDER BY
            CASE t.status
                WHEN 'Waiting_Confirm' THEN 1
                WHEN 'In Progress'     THEN 2
                WHEN 'Pending'         THEN 3
                WHEN 'Completed'       THEN 4
                ELSE 5
            END,
            t.due_date
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $groupTasks[] = $row;

        $progress['total']++;
        if ($row['status'] === 'Pending')              $progress['pending']++;
        elseif ($row['status'] === 'In Progress')      $progress['in_progress']++;
        elseif ($row['status'] === 'Waiting_Confirm')  $progress['waiting']++;
        elseif ($row['status'] === 'Completed')        $progress['completed']++;
    }
    mysqli_stmt_close($stmt);

    $openTasks = array();
    $freeClaimTasks = array();
    $waitingTasks = array();
    $activeTasks = array();
    $completedTasks = array();
    foreach ($groupTasks as $taskItem) {
        if ($taskItem['status'] === 'Completed') {
            $completedTasks[] = $taskItem;
        } elseif (empty($taskItem['assigned_to'])) {
            $freeClaimTasks[] = $taskItem;
            $openTasks[] = $taskItem;
        } elseif ($taskItem['status'] === 'Waiting_Confirm') {
            $waitingTasks[] = $taskItem;
            $openTasks[] = $taskItem;
        } else {
            $activeTasks[] = $taskItem;
            $openTasks[] = $taskItem;
        }
    }
    $teamInProgressTasks = array();
    foreach ($groupTasks as $workspaceTask) {
        if (!empty($workspaceTask['assigned_to']) && in_array($workspaceTask['status'], array('Pending', 'In Progress'), true)) {
            $teamInProgressTasks[] = $workspaceTask;
        }
    }

    // My Task Workspace contains free tasks, the current user's own assigned tasks,
    // and leader-only waiting confirmation items. Other members' active tasks are
    // shown separately in Team Tasks In Progress.
    $personalWorkspaceTasks = array();
    foreach ($freeClaimTasks as $workspaceTask) $personalWorkspaceTasks[] = $workspaceTask;
    foreach ($activeTasks as $workspaceTask) {
        if ((int)$workspaceTask['assigned_to'] === $studentID) $personalWorkspaceTasks[] = $workspaceTask;
    }
    foreach ($waitingTasks as $workspaceTask) {
        if ((int)$workspaceTask['assigned_to'] !== $studentID) $personalWorkspaceTasks[] = $workspaceTask;
    }
    $displayOpenTasks = $personalWorkspaceTasks;
    $leaderMyTasks = array();
    $leaderOtherTasks = array();
    if ($isLeader) {
        $leaderFreeClaimTasks = array();
        foreach ($displayOpenTasks as $workspaceTask) {
            if (empty($workspaceTask['assigned_to'])) {
                // The team leader can see and claim free tasks too.
                $leaderFreeClaimTasks[] = $workspaceTask;
            } elseif ((int)$workspaceTask['assigned_to'] === $studentID) {
                $leaderMyTasks[] = $workspaceTask;
            } elseif ($workspaceTask['status'] === 'Waiting_Confirm') {
                $leaderOtherTasks[] = $workspaceTask;
            }
        }
        $displayOpenTasks = array_merge($leaderFreeClaimTasks, $leaderMyTasks, $leaderOtherTasks);
    }

    if ($progress['total'] > 0) {
        $progress['pct'] = (int) round($progress['completed'] / $progress['total'] * 100);
    }

    if (count($groupTasks) > 0) {
        $taskIds = array();
        foreach ($groupTasks as $t) {
            $taskIds[] = (int)$t['id'];
        }

        $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
        $types = str_repeat('i', count($taskIds));

        $sql = "
            SELECT
                f.id,
                f.task_id,
                f.file_name,
                f.file_size,
                f.file_type,
                f.uploaded_at,
                f.status,
                f.uploader_id,
                u.username AS uploader_name
            FROM `files` f
            LEFT JOIN `students` s ON s.id = f.uploader_id
            LEFT JOIN `users`    u ON u.id = s.user_id
            WHERE f.task_id IN ($placeholders)
            ORDER BY f.uploaded_at DESC
        ";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, $types, ...$taskIds);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($rs)) {
            $taskFiles[(int)$row['task_id']][] = $row;
        }
        mysqli_stmt_close($stmt);
    }
}

// Milestones and team submissions shown above My Task Workspace.
$projectMilestones = array();
$milestoneFiles = array();
if ($myGroup) {
    $projectID = (int)$myGroup['project_id'];
    $stmt = mysqli_prepare($conn, "SELECT m.id, m.name, m.start_date, m.end_date, ms.id AS submission_id, ms.status AS submission_status, ms.submitted_at FROM `milestones` m LEFT JOIN `milestone_submissions` ms ON ms.milestone_id=m.id AND ms.group_id=? WHERE m.project_id=? ORDER BY m.start_date, m.id");
    mysqli_stmt_bind_param($stmt, "ii", $activeGroupID, $projectID); mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt); while ($row=mysqli_fetch_assoc($rs)) $projectMilestones[]=$row; mysqli_stmt_close($stmt);
    foreach ($projectMilestones as $pm) if (!empty($pm['submission_id'])) {
        $sid=(int)$pm['submission_id']; $stmt=mysqli_prepare($conn,"SELECT id,file_name,file_size,file_type,uploaded_at FROM `milestone_submission_files` WHERE submission_id=? ORDER BY uploaded_at DESC");
        mysqli_stmt_bind_param($stmt,"i",$sid); mysqli_stmt_execute($stmt); $rs=mysqli_stmt_get_result($stmt); while($f=mysqli_fetch_assoc($rs))$milestoneFiles[$sid][]=$f; mysqli_stmt_close($stmt);
    }
}

// =========================================================
// 8. Helper
// =========================================================
if (!function_exists('statusClass')) {
    function statusClass($status) {
        switch ($status) {
            case 'Completed':        return 'status-completed';
            case 'Waiting_Confirm':  return 'status-waiting';
            case 'In Progress':      return 'status-progress';
            default:                 return 'status-pending';
        }
    }
}

if (!function_exists('statusLabel')) {
    function statusLabel($status) {
        switch ($status) {
            case 'Waiting_Confirm': return 'Waiting for Confirmation';
            default:                return $status;
        }
    }
}

if (!function_exists('priorityClass')) {
    function priorityClass($priority) {
        switch ($priority) {
            case 'High':   return 'priority-high';
            case 'Low':    return 'priority-low';
            default:       return 'priority-medium';
        }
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
    <title>My Tasks | TeamBox</title>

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
            width: 44px; height: 44px; border-radius: 50%;
            transition: background 0.3s;
            text-decoration: none;
        }
        .bell-link:hover { background: rgba(255, 255, 255, 0.15); }
        .bell-link img { width: 28px; height: 28px; object-fit: contain; display: block; }
        .bell-badge {
            position: absolute; top: 2px; right: 2px;
            min-width: 18px; height: 18px; padding: 0 5px;
            background: #d93025; color: white;
            border-radius: 9px; font-size: 11px; font-weight: bold;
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

        .role-badges { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
        .role-badge {
            display: inline-block; padding: 6px 12px;
            border-radius: 18px; font-size: 12px; font-weight: bold;
        }
        .badge-leader { background: black; color: white; }
        .badge-teacher { background: #e5f0ff; color: #245889; }
        .badge-groupmate { background: #d9f5df; color: #176b2c; }

        .create-task-btn {
            min-width: 160px; height: 48px; padding: 0 20px;
            background: black; color: white;
            border: 2px solid black; border-radius: 9px;
            font-size: 15px; font-weight: bold;
            cursor: pointer; transition: 0.3s;
        }
        .create-task-btn:hover { background: #333; }
        .create-task-btn:active { transform: scale(0.98); }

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

        .alert {
            padding: 14px 18px; margin-bottom: 20px;
            border-radius: 8px; font-size: 14px;
            border-left: 4px solid;
        }
        .alert-success { background: #eaf7ee; color: #176b2c; border-color: #2e9d4d; }
        .alert-error   { background: #fdeeee; color: #a21b1b; border-color: #d32f2f; }

        .summary-grid {
            display: grid; grid-template-columns: repeat(5, 1fr);
            gap: 16px; margin-bottom: 25px;
        }
        .summary-card {
            min-height: 130px; padding: 22px;
            background: white; border-left: 5px solid black;
            border-radius: 15px; box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .summary-card:hover { transform: translateY(-5px); box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15); }
        .summary-card h2 { margin-bottom: 15px; color: #666; font-size: 15px; }
        .summary-number { color: black; font-size: 34px; font-weight: bold; }
        .summary-description { margin-top: 7px; color: #777; font-size: 13px; }

        .log-contribution-section {
            padding: 28px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            border-left: 6px solid #245889;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .log-contribution-section h2 {
            padding-bottom: 15px; margin-bottom: 22px;
            border-bottom: 2px solid #eeeeee; font-size: 23px;
        }
        .log-contribution-section .section-subtitle {
            margin-top: -10px; margin-bottom: 20px;
            color: #666; font-size: 14px; line-height: 1.6;
        }
        .voluntary-badge {
            display: inline-block; padding: 5px 10px; margin-left: 8px;
            background: #e5f0ff; color: #245889; border-radius: 15px;
            font-size: 11px; font-weight: bold;
        }

        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        .form-group { margin-bottom: 19px; }
        .form-group label {
            display: block; margin-bottom: 8px;
            color: #333; font-size: 14px; font-weight: bold;
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%; padding: 0 13px;
            background: white; color: #222;
            border: 2px solid #cccccc; border-radius: 8px;
            font-size: 14px; outline: none; transition: 0.3s;
        }
        .form-group input, .form-group select { height: 47px; }
        .form-group textarea { min-height: 100px; padding-top: 12px; resize: vertical; }
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus { border-color: black; }

        /* Assigned task attachments shown under Contribution Type */
        .contribution-task-files {
            margin: 2px 0 19px;
            padding: 18px;
            background: #f8fafc;
            border: 2px solid #e1e6eb;
            border-radius: 10px;
        }
        .contribution-task-files > h3 {
            margin: 0 0 14px;
            font-size: 16px;
            color: #222;
        }
        .contribution-task-file-item {
            padding: 13px 14px;
            margin-bottom: 10px;
            background: white;
            border: 1px solid #e2e2e2;
            border-left: 4px solid #245889;
            border-radius: 8px;
        }
        .contribution-task-file-item:last-child { margin-bottom: 0; }
        .contribution-task-file-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }
        .contribution-task-file-title strong { font-size: 14px; color: #222; }
        .contribution-task-file-title span { font-size: 12px; color: #777; }
        .contribution-attached-list {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .contribution-attached-list li {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 7px 9px;
            background: #f7f7f7;
            border-radius: 6px;
            font-size: 12px;
            flex-wrap: wrap;
        }
        .contribution-attached-list .file-name { flex: 1; min-width: 140px; }
        .form-actions { display: flex; justify-content: flex-end; gap: 12px; }
        .cancel-btn {
            min-width: 130px; height: 46px; padding: 0 16px;
            background: white; color: black;
            border: 2px solid black; border-radius: 8px;
            font-size: 14px; font-weight: bold;
            cursor: pointer; transition: 0.3s;
        }
        .cancel-btn:hover { background: black; color: white; }
        .submit-btn {
            min-width: 150px; height: 46px; padding: 0 16px;
            background: black; color: white;
            border: 2px solid black; border-radius: 8px;
            font-size: 14px; font-weight: bold;
            cursor: pointer; transition: 0.3s;
        }
        .submit-btn:hover { background: #333; }

        .task-section {
            padding: 28px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .section-heading {
            padding-bottom: 18px; margin-bottom: 22px;
            border-bottom: 2px solid #eeeeee;
            display: flex; justify-content: space-between; align-items: center;
            gap: 20px;
        }
        .section-heading h2 { font-size: 24px; }

        .task-list { display: flex; flex-direction: column; gap: 18px; }
        .task-card {
            padding: 22px;
            background: #fafafa;
            border: 1px solid #dddddd; border-left: 5px solid black;
            border-radius: 12px;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .task-card:hover { transform: translateY(-3px); box-shadow: 0 5px 12px rgba(0, 0, 0, 0.1); }
        .task-card.waiting { border-left-color: #e0a030; background: #fffdf5; }
        .task-top {
            margin-bottom: 16px;
            display: flex; justify-content: space-between;
            align-items: flex-start; gap: 20px;
        }
        .task-title { flex: 1; min-width: 0; }
        .task-title h3 { margin-bottom: 7px; font-size: 20px; }
        .task-title p { color: #666; font-size: 14px; line-height: 1.6; }
        .task-status {
            padding: 7px 12px; border-radius: 20px;
            font-size: 13px; font-weight: bold; white-space: nowrap;
        }
        .status-pending   { background: #eeeeee; color: #555; }
        .status-progress  { background: #fff1c2; color: #765900; }
        .status-waiting   { background: #ffe9b8; color: #8a5a00; }
        .status-completed { background: #d9f5df; color: #176b2c; }

        .task-details {
            padding-top: 16px; border-top: 1px solid #e4e4e4;
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px;
        }
        .detail-box h4 { margin-bottom: 6px; color: #777; font-size: 13px; }
        .detail-box p { color: #222; font-size: 14px; font-weight: bold; }
        .priority {
            display: inline-block; padding: 5px 9px; border-radius: 15px;
            font-size: 12px; font-weight: bold;
        }
        .priority-high   { background: #ffe1e1; color: #a21b1b; }
        .priority-medium { background: #fff1c2; color: #765900; }
        .priority-low    { background: #dff5e5; color: #146c2e; }
        .priority::before { content:""; display:inline-block; width:7px; height:7px; margin-right:6px; border-radius:50%; vertical-align:1px; }
        .priority-high::before { background:#d93025; }
        .priority-medium::before { background:#e0a030; }
        .priority-low::before { background:#2e9d4d; }

        .task-files {
            margin-top: 18px;
            padding: 16px;
            background: white;
            border: 2px solid #eeeeee;
            border-radius: 10px;
        }
        .task-files-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }
        .task-files-head h4 {
            font-size: 14px;
            color: #555;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
        }
        .file-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            background: black;
            color: white;
            border-radius: 10px;
            font-size: 11px;
            font-weight: bold;
        }
        .upload-form { margin: 0; }
        .upload-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 130px;
            height: 36px;
            padding: 0 14px;
            background: white;
            color: black;
            border: 2px solid black;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }
        .upload-btn:hover { background: black; color: white; }
        .upload-btn input[type="file"] { display: none; }

        .task-file-list {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .task-file-list li {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 10px;
            background: #fafafa;
            border-radius: 8px;
            font-size: 13px;
            flex-wrap: wrap;
        }
        .file-type {
            display: inline-block;
            padding: 3px 8px;
            background: black;
            color: white;
            border-radius: 6px;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 0.04em;
        }
        .file-name { flex: 1; min-width: 120px; }
        .file-link { color: #175196; font-weight: 500; text-decoration: none; }
        .file-link:hover { text-decoration: underline; }
        .file-meta { color: #8b8f98; font-size: 12px; white-space: nowrap; }

        .file-actions-wrap {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .file-download-link {
            display: inline-block;
            padding: 4px 10px;
            background: white;
            color: black;
            border: 1.5px solid black;
            border-radius: 6px;
            font-size: 12px;
            font-weight: bold;
            text-decoration: none;
            white-space: nowrap;
            transition: 0.2s;
        }
        .file-download-link:hover {
            background: black;
            color: white;
        }

        .file-delete-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            background: white;
            color: #c62828;
            border: 1.5px solid #c62828;
            border-radius: 6px;
            font-size: 20px;
            font-weight: bold;
            line-height: 1;
            cursor: pointer;
            transition: 0.2s;
            padding-bottom: 3px;
        }
        .file-delete-btn:hover {
            background: #c62828;
            color: white;
        }

        .muted.small { font-size: 12px; color: #8b8f98; }

        .my-progress {
            margin-top: 18px; padding: 16px;
            background: white;
            border: 2px dashed #cccccc; border-radius: 10px;
        }
        .my-progress h4 { margin-bottom: 12px; font-size: 14px; color: #555; }

        .progress-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .progress-row h4 {
            margin: 0;
            font-size: 14px;
            color: #555;
            flex-shrink: 0;
        }

        .progress-btn {
            min-width: 120px; height: 40px; padding: 0 14px;
            background: white; color: #555;
            border: 2px solid #cccccc; border-radius: 8px;
            font-size: 13px; font-weight: bold;
            cursor: pointer; transition: 0.3s;
        }
        .progress-btn:hover { border-color: black; color: black; }

        .complete-btn {
            min-width: 160px;
            height: 40px;
            padding: 0 16px;
            background: black;
            color: white;
            border: 2px solid black;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin-left: auto;
        }
        .complete-btn:hover {
            background: #333;
        }
        .complete-btn:active {
            transform: scale(0.98);
        }

        .waiting-box {
            margin-top: 18px;
            padding: 18px 20px;
            background: #fff8e1;
            border: 2px solid #e0a030;
            border-radius: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .waiting-box .waiting-text {
            color: #8a5a00;
            font-size: 15px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .waiting-box .waiting-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 26px;
            background: #e0a030;
            color: white;
            border-radius: 50%;
            font-size: 14px;
            font-weight: bold;
        }

        .confirm-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .confirm-yes-btn {
            min-width: 140px;
            height: 40px;
            padding: 0 16px;
            background: #2e9d4d;
            color: white;
            border: 2px solid #2e9d4d;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }
        .confirm-yes-btn:hover { background: #248a3f; border-color: #248a3f; }
        .confirm-no-btn {
            min-width: 140px;
            height: 40px;
            padding: 0 16px;
            background: white;
            color: #c62828;
            border: 2px solid #c62828;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }
        .confirm-no-btn:hover { background: #c62828; color: white; }

        .completed-banner {
            margin-top: 18px;
            padding: 18px 20px;
            background: #eaf7ee;
            border: 2px solid #8bc79a;
            border-radius: 10px;
            display: flex;
            justify-content: flex-start;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .completed-banner .completed-text {
            color: #176b2c;
            font-size: 15px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .completed-banner .completed-text .check-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 26px;
            background: #2e9d4d;
            color: white;
            border-radius: 50%;
            font-size: 14px;
            font-weight: bold;
        }

        .team-progress-section {
            padding: 28px; background: white;
            border-radius: 15px; box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            margin-bottom: 25px;
        }
        .team-progress-section h2 {
            padding-bottom: 15px; margin-bottom: 22px;
            border-bottom: 2px solid #eeeeee; font-size: 23px;
        }
        .progress-info {
            margin-bottom: 12px;
            display: flex; justify-content: space-between; align-items: center;
        }
        .progress-info strong { font-size: 17px; }
        .progress-info span { font-size: 17px; font-weight: bold; }
        .progress-bar {
            width: 100%; height: 18px;
            background: #dddddd; border-radius: 10px; overflow: hidden;
        }
        .progress-value { height: 100%; background: black; border-radius: 10px; }
        .progress-note { margin-top: 12px; color: #777; font-size: 14px; }

        .modal-overlay {
            position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.55);
            display: none; justify-content: center; align-items: center;
            padding: 20px; z-index: 1000; overflow-y: auto;
        }
        .modal-overlay.active { display: flex; }
        .modal-box {
            width: 100%; max-width: 700px;
            background: white; border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            max-height: 90vh; overflow-y: auto;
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
        .modal-body { padding: 28px; }
        .modal-footer {
            padding: 20px 28px;
            border-top: 2px solid #eeeeee;
            display: flex; justify-content: flex-end; gap: 12px;
        }

        .muted { color: #777; font-size: 14px; }


        .contribution-history { margin-top: 30px; }
        .history-list { display: grid; gap: 14px; }
        .history-card { background:#fff; border:1px solid #e2e6ea; border-left:5px solid #245889; border-radius:10px; padding:18px; }
        .history-head { display:flex; justify-content:space-between; gap:14px; flex-wrap:wrap; }
        .history-head h3 { margin:0 0 5px; font-size:17px; }
        .history-meta, .vote-summary { color:#666; font-size:13px; }
        .history-attachments{margin-top:14px;border-top:1px solid #e6e9ed;padding-top:12px}.history-attachments h4{margin:0 0 8px;font-size:14px}.history-file-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:9px 10px;margin-top:7px;background:#f7f9fb;border-radius:7px}.history-file-info{min-width:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap}.history-file-name{overflow-wrap:anywhere;font-weight:600}.history-download-btn{margin-left:auto;flex:0 0 auto;padding:7px 12px;border-radius:6px;background:#245889;color:#fff;text-decoration:none;font-size:12px;font-weight:700}.history-download-btn:hover{background:#173d61}
        .status-badge { padding:5px 10px; border-radius:999px; font-size:12px; font-weight:bold; }
        .status-Pending { color:#8a5800; background:#fff1c7; }
        .status-Approved { color:#146c2e; background:#dff5e5; }
        .status-Rejected { color:#9b1c1c; background:#fde2e2; }
        .vote-actions { display:flex; gap:10px; margin-top:12px; flex-wrap:wrap; }
        .vote-btn { border:1px solid #245889; background:#fff; color:#245889; padding:8px 14px; border-radius:7px; cursor:pointer; font-weight:600; }
        .vote-btn:hover, .vote-btn.selected { background:#245889; color:#fff; }

        .task-subsection-heading{margin:26px 0 14px;padding:12px 15px;border-radius:9px;background:#f4f6f8;border-left:5px solid #245889;display:flex;align-items:center;justify-content:space-between;gap:12px}
        .task-subsection-heading:first-child{margin-top:0}.task-subsection-heading h3{margin:0;font-size:18px}.task-subsection-heading span{min-width:28px;height:28px;padding:0 8px;display:inline-flex;align-items:center;justify-content:center;border-radius:14px;background:#245889;color:#fff;font-size:12px;font-weight:bold}
        .task-subsection-heading.free-heading{background:#edf6ff;border-left-color:#245889}.task-subsection-heading.waiting-heading{background:#fff8e1;border-left-color:#e0a030}.task-subsection-heading.waiting-heading span{background:#e0a030}.task-subsection-heading.active-heading{background:#f3f5f3;border-left-color:#2e7d4f}.task-subsection-heading.active-heading span{background:#2e7d4f}
        @media (max-width: 1100px) {
            .summary-grid { grid-template-columns: repeat(3, 1fr); }
        }
        @media (max-width: 1000px) {
            .section-heading { align-items: flex-start; flex-direction: column; }
            .task-details { grid-template-columns: repeat(2, 1fr); }
            .form-row { grid-template-columns: 1fr; gap: 0; }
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
            .create-task-btn { width: 100%; }
            .summary-grid { grid-template-columns: 1fr; }
            .task-top { flex-direction: column; }
            .task-details { grid-template-columns: 1fr; }
            .form-actions, .modal-footer { flex-direction: column; }
            .cancel-btn, .submit-btn { width: 100%; }
            .complete-btn { width: 100%; margin-left: 0; }
            .group-switcher { flex-direction: column; align-items: stretch; }
            .group-switcher select { min-width: 100%; }
            .task-files-head { flex-direction: column; align-items: flex-start; }
            .upload-btn { width: 100%; }
            .file-actions-wrap { width: 100%; justify-content: flex-end; }
            .completed-banner { flex-direction: column; align-items: flex-start; }
            .progress-row { flex-direction: column; align-items: stretch; }
            .waiting-box { flex-direction: column; align-items: flex-start; }
            .confirm-actions { width: 100%; }
            .confirm-yes-btn, .confirm-no-btn { flex: 1; }
        }

        .teacher-submission{padding:0;margin-bottom:25px;background:#fff;border-radius:15px;box-shadow:0 3px 12px rgba(0,0,0,.1);overflow:hidden}.teacher-submission-toggle{width:100%;padding:22px 28px;background:#fff;border:0;display:flex;justify-content:space-between;align-items:center;font-size:23px;font-weight:bold;cursor:pointer;text-align:left}.teacher-submission-toggle:hover{background:#fafafa}.teacher-submission-toggle .arrow{transition:transform .2s}.teacher-submission-toggle[aria-expanded="true"] .arrow{transform:rotate(180deg)}.teacher-submission-body{display:none;padding:0 28px 28px}.teacher-submission-body.open{display:block}.milestone-submit-card{padding:18px;margin-top:14px;border:1px solid #ddd;border-left:5px solid #245889;border-radius:10px;background:#fafafa}.milestone-submit-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap}.milestone-submit-head h3{margin-bottom:5px}.milestone-status{padding:6px 10px;border-radius:15px;background:#eee;font-size:12px;font-weight:bold}.milestone-status.Submitted,.milestone-status.Auto_Submitted{background:#dff5e5;color:#146c2e}.milestone-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:14px}.milestone-file-list{margin-top:12px;list-style:none}.milestone-file-list li{padding:8px 10px;margin-top:6px;background:#fff;border-radius:7px;border:1px solid #e5e5e5}.milestone-submit-btn{height:38px;padding:0 14px;border:2px solid #245889;border-radius:7px;background:#245889;color:#fff;font-weight:bold;cursor:pointer}.milestone-submit-btn:disabled{background:#aaa;border-color:#aaa;cursor:not-allowed}
        .milestone-file-list li{display:flex!important;align-items:center;gap:10px}.milestone-file-link{flex:1;min-width:0;color:#175196;font-weight:600;text-decoration:none;overflow-wrap:anywhere}.milestone-file-link:hover{text-decoration:underline}.milestone-file-meta{color:#777;font-size:12px;white-space:nowrap}.milestone-delete-form{margin-left:auto}.milestone-delete-btn{width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;padding:0 0 3px;background:#fff;color:#c62828;border:1.5px solid #c62828;border-radius:6px;font-size:20px;font-weight:bold;line-height:1;cursor:pointer}.milestone-delete-btn:hover{color:#fff;background:#c62828}.milestone-instant-upload input[type=file]{display:none}
        .milestone-status-actions{display:flex;align-items:center;gap:8px}.milestone-zip-btn{width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;color:#245889;background:#fff;border:1.5px solid #245889;border-radius:8px;text-decoration:none;font-size:19px;font-weight:bold;line-height:1}.milestone-zip-btn:hover{color:#fff;background:#245889}.milestone-zip-btn svg{width:18px;height:18px;fill:currentColor}
        .milestone-task-btn{height:36px;padding:0 14px;display:inline-flex;align-items:center;justify-content:center;background:#fff;color:#245889;border:2px solid #245889;border-radius:8px;font-size:13px;font-weight:bold;cursor:pointer}.milestone-task-btn:hover{color:#fff;background:#245889}.milestone-task-modal{position:fixed;inset:0;z-index:1400;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(0,0,0,.58)}.milestone-task-modal.open{display:flex}.milestone-task-dialog{width:min(620px,100%);max-height:82vh;display:flex;flex-direction:column;background:#fff;border-radius:14px;box-shadow:0 18px 50px rgba(0,0,0,.3)}.milestone-task-dialog-head{padding:18px 20px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #e4e6e9}.milestone-task-dialog-head h3{margin:0}.milestone-task-close{width:34px;height:34px;border:0;border-radius:7px;background:#eee;font-size:22px;cursor:pointer}.milestone-task-list{padding:16px 20px;overflow:auto;display:flex;flex-direction:column;gap:9px}.milestone-task-choice{display:flex;align-items:flex-start;gap:11px;padding:12px;border:1px solid #dde1e5;border-radius:9px;cursor:pointer}.milestone-task-choice:hover{background:#f7faff}.milestone-task-choice input{margin-top:3px}.milestone-task-choice strong{display:block;margin-bottom:4px}.milestone-task-choice small{color:#777}.milestone-task-file-count{margin-left:auto;white-space:nowrap;color:#245889;font-size:12px;font-weight:bold}.milestone-task-dialog-actions{padding:14px 20px;display:flex;justify-content:flex-end;gap:10px;border-top:1px solid #e4e6e9}

        /* Calendar, Notifications, Logout: right-aligned header icons */
        .calendar-link { right: 104px; }
        .bell-wrap { right: 52px; }
        .logout-icon-link {
            position: absolute; right: 0; top: 50%;
            transform: translateY(-50%);
            width: 48px; height: 48px; padding: 4px;
            display: flex; align-items: center; justify-content: center;
            border-radius: 50%; text-decoration: none;
        }
        .logout-icon-link img { width: 40px; height: 40px; max-width: none; object-fit: contain; display: block; }
        .logout-icon-link:hover { background: rgba(255,255,255,.15); }
        .logout-icon-link:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
        @media(max-width:700px) {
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

        /* Fix header icon sizing and preserve one-column sidebar. */
        .teacher-style-sidebar nav.sidebar-menu {flex-direction:column;flex-wrap:nowrap;gap:0;overflow-x:hidden;}
        .student-teacher-topbar .topbar-actions > .calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img{width:28px;height:28px;max-width:28px;max-height:28px;object-fit:contain;}
        .student-teacher-topbar .topbar-actions > .topbar-logout img{width:40px;height:40px;max-width:40px;max-height:40px;object-fit:contain;}
        @media(max-width:600px){.student-teacher-topbar .topbar-actions > .calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img{width:23px;height:23px;max-width:23px;max-height:23px;}.student-teacher-topbar .topbar-actions > .topbar-logout img{width:30px;height:30px;max-width:30px;max-height:30px;}}

        /* Consistent Index header: calendar, notification bell, logout in one row. */
        .student-teacher-topbar .topbar-actions {
            position:absolute; right:28px; top:50%; left:auto;
            transform:translateY(-50%); display:flex; flex-direction:row;
            flex-wrap:nowrap; align-items:center; justify-content:flex-end; gap:10px;
            z-index:150;
        }
        .student-teacher-topbar .topbar-actions > .calendar-page-link,
        .student-teacher-topbar .topbar-actions > .bell-wrap,
        .student-teacher-topbar .topbar-actions > .topbar-logout {
            position:relative; top:auto; right:auto; bottom:auto; left:auto;
            transform:none; flex:0 0 44px; width:44px; height:44px;
            margin:0; padding:0; display:flex; align-items:center;
            justify-content:center; background:transparent; border-radius:50%;
        }
        .student-teacher-topbar .topbar-actions .bell-link {
            position:relative; top:auto; right:auto; transform:none;
            display:flex; align-items:center; justify-content:center;
            width:44px; height:44px; padding:0; margin:0;
        }
        .student-teacher-topbar .topbar-actions > .calendar-page-link img,
        .student-teacher-topbar .topbar-actions .bell-link img {
            display:block; width:28px; height:28px; max-width:28px; max-height:28px;
            object-fit:contain; border:0; border-radius:0; background:transparent;
        }
        .student-teacher-topbar .topbar-actions > .topbar-logout img {
            display:block; width:40px; height:40px; max-width:40px; max-height:40px;
            object-fit:contain; border:0; border-radius:0; background:transparent;
        }
        .student-teacher-topbar .topbar-actions .bell-badge {position:absolute;top:1px;right:1px;}
        .student-teacher-topbar .topbar-actions .bell-preview {
            position:absolute; top:calc(100% + 8px); right:0; left:auto;
            transform:translateY(-6px); width:340px; max-width:calc(100vw - 20px);
            height:auto; max-height:420px; z-index:300;
        }
        .student-teacher-topbar .topbar-actions .bell-wrap:hover .bell-preview,
        .student-teacher-topbar .topbar-actions .bell-wrap:focus-within .bell-preview {
            opacity:1; visibility:visible; transform:translateY(0);
        }
        @media(max-width:600px){
            .student-teacher-topbar .topbar-actions{right:8px;gap:2px;}
            .student-teacher-topbar .topbar-actions > .calendar-page-link,
            .student-teacher-topbar .topbar-actions > .bell-wrap,
            .student-teacher-topbar .topbar-actions > .topbar-logout,
            .student-teacher-topbar .topbar-actions .bell-link{width:34px;height:34px;flex-basis:34px;}
            .student-teacher-topbar .topbar-actions > .calendar-page-link img,
            .student-teacher-topbar .topbar-actions .bell-link img{width:23px;height:23px;max-width:23px;max-height:23px;}
            .student-teacher-topbar .topbar-actions > .topbar-logout img{width:30px;height:30px;max-width:30px;max-height:30px;}
            .student-teacher-topbar .topbar-actions .bell-preview{right:-38px;max-width:calc(100vw - 16px);}
        }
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
        <a class="active" href="student_task.php">Tasks</a>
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

    <?php if (count($myGroups) === 0): ?>

        <section class="page-heading">
            <div>
                <h1>My Tasks</h1>
                <p>Create tasks, assign them to team members, update your own progress.</p>
            </div>
        </section>

        <div class="empty-state">
            <h2>You don't have an active team yet</h2>
            <p>
                Tasks are only available after your team has been submitted
                to your supervisor. Create or manage your group first.
            </p>
            <a href="student_create_group.php" class="create-group-btn">
                Go to Create Group
            </a>
        </div>

    <?php else: ?>

    <?php $isLeader = ((int)$myGroup['leader_id'] === $studentID); ?>

        <section class="page-heading">
            <div>
                <div class="role-badges">
                    <?php if ($isLeader): ?>
                        <span class="role-badge badge-leader">Team Leader</span>
                    <?php endif; ?>
                    <span class="role-badge badge-groupmate">Groupmate</span>
                </div>
                <h1>My Tasks</h1>
                <p>
                    Create tasks, assign them to team members, update your
                    own progress, upload files and log contributions.
                </p>
            </div>

            <?php if ($isLeader): ?>
                <button type="button" class="create-task-btn" onclick="openCreateTaskModal()">+ Create Task</button>
            <?php endif; ?>
        </section>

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
                window.location.href = 'student_task.php?group_id=' + groupId;
            }
        </script>
    <?php endif; ?>

    <?php if ($flashMsg !== ''): ?>
        <div class="alert <?php echo $flashType === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?php echo htmlspecialchars($flashMsg); ?>
        </div>
    <?php endif; ?>

        <section class="summary-grid">
            <div class="summary-card">
                <h2>Total Tasks</h2>
                <p class="summary-number"><?php echo $progress['total']; ?></p>
                <p class="summary-description">All tasks in this team</p>
            </div>
            <div class="summary-card">
                <h2>Pending</h2>
                <p class="summary-number"><?php echo $progress['pending']; ?></p>
                <p class="summary-description">Tasks waiting to be started</p>
            </div>
            <div class="summary-card">
                <h2>In Progress</h2>
                <p class="summary-number"><?php echo $progress['in_progress']; ?></p>
                <p class="summary-description">Tasks being worked on</p>
            </div>
            <div class="summary-card">
                <h2>Waiting Confirm</h2>
                <p class="summary-number"><?php echo $progress['waiting']; ?></p>
                <p class="summary-description">Awaiting one groupmate confirmation</p>
            </div>
            <div class="summary-card">
                <h2>Completed</h2>
                <p class="summary-number"><?php echo $progress['completed']; ?></p>
                <p class="summary-description">Tasks successfully completed</p>
            </div>
        </section>

        <section class="log-contribution-section">
            <h2>
                Log My Contribution
                <span class="voluntary-badge">Voluntary</span>
            </h2>

            <p class="section-subtitle">
                Did something useful for the team? Record it here. No deadline
                needed. Your entry will be counted towards your contribution score.
            </p>

            <form method="post" enctype="multipart/form-data" action="student_task.php?group_id=<?php echo $activeGroupID; ?>">
                <div class="form-group">
                    <label for="contributionTitle">What did you do?</label>
                    <input type="text" id="contributionTitle" name="contributionTitle"
                           placeholder="e.g. Fixed login bug, wrote meeting minutes, helped teammate with UI"
                           required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="contributionType">Type</label>
                        <select id="contributionType" name="contributionType" required>
                            <option value="">-- Select Type --</option>
                            <option value="Development">Development</option>
                            <option value="Documentation">Documentation</option>
                            <option value="Design">Design</option>
                            <option value="Testing">Testing</option>
                            <option value="Discussion">Discussion</option>
                            <option value="Helping Teammate">Helping Teammate</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="contributionDate">Date</label>
                        <input type="date" id="contributionDate" name="contributionDate"
                               value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>

                <div class="task-files" style="margin-top:0; margin-bottom:19px;">
                    <div class="task-files-head">
                        <h4>Attached File <span class="muted small">(optional, maximum 10 MB)</span></h4>
                        <label class="upload-btn" for="contributionFile">+ Choose File</label>
                    </div>
                    <input type="file" id="contributionFile" name="contributionFile"
                           accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.png,.jpg,.jpeg,.txt,.zip,.fig,.sql,.ipynb"
                           style="position:absolute;left:-9999px;">
                    <p id="contributionFileName" class="muted small">No file selected.</p>
                </div>

                <div class="form-group">
                    <label for="contributionNotes">Notes (optional)</label>
                    <textarea id="contributionNotes" name="contributionNotes"
                              placeholder="Any extra details you want to add"></textarea>
                </div>

                <div class="form-actions">
                    <button type="reset" class="cancel-btn" onclick="setTimeout(function(){ var n=document.getElementById('contributionFileName'); if(n)n.textContent='No file selected.'; },0)">Clear</button>
                    <button type="submit" name="logContribution" class="submit-btn">
                        Log Contribution
                    </button>
                </div>
            </form>
        </section>

    <?php if (count($projectMilestones) > 0): ?>
        <section class="teacher-submission">
            <button type="button" class="teacher-submission-toggle" id="teacherSubmissionToggle" aria-expanded="false" aria-controls="teacherSubmissionBody"><span>Submission to Teacher <small style="display:block;font-size:13px;font-weight:normal;color:#666;margin-top:4px;">Milestones &amp; Phases</small></span><span class="arrow">▼</span></button>
            <div class="teacher-submission-body" id="teacherSubmissionBody">
                <?php foreach ($projectMilestones as $pm): ?>
                    <?php $sid=(int)$pm['submission_id']; $msFiles=isset($milestoneFiles[$sid])?$milestoneFiles[$sid]:array(); $submitted=in_array($pm['submission_status'],array('Submitted','Auto_Submitted'),true); ?>
                    <div class="milestone-submit-card">
                        <div class="milestone-submit-head"><div><h3><?php echo htmlspecialchars($pm['name']); ?></h3><p class="muted"><?php echo date('d M Y',strtotime($pm['start_date'])); ?> to <?php echo date('d M Y',strtotime($pm['end_date'])); ?></p></div><div class="milestone-status-actions"><span class="milestone-status <?php echo htmlspecialchars($pm['submission_status'] ?: 'Draft'); ?>"><?php echo htmlspecialchars($pm['submission_status'] ?: 'Not submitted'); ?></span><?php if (count($msFiles)>0): ?><a class="milestone-zip-btn" href="student_task.php?group_id=<?php echo $activeGroupID; ?>&downloadMilestoneZip=<?php echo (int)$pm['id']; ?>" title="Download all milestone files as ZIP" aria-label="Download all milestone files as ZIP"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 3h2v8h3l-4 4-4-4h3V3zm-6 14h14v4H5v-4zm2 2h10v-1H7v1z"/></svg></a><?php endif; ?></div></div>
                        <?php if (count($msFiles)>0): ?><ul class="milestone-file-list"><?php foreach($msFiles as $mf): ?><li><a class="milestone-file-link" href="student_task.php?group_id=<?php echo $activeGroupID; ?>&downloadMilestoneFile=<?php echo (int)$mf['id']; ?>"><?php echo htmlspecialchars($mf['file_name']); ?></a><span class="milestone-file-meta"><?php echo htmlspecialchars($mf['file_size']); ?> · <?php echo date('d M Y H:i',strtotime($mf['uploaded_at'])); ?></span><?php if (!$submitted): ?><form method="post" class="milestone-delete-form" onsubmit="return confirm('Delete this milestone file?');"><input type="hidden" name="milestoneFileID" value="<?php echo (int)$mf['id']; ?>"><button type="submit" name="deleteMilestoneFile" class="milestone-delete-btn" title="Delete file">−</button></form><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?>
                        <div class="milestone-actions">
                            <?php if (!$submitted): ?>
                                <form method="post" enctype="multipart/form-data" class="milestone-instant-upload"><input type="hidden" name="milestoneID" value="<?php echo (int)$pm['id']; ?>"><input type="hidden" name="uploadMilestoneFile" value="1"><label class="upload-btn">Upload File<input type="file" name="milestoneFile" required onchange="if(this.files.length){this.form.submit();}"></label></form><button type="button" class="milestone-task-btn" data-milestone-id="<?php echo (int)$pm['id']; ?>" data-milestone-name="<?php echo htmlspecialchars($pm['name'], ENT_QUOTES, 'UTF-8'); ?>">Add Completed Task</button>
                                <form method="post" style="margin-left:auto;" onsubmit="return confirm('Submit this milestone to the teacher?');"><input type="hidden" name="milestoneID" value="<?php echo (int)$pm['id']; ?>"><button class="milestone-submit-btn" type="submit" name="submitMilestone" <?php echo count($msFiles)===0?'disabled':''; ?>>Submission to Teacher</button></form>
                            <?php else: ?><span class="muted">Submitted <?php echo $pm['submitted_at']?date('d M Y H:i',strtotime($pm['submitted_at'])):''; ?>. Files are locked.</span><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <p class="muted" style="margin-top:14px;">If the deadline passes with uploaded draft files, the system automatically submits them when this Tasks page is opened or refreshed.</p>
            </div>
        </section>
    <?php endif; ?>

        <div class="milestone-task-modal" id="milestoneTaskModal" role="dialog" aria-modal="true" aria-labelledby="milestoneTaskModalTitle">
            <form method="post" class="milestone-task-dialog" id="milestoneTaskForm">
                <input type="hidden" name="addCompletedTaskFiles" value="1">
                <input type="hidden" name="milestoneID" id="milestoneTaskID" value="">
                <div class="milestone-task-dialog-head"><div><h3 id="milestoneTaskModalTitle">Add Completed Task Files</h3><p class="muted" id="milestoneTaskName"></p></div><button type="button" class="milestone-task-close" id="milestoneTaskClose" aria-label="Close">&times;</button></div>
                <div class="milestone-task-list">
                    <?php if (count($completedTasks) === 0): ?><p class="muted">No completed tasks are available.</p><?php endif; ?>
                    <?php foreach ($completedTasks as $completedChoice): ?>
                        <?php $choiceFiles=isset($taskFiles[(int)$completedChoice['id']])?$taskFiles[(int)$completedChoice['id']]:array(); ?>
                        <label class="milestone-task-choice">
                            <input type="checkbox" name="completedTaskIDs[]" value="<?php echo (int)$completedChoice['id']; ?>" <?php echo count($choiceFiles)===0?'disabled':''; ?>>
                            <span><strong><?php echo htmlspecialchars($completedChoice['title']); ?></strong><small>Completed by <?php echo htmlspecialchars($completedChoice['owner_name'] ?: 'Unknown'); ?><?php echo $completedChoice['completed_at']?' · '.htmlspecialchars($completedChoice['completed_at']):''; ?></small></span>
                            <span class="milestone-task-file-count"><?php echo count($choiceFiles); ?> file(s)</span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="milestone-task-dialog-actions"><button type="button" class="cancel-btn" id="milestoneTaskCancel">Cancel</button><button type="submit" class="submit-btn">Add Selected Files</button></div>
            </form>
        </div>

        <section class="task-section">
            <div class="section-heading">
                <h2>My Task Workspace</h2>
            </div>

            <?php if (count($displayOpenTasks) === 0): ?>
                <p class="muted"><?php echo $isLeader ? 'No assigned tasks or submitted tasks waiting for confirmation.' : 'No open tasks.'; ?></p>
            <?php endif; ?>

            <div class="task-list">
                <?php foreach ($displayOpenTasks as $taskIndex => $t): ?>
                    <?php
                    $taskId       = (int)$t['id'];
                    $isFreeTask   = empty($t['assigned_to']);
                    $isMyTask     = (!$isFreeTask && (int)$t['assigned_to'] === $studentID);
                    $isCreator    = ((int)$t['created_by'] === $userID);
                    $isCompleted  = ($t['status'] === 'Completed');
                    $isWaiting    = ($t['status'] === 'Waiting_Confirm');
                    $filesForTask = isset($taskFiles[$taskId]) ? $taskFiles[$taskId] : array();
                    $fileCount    = count($filesForTask);
                    ?>
                    <?php if ($taskId === (isset($freeClaimTasks[0]['id']) ? (int)$freeClaimTasks[0]['id'] : -1)): ?>
                        <div class="task-subsection-heading free-heading"><h3>Free Claim Tasks <small style="display:block;font-size:12px;font-weight:normal;margin-top:4px;">If still unclaimed 48 hours before the deadline, the system assigns it to the group member with the fewest active tasks, including the team leader.</small></h3><span><?php echo count($freeClaimTasks); ?></span></div>
                    <?php endif; ?>
                    <?php if ($taskId === (isset($waitingTasks[0]['id']) ? (int)$waitingTasks[0]['id'] : -1)): ?>
                        <div class="task-subsection-heading waiting-heading"><h3>Waiting for Confirmation</h3><span><?php echo count($waitingTasks); ?></span></div>
                    <?php endif; ?>
                    <?php if ($isLeader && $taskId === (isset($leaderMyTasks[0]['id']) ? (int)$leaderMyTasks[0]['id'] : -1)): ?>
                        <div class="task-subsection-heading active-heading"><h3>My Assigned Tasks</h3><span><?php echo count($leaderMyTasks); ?></span></div>
                    <?php endif; ?>
                    <?php if ($isLeader && $taskId === (isset($leaderOtherTasks[0]['id']) ? (int)$leaderOtherTasks[0]['id'] : -1)): ?>
                        <div class="task-subsection-heading waiting-heading"><h3>Team Task Management - Waiting for Confirmation</h3><span><?php echo count($leaderOtherTasks); ?></span></div>
                    <?php endif; ?>
                    <article class="task-card <?php echo $isWaiting ? 'waiting' : ''; ?>">
                        <div class="task-top">
                            <div class="task-title">
                                <h3><?php echo htmlspecialchars($t['title']); ?></h3>
                                <p><?php echo htmlspecialchars($t['description'] ?: '—'); ?></p>
                            </div>
                            <span class="task-status <?php echo statusClass($t['status']); ?>">
                                <?php echo htmlspecialchars(statusLabel($t['status'])); ?>
                            </span>
                        </div>

                        <div class="task-details">
                            <div class="detail-box">
                                <h4>Assigned To</h4>
                                <p>
                                    <?php echo $isFreeTask ? 'Free to claim' : htmlspecialchars($t['owner_name'] ?: '—'); ?>
                                    <?php if ($isMyTask): ?>
                                        <span style="color:#176b2c; font-weight:600;">(you)</span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="detail-box">
                                <h4>Created By</h4>
                                <p>
                                    <?php echo htmlspecialchars($t['creator_name'] ?: '—'); ?>
                                    <?php if ($isLeader): ?>
                                        <span style="color:#245889; font-weight:600;">(you)</span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="detail-box">
                                <h4>Deadline</h4>
                                <p><?php echo $t['due_date'] ? date('d M Y', strtotime($t['due_date'])) . (!empty($t['due_time']) ? ' ' . date('H:i', strtotime($t['due_time'])) : '') : '—'; ?></p>
                            </div>
                            <div class="detail-box">
                                <h4>Priority</h4>
                                <span class="priority <?php echo priorityClass($t['priority']); ?>">
                                    <?php echo htmlspecialchars($t['priority']); ?>
                                </span>
                            </div>
                        </div>

                        <?php if ($isFreeTask && !$isWaiting && !$isCompleted): ?>
                            <div class="my-progress">
                                <div class="progress-row">
                                    <h4>This task is open to all group members, including the team leader.</h4>
                                    <form method="post" style="margin:0;" onsubmit="return confirm('Claim this task? Other members will no longer be able to claim it.');">
                                        <input type="hidden" name="claimTask" value="1">
                                        <input type="hidden" name="taskID" value="<?php echo $taskId; ?>">
                                        <button type="submit" class="complete-btn">Claim Task</button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="task-files">
                            <div class="task-files-head">
                                <h4>
                                    Attached Files
                                    <?php if ($fileCount > 0): ?>
                                        <span class="file-count"><?php echo $fileCount; ?></span>
                                    <?php endif; ?>
                                </h4>

                                <?php if ($isMyTask && !$isWaiting && !$isCompleted): ?>
                                    <form method="post"
                                          action="upload_task_file.php"
                                          enctype="multipart/form-data"
                                          class="upload-form">
                                        <input type="hidden" name="taskID"  value="<?php echo $taskId; ?>">
                                        <input type="hidden" name="groupID" value="<?php echo $activeGroupID; ?>">

                                        <label class="upload-btn">
                                            + Upload File
                                            <input type="file" name="taskFile"
                                                   onchange="this.form.submit()"
                                                   accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.png,.jpg,.jpeg,.txt,.zip,.fig,.sql,.ipynb">
                                        </label>
                                    </form>
                                <?php elseif ($isCompleted): ?>
                                    <span class="muted small" style="font-size:12px;">
                                        Task completed — files are read-only.
                                    </span>
                                <?php elseif ($isWaiting): ?>
                                    <span class="muted small" style="font-size:12px;">
                                        Waiting for confirmation — files are read-only.
                                    </span>
                                <?php else: ?>
                                    <span class="muted small" style="font-size:12px;">
                                        Only the assignee can upload files.
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if ($fileCount === 0): ?>
                                <p class="muted small">No files attached yet.</p>
                            <?php else: ?>
                                <ul class="task-file-list">
                                    <?php foreach ($filesForTask as $f): ?>
                                        <li>
                                            <span class="file-type"><?php echo htmlspecialchars($f['file_type']); ?></span>
                                            <span class="file-name">
                                                <a href="open_file.php?id=<?php echo (int)$f['id']; ?>"
                                                   target="_blank"
                                                   class="file-link">
                                                    <?php echo htmlspecialchars($f['file_name']); ?>
                                                </a>
                                            </span>
                                            <span class="file-meta">
                                                <?php echo htmlspecialchars($f['file_size']); ?> ·
                                                <?php echo htmlspecialchars($f['uploader_name']); ?> ·
                                                <?php echo timeAgo($f['uploaded_at']); ?>
                                            </span>

                                            <div class="file-actions-wrap">
                                                <a href="download_file.php?id=<?php echo (int)$f['id']; ?>"
                                                   class="file-download-link"
                                                   title="Download file">
                                                    ⬇ Download
                                                </a>

                                                <?php if (!$isWaiting && !$isCompleted && ((int)$f['uploader_id'] === $studentID || $isLeader)): ?>
                                                    <form method="post" action="delete_task_file.php" style="margin:0;"
                                                          onsubmit="return confirm('Are you sure you want to delete this file?');">
                                                        <input type="hidden" name="fileID" value="<?php echo (int)$f['id']; ?>">
                                                        <input type="hidden" name="groupID" value="<?php echo $activeGroupID; ?>">
                                                        <input type="hidden" name="taskID" value="<?php echo $taskId; ?>">
                                                        <button type="submit" class="file-delete-btn" title="Delete file">−</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>

                        <?php if ($isMyTask && !$isWaiting && !$isCompleted): ?>
                            <div class="my-progress">
                                <?php if ($t['status'] === 'Pending'): ?>
                                    <form method="post" style="margin-bottom:10px;">
                                        <input type="hidden" name="startTask" value="1">
                                        <input type="hidden" name="taskID" value="<?php echo $taskId; ?>">
                                        <button type="submit" class="complete-btn">Start Task</button>
                                    </form>
                                <?php endif; ?>
                                <div class="progress-row">
                                    <h4>Mark My Progress</h4>

                                    <form method="post" style="margin: 0; margin-left: auto;">
                                        <input type="hidden" name="markCompleted" value="1">
                                        <input type="hidden" name="taskID" value="<?php echo $taskId; ?>">
                                        <button type="submit" class="complete-btn">
                                            ✓ Mark as Completed
                                        </button>
                                    </form>
                                </div>
                            </div>

                        <?php elseif ($isWaiting && !$isMyTask): ?>
                            <div class="waiting-box">
                                <div class="waiting-text"><span class="waiting-icon">?</span>A groupmate submitted this task. One confirmation will complete it.</div>
                                <div class="confirm-actions">
                                    <form method="post" style="margin:0;" onsubmit="return confirm('Confirm this groupmate completed the task?');">
                                        <input type="hidden" name="confirmTask" value="1">
                                        <input type="hidden" name="taskID" value="<?php echo $taskId; ?>">
                                        <input type="hidden" name="decision" value="confirm">
                                        <button type="submit" class="confirm-yes-btn">✓ Confirm +10</button>
                                    </form>
                                </div>
                            </div>

                        <?php elseif ($isCompleted && $isMyTask): ?>
                            <div class="completed-banner">
                                <div class="completed-text">
                                    <span class="check-icon">✓</span>
                                    Task completed. Well done!
                                </div>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="task-section">
            <div class="section-heading"><h2>Team Tasks In Progress</h2></div>
            <?php if (count($teamInProgressTasks) === 0): ?>
                <p class="muted">No team tasks are currently assigned or in progress.</p>
            <?php else: ?>
                <div class="task-list">
                    <?php foreach ($teamInProgressTasks as $t): ?>
                        <?php $teamTaskIsMine = ((int)$t['assigned_to'] === $studentID); ?>
                        <article class="task-card">
                            <div class="task-top">
                                <div class="task-title">
                                    <h3><?php echo htmlspecialchars($t['title']); ?><?php if ($teamTaskIsMine): ?> <span class="role-badge badge-groupmate">My Task</span><?php endif; ?></h3>
                                    <p><?php echo htmlspecialchars($t['description'] ?: '—'); ?></p>
                                </div>
                                <span class="task-status <?php echo statusClass($t['status']); ?>"><?php echo htmlspecialchars(statusLabel($t['status'])); ?></span>
                            </div>
                            <div class="task-details">
                                <div class="detail-box"><h4>Assigned To</h4><p><?php echo htmlspecialchars($t['owner_name'] ?: 'Unassigned'); ?></p></div>
                                <div class="detail-box"><h4>Deadline</h4><p><?php echo $t['due_date'] ? date('d M Y', strtotime($t['due_date'])) . (!empty($t['due_time']) ? ' ' . date('H:i', strtotime($t['due_time'])) : '') : '—'; ?></p></div>
                                <div class="detail-box"><h4>Priority</h4><span class="priority <?php echo priorityClass($t['priority']); ?>"><?php echo htmlspecialchars($t['priority']); ?></span></div>
                                <div class="detail-box"><h4>Status</h4><p><?php echo htmlspecialchars(statusLabel($t['status'])); ?></p></div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="task-section">
            <div class="section-heading"><h2>Team Completed Tasks</h2></div>
            <?php if (count($completedTasks) === 0): ?>
                <p class="muted">No completed tasks yet.</p>
            <?php else: ?>
                <div class="task-list">
                    <?php foreach ($completedTasks as $t): ?>
                        <?php $completedIsMine = ((int)$t['assigned_to'] === $studentID); ?>
                        <article class="task-card">
                            <div class="task-top">
                                <div class="task-title"><h3><?php echo htmlspecialchars($t['title']); ?><?php if ($completedIsMine): ?> <span class="role-badge badge-groupmate">My Completed Task</span><?php endif; ?></h3><p><?php echo htmlspecialchars($t['description'] ?: '—'); ?></p></div>
                                <span class="task-status status-completed">Completed</span>
                            </div>
                            <div class="task-details">
                                <div class="detail-box"><h4>Assigned To</h4><p><?php echo htmlspecialchars($t['owner_name'] ?: 'Unassigned'); ?></p></div>
                                <div class="detail-box"><h4>Completed At</h4><p><?php echo $t['completed_at'] ? htmlspecialchars($t['completed_at']) : '—'; ?></p></div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="team-progress-section">
            <h2>Team Progress</h2>

            <div class="progress-info">
                <strong>Overall Completion</strong>
                <span><?php echo $progress['pct']; ?>% (<?php echo $progress['completed']; ?> / <?php echo $progress['total']; ?> tasks)</span>
            </div>

            <div class="progress-bar">
                <div class="progress-value" style="width: <?php echo $progress['pct']; ?>%;"></div>
            </div>

            <p class="progress-note">
                The progress bar updates automatically when tasks are confirmed
                as completed by one groupmate.
            </p>
        </section>

    <?php endif; ?>

</main>

<?php if ($myGroup && $isLeader): ?>
    <!-- Create Task Modal -->
    <div class="modal-overlay" id="createTaskModal">
        <div class="modal-box">

            <div class="modal-header">
                <h2>Create New Task</h2>
                <button type="button" class="modal-close" onclick="closeCreateTaskModal()">✕</button>
            </div>

            <form method="post" action="student_task.php?group_id=<?php echo $activeGroupID; ?>">
                <div class="modal-body">

                    <div class="form-group">
                        <label for="taskTitle">Task Title</label>
                        <input type="text" id="taskTitle" name="taskTitle"
                               placeholder="e.g. Complete Project Proposal Draft" required>
                    </div>

                    <div class="form-group">
                        <label for="taskDescription">Description</label>
                        <textarea id="taskDescription" name="taskDescription"
                                  placeholder="Describe what needs to be done" required></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="assignmentMode">Assignment Method</label>
                            <select id="assignmentMode" name="assignmentMode" required>
                                <option value="leader">Leader assigns a member</option>
                                <option value="free">Free claim by group member</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group" id="assignedMemberRow">
                            <label for="assignedTo">Assign To</label>
                            <select id="assignedTo" name="assignedTo" required>
                                <option value="">-- Select Member --</option>
                                <?php foreach ($groupMembers as $m): ?>
                                    <option value="<?php echo (int)$m['student_id']; ?>"><?php echo htmlspecialchars($m['name']); ?> (<?php echo htmlspecialchars($m['student_number']); ?>)<?php echo ((int)$m['student_id'] === $studentID) ? ' - Me' : ''; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="taskPriority">Priority</label>
                            <select id="taskPriority" name="taskPriority" required>
                                <option value="High">High</option>
                                <option value="Medium" selected>Medium</option>
                                <option value="Low">Low</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label for="taskDeadline">Deadline Date</label><input type="date" id="taskDeadline" name="taskDeadline" required></div>
                        <div class="form-group"><label for="taskDeadlineTime">Deadline Time</label><input type="time" id="taskDeadlineTime" name="taskDeadlineTime" required></div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="cancel-btn" onclick="closeCreateTaskModal()">Cancel</button>
                    <button type="submit" name="createTask" class="submit-btn">Create Task</button>
                </div>
            </form>

        </div>
    </div>
<?php endif; ?>

<script>
    function updateAssignmentMode() {
        var mode = document.getElementById('assignmentMode');
        var row = document.getElementById('assignedMemberRow');
        var member = document.getElementById('assignedTo');
        if (!mode || !row || !member) return;
        var isFree = mode.value === 'free';
        row.style.display = isFree ? 'none' : 'block';
        member.required = !isFree;
        if (isFree) member.value = '';
    }
    document.addEventListener('DOMContentLoaded', function () {
        var mode = document.getElementById('assignmentMode');
        if (mode) {
            mode.addEventListener('change', updateAssignmentMode);
            updateAssignmentMode();
        }
    });

    function openCreateTaskModal() {
        const modal = document.getElementById('createTaskModal');
        if (modal) {
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeCreateTaskModal() {
        const modal = document.getElementById('createTaskModal');
        if (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }
    }

    document.addEventListener('click', function (e) {
        const createModal = document.getElementById('createTaskModal');
        if (createModal && e.target === createModal) closeCreateTaskModal();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeCreateTaskModal();
        }
    });
</script>


<script>
    const contributionFile = document.getElementById('contributionFile');
    const contributionFileName = document.getElementById('contributionFileName');
    if (contributionFile && contributionFileName) {
        contributionFile.addEventListener('change', function () {
            contributionFileName.textContent = this.files.length
                ? this.files[0].name
                : 'No file selected.';
        });
    }
</script>
<script>
    (function(){var b=document.getElementById('teacherSubmissionToggle'),p=document.getElementById('teacherSubmissionBody');if(!b||!p)return;b.addEventListener('click',function(){var open=b.getAttribute('aria-expanded')==='true';b.setAttribute('aria-expanded',open?'false':'true');p.classList.toggle('open',!open);});})();
</script>
<script>
    (function(){
        var modal=document.getElementById('milestoneTaskModal'),idInput=document.getElementById('milestoneTaskID'),nameText=document.getElementById('milestoneTaskName'),form=document.getElementById('milestoneTaskForm');
        if(!modal||!idInput||!form)return;
        function closeModal(){modal.classList.remove('open');form.querySelectorAll('input[type=checkbox]').forEach(function(c){c.checked=false;});}
        document.querySelectorAll('.milestone-task-btn').forEach(function(button){button.addEventListener('click',function(){idInput.value=this.dataset.milestoneId;nameText.textContent='Add files to: '+this.dataset.milestoneName;modal.classList.add('open');});});
        document.getElementById('milestoneTaskClose').addEventListener('click',closeModal);
        document.getElementById('milestoneTaskCancel').addEventListener('click',closeModal);
        modal.addEventListener('click',function(e){if(e.target===modal)closeModal();});
        form.addEventListener('submit',function(e){var checked=form.querySelectorAll('input[name="completedTaskIDs[]"]:checked');if(!checked.length){e.preventDefault();alert('Please tick at least one completed task that has files.');}});
        document.addEventListener('keydown',function(e){if(e.key==='Escape'&&modal.classList.contains('open'))closeModal();});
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