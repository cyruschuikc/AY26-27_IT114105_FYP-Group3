<?php
$active = 'assessments';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];
$teacherId = 0;
$stmt = mysqli_prepare($conn, "SELECT id FROM `teachers` WHERE user_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$teacher = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if ($teacher) {
    $teacherId = (int) $teacher['id'];
}

if ($teacherId <= 0) {
    header('Location: login.php');
    exit;
}

$dimensions = array(
    'task_completion' => 'Task Completion',
    'work_quality' => 'Work Quality',
    'team_contribution' => 'Team Contribution',
    'communication_collaboration' => 'Communication & Collaboration',
);

$projects = array();
$stmt = mysqli_prepare($conn, "
    SELECT p.id, p.name, c.code AS course_code, c.name AS course_name
    FROM `projects` p
    LEFT JOIN `courses` c ON c.id = p.course_id
    WHERE p.supervisor_id = ?
      AND p.status = 'Completed'
      AND p.progress = 100
      AND EXISTS (
          SELECT 1
          FROM `milestones` m
          WHERE m.project_id = p.id
      )
      AND NOT EXISTS (
          SELECT 1
          FROM `milestones` m
          WHERE m.project_id = p.id
            AND m.status <> 'Completed'
      )
    ORDER BY p.name, p.id
");
mysqli_stmt_bind_param($stmt, "i", $teacherId);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($rs)) {
    $projects[(int) $row['id']] = $row;
}
mysqli_stmt_close($stmt);

$requestedProjectId = isset($_REQUEST['project_id']) ? (int) $_REQUEST['project_id'] : 0;
$projectId = isset($projects[$requestedProjectId]) ? $requestedProjectId : 0;
if ($projectId === 0 && count($projects) > 0) {
    $firstProject = reset($projects);
    $projectId = (int) $firstProject['id'];
}

$groups = array();
if ($projectId > 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT g.id, g.name, g.leader_id,
               (SELECT COUNT(*) FROM `group_members` gm WHERE gm.group_id = g.id) AS member_count
        FROM `groups` g
        WHERE g.project_id = ?
        ORDER BY g.name, g.id
    ");
    mysqli_stmt_bind_param($stmt, "i", $projectId);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $groups[(int) $row['id']] = $row;
    }
    mysqli_stmt_close($stmt);
}

$requestedGroupId = isset($_REQUEST['team_id']) ? (int) $_REQUEST['team_id'] : 0;
$groupId = isset($groups[$requestedGroupId]) ? $requestedGroupId : 0;
if ($groupId === 0 && count($groups) > 0) {
    $firstGroup = reset($groups);
    $groupId = (int) $firstGroup['id'];
}

$members = array();
if ($groupId > 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            gm.student_id,
            gm.role,
            u.username AS name,
            s.student_number,
            cl.class_code
        FROM `group_members` gm
        INNER JOIN `students` s ON s.id = gm.student_id
        INNER JOIN `users` u ON u.id = s.user_id
        LEFT JOIN `classes` cl ON cl.id = s.class_id
        WHERE gm.group_id = ?
        ORDER BY (gm.role = 'leader') DESC, u.username
    ");
    mysqli_stmt_bind_param($stmt, "i", $groupId);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $row['student_id'] = (int) $row['student_id'];
        $members[$row['student_id']] = $row;
    }
    mysqli_stmt_close($stmt);
}

