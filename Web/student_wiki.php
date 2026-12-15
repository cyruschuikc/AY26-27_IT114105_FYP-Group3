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
    </style>
</head>
<body>
<nav class="navbar">
    <div class="navbar-top">
        <div class="logo-area">
            <img src="TeamBox_logo_black.png" alt="TeamBox Logo">
            <span>TeamBox</span>
        </div>
        <div class="header-actions">
            <a href="student_calendar.php" class="header-icon" title="Calendar">
                <img src="cal_logo.png" alt="Calendar">
            </a>
            <a href="student_notifications.php" class="header-icon" title="Notifications">
                <img src="bell.png" alt="Notifications">
                <?php if($unreadNotifications>0): ?>
                    <span class="badge-count">
                                                                                                                                                                                                                                        <?php echo $unreadNotifications>99?'99+':$unreadNotifications;
                                                                                                                                                                                                                                        ?>
                                                                                                                                                                                                                                        </span>
                <?php endif;
                ?>
            </a>
            <a href="logout.php" class="header-icon logout-icon-link" title="Log Out" aria-label="Log Out">
                <img src="logout.png" alt="Log Out">
            </a>
        </div>
    </div>
    <div class="function-menu">
        <a href="student_index.php" class="nav-link">Dashboard</a>
        <a href="student_courses.php" class="nav-link">Courses</a>
        <a href="student_create_group.php" class="nav-link">Create Group</a>
        <a href="my_team.php" class="nav-link">My Team</a>
        <a href="student_task.php" class="nav-link">Tasks</a>
        <a href="student_files.php" class="nav-link">Files</a>
        <a href="student_tools.php" class="nav-link">Tools</a>
        <a href="student_notes.php" class="nav-link active">Notes</a>
        <a href="student_chat.php" class="nav-link">Group Chat</a>
        <a href="student_contribution.php" class="nav-link">Contribution</a>
        <a href="student_assessments.php" class="nav-link">Assessments</a>
        <a href="student_profile.php" class="nav-link">Profile</a>

    </div>
</nav>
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
</body>
</html>
