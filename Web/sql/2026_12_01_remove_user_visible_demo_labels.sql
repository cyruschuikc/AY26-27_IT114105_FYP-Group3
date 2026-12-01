START TRANSACTION;

UPDATE `groups` SET `name` = 'Team 01' WHERE `id` = 35;
UPDATE `groups` SET `name` = 'Team 02' WHERE `id` = 36;
UPDATE `groups` SET `name` = 'Team 03' WHERE `id` = 37;
UPDATE `groups` SET `name` = 'Team 01' WHERE `id` = 38;
UPDATE `groups` SET `name` = 'Team 01' WHERE `id` = 39;

UPDATE `group_requests` SET `group_name` = 'Team 01' WHERE `id` = 10;
UPDATE `group_requests`
SET `group_name` = 'Team 02',
    `review_note` = 'Please revise the team submission before resubmitting.'
WHERE `id` = 11;

UPDATE `team_topic_proposals` SET `topic_title` = 'Mobile Campus Companion' WHERE `id` = 33;
UPDATE `team_topic_proposals` SET `topic_title` = 'Campus Navigation Assistant' WHERE `id` = 34;

UPDATE `tasks`
SET `title` = 'Prototype completion review',
    `description` = 'The assignee has submitted completion and is waiting for the assigner to confirm.'
WHERE `id` = 149;

UPDATE `files`
SET `file_name` = 'Accepted_Proposal.docx',
    `notes` = 'Accepted-file record.',
    `review_note` = 'Accepted after review.'
WHERE `id` = 8;

UPDATE `announcements` SET `title` = 'Project update draft' WHERE `id` = 16;
UPDATE `announcements` SET `title` = 'Upcoming submission reminder' WHERE `id` = 17;

UPDATE `chat_polls`
SET `title` = 'Which topic should we present first?'
WHERE `id` = 1;
UPDATE `chat_poll_options`
SET `option_text` = 'Prototype walkthrough'
WHERE `poll_id` = 1 AND `option_text` = 'Prototype demo';

UPDATE `word_documents` SET `title` = 'Private Meeting Notes' WHERE `id` = 2;
UPDATE `word_documents` SET `title` = 'Shared Team Notes' WHERE `id` = 3;

UPDATE `milestones` SET `name` = 'Proposal and Planning' WHERE `id` = 99;
UPDATE `milestones` SET `name` = 'Final Submission' WHERE `id` = 100;

UPDATE `milestone_submission_files` SET `file_name` = 'Draft Milestone.docx' WHERE `id` = 5;
UPDATE `milestone_submission_files` SET `file_name` = 'Submitted Milestone.docx' WHERE `id` = 6;
UPDATE `milestone_submission_files` SET `file_name` = 'Auto Submitted Milestone.docx' WHERE `id` = 7;

COMMIT;
