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
// 自動建立投票所需資料表（如果不存在）
// =========================================================
mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS `chat_polls` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `group_id` int(11) NOT NULL,
        `creator_id` int(11) NOT NULL,
        `title` varchar(200) NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `group_id` (`group_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS `chat_poll_options` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `poll_id` int(11) NOT NULL,
        `option_text` varchar(200) NOT NULL,
        PRIMARY KEY (`id`),
        KEY `poll_id` (`poll_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS `chat_poll_votes` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `poll_id` int(11) NOT NULL,
        `option_id` int(11) NOT NULL,
        `voter_id` int(11) NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_vote` (`poll_id`,`voter_id`),
        KEY `option_id` (`option_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// =========================================================
// 更新自己 last_active_at
// =========================================================
$stmtActive = mysqli_prepare($conn, "UPDATE `users` SET `last_active_at` = NOW() WHERE id = ?");
mysqli_stmt_bind_param($stmtActive, "i", $userID);
mysqli_stmt_execute($stmtActive);
mysqli_stmt_close($stmtActive);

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
// 4.5 DM 模式（?dm=student_id）
// =========================================================
$dmStudentID = 0;
$dmStudent   = null;

if (isset($_GET['dm'])) {
    $dmStudentID = (int) $_GET['dm'];
}

if ($dmStudentID > 0 && $myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            s.id            AS student_id,
            u.username      AS name,
            gm.role
        FROM `group_members` gm
        JOIN `students` s ON s.id = gm.student_id
        JOIN `users`    u ON u.id = s.user_id
        WHERE gm.group_id = ? AND gm.student_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "ii", $activeGroupID, $dmStudentID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $dmStudent = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);

    if (!$dmStudent) {
        $dmStudentID = 0;
        $dmStudent   = null;
    }
}

