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
    <style>
        *{box-sizing:border-box;margin:0;padding:0;font-family:Arial,sans-serif}body{min-height:100vh;background:#eef1f5;color:#222}.navbar{width:100%;padding:15px 30px;background:#000;display:flex;flex-direction:column;gap:15px;box-shadow:0 3px 12px rgba(0,0,0,.2)}.navbar-top{position:relative;width:100%;min-height:65px;display:flex;justify-content:center;align-items:center}.logo-area{display:flex;align-items:center;gap:12px}.logo-area img{width:65px;height:65px;object-fit:contain}.logo-area span{color:#fff;font-size:30px;font-weight:bold}.header-actions{position:absolute;right:0;top:50%;transform:translateY(-50%);display:flex;align-items:center;gap:4px;z-index:100}.header-icon-link{position:relative;width:44px;height:44px;padding:7px;display:flex;align-items:center;justify-content:center;border-radius:50%;text-decoration:none;transition:background .2s ease,transform .2s ease}.header-icon-link:hover{background:rgba(255,255,255,.15);transform:scale(1.04)}.header-icon-link:focus-visible{outline:2px solid #fff;outline-offset:2px}.header-icon-link img{width:28px;height:28px;display:block;object-fit:contain}.header-notification-badge{position:absolute;top:1px;right:1px;min-width:18px;height:18px;padding:0 5px;display:flex;align-items:center;justify-content:center;color:#fff;background:#d93025;border:2px solid #000;border-radius:9px;font-size:11px;font-weight:bold}@media(max-width:600px){.header-icon-link{width:38px;height:38px;padding:7px}.header-icon-link img{width:22px;height:22px}}.function-menu{width:100%;display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:22px}.nav-link{color:#fff;font-size:15px;text-decoration:none;padding:6px 2px}.nav-link:hover{color:#bbb}.nav-link.active{font-weight:bold;border-bottom:2px solid #fff}.logout-link{color:#ff8888}.workspace{height:calc(100vh - 145px);min-height:600px;display:grid;grid-template-columns:290px minmax(0,1fr);gap:0;background:#fff}.documents-panel{display:flex;flex-direction:column;border-right:1px solid #dfe3e8;background:#f7f8fa;min-width:0}.documents-head{padding:20px;border-bottom:1px solid #dfe3e8}.documents-head h1{font-size:22px;margin-bottom:14px}.new-document-btn{width:100%;padding:11px 14px;color:#fff;background:#175196;border:0;border-radius:8px;font-size:14px;font-weight:bold;cursor:pointer}.new-document-btn:hover{background:#103e75}.open-document-btn{width:100%;margin-top:9px;padding:10px 14px;color:#175196;background:#fff;border:1px solid #8eb1d5;border-radius:8px;font-size:14px;font-weight:bold;cursor:pointer}.open-document-btn:hover{color:#fff;background:#175196}.open-document-note{display:block;margin-top:6px;color:#747d88;font-size:11px;text-align:center}.document-list{padding:12px;overflow-y:auto;display:flex;flex-direction:column;gap:7px}.document-item{display:block;padding:12px;color:#252b33;background:#fff;border:1px solid #e1e5ea;border-radius:8px;text-decoration:none}.document-row{position:relative;display:flex;align-items:stretch}.document-row .document-item{flex:1;min-width:0;padding-right:48px}.document-delete-form{position:absolute;right:8px;top:50%;transform:translateY(-50%);z-index:2}.document-trash-btn{width:32px;height:32px;padding:0;display:inline-flex;align-items:center;justify-content:center;color:#8b1e1e;background:transparent;border:0;border-radius:6px;cursor:pointer}.document-trash-btn:hover{color:#fff;background:#c62828}.document-trash-btn:focus{outline:2px solid #c62828;outline-offset:2px}.document-trash-btn svg{width:18px;height:18px;fill:currentColor}.document-item:hover{border-color:#98b9dc;background:#f8fbff}.document-item.active{color:#0f477f;background:#eaf3fc;border-color:#6e9dcf}.document-title{display:block;font-size:14px;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.document-time{display:block;margin-top:5px;color:#7a828c;font-size:11px}.empty-list{padding:20px;color:#777;text-align:center;font-size:13px}.editor-panel{min-width:0;min-height:0;display:flex;flex-direction:column;overflow:hidden;background:#e8ebef}.editor-top{padding:14px 20px;background:#fff;border-bottom:1px solid #dfe3e8}.title-row{display:flex;align-items:center;gap:12px}.document-title-input{flex:1;min-width:0;padding:9px 11px;border:1px solid transparent;border-radius:7px;font-size:18px;font-weight:700;outline:none}.document-title-input:hover,.document-title-input:focus{border-color:#aeb8c4;background:#fafbfc}.save-btn,.delete-btn{padding:9px 15px;border-radius:7px;font-weight:bold;cursor:pointer}.save-btn{color:#fff;background:#175196;border:1px solid #175196}.delete-btn{color:#a91e1e;background:#fff;border:1px solid #dfa8a8}.download-row{display:flex;justify-content:flex-end;gap:9px;flex-wrap:wrap;margin-top:10px;padding-top:10px;border-top:1px solid #edf0f3}.download-btn{padding:8px 13px;color:#175196;background:#fff;border:1px solid #8eb1d5;border-radius:7px;font-size:13px;font-weight:bold;cursor:pointer}.download-btn:hover{color:#fff;background:#175196}.share-btn{margin-right:auto;color:#fff;background:#2f6f44;border-color:#2f6f44}.share-btn:hover{color:#fff;background:#235534}.share-modal{position:fixed;inset:0;z-index:1000;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.58)}.share-modal.open{display:flex}.share-dialog{width:min(520px,100%);max-height:80vh;display:flex;flex-direction:column;background:#fff;border-radius:12px;box-shadow:0 20px 55px rgba(0,0,0,.3)}.share-dialog-head{display:flex;align-items:center;justify-content:space-between;padding:18px 20px;border-bottom:1px solid #e5e9ef}.share-dialog-head h2{font-size:19px}.share-close{width:34px;height:34px;border:0;border-radius:6px;background:#f1f3f5;font-size:22px;cursor:pointer}.share-body{padding:16px 20px;overflow:auto}.share-search{width:100%;padding:10px 12px;border:1px solid #cfd5dc;border-radius:7px;margin-bottom:12px}.share-user-list{display:flex;flex-direction:column;gap:7px}.share-user{display:flex;align-items:center;gap:10px;padding:10px;border:1px solid #e2e6eb;border-radius:8px;cursor:pointer}.share-user:hover{background:#f7faff}.share-user-meta{min-width:0}.share-user-name{display:block;font-weight:bold;font-size:13px}.share-user-email{display:block;color:#747d88;font-size:11px;overflow:hidden;text-overflow:ellipsis}.share-dialog-actions{display:flex;justify-content:flex-end;gap:9px;padding:14px 20px;border-top:1px solid #e5e9ef}.share-cancel,.share-save{padding:9px 15px;border-radius:7px;font-weight:bold;cursor:pointer}.share-cancel{background:#fff;border:1px solid #cfd5dc}.share-save{color:#fff;background:#175196;border:1px solid #175196}.shared-label{display:inline-block;margin-top:5px;color:#2f6f44;font-size:10px;font-weight:bold}.color-control{display:inline-flex;align-items:center;gap:6px;height:34px;padding:0 8px;color:#333;background:#fff;border:1px solid #cfd5dc;border-radius:6px;font-size:12px;font-weight:bold}.color-control input[type=color]{width:25px;height:25px;padding:0;border:0;background:transparent;cursor:pointer}.color-palette{position:relative}.palette-toggle{height:34px;padding:0 10px;background:#fff;border:1px solid #cfd5dc;border-radius:6px;font-size:12px;font-weight:bold;cursor:pointer}.color-toggle{display:inline-flex;align-items:center;gap:7px}.highlight-split-control{height:34px;display:inline-flex;align-items:center}.highlight-apply-btn{width:38px;height:34px;display:inline-flex;align-items:center;justify-content:center;background:#fff;border:1px solid #cfd5dc;border-right:0;border-radius:6px 0 0 6px;cursor:pointer}.highlight-apply-btn:hover{background:#f1f5f9}.highlight-pen-icon{width:20px;height:20px;fill:#333}.highlight-pen-icon .highlight-pen-color{fill:#fff200}.highlight-color-menu-btn{height:34px;display:inline-flex;align-items:center;gap:5px;padding:0 7px;border-radius:0 6px 6px 0}.highlight-color-menu-btn .current-color-box{width:17px;height:17px}.current-color-box{width:17px;height:17px;display:inline-block;flex:0 0 17px;border:1px solid rgba(0,0,0,.35);border-radius:3px;box-shadow:inset 0 0 0 1px rgba(255,255,255,.35)}.palette-panel{position:absolute;top:40px;left:0;z-index:80;width:205px;padding:10px;background:#fff;border:1px solid #d5dbe2;border-radius:9px;box-shadow:0 10px 28px rgba(0,0,0,.18);display:none}.palette-panel.open{display:block}.palette-title{display:block;margin-bottom:8px;color:#555;font-size:11px;font-weight:bold}.color-grid{display:grid;grid-template-columns:repeat(5,30px);gap:7px}.color-swatch{width:30px;height:30px;padding:0;border:1px solid rgba(0,0,0,.25);border-radius:5px;cursor:pointer}.color-swatch:hover{transform:scale(1.12);box-shadow:0 0 0 2px #fff,0 0 0 4px #175196}.other-color-row{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:10px;padding-top:9px;border-top:1px solid #edf0f3}.other-color-label{color:#444;font-size:12px;font-weight:bold}.other-color-btn{position:relative;display:inline-flex;align-items:center;gap:7px;padding:7px 9px;color:#175196;background:#fff;border:1px solid #8eb1d5;border-radius:6px;font-size:11px;font-weight:bold;cursor:pointer}.other-color-btn:hover{color:#fff;background:#175196}.other-color-btn input[type=color]{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none}.other-color-preview{width:18px;height:18px;border:1px solid rgba(0,0,0,.25);border-radius:4px}.no-highlight-menu-btn{width:100%;margin-top:9px;padding:8px 10px;color:#555;background:#f8f9fb;border:1px solid #d8dde4;border-radius:6px;font-size:12px;font-weight:bold;cursor:pointer}.no-highlight-menu-btn:hover{color:#fff;background:#68717d;border-color:#68717d}.toolbar{position:sticky;top:0;z-index:250;flex:0 0 auto;display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:10px 20px;background:#fff;border-bottom:1px solid #dfe3e8;box-shadow:0 4px 10px rgba(15,23,42,.08)}.tool-btn,.tool-select{height:34px;padding:0 10px;color:#333;background:#fff;border:1px solid #cfd5dc;border-radius:6px;cursor:pointer}.add-page-btn{width:34px;min-width:34px;padding:0;display:inline-flex;align-items:center;justify-content:center;color:#fff;background:#175196;border-color:#175196;font-size:23px;font-weight:400;line-height:1}.add-page-btn:hover{color:#fff!important;background:#103e75!important}.add-page-btn:focus{outline:2px solid #7eb3ea;outline-offset:2px}.text-size-combo{position:relative;height:34px;display:inline-flex;align-items:center;gap:0;background:#fff;border:1px solid #cfd5dc;border-radius:6px}.text-size-combo:focus-within{border-color:#175196;box-shadow:0 0 0 2px rgba(23,81,150,.12)}.text-size-combo input{width:58px;height:32px;padding:0 5px;border:0;outline:none;text-align:right;font-size:12px}.text-size-combo span{padding:0 4px 0 1px;color:#666;font-size:11px}.text-size-arrow{width:28px;height:32px;border:0;border-left:1px solid #d9dee5;background:#f7f8fa;color:#444;cursor:pointer}.text-size-arrow:hover{background:#e9edf2}.text-size-menu{position:absolute;top:38px;left:0;z-index:90;width:100px;padding:5px;display:none;background:#fff;border:1px solid #d5dbe2;border-radius:7px;box-shadow:0 8px 22px rgba(0,0,0,.18)}.text-size-menu.open{display:flex;flex-direction:column}.text-size-menu button{padding:7px 9px;text-align:left;color:#333;background:#fff;border:0;border-radius:5px;cursor:pointer;font-size:12px}.text-size-menu button:hover{color:#fff;background:#175196}.history-tool-btn{width:34px;padding:0;display:inline-flex;align-items:center;justify-content:center}.history-tool-btn svg{width:18px;height:18px;fill:currentColor}.history-tool-btn:hover{color:#175196}.editor-icon-btn{width:34px;padding:0;display:inline-flex;align-items:center;justify-content:center}.editor-icon-btn svg{width:18px;height:18px;fill:currentColor}.editor-icon-btn:hover{color:#175196}.word-page img{max-width:100%;height:auto;display:block;margin:0;user-select:none;-webkit-user-drag:none}.photo-wrapper{position:relative;display:block;width:60%;max-width:100%;margin:12px auto;line-height:0}.photo-wrapper img{width:100%;height:auto}.photo-wrapper.selected-photo{outline:2px solid #175196;outline-offset:2px}.photo-resize-handle{position:absolute;z-index:3;width:12px;height:12px;background:#fff;border:2px solid #175196;border-radius:2px;display:none}.photo-wrapper.selected-photo .photo-resize-handle{display:block}.photo-resize-handle.nw{left:-7px;top:-7px;cursor:nwse-resize}.photo-resize-handle.ne{right:-7px;top:-7px;cursor:nesw-resize}.photo-resize-handle.sw{left:-7px;bottom:-7px;cursor:nesw-resize}.photo-resize-handle.se{right:-7px;bottom:-7px;cursor:nwse-resize}.tool-btn:hover,.tool-select:hover{background:#f1f5f9}.tool-btn strong,.tool-btn em{text-align:center}.page-area{flex:1;min-height:0;overflow:auto;overscroll-behavior:contain;padding:34px;scroll-padding-top:64px}.word-pages{width:100%;display:flex;flex-direction:column;align-items:center;gap:28px;outline:none}.a4-page-wrap{width:794px;display:flex;flex-direction:column;gap:7px}.word-page{box-sizing:border-box;width:794px;height:1123px;min-height:1123px;max-height:1123px;overflow:hidden;padding:76px;background:#fff;box-shadow:0 4px 18px rgba(0,0,0,.15);outline:none;line-height:1.65;font-family:Arial,sans-serif;font-size:16px}.word-page:first-child:empty:before{content:'Start writing your document...';color:#aaa}.word-page-number{display:none!important}.imported-table{width:100%;border-collapse:collapse;margin:10px 0}.imported-table td{padding:6px 8px;border:1px solid #555;vertical-align:top}.word-page table.editor-table{width:100%;border-collapse:collapse;margin:10px 0}.word-page table.editor-table td{min-width:48px;height:34px;padding:6px 8px;border:1px solid #555;vertical-align:top}.word-page table.editor-table td:focus{background:#eef6ff;outline:2px solid #175196;outline-offset:-2px}.word-page table.editor-table{table-layout:fixed}.word-page table.editor-table td{overflow-wrap:anywhere}.word-page table.editor-table.table-selected{outline:2px solid #175196;outline-offset:3px}.table-resize-layer{position:fixed;z-index:500;display:none;pointer-events:none;border:1px solid #175196}.table-resize-layer.active{display:block}.table-column-handle{position:absolute;top:0;width:7px;height:100%;margin-left:-4px;pointer-events:auto;cursor:col-resize}.table-column-handle:after{content:'';position:absolute;left:3px;top:0;width:2px;height:100%;background:#175196}.table-corner-handle{position:absolute;right:-7px;bottom:-7px;width:14px;height:14px;pointer-events:auto;cursor:nwse-resize;background:#fff;border:2px solid #175196;border-radius:2px}.table-resize-handle{position:absolute;width:14px;height:14px;pointer-events:auto;background:#fff;border:2px solid #175196;border-radius:2px;z-index:2}.table-resize-handle.nw{left:-7px;top:-7px;cursor:nwse-resize}.table-resize-handle.n{left:50%;top:-7px;transform:translateX(-50%);cursor:ns-resize}.table-resize-handle.ne{right:-7px;top:-7px;cursor:nesw-resize}.table-resize-handle.e{right:-7px;top:50%;transform:translateY(-50%);cursor:ew-resize}.table-resize-handle.se{right:-7px;bottom:-7px;cursor:nwse-resize}.table-resize-handle.s{left:50%;bottom:-7px;transform:translateX(-50%);cursor:ns-resize}.table-resize-handle.sw{left:-7px;bottom:-7px;cursor:nesw-resize}.table-resize-handle.w{left:-7px;top:50%;transform:translateY(-50%);cursor:ew-resize}body.table-resizing,body.table-resizing *{user-select:none}.table-tool{position:relative;display:inline-flex}.table-menu{position:absolute;top:40px;right:0;z-index:100;width:210px;padding:13px;display:none;background:#fff;border:1px solid #d5dbe2;border-radius:9px;box-shadow:0 10px 28px rgba(0,0,0,.18)}.table-menu.open{display:block}.table-menu strong{display:block;margin-bottom:10px;font-size:13px}.table-size-fields{display:grid;grid-template-columns:1fr 1fr;gap:9px}.table-size-fields label{color:#555;font-size:11px;font-weight:bold}.table-size-fields input{width:100%;height:34px;margin-top:5px;padding:0 7px;border:1px solid #cfd5dc;border-radius:6px}.table-menu #createTableBtn{width:100%;margin-top:11px;padding:8px;color:#fff;background:#175196;border:0;border-radius:6px;font-weight:bold;cursor:pointer}.table-menu #createTableBtn:hover{background:#103e75}.docx-page-break{display:block;height:0;page-break-after:always}.flash{padding:9px 13px;margin-top:10px;border-radius:7px;font-size:13px}.flash.success{color:#176b2c;background:#e2f5e6}.flash.error{color:#9b1c1c;background:#fdeaea}.no-document{margin:auto;padding:30px;color:#68717d;text-align:center}.status-text{color:#777;font-size:12px;white-space:nowrap}@media print{body{background:#fff}.navbar,.documents-panel,.editor-top,.toolbar{display:none!important}.workspace{display:block;height:auto;min-height:0}.editor-panel,.page-area{display:block;background:#fff;padding:0;overflow:visible}.word-pages{display:block}.a4-page-wrap{width:210mm;display:block;page-break-after:always}.a4-page-wrap:last-child{page-break-after:auto}.word-page{width:210mm;height:297mm;min-height:297mm;max-height:297mm;padding:20mm;box-shadow:none;overflow:hidden}.word-page-number,.word-page:empty:before{display:none}}@media(max-width:800px){.workspace{height:calc(100vh - 145px);min-height:520px;grid-template-columns:1fr;grid-template-rows:minmax(150px,280px) minmax(0,1fr)}.documents-panel{max-height:280px;border-right:0;border-bottom:1px solid #dfe3e8}.page-area{padding:16px}.a4-page-wrap{width:min(794px,100%)}.word-page{width:100%;height:calc((100vw - 32px)*1.414);min-height:calc((100vw - 32px)*1.414);max-height:calc((100vw - 32px)*1.414);padding:42px 30px}.function-menu{gap:12px}.navbar{padding:15px}.title-row{flex-wrap:wrap}.document-title-input{flex-basis:100%}}

        .header-actions .logout-icon-link { width: 48px; height: 48px; padding: 4px; }
        .header-actions .logout-icon-link img { width: 40px; height: 40px; max-width: none; object-fit: contain; }
        @media(max-width:700px) {
            .header-actions .logout-icon-link { width: 40px; height: 40px; }
            .header-actions .logout-icon-link img { width: 34px; height: 34px; }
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


        /* Tools editor remains full height and starts to the right of the index sidebar. */
        main.workspace { margin:0 0 0 220px; width:calc(100% - 220px); max-width:none; height:calc(100vh - 84px); min-height:0; }
        @media(max-width:900px){main.workspace{margin-left:0;width:100%;}}
        @media(max-width:600px){main.workspace{height:calc(100vh - 76px);}}
        @media print { .teacher-style-sidebar,.student-teacher-topbar,.sidebar-backdrop {display:none!important;} main.workspace{margin:0!important;width:100%!important;height:auto!important;} }

        /* Scoped index navigation, preventing legacy page CSS from distorting the header. */
        .teacher-style-sidebar nav.sidebar-menu {display:flex;flex-direction:column;flex-wrap:nowrap;align-items:stretch;justify-content:flex-start;gap:0;width:100%;flex:1 1 auto;min-height:0;overflow-y:auto;overflow-x:hidden;padding:12px 0;}
        .teacher-style-sidebar nav.sidebar-menu > a {display:block;flex:0 0 auto;margin:2px 10px;padding:12px 16px;border:0;border-radius:8px;text-align:left;white-space:nowrap;font-size:14px;color:#aeb4bf;}
        .teacher-style-sidebar nav.sidebar-menu > a.active {background:#2a2f3a;color:#fff;font-weight:bold;}
        .student-teacher-topbar .topbar-actions {display:flex;align-items:center;gap:10px;}
        .student-teacher-topbar .topbar-actions > .calendar-page-link,
        .student-teacher-topbar .topbar-actions > .bell-wrap,
        .student-teacher-topbar .topbar-actions > .topbar-logout {position:relative;top:auto;right:auto;bottom:auto;left:auto;transform:none;width:44px;height:44px;flex:0 0 44px;display:flex;align-items:center;justify-content:center;padding:0;margin:0;background:transparent;border:0;border-radius:50%;}
        .student-teacher-topbar .topbar-actions > .calendar-page-link img,
        .student-teacher-topbar .topbar-actions .bell-link img {display:block;width:28px;height:28px;max-width:28px;max-height:28px;object-fit:contain;background:transparent;border:0;border-radius:0;}
        .student-teacher-topbar .topbar-actions .bell-link {width:44px;height:44px;}
        .student-teacher-topbar .topbar-actions > .topbar-logout img {display:block;width:40px;height:40px;max-width:40px;max-height:40px;object-fit:contain;background:transparent;border:0;border-radius:0;}
        @media(max-width:600px){.student-teacher-topbar .topbar-actions{gap:2px;}.student-teacher-topbar .topbar-actions > .calendar-page-link,.student-teacher-topbar .topbar-actions > .bell-wrap,.student-teacher-topbar .topbar-actions > .topbar-logout{width:34px;height:34px;flex-basis:34px;}.student-teacher-topbar .topbar-actions .bell-link{width:34px;height:34px;}.student-teacher-topbar .topbar-actions > .calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img{width:23px;height:23px;max-width:23px;max-height:23px;}.student-teacher-topbar .topbar-actions > .topbar-logout img{width:30px;height:30px;max-width:30px;max-height:30px;}}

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

        /* Fix blank gap when desktop sidebar is collapsed. */
        @media (min-width: 901px) {
            body.sidebar-collapsed main.workspace {
                margin-left: 0;
                width: 100%;
            }
            body:not(.sidebar-collapsed) main.workspace {
                margin-left: 220px;
                width: calc(100% - 220px);
            }
        }
        /* Preserve the intended mobile layout. */
        @media (max-width: 900px) {
            main.workspace {
                margin-left: 0;
                width: 100%;
            }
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
    function teamboxUploadClientError(file, rule) {
        var name = file && file.name ? file.name : '';
        var extension = name.lastIndexOf('.') !== -1 ? name.slice(name.lastIndexOf('.') + 1).toLowerCase() : '';
        if (rule.extensions.indexOf(extension) === -1) {
            return '"' + name + '" has a file type that is not allowed.';
        }
        if (rule.mimeTypes && rule.mimeTypes.length && rule.mimeTypes.indexOf(file.type) === -1) {
            return '"' + name + '" has a file type that is not allowed.';
        }
        if (file.size > rule.maxBytes) {
            return '"' + name + '" is larger than ' + rule.maxLabel + '.';
        }
        return '';
    }
    function confirmDocumentDelete(form){
        var input=form.querySelector('input[name="documentTitleForDelete"]');
        var title=input?input.value:'this document';
        return window.confirm('Are you sure you want to delete "'+title+'"?\n\nThis action cannot be undone.');
    }
    (function(){
        var open=document.getElementById('shareDocumentBtn'),modal=document.getElementById('shareModal'),close=document.getElementById('shareCloseBtn'),cancel=document.getElementById('shareCancelBtn'),search=document.getElementById('shareSearch');
        if(!open||!modal)return;
        function show(){modal.classList.add('open');search.value='';filterUsers();setTimeout(function(){search.focus();},0);}
        function hide(){modal.classList.remove('open');}
        function filterUsers(){var q=(search.value||'').toLowerCase().trim();document.querySelectorAll('#shareUserList .share-user').forEach(function(row){row.style.display=!q||row.dataset.search.indexOf(q)!==-1?'flex':'none';});}
        open.addEventListener('click',show);close.addEventListener('click',hide);cancel.addEventListener('click',hide);search.addEventListener('input',filterUsers);
        modal.addEventListener('click',function(e){if(e.target===modal)hide();});
        document.addEventListener('keydown',function(e){if(e.key==='Escape'&&modal.classList.contains('open'))hide();});
    })();
    function getEditor(){return document.getElementById('wordEditor');}
    var paginationBusy=false;
    function makeA4Page(){var w=document.createElement('div');w.className='a4-page-wrap';var pg=document.createElement('div');pg.className='word-page';pg.contentEditable='true';w.appendChild(pg);return w;}
    function updatePageNumbers(){
        getEditor().querySelectorAll('.word-page-number').forEach(function(number){number.remove();});
        var count=getEditor().querySelectorAll('.a4-page-wrap').length||1;
        var status=document.getElementById('pageCountStatus');
        if(status)status.textContent=count+(count===1?' page':' pages');
    }
    function paginateImportedDocument(){
        var editor=getEditor();
        editor.querySelectorAll('.docx-page-break').forEach(function(marker){
            var page=marker.closest('.word-page');
            if(!page)return;
            var nextPage=pageAfter(page);
            var node=marker.nextSibling;
            marker.remove();
            while(node){var following=node.nextSibling;nextPage.appendChild(node);node=following;}
        });
        var safety=0;
        while(safety++<200){
            var changed=false;
            var pages=[].slice.call(editor.querySelectorAll('.word-page'));
            pages.forEach(function(page){
                if(overflows(page)&&page.lastChild){pageAfter(page).insertBefore(page.lastChild,pageAfter(page).firstChild);changed=true;}
            });
            if(!changed)break;
        }
        updatePageNumbers();
    }
    function initialiseA4Pages(){var e=getEditor();e.querySelectorAll('.word-page-number').forEach(function(number){number.remove();});if(e.querySelector('.a4-page-wrap')){updatePageNumbers();requestAnimationFrame(function(){paginateImportedDocument();});return;}var nodes=[].slice.call(e.childNodes),w=makeA4Page(),pg=w.querySelector('.word-page');e.innerHTML='';e.appendChild(w);nodes.forEach(function(n){pg.appendChild(n);});if(!pg.childNodes.length)pg.appendChild(document.createElement('div'));paginateA4Pages();}
    function overflows(pg){return pg.scrollHeight>pg.clientHeight;}
    function pageAfter(page){
        var wrap=page.closest('.a4-page-wrap');
        var nextWrap=wrap.nextElementSibling;
        if(!nextWrap){nextWrap=makeA4Page();getEditor().appendChild(nextWrap);}
        return nextWrap.querySelector('.word-page');
    }
    function addNewBlankPage(){
        var editor=getEditor();
        var newWrap=makeA4Page();
        var newPage=newWrap.querySelector('.word-page');
        var line=document.createElement('div');
        line.appendChild(document.createElement('br'));
        newPage.appendChild(line);
        editor.appendChild(newWrap);
        updatePageNumbers();
        markChanged();
        requestAnimationFrame(function(){
            var area=document.querySelector('.page-area');
            if(area){
                var target=Math.max(0,newWrap.offsetTop-20);
                if(typeof area.scrollTo==='function')area.scrollTo({top:target,behavior:'smooth'});
                else area.scrollTop=target;
            }
            placeCaretAtStart(newPage);
        });
    }
    function placeCaretAtStart(page){
        if(!page.firstChild){var line=document.createElement('div');line.appendChild(document.createElement('br'));page.appendChild(line);}
        var selection=window.getSelection();
        var range=document.createRange();
        range.selectNodeContents(page.firstChild);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
        page.focus();
        saveEditorSelection();
    }
    function caretNearPageBottom(page){
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount)return false;
        var node=selection.anchorNode;
        var element=node&&node.nodeType===3?node.parentElement:node;
        var line=element;
        while(line&&line.parentNode!==page)line=line.parentNode;
        var pageRect=page.getBoundingClientRect();
        var style=window.getComputedStyle(page);
        var contentBottom=pageRect.bottom-(parseFloat(style.paddingBottom)||0);
        var lineHeight=parseFloat(style.lineHeight)||26;
        var rect=line&&line.getBoundingClientRect?line.getBoundingClientRect():null;
        var bottom=rect&&rect.height>0?rect.bottom:0;
        if(!bottom){
            var test=selection.getRangeAt(0).cloneRange();test.collapse(false);
            var marker=document.createElement('span');marker.textContent='\u200b';test.insertNode(marker);
            bottom=marker.getBoundingClientRect().bottom;marker.remove();
        }
        return bottom+lineHeight>=contentBottom;
    }
    function pageIsEmpty(page){
        if(!page)return true;
        var copy=page.cloneNode(true);
        copy.querySelectorAll('.photo-resize-handle').forEach(function(node){node.remove();});
        return copy.textContent.replace(/\u200b/g,'').trim()==='' && !copy.querySelector('img');
    }
    function caretAtPageStart(page){
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!selection.isCollapsed)return false;
        var caret=selection.getRangeAt(0).cloneRange();
        var before=document.createRange();
        before.selectNodeContents(page);
        try{before.setEnd(caret.startContainer,caret.startOffset);}catch(ignore){return false;}
        return before.toString().replace(/\u200b/g,'').trim()==='' && !before.cloneContents().querySelector('img');
    }
    function placeCaretAtEnd(page){
        var selection=window.getSelection();
        var range=document.createRange();
        range.selectNodeContents(page);
        range.collapse(false);
        selection.removeAllRanges();
        selection.addRange(range);
        page.focus();
        saveEditorSelection();
    }
    function handleA4Backspace(event){
        if(event.key!=='Backspace'||event.ctrlKey||event.metaKey||event.altKey)return;
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!selection.isCollapsed)return;
        var node=selection.anchorNode;
        var element=node&&node.nodeType===3?node.parentElement:node;
        var page=element&&element.closest?element.closest('.word-page'):null;
        if(!page||!pageIsEmpty(page)||!caretAtPageStart(page))return;
        var wrap=page.closest('.a4-page-wrap');
        var previousWrap=wrap.previousElementSibling;
        if(!previousWrap)return;
        event.preventDefault();
        var previousPage=previousWrap.querySelector('.word-page');
        wrap.remove();
        updatePageNumbers();
        placeCaretAtEnd(previousPage);
        keepCaretVisibleWithoutJump();
        markChanged();
    }

    function handleA4Enter(event){
        if(event.key!=='Enter'||event.shiftKey||event.ctrlKey||event.metaKey||event.altKey)return;
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!selection.isCollapsed)return;
        var node=selection.anchorNode;
        var element=node&&node.nodeType===3?node.parentElement:node;
        var currentPage=element&&element.closest?element.closest('.word-page'):null;
        if(!currentPage||!caretNearPageBottom(currentPage))return;
        event.preventDefault();event.stopPropagation();
        var nextPage=pageAfter(currentPage);
        while(nextPage.firstChild){var first=nextPage.firstChild;var text=(first.textContent||'').replace(/\u200b/g,'').trim();if(text===''&&!first.querySelector('img'))nextPage.removeChild(first);else break;}
        var newLine=document.createElement('div');
        var caretNode=document.createTextNode('\u200b');
        newLine.appendChild(caretNode);nextPage.insertBefore(newLine,nextPage.firstChild);
        var range=document.createRange();range.setStart(caretNode,1);range.collapse(true);
        selection.removeAllRanges();selection.addRange(range);nextPage.focus();savedEditorRange=range.cloneRange();markChanged();
        requestAnimationFrame(function(){var area=document.querySelector('.page-area');if(!area)return;var r=newLine.getBoundingClientRect(),a=area.getBoundingClientRect();if(r.top>a.bottom-50)area.scrollTop+=r.top-(a.top+28);});
    }
    function moveActiveLineToNextPageIfNeeded(){
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount)return false;
        var node=selection.anchorNode;
        var element=node&&node.nodeType===3?node.parentElement:node;
        var page=element&&element.closest?element.closest('.word-page'):null;
        if(!page||!overflows(page))return false;

        var line=element;
        while(line&&line.parentNode!==page)line=line.parentNode;
        if(!line)return false;

        var saved=selection.getRangeAt(0).cloneRange();
        var nextPage=pageAfter(page);
        while(nextPage.firstChild){
            var first=nextPage.firstChild;
            var empty=(first.textContent||'').replace(/\u200b/g,'').trim()==='';
            if(empty&&!first.querySelector?.('img'))nextPage.removeChild(first);else break;
        }
        nextPage.insertBefore(line,nextPage.firstChild);
        try{selection.removeAllRanges();selection.addRange(saved);}catch(ignore){}
        savedEditorRange=saved.cloneRange();
        keepCaretVisibleWithoutJump();
        return true;
    }
    function keepCaretVisibleWithoutJump(){
        var area=document.querySelector('.page-area');
        var selection=window.getSelection();
        if(!area||!selection||!selection.rangeCount)return;
        var range=selection.getRangeAt(0).cloneRange();
        range.collapse(false);
        var rect=range.getBoundingClientRect();
        var box=area.getBoundingClientRect();
        var margin=28;
        if(rect.bottom>box.bottom-margin)area.scrollTop+=rect.bottom-(box.bottom-margin);
        else if(rect.top<box.top+margin)area.scrollTop-=box.top+margin-rect.top;
    }
    function paginateA4Pages(preserveViewport){if(paginationBusy)return;paginationBusy=true;var pageArea=document.querySelector('.page-area');var savedScrollTop=pageArea?pageArea.scrollTop:0;var sel=window.getSelection();var savedRange=(sel&&sel.rangeCount)?sel.getRangeAt(0).cloneRange():null;var e=getEditor(),ws=[].slice.call(e.querySelectorAll('.a4-page-wrap'));for(var i=0;i<ws.length;i++){var pg=ws[i].querySelector('.word-page');while(overflows(pg)&&pg.lastChild){var nw=ws[i+1];if(!nw){nw=makeA4Page();e.appendChild(nw);ws.push(nw);}nw.querySelector('.word-page').insertBefore(pg.lastChild,nw.querySelector('.word-page').firstChild);if(!pg.lastChild)break;}}ws=[].slice.call(e.querySelectorAll('.a4-page-wrap'));for(var j=0;j<ws.length-1;j++){var a=ws[j].querySelector('.word-page'),b=ws[j+1].querySelector('.word-page');while(b.firstChild){var x=b.firstChild;a.appendChild(x);if(overflows(a)){b.insertBefore(x,b.firstChild);break;}}}ws=[].slice.call(e.querySelectorAll('.a4-page-wrap'));
        var currentSelection=window.getSelection();
        var activeNode=currentSelection&&currentSelection.rangeCount?currentSelection.anchorNode:null;
        for(var k=ws.length-1;k>0;k--){
            var q=ws[k].querySelector('.word-page');
            var caretInside=activeNode&&(q===activeNode||q.contains(activeNode));
            var hasLine=q.querySelector('div,p,br,li');
            if(!caretInside&&!hasLine&&!q.textContent.trim()&&!q.querySelector('img'))ws[k].remove();else break;
        }
        updatePageNumbers();
        if(savedRange){try{var restore=window.getSelection();restore.removeAllRanges();restore.addRange(savedRange);}catch(ignore){}}
        if(preserveViewport&&pageArea)pageArea.scrollTop=savedScrollTop;
        paginationBusy=false;
    }
    function runCommand(command,value){document.execCommand(command,false,value||null);getEditor().focus();markChanged();}
    function formatBlock(tag){if(!tag)return;document.execCommand('formatBlock',false,tag);getEditor().focus();markChanged();}
    function removeHighlight(){document.execCommand('hiliteColor',false,'transparent');getEditor().focus();markChanged();}
    function markChanged(){var status=document.getElementById('saveStatus');if(status)status.textContent='Unsaved changes';}
    function safeFileName(name){name=(name||'TeamBox document').replace(/[\\/:*?"<>|]+/g,'_').trim();return name||'TeamBox document';}
    function downloadWord(){var title=document.querySelector('.document-title-input').value;var html='<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'+getEditor().innerHTML+'</body></html>';var blob=new Blob(['\ufeff',html],{type:'application/msword'});var url=URL.createObjectURL(blob);var link=document.createElement('a');link.href=url;link.download=safeFileName(title)+'.doc';document.body.appendChild(link);link.click();link.remove();setTimeout(function(){URL.revokeObjectURL(url);},500);}
    function downloadPdf(){window.print();}
    var savedEditorRange=null;
    var currentHighlightColor='#fff200';
    var lastManualTextSizeAt=0;
    function saveEditorSelection(){var s=window.getSelection();if(s&&s.rangeCount&&getEditor().contains(s.anchorNode))savedEditorRange=s.getRangeAt(0).cloneRange();}
    function applyPaletteColor(command,color){if(savedEditorRange){var s=window.getSelection();s.removeAllRanges();s.addRange(savedEditorRange);}document.execCommand(command,false,color);getEditor().focus();saveEditorSelection();markChanged();}
    function restoreSavedSelection(){if(!savedEditorRange)return false;var selection=window.getSelection();selection.removeAllRanges();selection.addRange(savedEditorRange);return true;}
    function applyCustomTextSize(){
        var input=document.getElementById('customTextSize');
        var size=parseInt(input.value,10);
        if(isNaN(size))size=16;
        size=Math.max(8,Math.min(96,size));
        input.value=size;

        var editor=getEditor();
        editor.focus();
        restoreSavedSelection();

        var selection=window.getSelection();
        if(!selection || !selection.rangeCount || !editor.contains(selection.anchorNode)){
            var fallbackRange=document.createRange();
            fallbackRange.selectNodeContents(editor);
            fallbackRange.collapse(false);
            selection.removeAllRanges();
            selection.addRange(fallbackRange);
        }

        var range=selection.getRangeAt(0);
        if(range.collapsed){
// No selected text: the next text typed at the cursor uses this size.
            var typingSpan=document.createElement('span');
            typingSpan.style.fontSize=size+'px';
            typingSpan.appendChild(document.createTextNode('\u200b'));
            range.insertNode(typingSpan);

            var cursorRange=document.createRange();
            cursorRange.setStart(typingSpan.firstChild,1);
            cursorRange.collapse(true);
            selection.removeAllRanges();
            selection.addRange(cursorRange);
        }else{
// Selected text: change only the selected text.
            document.execCommand('fontSize',false,'7');
            editor.querySelectorAll('font[size="7"]').forEach(function(font){
                font.removeAttribute('size');
                font.style.fontSize=size+'px';
            });
        }

        lastManualTextSizeAt=Date.now();
        saveEditorSelection();
        markChanged();
    }
    function rgbToHex(color){
        if(!color||color==='transparent'||color==='rgba(0, 0, 0, 0)')return 'transparent';
        var values=color.match(/\d+/g);
        if(!values||values.length<3)return color;
        return '#'+values.slice(0,3).map(function(value){return parseInt(value,10).toString(16).padStart(2,'0');}).join('');
    }
    function showSelectedColors(){
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!getEditor().contains(selection.anchorNode))return;
        var node=selection.anchorNode.nodeType===3?selection.anchorNode.parentElement:selection.anchorNode;
        if(!node)return;
        var style=window.getComputedStyle(node);
        setCurrentColorPreview('foreColor',rgbToHex(style.color));
        setCurrentColorPreview('hiliteColor',rgbToHex(style.backgroundColor));
    }
    function showSelectedTextSize(){
        if(Date.now()-lastManualTextSizeAt<700)return;
        var selection=window.getSelection();
        if(!selection||!selection.rangeCount||!getEditor().contains(selection.anchorNode))return;
        var node=selection.anchorNode.nodeType===3?selection.anchorNode.parentElement:selection.anchorNode;
        var size=parseInt(window.getComputedStyle(node).fontSize,10);
        if(size>=8&&size<=96)document.getElementById('customTextSize').value=size;
        saveEditorSelection();
    }
    function setCurrentColorPreview(command,color){
        var box=document.getElementById(command==='foreColor'?'currentTextColor':'currentHighlightColor');
        if(box)box.style.background=color;
    }
    function serialisePages(){var c=getEditor().cloneNode(true);c.querySelectorAll('.word-page-number,.photo-resize-handle,.table-resize-layer,.table-column-handle,.table-corner-handle,.table-resize-handle').forEach(function(n){n.remove();});c.querySelectorAll('.selected-photo,.table-selected').forEach(function(n){n.classList.remove('selected-photo','table-selected');});return c.innerHTML;}
    function closePalettes(){document.querySelectorAll('.palette-panel').forEach(function(p){p.classList.remove('open');});}
    (function(){
        var openButton=document.getElementById('openDocumentBtn');
        var fileInput=document.getElementById('wordFileInput');
        var openForm=document.getElementById('openDocumentForm');
        if(openButton&&fileInput&&openForm){
            openButton.addEventListener('click',function(){fileInput.value='';fileInput.click();});
            fileInput.addEventListener('change',function(){
                if(!this.files||!this.files[0])return;
                var error=teamboxUploadClientError(this.files[0],teamboxUploadRules.wordEditor);
                if(error){alert(error);this.value='';return;}
                openButton.disabled=true;
                openButton.textContent='Opening...';
                openForm.submit();
            });
        }
    })();
    (function(){var form=document.getElementById('documentForm'),editor=getEditor(),hidden=document.getElementById('documentContent');if(!form||!editor||!hidden)return;initialiseA4Pages();var addPageBtn=document.getElementById('addPageBtn');if(addPageBtn)addPageBtn.addEventListener('click',addNewBlankPage);editor.addEventListener('keydown',handleA4Enter);editor.addEventListener('keydown',handleA4Backspace);editor.addEventListener('input',function(event){markChanged();requestAnimationFrame(function(){var selection=window.getSelection();var node=selection&&selection.rangeCount?selection.anchorNode:null;var element=node&&node.nodeType===3?node.parentElement:node;var page=element&&element.closest?element.closest('.word-page'):null;if(page&&overflows(page))moveActiveLineToNextPageIfNeeded();});});document.querySelector('.document-title-input').addEventListener('input',markChanged);editor.addEventListener('mouseup',saveEditorSelection);editor.addEventListener('keyup',saveEditorSelection);var applyHighlightBtn=document.getElementById('applyHighlightBtn');applyHighlightBtn.addEventListener('mousedown',function(e){e.preventDefault();saveEditorSelection();});applyHighlightBtn.addEventListener('click',function(){if(currentHighlightColor==='transparent'){removeHighlight();}else{applyPaletteColor('hiliteColor',currentHighlightColor);}setCurrentColorPreview('hiliteColor',currentHighlightColor);});document.querySelectorAll('.palette-toggle').forEach(function(b){b.addEventListener('mousedown',function(e){e.preventDefault();saveEditorSelection();});b.addEventListener('click',function(){var panel=document.getElementById(this.dataset.target),open=!panel.classList.contains('open');closePalettes();if(open)panel.classList.add('open');});});document.querySelectorAll('.color-swatch').forEach(function(b){b.addEventListener('mousedown',function(e){e.preventDefault();});b.addEventListener('click',function(){if(this.dataset.command==='hiliteColor'){currentHighlightColor=this.dataset.color;var marker=document.querySelector('.highlight-pen-color');if(marker)marker.style.fill=this.dataset.color;}applyPaletteColor(this.dataset.command,this.dataset.color);setCurrentColorPreview(this.dataset.command,this.dataset.color);closePalettes();});});document.querySelectorAll('.other-color-btn').forEach(function(label){label.addEventListener('mousedown',function(){saveEditorSelection();});});var customTextSize=document.getElementById('customTextSize');var textSizeArrow=document.getElementById('textSizeArrow');var textSizeMenu=document.getElementById('textSizeMenu');var textSizeCombo=document.getElementById('textSizeCombo');var textSizeTimer=null;customTextSize.addEventListener('mousedown',saveEditorSelection);customTextSize.addEventListener('focus',saveEditorSelection);customTextSize.addEventListener('input',function(){clearTimeout(textSizeTimer);this.value=this.value.replace(/[^0-9]/g,'').slice(0,2);var value=parseInt(this.value,10);if(!isNaN(value)&&value>=8&&value<=96){textSizeTimer=setTimeout(applyCustomTextSize,250);}});customTextSize.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();e.stopPropagation();clearTimeout(textSizeTimer);applyCustomTextSize();}});textSizeArrow.addEventListener('mousedown',function(e){e.preventDefault();saveEditorSelection();});textSizeArrow.addEventListener('click',function(){textSizeMenu.classList.toggle('open');});textSizeMenu.querySelectorAll('button[data-size]').forEach(function(button){button.addEventListener('mousedown',function(e){e.preventDefault();});button.addEventListener('click',function(){customTextSize.value=this.dataset.size;applyCustomTextSize();textSizeMenu.classList.remove('open');});});document.addEventListener('click',function(e){if(!textSizeCombo.contains(e.target))textSizeMenu.classList.remove('open');});editor.addEventListener('mouseup',function(){showSelectedTextSize();showSelectedColors();});editor.addEventListener('keyup',function(){showSelectedTextSize();showSelectedColors();});document.querySelectorAll('.other-color-btn input[type=color]').forEach(function(input){input.addEventListener('input',function(){var preview=this.parentNode.querySelector('.other-color-preview');if(preview)preview.style.background=this.value;if(this.dataset.command==='hiliteColor'){currentHighlightColor=this.value;var marker=document.querySelector('.highlight-pen-color');if(marker)marker.style.fill=this.value;}applyPaletteColor(this.dataset.command,this.value);setCurrentColorPreview(this.dataset.command,this.value);});input.addEventListener('change',function(){closePalettes();});});document.addEventListener('click',function(e){if(!e.target.closest('.color-palette'))closePalettes();});editor.addEventListener('input',markChanged);form.addEventListener('submit',function(){
        editor.querySelectorAll('span').forEach(function(span){
            if(span.textContent==='\u200b')span.remove();
        });
        hidden.value=serialisePages();
    });var insertTableBtn=document.getElementById('insertTableBtn');
        var tableMenu=document.getElementById('tableMenu');
        var createTableBtn=document.getElementById('createTableBtn');
        var tableResizeLayer=document.getElementById('tableResizeLayer');
        var selectedTable=null;
        var tableResizeState=null;

        function updateTableResizeLayer(){
            if(!selectedTable)return;
            var rect=selectedTable.getBoundingClientRect();
            tableResizeLayer.style.left=rect.left+'px';
            tableResizeLayer.style.top=rect.top+'px';
            tableResizeLayer.style.width=rect.width+'px';
            tableResizeLayer.style.height=rect.height+'px';
            tableResizeLayer.innerHTML='';
            var row=selectedTable.rows[0];
            if(row){
                for(var i=0;i<row.cells.length-1;i++){
                    var cellRect=row.cells[i].getBoundingClientRect();
                    var handle=document.createElement('span');
                    handle.className='table-column-handle';
                    handle.style.left=(cellRect.right-rect.left)+'px';
                    handle.dataset.column=i;
                    handle.addEventListener('mousedown',beginColumnResize);
                    tableResizeLayer.appendChild(handle);
                }
            }
            ['nw','n','ne','e','se','s','sw','w'].forEach(function(direction){
                var handle=document.createElement('span');
                handle.className='table-resize-handle '+direction;
                handle.dataset.direction=direction;
                handle.setAttribute('contenteditable','false');
                handle.title='Resize table '+direction;
                handle.addEventListener('mousedown',beginWholeTableResize);
                tableResizeLayer.appendChild(handle);
            });
        }
        function selectTable(table){
            if(selectedTable)selectedTable.classList.remove('table-selected');
            selectedTable=table;
            if(!table){tableResizeLayer.classList.remove('active');return;}
            table.classList.add('editor-table','table-selected');
            tableResizeLayer.classList.add('active');
            requestAnimationFrame(updateTableResizeLayer);
        }
        function ensureColumnWidths(table){
            var row=table.rows[0];
            var width=table.getBoundingClientRect().width;
            if(!row)return;
            Array.from(row.cells).forEach(function(cell){
                if(!cell.style.width)cell.style.width=(cell.getBoundingClientRect().width/width*100)+'%';
            });
        }
        function beginColumnResize(event){
            event.preventDefault();event.stopPropagation();
            ensureColumnWidths(selectedTable);
            var index=parseInt(event.currentTarget.dataset.column,10);
            var row=selectedTable.rows[0];
            var left=row.cells[index],right=row.cells[index+1];
            tableResizeState={type:'column',startX:event.clientX,left:left,right:right,leftWidth:left.getBoundingClientRect().width,rightWidth:right.getBoundingClientRect().width,tableWidth:selectedTable.getBoundingClientRect().width};
            document.addEventListener('mousemove',resizeTable);
            document.addEventListener('mouseup',endTableResize);
        }
        function beginWholeTableResize(event){
            if(!selectedTable)return;
            event.preventDefault();event.stopPropagation();
            var page=selectedTable.closest('.word-page');
            if(!page)return;
            var pageStyle=window.getComputedStyle(page);
            var tableStyle=window.getComputedStyle(selectedTable);
            var contentWidth=page.clientWidth-(parseFloat(pageStyle.paddingLeft)||0)-(parseFloat(pageStyle.paddingRight)||0);
            var contentHeight=page.clientHeight-(parseFloat(pageStyle.paddingTop)||0)-(parseFloat(pageStyle.paddingBottom)||0);
            var rect=selectedTable.getBoundingClientRect();
            tableResizeState={
                type:'table',direction:event.currentTarget.dataset.direction||'se',
                startX:event.clientX,startY:event.clientY,startWidth:rect.width,startHeight:rect.height,
                startMarginLeft:parseFloat(tableStyle.marginLeft)||0,startMarginTop:parseFloat(tableStyle.marginTop)||0,
                pageWidth:Math.max(1,contentWidth),pageHeight:Math.max(1,contentHeight)
            };
            document.body.classList.add('table-resizing');
            document.addEventListener('mousemove',resizeTable);
            document.addEventListener('mouseup',endTableResize);
        }
        function resizeTable(event){
            if(!tableResizeState||!selectedTable)return;
            var dx=event.clientX-tableResizeState.startX;
            if(tableResizeState.type==='column'){
                var min=45,total=tableResizeState.leftWidth+tableResizeState.rightWidth;
                var newLeft=Math.max(min,Math.min(total-min,tableResizeState.leftWidth+dx));
                tableResizeState.left.style.width=(newLeft/tableResizeState.tableWidth*100)+'%';
                tableResizeState.right.style.width=((total-newLeft)/tableResizeState.tableWidth*100)+'%';
            }else{
                var dy=event.clientY-tableResizeState.startY;
                var direction=tableResizeState.direction;
                var minWidth=120,minHeight=50;
                var newWidth=tableResizeState.startWidth;
                var newHeight=tableResizeState.startHeight;
                var newMarginLeft=tableResizeState.startMarginLeft;
                var newMarginTop=tableResizeState.startMarginTop;
                if(direction.indexOf('e')!==-1)newWidth=tableResizeState.startWidth+dx;
                if(direction.indexOf('w')!==-1){newWidth=tableResizeState.startWidth-dx;newMarginLeft=tableResizeState.startMarginLeft+dx;}
                if(direction.indexOf('s')!==-1)newHeight=tableResizeState.startHeight+dy;
                if(direction.indexOf('n')!==-1){newHeight=tableResizeState.startHeight-dy;newMarginTop=tableResizeState.startMarginTop+dy;}
                newWidth=Math.max(minWidth,Math.min(tableResizeState.pageWidth,newWidth));
                newHeight=Math.max(minHeight,Math.min(tableResizeState.pageHeight,newHeight));
                newMarginLeft=Math.max(0,Math.min(tableResizeState.pageWidth-newWidth,newMarginLeft));
                newMarginTop=Math.max(0,newMarginTop);
                selectedTable.style.width=(newWidth/tableResizeState.pageWidth*100).toFixed(2)+'%';
                selectedTable.style.height=newHeight.toFixed(0)+'px';
                selectedTable.style.marginLeft=newMarginLeft.toFixed(0)+'px';
                selectedTable.style.marginTop=newMarginTop.toFixed(0)+'px';
                selectedTable.style.marginRight='auto';
            }
            updateTableResizeLayer();
            markChanged();
        }
        function endTableResize(){
            tableResizeState=null;
            document.body.classList.remove('table-resizing');
            document.removeEventListener('mousemove',resizeTable);
            document.removeEventListener('mouseup',endTableResize);
            requestAnimationFrame(function(){paginateA4Pages(false);updateTableResizeLayer();});
        }
        getEditor().addEventListener('click',function(event){
            var table=event.target.closest('table.editor-table,table.imported-table');
            if(table)selectTable(table);
            else if(!tableResizeLayer.contains(event.target))selectTable(null);
        });
        window.addEventListener('resize',updateTableResizeLayer);
        document.querySelector('.page-area').addEventListener('scroll',updateTableResizeLayer);
        insertTableBtn.addEventListener('mousedown',function(event){event.preventDefault();saveEditorSelection();});
        insertTableBtn.addEventListener('click',function(event){
            event.stopPropagation();
            tableMenu.classList.toggle('open');
            tableMenu.setAttribute('aria-hidden',tableMenu.classList.contains('open')?'false':'true');
        });
        tableMenu.addEventListener('click',function(event){event.stopPropagation();});
        document.addEventListener('click',function(){tableMenu.classList.remove('open');tableMenu.setAttribute('aria-hidden','true');});
        createTableBtn.addEventListener('click',function(){
            var rows=Math.max(1,Math.min(20,parseInt(document.getElementById('tableRows').value,10)||1));
            var columns=Math.max(1,Math.min(10,parseInt(document.getElementById('tableColumns').value,10)||1));
            var table=document.createElement('table');
            table.className='editor-table';
            var tbody=document.createElement('tbody');
            for(var row=0;row<rows;row++){
                var tr=document.createElement('tr');
                for(var column=0;column<columns;column++){
                    var td=document.createElement('td');
                    td.appendChild(document.createElement('br'));
                    tr.appendChild(td);
                }
                tbody.appendChild(tr);
            }
            table.appendChild(tbody);
            restoreSavedSelection();
            var selection=window.getSelection();
            if(!selection||!selection.rangeCount||!getEditor().contains(selection.anchorNode)){
                var pages=getEditor().querySelectorAll('.word-page');
                var page=pages[pages.length-1];
                page.appendChild(table);
            }else{
                var range=selection.getRangeAt(0);
                range.deleteContents();
                range.insertNode(table);
            }
            var spacer=document.createElement('div');
            spacer.appendChild(document.createElement('br'));
            table.parentNode.insertBefore(spacer,table.nextSibling);
            var firstCell=table.querySelector('td');
            var caret=document.createRange();
            caret.selectNodeContents(firstCell);
            caret.collapse(true);
            selection.removeAllRanges();selection.addRange(caret);
            firstCell.focus();
            savedEditorRange=caret.cloneRange();
            selectTable(table);
            tableMenu.classList.remove('open');
            markChanged();
            requestAnimationFrame(function(){paginateA4Pages(false);});
        });
        var insertPhotoBtn=document.getElementById('insertPhotoBtn');
        var photoInput=document.getElementById('photoInput');
        var selectedPhotoWrapper=null;
        var resizeState=null;

        function addPhotoHandles(wrapper){
            if(wrapper.querySelector('.photo-resize-handle'))return;
            ['nw','ne','sw','se'].forEach(function(corner){
                var handle=document.createElement('span');
                handle.className='photo-resize-handle '+corner;
                handle.dataset.corner=corner;
                handle.setAttribute('contenteditable','false');
                handle.addEventListener('mousedown',beginPhotoResize);
                wrapper.appendChild(handle);
            });
        }
        function ensurePhotoWrapper(photo){
            var wrapper=photo.closest('.photo-wrapper');
            if(!wrapper){
                wrapper=document.createElement('span');
                wrapper.className='photo-wrapper';
                wrapper.setAttribute('contenteditable','false');
                var currentWidth=photo.getBoundingClientRect().width;
                var editorWidth=getEditor().clientWidth;
                wrapper.style.width=Math.max(10,Math.min(100,currentWidth/editorWidth*100))+'%';
                photo.parentNode.insertBefore(wrapper,photo);
                wrapper.appendChild(photo);
                photo.style.width='100%';
                photo.style.height='auto';
            }
            addPhotoHandles(wrapper);
            return wrapper;
        }
        function selectPhoto(photo){
            if(selectedPhotoWrapper)selectedPhotoWrapper.classList.remove('selected-photo');
            selectedPhotoWrapper=null;
            if(!photo)return;
            selectedPhotoWrapper=ensurePhotoWrapper(photo);
            selectedPhotoWrapper.classList.add('selected-photo');
        }
        function beginPhotoResize(event){
            if(!selectedPhotoWrapper)return;
            event.preventDefault();
            event.stopPropagation();
            var rect=selectedPhotoWrapper.getBoundingClientRect();
            resizeState={corner:event.currentTarget.dataset.corner,startX:event.clientX,startY:event.clientY,startWidth:rect.width};
            document.addEventListener('mousemove',resizePhoto);
            document.addEventListener('mouseup',endPhotoResize);
        }
        function resizePhoto(event){
            if(!resizeState||!selectedPhotoWrapper)return;
            var dx=event.clientX-resizeState.startX;
            var direction=resizeState.corner.indexOf('e')!==-1?1:-1;
            var newWidth=resizeState.startWidth+(dx*direction);
            var editorWidth=getEditor().clientWidth;
            var percent=Math.max(10,Math.min(100,newWidth/editorWidth*100));
            selectedPhotoWrapper.style.width=percent+'%';
            markChanged();requestAnimationFrame(function(){paginateA4Pages(true);});
        }
        function endPhotoResize(){
            resizeState=null;
            document.removeEventListener('mousemove',resizePhoto);
            document.removeEventListener('mouseup',endPhotoResize);
            saveEditorSelection();
        }

// Upgrade photos already stored in older documents.
        getEditor().querySelectorAll('img').forEach(function(photo){
            photo.setAttribute('draggable','false');
            ensurePhotoWrapper(photo);
        });

        insertPhotoBtn.addEventListener('mousedown',function(e){e.preventDefault();saveEditorSelection();});
        insertPhotoBtn.addEventListener('click',function(){photoInput.value='';photoInput.click();});
        photoInput.addEventListener('change',function(){
            var file=this.files&&this.files[0];
            if(!file)return;
            var error=teamboxUploadClientError(file,teamboxUploadRules.editorImage);
            if(error){alert(error);this.value='';return;}
            var reader=new FileReader();
            reader.onload=function(){
                restoreSavedSelection();
                getEditor().focus();
                document.execCommand('insertImage',false,reader.result);
                var images=getEditor().querySelectorAll('img');
                var photo=images[images.length-1];
                if(photo){
                    photo.setAttribute('alt',file.name);
                    photo.setAttribute('draggable','false');
                    var wrapper=ensurePhotoWrapper(photo);
                    wrapper.style.width='60%';
                    selectPhoto(photo);
                }
                markChanged();requestAnimationFrame(function(){paginateA4Pages(true);});
                saveEditorSelection();
            };
            reader.readAsDataURL(file);
        });
        getEditor().addEventListener('click',function(event){
            if(event.target.tagName==='IMG'){
                event.preventDefault();
                selectPhoto(event.target);
            }else if(!event.target.closest('.photo-wrapper')){
                selectPhoto(null);
            }
        });
        var isDirty=false;
        var allowUnload=false;
        function setDocumentDirty(){
            isDirty=true;
            var status=document.getElementById('saveStatus');
            if(status)status.textContent='Unsaved changes';
        }
        editor.addEventListener('input',setDocumentDirty);
        document.querySelector('.document-title-input').addEventListener('input',setDocumentDirty);
        var baseMarkChanged=markChanged;
        markChanged=function(){setDocumentDirty();baseMarkChanged();};
        function cleanEditorForSave(){
            editor.querySelectorAll('span').forEach(function(span){if(span.textContent==='\u200b')span.remove();});
            hidden.value=serialisePages();
        }
        form.addEventListener('submit',function(){cleanEditorForSave();allowUnload=true;isDirty=false;});
        window.addEventListener('beforeunload',function(event){
            if(!isDirty||allowUnload)return;
            event.preventDefault();
            event.returnValue='';
        });

        document.getElementById('downloadWordBtn').addEventListener('click',downloadWord);document.getElementById('downloadPdfBtn').addEventListener('click',downloadPdf);document.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){e.preventDefault();hidden.value=serialisePages();var save=form.querySelector('[name="saveDocument"]');if(save)save.click();}});})();
</script>
<script>
    (function(){var t=document.getElementById('sidebarToggle'),b=document.getElementById('sidebarBackdrop');if(!t||!b)return;function close(){document.body.classList.remove('sidebar-open');t.setAttribute('aria-expanded','false');}t.addEventListener('click',function(){if(window.innerWidth<=900){var open=document.body.classList.toggle('sidebar-open');t.setAttribute('aria-expanded',open?'true':'false');}else{document.body.classList.toggle('sidebar-collapsed');}});b.addEventListener('click',close);document.addEventListener('keydown',function(e){if(e.key==='Escape')close();});})();
</script>
</body>
</html>
