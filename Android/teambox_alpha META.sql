-- TeamBox 全模組 UI/UX 開發測試 Metadata（MySQL / teambox_test）
-- 覆蓋：Login / 2FA、StuHome / TeacherHome、UserProfile（Student & Teacher 詳細資料）、TeacherProjects / TeacherTeams、StuTasks & Comments、GroupChact / NewChatRoom / ChactRoom、Project Files / Files、Project Milestones、Assessments / Quizzes / Submissions 與 Notifications

CREATE DATABASE IF NOT EXISTS `teambox_test`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `teambox_test`;

SET @OLD_SQL_MODE := @@sql_mode;
SET SESSION sql_mode = CONCAT(@@sql_mode, ',NO_AUTO_VALUE_ON_ZERO');

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `assessment_submissions`;
DROP TABLE IF EXISTS `assessment_questions`;
DROP TABLE IF EXISTS `assessments`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `project_milestones`;
DROP TABLE IF EXISTS `files`;
DROP TABLE IF EXISTS `project_files`;
DROP TABLE IF EXISTS `group_messages`;
DROP TABLE IF EXISTS `chat_messages`;
DROP TABLE IF EXISTS `task_comments`;
DROP TABLE IF EXISTS `tasks`;
DROP TABLE IF EXISTS `group_members`;
DROP TABLE IF EXISTS `groups`;
DROP TABLE IF EXISTS `projects`;
DROP TABLE IF EXISTS `students`;
DROP TABLE IF EXISTS `teachers`;
DROP TABLE IF EXISTS `classes`;
DROP TABLE IF EXISTS `courses`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. users
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('teacher','student','admin') COLLATE utf8mb4_unicode_ci NOT NULL,
  `gender` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `avatar_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `two_fa_enabled` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. teachers
CREATE TABLE `teachers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `teacher_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `staff_id` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `gender` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `department` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT 'Information Technology',
  `college` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `title` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `office` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `achievements` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  UNIQUE KEY `teacher_code` (`teacher_code`),
  CONSTRAINT `fk_teachers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. courses
CREATE TABLE `courses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `semester` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  CONSTRAINT `fk_courses_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. classes
CREATE TABLE `classes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `class_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `programme` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `year_level` tinyint(4) NOT NULL,
  `section` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `course_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_classes_code` (`class_code`),
  CONSTRAINT `fk_classes_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`),
  CONSTRAINT `fk_classes_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. students
CREATE TABLE `students` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `student_number` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gender` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `school` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `programme` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `class_name` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `major` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `grade_level` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `awards` text COLLATE utf8mb4_unicode_ci,
  `achievements` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  UNIQUE KEY `student_number` (`student_number`),
  CONSTRAINT `fk_students_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. projects
CREATE TABLE `projects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `course_id` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `supervisor_id` int(11) NOT NULL,
  `status` enum('Recruiting','Waiting_Send','Voting','Executing','Completed','Archived') COLLATE utf8mb4_unicode_ci DEFAULT 'Recruiting',
  `progress` int(11) DEFAULT '0',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `allow_cross_class` tinyint(1) NOT NULL DEFAULT '0',
  `default_max_members` int(11) NOT NULL DEFAULT '4',
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_projects_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_projects_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_projects_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `teachers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. groups
CREATE TABLE `groups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `project_id` int(11) NOT NULL,
  `course_id` int(11) DEFAULT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `topic` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `room_type` enum('team','chat_room') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'team',
  `leader_id` int(11) DEFAULT NULL,
  `leader_student_id` int(11) DEFAULT NULL,
  `creator_id` int(11) DEFAULT NULL,
  `max_members` int(11) DEFAULT '4',
  `progress` int(11) NOT NULL DEFAULT '0',
  `status` enum('Recruiting','Waiting_Send','Voting','Executing','Completed','Active') COLLATE utf8mb4_unicode_ci DEFAULT 'Executing',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_groups_creator` FOREIGN KEY (`creator_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_groups_leader` FOREIGN KEY (`leader_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_groups_leader_student` FOREIGN KEY (`leader_student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_groups_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. group_members