$peerSummary = array();
$peerReviews = array();
if ($groupId > 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            reviewee_student_id,
            COUNT(*) AS review_count,
            AVG(task_completion) AS task_completion,
            AVG(work_quality) AS work_quality,
            AVG(team_contribution) AS team_contribution,
            AVG(communication_collaboration) AS communication_collaboration,
            MAX(updated_at) AS last_submitted
        FROM `peer_assessment_scores`
        WHERE project_id = ?
          AND group_id = ?
          AND reviewer_student_id <> reviewee_student_id
        GROUP BY reviewee_student_id
    ");
    mysqli_stmt_bind_param($stmt, "ii", $projectId, $groupId);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $peerSummary[(int) $row['reviewee_student_id']] = $row;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "
        SELECT
            pr.reviewee_student_id,
            pr.reviewer_student_id,
            reviewer.username AS reviewer_name,
            pr.task_completion,
            pr.work_quality,
            pr.team_contribution,
            pr.communication_collaboration,
            pr.updated_at
        FROM `peer_assessment_scores` pr
        INNER JOIN `students` reviewer_student ON reviewer_student.id = pr.reviewer_student_id
        INNER JOIN `users` reviewer ON reviewer.id = reviewer_student.user_id
        WHERE pr.project_id = ?
          AND pr.group_id = ?
          AND pr.reviewer_student_id <> pr.reviewee_student_id
        ORDER BY pr.reviewee_student_id, reviewer.username
    ");
    mysqli_stmt_bind_param($stmt, "ii", $projectId, $groupId);
    mysqli_stmt_execute($stmt);
    $rs = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($rs)) {
        $peerReviews[(int) $row['reviewee_student_id']][] = $row;
    }
    mysqli_stmt_close($stmt);
}

$peerSubmitCount = 0;
foreach ($peerReviews as $reviews) {
    $peerSubmitCount += count($reviews);
}
$studentsWithPeerReviews = count(array_intersect_key($peerSummary, $members));

