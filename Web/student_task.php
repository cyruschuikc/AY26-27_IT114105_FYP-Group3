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
            $flashMsg  = 'File type is not allowed.';
            $flashType = 'error';
            break;
        case 'toobig':
            $flashMsg  = 'Each file must be ' . teamboxUploadProfile('standard')['max_label'] . ' or smaller.';
            $flashType = 'error';
            break;
        case 'uploadfail':
            $flashMsg  = 'The selected file could not be uploaded.';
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

    $hasFile = isset($_FILES['contributionFile'])
            && isset($_FILES['contributionFile']['error'])
            && $_FILES['contributionFile']['error'] !== UPLOAD_ERR_NO_FILE;
    $uploadValidation = $hasFile
            ? teamboxUploadValidate($_FILES['contributionFile'], 'standard')
            : null;

    if ($title === '' || $type === '' || $date === '') {
        $flashMsg = 'Please fill in all required contribution fields.';
        $flashType = 'error';
    } elseif ($hasFile && !$uploadValidation['ok']) {
        $flashMsg = $uploadValidation['message'];
        $flashType = 'error';
    } else {
        $originalName = '';
        $extension = '';
        if ($hasFile) {
            $originalName = $uploadValidation['file_name'];
            $extension = $uploadValidation['extension'];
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
                    $storedUpload = teamboxUploadStoreFile(
                        $uploadValidation['tmp_name'],
                        $uploadDir,
                        'contribution_' . $contributionID,
                        $extension
                    );
                    if (!$storedUpload['ok']) {
                        throw new Exception($storedUpload['message']);
                    }
                    $storedName = $storedUpload['stored_name'];
                    $savedPath = $storedUpload['path'];

                    $fileSize = teamboxUploadFormatBytes($uploadValidation['size']);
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
    $uploadValidation = $validMilestone
            ? teamboxUploadValidate(
                isset($_FILES['milestoneFile']) ? $_FILES['milestoneFile'] : null,
                'standard'
            )
            : null;
    if (!$validMilestone) {
        $flashMsg = 'Please choose a valid milestone file.'; $flashType = 'error';
    } elseif (!$uploadValidation['ok']) {
        $flashMsg = $uploadValidation['message']; $flashType = 'error';
    } else {
        $original = $uploadValidation['file_name'];
        $ext = $uploadValidation['extension'];
        $stmt = mysqli_prepare($conn, "INSERT INTO `milestone_submissions` (milestone_id, project_id, group_id, status) VALUES (?, ?, ?, 'Draft') ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
        mysqli_stmt_bind_param($stmt, "iii", $milestoneID, $projectID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        $submissionID = (int)mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);
        $dir = __DIR__ . '/uploads/milestone_submissions/';
        $storedUpload = teamboxUploadStoreFile(
            $uploadValidation['tmp_name'],
            $dir,
            'milestone_' . $submissionID,
            $ext
        );
        if ($storedUpload['ok']) {
            $stored = $storedUpload['stored_name'];
            $size = teamboxUploadFormatBytes($uploadValidation['size']);
            $type = strtoupper($ext);
            $stmt = mysqli_prepare($conn, "INSERT INTO `milestone_submission_files` (submission_id, uploader_id, file_name, stored_name, file_size, file_type) VALUES (?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "iissss", $submissionID, $studentID, $original, $stored, $size, $type);
            mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt);
            $flashMsg = 'Milestone file uploaded.'; $flashType = 'success';
        } else { $flashMsg = $storedUpload['message']; $flashType = 'error'; }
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

    <link rel="stylesheet" href="assets/css/student_task.css?v=<?= filemtime('assets/css/student_task.css') ?>">
    <link rel="stylesheet" href="assets/css/student_shell.css?v=<?= filemtime('assets/css/student_shell.css') ?>">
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
                        <h4>Attached File <span class="muted small">(optional, maximum <?php echo htmlspecialchars(teamboxUploadProfile('standard')['max_label'], ENT_QUOTES, 'UTF-8'); ?>)</span></h4>
                        <label class="upload-btn" for="contributionFile">+ Choose File</label>
                    </div>
                    <input type="file" id="contributionFile" name="contributionFile"
                           accept="<?php echo htmlspecialchars(teamboxUploadAccept('standard'), ENT_QUOTES, 'UTF-8'); ?>"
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
                                <form method="post" enctype="multipart/form-data" class="milestone-instant-upload"><input type="hidden" name="milestoneID" value="<?php echo (int)$pm['id']; ?>"><input type="hidden" name="uploadMilestoneFile" value="1"><label class="upload-btn">Upload File<input type="file" name="milestoneFile" accept="<?php echo htmlspecialchars(teamboxUploadAccept('standard'), ENT_QUOTES, 'UTF-8'); ?>" required onchange="if(this.files.length){this.form.submit();}"></label></form><button type="button" class="milestone-task-btn" data-milestone-id="<?php echo (int)$pm['id']; ?>" data-milestone-name="<?php echo htmlspecialchars($pm['name'], ENT_QUOTES, 'UTF-8'); ?>">Add Completed Task</button>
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
                                                   accept="<?php echo htmlspecialchars(teamboxUploadAccept('standard'), ENT_QUOTES, 'UTF-8'); ?>">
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








        <script src="assets/js/student_task.js?v=<?= filemtime('assets/js/student_task.js') ?>"></script>

    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>
