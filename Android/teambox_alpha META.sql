-- TeamBox Student "My Teams", Tasks, Comments & Chat Messages 精簡開發測試 Metadata（MySQL / teambox_test）
CREATE DATABASE IF NOT EXISTS `teambox_test`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `teambox_test`;

SET FOREIGN_KEY_CHECKS = 0;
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
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. teachers
CREATE TABLE `teachers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `teacher_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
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
  `major` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `grade_level` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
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
  `course_id` int(11) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `supervisor_id` int(11) NOT NULL,
  `status` enum('Recruiting','Waiting_Send','Voting','Executing','Completed','Archived') COLLATE utf8mb4_unicode_ci DEFAULT 'Recruiting',
  `progress` int(11) DEFAULT '0',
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
  `leader_id` int(11) DEFAULT NULL,
  `creator_id` int(11) DEFAULT NULL,
  `max_members` int(11) DEFAULT '4',
  `status` enum('Recruiting','Waiting_Send','Voting','Executing','Completed') COLLATE utf8mb4_unicode_ci DEFAULT 'Recruiting',
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_groups_creator` FOREIGN KEY (`creator_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_groups_leader` FOREIGN KEY (`leader_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_groups_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. group_members
CREATE TABLE `group_members` (
  `group_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `project_id` int(11) DEFAULT NULL,
  `course_id` int(11) DEFAULT NULL,
  `role` enum('leader','member') COLLATE utf8mb4_unicode_ci DEFAULT 'member',
  `joined_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`group_id`,`student_id`),
  UNIQUE KEY `uq_group_member_course` (`student_id`,`course_id`),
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

-- 11. chat_messages
CREATE TABLE `chat_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `sender_user_id` int(11) DEFAULT NULL,
  `sender_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `content` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_chat_messages_group` (`group_id`, `id`),
  CONSTRAINT `fk_cm_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE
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

  IF v_allow_cross_class = 0 AND v_project_class_id <> v_student_class_id THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student is not in the project class';
  END IF;

  SET NEW.project_id = v_project_id;
  SET NEW.course_id = v_course_id;
END$$
DELIMITER ;

-- 精簡測試資料（含 ROOT admin user）
INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `role`) VALUES
(0, 'Root Admin', 'root@teambox.local', '12345', 'admin'),
(1, 'Esther Yuen', 'wyyuen@vtc.edu.hk', '12345', 'teacher'),
(6, 'CHAN Ho Yin', '260222111@stu.vtc.edu.hk', '12345', 'student'),
(7, 'CHUI Ka Chun', '260222112@stu.vtc.edu.hk', '12345', 'student'),
(8, 'LAI Ka-Yu Savio', '260222113@stu.vtc.edu.hk', '12345', 'student'),
(9, 'MIAO Tung', '260222114@stu.vtc.edu.hk', '12345', 'student'),
(10, 'Empty Student', '260222999@stu.vtc.edu.hk', '12345', 'student');

INSERT INTO `teachers` (`id`, `user_id`, `teacher_code`) VALUES
(1, 1, 'T48291');

INSERT INTO `courses` (`id`, `code`, `name`, `teacher_id`, `semester`) VALUES
(1, 'ITE4116M', 'Final Year Project', 1, '2026/27 S1'),
(2, 'ITE3118', 'Web Application Dev', 1, '2026/27 S1');

INSERT INTO `classes` (`id`, `class_code`, `programme`, `year_level`, `section`, `course_id`, `teacher_id`) VALUES
(4, 'SE-2B', 'Software Engineering', 2, 'B', 1, 1);

INSERT INTO `students` (`id`, `user_id`, `student_number`, `major`, `grade_level`, `class_id`) VALUES
(1, 6, 'S48291537', 'Software Engineering', 13, 4),
(2, 7, 'S15942736', 'Software Engineering', 13, 4),
(3, 8, 'S73658120', 'Software Engineering', 13, 4),
(4, 9, 'S20473819', 'Software Engineering', 13, 4),
(5, 10, 'S99999999', 'Software Engineering', 13, 4);

