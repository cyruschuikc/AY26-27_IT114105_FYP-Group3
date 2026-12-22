<?php
session_start();

require_once __DIR__ . '/db.php';
/** @var mysqli $conn */

// =========================================================
// random_bytes fallback（兼容 PHP 5.x）
// =========================================================
if (!function_exists('random_bytes')) {
    function random_bytes($length) {
        if (function_exists('openssl_random_pseudo_bytes')) {
            $bytes = openssl_random_pseudo_bytes($length, $strong);
            if ($bytes !== false && $strong === true) {
                return $bytes;
            }
        }

        if (function_exists('mcrypt_create_iv')) {
            $bytes = mcrypt_create_iv($length, MCRYPT_DEV_URANDOM);
            if ($bytes !== false) {
                return $bytes;
            }
        }

        $bytes = '';
        for ($i = 0; $i < $length; $i++) {
            $bytes .= chr(mt_rand(0, 255));
        }
        return $bytes;
    }
}

if (!isset($conn) || !$conn) {
    die('資料庫連線失敗，請檢查 db.php。');
}

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];

// =========================================================
// 取 student_id
// =========================================================
$stmt = mysqli_prepare($conn, "
    SELECT s.id AS student_id
    FROM `students` s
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
$studentID = (int) $rc['student_id'];

// 表單資料
$taskID  = (int) (isset($_POST['taskID'])  ? $_POST['taskID']  : 0);
$groupID = (int) (isset($_POST['groupID']) ? $_POST['groupID'] : 0);

if ($taskID === 0 || $groupID === 0) {
    header('Location: student_task.php?group_id=' . $groupID . '&msg=error');
    exit;
}

// =========================================================
// 確認 task 屬於此 group，而且自己係該 task 的負責人
// =========================================================
$stmt = mysqli_prepare($conn, "
    SELECT t.id, t.project_id, t.group_id, t.title
    FROM `tasks` t
    INNER JOIN `group_members` gm ON gm.group_id = t.group_id
    WHERE t.id = ?
      AND t.group_id = ?
      AND gm.student_id = ?
      AND t.assigned_to = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "iiii", $taskID, $groupID, $studentID, $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$task = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if (!$task) {
    // 不是組員 or 不是負責人 → 拒絕
    header('Location: student_task.php?group_id=' . $groupID . '&msg=error');
    exit;
}

$validation = teamboxUploadValidate(
    isset($_FILES['taskFile']) ? $_FILES['taskFile'] : null,
    'standard'
);
if (!$validation['ok']) {
    $code = 'uploadfail';
    if ($validation['code'] === 'missing') {
        $code = 'nofile';
    } elseif ($validation['code'] === 'bad_extension') {
        $code = 'badext';
    } elseif ($validation['code'] === 'too_large') {
        $code = 'toobig';
    }
    header('Location: student_task.php?group_id=' . $groupID . '&msg=' . $code);
    exit;
}

$origName = $validation['file_name'];
$fileSize = $validation['size'];
$tmpPath  = $validation['tmp_name'];
$ext      = $validation['extension'];

// =========================================================
// 上傳目錄（統一用 uploads/chat_files/）
// =========================================================
$uploadDir = __DIR__ . '/uploads/chat_files/';
$stored = teamboxUploadStoreFile($tmpPath, $uploadDir, 'task_' . $taskID, $ext);
if (!$stored['ok']) {
    header('Location: student_task.php?group_id=' . $groupID . '&msg=uploadfail');
    exit;
}
$storedName = $stored['stored_name'];
$targetPath = $stored['path'];
$sizeText = teamboxUploadFormatBytes($fileSize);
$fileType = strtoupper($ext);

// =========================================================
// INSERT 到 files（記得寫入 stored_name！）
// =========================================================
$stmt = mysqli_prepare($conn, "
    INSERT INTO `files`
        (project_id, group_id, task_id, uploader_id,
         file_name, stored_name, file_size, file_type, status)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Unviewed')
");
$projectId = (int) $task['project_id'];

mysqli_stmt_bind_param(
    $stmt, "iiiissss",
    $projectId, $groupID, $taskID, $studentID,
    $origName, $storedName, $sizeText, $fileType
);

if (!mysqli_stmt_execute($stmt)) {
    mysqli_stmt_close($stmt);
    @unlink($targetPath);
    header('Location: student_task.php?group_id=' . $groupID . '&msg=uploadfail');
    exit;
}
mysqli_stmt_close($stmt);

// 寫 activity
$stmt = mysqli_prepare($conn, "
    INSERT INTO `activities` (project_id, group_id, actor_id, action, detail)
    VALUES (?, ?, ?, 'uploaded', ?)
");
$detail = 'uploaded ' . $origName . ' to task "' . $task['title'] . '"';
mysqli_stmt_bind_param($stmt, "iiis", $projectId, $groupID, $userID, $detail);
mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

header('Location: student_task.php?group_id=' . $groupID . '&msg=uploaded');
exit;
