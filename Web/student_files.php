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

    <link rel="stylesheet" href="assets/css/student_files.css?v=<?= filemtime('assets/css/student_files.css') ?>">
    <link rel="stylesheet" href="assets/css/student_shell.css?v=<?= filemtime('assets/css/student_shell.css') ?>">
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


    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>
