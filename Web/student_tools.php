<?php
session_start();

// ===== session + database =====
require_once __DIR__ . '/db.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}
$userID = (int)$_SESSION['userID'];
$flash = '';
$flashType = '';
$unreadNotifications = 0;
$notificationCountStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM `notifications` WHERE user_id = ? AND is_read = 0");
if ($notificationCountStmt) {
    mysqli_stmt_bind_param($notificationCountStmt, 'i', $userID);
    mysqli_stmt_execute($notificationCountStmt);
    $notificationCountResult = mysqli_stmt_get_result($notificationCountStmt);
    $notificationCountRow = mysqli_fetch_assoc($notificationCountResult);
    $unreadNotifications = $notificationCountRow ? (int)$notificationCountRow['c'] : 0;
    mysqli_stmt_close($notificationCountStmt);
}

// Unread notification preview used by the shared Index navigation.
$unreadList = array();
$unreadListStmt = mysqli_prepare($conn, "SELECT id, type, title, message, created_at FROM `notifications` WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT 8");
if ($unreadListStmt) {
    mysqli_stmt_bind_param($unreadListStmt, 'i', $userID);
    if (mysqli_stmt_execute($unreadListStmt)) {
        $unreadListResult = mysqli_stmt_get_result($unreadListStmt);
        if ($unreadListResult) {
            while ($notification = mysqli_fetch_assoc($unreadListResult)) {
                $unreadList[] = $notification;
            }
        }
    }
    mysqli_stmt_close($unreadListStmt);
}

