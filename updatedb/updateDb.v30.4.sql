-- Age verification: categories whose videos ask the viewer to confirm their age (CustomizeAdvanced ageVerificationMode).
ALTER TABLE `categories` ADD COLUMN IF NOT EXISTS `age_restricted` TINYINT(1) NULL DEFAULT 0;

UPDATE configurations SET version = '30.4', modified = NOW() WHERE id = 1;
