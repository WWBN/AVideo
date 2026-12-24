CREATE TABLE IF NOT EXISTS `loginsocialplatforms_usage` (
    `day` DATE NOT NULL,
    `provider` VARCHAR(32) NOT NULL,
    `event` VARCHAR(16) NOT NULL,
    `account` CHAR(64) NOT NULL DEFAULT '',
    `hits` BIGINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`day`, `provider`, `event`, `account`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
