-- Kona Ya Hisabati: additive alignment for the exported live schema.
-- Prepared against smartmat_kona_hisabati (1).sql and repository migration v14.
-- Select the correct live database before running this file.
-- Take a full database backup first. This script does not delete or rewrite rows.

SET @kona_previous_foreign_key_checks = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE IF NOT EXISTS `school_memberships` (
    `membership_id` INT NOT NULL AUTO_INCREMENT,
    `school_id` INT NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `membership_role` ENUM('school_admin','teacher','parent','learner') NOT NULL,
    `status` ENUM('pending','active','suspended') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`membership_id`),
    UNIQUE KEY `uq_school_user_role` (`school_id`,`user_id`,`membership_role`),
    KEY `idx_membership_user_status` (`user_id`,`status`),
    CONSTRAINT `fk_membership_school` FOREIGN KEY (`school_id`) REFERENCES `schools` (`school_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_membership_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `parental_consents` (
    `consent_id` INT NOT NULL AUTO_INCREMENT,
    `learner_id` INT UNSIGNED NOT NULL,
    `guardian_name` VARCHAR(120) NOT NULL,
    `guardian_phone` VARCHAR(30) NOT NULL,
    `consent_version` VARCHAR(30) NOT NULL DEFAULT '2026-11',
    `consented_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `revoked_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`consent_id`),
    UNIQUE KEY `uq_parental_consent_learner` (`learner_id`),
    CONSTRAINT `fk_parental_consent_learner` FOREIGN KEY (`learner_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `platform_audit_logs` (
    `audit_id` BIGINT NOT NULL AUTO_INCREMENT,
    `actor_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `school_id` INT NULL DEFAULT NULL,
    `event_key` VARCHAR(80) NOT NULL,
    `entity_type` VARCHAR(40) NOT NULL,
    `entity_id` INT NULL DEFAULT NULL,
    `details_json` JSON NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`audit_id`),
    KEY `idx_platform_audit_created` (`created_at`),
    KEY `idx_platform_audit_school` (`school_id`,`created_at`),
    CONSTRAINT `fk_platform_audit_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_platform_audit_school` FOREIGN KEY (`school_id`) REFERENCES `schools` (`school_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `school_announcements` (
    `announcement_id` INT NOT NULL AUTO_INCREMENT,
    `school_id` INT NOT NULL,
    `author_user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `message` TEXT NOT NULL,
    `audience` ENUM('all','staff','learners') NOT NULL DEFAULT 'all',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`announcement_id`),
    KEY `idx_school_announcements_date` (`school_id`,`created_at`),
    CONSTRAINT `fk_school_announcement_school` FOREIGN KEY (`school_id`) REFERENCES `schools` (`school_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_school_announcement_author` FOREIGN KEY (`author_user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `school_notifications` (
    `notification_id` BIGINT NOT NULL AUTO_INCREMENT,
    `school_id` INT NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `message` TEXT NOT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `read_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`notification_id`),
    KEY `idx_school_notifications_user` (`school_id`,`user_id`,`read_at`,`created_at`),
    CONSTRAINT `fk_school_notification_school` FOREIGN KEY (`school_id`) REFERENCES `schools` (`school_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_school_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_school_notification_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conditionally add nullable school_id columns and indexes. This can be rerun
-- safely if an earlier import stopped after applying only part of the migration.
SET @kona_schema = DATABASE();

SET @kona_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@kona_schema AND TABLE_NAME='announcements' AND COLUMN_NAME='school_id');
SET @kona_ddl = IF(@kona_exists=0, 'ALTER TABLE `announcements` ADD COLUMN `school_id` INT NULL', 'SELECT ''announcements.school_id already exists''');
PREPARE kona_stmt FROM @kona_ddl; EXECUTE kona_stmt; DEALLOCATE PREPARE kona_stmt;
SET @kona_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@kona_schema AND TABLE_NAME='announcements' AND INDEX_NAME='idx_announcements_school');
SET @kona_ddl = IF(@kona_exists=0, 'ALTER TABLE `announcements` ADD INDEX `idx_announcements_school` (`school_id`)', 'SELECT ''announcements index already exists''');
PREPARE kona_stmt FROM @kona_ddl; EXECUTE kona_stmt; DEALLOCATE PREPARE kona_stmt;

SET @kona_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@kona_schema AND TABLE_NAME='notifications' AND COLUMN_NAME='school_id');
SET @kona_ddl = IF(@kona_exists=0, 'ALTER TABLE `notifications` ADD COLUMN `school_id` INT NULL', 'SELECT ''notifications.school_id already exists''');
PREPARE kona_stmt FROM @kona_ddl; EXECUTE kona_stmt; DEALLOCATE PREPARE kona_stmt;
SET @kona_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@kona_schema AND TABLE_NAME='notifications' AND INDEX_NAME='idx_notifications_school');
SET @kona_ddl = IF(@kona_exists=0, 'ALTER TABLE `notifications` ADD INDEX `idx_notifications_school` (`school_id`)', 'SELECT ''notifications index already exists''');
PREPARE kona_stmt FROM @kona_ddl; EXECUTE kona_stmt; DEALLOCATE PREPARE kona_stmt;

SET @kona_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@kona_schema AND TABLE_NAME='payments' AND COLUMN_NAME='school_id');
SET @kona_ddl = IF(@kona_exists=0, 'ALTER TABLE `payments` ADD COLUMN `school_id` INT NULL', 'SELECT ''payments.school_id already exists''');
PREPARE kona_stmt FROM @kona_ddl; EXECUTE kona_stmt; DEALLOCATE PREPARE kona_stmt;
SET @kona_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@kona_schema AND TABLE_NAME='payments' AND INDEX_NAME='idx_payments_school');
SET @kona_ddl = IF(@kona_exists=0, 'ALTER TABLE `payments` ADD INDEX `idx_payments_school` (`school_id`)', 'SELECT ''payments index already exists''');
PREPARE kona_stmt FROM @kona_ddl; EXECUTE kona_stmt; DEALLOCATE PREPARE kona_stmt;

SET @kona_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@kona_schema AND TABLE_NAME='lesson_plans' AND COLUMN_NAME='school_id');
SET @kona_ddl = IF(@kona_exists=0, 'ALTER TABLE `lesson_plans` ADD COLUMN `school_id` INT NULL', 'SELECT ''lesson_plans.school_id already exists''');
PREPARE kona_stmt FROM @kona_ddl; EXECUTE kona_stmt; DEALLOCATE PREPARE kona_stmt;
SET @kona_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@kona_schema AND TABLE_NAME='lesson_plans' AND INDEX_NAME='idx_lesson_plans_school');
SET @kona_ddl = IF(@kona_exists=0, 'ALTER TABLE `lesson_plans` ADD INDEX `idx_lesson_plans_school` (`school_id`)', 'SELECT ''lesson_plans index already exists''');
PREPARE kona_stmt FROM @kona_ddl; EXECUTE kona_stmt; DEALLOCATE PREPARE kona_stmt;

SET FOREIGN_KEY_CHECKS = @kona_previous_foreign_key_checks;

-- Existing schools/users columns and indexes were already present in the export,
-- so this script intentionally does not alter or duplicate them.
