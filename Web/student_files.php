<?php
session_start();

require_once __DIR__ . '/db.php';
/** @var mysqli $conn */

if (!isset($conn) || !$conn) {
    die('Database connection failed. Please check db.php.');
}

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

// =========================================================
// 0. Helper functions (must be defined before any calls)
// =========================================================
if (!function_exists('formatBytes')) {
    function formatBytes($bytes) {
        if ($bytes < 1024)               return $bytes . ' B';
        if ($bytes < 1024 * 1024)        return round($bytes / 1024, 1) . ' KB';
        if ($bytes < 1024 * 1024 * 1024) return round($bytes / 1024 / 1024, 1) . ' MB';
        return round($bytes / 1024 / 1024 / 1024, 2) . ' GB';
    }
}

if (!function_exists('parseSizeToBytes')) {
    function parseSizeToBytes($size) {
        if (empty($size)) return 0;
        if (is_numeric($size)) return (int)$size;
        $size = strtoupper(trim($size));
        $num  = (float)$size;
        if (strpos($size, 'GB') !== false) return (int)($num * 1024 * 1024 * 1024);
        if (strpos($size, 'MB') !== false) return (int)($num * 1024 * 1024);
        if (strpos($size, 'KB') !== false) return (int)($num * 1024);
        if (strpos($size, 'B')  !== false) return (int)$num;
        return (int)$num;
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

if (!function_exists('statusClassFile')) {
    function statusClassFile($status) {
        switch ($status) {
            case 'Accepted': return 'status-accepted';
            case 'Rejected': return 'status-rejected';
            default:         return 'status-unviewed';
        }
    }
}

if (!function_exists('statusLabelFile')) {
    function statusLabelFile($status) {
        switch ($status) {
            case 'Accepted': return 'Accepted';
            case 'Rejected': return 'Rejected';
            default:         return 'Unviewed';
        }
    }
}

if (!function_exists('renderFileItem')) {
    function renderFileItem($f) {
        $ext = strtoupper($f['file_type'] ?: pathinfo($f['file_name'], PATHINFO_EXTENSION));
        $ext = $ext ?: 'FILE';

        $statusClass  = statusClassFile($f['status']);
        $statusLabel  = statusLabelFile($f['status']);

        // Prefer display_name if set
        $shownName    = !empty($f['display_name']) ? $f['display_name'] : $f['file_name'];
        $safeName     = htmlspecialchars($shownName);
        $safeFile     = htmlspecialchars($f['file_name']);
        $safeNotes    = !empty($f['notes']) ? htmlspecialchars($f['notes']) : '';
        $safeExt      = htmlspecialchars($ext);
        $safeUploader = htmlspecialchars($f['uploader_name'] ?: '—');
        $safeSize     = htmlspecialchars($f['file_size'] ?: '—');
        $ago          = timeAgo($f['uploaded_at']);
        $fileID       = (int)$f['id'];

        echo '<article class="file-item">';
        echo   '<div class="file-icon">' . $safeExt . '</div>';
        echo   '<div class="file-information">';
        echo     '<h3>' . $safeName . '</h3>';

        if ($shownName !== $f['file_name']) {
            echo '<p class="orig-name">' . $safeFile . '</p>';
        }

        echo     '<p>Uploaded by ' . $safeUploader . ' · ' . $safeSize . '</p>';

        if ($safeNotes !== '') {
            echo '<p class="file-notes">' . $safeNotes . '</p>';
        }

        echo   '</div>';
        echo   '<div class="file-detail"><h4>Uploaded</h4><p>' . $ago . '</p></div>';
        echo   '<div class="file-detail hide-md"><h4>Status</h4><span class="status-pill ' . $statusClass . '">' . $statusLabel . '</span></div>';
        echo   '<div class="file-actions">';
        echo     '<a href="open_file.php?id=' . $fileID . '" target="_blank" class="text-link">Open</a>';
        echo     '<a href="download_file.php?id=' . $fileID . '" class="text-link">Download</a>';
        echo   '</div>';
        echo '</article>';
    }
}

// =========================================================
// 1. Unread notifications + preview
// =========================================================
$userID = (int) $_SESSION['userID'];

$unreadNotifications = 0;
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM `notifications` WHERE user_id = ? AND is_read = 0");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
$unreadNotifications = (int)$rc['c'];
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
// 2. student_id
// =========================================================
$studentID = 0;
$stmt = mysqli_prepare($conn, "SELECT id FROM `students` WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$rc = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if (!$rc) {
    header('Location: logout.php');
    exit;
}
$studentID = (int)$rc['id'];

// =========================================================
// 3. All active groups of this student (Voting / Executing)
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
// 4. Determine active group
// =========================================================
$activeGroupID = 0;
if (isset($_GET['group_id'])) {
    $activeGroupID = (int)$_GET['group_id'];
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
    $activeGroupID = (int)$myGroup['group_id'];
}

// =========================================================
// 4.5 Folder actions
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $myGroup) {
    if (isset($_POST['createFolder'])) {
        $folderName = trim(isset($_POST['folderName']) ? $_POST['folderName'] : '');
        $folderName = preg_replace('/\s+/', ' ', $folderName);

        if ($folderName === '' || strlen($folderName) > 120) {
            header('Location: student_files.php?group_id=' . $activeGroupID . '&msg=badfolder');
            exit;
        }

        $stmt = mysqli_prepare($conn, "
            INSERT INTO `file_folders` (group_id, created_by, folder_name)
            VALUES (?, ?, ?)
        ");
        mysqli_stmt_bind_param($stmt, "iis", $activeGroupID, $studentID, $folderName);
        $ok = mysqli_stmt_execute($stmt);
        $errno = mysqli_stmt_errno($stmt);
        mysqli_stmt_close($stmt);

        $message = $ok ? 'foldercreated' : ($errno === 1062 ? 'folderexists' : 'error');
        header('Location: student_files.php?group_id=' . $activeGroupID . '&msg=' . $message);
        exit;
    }

    if (isset($_POST['deleteFolder'])) {
        $folderID = (int)(isset($_POST['folderID']) ? $_POST['folderID'] : 0);

        // Delete all physical files in this group folder first.
        $stmt = mysqli_prepare($conn, "
            SELECT f.id, f.stored_name
            FROM `files` f
            JOIN `file_folders` ff ON ff.id = f.folder_id
            WHERE ff.id = ? AND ff.group_id = ?
        ");
        mysqli_stmt_bind_param($stmt, "ii", $folderID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        $folderFileResult = mysqli_stmt_get_result($stmt);
        $folderFileIDs = array();

        while ($folderFile = mysqli_fetch_assoc($folderFileResult)) {
            $folderFileIDs[] = (int)$folderFile['id'];
            if (!empty($folderFile['stored_name'])) {
                $path = __DIR__ . '/uploads/chat_files/' . basename($folderFile['stored_name']);
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
        mysqli_stmt_close($stmt);

        // Remove the folder file database records before deleting the folder.
        $stmt = mysqli_prepare($conn, "
            DELETE f
            FROM `files` f
            JOIN `file_folders` ff ON ff.id = f.folder_id
            WHERE ff.id = ? AND ff.group_id = ?
        ");
        mysqli_stmt_bind_param($stmt, "ii", $folderID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "
            DELETE FROM `file_folders`
            WHERE id = ? AND group_id = ?
        ");
        mysqli_stmt_bind_param($stmt, "ii", $folderID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        $deleted = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);

        header(
                'Location: student_files.php?group_id=' . $activeGroupID .
                '&msg=' . ($deleted ? 'folderdeleted' : 'error')
        );
        exit;
    }

    if (isset($_POST['deleteFolderFile'])) {
        $fileID = (int)(isset($_POST['fileID']) ? $_POST['fileID'] : 0);

        $stmt = mysqli_prepare($conn, "
            SELECT f.stored_name
            FROM `files` f
            JOIN `file_folders` ff ON ff.id = f.folder_id
            WHERE f.id = ? AND ff.group_id = ?
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $fileID, $activeGroupID);
        mysqli_stmt_execute($stmt);
        $fileRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($fileRow) {
            $stmt = mysqli_prepare($conn, "
                DELETE f
                FROM `files` f
                JOIN `file_folders` ff ON ff.id = f.folder_id
                WHERE f.id = ? AND ff.group_id = ?
            ");
            mysqli_stmt_bind_param($stmt, "ii", $fileID, $activeGroupID);
            mysqli_stmt_execute($stmt);
            $deleted = mysqli_stmt_affected_rows($stmt) > 0;
            mysqli_stmt_close($stmt);

            if ($deleted && !empty($fileRow['stored_name'])) {
                $path = __DIR__ . '/uploads/chat_files/' . basename($fileRow['stored_name']);
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        } else {
            $deleted = false;
        }

        header(
                'Location: student_files.php?group_id=' . $activeGroupID .
                '&msg=' . ($deleted ? 'filedeleted' : 'error')
        );
        exit;
    }
}

// =========================================================
// 5. Flash messages
// =========================================================
$flashMsg  = '';
$flashType = '';

if (isset($_GET['msg'])) {
    switch ($_GET['msg']) {
        case 'uploaded':
            $flashMsg  = 'File uploaded successfully.';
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
        case 'foldercreated':
            $flashMsg  = 'Folder created successfully.';
            $flashType = 'success';
            break;
        case 'folderdeleted':
            $flashMsg  = 'Folder and its files were deleted.';
            $flashType = 'success';
            break;
        case 'filedeleted':
            $flashMsg  = 'File deleted successfully.';
            $flashType = 'success';
            break;
        case 'folderexists':
            $flashMsg  = 'A folder with this name already exists.';
            $flashType = 'error';
            break;
        case 'badfolder':
            $flashMsg  = 'Enter a folder name between 1 and 120 characters.';
            $flashType = 'error';
            break;
        case 'error':
            $flashMsg  = 'Something went wrong. Please try again.';
            $flashType = 'error';
            break;
    }
}

// =========================================================
// 5.5 Project folders and their files
// =========================================================
$projectFolders = array();
$folderFiles = array();

if ($myGroup) {
    $stmt = mysqli_prepare($conn, "
        SELECT ff.id, ff.folder_name, ff.created_at, u.username AS creator_name
        FROM `file_folders` ff
        JOIN `students` s ON s.id = ff.created_by
        JOIN `users` u ON u.id = s.user_id
        WHERE ff.group_id = ?
        ORDER BY ff.folder_name ASC
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $folderResult = mysqli_stmt_get_result($stmt);

    while ($folder = mysqli_fetch_assoc($folderResult)) {
        $projectFolders[] = $folder;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "
        SELECT
            f.id,
            f.folder_id,
            f.file_name,
            f.display_name,
            f.file_size,
            f.file_type,
            f.uploaded_at,
            u.username AS uploader_name
        FROM `files` f
        JOIN `file_folders` ff ON ff.id = f.folder_id
        JOIN `students` s ON s.id = f.uploader_id
        JOIN `users` u ON u.id = s.user_id
        WHERE ff.group_id = ?
        ORDER BY f.uploaded_at DESC
    ");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $folderFilesResult = mysqli_stmt_get_result($stmt);

    while ($folderFile = mysqli_fetch_assoc($folderFilesResult)) {
        $folderID = (int)$folderFile['folder_id'];
        if (!isset($folderFiles[$folderID])) {
            $folderFiles[$folderID] = array();
        }
        $folderFiles[$folderID][] = $folderFile;
    }
    mysqli_stmt_close($stmt);
}

// =========================================================
// 6. Filters
// =========================================================
$filterStatus = isset($_GET['status']) ? trim($_GET['status']) : 'all';
$filterSearch = isset($_GET['q'])      ? trim($_GET['q'])      : '';

// =========================================================
// 7. Load files (with filters)
// =========================================================
$files = array();
$fileCount    = 0;
$taskCount    = 0;
$recentWeek   = 0;
$storageBytes = 0;

if ($myGroup) {

    $where  = array("f.group_id = ?", "f.folder_id IS NULL");
    $params = array($activeGroupID);
    $types  = 'i';

    if ($filterStatus !== 'all' && $filterStatus !== '') {
        $where[]  = "f.status = ?";
        $params[] = $filterStatus;
        $types   .= 's';
    }

    if ($filterSearch !== '') {
        $where[]  = "(f.file_name LIKE ? OR f.display_name LIKE ? OR t.title LIKE ?)";
        $params[] = '%' . $filterSearch . '%';
        $params[] = '%' . $filterSearch . '%';
        $params[] = '%' . $filterSearch . '%';
        $types   .= 'sss';
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);

    $sql = "
        SELECT
            f.id,
            f.file_name,
            f.display_name,
            f.notes,
            f.file_size,
            f.file_type,
            f.status,
            f.uploaded_at,
            f.task_id,
            t.title AS task_title,
            u.username AS uploader_name
        FROM `files` f
        LEFT JOIN `tasks`    t ON t.id = f.task_id
        LEFT JOIN `students` s ON s.id = f.uploader_id
        LEFT JOIN `users`    u ON u.id = s.user_id
        $whereSql
        ORDER BY f.uploaded_at DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $files[] = $row;
    }
    mysqli_stmt_close($stmt);
}

// =========================================================
// 8. Summary statistics
// =========================================================
if ($myGroup) {
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM `files` WHERE group_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rc = mysqli_fetch_assoc($rs);
    $fileCount = (int)$rc['c'];
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "SELECT COUNT(DISTINCT task_id) AS c FROM `files` WHERE group_id = ? AND task_id IS NOT NULL");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rc = mysqli_fetch_assoc($rs);
    $taskCount = (int)$rc['c'];
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM `files` WHERE group_id = ? AND uploaded_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $rc = mysqli_fetch_assoc($rs);
    $recentWeek = (int)$rc['c'];
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "SELECT file_size FROM `files` WHERE group_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $storageBytes += parseSizeToBytes($row['file_size']);
    }
    mysqli_stmt_close($stmt);
}

$storageText = formatBytes($storageBytes);
$storagePct  = min(100, round($storageBytes / (1024 * 1024 * 1024) * 100));

// =========================================================
// 9. Group files by task
// =========================================================
$groupedByTask = array();
$standalone    = array();

foreach ($files as $f) {
    if (!empty($f['task_id'])) {
        $groupedByTask[(int)$f['task_id']][] = $f;
    } else {
        $standalone[] = $f;
    }
}

// Sidebar identity (display only; does not change team data).
$sidebarStudentName = 'Student';
$sidebarNameStmt = mysqli_prepare($conn, "SELECT username FROM `users` WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($sidebarNameStmt, 'i', $userID);
mysqli_stmt_execute($sidebarNameStmt);
$sidebarNameRow = mysqli_fetch_assoc(mysqli_stmt_get_result($sidebarNameStmt));
if ($sidebarNameRow) $sidebarStudentName = $sidebarNameRow['username'];
mysqli_stmt_close($sidebarNameStmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shared Files | TeamBox</title>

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
            background: #d93025; color: white; border-radius: 9px;
            font-size: 11px; font-weight: bold;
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
        }
        .page-heading h1 { margin-bottom: 10px; font-size: 35px; }
        .page-heading p { color: #666; font-size: 17px; line-height: 1.6; }

        .alert { padding: 14px 18px; margin-bottom: 20px; border-radius: 8px; font-size: 14px; border-left: 4px solid; }
        .alert-success { background: #eaf7ee; color: #176b2c; border-color: #2e9d4d; }
        .alert-error   { background: #fdeeee; color: #a21b1b; border-color: #d32f2f; }

        .empty-state {
            padding: 60px 40px; background: white;
            border-radius: 15px; border-left: 6px solid black;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        .empty-state h2 { font-size: 24px; margin-bottom: 12px; }
        .empty-state p { color: #666; font-size: 15px; line-height: 1.6; max-width: 560px; margin: 0 auto 28px; }
        .empty-state .btn {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 200px; height: 50px; padding: 0 24px;
            background: black; color: white; border: 2px solid black;
            border-radius: 9px; font-size: 16px; font-weight: bold;
            text-decoration: none; cursor: pointer; transition: 0.3s;
        }
        .empty-state .btn:hover { background: #333; }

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
            border: 2px solid #ccc; border-radius: 8px;
            font-size: 14px; cursor: pointer; outline: none;
        }
        .group-switcher select:focus { border-color: black; }

        .summary-grid {
            display: grid; grid-template-columns: repeat(4, 1fr);
            gap: 20px; margin-bottom: 25px;
        }
        .summary-card {
            min-height: 145px; padding: 24px;
            background: white; border-left: 5px solid black;
            border-radius: 15px; box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .summary-card:hover { transform: translateY(-5px); box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15); }
        .summary-card h2 { margin-bottom: 15px; color: #666; font-size: 16px; }
        .summary-number { color: black; font-size: 34px; font-weight: bold; }
        .summary-description { margin-top: 7px; color: #777; font-size: 13px; }

        .upload-section {
            padding: 28px; margin-bottom: 25px;
            background: white; border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .section-title {
            padding-bottom: 15px; margin-bottom: 20px;
            border-bottom: 2px solid #eeeeee; font-size: 23px;
        }
        .upload-area {
            min-height: 170px; padding: 25px;
            background: #fafafa; border: 2px dashed #999;
            border-radius: 12px;
            display: flex; flex-direction: column;
            justify-content: center; align-items: center;
            text-align: center;
        }
        .upload-icon {
            width: 55px; height: 55px; margin-bottom: 15px;
            background: black; color: white; border-radius: 50%;
            display: flex; justify-content: center; align-items: center;
            font-size: 27px; font-weight: bold;
        }
        .upload-area h3 { margin-bottom: 7px; font-size: 19px; }
        .upload-area p { margin-bottom: 16px; color: #777; font-size: 14px; }
        .upload-form { display: flex; flex-direction: column; align-items: center; gap: 12px; width: 100%; }
        .file-input { display: none; }
        .upload-row {
            display: flex; align-items: center; gap: 12px; flex-wrap: wrap; justify-content: center;
        }
        .upload-btn {
            min-width: 160px; height: 45px; padding: 0 18px;
            background: white; color: black; border: 2px solid black;
            border-radius: 8px; font-size: 15px; cursor: pointer;
            display: flex; justify-content: center; align-items: center;
            transition: 0.3s; font-weight: bold;
        }
        .upload-btn:hover { background: black; color: white; }
        .file-preview {
            display: none; padding: 8px 12px; background: #eaf7ee;
            border: 2px solid #2e9d4d; border-radius: 8px;
            font-size: 13px; color: #176b2c; font-weight: 600;
            max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .file-preview.visible { display: block; }

        /* Extra fields shown after a file is selected */
        .upload-extra {
            display: none;
            width: 100%;
            max-width: 560px;
            margin-top: 14px;
            padding: 18px;
            background: white;
            border: 2px solid #ddd;
            border-radius: 10px;
            text-align: left;
        }
        .upload-extra.visible { display: block; }
        .upload-extra .form-group { margin-bottom: 14px; }
        .upload-extra .form-group:last-child { margin-bottom: 0; }
        .upload-extra label {
            display: block;
            margin-bottom: 6px;
            font-size: 13px;
            font-weight: bold;
            color: #333;
        }
        .upload-extra input[type="text"],
        .upload-extra textarea {
            width: 100%;
            padding: 10px 12px;
            background: white;
            border: 2px solid #ccc;
            border-radius: 8px;
            font-size: 14px;
            outline: none;
            font-family: inherit;
        }
        .upload-extra input[type="text"]:focus,
        .upload-extra textarea:focus { border-color: black; }
        .upload-extra .help-text {
            display: block;
            margin-top: 4px;
            color: #999;
            font-size: 12px;
            font-style: italic;
        }

        .submit-upload {
            min-width: 160px; height: 45px; padding: 0 18px;
            background: black; color: white; border: 2px solid black;
            border-radius: 8px; font-size: 15px; font-weight: bold;
            cursor: pointer; transition: 0.3s;
        }
        .submit-upload:hover { background: #333; }
        .submit-upload:disabled { background: #ccc; border-color: #ccc; color: #888; cursor: not-allowed; }

        .file-section {
            padding: 28px; background: white;
            border-radius: 15px; box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .file-section-header {
            padding-bottom: 18px; margin-bottom: 22px;
            border-bottom: 2px solid #eee;
            display: flex; justify-content: space-between;
            align-items: center; gap: 20px; flex-wrap: wrap;
        }
        .file-section-header h2 { font-size: 24px; }
        .toolbar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }

        .search-input, .filter-select {
            height: 44px; padding: 0 13px;
            background: white; color: #222; border: 2px solid #ccc;
            border-radius: 8px; font-size: 14px; outline: none;
        }
        .search-input { width: 220px; }
        .filter-select { min-width: 150px; cursor: pointer; }
        .search-input:focus, .filter-select:focus { border-color: black; }
        .filter-btn {
            height: 44px; padding: 0 16px; background: black; color: white;
            border: 2px solid black; border-radius: 8px;
            font-size: 14px; font-weight: bold; cursor: pointer; transition: 0.3s;
        }
        .filter-btn:hover { background: #333; }

        .file-group-heading {
            font-size: 14px; font-weight: bold; color: #555;
            margin: 20px 0 10px; text-transform: uppercase; letter-spacing: 0.06em;
        }
        .file-list { display: flex; flex-direction: column; gap: 12px; }

        .file-item {
            padding: 18px;
            background: #fafafa; border: 1px solid #ddd;
            border-radius: 11px;
            display: grid; grid-template-columns: 55px 2fr 1fr 1fr auto;
            align-items: center; gap: 18px;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .file-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }
        .file-icon {
            width: 50px; height: 50px; background: black; color: white;
            border-radius: 9px;
            display: flex; justify-content: center; align-items: center;
            font-size: 12px; font-weight: bold;
        }
        .file-information h3 {
            margin-bottom: 6px; font-size: 16px; word-break: break-word;
        }
        .file-information p { color: #777; font-size: 13px; }
        .file-information .orig-name {
            color: #aaa;
            font-size: 12px;
            font-style: italic;
            margin-bottom: 4px;
        }
        .file-information .file-notes {
            margin-top: 8px;
            padding: 8px 10px;
            background: #f3f5f8;
            border-left: 3px solid #245889;
            border-radius: 6px;
            color: #444;
            font-size: 13px;
            line-height: 1.5;
            white-space: pre-wrap;
        }
        .file-detail h4 { margin-bottom: 6px; color: #777; font-size: 12px; }
        .file-detail p { color: #222; font-size: 13px; font-weight: bold; }

        .status-pill {
            display: inline-block; padding: 4px 10px;
            border-radius: 15px; font-size: 11px; font-weight: bold;
            white-space: nowrap;
        }
        .status-unviewed { background: #f7f8fa; color: #6b6f78; border: 1px solid #e6e8eb; }
        .status-accepted { background: #eaf7ee; color: #176b2c; border: 1px solid #8bc79a; }
        .status-rejected { background: #fdeeee; color: #a21b1b; border: 1px solid #e6a0a0; }

        .file-actions { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        .text-link {
            color: black; font-size: 14px; text-decoration: underline; transition: color 0.3s;
        }
        .text-link:hover { color: #555; }

        .storage-area {
            margin-top: 25px; padding: 20px;
            background: #f7f7f7; border-radius: 10px;
        }
        .storage-heading {
            margin-bottom: 11px;
            display: flex; justify-content: space-between; align-items: center;
        }
        .storage-heading strong { font-size: 15px; }
        .storage-heading span { color: #666; font-size: 13px; }
        .storage-bar {
            width: 100%; height: 13px;
            background: #ddd; border-radius: 10px; overflow: hidden;
        }
        .storage-value { height: 100%; background: black; border-radius: 10px; }
        .storage-note { margin-top: 9px; color: #777; font-size: 13px; }

        .file-note {
            padding: 18px; margin-top: 22px;
            background: #f7f7f7; border-left: 5px solid black;
            border-radius: 8px;
            color: #666; font-size: 14px; line-height: 1.6;
        }

        .muted { color: #777; font-size: 14px; }


        .folder-section {
            padding: 28px;
            margin-bottom: 25px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.1);
        }
        .create-folder-form {
            display: flex;
            gap: 10px;
            margin-bottom: 24px;
            align-items: center;
            flex-wrap: wrap;
        }
        .folder-name-input {
            flex: 1;
            min-width: 240px;
            height: 44px;
            padding: 0 13px;
            border: 2px solid #ccc;
            border-radius: 8px;
            font-size: 14px;
            outline: none;
        }
        .folder-name-input:focus { border-color: black; }
        .create-folder-btn {
            height: 44px;
            padding: 0 18px;
            color: white;
            background: black;
            border: 2px solid black;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }
        .project-folder-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .project-folder {
            border: 1px solid #ddd;
            border-radius: 11px;
            overflow: hidden;
            background: #fafafa;
        }
        .folder-header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 15px 17px;
            background: #f3f5f8;
            border-bottom: 1px solid #ddd;
        }
        .folder-icon {
            width: 42px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            background: #245889;
            border-radius: 7px;
            font-size: 20px;
        }
        .folder-title { flex: 1; min-width: 0; }
        .folder-title h3 { font-size: 16px; }
        .folder-title p { margin-top: 3px; color: #777; font-size: 11px; }
        .folder-upload-label {
            height: 34px;
            padding: 0 12px;
            display: inline-flex;
            align-items: center;
            color: #245889;
            background: white;
            border: 1.5px solid #245889;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }
        .folder-upload-label:hover { color: white; background: #245889; }
        .folder-upload-label input { display: none; }
        .folder-delete-btn,
        .folder-file-delete-btn {
            width: 30px;
            height: 30px;
            padding-bottom: 3px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #c62828;
            background: white;
            border: 1.5px solid #c62828;
            border-radius: 7px;
            font-size: 20px;
            font-weight: bold;
            line-height: 1;
            cursor: pointer;
        }
        .folder-delete-btn:hover,
        .folder-file-delete-btn:hover { color: white; background: #c62828; }
        .folder-body { padding: 12px 16px; }
        .folder-empty { padding: 12px; color: #888; font-size: 13px; }
        .folder-file-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto auto auto;
            gap: 14px;
            align-items: center;
            padding: 10px 8px;
            border-bottom: 1px solid #e8e8e8;
        }
        .folder-file-row:last-child { border-bottom: 0; }
        .folder-file-name { min-width: 0; font-weight: bold; overflow-wrap: anywhere; }
        .folder-file-meta { color: #777; font-size: 12px; white-space: nowrap; }
        .folder-file-link { color: #175196; font-size: 12px; font-weight: bold; }

        @media (max-width: 1050px) {
            .summary-grid { grid-template-columns: repeat(2, 1fr); }
            .file-item { grid-template-columns: 55px 2fr 1fr auto; }
            .file-item .file-detail.hide-md { display: none; }
        }
        @media (max-width: 700px) {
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
            .summary-grid { grid-template-columns: 1fr; }
            .toolbar { align-items: stretch; flex-direction: column; }
            .search-input, .filter-select { width: 100%; }
            .file-item { grid-template-columns: 50px 1fr; }
            .file-detail, .file-actions { grid-column: 1 / -1; }
            .group-switcher { flex-direction: column; align-items: stretch; }
            .group-switcher select { min-width: 100%; }
        }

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
        <a class="active" href="student_files.php">Files</a>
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

    <section class="page-heading">
        <h1>Shared Files</h1>
        <p>
            Upload, download and manage your team project files.
            View file status, uploader and recent changes.
        </p>
    </section>

    <?php if (count($myGroups) === 0): ?>

        <div class="empty-state">
            <h2>You don't have an active team yet</h2>
            <p>
                Shared files are only available after your team has been submitted
                to your supervisor and voting has started.
                Create or manage your group first.
            </p>
            <a href="student_create_group.php" class="btn">Go to Create Group</a>
        </div>

    <?php else: ?>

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
                                . $g['project_name'] . ' / ' . $g['group_name']
                        );
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <script>
            function switchGroup(id) {
                window.location.href = 'student_files.php?group_id=' + id;
            }
        </script>
    <?php endif; ?>

    <?php if ($flashMsg !== ''): ?>
        <div class="alert <?php echo $flashType === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?php echo htmlspecialchars($flashMsg); ?>
        </div>
    <?php endif; ?>

        <!-- Summary -->
        <section class="summary-grid">
            <div class="summary-card">
                <h2>Total Files</h2>
                <p class="summary-number"><?php echo $fileCount; ?></p>
                <p class="summary-description">Files in this team workspace</p>
            </div>
            <div class="summary-card">
                <h2>Linked Tasks</h2>
                <p class="summary-number"><?php echo $taskCount; ?></p>
                <p class="summary-description">Tasks with attached files</p>
            </div>
            <div class="summary-card">
                <h2>Recent Uploads</h2>
                <p class="summary-number"><?php echo $recentWeek; ?></p>
                <p class="summary-description">Files uploaded this week</p>
            </div>
            <div class="summary-card">
                <h2>Storage Used</h2>
                <p class="summary-number"><?php echo $storagePct; ?>%</p>
                <p class="summary-description"><?php echo htmlspecialchars($storageText); ?> of 1 GB</p>
            </div>
        </section>

        <!-- Project folders -->
        <section class="folder-section">
            <h2 class="section-title">Create Folder</h2>

            <form method="post" class="create-folder-form">
                <input
                        type="text"
                        name="folderName"
                        class="folder-name-input"
                        maxlength="120"
                        placeholder="Enter folder name"
                        required
                >
                <button type="submit" name="createFolder" class="create-folder-btn">
                    + Create Folder
                </button>
            </form>

            <h2 class="section-title">Project Folders</h2>

            <?php if (count($projectFolders) === 0): ?>
                <p class="muted">No project folders yet.</p>
            <?php else: ?>
                <div class="project-folder-list">
                    <?php foreach ($projectFolders as $folder): ?>
                        <?php
                        $folderID = (int)$folder['id'];
                        $filesInFolder = isset($folderFiles[$folderID])
                                ? $folderFiles[$folderID]
                                : array();
                        ?>
                        <article class="project-folder">
                            <div class="folder-header">
                                <div class="folder-icon">▰</div>
                                <div class="folder-title">
                                    <h3><?php echo htmlspecialchars($folder['folder_name']); ?></h3>
                                    <p>
                                        <?php echo count($filesInFolder); ?> file(s)
                                        · Created by <?php echo htmlspecialchars($folder['creator_name']); ?>
                                    </p>
                                </div>

                                <form
                                        action="upload_folder_file.php"
                                        method="post"
                                        enctype="multipart/form-data"
                                >
                                    <input type="hidden" name="groupID" value="<?php echo $activeGroupID; ?>">
                                    <input type="hidden" name="folderID" value="<?php echo $folderID; ?>">
                                    <label class="folder-upload-label">
                                        + Add File
                                        <input
                                                type="file"
                                                name="folderFile"
                                                accept="<?php echo htmlspecialchars(teamboxUploadAccept('standard'), ENT_QUOTES, 'UTF-8'); ?>"
                                                title="Maximum <?php echo htmlspecialchars(teamboxUploadProfile('standard')['max_label'], ENT_QUOTES, 'UTF-8'); ?>"
                                                required
                                                onchange="if (this.files.length) this.form.submit();"
                                        >
                                    </label>
                                </form>

                                <form
                                        method="post"
                                        onsubmit="return confirm('Delete this folder and every file inside it?');"
                                >
                                    <input type="hidden" name="folderID" value="<?php echo $folderID; ?>">
                                    <button
                                            type="submit"
                                            name="deleteFolder"
                                            class="folder-delete-btn"
                                            title="Delete folder"
                                            aria-label="Delete folder"
                                    >−</button>
                                </form>
                            </div>

                            <div class="folder-body">
                                <?php if (count($filesInFolder) === 0): ?>
                                    <p class="folder-empty">This folder is empty.</p>
                                <?php else: ?>
                                    <?php foreach ($filesInFolder as $folderFile): ?>
                                        <?php
                                        $folderShownName = !empty($folderFile['display_name'])
                                                ? $folderFile['display_name']
                                                : $folderFile['file_name'];
                                        ?>
                                        <div class="folder-file-row">
                                            <div class="folder-file-name">
                                                <?php echo htmlspecialchars($folderShownName); ?>
                                            </div>
                                            <div class="folder-file-meta">
                                                <?php echo htmlspecialchars($folderFile['file_size'] ?: '—'); ?>
                                            </div>
                                            <a
                                                    href="download_file.php?id=<?php echo (int)$folderFile['id']; ?>"
                                                    class="folder-file-link"
                                            >Download</a>
                                            <form
                                                    method="post"
                                                    onsubmit="return confirm('Delete this file?');"
                                            >
                                                <input
                                                        type="hidden"
                                                        name="fileID"
                                                        value="<?php echo (int)$folderFile['id']; ?>"
                                                >
                                                <button
                                                        type="submit"
                                                        name="deleteFolderFile"
                                                        class="folder-file-delete-btn"
                                                        title="Delete file"
                                                        aria-label="Delete file"
                                                >−</button>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Upload -->
        <section class="upload-section">
            <h2 class="section-title">Upload New File</h2>

            <div class="upload-area">
                <div class="upload-icon">+</div>
                <h3>Select a project file</h3>
                <p>Supported: PDF, Office, text, ZIP, images, FIG, SQL and IPYNB · Maximum <?php echo htmlspecialchars(teamboxUploadProfile('standard')['max_label'], ENT_QUOTES, 'UTF-8'); ?></p>

                <form action="upload_shared_file.php" method="post"
                      enctype="multipart/form-data" class="upload-form" id="uploadForm">

                    <input type="hidden" name="groupID" value="<?php echo $activeGroupID; ?>">

                    <div class="upload-row">
                        <label for="fileUpload" class="upload-btn">Choose File</label>
                        <input type="file" id="fileUpload" name="sharedFile"
                               class="file-input"
                               accept="<?php echo htmlspecialchars(teamboxUploadAccept('standard'), ENT_QUOTES, 'UTF-8'); ?>"
                               onchange="onSharedFileSelected()">

                        <button type="submit" class="submit-upload" id="submitUpload" disabled>
                            Upload to Shared Files
                        </button>
                    </div>

                    <!-- Extra fields: shown after a file is selected -->
                    <div class="upload-extra" id="uploadExtra">

                        <div class="form-group">
                            <label for="displayName">Display Name</label>
                            <input type="text" id="displayName" name="displayName"
                                   placeholder="Enter a name for this file">

                        </div>

                        <div class="form-group">
                            <label for="fileNotes">Description / Notes (optional)</label>
                            <textarea id="fileNotes" name="fileNotes" rows="3"
                                      placeholder="Explain what this file is for, or leave a note for your teammates..."></textarea>
                        </div>

                    </div>

                    <div class="file-preview" id="filePreview"></div>
                </form>
            </div>
        </section>

        <!-- File list -->
        <section class="file-section">
            <div class="file-section-header">
                <h2>Project Files</h2>

                <form method="get" action="student_files.php" class="toolbar">
                    <input type="hidden" name="group_id" value="<?php echo $activeGroupID; ?>">

                    <input type="search" name="q" class="search-input"
                           placeholder="Search files"
                           value="<?php echo htmlspecialchars($filterSearch); ?>">

                    <select name="status" class="filter-select">
                        <option value="all"      <?php echo $filterStatus==='all'?'selected':''; ?>>All Status</option>
                        <option value="Unviewed" <?php echo $filterStatus==='Unviewed'?'selected':''; ?>>Unviewed</option>
                        <option value="Accepted" <?php echo $filterStatus==='Accepted'?'selected':''; ?>>Accepted</option>
                        <option value="Rejected" <?php echo $filterStatus==='Rejected'?'selected':''; ?>>Rejected</option>
                    </select>

                    <button type="submit" class="filter-btn">Filter</button>
                </form>
            </div>

            <?php if (count($files) === 0): ?>
                <p class="muted">No files match your filter.</p>
            <?php else: ?>

                <?php if (count($standalone) > 0): ?>

                    <div class="file-list">
                        <?php foreach ($standalone as $f): ?>
                            <?php renderFileItem($f); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php foreach ($groupedByTask as $taskID => $taskFiles): ?>
                    <h4 class="file-group-heading">
                        Task: <?php echo htmlspecialchars($taskFiles[0]['task_title']); ?>
                    </h4>
                    <div class="file-list">
                        <?php foreach ($taskFiles as $f): ?>
                            <?php renderFileItem($f); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>

            <?php endif; ?>

            <div class="storage-area">
                <div class="storage-heading">
                    <strong>Team Storage</strong>
                    <span><?php echo htmlspecialchars($storageText); ?> / 1 GB</span>
                </div>
                <div class="storage-bar">
                    <div class="storage-value" style="width: <?php echo $storagePct; ?>%;"></div>
                </div>
                <p class="storage-note">
                    <?php echo $storagePct; ?>% of the team storage has been used.
                </p>
            </div>

            <div class="file-note">
                Files uploaded here are shared with your team members and your supervisor.
                Your supervisor can view, accept or reject each file.
            </div>
        </section>

    <?php endif; ?>

</main>

<script>
    function onSharedFileSelected() {
        var input     = document.getElementById('fileUpload');
        var preview   = document.getElementById('filePreview');
        var submit    = document.getElementById('submitUpload');
        var extra     = document.getElementById('uploadExtra');
        var nameInput = document.getElementById('displayName');

        if (!input || !input.files || input.files.length === 0) {
            preview.classList.remove('visible');
            preview.textContent = '';
            extra.classList.remove('visible');
            submit.disabled = true;
            return;
        }

        var fileName = input.files[0].name;

        // Show selected filename
        preview.textContent = '✔ ' + fileName;
        preview.classList.add('visible');

        // Reveal the rename + notes fields
        extra.classList.add('visible');

        // Pre-fill display name (strip extension)
        nameInput.value = fileName.replace(/\.[^/.]+$/, '');

        submit.disabled = false;
    }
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
