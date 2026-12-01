USE `fcms_bishkek`;

ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('superadmin', 'coach', 'parent') NOT NULL DEFAULT 'parent',
  ADD COLUMN IF NOT EXISTS `status` ENUM('active', 'pending', 'blocked') NOT NULL DEFAULT 'active' AFTER `role`,
  ADD COLUMN IF NOT EXISTS `last_login_at` DATETIME NULL AFTER `player_id`;

INSERT IGNORE INTO `users` (`username`, `password_hash`, `role`, `status`, `full_name`, `player_id`) VALUES
('superadmin', '$2y$12$bsgzw7ygY52xEII2LPq21.QFSU.Mq3wflLQU7eN6IgPAkiWLPofUO', 'superadmin', 'active', 'Суперадмин клуба', NULL);
