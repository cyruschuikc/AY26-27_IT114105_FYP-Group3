START TRANSACTION;

UPDATE `milestones`
SET `status` = 'Completed',
    `progress` = 100
WHERE `project_id` = 1;

INSERT INTO `peer_assessment_scores`
    (`project_id`, `group_id`, `reviewer_student_id`, `reviewee_student_id`,
     `task_completion`, `work_quality`, `team_contribution`, `communication_collaboration`)
VALUES
    (1, 1, 182, 183, 8, 8, 9, 8),
    (1, 1, 182, 184, 7, 9, 8, 7),
    (1, 1, 182, 185, 9, 8, 9, 10),
    (1, 1, 183, 182, 8, 9, 8, 8),
    (1, 1, 183, 184, 6, 8, 7, 8),
    (1, 1, 183, 185, 8, 9, 8, 9),
    (1, 1, 184, 182, 9, 8, 9, 7),
    (1, 1, 184, 183, 7, 7, 8, 8),
    (1, 1, 184, 185, 8, 8, 9, 9),
    (1, 1, 185, 182, 10, 9, 8, 9),
    (1, 1, 185, 183, 8, 8, 8, 9),
    (1, 1, 185, 184, 7, 9, 9, 8),
    (1, 2, 186, 187, 8, 7, 8, 8),
    (1, 2, 186, 188, 7, 8, 7, 8),
    (1, 2, 187, 186, 8, 8, 8, 7)
ON DUPLICATE KEY UPDATE
    `task_completion` = VALUES(`task_completion`),
    `work_quality` = VALUES(`work_quality`),
    `team_contribution` = VALUES(`team_contribution`),
    `communication_collaboration` = VALUES(`communication_collaboration`),
    `updated_at` = CURRENT_TIMESTAMP;

COMMIT;
