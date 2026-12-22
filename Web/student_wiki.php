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
    <link rel="stylesheet" href="assets/css/student_wiki.css?v=<?= filemtime('assets/css/student_wiki.css') ?>">
    <link rel="stylesheet" href="assets/css/student_shell.css?v=<?= filemtime('assets/css/student_shell.css') ?>">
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
    <script src="assets/js/student_wiki.js?v=<?= filemtime('assets/js/student_wiki.js') ?>"></script>

    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>
