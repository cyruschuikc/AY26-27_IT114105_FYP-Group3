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

$attachmentId = null;
$newFilePath = '';

if (isset($_FILES['chatFile'])
    && is_array($_FILES['chatFile'])
    && (int) $_FILES['chatFile']['error'] !== UPLOAD_ERR_NO_FILE) {
    $upload = $_FILES['chatFile'];
    if ((int) $upload['error'] !== UPLOAD_ERR_OK || (int) $upload['size'] <= 0) {
        $_SESSION['teacher_chat_flash'] = array(
            'type' => 'error',
            'message' => 'The selected file could not be uploaded.',
        );
        header('Location: ' . $back);
        exit;
    }

    $allowedExtensions = array(
        'pdf', 'doc', 'docx', 'ppt', 'pptx',
        'xls', 'xlsx', 'png', 'jpg', 'jpeg',
        'gif', 'webp', 'txt', 'zip', 'fig', 'sql', 'ipynb',
    );
    $originalName = basename((string) $upload['name']);
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $maxUploadBytes = 20 * 1024 * 1024;

    if (!in_array($extension, $allowedExtensions, true)
        || (int) $upload['size'] > $maxUploadBytes) {
        $_SESSION['teacher_chat_flash'] = array(
            'type' => 'error',
            'message' => 'File type is not allowed or the file exceeds 20 MB.',
        );
        header('Location: ' . $back);
        exit;
    }

    $uploadDir = __DIR__ . '/uploads/chat_files/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $storedName = 'teacher_chat_' . $groupId . '_' . time() . '_'
        . bin2hex(random_bytes(4)) . '.' . $extension;
    $newFilePath = $uploadDir . $storedName;

    if (!move_uploaded_file($upload['tmp_name'], $newFilePath)) {
        $_SESSION['teacher_chat_flash'] = array(
            'type' => 'error',
            'message' => 'The file could not be saved on the server.',
        );
        header('Location: ' . $back);
        exit;
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO `files`
            (project_id, group_id, task_id, uploader_id, uploader_teacher_id,
             file_name, stored_name, file_size, file_type, status)
        VALUES (?, ?, NULL, NULL, ?, ?, ?, ?, ?, 'Unviewed')
    ");
    $fileSize = formatBytes((int) $upload['size']);
    $fileType = strtoupper($extension);
    mysqli_stmt_bind_param(
        $stmt,
        "iiissss",
        $groupAccess['project_id'],
        $groupId,
        $teacherId,
        $originalName,
        $storedName,
        $fileSize,
        $fileType
    );

    if (mysqli_stmt_execute($stmt)) {
        $attachmentId = (int) mysqli_insert_id($conn);
    }
    mysqli_stmt_close($stmt);

    if ($attachmentId === null) {
        @unlink($newFilePath);
        $_SESSION['teacher_chat_flash'] = array(
            'type' => 'error',
            'message' => 'The file record could not be created.',
        );
        header('Location: ' . $back);
        exit;
    }
}

if ($content === '' && $attachmentId === null) {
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

$stmt = mysqli_prepare($conn, "
    INSERT INTO `messages`
        (group_id, sender_id, sender_user_id, recipient_id, content, attachment_id,
         is_pinned, pinned_at, pinned_by_user_id)
    VALUES (?, NULL, ?, NULL, ?, ?, ?, ?, ?)
");
mysqli_stmt_bind_param(
    $stmt,
    "iisissi",
    $groupId,
    $userID,
    $content,
    $attachmentId,
    $pin,
    $pinnedAt,
    $pinnedBy
);
$ok = mysqli_stmt_execute($stmt);
$messageId = (int) mysqli_insert_id($conn);
mysqli_stmt_close($stmt);

if ($ok && $messageId > 0) {
    teacherChatMarkRead($conn, $userID, $groupId, $messageId);
} elseif ($attachmentId !== null) {
    $stmt = mysqli_prepare($conn, "DELETE FROM `files` WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $attachmentId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    if ($newFilePath !== '') {
        @unlink($newFilePath);
    }
    $_SESSION['teacher_chat_flash'] = array(
        'type' => 'error',
        'message' => 'The message could not be sent.',
    );
}

header('Location: ' . $back);
exit;
