START TRANSACTION;

-- Project states and team modes
INSERT INTO `projects`
    (`name`, `category`, `topic_mode`, `course_id`, `class_id`, `supervisor_id`,
     `period_start`, `period_end`, `status`, `progress`, `description`,
     `team_mode`, `team_deadline`, `allow_cross_class`, `default_max_members`,
     `leader_permissions`, `post_deadline_action`, `visibility`, `reminder_days`,
     `allow_extension`, `is_draft`)
SELECT
    'Smart Campus Service Platform', 'Assignment', 'Multi', 1, 5, 1,
    '2026-11-01', '2027-02-28', 'Recruiting', 0,
    'Draft project for random team formation and the no-milestone state.',
    'Random', '2026-12-15', 0, 4,
    '["invite","remove","rename","assign","submit"]', 'Lock', 'Course', 3, 1, 1
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `projects` WHERE `name` = 'Smart Campus Service Platform'
);
SET @draft_random_project = (
    SELECT `id` FROM `projects` WHERE `name` = 'Smart Campus Service Platform' ORDER BY `id` LIMIT 1
);

INSERT INTO `projects`
    (`name`, `category`, `topic_mode`, `course_id`, `class_id`, `supervisor_id`,
     `period_start`, `period_end`, `status`, `progress`, `description`,
     `team_mode`, `team_deadline`, `allow_cross_class`, `default_max_members`,
     `leader_permissions`, `post_deadline_action`, `visibility`, `reminder_days`,
     `allow_extension`, `is_draft`)
SELECT
    'Library Study Room Booking', 'Final Year Project', 'Fixed', 1, 2, 1,
    '2026-08-01', '2026-11-30', 'Completed', 100,
    'Completed project with teacher-assigned members and finished milestones.',
    'Teacher_Assigned', '2026-08-15', 0, 4,
    '["invite","remove","rename","assign","submit"]', 'Lock', 'Course', 3, 1, 0
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `projects` WHERE `name` = 'Library Study Room Booking'
);
SET @completed_project = (
    SELECT `id` FROM `projects` WHERE `name` = 'Library Study Room Booking' ORDER BY `id` LIMIT 1
);

INSERT INTO `projects`
    (`name`, `category`, `topic_mode`, `course_id`, `class_id`, `supervisor_id`,
     `period_start`, `period_end`, `status`, `progress`, `description`,
     `team_mode`, `team_deadline`, `allow_cross_class`, `default_max_members`,
     `leader_permissions`, `post_deadline_action`, `visibility`, `reminder_days`,
     `allow_extension`, `is_draft`)
SELECT
    'Student Wellness Companion', 'Assignment', 'Multi', 1, 3, 1,
    '2026-10-01', '2027-01-31', 'Voting', 20,
    'Project in the voting state with a team choosing its leader.',
    'Free', '2026-11-15', 0, 4,
    '["invite","remove","rename","assign","submit"]', 'Lock', 'Course', 3, 1, 0
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `projects` WHERE `name` = 'Student Wellness Companion'
);
SET @voting_project = (
    SELECT `id` FROM `projects` WHERE `name` = 'Student Wellness Companion' ORDER BY `id` LIMIT 1
);

INSERT INTO `projects`
    (`name`, `category`, `topic_mode`, `course_id`, `class_id`, `supervisor_id`,
     `period_start`, `period_end`, `status`, `progress`, `description`,
     `team_mode`, `team_deadline`, `allow_cross_class`, `default_max_members`,
     `leader_permissions`, `post_deadline_action`, `visibility`, `reminder_days`,
     `allow_extension`, `is_draft`)
SELECT
    'Campus Event Navigator', 'Assignment', 'Multi', 1, 3, 1,
    '2025-09-01', '2025-12-31', 'Archived', 100,
    'Archived project retained for historical-list coverage.',
    'Free', '2025-09-15', 0, 4,
    '["invite","rename","assign","submit"]', 'Lock', 'Course', 3, 0, 0
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `projects` WHERE `name` = 'Campus Event Navigator'
);

