ALTER TABLE `files`
    MODIFY `uploader_id` int(11) DEFAULT NULL,
    ADD COLUMN `uploader_teacher_id` int(11) DEFAULT NULL AFTER `uploader_id`,
    ADD KEY `idx_files_uploader_teacher` (`uploader_teacher_id`),
    ADD CONSTRAINT `fk_files_uploader_teacher`
        FOREIGN KEY (`uploader_teacher_id`) REFERENCES `teachers` (`id`) ON DELETE SET NULL,
    ADD CONSTRAINT `chk_files_single_uploader`
        CHECK ((`uploader_id` IS NOT NULL) <> (`uploader_teacher_id` IS NOT NULL));
