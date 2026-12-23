-- MoodLAP Database Schema & Seed Data
-- Lightweight Moodle-Boost Quiz Revision Platform (ILAP)
-- Engine: MySQL 8.x / MariaDB, Charset: utf8mb4

CREATE DATABASE IF NOT EXISTS `moodlap`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `moodlap`;

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(60) NOT NULL,
    `email` VARCHAR(120) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `fullname` VARCHAR(120) NOT NULL,
    `study_mode` TINYINT(1) NOT NULL DEFAULT 0,
    `lang` VARCHAR(5) NOT NULL DEFAULT 'vi',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `question_categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = shared sample bank, non-NULL = personal study space',
    `name` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_qcat_user` (`user_id`),
    CONSTRAINT `fk_qcat_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `questions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = shared sample question, non-NULL = personal question',
    `category_id` INT UNSIGNED NULL DEFAULT NULL,
    `qtype` ENUM('single', 'multiple', 'truefalse') NOT NULL DEFAULT 'single',
    `question_text` TEXT NOT NULL,
    `explanation` TEXT NULL,
    `default_mark` DECIMAL(6,2) NOT NULL DEFAULT 1.00,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_questions_user` (`user_id`),
    KEY `idx_questions_cat` (`category_id`),
    CONSTRAINT `fk_questions_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_questions_cat` FOREIGN KEY (`category_id`) REFERENCES `question_categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `question_options` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `question_id` INT UNSIGNED NOT NULL,
    `option_text` TEXT NOT NULL,
    `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_qopt_question` (`question_id`),
    CONSTRAINT `fk_qopt_question` FOREIGN KEY (`question_id`) REFERENCES `questions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quizzes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = shared sample course quiz, non-NULL = personal self-study quiz',
    `course_name` VARCHAR(150) NOT NULL DEFAULT 'Không gian tự học',
    `title` VARCHAR(200) NOT NULL,
    `description` TEXT NULL,
    `time_limit_minutes` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = unlimited',
    `max_grade` DECIMAL(6,2) NOT NULL DEFAULT 10.00,
    `allow_review_answers` TINYINT(1) NOT NULL DEFAULT 1,
    `shuffle_questions` TINYINT(1) NOT NULL DEFAULT 0,
    `shuffle_options` TINYINT(1) NOT NULL DEFAULT 1,
    `due_date` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_quizzes_user` (`user_id`),
    CONSTRAINT `fk_quizzes_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quiz_questions` (
    `quiz_id` INT UNSIGNED NOT NULL,
    `question_id` INT UNSIGNED NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `mark` DECIMAL(6,2) NOT NULL DEFAULT 1.00,
    PRIMARY KEY (`quiz_id`, `question_id`),
    KEY `idx_qq_question` (`question_id`),
    CONSTRAINT `fk_qq_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qq_question` FOREIGN KEY (`question_id`) REFERENCES `questions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quiz_attempts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `quiz_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `attempt_number` INT UNSIGNED NOT NULL DEFAULT 1,
    `status` ENUM('inprogress', 'finished') NOT NULL DEFAULT 'inprogress',
    `sum_marks` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `max_marks` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `scaled_grade` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `finished_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_qa_quiz_user` (`quiz_id`, `user_id`),
    KEY `idx_qa_user` (`user_id`),
    CONSTRAINT `fk_qa_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qa_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quiz_attempt_answers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `attempt_id` INT UNSIGNED NOT NULL,
    `question_id` INT UNSIGNED NOT NULL,
    `slot_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `option_order_json` TEXT NULL,
    `selected_options_json` TEXT NULL,
    `is_flagged` TINYINT(1) NOT NULL DEFAULT 0,
    `state` ENUM('todo', 'correct', 'partial', 'incorrect', 'unanswered') NOT NULL DEFAULT 'todo',
    `mark_earned` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `max_mark` DECIMAL(8,4) NOT NULL DEFAULT 1.0000,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_qaa_attempt_question` (`attempt_id`, `question_id`),
    CONSTRAINT `fk_qaa_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `quiz_attempts`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qaa_question` FOREIGN KEY (`question_id`) REFERENCES `questions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quiz_retry_sessions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `quiz_id` INT UNSIGNED NOT NULL,
    `source_attempt_id` INT UNSIGNED NOT NULL,
    `parent_id` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = direct from quiz attempt, >0 = follow-up retry round',
    `status` ENUM('inprogress', 'finished') NOT NULL DEFAULT 'inprogress',
    `total_questions` INT UNSIGNED NOT NULL DEFAULT 0,
    `correct_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `finished_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_qrs_user_quiz` (`user_id`, `quiz_id`),
    KEY `idx_qrs_source` (`source_attempt_id`),
    CONSTRAINT `fk_qrs_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qrs_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qrs_attempt` FOREIGN KEY (`source_attempt_id`) REFERENCES `quiz_attempts`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quiz_retry_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `retry_session_id` INT UNSIGNED NOT NULL,
    `question_id` INT UNSIGNED NOT NULL,
    `slot_order` INT UNSIGNED NOT NULL DEFAULT 1,
    `option_order_json` TEXT NULL,
    `selected_options_json` TEXT NULL,
    `checked` TINYINT(1) NOT NULL DEFAULT 0,
    `state` ENUM('todo', 'correct', 'partial', 'incorrect', 'unanswered') NOT NULL DEFAULT 'todo',
    `mark_earned` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `max_mark` DECIMAL(8,4) NOT NULL DEFAULT 1.0000,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_qri_session_question` (`retry_session_id`, `question_id`),
    CONSTRAINT `fk_qri_session` FOREIGN KEY (`retry_session_id`) REFERENCES `quiz_retry_sessions`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qri_question` FOREIGN KEY (`question_id`) REFERENCES `questions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `study_time_daily` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `quiz_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `study_date` DATE NOT NULL,
    `duration_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_std_user_quiz_date` (`user_id`, `quiz_id`, `study_date`),
    KEY `idx_std_user_date` (`user_id`, `study_date`),
    CONSTRAINT `fk_std_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `study_time_hourly` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `study_date` DATE NOT NULL,
    `hour_slot` TINYINT UNSIGNED NOT NULL COMMENT '0-23',
    `duration_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sth_user_date_hour` (`user_id`, `study_date`, `hour_slot`),
    CONSTRAINT `fk_sth_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