-- Completed project milestones
INSERT INTO `milestones` (`project_id`, `name`, `start_date`, `end_date`, `status`, `progress`)
SELECT @completed_project, 'Proposal and Planning', '2026-08-01', '2026-09-30', 'Completed', 100
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `milestones`
    WHERE `project_id` = @completed_project AND `name` = 'Proposal and Planning'
);
INSERT INTO `milestones` (`project_id`, `name`, `start_date`, `end_date`, `status`, `progress`)
SELECT @completed_project, 'Final Submission', '2026-10-01', '2026-11-30', 'Completed', 100
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `milestones`
    WHERE `project_id` = @completed_project AND `name` = 'Final Submission'
);
SET @completed_final_milestone = (
    SELECT `id` FROM `milestones`
    WHERE `project_id` = @completed_project AND `name` = 'Final Submission'
    ORDER BY `id` LIMIT 1
);

-- Open milestone state outside the completed assessment project
UPDATE `milestones`
SET `status` = 'In Progress',
    `progress` = 50
WHERE `id` = 97;

-- Groups covering Recruiting, Waiting_Send and Completed
INSERT INTO `groups`
    (`project_id`, `course_id`, `name`, `leader_id`, `creator_id`, `max_members`,
     `status`, `formed_at`)
SELECT 9, 1, 'Team 01', 274, 274, 4, 'Recruiting', NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `groups` WHERE `project_id` = 9 AND `name` = 'Team 01'
);
SET @recruiting_group = (
    SELECT `id` FROM `groups` WHERE `project_id` = 9 AND `name` = 'Team 01'
    ORDER BY `id` LIMIT 1
);

INSERT INTO `groups`
    (`project_id`, `course_id`, `name`, `leader_id`, `creator_id`, `max_members`,
     `status`, `formed_at`)
SELECT 9, 1, 'Team 02', 275, 275, 4, 'Waiting_Send', NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `groups` WHERE `project_id` = 9 AND `name` = 'Team 02'
);
SET @waiting_group = (
    SELECT `id` FROM `groups` WHERE `project_id` = 9 AND `name` = 'Team 02'
    ORDER BY `id` LIMIT 1
);

INSERT INTO `groups`
    (`project_id`, `course_id`, `name`, `leader_id`, `creator_id`, `max_members`,
     `status`, `formed_at`)
SELECT 9, 1, 'Team 03', 276, 276, 4, 'Completed', NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `groups` WHERE `project_id` = 9 AND `name` = 'Team 03'
);
SET @small_completed_group = (
    SELECT `id` FROM `groups` WHERE `project_id` = 9 AND `name` = 'Team 03'
    ORDER BY `id` LIMIT 1
);

INSERT INTO `groups`
    (`project_id`, `course_id`, `name`, `leader_id`, `creator_id`, `max_members`,
     `status`, `formed_at`)
SELECT @voting_project, 1, 'Team 01', 238, 238, 4, 'Voting', NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `groups` WHERE `project_id` = @voting_project AND `name` = 'Team 01'
);
SET @demo_voting_group = (
    SELECT `id` FROM `groups`
    WHERE `project_id` = @voting_project AND `name` = 'Team 01'
    ORDER BY `id` LIMIT 1
);

INSERT INTO `groups`
    (`project_id`, `course_id`, `name`, `leader_id`, `creator_id`, `max_members`,
     `status`, `formed_at`)
SELECT @completed_project, 1, 'Team 01', 218, 218, 4, 'Completed', NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `groups`
    WHERE `project_id` = @completed_project AND `name` = 'Team 01'
);
SET @teacher_assigned_group = (
    SELECT `id` FROM `groups`
    WHERE `project_id` = @completed_project AND `name` = 'Team 01'
    ORDER BY `id` LIMIT 1
);

-- Group memberships leave students 277, 221 and 241 ungrouped
INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`)
SELECT @recruiting_group, 274, 9, 1, 'leader' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_members` WHERE `group_id` = @recruiting_group AND `student_id` = 274
);
INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`)
SELECT @waiting_group, 275, 9, 1, 'leader' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_members` WHERE `group_id` = @waiting_group AND `student_id` = 275
);
INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`)
SELECT @small_completed_group, 276, 9, 1, 'leader' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_members` WHERE `group_id` = @small_completed_group AND `student_id` = 276
);

INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`)
SELECT @demo_voting_group, 238, @voting_project, 1, 'leader' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_members` WHERE `group_id` = @demo_voting_group AND `student_id` = 238
);
INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`)
SELECT @demo_voting_group, 239, @voting_project, 1, 'member' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_members` WHERE `group_id` = @demo_voting_group AND `student_id` = 239
);

INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`)
SELECT @teacher_assigned_group, 218, @completed_project, 1, 'leader' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_members` WHERE `group_id` = @teacher_assigned_group AND `student_id` = 218
);
INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`)
SELECT @teacher_assigned_group, 219, @completed_project, 1, 'member' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_members` WHERE `group_id` = @teacher_assigned_group AND `student_id` = 219
);
INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`)
SELECT @teacher_assigned_group, 220, @completed_project, 1, 'member' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_members` WHERE `group_id` = @teacher_assigned_group AND `student_id` = 220
);

-- Group approval states: Pending and Rejected in addition to existing Accepted rows
INSERT INTO `group_requests`
    (`group_name`, `project_id`, `submitted_by`, `status`, `review_note`, `submitted_at`)
SELECT 'Team 01', 9, 274, 'Pending', NULL, NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_requests`
    WHERE `project_id` = 9 AND `group_name` = 'Team 01'
);
INSERT INTO `group_requests`
    (`group_name`, `project_id`, `submitted_by`, `status`, `review_note`,
     `submitted_at`, `reviewed_at`, `reviewed_by`)
SELECT 'Team 02', 9, 275, 'Rejected', 'Please revise the team submission before resubmitting.', NOW(), NOW(), 1
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `group_requests`
    WHERE `project_id` = 9 AND `group_name` = 'Team 02'
);

-- Topic proposal states: Pending and Rejected in addition to existing Approved rows
INSERT INTO `team_topic_proposals`
    (`group_id`, `project_id`, `version`, `topic_title`, `topic_description`,
     `status`, `submitted_by`)
SELECT @recruiting_group, 9, 1, 'Mobile Campus Companion',
       'A proposal waiting for teacher review.', 'Pending', 274
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `team_topic_proposals`
    WHERE `group_id` = @recruiting_group AND `version` = 1
);
INSERT INTO `team_topic_proposals`
    (`group_id`, `project_id`, `version`, `topic_title`, `topic_description`,
     `status`, `submitted_by`, `reviewed_by`, `reviewed_at`, `review_note`)
SELECT @waiting_group, 9, 1, 'Campus Navigation Assistant',
       'A rejected proposal kept for revision-history coverage.', 'Rejected', 275, 1, NOW(),
       'Please narrow the project scope and submit a revised version.'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `team_topic_proposals`
    WHERE `group_id` = @waiting_group AND `version` = 1
);

-- Waiting-confirmation task state
INSERT INTO `tasks`
    (`project_id`, `group_id`, `title`, `description`, `assigned_to`, `created_by`,
     `status`, `priority`, `due_date`, `due_time`)
SELECT 10, 33, 'Prototype completion review',
       'The assignee has submitted completion and is waiting for the assigner to confirm.',
       2, 6, 'Waiting_Confirm', 'High', '2026-12-20', '23:59:00'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `tasks`
    WHERE `group_id` = 33 AND `title` = 'Prototype completion review'
);
SET @waiting_task = (
    SELECT `id` FROM `tasks`
    WHERE `group_id` = 33 AND `title` = 'Prototype completion review'
    ORDER BY `id` LIMIT 1
);

-- Accepted file state
INSERT INTO `files`
    (`project_id`, `group_id`, `task_id`, `uploader_id`, `file_name`, `display_name`,
     `notes`, `stored_name`, `file_size`, `file_type`, `status`,
     `reviewed_by`, `reviewed_at`, `review_note`)
SELECT 10, 33, 145, 1, 'Accepted_Proposal.docx', 'Accepted Proposal',
       'Accepted-file record.', 'proposal_draft.docx', '941 B', 'DOCX',
       'Accepted', 1, NOW(), 'Accepted after review.'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `files`
    WHERE `project_id` = 10 AND `file_name` = 'Accepted_Proposal.docx'
);

-- Announcement states: add Draft and Scheduled (Sent already exists)
INSERT INTO `announcements`
    (`teacher_id`, `title`, `message`, `target_group_id`, `target_project_id`,
     `channels`, `status`, `scheduled_at`, `sent_at`)
SELECT 1, 'Project update draft',
       'This announcement is saved as a draft.',
       33, 10, 'inapp', 'Draft', NULL, NULL
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `announcements` WHERE `title` = 'Project update draft'
);
SET @draft_announcement = (
    SELECT `id` FROM `announcements` WHERE `title` = 'Project update draft'
    ORDER BY `id` LIMIT 1
);
INSERT INTO `announcement_targets` (`announcement_id`, `target_type`, `target_id`)
SELECT @draft_announcement, 'group', 33 FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `announcement_targets`
    WHERE `announcement_id` = @draft_announcement AND `target_type` = 'group' AND `target_id` = 33
);

INSERT INTO `announcements`
    (`teacher_id`, `title`, `message`, `target_group_id`, `target_project_id`,
     `channels`, `status`, `scheduled_at`, `sent_at`)
SELECT 1, 'Upcoming submission reminder',
       'This announcement is scheduled for a future release.',
       33, 10, 'inapp', 'Scheduled', DATE_ADD(NOW(), INTERVAL 2 DAY), NULL
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `announcements` WHERE `title` = 'Upcoming submission reminder'
);
SET @scheduled_announcement = (
    SELECT `id` FROM `announcements` WHERE `title` = 'Upcoming submission reminder'
    ORDER BY `id` LIMIT 1
);
INSERT INTO `announcement_targets` (`announcement_id`, `target_type`, `target_id`)
SELECT @scheduled_announcement, 'group', 33 FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `announcement_targets`
    WHERE `announcement_id` = @scheduled_announcement
      AND `target_type` = 'group' AND `target_id` = 33
);

-- Chat poll with options and votes
INSERT INTO `chat_polls` (`group_id`, `creator_id`, `title`)
SELECT 33, 1, 'Which topic should we present first?'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `chat_polls`
    WHERE `group_id` = 33 AND `title` = 'Which topic should we present first?'
);
SET @demo_poll = (
    SELECT `id` FROM `chat_polls`
    WHERE `group_id` = 33 AND `title` = 'Which topic should we present first?'
    ORDER BY `id` LIMIT 1
);

INSERT INTO `chat_poll_options` (`poll_id`, `option_text`)
SELECT @demo_poll, 'Prototype walkthrough' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `chat_poll_options`
    WHERE `poll_id` = @demo_poll AND `option_text` = 'Prototype walkthrough'
);
INSERT INTO `chat_poll_options` (`poll_id`, `option_text`)
SELECT @demo_poll, 'Final report' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `chat_poll_options`
    WHERE `poll_id` = @demo_poll AND `option_text` = 'Final report'
);
INSERT INTO `chat_poll_options` (`poll_id`, `option_text`)
SELECT @demo_poll, 'User testing findings' FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `chat_poll_options`
    WHERE `poll_id` = @demo_poll AND `option_text` = 'User testing findings'
);

SET @poll_option_demo = (
    SELECT `id` FROM `chat_poll_options`
    WHERE `poll_id` = @demo_poll AND `option_text` = 'Prototype walkthrough' LIMIT 1
);
SET @poll_option_report = (
    SELECT `id` FROM `chat_poll_options`
    WHERE `poll_id` = @demo_poll AND `option_text` = 'Final report' LIMIT 1
);
SET @poll_option_testing = (
    SELECT `id` FROM `chat_poll_options`
    WHERE `poll_id` = @demo_poll AND `option_text` = 'User testing findings' LIMIT 1
);

INSERT INTO `chat_poll_votes` (`poll_id`, `option_id`, `voter_id`)
VALUES (@demo_poll, @poll_option_demo, 1)
ON DUPLICATE KEY UPDATE `option_id` = VALUES(`option_id`);
INSERT INTO `chat_poll_votes` (`poll_id`, `option_id`, `voter_id`)
VALUES (@demo_poll, @poll_option_report, 2)
ON DUPLICATE KEY UPDATE `option_id` = VALUES(`option_id`);
INSERT INTO `chat_poll_votes` (`poll_id`, `option_id`, `voter_id`)
VALUES (@demo_poll, @poll_option_demo, 3)
ON DUPLICATE KEY UPDATE `option_id` = VALUES(`option_id`);
INSERT INTO `chat_poll_votes` (`poll_id`, `option_id`, `voter_id`)
VALUES (@demo_poll, @poll_option_testing, 4)
ON DUPLICATE KEY UPDATE `option_id` = VALUES(`option_id`);

INSERT INTO `messages` (`group_id`, `sender_id`, `recipient_id`, `content`)
SELECT 33, 1, NULL, CONCAT('__POLL__:', @demo_poll)
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `messages`
    WHERE `group_id` = 33
      AND `content` = CONCAT('__POLL__:', @demo_poll) COLLATE utf8mb4_unicode_ci
);

-- Word documents: one private document and one shared document
INSERT INTO `word_documents` (`owner_user_id`, `title`, `content`)
SELECT 6, 'Private Meeting Notes',
       '<div class="a4-page-wrap"><div class="word-page" contenteditable="true">Private notes for the project owner.</div></div>'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `word_documents`
    WHERE `owner_user_id` = 6 AND `title` = 'Private Meeting Notes'
);

INSERT INTO `word_documents` (`owner_user_id`, `title`, `content`)
SELECT 6, 'Shared Team Notes',
       '<div class="a4-page-wrap"><div class="word-page" contenteditable="true">Shared team document for collaborative editing.</div></div>'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `word_documents`
    WHERE `owner_user_id` = 6 AND `title` = 'Shared Team Notes'
);
SET @shared_doc = (
    SELECT `id` FROM `word_documents`
    WHERE `owner_user_id` = 6 AND `title` = 'Shared Team Notes'
    ORDER BY `id` LIMIT 1
);
INSERT IGNORE INTO `word_document_shares`
    (`document_id`, `user_id`, `permission`, `shared_by_user_id`)
VALUES (@shared_doc, 7, 'edit', 6), (@shared_doc, 8, 'edit', 6);

-- Milestone submission states with real downloadable files
INSERT INTO `milestone_submissions`
    (`milestone_id`, `project_id`, `group_id`, `submitted_by`, `status`, `submitted_at`)
VALUES (98, 10, 33, NULL, 'Draft', NULL)
ON DUPLICATE KEY UPDATE
    `project_id` = VALUES(`project_id`),
    `status` = 'Draft',
    `submitted_by` = NULL,
    `submitted_at` = NULL;
SET @draft_submission = (
    SELECT `id` FROM `milestone_submissions`
    WHERE `milestone_id` = 98 AND `group_id` = 33 LIMIT 1
);

INSERT INTO `milestone_submissions`
    (`milestone_id`, `project_id`, `group_id`, `submitted_by`, `status`, `submitted_at`)
VALUES (97, 9, @waiting_group, 275, 'Submitted', NOW())
ON DUPLICATE KEY UPDATE
    `project_id` = VALUES(`project_id`),
    `status` = 'Submitted',
    `submitted_by` = VALUES(`submitted_by`),
    `submitted_at` = VALUES(`submitted_at`);
SET @submitted_submission = (
    SELECT `id` FROM `milestone_submissions`
    WHERE `milestone_id` = 97 AND `group_id` = @waiting_group LIMIT 1
);

INSERT INTO `milestone_submissions`
    (`milestone_id`, `project_id`, `group_id`, `submitted_by`, `status`, `submitted_at`)
VALUES (@completed_final_milestone, @completed_project, @teacher_assigned_group,
        NULL, 'Auto_Submitted', NOW())
ON DUPLICATE KEY UPDATE
    `project_id` = VALUES(`project_id`),
    `status` = 'Auto_Submitted',
    `submitted_by` = NULL,
    `submitted_at` = VALUES(`submitted_at`);
SET @auto_submission = (
    SELECT `id` FROM `milestone_submissions`
    WHERE `milestone_id` = @completed_final_milestone
      AND `group_id` = @teacher_assigned_group
    LIMIT 1
);

INSERT INTO `milestone_submission_files`
    (`submission_id`, `uploader_id`, `file_name`, `stored_name`,
     `file_size`, `file_type`)
SELECT @draft_submission, 1, 'Draft Milestone.docx',
       'demo_milestone_draft.docx', '941 B', 'DOCX'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `milestone_submission_files`
    WHERE `submission_id` = @draft_submission
      AND `file_name` = 'Draft Milestone.docx'
);

INSERT INTO `milestone_submission_files`
    (`submission_id`, `uploader_id`, `file_name`, `stored_name`,
     `file_size`, `file_type`)
SELECT @submitted_submission, 275, 'Submitted Milestone.docx',
       'demo_milestone_submitted.docx', '941 B', 'DOCX'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `milestone_submission_files`
    WHERE `submission_id` = @submitted_submission
      AND `file_name` = 'Submitted Milestone.docx'
);

INSERT INTO `milestone_submission_files`
    (`submission_id`, `uploader_id`, `file_name`, `stored_name`,
     `file_size`, `file_type`)
SELECT @auto_submission, 218, 'Auto Submitted Milestone.docx',
       'demo_milestone_auto.docx', '941 B', 'DOCX'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `milestone_submission_files`
    WHERE `submission_id` = @auto_submission
      AND `file_name` = 'Auto Submitted Milestone.docx'
);

COMMIT;
