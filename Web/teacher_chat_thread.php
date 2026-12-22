<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/teacher_chat_helpers.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];

$stmt = mysqli_prepare($conn, "
    SELECT t.id
    FROM `teachers` t
    INNER JOIN `users` u ON u.id = t.user_id
    WHERE t.user_id = ? AND u.role = 'teacher'
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$teacher = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if (!$teacher) {
    header('Location: login.php');
    exit;
}
$teacherId = (int) $teacher['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: teacher_messages.php');
    exit;
}

$groupId = isset($_POST['group_id']) ? (int) $_POST['group_id'] : 0;
$action  = isset($_POST['action']) ? $_POST['action'] : '';
$content = trim(isset($_POST['content']) ? $_POST['content'] : '');

$back = 'teacher_messages.php' . ($groupId > 0 ? '?group_id=' . $groupId : '');

if ($groupId <= 0) {
    header('Location: ' . $back);
    exit;
}

$groupAccess = teacherChatAccess($conn, $groupId, $teacherId);
if (!$groupAccess) {
    http_response_code(403);
    exit('You do not have permission to post in this team.');
}

// Unpin an announcement
if ($action === 'unpin') {
    $messageId = isset($_POST['message_id']) ? (int) $_POST['message_id'] : 0;
    if ($messageId > 0) {
        $stmt = mysqli_prepare($conn, "
            UPDATE `messages`
            SET is_pinned = 0, pinned_at = NULL, pinned_by_user_id = NULL
            WHERE id = ? AND group_id = ? AND is_pinned = 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $messageId, $groupId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    header('Location: ' . $back);
    exit;
}

$uploadedFileIDs = array();
$savedPhysicalFiles = array();

$fileNames = array();
$fileTypes = array();
$fileErrors = array();
$fileSizes = array();
$fileTmpNames = array();

if (isset($_FILES['chatFiles']) && is_array($_FILES['chatFiles']['name'])) {
    $fileNames = $_FILES['chatFiles']['name'];
    $fileTypes = isset($_FILES['chatFiles']['type']) ? $_FILES['chatFiles']['type'] : array();
    $fileErrors = isset($_FILES['chatFiles']['error']) ? $_FILES['chatFiles']['error'] : array();
    $fileSizes = isset($_FILES['chatFiles']['size']) ? $_FILES['chatFiles']['size'] : array();
    $fileTmpNames = isset($_FILES['chatFiles']['tmp_name']) ? $_FILES['chatFiles']['tmp_name'] : array();
} elseif (isset($_FILES['chatFile']) && is_array($_FILES['chatFile'])) {
    // Backward compatibility for the old single-file field.
    $fileNames = array($_FILES['chatFile']['name']);
    $fileTypes = array(isset($_FILES['chatFile']['type']) ? $_FILES['chatFile']['type'] : '');
    $fileErrors = array(isset($_FILES['chatFile']['error']) ? $_FILES['chatFile']['error'] : UPLOAD_ERR_NO_FILE);
    $fileSizes = array(isset($_FILES['chatFile']['size']) ? $_FILES['chatFile']['size'] : 0);
    $fileTmpNames = array(isset($_FILES['chatFile']['tmp_name']) ? $_FILES['chatFile']['tmp_name'] : '');
}

$selectedFileCount = 0;
foreach ($fileErrors as $index => $error) {
    if ((int) $error !== UPLOAD_ERR_NO_FILE) {
        $selectedFileCount++;
    }
}

if ($selectedFileCount > 10) {
    $_SESSION['teacher_chat_flash'] = array(
        'type' => 'error',
        'message' => 'You can attach a maximum of 10 files to one message.',
    );
    header('Location: ' . $back);
    exit;
}

$uploadError = '';
$hasAttachments = $selectedFileCount > 0;
if ($hasAttachments) {
    mysqli_begin_transaction($conn);
    $uploadDir = __DIR__ . '/uploads/chat_files/';

    foreach ($fileNames as $index => $originalRawName) {
        $error = isset($fileErrors[$index]) ? (int) $fileErrors[$index] : UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $validation = teamboxUploadValidate(array(
            'name' => $originalRawName,
            'type' => isset($fileTypes[$index]) ? $fileTypes[$index] : '',
            'tmp_name' => isset($fileTmpNames[$index]) ? $fileTmpNames[$index] : '',
            'error' => $error,
            'size' => isset($fileSizes[$index]) ? $fileSizes[$index] : 0,
        ), 'standard');
        if (!$validation['ok']) {
            $uploadError = $validation['message'];
            break;
        }

        $stored = teamboxUploadStoreFile(
            $validation['tmp_name'],
            $uploadDir,
            'teacher_chat_' . $groupId,
            $validation['extension']
        );
        if (!$stored['ok']) {
            $uploadError = $stored['message'];
            break;
        }
        $savedPhysicalFiles[] = $stored['path'];

        $stmt = mysqli_prepare($conn, "
            INSERT INTO `files`
                (project_id, group_id, task_id, uploader_id, uploader_teacher_id,
                 file_name, stored_name, file_size, file_type, status)
            VALUES (?, ?, NULL, NULL, ?, ?, ?, ?, ?, 'Unviewed')
        ");
        $fileSize = teamboxUploadFormatBytes($validation['size']);
        $fileType = strtoupper($validation['extension']);
        mysqli_stmt_bind_param(
            $stmt,
            "iiissss",
            $groupAccess['project_id'],
            $groupId,
            $teacherId,
            $validation['file_name'],
            $stored['stored_name'],
            $fileSize,
            $fileType
        );
        $fileRecordSaved = mysqli_stmt_execute($stmt);
        $newFileId = $fileRecordSaved ? (int) mysqli_insert_id($conn) : 0;
        mysqli_stmt_close($stmt);

        if (!$fileRecordSaved || $newFileId <= 0) {
            $uploadError = 'The file record could not be created.';
            break;
        }
        $uploadedFileIDs[] = $newFileId;
    }

    if ($uploadError !== '') {
        mysqli_rollback($conn);
        foreach ($savedPhysicalFiles as $savedPath) {
            if (is_file($savedPath)) {
                @unlink($savedPath);
            }
        }
        $_SESSION['teacher_chat_flash'] = array(
            'type' => 'error',
            'message' => $uploadError,
        );
        header('Location: ' . $back);
        exit;
    }
}

if ($content === '' && count($uploadedFileIDs) === 0) {
    if ($hasAttachments) {
        mysqli_rollback($conn);
    }
    header('Location: ' . $back);
    exit;
}

$length = function_exists('mb_strlen') ? mb_strlen($content) : strlen($content);
if ($length > 1000) {
    $content = function_exists('mb_substr') ? mb_substr($content, 0, 1000) : substr($content, 0, 1000);
}

$pin      = isset($_POST['pin']) ? 1 : 0;
$pinnedAt = $pin ? date('Y-m-d H:i:s') : null;
$pinnedBy = $pin ? $userID : null;
$legacyAttachmentId = count($uploadedFileIDs) > 0 ? $uploadedFileIDs[0] : null;

$stmt = mysqli_prepare($conn, "
    INSERT INTO `messages`
        (group_id, sender_id, sender_user_id, recipient_id, content, attachment_id,
         is_pinned, pinned_at, pinned_by_user_id)
    VALUES (?, NULL, ?, NULL, ?, ?, ?, ?, ?)
");
mysqli_stmt_bind_param(
    $stmt,
    "iisiisi",
    $groupId,
    $userID,
    $content,
    $legacyAttachmentId,
    $pin,
    $pinnedAt,
    $pinnedBy
);
$ok = mysqli_stmt_execute($stmt);
$messageId = $ok ? (int) mysqli_insert_id($conn) : 0;
mysqli_stmt_close($stmt);

if ($ok && $messageId > 0 && count($uploadedFileIDs) > 0) {
    foreach ($uploadedFileIDs as $fileId) {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO `chat_message_files` (message_id, file_id)
            VALUES (?, ?)
        ");
        mysqli_stmt_bind_param($stmt, "ii", $messageId, $fileId);
        $linked = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$linked) {
            $ok = false;
            break;
        }
    }
}

if ($ok && $messageId > 0) {
    if ($hasAttachments) {
        mysqli_commit($conn);
    }
    teacherChatMarkRead($conn, $userID, $groupId, $messageId);
} else {
    if ($hasAttachments) {
        mysqli_rollback($conn);
    }
    foreach ($savedPhysicalFiles as $savedPath) {
        if (is_file($savedPath)) {
            @unlink($savedPath);
        }
    }
    $_SESSION['teacher_chat_flash'] = array(
        'type' => 'error',
        'message' => 'The message could not be sent.',
    );
}

header('Location: ' . $back);
exit;
