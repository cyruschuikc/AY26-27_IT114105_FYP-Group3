<?php
session_start();
require_once __DIR__ . '/db.php';
/** @var mysqli $conn */
if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}
$userID=(int)$_SESSION['userID'];
$studentID=0;
$displayName='Student';
$stmt=mysqli_prepare($conn,"SELECT s.id,u.username FROM `students` s JOIN `users` u ON u.id=s.user_id WHERE s.user_id=? LIMIT 1");
mysqli_stmt_bind_param($stmt,'i',$userID);
mysqli_stmt_execute($stmt);
$me=mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if(!$me){
    header('Location: logout.php');
    exit;
}
$studentID=(int)$me['id'];
$displayName=$me['username'];
$unreadNotifications=0;
$stmt=mysqli_prepare($conn,"SELECT COUNT(*) c FROM `notifications` WHERE user_id=? AND is_read=0");
mysqli_stmt_bind_param($stmt,'i',$userID);
mysqli_stmt_execute($stmt);
$r=mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$unreadNotifications=(int)$r['c'];
mysqli_stmt_close($stmt);
$unreadList = array();
$previewStmt = mysqli_prepare($conn, "SELECT title, message, created_at FROM `notifications` WHERE user_id=? AND is_read=0 ORDER BY created_at DESC LIMIT 8");
if ($previewStmt) {
    mysqli_stmt_bind_param($previewStmt, 'i', $userID);
    if (mysqli_stmt_execute($previewStmt)) {
        $previewRs = mysqli_stmt_get_result($previewStmt);
        if ($previewRs) while ($previewRow = mysqli_fetch_assoc($previewRs)) $unreadList[] = $previewRow;
    }
    mysqli_stmt_close($previewStmt);
}
$groups=array();
$stmt=mysqli_prepare($conn,"SELECT g.id,g.name,p.name project_name FROM `group_members` gm JOIN `groups` g ON g.id=gm.group_id LEFT JOIN `projects` p ON p.id=g.project_id WHERE gm.student_id=? AND g.status IN ('Voting','Executing') ORDER BY g.created_at DESC");
mysqli_stmt_bind_param($stmt,'i',$studentID);
mysqli_stmt_execute($stmt);
$rs=mysqli_stmt_get_result($stmt);
while($g=mysqli_fetch_assoc($rs))$groups[]=$g;
mysqli_stmt_close($stmt);
$activeGroupID=isset($_GET['group_id'])?(int)$_GET['group_id']:0;
$activeGroup=null;
foreach($groups as $g){
    if((int)$g['id']===$activeGroupID){
        $activeGroup=$g;
        break;
    }
}
if(!$activeGroup&&count($groups)>0){
    $activeGroup=$groups[0];
    $activeGroupID=(int)$activeGroup['id'];
}
function noteGroupAllowed($groups,$id){
    foreach($groups as $g)if((int)$g['id']===(int)$id)return true;
    return false;
}
$flash='';
$flashType='';
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['saveNote'])){
    $id=(int)(isset($_POST['noteID'])?$_POST['noteID']:0);
    $type=isset($_POST['noteType'])?$_POST['noteType']:'group';
    $category=isset($_POST['category'])?$_POST['category']:'Memo';
    $title=trim(isset($_POST['title'])?$_POST['title']:'');
    $content=trim(isset($_POST['content'])?$_POST['content']:'');
    $url=trim(isset($_POST['referenceUrl'])?$_POST['referenceUrl']:'');
    $allowed=array('Idea','Meeting','Task Agreement','Reference','Memo');
    if(!in_array($category,$allowed,true))$category='Memo';
    $gid=$type==='group'?$activeGroupID:null;
    if($title===''||$content===''||($type==='group'&&!noteGroupAllowed($groups,$activeGroupID))){
        $flash='Please enter a title and content.';
        $flashType='error';
    }
    elseif($url!==''&&!filter_var($url,FILTER_VALIDATE_URL)){
        $flash='Reference URL is not valid.';
        $flashType='error';
    }
    elseif($id>0){
        if($type==='personal'){
            $stmt=mysqli_prepare($conn,"UPDATE `project_notes` SET category=?,title=?,content=?,reference_url=?,updated_at=NOW() WHERE id=? AND owner_user_id=? AND note_type='personal'");
            mysqli_stmt_bind_param($stmt,'ssssii',$category,$title,$content,$url,$id,$userID);
        }
        else{
            $stmt=mysqli_prepare($conn,"UPDATE `project_notes` SET category=?,title=?,content=?,reference_url=?,updated_at=NOW() WHERE id=? AND group_id=? AND owner_user_id=? AND note_type='group'");
            mysqli_stmt_bind_param($stmt,'ssssiii',$category,$title,$content,$url,$id,$activeGroupID,$userID);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $flash='Note saved.';
        $flashType='success';
    }
    else{
        $stmt=mysqli_prepare($conn,"INSERT INTO `project_notes` (group_id,owner_user_id,note_type,category,title,content,reference_url) VALUES (?,?,?,?,?,?,?)");
        mysqli_stmt_bind_param($stmt,'iisssss',$gid,$userID,$type,$category,$title,$content,$url);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $flash='Note created.';
        $flashType='success';
    }
}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['deleteNote'])){
    $id=(int)$_POST['noteID'];
    $stmt=mysqli_prepare($conn,"DELETE FROM `project_notes` WHERE id=? AND owner_user_id=?");
    mysqli_stmt_bind_param($stmt,'ii',$id,$userID);
    mysqli_stmt_execute($stmt);
    $ok=mysqli_stmt_affected_rows($stmt)>0;
    mysqli_stmt_close($stmt);
    $flash=$ok?'Note deleted.':'Only the note owner can delete it.';
    $flashType=$ok?'success':'error';
}
$groupNotes=array();
$personalNotes=array();
if($activeGroup){
    $stmt=mysqli_prepare($conn,"SELECT n.*,u.username author FROM `project_notes` n JOIN `users` u ON u.id=n.owner_user_id WHERE n.group_id=? AND n.note_type='group' ORDER BY n.updated_at DESC");
    mysqli_stmt_bind_param($stmt,'i',$activeGroupID);
    mysqli_stmt_execute($stmt);
    $rs=mysqli_stmt_get_result($stmt);
    while($n=mysqli_fetch_assoc($rs))$groupNotes[]=$n;
    mysqli_stmt_close($stmt);
}
$stmt=mysqli_prepare($conn,"SELECT n.*,u.username author FROM `project_notes` n JOIN `users` u ON u.id=n.owner_user_id WHERE n.owner_user_id=? AND n.note_type='personal' ORDER BY n.updated_at DESC");
mysqli_stmt_bind_param($stmt,'i',$userID);
mysqli_stmt_execute($stmt);
$rs=mysqli_stmt_get_result($stmt);
while($n=mysqli_fetch_assoc($rs))$personalNotes[]=$n;
mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Notes | TeamBox</title>
    <style>
        *{
            box-sizing:border-box;
            margin:0;
            padding:0;
            font-family:Arial,sans-serif}
        body{
            background:#f5f5f5;
            color:#222}
        .navbar{
            padding:15px 30px;
            background:#000}
        .navbar-top{
            position:relative;
            min-height:65px;
            display:flex;
            justify-content:center;
            align-items:center}
        .logo-area{
            display:flex;
            align-items:center;
            gap:12px}
        .logo-area img{
            width:65px;
            height:65px;
            object-fit:contain}
        .logo-area span{
            color:#fff;
            font-size:30px;
            font-weight:bold}
        .header-actions{
            position:absolute;
            right:0;
            top:50%;
            transform:translateY(-50%);
            display:flex;
            gap:4px}
        .header-icon{
            position:relative;
            width:44px;
            height:44px;
            padding:7px;
            display:flex;
            align-items:center;
            justify-content:center;
            border-radius:50%}
        .header-icon:hover{
            background:rgba(255,255,255,.15)}
        .header-icon img{
            width:28px;
            height:28px;
            object-fit:contain}
        .badge-count{
            position:absolute;
            top:1px;
            right:1px;
            min-width:18px;
            height:18px;
            padding:0 5px;
            background:#d93025;
            color:#fff;
            border:2px solid #000;
            border-radius:9px;
            font-size:11px;
            font-weight:bold;
            display:flex;
            align-items:center;
            justify-content:center}
        .function-menu{
            margin-top:15px;
            display:flex;
            justify-content:center;
            gap:22px;
            flex-wrap:wrap}
        .nav-link{
            color:#fff;
            text-decoration:none;
            font-size:15px;
            padding:6px 2px}
        .nav-link.active{
            font-weight:bold;
            border-bottom:2px solid #fff}
        .logout-link{
            color:#f88}
        .main{
            width:92%;
            max-width:1250px;
            margin:35px auto}
        .hero,.panel{
            background:#fff;
            border-radius:14px;
            box-shadow:0 3px 12px rgba(0,0,0,.09)}
        .hero{
            padding:26px;
            margin-bottom:22px;
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:20px;
            flex-wrap:wrap}
        .hero h1{
            font-size:30px;
            margin-bottom:7px}
        .muted{
            color:#777;
            font-size:13px}
        .group-switch{
            height:40px;
            padding:0 12px;
            border:1px solid #bbb;
            border-radius:8px}
        .tabs{
            display:flex;
            gap:8px;
            margin-bottom:18px}
        .tab{
            padding:10px 15px;
            border:1px solid #bbb;
            background:#fff;
            border-radius:8px;
            cursor:pointer;
            font-weight:bold}
        .tab.active{
            background:#175196;
            color:#fff;
            border-color:#175196}
        .layout{
            display:grid;
            grid-template-columns:360px minmax(0,1fr);
            gap:20px;
            align-items:start}
        .panel{
            padding:22px;
            align-self:start;
            height:auto}
        .editor-panel{
            position:sticky;
            top:16px}
        .form-group{
            margin-bottom:14px}
        .form-group label{
            display:block;
            font-weight:bold;
            font-size:13px;
            margin-bottom:6px}
        .form-group input,.form-group select,.form-group textarea{
            width:100%;
            padding:10px;
            border:1px solid #ccc;
            border-radius:7px}
        .form-group textarea{
            min-height:180px;
            resize:vertical}
        .save-btn,.new-btn{
            padding:10px 15px;
            border:0;
            border-radius:7px;
            background:#175196;
            color:#fff;
            font-weight:bold;
            cursor:pointer}
        .new-btn{
            background:#333;
            margin-left:8px}
        .note-grid{
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:14px;
            align-items:start}
        .note-card{
            padding:17px;
            border:1px solid #e1e4e8;
            border-left:5px solid #175196;
            border-radius:10px;
            background:#fff;
            height:auto;
            align-self:start;
            overflow-wrap:anywhere}
        .note-card h3{
            margin:8px 0}
        .note-content{
            white-space:pre-wrap;
            line-height:1.55;
            color:#444;
            margin:10px 0}
        .category{
            display:inline-block;
            padding:4px 8px;
            border-radius:12px;
            background:#e8f0fb;
            color:#175196;
            font-size:11px;
            font-weight:bold}
        .meta{
            font-size:11px;
            color:#888}
        .actions{
            display:flex;
            gap:8px;
            margin-top:12px}
        .edit-btn,.delete-btn{
            padding:6px 10px;
            border-radius:6px;
            font-size:12px;
            cursor:pointer}
        .edit-btn{
            border:1px solid #175196;
            color:#175196;
            background:#fff}
        .delete-btn{
            border:1px solid #c62828;
            color:#c62828;
            background:#fff}
        .flash{
            padding:11px 14px;
            border-radius:8px;
            margin-bottom:16px}
        .success{
            background:#e5f5e9;
            color:#176b2c}
        .error{
            background:#fdeaea;
            color:#9b1c1c}
        .hidden{
            display:none!important}
        .empty{
            grid-column:1/-1;
            padding:30px;
            text-align:center;
            color:#888;
            border:1px dashed #ccc;
            border-radius:9px}
        @media(max-width:850px){
            .layout{
                grid-template-columns:1fr}
            .editor-panel{
                position:static}
            .note-grid{
                grid-template-columns:1fr}
        }

        .header-actions .logout-icon-link { width:48px; height:48px; padding:4px; }
        .header-actions .logout-icon-link img { width:40px; height:40px; max-width:none; object-fit:contain; display:block; }
        @media(max-width:650px) {
            .header-actions .logout-icon-link { width:40px; height:40px; }
            .header-actions .logout-icon-link img { width:34px; height:34px; }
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


        /* Index navigation shell, isolated from the page's original components. */
        .teacher-style-sidebar { width:220px; min-width:220px; max-width:220px; overflow:hidden; }
        .teacher-style-sidebar nav.sidebar-menu {display:flex;flex-direction:column;flex-wrap:nowrap;align-items:stretch;justify-content:flex-start;gap:0;flex:1 1 auto;min-height:0;width:100%;overflow-y:auto;overflow-x:hidden;padding:12px 0;}
        .teacher-style-sidebar nav.sidebar-menu > a {display:block;flex:0 0 auto;width:calc(100% - 20px);margin:2px 10px;padding:12px 16px;border:0;border-radius:8px;text-align:left;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:14px;color:#aeb4bf;}
        .teacher-style-sidebar nav.sidebar-menu > a.active {background:#2a2f3a;color:#fff;font-weight:bold;}
        .teacher-style-sidebar .sidebar-footer {flex:0 0 auto;}
        .student-teacher-topbar .topbar-actions {display:flex;flex-direction:row;flex-wrap:nowrap;align-items:center;gap:10px;position:absolute;top:50%;right:28px;transform:translateY(-50%);}
        .student-teacher-topbar .topbar-actions > .calendar-page-link,
        .student-teacher-topbar .topbar-actions > .bell-wrap,
        .student-teacher-topbar .topbar-actions > .topbar-logout {position:relative;top:auto;right:auto;bottom:auto;left:auto;transform:none;width:44px;height:44px;flex:0 0 44px;padding:0;margin:0;display:flex;align-items:center;justify-content:center;border-radius:50%;background:transparent;}
        .student-teacher-topbar .topbar-actions .bell-link {width:44px;height:44px;display:flex;align-items:center;justify-content:center;}
        .student-teacher-topbar .topbar-actions > .calendar-page-link img,
        .student-teacher-topbar .topbar-actions .bell-link img {width:28px;height:28px;max-width:28px;max-height:28px;object-fit:contain;display:block;border:0;background:transparent;}
        .student-teacher-topbar .topbar-actions > .topbar-logout img {width:40px;height:40px;max-width:40px;max-height:40px;object-fit:contain;display:block;border:0;background:transparent;}
        .student-teacher-topbar .topbar-actions .bell-preview {position:absolute;top:calc(100% + 8px);right:0;left:auto;width:340px;max-width:calc(100vw - 20px);z-index:300;}
        .student-teacher-topbar .topbar-actions .bell-wrap:hover .bell-preview,
        .student-teacher-topbar .topbar-actions .bell-wrap:focus-within .bell-preview {opacity:1;visibility:visible;transform:translateY(0);}
        main.main-content, main.main {width:calc(100% - 220px);max-width:none;margin:32px 0 40px 220px;padding:0 38px;min-width:0;}
        main.main-content > *, main.main > * {max-width:1250px;margin-left:auto;margin-right:auto;}
        @media(min-width:901px){body.sidebar-collapsed main.main-content,body.sidebar-collapsed main.main{width:100%;margin-left:0;}}
        @media(max-width:900px){main.main-content,main.main{width:100%;margin-left:0;padding:0 24px;}}
        @media(max-width:600px){main.main-content,main.main{padding:0 14px;}.student-teacher-topbar .topbar-actions{right:8px;gap:2px;}.student-teacher-topbar .topbar-actions > .calendar-page-link,.student-teacher-topbar .topbar-actions > .bell-wrap,.student-teacher-topbar .topbar-actions > .topbar-logout,.student-teacher-topbar .topbar-actions .bell-link{width:34px;height:34px;flex-basis:34px;}.student-teacher-topbar .topbar-actions > .calendar-page-link img,.student-teacher-topbar .topbar-actions .bell-link img{width:23px;height:23px;max-width:23px;max-height:23px;}.student-teacher-topbar .topbar-actions > .topbar-logout img{width:30px;height:30px;max-width:30px;max-height:30px;}}
    </style>
</head>
<body>
<aside class="teacher-style-sidebar" aria-label="Student navigation">
    <a href="student_profile.php" class="sidebar-user" title="View My Profile" aria-label="View My Profile">
        <div class="sidebar-avatar" aria-label="Student initials">
            <?php
            $nameParts = preg_split('/\s+/', trim($displayName));
            $firstInitial = strtoupper(substr($nameParts[0], 0, 1));
            $lastInitial = count($nameParts) > 1
                    ? strtoupper(substr($nameParts[count($nameParts) - 1], 0, 1))
                    : '';
            echo htmlspecialchars($firstInitial . $lastInitial, ENT_QUOTES, 'UTF-8');
            ?>
        </div>
        <div class="sidebar-user-info">
            <strong><?php echo htmlspecialchars($displayName); ?></strong>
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
        <a class="active" href="student_wiki.php">Notes</a>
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


<main class="main">
    <section class="hero">
        <div>
            <h1>Project Notes</h1>
            <p class="muted">Record topic ideas, meeting minutes, task agreements, references, or private memos.</p>
        </div>
        <?php if(count($groups)>0): ?>
            <select class="group-switch" onchange="window.location.href=window.location.pathname+'?group_id='+encodeURIComponent(this.value)">
                <?php foreach($groups as $g): ?>
                    <option value="<?php echo (int)$g['id']; ?>" <?php echo (int)$g['id']===$activeGroupID?'selected':'';
                    ?>>
                        <?php echo htmlspecialchars($g['name']);
                        ?>
                    </option>
                <?php endforeach;
                ?>
            </select>
        <?php endif;
        ?>
    </section>
    <?php if($flash): ?>
        <div class="flash <?php echo $flashType; ?>">
            <?php echo htmlspecialchars($flash);
            ?>
        </div>
    <?php endif;
    ?>
    <div class="tabs">
        <button type="button" class="tab active" data-tab="group">Group Notes</button>
        <button type="button" class="tab" data-tab="personal">My Memo</button>
    </div>
    <div class="layout">
        <section class="panel editor-panel">
            <h2 id="formHeading">New Group Note</h2>
            <form method="post" id="noteForm">
                <input type="hidden" name="saveNote" value="1">
                <input type="hidden" name="noteID" id="noteID">
                <input type="hidden" name="noteType" id="noteType" value="group">
                <div class="form-group">
                    <label>Category</label>
                    <select name="category" id="category">
                        <option>Idea</option>
                        <option>Meeting</option>
                        <option>Task Agreement</option>
                        <option>Reference</option>
                        <option>Memo</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Title</label>
                    <input name="title" id="title" maxlength="180" required>
                </div>
                <div class="form-group">
                    <label>Content</label>
                    <textarea name="content" id="content" required>
                                                                                                                                                                                                                                            </textarea>
                </div>
                <div class="form-group">
                    <label>Reference URL (optional)</label>
                    <input type="url" name="referenceUrl" id="referenceUrl" placeholder="https://">
                </div>
                <button class="save-btn" type="submit">Save Note</button>
                <button class="new-btn" type="button" id="clearBtn">New</button>
            </form>
        </section>
        <section class="panel">
            <div id="groupList" class="note-grid">
                <?php foreach($groupNotes as $n): ?>
                    <article class="note-card">
                                                                                                                                                                                                                                                <span class="category">
                                                                                                                                                                                                                                                <?php echo htmlspecialchars($n['category']);
                                                                                                                                                                                                                                                ?>
                                                                                                                                                                                                                                                </span>
                        <h3>
                            <?php echo htmlspecialchars($n['title']);
                            ?>
                        </h3>
                        <div class="note-content">
                            <?php echo htmlspecialchars($n['content']);
                            ?>
                        </div>
                        <?php if($n['reference_url']): ?>
                            <a href="<?php echo htmlspecialchars($n['reference_url']); ?>" target="_blank" rel="noopener">Open reference</a>
                        <?php endif;
                        ?>
                        <p class="meta">By <?php echo htmlspecialchars($n['author']);
                            ?> · Updated <?php echo date('d M Y H:i',strtotime($n['updated_at']));
                            ?>
                        </p>
                        <?php if((int)$n['owner_user_id']===$userID): ?>
                            <div class="actions">
                                <button class="edit-btn" type="button" data-note='<?php echo htmlspecialchars(json_encode($n),ENT_QUOTES,'UTF-8'); ?>'>Edit</button>
                                <form method="post" onsubmit="return confirm('Delete this note?');">
                                    <input type="hidden" name="deleteNote" value="1">
                                    <input type="hidden" name="noteID" value="<?php echo (int)$n['id']; ?>">
                                    <button class="delete-btn">Delete</button>
                                </form>
                            </div>
                        <?php endif;
                        ?>
                    </article>
                <?php endforeach;
                ?>
                <?php if(count($groupNotes)===0): ?>
                    <p class="empty">No group notes yet.</p>
                <?php endif;
                ?>
            </div>
            <div id="personalList" class="note-grid hidden">
                <?php foreach($personalNotes as $n): ?>
                    <article class="note-card">
                                                                                                                                                                                                                                                <span class="category">
                                                                                                                                                                                                                                                <?php echo htmlspecialchars($n['category']);
                                                                                                                                                                                                                                                ?>
                                                                                                                                                                                                                                                </span>
                        <h3>
                            <?php echo htmlspecialchars($n['title']);
                            ?>
                        </h3>
                        <div class="note-content">
                            <?php echo htmlspecialchars($n['content']);
                            ?>
                        </div>
                        <?php if($n['reference_url']): ?>
                            <a href="<?php echo htmlspecialchars($n['reference_url']); ?>" target="_blank" rel="noopener">Open reference</a>
                        <?php endif;
                        ?>
                        <p class="meta">Private · Updated <?php echo date('d M Y H:i',strtotime($n['updated_at']));
                            ?>
                        </p>
                        <div class="actions">
                            <button class="edit-btn" type="button" data-note='<?php echo htmlspecialchars(json_encode($n),ENT_QUOTES,'UTF-8'); ?>'>Edit</button>
                            <form method="post" onsubmit="return confirm('Delete this memo?');">
                                <input type="hidden" name="deleteNote" value="1">
                                <input type="hidden" name="noteID" value="<?php echo (int)$n['id']; ?>">
                                <button class="delete-btn">Delete</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach;
                ?>
                <?php if(count($personalNotes)===0): ?>
                    <p class="empty">No personal memos yet.</p>
                <?php endif;
                ?>
            </div>
        </section>
    </div>
</main>
<script>(function(){
            var tabs=document.querySelectorAll('.tab'),type=document.getElementById('noteType'),heading=document.getElementById('formHeading'),group=document.getElementById('groupList'),personal=document.getElementById('personalList');
            function clearForm(){
                document.getElementById('noteID').value='';
                document.getElementById('title').value='';
                document.getElementById('content').value='';
                document.getElementById('referenceUrl').value='';
                document.getElementById('category').value=type.value==='personal'?'Memo':'Idea';
                heading.textContent=type.value==='personal'?'New Personal Memo':'New Group Note';
            }
            tabs.forEach(function(t){
                    t.addEventListener('click',function(){
                            tabs.forEach(function(x){
                                x.classList.remove('active')}
                            );
                            t.classList.add('active');
                            type.value=t.dataset.tab;
                            group.classList.toggle('hidden',type.value!=='group');
                            personal.classList.toggle('hidden',type.value!=='personal');
                            clearForm();
                        }
                    );
                }
            );
            document.getElementById('clearBtn').addEventListener('click',clearForm);
            document.querySelectorAll('.edit-btn').forEach(function(b){
                    b.addEventListener('click',function(){
                            var n=JSON.parse(this.dataset.note);
                            type.value=n.note_type;
                            tabs.forEach(function(x){
                                x.classList.toggle('active',x.dataset.tab===type.value)}
                            );
                            group.classList.toggle('hidden',type.value!=='group');
                            personal.classList.toggle('hidden',type.value!=='personal');
                            document.getElementById('noteID').value=n.id;
                            document.getElementById('category').value=n.category;
                            document.getElementById('title').value=n.title;
                            document.getElementById('content').value=n.content;
                            document.getElementById('referenceUrl').value=n.reference_url||'';
                            heading.textContent='Edit Note';
                            window.scrollTo({
                                top:0,behavior:'smooth'}
                            );
                        }
                    );
                }
            );
        }
    )();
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