$selectedProjectName = $projectId > 0 ? $projects[$projectId]['name'] : '';
$selectedGroupName = $groupId > 0 ? $groups[$groupId]['name'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assessments | TeamBox</title>
    <link rel="stylesheet" href="teacher.css?v=<?= filemtime('teacher.css') ?>">
    <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime('assets/css/theme.css') ?>">
    <link rel="stylesheet" href="assets/css/soft-glass.css?v=<?= filemtime('assets/css/soft-glass.css') ?>">
    <link rel="stylesheet" href="assets/css/teacher_assessments.css?v=<?= filemtime('assets/css/teacher_assessments.css') ?>">
    <link rel="stylesheet" href="teacher_ui.css?v=<?= filemtime('teacher_ui.css') ?>">
</head>
<body class="sg-teacher">

<?php include 'teacher_nav.php'; ?>

<main class="main">
    <div class="content assessment-page">
        <div class="assessment-heading">
            <div>
                <div class="assessment-breadcrumb">Teaching / Assessments</div>
                <h1>Assessments</h1>
                <p class="subtitle">Review anonymous peer feedback by dimension. Rankings and weighted totals are not calculated.</p>
            </div>
            <span class="assessment-scale">Each dimension: 1–10</span>
        </div>

        <?php if (count($projects) === 0): ?>
            <div class="assessment-empty">
                <strong>No assessments available</strong>
                <span>Assessments appear after every milestone in a project is marked Completed.</span>
            </div>
        <?php else: ?>
            <form method="get" class="assessment-project-picker">
                <label for="assessmentProject">Project</label>
                <select id="assessmentProject" name="project_id" onchange="this.form.submit()">
                    <?php foreach ($projects as $id => $project): ?>
                        <option value="<?= $id ?>" <?= $id === $projectId ? 'selected' : '' ?>>
                            <?= htmlspecialchars($project['name'] . ($project['course_code'] ? ' · ' . $project['course_code'] : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if (count($groups) === 0): ?>
                <div class="assessment-empty">
                    <strong>No teams in this project</strong>
                    <span>Scoring becomes available after teams have been formed.</span>
                </div>
            <?php else: ?>
                <div class="assessment-summary">
                    <div>
                        <span class="assessment-summary-label">Project</span>
                        <strong><?= htmlspecialchars($selectedProjectName) ?></strong>
                    </div>
                    <div>
                        <span class="assessment-summary-label">Selected team</span>
                        <strong><?= htmlspecialchars($selectedGroupName) ?></strong>
                    </div>
                    <div>
                        <span class="assessment-summary-label">Peer responses</span>
                        <strong><?= $peerSubmitCount ?></strong>
                    </div>
                    <div>
                        <span class="assessment-summary-label">Students reviewed</span>
                        <strong><?= $studentsWithPeerReviews ?> / <?= count($members) ?></strong>
                    </div>
                </div>

                <nav class="assessment-team-tabs" aria-label="Teams">
                    <?php foreach ($groups as $id => $group): ?>
                        <a href="teacher_assessments.php?project_id=<?= $projectId ?>&team_id=<?= $id ?>"
                           class="<?= $id === $groupId ? 'active' : '' ?>">
                            <span><?= htmlspecialchars($group['name']) ?></span>
                            <small><?= (int) $group['member_count'] ?> members</small>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <?php if (count($members) === 0): ?>
                    <div class="assessment-empty">
                        <strong>This team has no members</strong>
                        <span>There are no students available for scoring.</span>
                    </div>
                <?php else: ?>
                    <div class="assessment-score-form">
                        <div class="assessment-student-list">
                            <?php foreach ($members as $memberId => $member): ?>
                                <?php
                                $summary = isset($peerSummary[$memberId]) ? $peerSummary[$memberId] : null;
                                $reviews = isset($peerReviews[$memberId]) ? $peerReviews[$memberId] : array();
                                ?>
                                <article class="assessment-student">
                                    <header class="assessment-student-head">
                                        <div>
                                            <h2>
                                                <?= htmlspecialchars($member['name']) ?>
                                                <?php if ($member['role'] === 'leader'): ?>
                                                    <span class="assessment-role">Leader</span>
                                                <?php endif; ?>
                                            </h2>
                                            <p>
                                                <?= htmlspecialchars($member['student_number']) ?>
                                                <?php if (!empty($member['class_code'])): ?>
                                                    · <?= htmlspecialchars($member['class_code']) ?>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <span class="assessment-response-count">
                                            <?= count($reviews) ?> peer response<?= count($reviews) === 1 ? '' : 's' ?>
                                        </span>
                                    </header>

                                    <div class="assessment-score-grid">
                                        <?php foreach ($dimensions as $key => $label): ?>
                                            <div class="assessment-score-field">
                                                <span class="assessment-dimension"><?= htmlspecialchars($label) ?></span>
                                                <span class="assessment-peer-value">
                                                    Peer
                                                    <strong>
                                                        <?= $summary && $summary[$key] !== null
                                                            ? number_format((float) $summary[$key], 1)
                                                            : '—' ?>
                                                    </strong>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <details class="assessment-review-detail">
                                        <summary>
                                            View peer reviewers
                                            <?php if ($summary && !empty($summary['last_submitted'])): ?>
                                                <span>Updated <?= htmlspecialchars(timeAgo($summary['last_submitted'])) ?></span>
                                            <?php endif; ?>
                                        </summary>
                                        <?php if (count($reviews) === 0): ?>
                                            <p class="assessment-no-reviews">No peer reviews have been submitted for this student.</p>
                                        <?php else: ?>
                                            <div class="assessment-review-table-wrap">
                                                <table class="assessment-review-table">
                                                    <thead>
                                                        <tr>
                                                            <th>Reviewer</th>
                                                            <?php foreach ($dimensions as $label): ?>
                                                                <th><?= htmlspecialchars($label) ?></th>
                                                            <?php endforeach; ?>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($reviews as $review): ?>
                                                            <tr>
                                                                <td><?= htmlspecialchars($review['reviewer_name']) ?></td>
                                                                <?php foreach ($dimensions as $key => $label): ?>
                                                                    <td><?= (int) $review[$key] ?></td>
                                                                <?php endforeach; ?>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        <?php endif; ?>
                                    </details>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>

</body>
</html>