CREATE TABLE `group_members` (
  `group_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `project_id` int(11) DEFAULT NULL,
  `course_id` int(11) DEFAULT NULL,
  `role` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'member',
  `role_in_group` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Member',
  `joined_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`group_id`,`student_id`),
  KEY `idx_gm_student_course` (`student_id`,`course_id`),
  CONSTRAINT `fk_gm_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_gm_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. tasks
CREATE TABLE `tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `project_id` int(11) NOT NULL,
  `group_id` int(11) DEFAULT NULL,
  `assigned_student_id` int(11) DEFAULT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `priority` enum('Low','Medium','High') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Medium',
  `status` enum('Pending','In Progress','Completed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `due_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tasks_project` (`project_id`),
  KEY `idx_tasks_group` (`group_id`),
  KEY `idx_tasks_student` (`assigned_student_id`),
  CONSTRAINT `fk_tasks_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tasks_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tasks_student` FOREIGN KEY (`assigned_student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. task_comments
CREATE TABLE `task_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL,
  `author_user_id` int(11) DEFAULT NULL,
  `author_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `comment_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_task_comments_task` (`task_id`, `id`),
  CONSTRAINT `fk_tc_task` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. group_messages
CREATE TABLE `group_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `sender_user_id` int(11) DEFAULT NULL,
  `sender_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message_type` enum('text','system','file') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'text',
  `message_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `attachment_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_group_messages_group` (`group_id`, `id`),
  CONSTRAINT `fk_gm_msg_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. project_files
CREATE TABLE `project_files` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `project_id` int(11) NOT NULL,
  `group_id` int(11) DEFAULT NULL,
  `uploader_user_id` int(11) DEFAULT NULL,
  `uploader_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT 'PDF',
  `file_size_kb` int(11) DEFAULT '0',
  `review_status` enum('Pending Review','Approved','Needs Revision') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending Review',
  `uploaded_at` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_files_project_group` (`project_id`, `group_id`),
  CONSTRAINT `fk_pf_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pf_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12b. files
CREATE TABLE `files` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `project_id` int(11) NOT NULL,
  `group_id` int(11) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `uploader_user_id` int(11) DEFAULT NULL,
  `uploader_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT 'PDF',
  `file_size_kb` int(11) DEFAULT '0',
  `version_label` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'v1.0',
  `review_status` enum('Pending Review','Approved','Needs Revision') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending Review',
  `uploaded_at` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_files_project_group_task` (`project_id`, `group_id`, `task_id`),
  CONSTRAINT `fk_files_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_files_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_files_task` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_files_uploader` FOREIGN KEY (`uploader_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12c. project_milestones
CREATE TABLE `project_milestones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `project_id` int(11) NOT NULL,
  `group_id` int(11) DEFAULT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `due_date` date DEFAULT NULL,
  `completion_pct` int(11) NOT NULL DEFAULT '0',
  `status` enum('Pending','In Progress','Completed','Overdue') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `sort_order` int(11) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `idx_pm_project_group_order` (`project_id`, `group_id`, `sort_order`),
  CONSTRAINT `fk_pm_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pm_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. notifications
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_type` enum('task','chat','group','file','system') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `target_id` int(11) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`, `is_read`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. assessments（補齊 class_id 與 is_open，對齊 AssessmentActivity / MyQuizActivity 篩選與開關箱）
CREATE TABLE IF NOT EXISTS `assessments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `project_id` int(11) NOT NULL,
  `group_id` int(11) DEFAULT NULL,
  `course_id` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `created_by_teacher_id` int(11) DEFAULT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `assessment_type` enum('Quiz','Milestone_Review','Peer_Evaluation','Viva') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Quiz',
  `max_score` int(11) NOT NULL DEFAULT '100',
  `passing_score` int(11) NOT NULL DEFAULT '50',
  `due_date` date DEFAULT NULL,
  `is_open` tinyint(1) NOT NULL DEFAULT '1',
  `status` enum('Draft','Published','Closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Published',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_assessments_project_group` (`project_id`, `group_id`),
  KEY `idx_assessments_course_class_status` (`course_id`, `class_id`, `status`),
  CONSTRAINT `fk_assess_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_assess_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_assess_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_assess_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_assess_teacher` FOREIGN KEY (`created_by_teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. assessment_questions
CREATE TABLE IF NOT EXISTS `assessment_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `assessment_id` int(11) NOT NULL,
  `question_order` int(11) NOT NULL DEFAULT '1',
  `question_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `option_a` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `option_b` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `option_c` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `option_d` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `correct_option` enum('A','B','C','D') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'A',
  `points` int(11) NOT NULL DEFAULT '20',
  PRIMARY KEY (`id`),
  KEY `idx_aq_assessment_order` (`assessment_id`, `question_order`),
  CONSTRAINT `fk_aq_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. assessment_submissions（支援 Submitted / Accepted / Returned / Graded 與準時／過時統計）
CREATE TABLE IF NOT EXISTS `assessment_submissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `assessment_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `group_id` int(11) DEFAULT NULL,
  `file_name` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `answers_json` text COLLATE utf8mb4_unicode_ci,
  `score` decimal(5,2) DEFAULT NULL,
  `status` enum('Not_Started','In_Progress','Submitted','Accepted','Returned','Graded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Not_Started',
  `is_late` tinyint(1) NOT NULL DEFAULT '0',
  `feedback` text COLLATE utf8mb4_unicode_ci,
  `submitted_at` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `graded_at` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `graded_by_teacher_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_submission_assess_student` (`assessment_id`, `student_id`),
  KEY `idx_sub_student_status` (`student_id`, `status`),
  CONSTRAINT `fk_sub_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sub_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sub_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sub_grader` FOREIGN KEY (`graded_by_teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER $$
CREATE TRIGGER `trg_group_members_validate_insert`
BEFORE INSERT ON `group_members`
FOR EACH ROW
BEGIN
  DECLARE v_project_id INT;
  DECLARE v_course_id INT;
  DECLARE v_project_class_id INT;
  DECLARE v_allow_cross_class TINYINT DEFAULT 0;
  DECLARE v_student_class_id INT;

  SELECT g.project_id, g.course_id, p.class_id, p.allow_cross_class
    INTO v_project_id, v_course_id, v_project_class_id, v_allow_cross_class
    FROM `groups` g
    INNER JOIN `projects` p ON p.id = g.project_id
   WHERE g.id = NEW.group_id;

  SELECT class_id INTO v_student_class_id
    FROM `students` WHERE id = NEW.student_id;

  IF v_project_id IS NULL OR v_student_class_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid student or project group';
  END IF;

  IF v_allow_cross_class = 0 AND v_project_class_id IS NOT NULL AND v_project_class_id <> v_student_class_id THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student is not in the project class';
  END IF;

  SET NEW.project_id = v_project_id;
  SET NEW.course_id = v_course_id;
  IF NEW.role_in_group IS NULL OR NEW.role_in_group = '' THEN
    IF NEW.role = 'admin' THEN
      SET NEW.role_in_group = 'Admin';
    ELSEIF NEW.role IN ('asso. admin', 'asso_admin', 'co-admin') THEN
      SET NEW.role_in_group = 'Asso. Admin';
    ELSEIF NEW.role = 'leader' THEN
      SET NEW.role_in_group = 'Leader';
    ELSE
      SET NEW.role_in_group = 'Member';
    END IF;
  END IF;
END$$
DELIMITER ;

-- ==========================================
-- 開發測試資料（Seed Data）
-- ==========================================

INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `role`, `gender`, `two_fa_enabled`) VALUES
(0, 'Root Admin', 'root@teambox.local', '12345', 'admin', 'N/A', 0),
(1, 'Esther Yuen', 'wyyuen@vtc.edu.hk', '12345', 'teacher', 'Female', 1),
(6, 'CHAN Ho Yin', '260222111@stu.vtc.edu.hk', '12345', 'student', 'Male', 1),
(7, 'CHUI Ka Chun', '260222112@stu.vtc.edu.hk', '12345', 'student', 'Male', 1),
(8, 'LAI Ka-Yu Savio', '260222113@stu.vtc.edu.hk', '12345', 'student', 'Male', 1),
(9, 'MIAO Tung', '260222114@stu.vtc.edu.hk', '12345', 'student', 'Female', 1),
(10, 'Empty Student', '260222999@stu.vtc.edu.hk', '12345', 'student', 'N/A', 0);

INSERT INTO `teachers` (`id`, `user_id`, `teacher_code`, `staff_id`, `gender`, `department`, `college`, `title`, `office`, `achievements`) VALUES
(1, 1, 'T48291', 'STAFF-1001', 'Female', 'Information Technology', 'HKIIT / Information Technology', 'Lecturer & FYP Supervisor', 'Room C402 · wyyuen@vtc.edu.hk', 'Supervised multiple Final Year Projects in Software Engineering and Mobile/Web systems.');

INSERT INTO `courses` (`id`, `code`, `name`, `teacher_id`, `semester`) VALUES
(1, 'ITE4116M', 'Final Year Project', 1, '2026/27 S1'),
(2, 'ITE3118', 'Web Application Dev', 1, '2026/27 S1');

INSERT INTO `classes` (`id`, `class_code`, `programme`, `year_level`, `section`, `course_id`, `teacher_id`) VALUES
(4, 'SE-2B', 'Software Engineering', 2, 'B', 1, 1);

INSERT INTO `students` (`id`, `user_id`, `student_number`, `gender`, `school`, `programme`, `class_name`, `major`, `grade_level`, `class_id`, `awards`, `achievements`) VALUES
(1, 6, 'S48291537', 'Male', 'Hong Kong Institute of Information Technology (HKIIT)', 'IT114105 Higher Diploma in Software Engineering', 'SE-2B', 'Software Engineering', 13, 4, '', ''),
(2, 7, 'S15942736', 'Male', 'Hong Kong Institute of Information Technology (HKIIT)', 'IT114105 Higher Diploma in Software Engineering', 'SE-2B', 'Software Engineering', 13, 4, 'Distinction Group Volunteer Award (2024 HKBGCA B-Volunteer)', 'Developing TeamNexus (FYP Android & Web collaboration system) and InJavaDBChelper.'),
(3, 8, 'S73658120', 'Male', 'Hong Kong Institute of Information Technology (HKIIT)', 'IT114105 Higher Diploma in Software Engineering', 'SE-2B', 'Software Engineering', 13, 4, '', ''),
(4, 9, 'S20473819', 'Female', 'Hong Kong Institute of Information Technology (HKIIT)', 'IT114105 Higher Diploma in Software Engineering', 'SE-2B', 'Software Engineering', 13, 4, '', ''),
(5, 10, 'S99999999', 'N/A', 'Hong Kong Institute of Information Technology (HKIIT)', 'IT114105 Higher Diploma in Software Engineering', 'SE-2B', 'Software Engineering', 13, 4, '', '');

INSERT INTO `projects` (`id`, `name`, `description`, `course_id`, `class_id`, `supervisor_id`, `status`, `progress`, `start_date`, `end_date`, `allow_cross_class`, `default_max_members`) VALUES
(2, 'ITE4116M_SE-2B_Final Year Project', 'Cross-platform Android & PHP academic project collaboration system (TeamBox).', 1, 4, 1, 'Executing', 45, '2026-09-14', '2027-04-30', 0, 4),
(10, 'ABC', 'Web Application Development group prototype & API integration.', 2, 4, 1, 'Waiting_Send', 75, '2026-10-01', '2026-12-20', 0, 4);

INSERT INTO `groups` (`id`, `project_id`, `course_id`, `name`, `topic`, `room_type`, `leader_id`, `leader_student_id`, `creator_id`, `max_members`, `progress`, `status`, `created_at`) VALUES
(5, 2, 1, 'Team 05', 'FYP Main Team Coordination & Sprint Sync', 'team', 1, 1, 1, 4, 55, 'Active', '2026-11-18 10:00:00'),
(6, 2, 1, 'Team 06', 'Mobile & Cloud Sync Squad', 'team', 2, 2, 2, 4, 30, 'Recruiting', '2026-11-22 14:00:00'),
(7, 2, 1, 'Team 01', 'Early Prototype Team', 'team', 3, 3, 3, 4, 100, 'Completed', '2026-09-20 09:00:00'),
(33, 10, 2, 'ABC', 'UI/UX Wireframe & Backend API Discussion', 'chat_room', 2, 2, 2, 4, 75, 'Active', '2026-12-01 11:00:00'),
(38, 10, 2, 'ABC Chat', 'Group Chat Role & Permission Test Room', 'chat_room', 2, 2, 2, 4, 50, 'Executing', '2026-12-17 12:00:00');

INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`, `role_in_group`, `joined_at`) VALUES
(5, 1, 2, 1, 'admin', 'Admin', '2026-11-18 10:00:00'),
(5, 2, 2, 1, 'member', 'Member', '2026-11-18 10:05:00'),
(5, 3, 2, 1, 'member', 'Member', '2026-11-18 10:10:00'),
(5, 4, 2, 1, 'member', 'Member', '2026-11-18 10:15:00'),
(6, 2, 2, 1, 'admin', 'Admin', '2026-11-22 14:00:00'),
(6, 5, 2, 1, 'member', 'Member', '2026-11-22 14:05:00'),
(7, 3, 2, 1, 'admin', 'Admin', '2026-09-20 09:00:00'),
(7, 4, 2, 1, 'member', 'Member', '2026-09-20 09:05:00'),
(33, 2, 10, 2, 'admin', 'Admin', '2026-12-01 11:00:00'),
(33, 1, 10, 2, 'member', 'Member', '2026-12-01 11:05:00'),
(38, 2, 10, 2, 'admin', 'Admin', '2026-12-17 12:00:00'),
(38, 1, 10, 2, 'member', 'Member', '2026-12-17 12:01:00'),
(38, 3, 10, 2, 'member', 'Member', '2026-12-17 12:02:00'),
(38, 4, 10, 2, 'member', 'Member', '2026-12-17 12:03:00');

INSERT INTO `tasks` (`id`, `project_id`, `group_id`, `assigned_student_id`, `title`, `description`, `priority`, `status`, `due_date`) VALUES
(1, 2, 5, 2, 'Design TeamBox SQLite & PHP schema', 'Normalize users, students, projects, groups, tasks and chat tables.', 'High', 'Completed', '2026-11-20'),
(2, 2, 5, 2, 'Implement Login & 2FA VerifyActivity flow', 'Connect login credentials with 6-digit verification code check.', 'High', 'Completed', '2026-11-26'),
(3, 2, 5, 2, 'Connect StuHomeActivity & StuTasksActivity', 'Bind team progress cards and filterable student task lists.', 'High', 'In Progress', '2026-12-03'),
(4, 2, 5, 1, 'Review FYP proposal & architecture diagram', 'Check UML class diagram and database ERD consistency.', 'Medium', 'In Progress', '2026-12-05'),
(5, 2, 5, 3, 'Build group chat & file review UI', 'Complete GroupChactActivity, ChactRoomActivity and NewChatRoomActivity.', 'High', 'In Progress', '2026-12-06'),
(6, 2, 5, 4, 'Prepare test dataset & UI screenshots', 'Capture screenshots for all student and supervisor flows.', 'Low', 'Pending', '2026-12-09'),
(7, 2, 5, 2, 'Prepare FYP demo & documentation', 'Finalize interim report and live emulator walkthrough.', 'Medium', 'Pending', '2026-12-12');

INSERT INTO `task_comments` (`id`, `task_id`, `author_user_id`, `author_name`, `comment_text`, `created_at`) VALUES
(1, 1, 6, 'CHAN Ho Yin', 'Schema aligned with MySQL teambox_test.', '2026-11-20 14:30'),
(2, 1, 7, 'CHUI Ka Chun', 'SQLite foreign keys and triggers verified.', '2026-11-20 15:10'),
(3, 3, 7, 'CHUI Ka Chun', 'NewChatRoomActivity member selection and status constraint fixed.', '2026-12-07 12:30');

INSERT INTO `group_messages` (`id`, `group_id`, `sender_user_id`, `sender_name`, `message_type`, `message_text`, `attachment_url`, `created_at`) VALUES
(1, 5, 6, 'CHAN Ho Yin', 'text', 'Welcome to Team 05 FYP group chat!', NULL, '2026-12-07 09:30'),
(2, 5, 7, 'CHUI Ka Chun', 'text', 'SQLite tasks & comments sync is ready.', NULL, '2026-12-07 09:35'),
(3, 5, 8, 'LAI Ka-Yu Savio', 'file', 'Uploaded System_Architecture_v3.pdf for review.', 'files/System_Architecture_v3.pdf', '2026-12-07 10:12'),
(4, 33, 7, 'CHUI Ka Chun', 'system', 'Topic: UI/UX Wireframe & Backend API Discussion', NULL, '2026-12-07 11:00'),
(5, 38, 7, '★ CHUI Ka Chun', 'system', '★ CHUI Ka Chun created chat room "ABC Chat" as Admin', NULL, '2026-12-17 12:00');

INSERT INTO `project_files` (`id`, `project_id`, `group_id`, `uploader_user_id`, `uploader_name`, `file_name`, `file_type`, `file_size_kb`, `review_status`, `uploaded_at`) VALUES
(1, 2, 5, 7, 'CHUI Ka Chun', 'TeamBox_ERD_and_Schema_v4.pdf', 'PDF', 842, 'Approved', '2026-11-25 16:20'),
(2, 2, 5, 8, 'LAI Ka-Yu Savio', 'System_Architecture_v3.pdf', 'PDF', 1240, 'Pending Review', '2026-12-07 10:12');

INSERT INTO `files` (`id`, `project_id`, `group_id`, `task_id`, `uploader_user_id`, `uploader_name`, `file_name`, `file_path`, `file_type`, `file_size_kb`, `version_label`, `review_status`, `uploaded_at`) VALUES
(1, 2, 5, 1, 7, 'CHUI Ka Chun', 'TeamBox_ERD_and_Schema_v4.pdf', 'files/TeamBox_ERD_and_Schema_v4.pdf', 'PDF', 842, 'v4.0', 'Approved', '2026-11-25 16:20'),
(2, 2, 5, 4, 8, 'LAI Ka-Yu Savio', 'System_Architecture_v3.pdf', 'files/System_Architecture_v3.pdf', 'PDF', 1240, 'v3.0', 'Pending Review', '2026-12-07 10:12'),
(3, 2, 5, 5, 7, 'CHUI Ka Chun', 'teambox_alpha_META_v5.sql', 'files/teambox_alpha_META_v5.sql', 'SQL', 64, 'v5.0', 'Approved', '2026-12-07 13:15'),
(4, 10, 33, NULL, 6, 'CHAN Ho Yin', 'ABC_Wireframe_Flow.png', 'files/ABC_Wireframe_Flow.png', 'PNG', 518, 'v1.2', 'Needs Revision', '2026-12-07 14:05');

INSERT INTO `project_milestones` (`id`, `project_id`, `group_id`, `title`, `description`, `due_date`, `completion_pct`, `status`, `sort_order`) VALUES
(1, 2, 5, 'M1: Proposal & ERD / Schema Design', 'Complete FYP proposal, UML diagrams, MySQL schema and SQLite helper.', '2026-11-20', 100, 'Completed', 1),
(2, 2, 5, 'M2: Auth, Home Dashboard & Task Module', 'Deliver LoginActivity, 2FA VerifyActivity, StuHomeActivity and StuTasksActivity.', '2026-12-03', 80, 'In Progress', 2),
(3, 2, 5, 'M3: Group Chat, Files & Milestones Integration', 'Complete GroupChactActivity, ChactRoomActivity, StuFilesActivity and StuMilestonesActivity.', '2026-12-09', 45, 'In Progress', 3),
(4, 2, 5, 'M4: Interim Report & Demo Walkthrough', 'Finalize interim report, test dataset and live Android walkthrough.', '2026-12-15', 0, 'Pending', 4),
(5, 10, 33, 'M1: Prototype & API Wireframe Review', 'Finish wireframe flow and backend API contract for ABC prototype.', '2026-12-10', 75, 'In Progress', 1);

INSERT INTO `notifications` (`id`, `user_id`, `title`, `body`, `target_type`, `target_id`, `is_read`, `created_at`) VALUES
(1, 1, 'Pending File Review', 'LAI Ka-Yu Savio uploaded System_Architecture_v3.pdf for review.', 'file', 2, 0, '2026-12-07 10:15'),
(2, 1, 'Team Recruiting Update', 'Team 06 is recruiting additional members under FYP.', 'group', 6, 0, '2026-12-07 11:30'),
(3, 7, 'New File Uploaded', 'LAI Ka-Yu Savio uploaded System_Architecture_v3.pdf in Team 05.', 'file', 2, 0, '2026-12-07 10:12'),
(4, 7, 'Task Due Soon', 'Connect StuHomeActivity & StuTasksActivity is In Progress.', 'task', 3, 0, '2026-12-07 09:00'),
(5, 7, 'Assessment Open', 'A2: Auth, 2FA & SQLite Sync Quiz is now available.', 'system', 2, 0, '2026-12-19 14:00');

INSERT INTO `assessments` (
  `id`, `project_id`, `group_id`, `course_id`, `class_id`, `created_by_teacher_id`,
  `title`, `description`, `assessment_type`, `max_score`, `passing_score`, `due_date`, `is_open`, `status`
) VALUES
(1, 2, 5, 1, 4, 1, 'A1: Proposal & ERD Schema Check', 'Verify FYP ER diagram, foreign keys, and trigger constraints.', 'Quiz', 100, 50, '2026-11-24', 0, 'Closed'),
(2, 2, 5, 1, 4, 1, 'A2: Auth, 2FA & SQLite Sync Quiz', 'Check LoginActivity, 2FA flow, and local/remote data sync readiness.', 'Quiz', 100, 50, '2026-12-10', 1, 'Published'),
(3, 2, 5, 1, 4, 1, 'A3: Interim Demo & Contribution Audit', 'Supervisor walkthrough and team deliverable verification.', 'Milestone_Review', 100, 60, '2026-12-22', 1, 'Published'),
(4, 10, 33, 2, 4, 1, 'Lab Quiz: REST API & Wireframe Contract', 'Validate endpoint contracts and group chat permission rules.', 'Quiz', 100, 50, '2026-12-18', 1, 'Published');

INSERT INTO `assessment_questions` (
  `id`, `assessment_id`, `question_order`, `question_text`,
  `option_a`, `option_b`, `option_c`, `option_d`, `correct_option`, `points`
) VALUES
(1, 2, 1, 'Which SQLite trigger prevents cross-class students from joining when allow_cross_class = 0?',
 'trg_group_members_after_insert', 'trg_group_members_validate_insert', 'trg_tasks_check_due', 'trg_files_audit_log', 'B', 50),
(2, 2, 2, 'Which table tracks unread notification counts per user?',
 'group_messages', 'project_milestones', 'notifications', 'task_comments', 'C', 50),
(3, 4, 1, 'Which status indicates a project is awaiting final dispatch/review?',
 'Recruiting', 'Waiting_Send', 'Archived', 'Draft', 'B', 100);

INSERT INTO `assessment_submissions` (
  `id`, `assessment_id`, `student_id`, `group_id`, `file_name`, `file_path`, `answers_json`, `score`, `status`, `is_late`, `feedback`, `submitted_at`, `graded_at`, `graded_by_teacher_id`
) VALUES
(1, 1, 1, 5, 'A1_ERD_SE2B.pdf', 'submissions/A1_ERD_SE2B.pdf', '{"q1":"B","q2":"C"}', 85.00, 'Graded', 0, 'ERD aligned; clarify cascade rules.', '2026-11-23 18:10', '2026-11-25 09:00', 1),
(2, 1, 2, 5, 'A1_Schema_TeamNexus.pdf', 'submissions/A1_Schema_TeamNexus.pdf', '{"q1":"B","q2":"C"}', 95.00, 'Graded', 0, 'Schema and triggers verified.', '2026-11-23 17:40', '2026-11-25 09:05', 1),
(3, 1, 3, 5, 'A1_Draft.pdf', 'submissions/A1_Draft.pdf', '{"q1":"A","q2":"C"}', 70.00, 'Graded', 0, 'Review trigger naming.', '2026-11-23 19:05', '2026-11-25 09:10', 1),
(4, 1, 4, 5, 'A1_Docs.pdf', 'submissions/A1_Docs.pdf', '{"q1":"B","q2":"C"}', 90.00, 'Graded', 0, 'Clear documentation.', '2026-11-23 18:50', '2026-11-25 09:15', 1),
(5, 2, 2, 5, NULL, NULL, '{"q1":"B"}', NULL, 'In_Progress', 0, NULL, NULL, NULL, NULL),
(6, 2, 1, 5, NULL, NULL, NULL, NULL, 'Not_Started', 0, NULL, NULL, NULL, NULL),
(7, 3, 2, 5, NULL, NULL, NULL, NULL, 'Not_Started', 0, 'Pending interim demo.', NULL, NULL, NULL);

SET SESSION sql_mode = @OLD_SQL_MODE;
