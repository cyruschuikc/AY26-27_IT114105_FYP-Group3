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
require_once __DIR__ . '/quiz_helpers.php';

$myCourses = array();
$stmt = mysqli_prepare($conn, "
    SELECT
        c.id, c.code, c.name, c.semester, u.username AS teacher_name,
        (SELECT COUNT(*) FROM `quizzes` q WHERE q.course_id = c.id AND q.status <> 'Draft') AS quiz_count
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
$quizPostAnswers = array();
$quizPostTextAnswers = array();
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submitQuiz'])) {
    if (!$course) {
        http_response_code(403);
        exit('Not enrolled in this course.');
    }
    if (!csrf_verify()) {
        http_response_code(403);
        exit('Invalid form token.');
    }

    $quizId = isset($_POST['quiz_id']) ? (int) $_POST['quiz_id'] : 0;
    $stmt = mysqli_prepare($conn, "
        SELECT id, title, description, status, opens_at, closes_at
        FROM `quizzes`
        WHERE id = ? AND course_id = ? AND status <> 'Draft'
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, 'ii', $quizId, $courseID);
    mysqli_stmt_execute($stmt);
    $postedQuiz = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $now = time();
    $opensAt = $postedQuiz && !empty($postedQuiz['opens_at']) ? strtotime($postedQuiz['opens_at']) : null;
    $closesAt = $postedQuiz && !empty($postedQuiz['closes_at']) ? strtotime($postedQuiz['closes_at']) : null;
    $quizOpenNow = $postedQuiz
        && $postedQuiz['status'] === 'Published'
        && ($opensAt === null || $now >= $opensAt)
        && ($closesAt === null || $now <= $closesAt);

    if (!$postedQuiz) {
        $error = 'Quiz not found.';
    } elseif (!$quizOpenNow) {
        $error = 'This quiz is not currently open.';
    } else {
        $stmt = mysqli_prepare($conn, "SELECT id FROM `quiz_attempts` WHERE quiz_id = ? AND student_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'ii', $quizId, $studentID);
        mysqli_stmt_execute($stmt);
        $existingAttempt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($existingAttempt) {
            $error = 'You have already submitted this quiz.';
        } else {
            $questions = studentQuizLoadQuestions($conn, $quizId, true);
            $postedAnswers = isset($_POST['answers']) && is_array($_POST['answers']) ? $_POST['answers'] : array();
            $postedTextAnswers = isset($_POST['written_answers']) && is_array($_POST['written_answers'])
                ? $_POST['written_answers']
                : array();
            $quizPostAnswers = studentQuizNormalizeAnswers($questions, $postedAnswers);
            $quizPostTextAnswers = studentQuizNormalizeTextAnswers($questions, $postedTextAnswers);
            $grade = studentQuizGradeAnswers($questions, $quizPostAnswers, $quizPostTextAnswers);

            if (count($questions) === 0) {
                $error = 'This quiz has no questions.';
            } elseif (!$grade['all_answered']) {
                $error = 'Please answer every question before submitting.';
            } else {
                mysqli_begin_transaction($conn);
                $saved = true;
                $attemptStatus = $grade['has_written'] ? 'Pending_Review' : 'Graded';
                $stmt = mysqli_prepare($conn, "
                    INSERT INTO `quiz_attempts`
                        (quiz_id, student_id, score, max_score, status, graded_at)
                    VALUES (?, ?, ?, ?, ?, IF(? = 'Graded', NOW(), NULL))
                ");
                mysqli_stmt_bind_param(
                    $stmt,
                    'iiddss',
                    $quizId,
                    $studentID,
                    $grade['score'],
                    $grade['max_score'],
                    $attemptStatus,
                    $attemptStatus
                );
                if (!mysqli_stmt_execute($stmt)) {
                    $saved = false;
                }
                $attemptId = $saved ? (int) mysqli_insert_id($conn) : 0;
                mysqli_stmt_close($stmt);

                if ($saved) {
                    $insertSelected = mysqli_prepare($conn, "
                        INSERT INTO `quiz_attempt_selected_options` (attempt_id, question_id, option_id)
                        VALUES (?, ?, ?)
                    ");
                    foreach ($quizPostAnswers as $questionId => $optionIds) {
                        foreach ($optionIds as $optionId) {
                            mysqli_stmt_bind_param($insertSelected, 'iii', $attemptId, $questionId, $optionId);
                            if (!mysqli_stmt_execute($insertSelected)) {
                                $saved = false;
                                break 2;
                            }
                        }
                    }
                    mysqli_stmt_close($insertSelected);
                }

                if ($saved && count($quizPostTextAnswers) > 0) {
                    $insertText = mysqli_prepare($conn, "
                        INSERT INTO `quiz_attempt_text_answers`
                            (attempt_id, question_id, answer_text)
                        VALUES (?, ?, ?)
                    ");
                    foreach ($quizPostTextAnswers as $questionId => $answerText) {
                        mysqli_stmt_bind_param($insertText, 'iis', $attemptId, $questionId, $answerText);
                        if (!mysqli_stmt_execute($insertText)) {
                            $saved = false;
                            break;
                        }
                    }
                    mysqli_stmt_close($insertText);
                }

                if ($saved) {
                    mysqli_commit($conn);
                    $_SESSION['course_notice'] = 'Quiz submitted and graded automatically.';
                    header('Location: student_courses.php?course_id=' . $courseID . '&quiz_id=' . $quizId);
                    exit;
                }
                mysqli_rollback($conn);
                $error = 'The quiz could not be submitted. Please try again.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['submitQuiz'])) {
    if (!$course) {
        http_response_code(403);
        exit('Not enrolled in this course.');
    }
    if (!csrf_verify()) {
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
    } else {
        $validation = teamboxUploadValidate(
            isset($_FILES['answer']) ? $_FILES['answer'] : null,
            'standard'
        );
        if (!$validation['ok']) {
            $error = $validation['message'];
        } else {
            $original = $validation['file_name'];
            $ext = $validation['extension'];
            $directory = __DIR__ . '/uploads/course_homework';
            $storedUpload = teamboxUploadStoreFile(
                $validation['tmp_name'],
                $directory,
                'submission_' . $studentID,
                $ext
            );
            if (!$storedUpload['ok']) {
                $error = $storedUpload['message'];
            } else {
                $stored = $storedUpload['stored_name'];
                $destination = $storedUpload['path'];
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

$quizzes = array();
$selectedQuizId = isset($_GET['quiz_id']) ? (int) $_GET['quiz_id'] : 0;
$selectedQuiz = null;
$selectedQuizQuestions = array();
$selectedQuizAttempt = null;
$selectedQuizSelected = array();
$selectedQuizTextAnswers = array();
$selectedQuizGrade = null;

if ($course) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            q.id, q.title, q.description, q.status, q.opens_at, q.closes_at,
            q.answers_released_at,
            (SELECT COUNT(*) FROM `quiz_questions` qq WHERE qq.quiz_id = q.id) AS question_count,
            (SELECT COALESCE(SUM(qq.points), 0) FROM `quiz_questions` qq WHERE qq.quiz_id = q.id) AS total_points,
            qa.id AS attempt_id,
            qa.score AS attempt_score,
            qa.max_score AS attempt_max_score,
            qa.status AS attempt_status,
            qa.graded_at AS attempt_graded_at,
            qa.submitted_at AS attempt_submitted_at
        FROM `quizzes` q
        LEFT JOIN `quiz_attempts` qa
               ON qa.quiz_id = q.id AND qa.student_id = ?
        WHERE q.course_id = ? AND q.status <> 'Draft'
        ORDER BY
            CASE q.status WHEN 'Published' THEN 0 ELSE 1 END,
            (q.closes_at IS NOT NULL AND q.closes_at < NOW()),
            q.opens_at ASC,
            q.id DESC
    ");
    mysqli_stmt_bind_param($stmt, 'ii', $studentID, $courseID);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    $quizNow = time();
    while ($row = mysqli_fetch_assoc($rs)) {
        $opensTs = !empty($row['opens_at']) ? strtotime($row['opens_at']) : null;
        $closesTs = !empty($row['closes_at']) ? strtotime($row['closes_at']) : null;
        if (!empty($row['attempt_id'])) {
            $row['state'] = 'completed';
        } elseif ($row['status'] !== 'Published') {
            $row['state'] = 'closed';
        } elseif ($opensTs !== null && $quizNow < $opensTs) {
            $row['state'] = 'upcoming';
        } elseif ($closesTs !== null && $quizNow > $closesTs) {
            $row['state'] = 'closed';
        } else {
            $row['state'] = 'available';
        }
        $quizzes[(int) $row['id']] = $row;
    }
    mysqli_stmt_close($stmt);

    if ($selectedQuizId > 0) {
        if (isset($quizzes[$selectedQuizId])) {
            $selectedQuiz = $quizzes[$selectedQuizId];
            $hasAttempt = $selectedQuiz['state'] === 'completed';
            $answersReleased = $hasAttempt && !empty($selectedQuiz['answers_released_at']);
            $selectedQuizQuestions = studentQuizLoadQuestions(
                $conn,
                $selectedQuizId,
                $answersReleased
            );
            if ($hasAttempt) {
                $selectedQuizAttempt = $selectedQuiz;
                $stmt = mysqli_prepare($conn, "
                    SELECT question_id, option_id
                    FROM `quiz_attempt_selected_options`
                    WHERE attempt_id = ?
                ");
                $attemptId = (int) $selectedQuiz['attempt_id'];
                mysqli_stmt_bind_param($stmt, 'i', $attemptId);
                mysqli_stmt_execute($stmt);
                $selectedResult = mysqli_stmt_get_result($stmt);
                while ($selectedRow = mysqli_fetch_assoc($selectedResult)) {
                    $questionId = (int) $selectedRow['question_id'];
                    if (!isset($selectedQuizSelected[$questionId])) {
                        $selectedQuizSelected[$questionId] = array();
                    }
                    $selectedQuizSelected[$questionId][] = (int) $selectedRow['option_id'];
                }
                mysqli_stmt_close($stmt);
                foreach ($selectedQuizSelected as &$selectedOptionIds) {
                    sort($selectedOptionIds);
                }
                unset($selectedOptionIds);
                $stmt = mysqli_prepare($conn, "
                    SELECT question_id, answer_text, awarded_points
                    FROM `quiz_attempt_text_answers`
                    WHERE attempt_id = ?
                ");
                mysqli_stmt_bind_param($stmt, 'i', $attemptId);
                mysqli_stmt_execute($stmt);
                $textResult = mysqli_stmt_get_result($stmt);
                while ($textRow = mysqli_fetch_assoc($textResult)) {
                    $selectedQuizTextAnswers[(int) $textRow['question_id']] = array(
                        'answer_text' => $textRow['answer_text'],
                        'awarded_points' => $textRow['awarded_points'],
                    );
                }
                mysqli_stmt_close($stmt);
                $gradeTextAnswers = array();
                foreach ($selectedQuizTextAnswers as $questionId => $textAnswer) {
                    $gradeTextAnswers[$questionId] = $textAnswer['answer_text'];
                }
                if ($answersReleased) {
                    $selectedQuizGrade = studentQuizGradeAnswers(
                        $selectedQuizQuestions,
                        $selectedQuizSelected,
                        $gradeTextAnswers
                    );
                }
            } elseif (!empty($quizPostAnswers)) {
                $selectedQuizSelected = $quizPostAnswers;
                $selectedQuizTextAnswers = array();
                foreach ($quizPostTextAnswers as $questionId => $textAnswer) {
                    $selectedQuizTextAnswers[$questionId] = array(
                        'answer_text' => $textAnswer,
                        'awarded_points' => null,
                    );
                }
            }
        } else {
            $error = 'Quiz not found or not available.';
        }
    }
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
    <link rel="stylesheet" href="assets/css/student_courses.css?v=<?= filemtime('assets/css/student_courses.css') ?>">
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
                            <p class="meta">Quizzes: <?php echo (int) $c['quiz_count']; ?></p>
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
        <?php if ($selectedQuiz): ?>
            <section class="panel quiz-view-panel">
                <a class="back quiz-back-link" href="student_courses.php?course_id=<?php echo $courseID; ?>">&larr; Back to course</a>
                <?php
                $stateLabels = array(
                    'completed' => 'Completed',
                    'available' => 'Open',
                    'upcoming' => 'Upcoming',
                    'closed' => 'Closed',
                );
                $stateLabel = isset($stateLabels[$selectedQuiz['state']]) ? $stateLabels[$selectedQuiz['state']] : 'Quiz';
                ?>
                <div class="quiz-view-head">
                    <div>
                        <span class="quiz-state quiz-state-<?php echo esc($selectedQuiz['state']); ?>"><?php echo esc($stateLabel); ?></span>
                        <h2><?php echo esc($selectedQuiz['title']); ?></h2>
                        <?php if (!empty($selectedQuiz['description'])): ?>
                            <p><?php echo nl2br(esc($selectedQuiz['description'])); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="quiz-view-meta">
                        <span><strong><?php echo (int) $selectedQuiz['question_count']; ?></strong> questions</span>
                        <span><strong><?php echo studentQuizFormatPoints($selectedQuiz['total_points']); ?></strong> total points</span>
                    </div>
                </div>

                <p class="quiz-schedule">
                    <?php if ($selectedQuiz['opens_at'] || $selectedQuiz['closes_at']): ?>
                        <?php echo $selectedQuiz['opens_at'] ? esc(date('d M Y H:i', strtotime($selectedQuiz['opens_at']))) : 'Open'; ?>
                        –
                        <?php echo $selectedQuiz['closes_at'] ? esc(date('d M Y H:i', strtotime($selectedQuiz['closes_at']))) : 'No deadline'; ?>
                    <?php else: ?>
                        Available anytime while published
                    <?php endif; ?>
                </p>

                <?php if ($selectedQuiz['state'] === 'completed' && $selectedQuizAttempt): ?>
                    <?php if (empty($selectedQuiz['answers_released_at'])): ?>
                        <div class="quiz-submitted-only">
                            <strong>Answer submitted.</strong>
                        </div>
                    <?php else: ?>
                        <?php if ($selectedQuizAttempt['attempt_status'] === 'Graded'): ?>
                            <?php
                            $attemptScore = (float) $selectedQuizAttempt['attempt_score'];
                            $attemptMax = (float) $selectedQuizAttempt['attempt_max_score'];
                            $attemptPercent = $attemptMax > 0 ? round($attemptScore / $attemptMax * 100) : 0;
                            ?>
                            <div class="quiz-result-summary">
                                <div>
                                    <span>Your score</span>
                                    <strong><?php echo studentQuizFormatPoints($attemptScore); ?> <small>/ <?php echo studentQuizFormatPoints($attemptMax); ?></small></strong>
                                </div>
                                <div>
                                    <span>Percentage</span>
                                    <strong><?php echo (int) $attemptPercent; ?>%</strong>
                                </div>
                                <div>
                                    <span>Submitted</span>
                                    <strong class="quiz-result-date"><?php echo esc(date('d M Y H:i', strtotime($selectedQuizAttempt['attempt_submitted_at']))); ?></strong>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="quiz-review-status">
                                <strong>Written answers are awaiting teacher review.</strong>
                                <p>Your objective answers and released reference answers are available below.</p>
                            </div>
                        <?php endif; ?>

                        <?php if ($selectedQuizGrade): ?>
                        <div class="quiz-review-list">
                            <?php $questionNumber = 0; foreach ($selectedQuizQuestions as $questionId => $question): ?>
                                <?php
                                $questionNumber++;
                                $result = isset($selectedQuizGrade['results'][$questionId])
                                        ? $selectedQuizGrade['results'][$questionId]
                                        : array('is_written' => false, 'is_correct' => false, 'selected' => array(), 'correct' => array(), 'awarded' => 0);
                                $isWrittenQuestion = !empty($result['is_written']);
                                $selectedIds = array_map('intval', $result['selected']);
                                $reviewClass = $isWrittenQuestion ? 'written' : ($result['is_correct'] ? 'correct' : 'incorrect');
                                $writtenAnswer = isset($selectedQuizTextAnswers[$questionId])
                                        ? $selectedQuizTextAnswers[$questionId]
                                        : array('answer_text' => '', 'awarded_points' => null);
                                $typeLabel = $isWrittenQuestion
                                        ? 'Written answer'
                                        : ($question['type'] === 'Multiple' ? 'Multiple choice' : 'Single choice');
                                ?>
                                <article class="quiz-question quiz-review-question <?php echo $reviewClass; ?>">
                                    <div class="quiz-question-head">
                                        <span>Question <?php echo $questionNumber; ?></span>
                                        <span class="quiz-type-badge"><?php echo esc($typeLabel); ?></span>
                                        <strong>
                                            <?php if ($isWrittenQuestion): ?>
                                                <?php if ($writtenAnswer['awarded_points'] !== null): ?>
                                                    <?php echo studentQuizFormatPoints($writtenAnswer['awarded_points']); ?> / <?php echo studentQuizFormatPoints($question['points']); ?> pts
                                                <?php else: ?>
                                                    Awaiting review
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <?php echo studentQuizFormatPoints($result['awarded']); ?> / <?php echo studentQuizFormatPoints($question['points']); ?> pts
                                            <?php endif; ?>
                                        </strong>
                                    </div>
                                    <h3><?php echo esc($question['text']); ?></h3>
                                    <?php if (count($question['images']) > 0): ?>
                                        <div class="quiz-question-images">
                                            <?php foreach ($question['images'] as $image): ?>
                                                <a href="quiz_question_image.php?id=<?php echo (int) $image['id']; ?>" target="_blank" rel="noopener">
                                                    <img src="quiz_question_image.php?id=<?php echo (int) $image['id']; ?>" alt="Question image">
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($isWrittenQuestion): ?>
                                        <div class="quiz-written-review">
                                            <span>Your answer</span>
                                            <div class="quiz-written-answer">
                                                <?php echo nl2br(htmlspecialchars($writtenAnswer['answer_text'] !== '' ? $writtenAnswer['answer_text'] : 'No answer provided.')); ?>
                                            </div>
                                        </div>
                                        <?php if (!empty($question['explanation'])): ?>
                                            <div class="quiz-explanation">
                                                <strong>Reference answer / Explanation:</strong>
                                                <?php echo nl2br(htmlspecialchars($question['explanation'])); ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="quiz-review-options">
                                            <?php foreach ($question['options'] as $option): ?>
                                                <?php
                                                $isSelected = in_array((int) $option['id'], $selectedIds, true);
                                                $isCorrectOption = !empty($option['is_correct']);
                                                $optionClasses = array('quiz-review-option');
                                                if ($isSelected) $optionClasses[] = 'selected';
                                                if ($isCorrectOption) $optionClasses[] = 'correct';
                                                if ($isSelected && !$isCorrectOption) $optionClasses[] = 'wrong';
                                                ?>
                                                <div class="<?php echo implode(' ', $optionClasses); ?>">
                                                    <span class="quiz-review-marker">
                                                        <?php echo $isSelected ? ($isCorrectOption ? '✓' : '×') : ($isCorrectOption ? '✓' : ''); ?>
                                                    </span>
                                                    <span class="quiz-review-text"><?php echo esc($option['text']); ?></span>
                                                    <span class="quiz-review-tag">
                                                        <?php
                                                        if ($isSelected && $isCorrectOption) {
                                                            echo 'Your answer · Correct';
                                                        } elseif ($isSelected) {
                                                            echo 'Your answer';
                                                        } elseif ($isCorrectOption) {
                                                            echo 'Correct answer';
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php if (!empty($question['explanation'])): ?>
                                            <div class="quiz-explanation">
                                                <strong>Explanation:</strong>
                                                <?php echo htmlspecialchars($question['explanation']); ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php elseif ($selectedQuiz['state'] === 'available'): ?>
                    <p class="quiz-instructions">
                        Answer every question, then submit once. Choice answers are graded automatically; written answers are reviewed by your teacher. Answers cannot be changed after submission.
                    </p>
                    <form method="post"
                          id="quizAttemptForm"
                          class="quiz-attempt-form"
                          action="student_courses.php?course_id=<?php echo $courseID; ?>&amp;quiz_id=<?php echo (int) $selectedQuiz['id']; ?>">
                        <input type="hidden" name="csrf" value="<?php echo esc(csrf_token()); ?>">
                        <input type="hidden" name="submitQuiz" value="1">
                        <input type="hidden" name="quiz_id" value="<?php echo (int) $selectedQuiz['id']; ?>">

                        <?php $questionNumber = 0; foreach ($selectedQuizQuestions as $questionId => $question): ?>
                            <?php
                            $questionNumber++;
                            $selectedIds = isset($selectedQuizSelected[$questionId])
                                    ? array_map('intval', $selectedQuizSelected[$questionId])
                                    : array();
                            $isWrittenQuestion = $question['type'] === 'Written';
                            $inputType = $question['type'] === 'Multiple' ? 'checkbox' : 'radio';
                            $inputName = $question['type'] === 'Multiple'
                                    ? 'answers[' . $questionId . '][]'
                                    : 'answers[' . $questionId . ']';
                            $typeLabel = $isWrittenQuestion
                                    ? 'Written answer'
                                    : ($question['type'] === 'Multiple' ? 'Select all that apply' : 'Choose one');
                            $writtenValue = isset($selectedQuizTextAnswers[$questionId]['answer_text'])
                                    ? $selectedQuizTextAnswers[$questionId]['answer_text']
                                    : '';
                            ?>
                            <article class="quiz-question" data-question-id="<?php echo (int) $questionId; ?>" data-question-type="<?php echo esc($question['type']); ?>">
                                <div class="quiz-question-head">
                                    <span>Question <?php echo $questionNumber; ?></span>
                                    <span class="quiz-type-badge"><?php echo esc($typeLabel); ?></span>
                                    <strong><?php echo studentQuizFormatPoints($question['points']); ?> pts</strong>
                                </div>
                                <h3><?php echo esc($question['text']); ?></h3>
                                <?php if (count($question['images']) > 0): ?>
                                    <div class="quiz-question-images">
                                        <?php foreach ($question['images'] as $image): ?>
                                            <a href="quiz_question_image.php?id=<?php echo (int) $image['id']; ?>" target="_blank" rel="noopener">
                                                <img src="quiz_question_image.php?id=<?php echo (int) $image['id']; ?>" alt="Question image">
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($isWrittenQuestion): ?>
                                    <label class="quiz-written-field">
                                        <span>Your answer</span>
                                        <textarea name="written_answers[<?php echo (int) $questionId; ?>]"
                                                  rows="5"
                                                  maxlength="5000"
                                                  placeholder="Type your answer here"><?php echo esc($writtenValue); ?></textarea>
                                    </label>
                                <?php else: ?>
                                    <div class="quiz-options">
                                        <?php foreach ($question['options'] as $option): ?>
                                            <?php $isSelected = in_array((int) $option['id'], $selectedIds, true); ?>
                                            <label class="quiz-option">
                                                <input type="<?php echo $inputType; ?>"
                                                       name="<?php echo esc($inputName); ?>"
                                                       value="<?php echo (int) $option['id']; ?>"
                                                       <?php echo $isSelected ? 'checked' : ''; ?>>
                                                <span><?php echo esc($option['text']); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>

                        <p class="quiz-form-error" id="quizFormError" role="alert" hidden>
                            Please answer every question before submitting.
                        </p>
                        <div class="quiz-submit-row">
                            <button type="submit" class="button">Submit Quiz</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="quiz-unavailable">
                        <?php if ($selectedQuiz['state'] === 'upcoming'): ?>
                            <strong>This quiz has not opened yet.</strong>
                            <p>It opens on <?php echo $selectedQuiz['opens_at'] ? esc(date('d M Y H:i', strtotime($selectedQuiz['opens_at']))) : 'a later date'; ?>.</p>
                        <?php else: ?>
                            <strong>This quiz is closed.</strong>
                            <p>New submissions are no longer accepted.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <section class="panel" id="quizzes">
                <h2>Quizzes</h2>
                <?php if (count($quizzes) === 0): ?>
                    <p class="muted">No quizzes have been published for this course yet.</p>
                <?php else: ?>
                    <div class="quiz-list">
                        <?php foreach ($quizzes as $quiz): ?>
                            <?php
                            $quizStateLabels = array(
                                'completed' => 'Completed',
                                'available' => 'Open',
                                'upcoming' => 'Upcoming',
                                'closed' => 'Closed',
                            );
                            $quizStateLabel = isset($quizStateLabels[$quiz['state']]) ? $quizStateLabels[$quiz['state']] : 'Quiz';
                            ?>
                            <article class="quiz-summary-card">
                                <div class="quiz-summary-top">
                                    <span class="quiz-state quiz-state-<?php echo esc($quiz['state']); ?>"><?php echo esc($quizStateLabel); ?></span>
                                    <span class="quiz-summary-count"><?php echo (int) $quiz['question_count']; ?> questions</span>
                                </div>
                                <h3><?php echo esc($quiz['title']); ?></h3>
                                <?php if (!empty($quiz['description'])): ?>
                                    <p><?php echo esc($quiz['description']); ?></p>
                                <?php endif; ?>
                                <div class="quiz-summary-meta">
                                    <span><?php echo studentQuizFormatPoints($quiz['total_points']); ?> pts</span>
                                    <?php if ($quiz['opens_at'] || $quiz['closes_at']): ?>
                                        <span>
                                            <?php echo $quiz['opens_at'] ? esc(date('d M Y H:i', strtotime($quiz['opens_at']))) : 'Open'; ?>
                                            –
                                            <?php echo $quiz['closes_at'] ? esc(date('d M Y H:i', strtotime($quiz['closes_at']))) : 'No deadline'; ?>
                                        </span>
                                    <?php else: ?>
                                        <span>No schedule set</span>
                                    <?php endif; ?>
                                </div>
                                <div class="quiz-summary-actions">
                                    <?php if ($quiz['state'] === 'completed'): ?>
                                        <?php if (empty($quiz['answers_released_at'])): ?>
                                            <span class="quiz-answer-note pending">Submitted</span>
                                            <a class="button" href="student_courses.php?course_id=<?php echo $courseID; ?>&amp;quiz_id=<?php echo (int) $quiz['id']; ?>">View Submission</a>
                                        <?php else: ?>
                                            <?php if ($quiz['attempt_status'] === 'Graded'): ?>
                                                <span class="quiz-score-pill">Score <?php echo studentQuizFormatPoints($quiz['attempt_score']); ?> / <?php echo studentQuizFormatPoints($quiz['attempt_max_score']); ?></span>
                                            <?php else: ?>
                                                <span class="quiz-answer-note pending">Awaiting teacher review</span>
                                            <?php endif; ?>
                                            <span class="quiz-answer-note released">Answers available</span>
                                            <a class="button" href="student_courses.php?course_id=<?php echo $courseID; ?>&amp;quiz_id=<?php echo (int) $quiz['id']; ?>">View Answers</a>
                                        <?php endif; ?>
                                    <?php elseif ($quiz['state'] === 'available'): ?>
                                        <a class="button" href="student_courses.php?course_id=<?php echo $courseID; ?>&amp;quiz_id=<?php echo (int) $quiz['id']; ?>">Start Quiz</a>
                                    <?php elseif ($quiz['state'] === 'upcoming'): ?>
                                        <span class="quiz-unavailable-pill">Opens later</span>
                                    <?php else: ?>
                                        <span class="quiz-unavailable-pill">Closed</span>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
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
                            <input type="hidden" name="csrf" value="<?php echo esc(csrf_token()); ?>">
                            <input type="hidden" name="homework_id" value="<?php echo (int)$hw['id']; ?>">
                            <label for="answer_<?php echo (int)$hw['id']; ?>">Upload completed homework (max <?php echo htmlspecialchars(teamboxUploadProfile('standard')['max_label'], ENT_QUOTES, 'UTF-8'); ?>)</label>
                            <input id="answer_<?php echo (int)$hw['id']; ?>" type="file" name="answer" required accept="<?php echo htmlspecialchars(teamboxUploadAccept('standard'), ENT_QUOTES, 'UTF-8'); ?>">
                            <label for="comment_<?php echo (int)$hw['id']; ?>">Comment (optional)</label>
                            <textarea id="comment_<?php echo (int)$hw['id']; ?>" name="comment" maxlength="2000" placeholder="Message to teacher"></textarea>
                            <button type="submit"><?php echo $submitted ? 'Replace Submission' : 'Submit Homework'; ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>
    <?php endif; ?>
</main>
<script>
    (function () {
        var form = document.getElementById('quizAttemptForm');
        var error = document.getElementById('quizFormError');
        if (!form) return;

        form.addEventListener('submit', function (event) {
            var firstMissing = null;
            form.querySelectorAll('.quiz-question').forEach(function (question) {
                var isWritten = question.getAttribute('data-question-type') === 'Written';
                var answer = question.querySelector('textarea[name^="written_answers"]');
                var answered = isWritten
                    ? !!(answer && answer.value.trim() !== '')
                    : !!question.querySelector('input:checked');
                if (!answered && !firstMissing) {
                    firstMissing = question;
                }
            });
            if (firstMissing) {
                event.preventDefault();
                if (error) error.hidden = false;
                firstMissing.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            if (error) error.hidden = true;
        });
    })();
</script>

    <script src="assets/js/student_shell.js?v=<?= filemtime('assets/js/student_shell.js') ?>"></script>
</body>
</html>

