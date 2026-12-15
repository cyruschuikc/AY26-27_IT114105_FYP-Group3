<?php
session_start();
require_once __DIR__ . '/db.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int)$_SESSION['userID'];
$groupID = (int)(isset($_POST['groupID']) ? $_POST['groupID'] : 0);
$folderID = (int)(isset($_POST['folderID']) ? $_POST['folderID'] : 0);

$stmt = mysqli_prepare($conn, "
    SELECT s.id AS student_id, g.project_id
    FROM `students` s
    JOIN `group_members` gm ON gm.student_id = s.id
    JOIN `groups` g ON g.id = gm.group_id
    JOIN `file_folders` ff ON ff.group_id = g.id
    WHERE s.user_id = ? AND g.id = ? AND ff.id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "iii", $userID, $groupID, $folderID);
mysqli_stmt_execute($stmt);
$access = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$access || !isset($_FILES['folderFile']) || $_FILES['folderFile']['error'] !== UPLOAD_ERR_OK) {
    header('Location: student_files.php?group_id=' . $groupID . '&msg=uploadfail');
    exit;
}

$allowed = array(
    'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx',
    'png', 'jpg', 'jpeg', 'txt', 'zip', 'fig', 'sql', 'ipynb'
);
$originalName = basename($_FILES['folderFile']['name']);
$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

if (!in_array($extension, $allowed, true)) {
    header('Location: student_files.php?group_id=' . $groupID . '&msg=badext');
    exit;
}

$uploadDirectory = __DIR__ . '/uploads/chat_files/';
if (!is_dir($uploadDirectory)) {
    @mkdir($uploadDirectory, 0775, true);
}

$storedName = 'folder_' . $folderID . '_' . str_replace('.', '', uniqid('', true));
if ($extension !== '') {
    $storedName .= '.' . $extension;
}

if (!move_uploaded_file($_FILES['folderFile']['tmp_name'], $uploadDirectory . $storedName)) {
    header('Location: student_files.php?group_id=' . $groupID . '&msg=uploadfail');
    exit;
}

$bytes = (int)$_FILES['folderFile']['size'];
if ($bytes >= 1024 * 1024) {
    $fileSize = round($bytes / 1024 / 1024, 2) . ' MB';
} elseif ($bytes >= 1024) {
    $fileSize = round($bytes / 1024, 2) . ' KB';
} else {
    $fileSize = $bytes . ' B';
}
$fileType = strtoupper($extension ?: 'FILE');
$studentID = (int)$access['student_id'];
$projectID = (int)$access['project_id'];

$stmt = mysqli_prepare($conn, "
    INSERT INTO `files`
        (project_id, group_id, folder_id, uploader_id, file_name, display_name,
         stored_name, file_size, file_type, status)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Unviewed')
");
mysqli_stmt_bind_param(
    $stmt,
    "iiiisssss",
    $projectID,
    $groupID,
    $folderID,
    $studentID,
    $originalName,
    $originalName,
    $storedName,
    $fileSize,
    $fileType
);
mysqli_stmt_execute($stmt);
$ok = mysqli_stmt_affected_rows($stmt) > 0;
mysqli_stmt_close($stmt);

if (!$ok) {
    @unlink($uploadDirectory . $storedName);
}

header(
    'Location: student_files.php?group_id=' . $groupID .
    '&msg=' . ($ok ? 'uploaded' : 'uploadfail')
);
exit;

