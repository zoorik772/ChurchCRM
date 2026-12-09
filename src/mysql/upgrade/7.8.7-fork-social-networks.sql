-- Social profiles that work in Russia. Telegram, MAX and VKontakte are added
-- for people and for families; the retired per_Twitter / per_LinkedIn columns
-- stay in the table untouched (no longer edited or displayed), so no data is
-- lost and a later release can drop them on its own.
-- Every ADD is guarded so a run that died midway can be replayed from the start.
--
-- BEGIN: person_per social profiles
SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'person_per' AND COLUMN_NAME = 'per_Telegram') > 0,
    'DO 0',
    'ALTER TABLE `person_per` ADD COLUMN `per_Telegram` varchar(50) DEFAULT NULL AFTER `per_Facebook`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'person_per' AND COLUMN_NAME = 'per_Max') > 0,
    'DO 0',
    'ALTER TABLE `person_per` ADD COLUMN `per_Max` varchar(50) DEFAULT NULL AFTER `per_Telegram`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'person_per' AND COLUMN_NAME = 'per_VK') > 0,
    'DO 0',
    'ALTER TABLE `person_per` ADD COLUMN `per_VK` varchar(50) DEFAULT NULL AFTER `per_Max`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;
-- END: person_per social profiles

-- BEGIN: family_fam social profiles
SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_fam' AND COLUMN_NAME = 'fam_Facebook') > 0,
    'DO 0',
    'ALTER TABLE `family_fam` ADD COLUMN `fam_Facebook` varchar(50) DEFAULT NULL AFTER `fam_HomePhone`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_fam' AND COLUMN_NAME = 'fam_Telegram') > 0,
    'DO 0',
    'ALTER TABLE `family_fam` ADD COLUMN `fam_Telegram` varchar(50) DEFAULT NULL AFTER `fam_Facebook`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_fam' AND COLUMN_NAME = 'fam_Max') > 0,
    'DO 0',
    'ALTER TABLE `family_fam` ADD COLUMN `fam_Max` varchar(50) DEFAULT NULL AFTER `fam_Telegram`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_fam' AND COLUMN_NAME = 'fam_VK') > 0,
    'DO 0',
    'ALTER TABLE `family_fam` ADD COLUMN `fam_VK` varchar(50) DEFAULT NULL AFTER `fam_Max`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;
-- END: family_fam social profiles
