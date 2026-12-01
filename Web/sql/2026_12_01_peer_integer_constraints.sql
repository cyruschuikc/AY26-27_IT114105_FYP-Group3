ALTER TABLE `peer_assessment_scores`
    MODIFY `task_completion` decimal(4,1) NOT NULL,
    MODIFY `work_quality` decimal(4,1) NOT NULL,
    MODIFY `team_contribution` decimal(4,1) NOT NULL,
    MODIFY `communication_collaboration` decimal(4,1) NOT NULL,
    ADD CONSTRAINT `chk_peer_task_completion_integer_1_10`
        CHECK (`task_completion` BETWEEN 1 AND 10 AND `task_completion` = ROUND(`task_completion`, 0)),
    ADD CONSTRAINT `chk_peer_work_quality_integer_1_10`
        CHECK (`work_quality` BETWEEN 1 AND 10 AND `work_quality` = ROUND(`work_quality`, 0)),
    ADD CONSTRAINT `chk_peer_team_contribution_integer_1_10`
        CHECK (`team_contribution` BETWEEN 1 AND 10 AND `team_contribution` = ROUND(`team_contribution`, 0)),
    ADD CONSTRAINT `chk_peer_communication_collaboration_integer_1_10`
        CHECK (`communication_collaboration` BETWEEN 1 AND 10 AND `communication_collaboration` = ROUND(`communication_collaboration`, 0));