function cleanWordHtml($html) {
    $html = preg_replace('#<script(.*?)>(.*?)</script>#is', '', $html);
    $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
    $html = preg_replace('/javascript\s*:/i', '', $html);
    return $html;
}
function docxToEditorHtml($filePath) {
    if (!class_exists('ZipArchive')) return false;
    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) return false;
    $xml = $zip->getFromName('word/document.xml');
    if ($xml === false) { $zip->close(); return false; }

    $rels = array();
    $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
    if ($relsXml !== false) {
        $relsDom = new DOMDocument();
        if (@$relsDom->loadXML($relsXml)) {
            foreach ($relsDom->getElementsByTagName('Relationship') as $rel) {
                $rels[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
            }
        }
    }

    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $dom->loadXML($xml);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) { $zip->close(); return false; }

    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
    $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

    $renderRun = function($run) use ($xpath, $zip, $rels) {
        $html = '';
        foreach ($xpath->query('.//w:t|.//w:tab|.//w:br', $run) as $part) {
            if ($part->localName === 'tab') $html .= '&emsp;';
            elseif ($part->localName === 'br') {
                $type = $part->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'type');
                $html .= ($type === 'page') ? '<span class="docx-page-break"></span>' : '<br>';
            } else $html .= htmlspecialchars($part->textContent, ENT_QUOTES, 'UTF-8');
        }
        foreach ($xpath->query('.//a:blip', $run) as $blip) {
            $rid = $blip->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
            if ($rid && isset($rels[$rid])) {
                $target = str_replace('\\', '/', $rels[$rid]);
                $path = 'word/' . ltrim($target, '/');
                $binary = $zip->getFromName($path);
                if ($binary !== false) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    $mime = $ext === 'png' ? 'image/png' : ($ext === 'gif' ? 'image/gif' : 'image/jpeg');
                    $html .= '<span class="photo-wrapper" style="width:60%"><img src="data:' . $mime . ';base64,' . base64_encode($binary) . '" alt="Imported image" draggable="false"></span>';
                }
            }
        }
        if ($html === '') return '';
        $properties = $xpath->query('./w:rPr', $run)->item(0);
        if ($properties) {
            $color = $xpath->query('./w:color', $properties)->item(0);
            $highlight = $xpath->query('./w:highlight', $properties)->item(0);
            $size = $xpath->query('./w:sz', $properties)->item(0);
            $styles = array();
            if ($color && $color->getAttribute('w:val') !== 'auto') $styles[] = 'color:#' . $color->getAttribute('w:val');
            if ($highlight) $styles[] = 'background-color:' . $highlight->getAttribute('w:val');
            if ($size) $styles[] = 'font-size:' . ((int)$size->getAttribute('w:val') / 2) . 'pt';
            if (count($styles)) $html = '<span style="' . implode(';', $styles) . '">' . $html . '</span>';
            if ($xpath->query('./w:u', $properties)->length) $html = '<u>' . $html . '</u>';
            if ($xpath->query('./w:i', $properties)->length) $html = '<em>' . $html . '</em>';
            if ($xpath->query('./w:b', $properties)->length) $html = '<strong>' . $html . '</strong>';
        }
        return $html;
    };

    $renderParagraph = function($paragraph) use ($xpath, $renderRun) {
        $html = '';
        foreach ($xpath->query('./w:r|./w:hyperlink/w:r', $paragraph) as $run) $html .= $renderRun($run);
        $align = $xpath->query('./w:pPr/w:jc', $paragraph)->item(0);
        $style = $align ? ' style="text-align:' . htmlspecialchars($align->getAttribute('w:val')) . '"' : '';
        return '<div' . $style . '>' . ($html !== '' ? $html : '<br>') . '</div>';
    };

    $body = '';
    $bodyNode = $xpath->query('//w:body')->item(0);
    foreach ($bodyNode->childNodes as $child) {
        if ($child->nodeType !== XML_ELEMENT_NODE) continue;
        if ($child->localName === 'p') {
            $body .= $renderParagraph($child);
        } elseif ($child->localName === 'tbl') {
            $body .= '<table class="imported-table"><tbody>';
            foreach ($xpath->query('./w:tr', $child) as $row) {
                $body .= '<tr>';
                foreach ($xpath->query('./w:tc', $row) as $cell) {
                    $body .= '<td>';
                    foreach ($xpath->query('./w:p', $cell) as $paragraph) $body .= $renderParagraph($paragraph);
                    $body .= '</td>';
                }
                $body .= '</tr>';
            }
            $body .= '</tbody></table>';
        }
    }
    $zip->close();
    if ($body === '') $body = '<div><br></div>';
    return '<div class="a4-page-wrap"><div class="word-page" contenteditable="true">' . $body . '</div></div>';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['openDocument'])) {
    $validation = teamboxUploadValidate(
        isset($_FILES['wordFile']) ? $_FILES['wordFile'] : null,
        'word_editor'
    );
    if (!$validation['ok']) {
        $flash = $validation['message'];
        $flashType = 'error';
    } else {
        $originalName = $validation['file_name'];
        $importedHtml = docxToEditorHtml($validation['tmp_name']);
        if ($importedHtml === false) {
            $flash = 'Unable to open this Word document. Please check that it is a valid .docx file.';
            $flashType = 'error';
        } else {
            $title = pathinfo($originalName, PATHINFO_FILENAME);
            if ($title === '') $title = 'Imported document';
            if (strlen($title) > 200) $title = substr($title, 0, 200);
            $stmt = mysqli_prepare($conn, "INSERT INTO `word_documents` (owner_user_id, title, content) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($stmt, 'iss', $userID, $title, $importedHtml);
            mysqli_stmt_execute($stmt);
            $newID = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            header('Location: student_tools.php?id=' . $newID);
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['createDocument'])) {
    $title = 'Untitled document';
    $stmt = mysqli_prepare($conn, "INSERT INTO `word_documents` (owner_user_id, title, content) VALUES (?, ?, '')");
    mysqli_stmt_bind_param($stmt, 'is', $userID, $title);
    mysqli_stmt_execute($stmt);
    $newID = (int)mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    header('Location: student_tools.php?id=' . $newID);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shareDocument'])) {
    $documentID = (int)(isset($_POST['documentID']) ? $_POST['documentID'] : 0);
    $selectedUsers = isset($_POST['shareUserIDs']) && is_array($_POST['shareUserIDs']) ? $_POST['shareUserIDs'] : array();
    $ownerCheck = mysqli_prepare($conn, "SELECT id FROM `word_documents` WHERE id = ? AND owner_user_id = ?");
    mysqli_stmt_bind_param($ownerCheck, 'ii', $documentID, $userID);
    mysqli_stmt_execute($ownerCheck);
    mysqli_stmt_store_result($ownerCheck);
    $isOwner = mysqli_stmt_num_rows($ownerCheck) === 1;
    mysqli_stmt_close($ownerCheck);
    if ($isOwner) {
        $sharedDocumentTitle = 'Untitled document';
        $titleStmt = mysqli_prepare($conn, "SELECT title FROM `word_documents` WHERE id = ? AND owner_user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($titleStmt, 'ii', $documentID, $userID);
        mysqli_stmt_execute($titleStmt);
        $titleResult = mysqli_stmt_get_result($titleStmt);
        $titleRow = mysqli_fetch_assoc($titleResult);
        if ($titleRow && trim($titleRow['title']) !== '') $sharedDocumentTitle = $titleRow['title'];
        mysqli_stmt_close($titleStmt);

        $sharerName = 'A group member';
        $nameStmt = mysqli_prepare($conn, "SELECT username FROM `users` WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($nameStmt, 'i', $userID);
        mysqli_stmt_execute($nameStmt);
        $nameResult = mysqli_stmt_get_result($nameStmt);
        $nameRow = mysqli_fetch_assoc($nameResult);
        if ($nameRow && trim($nameRow['username']) !== '') $sharerName = $nameRow['username'];
        mysqli_stmt_close($nameStmt);

        mysqli_begin_transaction($conn);
        $deleteShares = mysqli_prepare($conn, "DELETE FROM `word_document_shares` WHERE document_id = ?");
        mysqli_stmt_bind_param($deleteShares, 'i', $documentID);
        mysqli_stmt_execute($deleteShares);
        mysqli_stmt_close($deleteShares);
        $insertShare = mysqli_prepare($conn, "INSERT IGNORE INTO `word_document_shares` (document_id, user_id, permission, shared_by_user_id) SELECT ?, u.id, 'edit', ? FROM `users` u INNER JOIN `students` target_student ON target_student.user_id = u.id INNER JOIN `group_members` target_member ON target_member.student_id = target_student.id INNER JOIN `students` owner_student ON owner_student.user_id = ? INNER JOIN `group_members` owner_member ON owner_member.student_id = owner_student.id AND owner_member.group_id = target_member.group_id WHERE u.id = ? AND u.id <> ?");
        $notificationStmt = mysqli_prepare($conn, "INSERT INTO `notifications` (user_id, type, title, message, link, is_read, created_at) SELECT ?, 'file', ?, ?, ?, 0, NOW() WHERE NOT EXISTS (SELECT 1 FROM `notifications` WHERE user_id = ? AND type = 'file' AND link = ? AND is_read = 0)");
        foreach ($selectedUsers as $sharedUserID) {
            $sharedUserID = (int)$sharedUserID;
            if ($sharedUserID <= 0 || $sharedUserID === $userID) continue;
            mysqli_stmt_bind_param($insertShare, 'iiiii', $documentID, $userID, $userID, $sharedUserID, $userID);
            mysqli_stmt_execute($insertShare);
            if (mysqli_stmt_affected_rows($insertShare) > 0) {
                $notificationTitle = 'Word document shared with you';
                $notificationMessage = $sharerName . ' shared "' . $sharedDocumentTitle . '" with you. You can open and edit it.';
                $notificationLink = 'student_tools.php?id=' . $documentID;
                mysqli_stmt_bind_param($notificationStmt, 'isssis', $sharedUserID, $notificationTitle, $notificationMessage, $notificationLink, $sharedUserID, $notificationLink);
                mysqli_stmt_execute($notificationStmt);
            }
        }
        mysqli_stmt_close($insertShare);
        mysqli_stmt_close($notificationStmt);
        mysqli_commit($conn);
        $flash = 'Sharing settings updated.';
        $flashType = 'success';
    } else {
        $flash = 'Only the document owner can change sharing settings.';
        $flashType = 'error';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['saveDocument'])) {
    $documentID = (int)(isset($_POST['documentID']) ? $_POST['documentID'] : 0);
    $title = trim(isset($_POST['documentTitle']) ? $_POST['documentTitle'] : '');
    $content = cleanWordHtml(isset($_POST['documentContent']) ? $_POST['documentContent'] : '');
    if ($title === '') $title = 'Untitled document';
    if (strlen($title) > 200) $title = substr($title, 0, 200);

    $stmt = mysqli_prepare($conn, "UPDATE `word_documents` SET title = ?, content = ?, updated_at = NOW() WHERE id = ? AND (owner_user_id = ? OR EXISTS (SELECT 1 FROM `word_document_shares` s WHERE s.document_id = `word_documents`.id AND s.user_id = ? AND s.permission = 'edit'))");
    mysqli_stmt_bind_param($stmt, 'ssiii', $title, $content, $documentID, $userID, $userID);
    mysqli_stmt_execute($stmt);
    $saved = mysqli_stmt_affected_rows($stmt) >= 0;
    mysqli_stmt_close($stmt);
    $flash = $saved ? 'Document saved.' : 'Unable to save document.';
    $flashType = $saved ? 'success' : 'error';
    if ($saved && !empty($_POST['redirectTo'])) {
        $redirectTo = trim($_POST['redirectTo']);
        // Only permit local relative PHP destinations inside this application.
        if (preg_match('/^[a-zA-Z0-9_\-]+\.php(?:\?[a-zA-Z0-9_=&%\-]*)?$/', $redirectTo)) {
            header('Location: ' . $redirectTo);
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deleteDocument'])) {
    $documentID = (int)(isset($_POST['documentID']) ? $_POST['documentID'] : 0);
    $stmt = mysqli_prepare($conn, "DELETE FROM `word_documents` WHERE id = ? AND owner_user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $documentID, $userID);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    header('Location: student_tools.php');
    exit;
}

$documents = array();
$stmt = mysqli_prepare($conn, "SELECT DISTINCT d.id, d.owner_user_id, d.title, d.content, d.created_at, d.updated_at, CASE WHEN d.owner_user_id = ? THEN 1 ELSE 0 END AS is_owner FROM `word_documents` d LEFT JOIN `word_document_shares` s ON s.document_id = d.id WHERE d.owner_user_id = ? OR s.user_id = ? ORDER BY d.updated_at DESC");
mysqli_stmt_bind_param($stmt, 'iii', $userID, $userID, $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) $documents[] = $row;
mysqli_stmt_close($stmt);

$activeDocument = null;
$requestedID = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($requestedID > 0) {
    foreach ($documents as $document) {
        if ((int)$document['id'] === $requestedID) { $activeDocument = $document; break; }
    }
}
if (!$activeDocument && count($documents) > 0) $activeDocument = $documents[0];
$shareUsers = array();
$userStmt = mysqli_prepare($conn, "SELECT DISTINCT u.id, u.username, u.email, u.role FROM `users` u INNER JOIN `students` target_student ON target_student.user_id = u.id INNER JOIN `group_members` target_member ON target_member.student_id = target_student.id INNER JOIN `students` current_student ON current_student.user_id = ? INNER JOIN `group_members` current_member ON current_member.student_id = current_student.id AND current_member.group_id = target_member.group_id WHERE u.id <> ? ORDER BY u.username ASC");
mysqli_stmt_bind_param($userStmt, 'ii', $userID, $userID);
mysqli_stmt_execute($userStmt);
$userRs = mysqli_stmt_get_result($userStmt);
while ($userRow = mysqli_fetch_assoc($userRs)) $shareUsers[] = $userRow;
mysqli_stmt_close($userStmt);
$activeShareIDs = array();
if ($activeDocument && (int)$activeDocument['owner_user_id'] === $userID) {
    $shareStmt = mysqli_prepare($conn, "SELECT user_id FROM `word_document_shares` WHERE document_id = ?");
    $activeIDForShares = (int)$activeDocument['id'];
    mysqli_stmt_bind_param($shareStmt, 'i', $activeIDForShares);
    mysqli_stmt_execute($shareStmt);
    $shareRs = mysqli_stmt_get_result($shareStmt);
    while ($shareRow = mysqli_fetch_assoc($shareRs)) $activeShareIDs[] = (int)$shareRow['user_id'];
    mysqli_stmt_close($shareStmt);
}


// Sidebar display name only.
$sidebarStudentName = 'Student';
$sidebarNameStmt = mysqli_prepare($conn, "SELECT username FROM `users` WHERE id=? LIMIT 1");
if ($sidebarNameStmt) {
    mysqli_stmt_bind_param($sidebarNameStmt, 'i', $userID);
    mysqli_stmt_execute($sidebarNameStmt);
    $sidebarNameRow = mysqli_fetch_assoc(mysqli_stmt_get_result($sidebarNameStmt));
    if ($sidebarNameRow) $sidebarStudentName = $sidebarNameRow['username'];
    mysqli_stmt_close($sidebarNameStmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tools | TeamBox</title>
    <link rel="stylesheet" href="assets/css/student_tools.css?v=<?= filemtime('assets/css/student_tools.css') ?>">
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
        <a href="student_files.php">Files</a>
        <a class="active" href="student_tools.php">Tools</a>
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


<main class="workspace">
    <aside class="documents-panel">
        <div class="documents-head">
            <h1>Documents Editor</h1>
            <form method="post">
                <button class="new-document-btn" type="submit" name="createDocument" value="1">+ Create New Document</button>
            </form>
            <form method="post" enctype="multipart/form-data" id="openDocumentForm">
                <input type="hidden" name="openDocument" value="1">
                <input type="file" name="wordFile" id="wordFileInput" accept="<?php echo htmlspecialchars(teamboxUploadAccept('word_editor'), ENT_QUOTES, 'UTF-8'); ?>" hidden>
                <button class="open-document-btn" type="button" id="openDocumentBtn">Open Document</button>
                <span class="open-document-note">Choose a .docx file, maximum <?php echo htmlspecialchars(teamboxUploadProfile('word_editor')['max_label'], ENT_QUOTES, 'UTF-8'); ?></span>
            </form>
        </div>
        <?php if ($flash !== ''): ?><div class="flash <?php echo $flashType; ?>" style="margin:10px 12px 0;"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>
        <div class="document-list">
            <?php if (count($documents) === 0): ?><p class="empty-list">No Word documents yet.</p><?php endif; ?>
            <?php foreach ($documents as $document): ?>
                <div class="document-row">
                    <a class="document-item <?php echo ($activeDocument && (int)$activeDocument['id']===(int)$document['id'])?'active':''; ?>" href="student_tools.php?id=<?php echo (int)$document['id']; ?>">
                        <span class="document-title"><?php echo htmlspecialchars($document['title']); ?></span>
                        <span class="document-time">Edited <?php echo date('d M Y H:i',strtotime($document['updated_at'])); ?></span><?php if (!(int)$document['is_owner']): ?><span class="shared-label">Shared with me</span><?php endif; ?>
                    </a>
                    <?php if ((int)$document['is_owner']): ?>
                        <form method="post" class="document-delete-form" onsubmit="return confirmDocumentDelete(this);">
                            <input type="hidden" name="documentID" value="<?php echo (int)$document['id']; ?>">
                            <input type="hidden" name="deleteDocument" value="1">
                            <input type="hidden" name="documentTitleForDelete" value="<?php echo htmlspecialchars($document['title'], ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="document-trash-btn" title="Delete <?php echo htmlspecialchars($document['title'], ENT_QUOTES, 'UTF-8'); ?>" aria-label="Delete <?php echo htmlspecialchars($document['title'], ENT_QUOTES, 'UTF-8'); ?>">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6l1 2h5v2H3V5h5l1-2zm-3 6h12l-1 12H7L6 9zm3 2v8h2v-8H9zm4 0v8h2v-8h-2z"/></svg>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </aside>
    <section class="editor-panel">
        <?php if ($activeDocument): ?>
            <form method="post" id="documentForm" style="display:flex;flex:1;min-height:0;flex-direction:column;">
                <input type="hidden" name="documentID" value="<?php echo (int)$activeDocument['id']; ?>"><input type="hidden" name="documentContent" id="documentContent">
                <div class="editor-top"><div class="title-row"><input class="document-title-input" type="text" name="documentTitle" value="<?php echo htmlspecialchars($activeDocument['title']); ?>" maxlength="200" required><span class="status-text" id="pageCountStatus">1 page</span><span class="status-text" id="saveStatus">Ready</span><button type="submit" name="saveDocument" value="1" class="save-btn">Save</button><?php if ((int)$activeDocument['owner_user_id'] === $userID): ?><button type="submit" name="deleteDocument" value="1" class="delete-btn" formnovalidate onclick="return confirm('Delete this document?');">Delete</button><?php endif; ?></div><div class="download-row"><?php if ((int)$activeDocument['owner_user_id'] === $userID): ?><button type="button" class="download-btn share-btn" id="shareDocumentBtn">Share</button><?php endif; ?><button type="button" class="download-btn" id="downloadWordBtn">Download as Document</button><button type="button" class="download-btn" id="downloadPdfBtn">Download as PDF</button></div><?php if($flash!==''): ?><div class="flash <?php echo $flashType; ?>"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?></div>
                <div class="toolbar">
                    <button type="button" class="tool-btn add-page-btn" id="addPageBtn" title="Add new page" aria-label="Add new page">+</button>
                    <button type="button" class="tool-btn history-tool-btn" onclick="runCommand('undo')" title="Undo" aria-label="Undo">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 7H5V3L0 8l5 5V9h4c4.42 0 8 3.58 8 8 0 .68-.08 1.34-.24 1.97l1.94.49c.2-.79.3-1.62.3-2.46 0-5.52-4.48-10-10-10z"/></svg>
                    </button>
                    <button type="button" class="tool-btn history-tool-btn" onclick="runCommand('redo')" title="Redo" aria-label="Redo">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 7h4V3l5 5-5 5V9h-4c-4.42 0-8 3.58-8 8 0 .68.08 1.34.24 1.97l-1.94.49A10.1 10.1 0 0 1 5 17C5 11.48 9.48 7 15 7z"/></svg>
                    </button>
                    <div class="text-size-combo" id="textSizeCombo" title="Text size">
                        <input type="text" id="customTextSize" value="16" inputmode="numeric" pattern="[0-9]*" maxlength="2" aria-label="Text size in pixels" autocomplete="off">
                        <span>px</span>
                        <button type="button" class="text-size-arrow" id="textSizeArrow" aria-label="Show common text sizes">▾</button>
                        <div class="text-size-menu" id="textSizeMenu">
                            <button type="button" data-size="10">10 px</button>
                            <button type="button" data-size="13">13 px</button>
                            <button type="button" data-size="16">16 px</button>
                            <button type="button" data-size="18">18 px</button>
                            <button type="button" data-size="24">24 px</button>
                            <button type="button" data-size="32">32 px</button>
                            <button type="button" data-size="48">48 px</button>
                        </div>
                    </div>
                    <button type="button" class="tool-btn" onclick="runCommand('bold')"><strong>B</strong></button><button type="button" class="tool-btn" onclick="runCommand('italic')"><em>I</em></button><button type="button" class="tool-btn" onclick="runCommand('underline')"><u>U</u></button><div class="color-palette"><button type="button" class="palette-toggle color-toggle" data-target="textPalette"><span>Text colors</span><span class="current-color-box" id="currentTextColor" style="background:#000000" aria-label="Current text color"></span><span aria-hidden="true">▾</span></button><div class="palette-panel" id="textPalette"><span class="palette-title"></span><div class="color-grid"><button type="button" class="color-swatch" data-command="foreColor" data-color="#000000" style="background:#000000" title="Black"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#444444" style="background:#444444" title="Dark Gray"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#808080" style="background:#808080" title="Gray"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#B7B7B7" style="background:#B7B7B7" title="Light Gray"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#FFFFFF" style="background:#FFFFFF" title="White"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#C00000" style="background:#C00000" title="Dark Red"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#FF0000" style="background:#FF0000" title="Red"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#FF7A00" style="background:#FF7A00" title="Orange"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#FFC000" style="background:#FFC000" title="Gold"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#FFFF00" style="background:#FFFF00" title="Yellow"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#70AD47" style="background:#70AD47" title="Green"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#00B050" style="background:#00B050" title="Bright Green"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#00B0F0" style="background:#00B0F0" title="Cyan"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#0070C0" style="background:#0070C0" title="Blue"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#002060" style="background:#002060" title="Navy"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#7030A0" style="background:#7030A0" title="Purple"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#C000C0" style="background:#C000C0" title="Magenta"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#FF66A3" style="background:#FF66A3" title="Pink"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#8B4513" style="background:#8B4513" title="Brown"></button><button type="button" class="color-swatch" data-command="foreColor" data-color="#F4B183" style="background:#F4B183" title="Peach"></button></div><div class="other-color-row"><span class="other-color-label">Other color</span><label class="other-color-btn"><span class="other-color-preview" id="textOtherPreview" style="background:#000000"></span>Choose<input type="color" id="textOtherColor" value="#000000" data-command="foreColor"></label></div></div></div><div class="color-palette"><div class="highlight-split-control">
                            <button type="button" class="highlight-apply-btn" id="applyHighlightBtn" title="Highlight selected text" aria-label="Highlight selected text">
                                <svg class="highlight-pen-icon" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M15.7 3.3a2.4 2.4 0 0 1 3.4 0l1.6 1.6a2.4 2.4 0 0 1 0 3.4L10.2 18.8 4 20l1.2-6.2L15.7 3.3zm1.1 1.4L7 14.5l-.6 3.1 3.1-.6 9.8-9.8a.4.4 0 0 0 0-.6L17.4 4.7a.4.4 0 0 0-.6 0z"/>
                                    <path class="highlight-pen-color" d="M3 21h18v2H3z"/>
                                </svg>
                            </button>
                            <button type="button" class="highlight-color-menu-btn palette-toggle" data-target="highlightPalette" title="Choose highlight color" aria-label="Choose highlight color">
                                <span class="current-color-box" id="currentHighlightColor" style="background:#fff200" aria-label="Current highlight color"></span>
                                <span aria-hidden="true">▾</span>
                            </button>
                        </div><div class="palette-panel" id="highlightPalette"><span class="palette-title"></span><div class="color-grid"><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#000000" style="background:#000000" title="Black"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#444444" style="background:#444444" title="Dark Gray"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#808080" style="background:#808080" title="Gray"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#B7B7B7" style="background:#B7B7B7" title="Light Gray"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#FFFFFF" style="background:#FFFFFF" title="White"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#C00000" style="background:#C00000" title="Dark Red"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#FF0000" style="background:#FF0000" title="Red"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#FF7A00" style="background:#FF7A00" title="Orange"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#FFC000" style="background:#FFC000" title="Gold"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#FFFF00" style="background:#FFFF00" title="Yellow"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#70AD47" style="background:#70AD47" title="Green"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#00B050" style="background:#00B050" title="Bright Green"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#00B0F0" style="background:#00B0F0" title="Cyan"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#0070C0" style="background:#0070C0" title="Blue"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#002060" style="background:#002060" title="Navy"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#7030A0" style="background:#7030A0" title="Purple"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#C000C0" style="background:#C000C0" title="Magenta"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#FF66A3" style="background:#FF66A3" title="Pink"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#8B4513" style="background:#8B4513" title="Brown"></button><button type="button" class="color-swatch" data-command="hiliteColor" data-color="#F4B183" style="background:#F4B183" title="Peach"></button></div><div class="other-color-row"><span class="other-color-label">Other color</span><label class="other-color-btn"><span class="other-color-preview" id="highlightOtherPreview" style="background:#fff200"></span>Choose<input type="color" id="highlightOtherColor" value="#fff200" data-command="hiliteColor"></label></div><button type="button" class="no-highlight-menu-btn" onclick="currentHighlightColor='transparent';var marker=document.querySelector('.highlight-pen-color');if(marker)marker.style.fill='#d5dbe2';removeHighlight();setCurrentColorPreview('hiliteColor','transparent');closePalettes();">No highlight</button></div></div><button type="button" class="tool-btn editor-icon-btn" onclick="runCommand('insertUnorderedList')" title="Bulleted list" aria-label="Bulleted list">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10.5A1.5 1.5 0 1 0 4 7.5a1.5 1.5 0 0 0 0 3zm0 6A1.5 1.5 0 1 0 4 13.5a1.5 1.5 0 0 0 0 3zM8 8h13v2H8V8zm0 6h13v2H8v-2z"/></svg>
                    </button>
                    <button type="button" class="tool-btn editor-icon-btn" onclick="runCommand('insertOrderedList')" title="Numbered list" aria-label="Numbered list">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 7h2V3H3v1H2V3h3v4H2zm0 10h3v-1H3.5l1.5-2v-2H2v1h2v.5L2 16v1zm6-9h13v2H8V8zm0 6h13v2H8v-2z"/></svg>
                    </button><button type="button" class="tool-btn editor-icon-btn" onclick="runCommand('justifyLeft')" title="Align left" aria-label="Align left">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18v2H3V5zm0 4h12v2H3V9zm0 4h18v2H3v-2zm0 4h12v2H3v-2z"/></svg>
                    </button>
                    <button type="button" class="tool-btn editor-icon-btn" onclick="runCommand('justifyCenter')" title="Align center" aria-label="Align center">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18v2H3V5zm3 4h12v2H6V9zm-3 4h18v2H3v-2zm3 4h12v2H6v-2z"/></svg>
                    </button>
                    <button type="button" class="tool-btn editor-icon-btn" onclick="runCommand('justifyRight')" title="Align right" aria-label="Align right">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18v2H3V5zm6 4h12v2H9V9zm-6 4h18v2H3v-2zm6 4h12v2H9v-2z"/></svg>
                    </button>
                    <div class="table-tool">
                        <button type="button" class="tool-btn editor-icon-btn" id="insertTableBtn" title="Insert table" aria-label="Insert table">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h18v18H3V3zm2 2v4h4V5H5zm6 0v4h4V5h-4zm6 0v4h2V5h-2zM5 11v4h4v-4H5zm6 0v4h4v-4h-4zm6 0v4h2v-4h-2zM5 17v2h4v-2H5zm6 0v2h4v-2h-4zm6 0v2h2v-2h-2z"/></svg>
                        </button>
                        <div class="table-menu" id="tableMenu" aria-hidden="true">
                            <strong>Insert Table</strong>
                            <div class="table-size-fields">
                                <label>Rows <input type="number" id="tableRows" min="1" max="20" value="3"></label>
                                <label>Columns <input type="number" id="tableColumns" min="1" max="10" value="3"></label>
                            </div>
                            <button type="button" id="createTableBtn">Create Table</button>
                        </div>
                    </div>
                    <button type="button" class="tool-btn editor-icon-btn" id="insertPhotoBtn" title="Insert photo" aria-label="Insert photo">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 19V5c0-1.1-.9-2-2-2H5C3.9 3 3 3.9 3 5v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2zM8.5 11.5l2.5 3.01L14.5 10l4.5 6H5l3.5-4.5zM7.5 9A1.5 1.5 0 1 1 7.5 6a1.5 1.5 0 0 1 0 3z"/></svg>
                    </button>
                    <input type="file" id="photoInput" accept="<?php echo htmlspecialchars(implode(',', teamboxUploadProfile('editor_image')['mime_types']), ENT_QUOTES, 'UTF-8'); ?>" hidden><div class="table-resize-layer" id="tableResizeLayer" aria-hidden="true"></div>
                </div>
                <div class="page-area"><div id="wordEditor" class="word-pages"><?php echo $activeDocument['content']; ?></div></div>
            </form>
        <?php else: ?><div class="no-document"><h2>No document selected</h2><p>Create a new Word document from the left panel.</p></div><?php endif; ?>
    </section>
    <?php if ($activeDocument && (int)$activeDocument['owner_user_id'] === $userID): ?>
        <div class="share-modal" id="shareModal" role="dialog" aria-modal="true" aria-labelledby="shareTitle">
            <form method="post" class="share-dialog" id="shareForm">
                <input type="hidden" name="shareDocument" value="1">
                <input type="hidden" name="documentID" value="<?php echo (int)$activeDocument['id']; ?>">
                <div class="share-dialog-head"><h2 id="shareTitle">Share with group members</h2><button type="button" class="share-close" id="shareCloseBtn" aria-label="Close">&times;</button></div>
                <div class="share-body"><input type="search" class="share-search" id="shareSearch" placeholder="Search a member in your group" autocomplete="off"><div class="share-user-list" id="shareUserList">
                        <?php foreach ($shareUsers as $shareUser): ?>
                            <label class="share-user" data-search="<?php echo htmlspecialchars(strtolower($shareUser['username'].' '.$shareUser['email'].' '.$shareUser['role']), ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="checkbox" name="shareUserIDs[]" value="<?php echo (int)$shareUser['id']; ?>" <?php echo in_array((int)$shareUser['id'], $activeShareIDs, true) ? 'checked' : ''; ?>>
                                <span class="share-user-meta"><span class="share-user-name"><?php echo htmlspecialchars($shareUser['username']); ?> (<?php echo htmlspecialchars($shareUser['role']); ?>)</span><span class="share-user-email"><?php echo htmlspecialchars($shareUser['email']); ?></span></span>
                            </label>
                        <?php endforeach; ?>
                    </div></div>
                <div class="share-dialog-actions"><button type="button" class="share-cancel" id="shareCancelBtn">Cancel</button><button type="submit" class="share-save">Save sharing</button></div>
            </form>
        </div>
    <?php endif; ?>
</main>
    <script>
        var teamboxUploadRules = <?php echo json_encode(array(
            'wordEditor' => teamboxUploadClientProfile('word_editor'),
            'editorImage' => teamboxUploadClientProfile('editor_image'),
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="assets/js/student_tools.js?v=<?= filemtime('assets/js/student_tools.js') ?>"></script>

    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>
