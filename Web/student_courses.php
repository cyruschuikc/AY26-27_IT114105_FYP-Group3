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

        /* Course quizzes */
        .quiz-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
            gap: 14px;
        }
        .quiz-summary-card {
            display: flex;
            min-width: 0;
            flex-direction: column;
            padding: 17px;
            border: 1px solid #e3e6ee;
            border-radius: 13px;
            background: #fbfcff;
        }
        .quiz-summary-top,
        .quiz-summary-actions,
        .quiz-question-head,
        .quiz-view-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .quiz-state {
            display: inline-flex;
            padding: 4px 9px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
        }
        .quiz-state-available {
            color: #176b2c;
            background: #e2f5e6;
        }
        .quiz-state-upcoming {
            color: #85570c;
            background: #fff0d2;
        }
        .quiz-state-closed {
            color: #666;
            background: #eceef2;
        }
        .quiz-state-completed {
            color: #315c96;
            background: #e7effa;
        }
        .quiz-summary-count {
            color: #777;
            font-size: 11px;
        }
        .quiz-summary-card h3 {
            margin: 13px 0 6px;
            color: #202124;
            font-size: 16px;
            line-height: 1.4;
        }
        .quiz-summary-card > p {
            margin: 0;
            color: #666;
            font-size: 12.5px;
            line-height: 1.55;
        }
        .quiz-summary-meta {
            display: flex;
            flex-direction: column;
            gap: 4px;
            margin-top: 12px;
            color: #777;
            font-size: 11.5px;
        }
        .quiz-summary-actions {
            justify-content: flex-start;
            flex-wrap: wrap;
            margin-top: auto;
            padding-top: 15px;
        }
        .quiz-score-pill,
        .quiz-unavailable-pill {
            display: inline-flex;
            padding: 7px 10px;
            border-radius: 999px;
            background: #eef1f6;
            color: #5f6673;
            font-size: 11px;
            font-weight: 700;
        }
        .quiz-answer-note {
            display: inline-flex;
            padding: 7px 10px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 700;
        }
        .quiz-answer-note.pending {
            background: #fff0d2;
            color: #85570c;
        }
        .quiz-answer-note.released {
            background: #e2f5e6;
            color: #176b2c;
        }
        .quiz-view-panel {
            padding-top: 20px;
        }
        .quiz-back-link {
            margin-bottom: 14px;
            font-size: 13px;
            text-decoration: none;
        }
        .quiz-view-head {
            align-items: flex-start;
        }
        .quiz-view-head > div:first-child {
            min-width: 0;
            flex: 1;
        }
        .quiz-view-head h2 {
            margin: 12px 0 6px;
            font-size: 25px;
        }
        .quiz-view-head p {
            margin: 0;
            color: #666;
            line-height: 1.6;
        }
        .quiz-view-meta {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 8px;
            flex: 0 0 auto;
        }
        .quiz-view-meta span {
            padding: 8px 11px;
            border-radius: 999px;
            background: #f3f5f9;
            color: #6a7280;
            font-size: 11.5px;
            white-space: nowrap;
        }
        .quiz-view-meta strong {
            color: #202124;
        }
        .quiz-schedule {
            padding: 11px 13px;
            margin: 15px 0 20px;
            border-radius: 9px;
            background: #f5f7fa;
            color: #5f6673;
            font-size: 12.5px;
        }
        .quiz-instructions {
            padding: 12px 14px;
            margin: 0 0 18px;
            border-left: 4px solid #8961bb;
            border-radius: 7px;
            background: #f5f0fb;
            color: #53436d;
            font-size: 13px;
            line-height: 1.55;
        }
        .quiz-attempt-form,
        .quiz-review-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .quiz-question {
            padding: 18px;
            border: 1px solid #e1e4eb;
            border-radius: 12px;
            background: #fff;
        }
        .quiz-question-head {
            justify-content: flex-start;
            flex-wrap: wrap;
            color: #777;
            font-size: 11.5px;
            font-weight: 700;
        }
        .quiz-question-head strong {
            margin-left: auto;
            color: #424958;
        }
        .quiz-type-badge {
            padding: 3px 8px;
            border-radius: 999px;
            background: #f0edf8;
            color: #6d4d98;
            font-size: 10.5px;
            font-weight: 600;
        }
        .quiz-question h3 {
            margin: 11px 0 14px;
            color: #202124;
            font-size: 16px;
            line-height: 1.5;
        }
        .quiz-question-images {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 0 0 15px;
        }
        .quiz-question-images a {
            display: block;
            width: min(240px, 100%);
            overflow: hidden;
            border: 1px solid #dfe3eb;
            border-radius: 10px;
            background: #f5f7fa;
        }
        .quiz-question-images img {
            display: block;
            width: 100%;
            max-height: 220px;
            object-fit: contain;
        }
        .quiz-written-field {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }
        .quiz-written-field > span,
        .quiz-written-review > span {
            color: #555d6d;
            font-size: 11.5px;
            font-weight: 700;
        }
        .quiz-written-field textarea {
            width: 100%;
            min-height: 120px;
            padding: 11px 12px;
            border: 1px solid #d9dde6;
            border-radius: 9px;
            background: #fbfcfe;
            color: #30333a;
            font: inherit;
            font-size: 13px;
            line-height: 1.55;
            resize: vertical;
        }
        .quiz-written-field textarea:focus {
            border-color: #8961bb;
            outline: none;
            box-shadow: 0 0 0 3px rgba(137, 97, 187, .12);
        }
        .quiz-options {
            display: grid;
            gap: 8px;
        }
        .quiz-option {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 11px 12px;
            border: 1px solid #dde1e8;
            border-radius: 9px;
            background: #fbfcfe;
            color: #30333a;
            font-size: 13px;
            line-height: 1.45;
            cursor: pointer;
        }
        .quiz-option:hover {
            border-color: #b9a5d6;
            background: #faf7fe;
        }
        .quiz-option input {
            width: 17px;
            height: 17px;
            margin: 1px 0 0;
            flex: 0 0 auto;
            accent-color: #8961bb;
        }
        .quiz-option:has(input:checked) {
            border-color: #8961bb;
            background: #f4effb;
        }
        .quiz-form-error {
            margin: 0;
            padding: 11px 13px;
            border-radius: 8px;
            background: #ffebee;
            color: #a21b1b;
            font-size: 12.5px;
        }
        .quiz-submit-row {
            display: flex;
            justify-content: flex-end;
        }
        .quiz-result-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin: 0 0 20px;
        }
        .quiz-result-summary > div {
            padding: 15px;
            border-radius: 11px;
            background: #f3f5f9;
        }
        .quiz-result-summary span {
            display: block;
            color: #777;
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
        }
        .quiz-result-summary strong {
            display: block;
            margin-top: 6px;
            color: #202124;
            font-size: 22px;
        }
        .quiz-result-summary strong small {
            color: #777;
            font-size: 13px;
        }
        .quiz-result-summary .quiz-result-date {
            font-size: 13px;
            line-height: 1.4;
        }
        .quiz-review-question.correct {
            border-left: 5px solid #2e9d4d;
        }
        .quiz-review-question.incorrect {
            border-left: 5px solid #d32f2f;
        }
        .quiz-review-question.written {
            border-left: 5px solid #8961bb;
        }
        .quiz-written-review {
            margin-bottom: 12px;
        }
        .quiz-written-answer {
            padding: 12px 13px;
            margin-top: 7px;
            border: 1px solid #dfe3eb;
            border-radius: 8px;
            background: #fbfcfe;
            color: #30333a;
            font-size: 13px;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        .quiz-review-options {
            display: grid;
            gap: 8px;
        }
        .quiz-review-option {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            padding: 10px 11px;
            border: 1px solid #e1e4eb;
            border-radius: 8px;
            background: #fbfcfe;
            color: #505663;
            font-size: 12.5px;
            line-height: 1.45;
        }
        .quiz-review-option.correct {
            border-color: #b9dfc3;
            background: #f0f9f2;
            color: #1d6430;
        }
        .quiz-review-option.selected.wrong {
            border-color: #f0b9b9;
            background: #fff2f2;
            color: #9d2525;
        }
        .quiz-review-marker {
            width: 17px;
            flex: 0 0 17px;
            font-weight: 700;
            text-align: center;
        }
        .quiz-review-text {
            min-width: 0;
            flex: 1;
        }
        .quiz-review-tag {
            flex: 0 0 auto;
            color: inherit;
            font-size: 10.5px;
            font-weight: 700;
            opacity: .8;
            white-space: nowrap;
        }
        .quiz-explanation {
            padding: 11px 12px;
            margin-top: 12px;
            border-radius: 8px;
            background: #f5f7fa;
            color: #5f6673;
            font-size: 12px;
            line-height: 1.55;
        }
        .quiz-unavailable {
            padding: 24px;
            border-radius: 12px;
            background: #f5f7fa;
            color: #555d6d;
            text-align: center;
        }
        .quiz-unavailable strong {
            display: block;
            margin-bottom: 5px;
            color: #30333a;
            font-size: 15px;
        }
        .quiz-unavailable p {
            margin: 0;
            font-size: 12.5px;
        }
        .quiz-answer-pending {
            padding: 20px;
            border: 1px dashed #d7c8ea;
            border-radius: 12px;
            background: #faf7fe;
            color: #6a577e;
            text-align: center;
        }
        .quiz-answer-pending strong {
            display: block;
            margin-bottom: 5px;
            color: #46345b;
            font-size: 15px;
        }
        .quiz-answer-pending p {
            margin: 0;
            font-size: 12.5px;
            line-height: 1.55;
        }
        .quiz-submitted-only {
            padding: 34px 24px;
            border: 1px solid #d9e3f3;
            border-radius: 14px;
            background: #f4f8fe;
            color: #315c96;
            text-align: center;
        }
        .quiz-submitted-only strong {
            font-size: 18px;
        }
        .quiz-review-status {
            padding: 16px 18px;
            margin-bottom: 18px;
            border-left: 4px solid #f0a33a;
            border-radius: 9px;
            background: #fff6e7;
            color: #755317;
        }
        .quiz-review-status strong {
            display: block;
            margin-bottom: 4px;
            color: #593d0d;
            font-size: 14px;
        }
        .quiz-review-status p {
            margin: 0;
            font-size: 12.5px;
        }
        @media (max-width: 700px) {
            .quiz-view-head {
                flex-direction: column;
            }
            .quiz-view-meta {
                justify-content: flex-start;
            }
            .quiz-result-summary {
                grid-template-columns: 1fr;
            }
            .quiz-review-tag {
                white-space: normal;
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

