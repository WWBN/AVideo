CREATE TABLE IF NOT EXISTS `CustomizeAdvanced_age_verifications` (
  `users_id` INT NOT NULL,
  `policy_hash` CHAR(64) NOT NULL,
  `session_id` CHAR(36) DEFAULT NULL,
  `vendor_data` CHAR(64) NOT NULL,
  `session_url` TEXT DEFAULT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'required',
  `provider_status` VARCHAR(32) NOT NULL DEFAULT '',
  `receipt` TEXT DEFAULT NULL,
  `created` DATETIME NOT NULL,
  `modified` DATETIME NOT NULL,
  `expires` DATETIME DEFAULT NULL,
  PRIMARY KEY (`users_id`, `policy_hash`),
  UNIQUE KEY `session_id` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
