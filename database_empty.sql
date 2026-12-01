CREATE DATABASE IF NOT EXISTS `fcms_bishkek`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `fcms_bishkek`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `match_protocols`;
DROP TABLE IF EXISTS `matches`;
DROP TABLE IF EXISTS `training_attendance`;
DROP TABLE IF EXISTS `trainings`;
DROP TABLE IF EXISTS `medical_records`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `players`;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `players` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(120) NOT NULL,
  `birth_year` SMALLINT UNSIGNED NOT NULL,
  `jersey_number` TINYINT UNSIGNED NOT NULL,
  `position` ENUM('ВР', 'ЗЩ', 'ПЗ', 'НП') NOT NULL DEFAULT 'ПЗ',
  `parent_name` VARCHAR(120) NOT NULL DEFAULT '',
  `parent_phone` VARCHAR(40) NOT NULL DEFAULT '',
  `created_at` DATE NOT NULL DEFAULT (CURRENT_DATE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(60) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('coach', 'parent') NOT NULL DEFAULT 'parent',
  `full_name` VARCHAR(120) NOT NULL,
  `player_id` INT UNSIGNED NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_users_player` FOREIGN KEY (`player_id`) REFERENCES `players`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `medical_records` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `player_id` INT UNSIGNED NOT NULL UNIQUE,
  `status` ENUM('ready', 'limited', 'injured') NOT NULL DEFAULT 'ready',
  `injury_type` VARCHAR(180) NOT NULL DEFAULT '',
  `expected_return_date` DATE NULL,
  `notes` TEXT NULL,
  `updated_at` DATE NOT NULL DEFAULT (CURRENT_DATE),
  CONSTRAINT `fk_medical_player` FOREIGN KEY (`player_id`) REFERENCES `players`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trainings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `training_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `location` VARCHAR(160) NOT NULL,
  `topic` VARCHAR(200) NOT NULL,
  `coach_note` TEXT NULL,
  `created_at` DATE NOT NULL DEFAULT (CURRENT_DATE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `training_attendance` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `training_id` INT UNSIGNED NOT NULL,
  `player_id` INT UNSIGNED NOT NULL,
  `status` ENUM('present', 'late', 'excused', 'absent') NOT NULL DEFAULT 'present',
  `comment` VARCHAR(200) NOT NULL DEFAULT '',
  UNIQUE KEY `uq_training_player` (`training_id`, `player_id`),
  CONSTRAINT `fk_att_training` FOREIGN KEY (`training_id`) REFERENCES `trainings`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_player` FOREIGN KEY (`player_id`) REFERENCES `players`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `matches` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `match_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `opponent` VARCHAR(150) NOT NULL,
  `venue_type` ENUM('home', 'away') NOT NULL DEFAULT 'home',
  `location` VARCHAR(160) NOT NULL,
  `goals_for` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `goals_against` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('scheduled', 'completed') NOT NULL DEFAULT 'scheduled',
  `notes` TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `match_protocols` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `match_id` INT UNSIGNED NOT NULL,
  `player_id` INT UNSIGNED NOT NULL,
  `called_up` TINYINT(1) NOT NULL DEFAULT 1,
  `minutes_played` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `goals` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `assists` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `yellow_cards` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `red_cards` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY `uq_match_player` (`match_id`, `player_id`),
  CONSTRAINT `fk_proto_match` FOREIGN KEY (`match_id`) REFERENCES `matches`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_proto_player` FOREIGN KEY (`player_id`) REFERENCES `players`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`username`, `password_hash`, `role`, `full_name`, `player_id`) VALUES
('coach', '$2y$12$bsgzw7ygY52xEII2LPq21.QFSU.Mq3wflLQU7eN6IgPAkiWLPofUO', 'coach', 'Главный тренер', NULL);
