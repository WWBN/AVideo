CREATE TABLE IF NOT EXISTS `CustomizeAdvanced_age_verification_audit` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `users_id` INT NOT NULL,
  `admin_users_id` INT NOT NULL,
  `policy_hash` CHAR(64) NOT NULL,
  `action` VARCHAR(24) NOT NULL,
  `reason` VARCHAR(500) NOT NULL,
  `created` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_policy_history` (`users_id`, `policy_hash`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