// =========================================================
// 4.6 標記 active group / DM 為已讀
// =========================================================
if ($myGroup) {

    if ($dmStudentID > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT MAX(id) AS max_id
            FROM `messages`
            WHERE group_id = ?
              AND (
                    (sender_id = ? AND recipient_id = ?)
                 OR (sender_id = ? AND recipient_id = ?)
              )
        ");
        mysqli_stmt_bind_param(
                $stmt, "iiiii",
                $activeGroupID,
                $studentID, $dmStudentID,
                $dmStudentID, $studentID
        );
    } else {
        $stmt = mysqli_prepare($conn, "
            SELECT MAX(id) AS max_id
            FROM `messages`
            WHERE group_id = ?
              AND recipient_id IS NULL
        ");
        mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    }

    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rowMax = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);

    $maxReadID = $rowMax && $rowMax['max_id'] ? (int)$rowMax['max_id'] : 0;

    if ($maxReadID > 0) {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO `message_reads` (user_id, group_id, last_read_message_id)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE last_read_message_id = GREATEST(last_read_message_id, VALUES(last_read_message_id))
        ");
        mysqli_stmt_bind_param($stmt, "iii", $userID, $activeGroupID, $maxReadID);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

// =========================================================
// 4.7 計算每個 group 嘅未讀數 + 每個成員嘅未讀 DM 數
// =========================================================
$unreadByGroup  = array();
$unreadByMember = array();

if (count($myGroups) > 0) {
    foreach ($myGroups as $g) {
        $gid = (int)$g['group_id'];

        $stmt = mysqli_prepare($conn, "
            SELECT last_read_message_id
            FROM `message_reads`
            WHERE user_id = ? AND group_id = ?
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $userID, $gid);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        $rowRead = mysqli_fetch_assoc($rs);
        mysqli_stmt_close($stmt);

        $lastRead = $rowRead ? (int)$rowRead['last_read_message_id'] : 0;

        $stmt = mysqli_prepare($conn, "
            SELECT COUNT(*) AS c
            FROM `messages`
            WHERE group_id = ?
              AND recipient_id IS NULL
              AND sender_id <> ?
              AND id > ?
        ");
        mysqli_stmt_bind_param($stmt, "iii", $gid, $studentID, $lastRead);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        $rc = mysqli_fetch_assoc($rs);
        mysqli_stmt_close($stmt);

        $unreadByGroup[$gid] = (int)$rc['c'];

        $stmt = mysqli_prepare($conn, "
            SELECT sender_id, COUNT(*) AS c
            FROM `messages`
            WHERE group_id = ?
              AND recipient_id = ?
              AND sender_id <> ?
              AND id > ?
            GROUP BY sender_id
        ");
        mysqli_stmt_bind_param($stmt, "iiii", $gid, $studentID, $studentID, $lastRead);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        while ($rowDm = mysqli_fetch_assoc($rs)) {
            $sid = (int)$rowDm['sender_id'];
            if (!isset($unreadByMember[$sid])) {
                $unreadByMember[$sid] = 0;
            }
            $unreadByMember[$sid] += (int)$rowDm['c'];
        }
        mysqli_stmt_close($stmt);
    }
}

// =========================================================
// 4.8 AJAX：投票（votePoll）
// =========================================================
if (isset($_POST['votePoll']) && $myGroup) {
    header('Content-Type: application/json');

    $pollID   = isset($_POST['poll_id'])   ? (int)$_POST['poll_id']   : 0;
    $optionID = isset($_POST['option_id']) ? (int)$_POST['option_id'] : 0;

    $stmt = mysqli_prepare($conn, "SELECT id FROM `chat_polls` WHERE id = ? AND group_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ii", $pollID, $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $pollRow = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);

    if (!$pollRow) {
        echo json_encode(array('ok' => false, 'error' => 'Poll not found'));
        exit;
    }

    $stmt = mysqli_prepare($conn, "SELECT id FROM `chat_poll_options` WHERE id = ? AND poll_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ii", $optionID, $pollID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $optRow = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);

    if (!$optRow) {
        echo json_encode(array('ok' => false, 'error' => 'Option not found'));
        exit;
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO `chat_poll_votes` (poll_id, option_id, voter_id)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE option_id = VALUES(option_id)
    ");
    mysqli_stmt_bind_param($stmt, "iii", $pollID, $optionID, $studentID);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $counts = array();
    $total  = 0;
    $stmt = mysqli_prepare($conn, "
        SELECT o.id, COUNT(v.id) AS c
        FROM `chat_poll_options` o
        LEFT JOIN `chat_poll_votes` v ON v.option_id = o.id
        WHERE o.poll_id = ?
        GROUP BY o.id
    ");
    mysqli_stmt_bind_param($stmt, "i", $pollID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($rs)) {
        $counts[(int)$r['id']] = (int)$r['c'];
        $total += (int)$r['c'];
    }
    mysqli_stmt_close($stmt);

    echo json_encode(array(
            'ok'    => true,
            'counts'=> $counts,
            'total' => $total,
            'voted' => $optionID
    ));
    exit;
}

// =========================================================
// 4.9 POST：建立投票（createPoll）
// =========================================================
if (isset($_POST['createPoll']) && $myGroup) {
    $pollTitle = trim(isset($_POST['pollTitle']) ? $_POST['pollTitle'] : '');

    $rawOptions = isset($_POST['pollOption']) ? $_POST['pollOption'] : array();
    $pollOptions = array();
    if (is_array($rawOptions)) {
        foreach ($rawOptions as $opt) {
            $opt = trim($opt);
            if ($opt !== '') {
                $pollOptions[] = $opt;
            }
        }
    }

    if ($pollTitle !== '' && count($pollOptions) >= 2) {
        mysqli_begin_transaction($conn);
        $ok = true;

        $stmt = mysqli_prepare($conn, "INSERT INTO `chat_polls` (group_id, creator_id, title) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "iis", $activeGroupID, $studentID, $pollTitle);
        if (!mysqli_stmt_execute($stmt)) { $ok = false; }
        $newPollID = $ok ? (int)mysqli_insert_id($conn) : 0;
        mysqli_stmt_close($stmt);

        if ($ok && $newPollID > 0) {
            foreach ($pollOptions as $optText) {
                $stmt = mysqli_prepare($conn, "INSERT INTO `chat_poll_options` (poll_id, option_text) VALUES (?, ?)");
                mysqli_stmt_bind_param($stmt, "is", $newPollID, $optText);
                if (!mysqli_stmt_execute($stmt)) { $ok = false; }
                mysqli_stmt_close($stmt);
                if (!$ok) break;
            }
        }

        if ($ok && $newPollID > 0) {
            $pollContent = '__POLL__:' . $newPollID;
            $stmt = mysqli_prepare($conn, "
                INSERT INTO `messages` (group_id, sender_id, recipient_id, content)
                VALUES (?, ?, NULL, ?)
            ");
            mysqli_stmt_bind_param($stmt, "iis", $activeGroupID, $studentID, $pollContent);
            if (!mysqli_stmt_execute($stmt)) { $ok = false; }
            mysqli_stmt_close($stmt);
        }

        if ($ok) {
            mysqli_commit($conn);
            header('Location: student_chat.php?group_id=' . $activeGroupID . '&msg=poll_created');
            exit;
        } else {
            mysqli_rollback($conn);
        }
    }

    header('Location: student_chat.php?group_id=' . $activeGroupID . '&msg=poll_error');
    exit;
}

// =========================================================
// 4.10 AJAX：置頂 / 取消置頂（pinMessage）
// =========================================================
if (isset($_POST['pinMessage']) && $myGroup) {
    header('Content-Type: application/json');

    $messageID = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;

    $stmt = mysqli_prepare($conn, "
        SELECT is_pinned FROM `messages`
        WHERE id = ? AND group_id = ? AND sender_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "iii", $messageID, $activeGroupID, $studentID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rowMsg = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);

    if (!$rowMsg) {
        echo json_encode(array('ok' => false, 'error' => 'Not allowed'));
        exit;
    }

    $newPinned = ((int)$rowMsg['is_pinned'] === 1) ? 0 : 1;

    if ($newPinned) {
        $stmt = mysqli_prepare($conn, "
            UPDATE `messages`
            SET is_pinned = 1, pinned_at = NOW(), pinned_by_user_id = ?
            WHERE id = ?
        ");
        mysqli_stmt_bind_param($stmt, "ii", $userID, $messageID);
    } else {
        $stmt = mysqli_prepare($conn, "
            UPDATE `messages`
            SET is_pinned = 0, pinned_at = NULL, pinned_by_user_id = NULL
            WHERE id = ?
        ");
        mysqli_stmt_bind_param($stmt, "i", $messageID);
    }
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    echo json_encode(array('ok' => true, 'pinned' => $newPinned));
    exit;
}

// =========================================================
// 4.11 AJAX：刪除訊息（deleteMessage）
// =========================================================
if (isset($_POST['deleteMessage']) && $myGroup) {
    header('Content-Type: application/json');

    $messageID = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;

    $stmt = mysqli_prepare($conn, "
        SELECT id, content FROM `messages`
        WHERE id = ? AND group_id = ? AND sender_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "iii", $messageID, $activeGroupID, $studentID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rowMsg = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);

    if (!$rowMsg) {
        echo json_encode(array('ok' => false, 'error' => 'Not allowed'));
        exit;
    }

    $contentRaw = trim((string)$rowMsg['content']);
    if (preg_match('/^__POLL__:(\d+)$/', $contentRaw, $pm)) {
        $pollID = (int)$pm[1];

        $stmt = mysqli_prepare($conn, "DELETE FROM `chat_poll_votes` WHERE poll_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $pollID);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM `chat_poll_options` WHERE poll_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $pollID);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "DELETE FROM `chat_polls` WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $pollID);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM `messages` WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $messageID);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    echo json_encode(array('ok' => true));
    exit;
}

// =========================================================
// 5. 處理 POST：發送訊息（文字 + 附件 可同時）
// =========================================================
$flashMsg  = '';
$flashType = '';

if (isset($_POST['sendMessage']) && $myGroup) {
    $messageText = trim(isset($_POST['message']) ? $_POST['message'] : '');
    $recipientID = null;
    $uploadedFileIDs = array();
    $savedPhysicalFiles = array();

    if (isset($_POST['recipient_id']) && (int)$_POST['recipient_id'] > 0) {
        $recipientID = (int)$_POST['recipient_id'];
    }

    $fileNames = isset($_FILES['chatFiles']['name']) ? $_FILES['chatFiles']['name'] : array();
    $fileErrors = isset($_FILES['chatFiles']['error']) ? $_FILES['chatFiles']['error'] : array();
    $fileSizes = isset($_FILES['chatFiles']['size']) ? $_FILES['chatFiles']['size'] : array();
    $fileTmpNames = isset($_FILES['chatFiles']['tmp_name']) ? $_FILES['chatFiles']['tmp_name'] : array();

    $selectedFileCount = 0;
    if (is_array($fileNames)) {
        foreach ($fileNames as $index => $unusedName) {
            if (isset($fileErrors[$index]) && $fileErrors[$index] !== UPLOAD_ERR_NO_FILE) {
                $selectedFileCount++;
            }
        }
    }

    if ($selectedFileCount > 10) {
        $flashMsg = 'You can attach a maximum of 10 files to one message.';
        $flashType = 'error';
    }

    if ($flashType !== 'error' && $selectedFileCount > 0) {
        mysqli_begin_transaction($conn);
        $uploadOK = true;
        $uploadDir = __DIR__ . '/uploads/chat_files/';

        if (!teamboxUploadEnsureDirectory($uploadDir)) {
            $uploadOK = false;
            $flashMsg = 'Unable to create the upload folder.';
        }

        if ($uploadOK) {
            foreach ($fileNames as $index => $originalRawName) {
                $error = isset($fileErrors[$index]) ? (int)$fileErrors[$index] : UPLOAD_ERR_NO_FILE;
                if ($error === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                $validation = teamboxUploadValidate(array(
                    'name' => $originalRawName,
                    'type' => '',
                    'tmp_name' => isset($fileTmpNames[$index]) ? $fileTmpNames[$index] : '',
                    'error' => $error,
                    'size' => isset($fileSizes[$index]) ? $fileSizes[$index] : 0,
                ), 'standard');
                if (!$validation['ok']) {
                    $uploadOK = false;
                    $flashMsg = $validation['message'];
                    break;
                }

                $originalName = $validation['file_name'];
                $sizeBytes = $validation['size'];
                $extension = $validation['extension'];
                $sizeText = teamboxUploadFormatBytes($sizeBytes);
                $fileType = strtoupper($extension);
                $stored = teamboxUploadStoreFile(
                    $validation['tmp_name'],
                    $uploadDir,
                    'chat_' . $activeGroupID,
                    $extension
                );
                if (!$stored['ok']) {
                    $uploadOK = false;
                    $flashMsg = $stored['message'];
                    break;
                }
                $storedName = $stored['stored_name'];
                $savedPhysicalFiles[] = $stored['path'];

                $stmt = mysqli_prepare($conn, "
                    INSERT INTO `files`
                        (project_id, group_id, task_id, uploader_id,
                         file_name, stored_name, file_size, file_type, status)
                    VALUES (?, ?, NULL, ?, ?, ?, ?, ?, 'Unviewed')
                ");
                $projectID = (int)$myGroup['project_id'];
                mysqli_stmt_bind_param(
                        $stmt,
                        'iiissss',
                        $projectID,
                        $activeGroupID,
                        $studentID,
                        $originalName,
                        $storedName,
                        $sizeText,
                        $fileType
                );
                if (!mysqli_stmt_execute($stmt)) {
                    $uploadOK = false;
                    $flashMsg = 'Failed to save file information.';
                    mysqli_stmt_close($stmt);
                    break;
                }
                $uploadedFileIDs[] = (int)mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);
            }
        }

        if (!$uploadOK) {
            mysqli_rollback($conn);
            foreach ($savedPhysicalFiles as $savedPath) {
                if (is_file($savedPath)) {
                    @unlink($savedPath);
                }
            }
            $uploadedFileIDs = array();
            $flashType = 'error';
        }
    } else {
        $uploadOK = $flashType !== 'error';
    }

    if ($flashType !== 'error' && ($messageText !== '' || count($uploadedFileIDs) > 0)) {
        if ($selectedFileCount === 0) {
            mysqli_begin_transaction($conn);
        }

        $legacyAttachmentID = count($uploadedFileIDs) > 0 ? $uploadedFileIDs[0] : null;
        $stmt = mysqli_prepare($conn, "
            INSERT INTO `messages`
                (group_id, sender_id, recipient_id, content, attachment_id)
            VALUES (?, ?, ?, ?, ?)
        ");
        mysqli_stmt_bind_param(
                $stmt,
                'iiisi',
                $activeGroupID,
                $studentID,
                $recipientID,
                $messageText,
                $legacyAttachmentID
        );
        $messageSaved = mysqli_stmt_execute($stmt);
        $newMessageID = $messageSaved ? (int)mysqli_insert_id($conn) : 0;
        mysqli_stmt_close($stmt);

        if ($messageSaved) {
            foreach ($uploadedFileIDs as $fileID) {
                $stmt = mysqli_prepare($conn, "
                    INSERT INTO `chat_message_files` (message_id, file_id)
                    VALUES (?, ?)
                ");
                mysqli_stmt_bind_param($stmt, 'ii', $newMessageID, $fileID);
                if (!mysqli_stmt_execute($stmt)) {
                    $messageSaved = false;
                }
                mysqli_stmt_close($stmt);
                if (!$messageSaved) {
                    break;
                }
            }
        }

        if ($messageSaved) {
            mysqli_commit($conn);
            if ($recipientID !== null) {
                header('Location: student_chat.php?group_id=' . $activeGroupID . '&dm=' . $recipientID);
            } else {
                header('Location: student_chat.php?group_id=' . $activeGroupID);
            }
            exit;
        }

        mysqli_rollback($conn);
        foreach ($savedPhysicalFiles as $savedPath) {
            if (is_file($savedPath)) {
                @unlink($savedPath);
            }
        }
        $flashMsg = 'Failed to send the message.';
        $flashType = 'error';
    } elseif ($flashType !== 'error') {
        $flashMsg = 'Please type a message or attach at least one file.';
        $flashType = 'error';
    }
}

// =========================================================
// 5.5 來自 GET 的 flash
// =========================================================
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'poll_created') {
        $flashMsg  = 'Vote created and posted to the chat.';
        $flashType = 'success';
    } elseif ($_GET['msg'] === 'poll_error') {
        $flashMsg  = 'Could not create the vote. Please check the title and at least 2 options.';
        $flashType = 'error';
    }
}

// =========================================================
// 6. 拎 group 資料
// =========================================================
$groupMembers   = array();
$messages       = array();
$allMembers     = array();
$pinnedMessages = array();

$groupTeacher   = null;

if ($myGroup) {

    // Project supervisor also participates in this group chat.
    $stmt = mysqli_prepare($conn, "
        SELECT t.id AS teacher_id, t.user_id, u.username AS name,
               u.last_active_at,
               (u.last_active_at IS NOT NULL AND
                u.last_active_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)) AS is_online
        FROM `groups` g
        JOIN `projects` p ON p.id = g.project_id
        JOIN `teachers` t ON t.id = p.supervisor_id
        JOIN `users` u ON u.id = t.user_id
        WHERE g.id = ?
        LIMIT 1
    " );
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $groupTeacher = mysqli_fetch_assoc($rs);
    mysqli_stmt_close($stmt);


    $stmt = mysqli_prepare($conn, "
        SELECT
            s.id            AS student_id,
            u.username      AS name,
            gm.role,
            u.last_active_at,
            (u.last_active_at IS NOT NULL
             AND u.last_active_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)) AS is_online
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

    if (count($myGroups) > 0) {
        $groupIds = array();
        foreach ($myGroups as $g) {
            $groupIds[] = (int)$g['group_id'];
        }

        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $types = str_repeat('i', count($groupIds));

        $sql = "
            SELECT
                s.id            AS student_id,
                u.username      AS name,
                u.last_active_at,
                (u.last_active_at IS NOT NULL
                 AND u.last_active_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)) AS is_online,
                GROUP_CONCAT(DISTINCT g.name ORDER BY g.name SEPARATOR ', ') AS group_names
            FROM `group_members` gm
            JOIN `students` s ON s.id = gm.student_id
            JOIN `users`    u ON u.id = s.user_id
            JOIN `groups`   g ON g.id = gm.group_id
            WHERE gm.group_id IN ($placeholders)
            GROUP BY s.id, u.username, u.last_active_at
            ORDER BY u.username
        ";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, $types, ...$groupIds);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($rs)) {
            $allMembers[] = $row;
        }
        mysqli_stmt_close($stmt);
    }

    if ($dmStudentID > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT
                m.id,
                m.content,
                m.created_at,
                m.sender_id,
                m.sender_user_id,
                m.recipient_id,
                m.attachment_id,
                m.is_pinned,
                COALESCE(su.username, tu.username) AS sender_name,
                CASE WHEN tu.role = 'teacher' THEN 'teacher' ELSE gm.role END AS sender_role,
                f.file_name     AS attachment_name,
                f.file_size     AS attachment_size,
                f.file_type     AS attachment_type
            FROM `messages` m
            LEFT JOIN `students` s ON s.id = m.sender_id
            LEFT JOIN `users` su ON su.id = s.user_id
            LEFT JOIN `users` tu ON tu.id = m.sender_user_id
            LEFT JOIN `group_members` gm
                   ON gm.group_id = m.group_id AND gm.student_id = m.sender_id
            LEFT JOIN `files` f ON f.id = m.attachment_id
            WHERE m.group_id = ?
              AND (
                    (m.sender_id = ? AND m.recipient_id = ?)
                 OR (m.sender_id = ? AND m.recipient_id = ?)
              )
            ORDER BY m.created_at ASC
            LIMIT 200
        ");
        mysqli_stmt_bind_param(
                $stmt, "iiiii",
                $activeGroupID,
                $studentID, $dmStudentID,
                $dmStudentID, $studentID
        );
    } else {
        $stmt = mysqli_prepare($conn, "
            SELECT
                m.id,
                m.content,
                m.created_at,
                m.sender_id,
                m.sender_user_id,
                m.recipient_id,
                m.attachment_id,
                m.is_pinned,
                COALESCE(su.username, tu.username) AS sender_name,
                CASE WHEN tu.role = 'teacher' THEN 'teacher' ELSE gm.role END AS sender_role,
                f.file_name     AS attachment_name,
                f.file_size     AS attachment_size,
                f.file_type     AS attachment_type
            FROM `messages` m
            LEFT JOIN `students` s ON s.id = m.sender_id
            LEFT JOIN `users` su ON su.id = s.user_id
            LEFT JOIN `users` tu ON tu.id = m.sender_user_id
            LEFT JOIN `group_members` gm
                   ON gm.group_id = m.group_id AND gm.student_id = m.sender_id
            LEFT JOIN `files` f ON f.id = m.attachment_id
            WHERE m.group_id = ?
              AND m.recipient_id IS NULL
            ORDER BY m.created_at ASC
            LIMIT 200
        ");
        mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    }

    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $messages[] = $row;
    }
    mysqli_stmt_close($stmt);

    // Load every attachment for each message. Legacy messages still use attachment_id.
    $messageAttachments = array();
    if (count($messages) > 0) {
        $messageIDs = array();
        foreach ($messages as $chatMessage) {
            $messageIDs[] = (int)$chatMessage['id'];
        }
        $placeholders = implode(',', array_fill(0, count($messageIDs), '?'));
        $types = str_repeat('i', count($messageIDs));
        $sql = "
                SELECT
                    cmf.message_id,
                    f.id,
                    f.file_name,
                    f.file_size,
                    f.file_type
                FROM `chat_message_files` cmf
                JOIN `files` f ON f.id = cmf.file_id
                WHERE cmf.message_id IN ($placeholders)
                ORDER BY cmf.id ASC
            ";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, $types, ...$messageIDs);
        mysqli_stmt_execute($stmt);
        $rs = mysqli_stmt_get_result($stmt);
        while ($attachment = mysqli_fetch_assoc($rs)) {
            $messageID = (int)$attachment['message_id'];
            if (!isset($messageAttachments[$messageID])) {
                $messageAttachments[$messageID] = array();
            }
            $messageAttachments[$messageID][] = $attachment;
        }
        mysqli_stmt_close($stmt);
    }

    // ---- 查詢所有置頂訊息 ----
    if ($dmStudentID > 0) {
        $stmt = mysqli_prepare($conn, "
            SELECT
                m.id,
                m.content,
                m.sender_id,
                m.sender_user_id,
                m.attachment_id,
                m.pinned_at,
                COALESCE(su.username, tu.username) AS sender_name,
                f.file_name     AS attachment_name
            FROM `messages` m
            LEFT JOIN `students` s ON s.id = m.sender_id
            LEFT JOIN `users` su ON su.id = s.user_id
            LEFT JOIN `users` tu ON tu.id = m.sender_user_id
            LEFT JOIN `files` f ON f.id = m.attachment_id
            WHERE m.group_id = ?
              AND m.is_pinned = 1
              AND (
                    (m.sender_id = ? AND m.recipient_id = ?)
                 OR (m.sender_id = ? AND m.recipient_id = ?)
              )
            ORDER BY m.pinned_at DESC
        ");
        mysqli_stmt_bind_param(
                $stmt, "iiiii",
                $activeGroupID,
                $studentID, $dmStudentID,
                $dmStudentID, $studentID
        );
    } else {
        $stmt = mysqli_prepare($conn, "
            SELECT
                m.id,
                m.content,
                m.sender_id,
                m.sender_user_id,
                m.attachment_id,
                m.pinned_at,
                COALESCE(su.username, tu.username) AS sender_name,
                f.file_name     AS attachment_name
            FROM `messages` m
            LEFT JOIN `students` s ON s.id = m.sender_id
            LEFT JOIN `users` su ON su.id = s.user_id
            LEFT JOIN `users` tu ON tu.id = m.sender_user_id
            LEFT JOIN `files` f ON f.id = m.attachment_id
            WHERE m.group_id = ?
              AND m.recipient_id IS NULL
              AND m.is_pinned = 1
            ORDER BY m.pinned_at DESC
        ");
        mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    }
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $pinnedMessages[] = $row;
    }
    mysqli_stmt_close($stmt);
}

// =========================================================
// 7. Helper
// =========================================================
if (!function_exists('initials')) {
    function initials($name) {
        $parts = preg_split('/\s+/', trim($name));
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
        }
        return strtoupper(substr($name, 0, 2));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Group Chat | TeamBox</title>

    <link rel="stylesheet" href="assets/css/student_chat.css?v=<?= filemtime('assets/css/student_chat.css') ?>">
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
        <a href="student_task.php">Tasks</a>
        <a href="student_files.php">Files</a>
        <a href="student_tools.php">Tools</a>
        <a href="student_wiki.php">Notes</a>
        <a class="active" href="student_chat.php">Group Chat</a>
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
        <h1>Group Chat</h1>
        <p>
            Communicate with your team members, discuss project tasks,
            share updates and exchange project files.
        </p>
    </section>

    <?php if (count($myGroups) === 0): ?>

        <div class="empty-state">
            <h2>You don't have an active team yet</h2>
            <p>
                Group chat is only available after your team has been submitted
                to your supervisor. Create or manage your group first.
            </p>
            <a href="student_create_group.php" class="create-group-btn">
                Go to Create Group
            </a>
        </div>

    <?php else: ?>

        <?php if ($flashMsg !== ''): ?>
            <div class="alert <?php echo $flashType === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <?php echo htmlspecialchars($flashMsg); ?>
            </div>
        <?php endif; ?>

        <section class="chat-container">

            <aside class="member-sidebar">

                <div class="sidebar-heading">
                    <h2>My Groups</h2>
                    <p><?php echo count($myGroups); ?> group<?php echo count($myGroups) > 1 ? 's' : ''; ?></p>
                </div>

                <div class="group-list">
                    <?php foreach ($myGroups as $g): ?>
                        <?php
                        $gid = (int)$g['group_id'];
                        $unread = isset($unreadByGroup[$gid]) ? (int)$unreadByGroup[$gid] : 0;
                        ?>
                        <button type="button"
                                class="group-item <?php echo ((int)$g['group_id'] === $activeGroupID && $dmStudentID === 0) ? 'active' : ''; ?>"
                                onclick="window.location.href='student_chat.php?group_id=<?php echo $gid; ?>'">
                            <div class="group-icon">GRP</div>
                            <div class="group-details">
                                <h3><?php echo htmlspecialchars($g['group_name']); ?></h3>
                                <p><?php echo htmlspecialchars($g['project_name']); ?></p>
                            </div>
                            <?php if ($unread > 0): ?>
                                <span class="unread-badge"><?php echo $unread > 99 ? '99+' : $unread; ?></span>
                            <?php endif; ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="member-list">
                    <?php if ($groupTeacher): ?>
                        <div class="member-item" title="Project supervisor · Group chat participant">
                            <div class="member-avatar"><?php echo htmlspecialchars(initials($groupTeacher['name'])); ?></div>
                            <div class="member-details">
                                <h3><?php echo htmlspecialchars($groupTeacher['name']); ?></h3>
                                <p>Teacher · Project Supervisor</p>
                            </div>
                            <div class="member-right">
                                <span class="member-status <?php echo ((int)$groupTeacher['is_online'] === 1) ? '' : 'offline'; ?>"
                                      title="<?php echo ((int)$groupTeacher['is_online'] === 1) ? 'Online' : 'Offline'; ?>"></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($allMembers as $m): ?>
                        <?php if ((int)$m['student_id'] === $studentID) continue; ?>
                        <?php
                        $sid = (int)$m['student_id'];
                        $dmUnread = isset($unreadByMember[$sid]) ? (int)$unreadByMember[$sid] : 0;
                        ?>
                        <button type="button"
                                class="member-item <?php echo ((int)$m['student_id'] === $dmStudentID) ? 'active' : ''; ?>"
                                onclick="openDMChat(<?php echo $sid; ?>)"
                                title="Message <?php echo htmlspecialchars($m['name']); ?>">
                            <div class="member-avatar">
                                <?php echo htmlspecialchars(initials($m['name'])); ?>
                            </div>
                            <div class="member-details">
                                <h3><?php echo htmlspecialchars($m['name']); ?></h3>
                                <p><?php echo htmlspecialchars($m['group_names']); ?></p>
                            </div>
                            <div class="member-right">
                                <?php if ($dmUnread > 0): ?>
                                    <span class="unread-badge"><?php echo $dmUnread > 99 ? '99+' : $dmUnread; ?></span>
                                <?php endif; ?>
                                <span class="member-status <?php echo ((int)$m['is_online'] === 1) ? '' : 'offline'; ?>"
                                      title="<?php echo ((int)$m['is_online'] === 1) ? 'Online' : 'Offline'; ?>"></span>
                            </div>
                        </button>
                    <?php endforeach; ?>
                </div>

            </aside>

            <div class="chat-area">

                <header class="chat-header">
                    <div class="chat-title">
                        <?php if ($dmStudentID > 0 && $dmStudent): ?>
                            <h2>DM · <?php echo htmlspecialchars($dmStudent['name']); ?></h2>
                            <p><?php echo htmlspecialchars($myGroup['group_name']); ?> · <?php echo htmlspecialchars($myGroup['project_name']); ?></p>
                        <?php else: ?>
                            <h2><?php echo htmlspecialchars($myGroup['group_name']); ?> Group Chat</h2>
                            <p><?php echo count($groupMembers) + ($groupTeacher ? 1 : 0); ?> participants · <?php echo htmlspecialchars($myGroup['project_name']); ?></p>
                        <?php endif; ?>
                    </div>
                </header>

                <?php if (count($pinnedMessages) > 0): ?>
                    <div class="pinned-bar" id="pinnedBar">
                        <div class="pinned-bar-header">
                            <span>📌 Pinned Messages (<?php echo count($pinnedMessages); ?>)</span>
                            <button type="button"
                                    class="pinned-bar-toggle"
                                    id="pinnedToggleBtn"
                                    onclick="togglePinnedBar()">Hide</button>
                        </div>
                        <div class="pinned-bar-list">
                            <?php foreach ($pinnedMessages as $pm): ?>
                                <?php
                                $pinText = '';
                                $pinRaw  = trim((string)$pm['content']);

                                if (preg_match('/^__POLL__:(\d+)$/', $pinRaw, $pinPollMatch)) {
                                    $pollID2 = (int)$pinPollMatch[1];
                                    $pStmt2 = mysqli_prepare($conn, "SELECT title FROM `chat_polls` WHERE id = ? LIMIT 1");
                                    mysqli_stmt_bind_param($pStmt2, "i", $pollID2);
                                    mysqli_stmt_execute($pStmt2);
                                    $pRs2 = mysqli_stmt_get_result($pStmt2);
                                    $pRow2 = mysqli_fetch_assoc($pRs2);
                                    mysqli_stmt_close($pStmt2);
                                    $pinText = '📊 ' . ($pRow2 ? $pRow2['title'] : 'Poll');
                                } elseif (!empty($pm['attachment_name']) && $pinRaw === '') {
                                    $pinText = '📎 ' . $pm['attachment_name'];
                                } else {
                                    $pinText = $pinRaw;
                                }

                                if (mb_strlen($pinText) > 100) {
                                    $pinText = mb_substr($pinText, 0, 100) . '…';
                                }

                                $pinIsMe = ((int)$pm['sender_id'] === $studentID);
                                ?>
                                <div class="pinned-item"
                                     onclick="scrollToMessage(<?php echo (int)$pm['id']; ?>)"
                                     title="Jump to message">
                                    <span class="pinned-item-sender">
                                        <?php echo htmlspecialchars($pinIsMe ? 'You' : $pm['sender_name']); ?>
                                    </span>
                                    <span class="pinned-item-text"><?php echo htmlspecialchars($pinText); ?></span>
                                    <?php if ($pinIsMe): ?>
                                        <button type="button"
                                                class="pinned-unpin"
                                                onclick="event.stopPropagation(); unpinMessage(<?php echo (int)$pm['id']; ?>)"
                                                title="Unpin">✕</button>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="message-area" id="messageArea">

                    <?php if (count($messages) === 0): ?>
                        <p style="text-align:center; color:#888; padding:40px 0;">
                            <?php if ($dmStudentID > 0 && $dmStudent): ?>
                                No messages yet. Start the conversation with <?php echo htmlspecialchars($dmStudent['name']); ?> 👋
                            <?php else: ?>
                                No messages yet. Say hello to your team 👋
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>

                    <?php
                    $lastDate = '';
                    foreach ($messages as $msg):
                        $isMe = ((int)$msg['sender_id'] === $studentID);

                        $msgDate = date('d M Y', strtotime($msg['created_at']));
                        if ($msgDate !== $lastDate):
                            $lastDate = $msgDate;
                            ?>
                            <div class="date-separator"><?php echo htmlspecialchars($msgDate); ?></div>
                        <?php endif; ?>

                        <?php
                        $contentRaw = trim((string)$msg['content']);
                        $isPollMsg  = preg_match('/^__POLL__:(\d+)$/', $contentRaw, $pollMatch);
                        $pollID     = $isPollMsg ? (int)$pollMatch[1] : 0;

                        $pollRow        = null;
                        $pollOptions    = array();
                        $pollTotalVotes = 0;
                        $myVoteOptionID = 0;

                        if ($isPollMsg && $pollID > 0) {
                            $pStmt = mysqli_prepare($conn, "SELECT title, creator_id, created_at FROM `chat_polls` WHERE id = ? AND group_id = ? LIMIT 1");
                            mysqli_stmt_bind_param($pStmt, "ii", $pollID, $activeGroupID);
                            mysqli_stmt_execute($pStmt);
                            $pRs = mysqli_stmt_get_result($pStmt);
                            $pollRow = mysqli_fetch_assoc($pRs);
                            mysqli_stmt_close($pStmt);

                            if ($pollRow) {
                                $oStmt = mysqli_prepare($conn, "
                                    SELECT o.id, o.option_text, COUNT(v.id) AS vote_count
                                    FROM `chat_poll_options` o
                                    LEFT JOIN `chat_poll_votes` v ON v.option_id = o.id
                                    WHERE o.poll_id = ?
                                    GROUP BY o.id, o.option_text
                                    ORDER BY o.id
                                ");
                                mysqli_stmt_bind_param($oStmt, "i", $pollID);
                                mysqli_stmt_execute($oStmt);
                                $oRs = mysqli_stmt_get_result($oStmt);
                                while ($o = mysqli_fetch_assoc($oRs)) {
                                    $pollOptions[] = $o;
                                    $pollTotalVotes += (int)$o['vote_count'];
                                }
                                mysqli_stmt_close($oStmt);

                                $vStmt = mysqli_prepare($conn, "SELECT option_id FROM `chat_poll_votes` WHERE poll_id = ? AND voter_id = ? LIMIT 1");
                                mysqli_stmt_bind_param($vStmt, "ii", $pollID, $studentID);
                                mysqli_stmt_execute($vStmt);
                                $vRs = mysqli_stmt_get_result($vStmt);
                                $vRow = mysqli_fetch_assoc($vRs);
                                mysqli_stmt_close($vStmt);

                                if ($vRow) {
                                    $myVoteOptionID = (int)$vRow['option_id'];
                                }
                            }
                        }

                        $isPinned = !empty($msg['is_pinned']);
                        ?>

                        <div class="message-row <?php echo $isMe ? 'my-message' : ''; ?>"
                             data-msg-id="<?php echo (int)$msg['id']; ?>">
                            <?php if (!$isMe): ?>
                                <div class="message-avatar">
                                    <?php echo htmlspecialchars(initials($msg['sender_name'])); ?>
                                </div>
                            <?php endif; ?>

                            <div class="message-content">

                                <?php if ($isMe): ?>
                                    <div class="msg-actions">
                                        <button type="button"
                                                class="msg-menu-btn"
                                                onclick="toggleMsgMenu(event, <?php echo (int)$msg['id']; ?>)"
                                                title="More">⋯</button>
                                        <div class="msg-menu" id="msgMenu-<?php echo (int)$msg['id']; ?>">
                                            <button type="button"
                                                    onclick="pinMessage(<?php echo (int)$msg['id']; ?>)">
                                                <?php echo $isPinned ? 'Unpin' : 'Pin'; ?>
                                            </button>
                                            <button type="button"
                                                    class="danger"
                                                    onclick="deleteMessage(<?php echo (int)$msg['id']; ?>)">
                                                Delete
                                            </button>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <p class="sender-name">
                                    <?php if ($isMe): ?>
                                        You
                                    <?php else: ?>
                                        <?php echo htmlspecialchars($msg['sender_name'] ?: 'Unknown'); ?>
                                        <?php if (isset($msg['sender_role']) && $msg['sender_role'] === 'teacher'): ?>
                                            · Teacher
                                        <?php elseif (isset($msg['sender_role']) && $msg['sender_role'] === 'leader'): ?>
                                            · Team Leader
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($isPinned): ?>
                                        <span class="pinned-flag">📌 Pinned</span>
                                    <?php endif; ?>
                                </p>

                                <?php if ($isPollMsg && $pollRow): ?>
                                    <div class="poll-card" data-poll-id="<?php echo $pollID; ?>">
                                        <div class="poll-header">
                                            <div class="poll-icon">📊</div>
                                            <div class="poll-title"><?php echo htmlspecialchars($pollRow['title']); ?></div>
                                        </div>
                                        <?php foreach ($pollOptions as $opt): ?>
                                            <?php
                                            $oid     = (int)$opt['id'];
                                            $votes   = (int)$opt['vote_count'];
                                            $pct     = $pollTotalVotes > 0 ? round($votes / $pollTotalVotes * 100) : 0;
                                            $isVoted = ($myVoteOptionID === $oid);
                                            ?>
                                            <button type="button"
                                                    class="poll-option <?php echo $isVoted ? 'voted' : ''; ?>"
                                                    data-option-id="<?php echo $oid; ?>"
                                                    onclick="votePoll(<?php echo $pollID; ?>, <?php echo $oid; ?>)">
                                                <div class="poll-option-bar" style="width: <?php echo $pct; ?>%;"></div>
                                                <div class="poll-option-text">
                                                    <span class="poll-option-label">
                                                        <?php if ($isVoted): ?>✓ <?php endif; ?>
                                                        <?php echo htmlspecialchars($opt['option_text']); ?>
                                                    </span>
                                                    <span class="poll-option-count">
                                                        <?php echo $votes; ?> (<?php echo $pct; ?>%)
                                                    </span>
                                                </div>
                                            </button>
                                        <?php endforeach; ?>
                                        <div class="poll-meta">
                                            <span class="poll-total">
                                                <?php echo $pollTotalVotes; ?> vote<?php echo $pollTotalVotes !== 1 ? 's' : ''; ?>
                                            </span>
                                            <?php if ($myVoteOptionID > 0): ?>
                                                <span class="voted-tag">You voted · tap another option to change</span>
                                            <?php else: ?>
                                                <span>Tap an option to vote</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                <?php elseif (!empty($msg['content'])): ?>
                                    <div class="message-bubble">
                                        <?php echo nl2br(htmlspecialchars($msg['content'])); ?>
                                    </div>
                                <?php endif; ?>

                                <?php
                                $filesForMessage = isset($messageAttachments[(int)$msg['id']])
                                        ? $messageAttachments[(int)$msg['id']]
                                        : array();
                                if (count($filesForMessage) === 0 && !empty($msg['attachment_id'])) {
                                    $filesForMessage[] = array(
                                            'id' => (int)$msg['attachment_id'],
                                            'file_name' => $msg['attachment_name'],
                                            'file_size' => $msg['attachment_size'],
                                            'file_type' => $msg['attachment_type']
                                    );
                                }
                                ?>
                                <?php if (count($filesForMessage) > 0): ?>
                                    <div class="message-attachments">
                                        <?php foreach ($filesForMessage as $attachedFile): ?>
                                            <?php
                                            $attachedExt = strtolower(pathinfo($attachedFile['file_name'], PATHINFO_EXTENSION));
                                            $attachedIsImage = in_array($attachedExt, array('png', 'jpg', 'jpeg', 'gif', 'webp'), true);
                                            ?>
                                            <?php if ($attachedIsImage): ?>
                                                <div class="attachment-image-wrap">
                                                    <a href="open_file.php?id=<?php echo (int)$attachedFile['id']; ?>" target="_blank">
                                                        <img
                                                                src="open_file.php?id=<?php echo (int)$attachedFile['id']; ?>"
                                                                alt="<?php echo htmlspecialchars($attachedFile['file_name']); ?>"
                                                                class="attachment-image"
                                                                loading="lazy"
                                                        >
                                                    </a>
                                                    <div class="attachment-image-meta">
                                                        <a
                                                                href="download_file.php?id=<?php echo (int)$attachedFile['id']; ?>"
                                                                class="file-name-small"
                                                        ><?php echo htmlspecialchars($attachedFile['file_name']); ?></a>
                                                        <span class="file-size-small"><?php echo htmlspecialchars($attachedFile['file_size']); ?></span>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <a
                                                        href="download_file.php?id=<?php echo (int)$attachedFile['id']; ?>"
                                                        class="attachment-chip"
                                                >
                                                    <div class="attachment-icon">
                                                        <?php echo htmlspecialchars($attachedFile['file_type'] ?: 'FILE'); ?>
                                                    </div>
                                                    <div class="attachment-info">
                                                        <h4><?php echo htmlspecialchars($attachedFile['file_name']); ?></h4>
                                                        <p><?php echo htmlspecialchars($attachedFile['file_size']); ?></p>
                                                    </div>
                                                </a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <span class="message-time">
                                    <?php echo date('H:i', strtotime($msg['created_at'])); ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>

                <form action="student_chat.php?group_id=<?php echo $activeGroupID; ?><?php echo ($dmStudentID > 0 ? '&dm=' . $dmStudentID : ''); ?>"
                      method="post"
                      enctype="multipart/form-data"
                      class="message-input-area"
                      id="chatForm">

                    <input type="hidden" name="sendMessage" value="1">

                    <?php if ($dmStudentID > 0): ?>
                        <input type="hidden" name="recipient_id" value="<?php echo $dmStudentID; ?>">
                    <?php endif; ?>

                    <button type="button" class="attach-button" id="attachBtn" title="More options">
                        +
                    </button>

                    <div class="attach-menu" id="attachMenu">
                        <button type="button" class="attach-menu-item" onclick="openVoteModal()">
                            <span class="menu-emoji">📊</span>
                            <span>Create Vote</span>
                        </button>
                        <button type="button" class="attach-menu-item" onclick="chooseUploadFile()">
                            <span class="menu-emoji">📎</span>
                            <span>Upload File</span>
                        </button>
                    </div>

                    <input type="file"
                           id="chatFile"
                           name="chatFiles[]"
                           multiple
                           style="display:none;"
                           accept="<?php echo htmlspecialchars(teamboxUploadAccept('standard'), ENT_QUOTES, 'UTF-8'); ?>"
                           onchange="onFileSelected()">

                    <div class="selected-files" id="selectedFiles"></div>

                    <textarea
                            name="message"
                            id="messageInput"
                            class="message-input"
                            placeholder="<?php echo $dmStudentID > 0 ? 'Message ' . htmlspecialchars($dmStudent['name']) . '...' : 'Type your message...'; ?> (Enter to send, Shift+Enter for new line)"
                            aria-label="Type your message"></textarea>

                    <button type="button"
                            class="emoji-button"
                            id="emojiButton"
                            title="Insert emoji">
                        😊
                    </button>

                    <button type="submit" class="send-button" id="sendButton" disabled>
                        Send
                    </button>

                    <div class="emoji-picker" id="emojiPicker">
                        <div class="emoji-picker-header">
                            <span>Emojis</span>
                            <button type="button" class="emoji-picker-close" id="emojiClose">✕</button>
                        </div>

                        <div class="emoji-categories" id="emojiCategories">
                            <button type="button" class="emoji-cat-btn active" data-cat="smileys">😀</button>
                            <button type="button" class="emoji-cat-btn" data-cat="gestures">👍</button>
                            <button type="button" class="emoji-cat-btn" data-cat="hearts">❤️</button>
                            <button type="button" class="emoji-cat-btn" data-cat="animals">🐶</button>
                            <button type="button" class="emoji-cat-btn" data-cat="food">🍔</button>
                            <button type="button" class="emoji-cat-btn" data-cat="objects">💡</button>
                            <button type="button" class="emoji-cat-btn" data-cat="symbols">✅</button>
                        </div>

                        <div class="emoji-scroll" id="emojiScroll">
                            <div class="emoji-grid" id="emojiGrid"></div>
                        </div>
                    </div>

                </form>

                <div class="input-hint">
                    <span class="hint-text">
                        Press <strong>Enter</strong> to send · <strong>Shift + Enter</strong> for new line
                    </span>
                    <span class="char-count" id="charCount">0 / 1000</span>
                </div>

            </div>
        </section>

        <!-- ===== 建立投票 Modal ===== -->
        <div class="vote-modal-overlay" id="voteModal">
            <div class="vote-modal" role="dialog" aria-modal="true" aria-labelledby="voteModalTitle">
                <div class="vote-modal-header">
                    <h3 id="voteModalTitle">Create a Vote</h3>
                    <button type="button" class="vote-modal-close" id="voteModalClose" aria-label="Close">✕</button>
                </div>

                <form method="post" action="student_chat.php?group_id=<?php echo $activeGroupID; ?>" id="voteForm">
                    <input type="hidden" name="createPoll" value="1">

                    <div class="vote-modal-body">
                        <label class="vote-label" for="pollTitle">Question / Title</label>
                        <input type="text"
                               id="pollTitle"
                               name="pollTitle"
                               class="vote-input"
                               placeholder="e.g. When should we meet?"
                               maxlength="200"
                               required>

                        <label class="vote-label" style="margin-top:16px;">Options (at least 2)</label>
                        <div id="voteOptions">
                            <div class="vote-option-row">
                                <input type="text" name="pollOption[]" class="vote-input vote-option-input" required placeholder="Option 1">
                                <button type="button" class="vote-remove-option"
                                        onclick="removeVoteOption(this)"
                                        title="Remove option">−</button>
                            </div>
                            <div class="vote-option-row">
                                <input type="text" name="pollOption[]" class="vote-input vote-option-input" required placeholder="Option 2">
                                <button type="button" class="vote-remove-option"
                                        onclick="removeVoteOption(this)"
                                        title="Remove option">−</button>
                            </div>
                        </div>
                        <button type="button" class="vote-add-option" id="voteAddOption">+ Add Option</button>
                    </div>

                    <div class="vote-modal-footer">
                        <button type="submit" class="vote-submit">Create Vote</button>
                    </div>
                </form>
            </div>
        </div>

    <?php endif; ?>

</main>

    <script>
        var studentChatConfig = <?php echo json_encode(array(
            'groupId' => (int)$activeGroupID,
            'chatUrl' => 'student_chat.php?group_id=' . (int)$activeGroupID,
            'messageUrl' => 'student_chat.php?group_id=' . (int)$activeGroupID . ($dmStudentID > 0 ? '&dm=' . (int)$dmStudentID : ''),
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="assets/js/student_chat.js?v=<?= filemtime('assets/js/student_chat.js') ?>"></script>


    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>
