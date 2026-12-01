CREATE TABLE IF NOT EXISTS `peer_assessment_scores` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `project_id` int(11) NOT NULL,
    `group_id` int(11) NOT NULL,
    `reviewer_student_id` int(11) NOT NULL,
    `reviewee_student_id` int(11) NOT NULL,
    `task_completion` decimal(4,1) NOT NULL,
    `work_quality` decimal(4,1) NOT NULL,
    `team_contribution` decimal(4,1) NOT NULL,
    `communication_collaboration` decimal(4,1) NOT NULL,
    `submitted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `peer_project_reviewer_reviewee` (`project_id`, `reviewer_student_id`, `reviewee_student_id`),
    KEY `peer_group_reviewee` (`group_id`, `reviewee_student_id`),
    KEY `peer_group_reviewer` (`group_id`, `reviewer_student_id`),
    CONSTRAINT `chk_peer_task_completion_integer_1_10`
        CHECK (`task_completion` BETWEEN 1 AND 10 AND `task_completion` = ROUND(`task_completion`, 0)),
    CONSTRAINT `chk_peer_work_quality_integer_1_10`
        CHECK (`work_quality` BETWEEN 1 AND 10 AND `work_quality` = ROUND(`work_quality`, 0)),
    CONSTRAINT `chk_peer_team_contribution_integer_1_10`
        CHECK (`team_contribution` BETWEEN 1 AND 10 AND `team_contribution` = ROUND(`team_contribution`, 0)),
    CONSTRAINT `chk_peer_communication_collaboration_integer_1_10`
        CHECK (`communication_collaboration` BETWEEN 1 AND 10 AND `communication_collaboration` = ROUND(`communication_collaboration`, 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
