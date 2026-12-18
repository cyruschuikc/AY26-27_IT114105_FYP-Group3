<?php
session_start();
require_once __DIR__ . '/db.php';
if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}
$userID = (int) $_SESSION['userID'];
$stmt = mysqli_prepare($conn, "SELECT s.id FROM students s JOIN users u ON u.id=s.user_id WHERE u.id=? AND u.role='student' LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$student = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$student) {
    http_response_code(403);
    exit('Student access only.');
}
$studentID = (int) $student['id'];

// Header notifications, consistent with the Student Dashboard.
$unreadNotifications = 0;
$unreadList = array();
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM `notifications` WHERE user_id=? AND is_read=0");
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$countRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$unreadNotifications = $countRow ? (int)$countRow['c'] : 0;
mysqli_stmt_close($stmt);

$stmt = mysqli_prepare($conn, "SELECT title,message,created_at FROM `notifications` WHERE user_id=? AND is_read=0 ORDER BY created_at DESC LIMIT 8");
mysqli_stmt_bind_param($stmt, 'i', $userID);
mysqli_stmt_execute($stmt);
$noticeResult = mysqli_stmt_get_result($stmt);
while ($noticeRow = mysqli_fetch_assoc($noticeResult)) {
    $unreadList[] = $noticeRow;
}
mysqli_stmt_close($stmt);
function esc($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
$myCourses = array();
$stmt = mysqli_prepare($conn, "
    SELECT c.id, c.code, c.name, c.semester, u.username AS teacher_name
    FROM course_enrollments ce
    JOIN courses c ON c.id=ce.course_id
    JOIN teachers t ON t.id=c.teacher_id
    JOIN users u ON u.id=t.user_id
    WHERE ce.student_id=?
    ORDER BY c.code
");
mysqli_stmt_bind_param($stmt, 'i', $studentID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $myCourses[(int) $row['id']] = $row;
}
mysqli_stmt_close($stmt);
$courseID = isset($_GET['course_id']) ? (int) $_GET['course_id'] : 0;
$course = isset($myCourses[$courseID]) ? $myCourses[$courseID] : null;
$notice = '';
$error = '';
if (isset($_SESSION['course_notice'])) {
    $notice = $_SESSION['course_notice'];
    unset($_SESSION['course_notice']);
}

// File downloads are always checked against enrollment.
if (isset($_GET['download']) && $course) {
    $fileID = (int) $_GET['download'];
    $kind = isset($_GET['kind']) ? $_GET['kind'] : '';
    $file = null;
    if ($kind === 'material') {
        $sql = 'SELECT file_name,stored_name FROM course_materials WHERE id=? AND course_id=? LIMIT 1';
    } elseif ($kind === 'homework') {
        $sql = 'SELECT file_name,stored_name FROM course_homework WHERE id=? AND course_id=? LIMIT 1';
    } elseif ($kind === 'submission') {
        $sql = 'SELECT hs.file_name,hs.stored_name FROM course_homework_submissions hs JOIN course_homework h ON h.id=hs.homework_id WHERE hs.id=? AND h.course_id=? AND hs.student_id=? LIMIT 1';
    } else {
        http_response_code(400);
        exit('Invalid file type.');
    }
    $stmt = mysqli_prepare($conn, $sql);
    if ($kind === 'submission') {
        mysqli_stmt_bind_param($stmt, 'iii', $fileID, $courseID, $studentID);
    } else {
        mysqli_stmt_bind_param($stmt, 'ii', $fileID, $courseID);
    }
    mysqli_stmt_execute($stmt);
    $file = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$file || !$file['stored_name']) {
        http_response_code(404);
        exit('File not found.');
    }
    $base = realpath(__DIR__ . '/uploads/course_homework');
    $path = $base ? realpath($base . DIRECTORY_SEPARATOR . basename($file['stored_name'])) : false;
    if (!$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
        http_response_code(404);
        exit('File not found on disk.');
    }
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="download"; filename*=UTF-8\'\'' . rawurlencode($file['file_name']));
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$course) {
        http_response_code(403);
        exit('Not enrolled in this course.');
    }
    if (!isset($_POST['csrf']) || !isset($_SESSION['course_csrf']) || !hash_equals($_SESSION['course_csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Invalid form token.');
    }
    $homeworkID = isset($_POST['homework_id']) ? (int) $_POST['homework_id'] : 0;
    $stmt = mysqli_prepare($conn, 'SELECT id,due_at FROM course_homework WHERE id=? AND course_id=? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $homeworkID, $courseID);
    mysqli_stmt_execute($stmt);
    $hw = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$hw) {
        $error = 'Homework does not belong to this course.';
    } elseif ($hw['due_at'] && strtotime($hw['due_at']) < time()) {
        $error = 'Submission deadline has passed.';
    } elseif (!isset($_FILES['answer']) || $_FILES['answer']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please select a valid file.';
    } else {
        $upload = $_FILES['answer'];
        $original = basename(str_replace('\\', '/', $upload['name']));
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $allowed = array('pdf','doc','docx','ppt','pptx','xls','xlsx','txt','zip','png','jpg','jpeg');
        if (!in_array($ext, $allowed, true) || $upload['size'] <= 0 || $upload['size'] > 20 * 1024 * 1024) {
            $error = 'Allowed: PDF, Office, TXT, ZIP, images. Maximum 20 MB.';
        } elseif (!is_uploaded_file($upload['tmp_name'])) {
            $error = 'Invalid upload.';
        } else {
            $directory = __DIR__ . '/uploads/course_homework';
            if (!is_dir($directory)) {
                @mkdir($directory, 0775, true);
            }
            $stored = 'submission_' . $studentID . '_' . bin2hex(openssl_random_pseudo_bytes(16)) . '.' . $ext;
            $destination = $directory . '/' . $stored;
            if (!is_dir($directory) || !move_uploaded_file($upload['tmp_name'], $destination)) {
                $error = 'Could not save the uploaded file.';
            } else {
                $comment = trim(isset($_POST['comment']) ? $_POST['comment'] : '');
                $comment = substr($comment, 0, 2000);
                // Keep the previous physical file until the database update succeeds.
                $stmt = mysqli_prepare($conn, 'SELECT stored_name FROM course_homework_submissions WHERE homework_id=? AND student_id=?');
                mysqli_stmt_bind_param($stmt, 'ii', $homeworkID, $studentID);
                mysqli_stmt_execute($stmt);
                $old = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                $stmt = mysqli_prepare($conn, "INSERT INTO course_homework_submissions (homework_id,student_id,file_name,stored_name,comment) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE file_name=VALUES(file_name),stored_name=VALUES(stored_name),comment=VALUES(comment),submitted_at=CURRENT_TIMESTAMP");
                mysqli_stmt_bind_param($stmt, 'iisss', $homeworkID, $studentID, $original, $stored, $comment);
                $saved = mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                if ($saved) {
                    if ($old && $old['stored_name']) {
                        $oldPath = $directory . '/' . basename($old['stored_name']);
                        if (is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                    }
                    $_SESSION['course_notice'] = 'Homework submitted successfully.';
                    header('Location: student_courses.php?course_id=' . $courseID);
                    exit;
                }
                @unlink($destination);
                $error = 'Database save failed.';
            }
        }
    }
}
if (!isset($_SESSION['course_csrf'])) {
    $_SESSION['course_csrf'] = bin2hex(openssl_random_pseudo_bytes(24));
}
$materials = array();
$homework = array();
$submissions = array();
if ($course) {
    $stmt = mysqli_prepare($conn, 'SELECT id,title,description,file_name,created_at FROM course_materials WHERE course_id=? ORDER BY created_at DESC');
    mysqli_stmt_bind_param($stmt, 'i', $courseID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) $materials[] = $row;
    mysqli_stmt_close($stmt);
    $stmt = mysqli_prepare($conn, 'SELECT id,title,instructions,due_at,file_name,stored_name FROM course_homework WHERE course_id=? ORDER BY due_at ASC,id DESC');
    mysqli_stmt_bind_param($stmt, 'i', $courseID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) $homework[] = $row;
    mysqli_stmt_close($stmt);
    $stmt = mysqli_prepare($conn, 'SELECT hs.id,hs.homework_id,hs.file_name,hs.comment,hs.submitted_at FROM course_homework_submissions hs JOIN course_homework h ON h.id=hs.homework_id WHERE h.course_id=? AND hs.student_id=?');
    mysqli_stmt_bind_param($stmt, 'ii', $courseID, $studentID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) $submissions[(int)$row['homework_id']] = $row;
    mysqli_stmt_close($stmt);
}

// Student display name for shared sidebar.
$sidebarStudentName = 'Student';
$stmtSidebarName = mysqli_prepare($conn, "SELECT username FROM `users` WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($stmtSidebarName, 'i', $userID);
mysqli_stmt_execute($stmtSidebarName);
$sidebarNameRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtSidebarName));
if ($sidebarNameRow) {
    $sidebarStudentName = $sidebarNameRow['username'];
}
mysqli_stmt_close($stmtSidebarName);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Courses | TeamBox</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f5f5f5;color:#202124;font-family:Arial,sans-serif}a{color:#315c96}header{background:#000;color:#fff;padding:18px 24px}header .brand{text-align:center;font-size:28px;font-weight:bold;margin-bottom:16px}nav{display:flex;justify-content:center;flex-wrap:wrap;gap:18px}nav a{color:#fff;text-decoration:none;font-size:14px;padding:6px 2px}nav a.active{border-bottom:2px solid #fff;font-weight:bold}nav a.logout{color:#ff8888}main{width:94%;max-width:1320px;margin:32px auto}h1{font-size:30px;margin:0 0 10px}h2{margin:0 0 16px}.intro{color:#666;margin-bottom:28px}.course-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:24px}.course-card{display:flex;flex-direction:column;min-height:420px;padding:18px;background:#fff;border:1px solid #ddd;border-radius:12px;box-shadow:0 3px 12px rgba(0,0,0,.04)}.cover{height:170px;border-radius:8px;position:relative;overflow:hidden;background:linear-gradient(125deg,#6256d7,#8072ef)}.cover:before{content:"";position:absolute;inset:-20%;background:repeating-linear-gradient(45deg,transparent 0 42px,rgba(255,255,255,.1) 42px 84px);transform:rotate(-12deg)}.cover.c1{background:linear-gradient(135deg,#00a987,#18c2a5)}.cover.c2{background:linear-gradient(135deg,#4b50b7,#7776e7)}.cover.c3{background:linear-gradient(135deg,#a45dba,#6c60c9)}.cover.c4{background:linear-gradient(135deg,#277eb6,#5db6dc)}.cover .code{position:absolute;bottom:14px;left:15px;color:#fff;font-size:22px;font-weight:bold;letter-spacing:1px}.course-card h2{font-size:21px;line-height:1.25;margin:20px 0 14px;overflow-wrap:anywhere}.meta{color:#596071;font-size:14px;line-height:1.6}.enter{display:block;text-align:center;margin-top:auto;padding:15px 10px;background:#8961bb;color:#fff;text-decoration:none;border-radius:7px;font-size:17px;font-weight:bold}.enter:hover{background:#744ba9}.footer{color:#666;margin-top:14px;font-size:13px}.bar{height:12px;background:#f0f0f0;border-radius:12px;margin-top:8px}.panel{background:#fff;border:1px solid #e5e5e5;border-radius:12px;padding:24px;margin-bottom:22px}.back{display:inline-block;margin-bottom:20px}.row{padding:16px 0;border-bottom:1px solid #eee}.row:last-child{border-bottom:0}.row h3{margin:0 0 7px;font-size:18px}.muted{color:#666;line-height:1.5}.actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:12px}.button,button{display:inline-block;background:#8961bb;color:#fff;border:0;border-radius:7px;padding:11px 15px;text-decoration:none;cursor:pointer;font-weight:bold}.status{display:inline-block;background:#e8f5e9;color:#267237;border-radius:20px;padding:5px 10px;font-size:12px}.warning{color:#a53c32}.notice{background:#e8f5e9;padding:13px;margin-bottom:20px;border-radius:8px}.error{background:#ffebee;padding:13px;margin-bottom:20px;border-radius:8px}.submission-form{margin-top:14px;padding:16px;background:#f7f7fa;border-radius:9px}.submission-form label{display:block;margin-bottom:8px;font-weight:bold}.submission-form input,.submission-form textarea{display:block;width:100%;max-width:580px;padding:10px;margin-bottom:12px;border:1px solid #ccc;border-radius:6px}.submission-form textarea{min-height:65px}.empty{padding:25px;color:#777;text-align:center}@media(max-width:1050px){.course-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.course-grid{grid-template-columns:1fr}main{width:94%}header{padding:16px}nav{gap:10px}}

        /* New course library design: compact horizontal course cards */
        body {
            background: #f3f5f9;
        }
        main {
            max-width: 1250px;
        }
        .course-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }
        .course-card {
            display: flex;
            flex-direction: row;
            align-items: center;
            gap: 20px;
            min-height: 178px;
            padding: 22px;
            border: 1px solid #e4e7ee;
            border-radius: 16px;
            box-shadow: 0 4px 18px rgba(21, 38, 63, .06);
            transition: transform .2s, box-shadow .2s;
        }
        .course-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 26px rgba(21, 38, 63, .12);
        }
        .course-symbol {
            width: 100px;
            height: 108px;
            flex: 0 0 100px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 14px;
            color: #fff;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: 1px;
            background: linear-gradient(135deg, #5149b7, #8b7fe3);
        }
        .course-symbol.c1 { background: linear-gradient(135deg, #087f77, #22b7a3); }
        .course-symbol.c2 { background: linear-gradient(135deg, #3657ad, #6d91df); }
        .course-symbol.c3 { background: linear-gradient(135deg, #9954aa, #d28ec9); }
        .course-symbol.c4 { background: linear-gradient(135deg, #c1782d, #e6ae5c); }
        .course-info {
            min-width: 0;
            flex: 1;
        }
        .course-code {
            color: #5b55ae;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: .7px;
        }
        .course-card h2 {
            margin: 7px 0 10px;
            font-size: 20px;
            line-height: 1.35;
        }
        .course-card .meta {
            margin: 4px 0;
            color: #677084;
            font-size: 13px;
        }
        .course-card .enter {
            align-self: center;
            margin: 0;
            flex: 0 0 auto;
            padding: 12px 15px;
            background: #1e293b;
            font-size: 13px;
            border-radius: 9px;
            white-space: nowrap;
        }
        .course-card .enter:hover { background: #394a64; }
        .panel { border-radius: 14px; box-shadow: 0 4px 18px rgba(21,38,63,.05); }
        .button, button { background: #1e293b; }
        .button:hover, button:hover { background: #394a64; }
        @media (max-width: 1050px) {
            .course-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 600px) {
            .course-card { flex-wrap: wrap; gap: 14px; padding: 16px; }
            .course-symbol { width: 72px; height: 78px; flex-basis: 72px; font-size: 19px; }
            .course-card h2 { font-size: 17px; }
            .course-card .enter { width: 100%; text-align: center; }
        }

        /* Dashboard-matched TeamBox header */
        .navbar {
            background: #000;
            color: #fff;
            padding: 15px 30px;
            box-shadow: 0 3px 12px rgba(0,0,0,.2);
        }
        .navbar-top {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 65px;
        }
        .logo-area { display: flex; align-items: center; gap: 12px; }
        .logo-area img { width: 65px; height: 65px; object-fit: contain; }
        .logo-area span { color: #fff; font-size: 30px; font-weight: bold; }
        .calendar-page-link {
            position: absolute;
            right: 52px;
            top: 50%;
            transform: translateY(-50%);
            width: 44px;
            height: 44px;
            padding: 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }
        .calendar-page-link:hover, .bell-link:hover { background: rgba(255,255,255,.15); }
        .calendar-page-link img, .bell-link img { width: 28px; height: 28px; }
        .bell-wrap { position: absolute; right: 0; top: 50%; transform: translateY(-50%); z-index: 100; }
        .bell-link { position: relative; display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; border-radius: 50%; }
        .bell-badge { position: absolute; top: 2px; right: 2px; padding: 0 5px; min-width: 18px; height: 18px; display: flex; align-items: center; justify-content: center; background: #d93025; color: #fff; border: 2px solid #000; border-radius: 10px; font-size: 11px; font-weight: bold; }
        .bell-preview { position: absolute; top: calc(100% + 8px); right: 0; width: min(340px,90vw); max-height: 420px; overflow: hidden; color: #222; background: #fff; border: 1px solid #ddd; border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,.18); visibility: hidden; opacity: 0; transition: opacity .15s; }
        .bell-wrap:hover .bell-preview, .bell-wrap:focus-within .bell-preview { visibility: visible; opacity: 1; }
        .bell-preview-header { padding: 12px 14px; border-bottom: 1px solid #eee; font-size: 12px; font-weight: bold; }
        .bell-preview-list { max-height: 310px; overflow-y: auto; }
        .bell-preview-item { display: block; padding: 10px 14px; border-bottom: 1px solid #eee; color: #222; text-decoration: none; }
        .bell-preview-item strong { display: block; font-size: 13px; }
        .bell-preview-item span { display: block; font-size: 11px; color: #777; margin-top: 4px; }
        .bell-preview-footer { display: block; padding: 10px; color: #175196; text-align: center; text-decoration: none; }
        .function-menu { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: 22px; margin-top: 15px; }
        .function-menu a { color: #fff; font-size: 15px; text-decoration: none; padding: 6px 2px; }
        .function-menu a.active { border-bottom: 2px solid #fff; font-weight: bold; }
        .function-menu a.logout { color: #ff8888; }
        @media(max-width:600px) {
            .navbar { padding: 15px; }
            .logo-area img { width: 55px; height: 55px; }
            .logo-area span { font-size: 26px; }
            .calendar-page-link { right: 44px; width: 38px; height: 38px; }
            .bell-link { width: 38px; height: 38px; }
            .calendar-page-link img, .bell-link img { width: 22px; height: 22px; }
            .function-menu { gap: 10px 15px; }
        }

        /* Header actions: Calendar, Notifications, Log Out */
        .calendar-page-link { right: 104px; }
        .bell-wrap { right: 52px; }
        .logout-icon-link {
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            padding: 4px;
            border-radius: 50%;
            text-decoration: none;
        }
        .logout-icon-link img {
            display: block;
            width: 40px;
            height: 40px;
            max-width: none;
            object-fit: contain;
        }
        .logout-icon-link:hover { background: rgba(255,255,255,.15); }
        .logout-icon-link:focus-visible { outline: 2px solid white; outline-offset: 2px; }
        @media (max-width: 700px) {
            .calendar-page-link { right: 88px; }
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


        /* Content area adjustments for the shared Dashboard shell. */
        body { background: #f0f1f3; }
        .teacher-style-sidebar .sidebar-menu { overflow-y: auto; }
        .topbar-actions .bell-wrap { z-index: 100; }
        .topbar-actions .bell-preview { z-index: 200; }

        main.course-page {
            max-width: none;
            width: calc(100% - 220px);
            margin: 32px 0 40px 220px;
            padding: 0 38px;
        }
        main.course-page > * { max-width: 1250px; margin-left: auto; margin-right: auto; }
        @media(max-width:900px) {
            main.course-page { width: 100%; margin-left: 0; padding: 0 24px; }
        }
        @media(max-width:600px) { main.course-page { padding: 0 14px; } }

        .bell-preview-title { display:block; font-size:13px; font-weight:600; color:#222; }
        .bell-preview-msg { display:block; font-size:11px; color:#777; margin-top:4px; }
        .bell-preview-time { display:block; font-size:10px; color:#999; margin-top:4px; }


        /* Final index navigation match: fixed identity and footer, scrolling links only. */
        .teacher-style-sidebar { background:#000; height:100vh; display:flex; flex-direction:column; overflow:hidden; padding:0; }
        .teacher-style-sidebar a.sidebar-user { flex:0 0 84px; height:84px; min-height:84px; margin:0; padding:0 15px; display:flex; align-items:center; gap:12px; }
        .teacher-style-sidebar .sidebar-menu { flex:1 1 auto; min-height:0; overflow-y:auto; overflow-x:hidden; padding:12px 0; }
        .teacher-style-sidebar .sidebar-footer { flex:0 0 auto; margin:0; padding:12px 24px; background:#000; }
        .student-teacher-topbar { background:#000; height:84px; min-height:84px; border-bottom:1px solid #282828; }
        .student-teacher-topbar .topbar-brand strong { color:#fff; }
        .student-teacher-topbar .sidebar-toggle { background:#161616; color:#fff; border-color:#4a4a4a; }
        .topbar-actions .calendar-page-link, .topbar-actions .bell-wrap, .topbar-actions .topbar-logout { position:relative; top:auto; right:auto; transform:none; }
        .topbar-actions .topbar-logout { width:48px; height:48px; flex:0 0 48px; padding:4px; display:flex; align-items:center; justify-content:center; }
        .topbar-actions .topbar-logout img { width:40px; height:40px; object-fit:contain; }
        @media(max-width:600px) {
            .teacher-style-sidebar a.sidebar-user { height:76px; min-height:76px; flex-basis:76px; }
            .student-teacher-topbar { height:76px; min-height:76px; }
            .topbar-actions .topbar-logout { width:34px; height:34px; flex-basis:34px; padding:2px; }
            .topbar-actions .topbar-logout img { width:30px; height:30px; }
        }

        /* FIX: legacy course `nav` CSS must not turn the Index sidebar into two columns. */
        .teacher-style-sidebar nav.sidebar-menu {
            display: flex;
            flex-direction: column;
            flex-wrap: nowrap;
            justify-content: flex-start;
            align-items: stretch;
            align-content: stretch;
            gap: 0;
            width: 100%;
            flex: 1 1 auto;
            min-height: 0;
            overflow-x: hidden;
            overflow-y: auto;
            padding: 12px 0;
        }
        .teacher-style-sidebar nav.sidebar-menu > a {
            display: block;
            flex: 0 0 auto;
            width: auto;
            min-width: 0;
            margin: 2px 10px;
            padding: 12px 16px;
            border-bottom: 0;
            border-radius: 8px;
            text-align: left;
            white-space: nowrap;
            font-size: 14px;
            color: #aeb4bf;
        }
        .teacher-style-sidebar nav.sidebar-menu > a.active {
            background: #2a2f3a;
            color: #fff;
            border-bottom: 0;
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
        <a class="active" href="student_courses.php">Courses</a>
        <a href="student_create_group.php">Create Group</a>
        <a href="my_team.php">My Team</a>
        <a href="student_task.php">Tasks</a>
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


<main class="main-content course-page">
    <?php if (!$course): ?>
        <h1>My Courses</h1>
        <p class="intro">Courses you are enrolled in. Select a course to view materials and homework.</p>
        <?php if (!$myCourses): ?>
            <div class="panel empty">You are not enrolled in any courses yet.</div>
        <?php else: ?>
            <div class="course-grid">
                <?php foreach ($myCourses as $c): ?>
                    <article class="course-card">
                        <div class="course-symbol c<?php echo (int)$c['id'] % 5; ?>" aria-hidden="true">
                            <span><?php echo esc(strtoupper(substr($c['code'], 0, 3))); ?></span>
                        </div>
                        <div class="course-info">
                            <span class="course-code"><?php echo esc($c['code']); ?></span>
                            <h2><?php echo esc($c['name']); ?></h2>
                            <p class="meta">Teacher: <?php echo esc($c['teacher_name']); ?></p>
                            <p class="meta">Semester: <?php echo esc($c['semester'] ? $c['semester'] : 'Not specified'); ?></p>
                        </div>
                        <a class="enter" href="student_courses.php?course_id=<?php echo (int)$c['id']; ?>">
                            Open Course <span aria-hidden="true">&rarr;</span>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <a href="student_courses.php" class="back">&larr; All Courses</a>
        <h1><?php echo esc($course['code'] . ' - ' . $course['name']); ?></h1>
        <p class="intro">Teacher: <?php echo esc($course['teacher_name']); ?> | <?php echo esc($course['semester']); ?></p>
        <?php if ($notice): ?><div class="notice"><?php echo esc($notice); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="error"><?php echo esc($error); ?></div><?php endif; ?>
        <section class="panel"><h2>Course Materials</h2>
            <?php if (!$materials): ?><p class="muted">No materials uploaded by the teacher yet.</p><?php endif; ?>
            <?php foreach ($materials as $m): ?>
                <div class="row"><h3><?php echo esc($m['title']); ?></h3><p class="muted"><?php echo nl2br(esc($m['description'])); ?></p>
                    <div class="actions"><a class="button" href="student_courses.php?course_id=<?php echo $courseID; ?>&amp;kind=material&amp;download=<?php echo (int)$m['id']; ?>">Download <?php echo esc($m['file_name']); ?></a></div></div>
            <?php endforeach; ?>
        </section>
        <section class="panel"><h2>Homework &amp; Assignments</h2>
            <?php if (!$homework): ?><p class="muted">No homework published by the teacher yet.</p><?php endif; ?>
            <?php foreach ($homework as $hw): ?>
                <?php $submitted = isset($submissions[(int)$hw['id']]) ? $submissions[(int)$hw['id']] : null; $expired = $hw['due_at'] && strtotime($hw['due_at']) < time(); ?>
                <div class="row">
                    <h3><?php echo esc($hw['title']); ?> <?php if ($submitted): ?><span class="status">Submitted</span><?php endif; ?></h3>
                    <p class="muted"><?php echo nl2br(esc($hw['instructions'])); ?></p>
                    <p class="muted">Deadline: <?php echo $hw['due_at'] ? esc(date('d M Y H:i', strtotime($hw['due_at']))) : 'No deadline'; ?></p>
                    <?php if ($hw['stored_name']): ?>
                        <div class="actions"><a class="button" href="student_courses.php?course_id=<?php echo $courseID; ?>&amp;kind=homework&amp;download=<?php echo (int)$hw['id']; ?>">Download Task: <?php echo esc($hw['file_name']); ?></a></div>
                    <?php endif; ?>
                    <?php if ($submitted): ?>
                        <p class="muted">Last submitted: <?php echo esc($submitted['submitted_at']); ?> | <a href="student_courses.php?course_id=<?php echo $courseID; ?>&amp;kind=submission&amp;download=<?php echo (int)$submitted['id']; ?>">Download my answer</a></p>
                    <?php endif; ?>
                    <?php if ($expired): ?>
                        <p class="warning">Submission closed.</p>
                    <?php else: ?>
                        <form class="submission-form" method="post" enctype="multipart/form-data" action="student_courses.php?course_id=<?php echo $courseID; ?>">
                            <input type="hidden" name="csrf" value="<?php echo esc($_SESSION['course_csrf']); ?>">
                            <input type="hidden" name="homework_id" value="<?php echo (int)$hw['id']; ?>">
                            <label for="answer_<?php echo (int)$hw['id']; ?>">Upload completed homework (max 20 MB)</label>
                            <input id="answer_<?php echo (int)$hw['id']; ?>" type="file" name="answer" required accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.zip,.png,.jpg,.jpeg">
                            <label for="comment_<?php echo (int)$hw['id']; ?>">Comment (optional)</label>
                            <textarea id="comment_<?php echo (int)$hw['id']; ?>" name="comment" maxlength="2000" placeholder="Message to teacher"></textarea>
                            <button type="submit"><?php echo $submitted ? 'Replace Submission' : 'Submit Homework'; ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</main>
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