INSERT INTO `projects` (`id`, `name`, `course_id`, `class_id`, `supervisor_id`, `status`, `progress`, `allow_cross_class`, `default_max_members`) VALUES
(2, 'ITE4116M_SE-2B_Final Year Project', 1, 4, 1, 'Executing', 45, 0, 4),
(10, 'ABC', 1, 4, 1, 'Waiting_Send', 75, 0, 4);

INSERT INTO `groups` (`id`, `project_id`, `course_id`, `name`, `leader_id`, `creator_id`, `max_members`, `status`) VALUES
(5, 2, 1, 'Team 05', 1, 1, 4, 'Executing'),
(33, 10, 1, 'ABC', 1, 1, 4, 'Executing');

INSERT INTO `group_members` (`group_id`, `student_id`, `project_id`, `course_id`, `role`) VALUES
(5, 1, NULL, NULL, 'leader'),
(5, 2, NULL, NULL, 'member'),
(5, 3, NULL, NULL, 'member'),
(5, 4, NULL, NULL, 'member');

-- 任務測試資料（對齊 project_id = 2, group_id = 5, student_id = 2 CHUI Ka Chun）
INSERT INTO `tasks` (`project_id`, `group_id`, `assigned_student_id`, `title`, `status`, `due_date`) VALUES
(2, 5, 2, 'Design TeamBox SQLite & PHP schema', 'Completed', '2026-11-20'),
(2, 5, 2, 'Implement Login & 2FA VerifyActivity flow', 'Completed', '2026-11-26'),
(2, 5, 2, 'Connect StuHomeActivity & StuTasksActivity', 'In Progress', '2026-12-03'),
(2, 5, 1, 'Review FYP proposal & architecture diagram', 'In Progress', '2026-12-05'),
(2, 5, 3, 'Build group chat & file review UI', 'In Progress', '2026-12-06'),
(2, 5, 4, 'Prepare test dataset & UI screenshots', 'Pending', '2026-12-09'),
(2, 5, 2, 'Prepare FYP demo & documentation', 'Pending', '2026-12-12');

-- 測試查詢 1：以 student_id = 2（CHUI Ka Chun）查詢所屬隊伍，對齊 item_student_team.xml
SELECT
  g.id AS group_id,
  g.name AS tvTeamName,
  g.status AS tvTeamStatus,
  p.name AS tvTeamProjectName,
  CONCAT('Role: ', gm.role) AS tvMemberRole,
  CONCAT('Members: ', member_stats.member_count, ' / ', COALESCE(g.max_members, p.default_max_members, 4)) AS tvMemberCount,
  COALESCE(p.progress, 0) AS pbTeamProgress
FROM `group_members` gm
INNER JOIN `groups` g ON g.id = gm.group_id
INNER JOIN `projects` p ON p.id = g.project_id
INNER JOIN (
  SELECT group_id, COUNT(*) AS member_count
  FROM `group_members`
  GROUP BY group_id
) member_stats ON member_stats.group_id = g.id
WHERE gm.student_id = 2
ORDER BY g.id ASC;

-- 測試查詢 2：查詢 project_id = 2（ITE4116M_SE-2B_Final Year Project）嘅任務
SELECT
  t.id,
  t.title,
  t.status,
  t.due_date,
  u.username AS assigned_student
FROM `tasks` t
LEFT JOIN `students` s ON s.id = t.assigned_student_id
LEFT JOIN `users` u ON u.id = s.user_id
WHERE t.project_id = 2
ORDER BY t.id ASC;

-- 測試查詢 3：查詢 task_comments 與 chat_messages 結構
SELECT * FROM `task_comments` ORDER BY `id` ASC;
SELECT * FROM `chat_messages` ORDER BY `id` ASC;
```[cite: 38, 39]

