-- Group meeting address and its map coordinates. A group shows on the map page
-- as a separate layer; the coordinates are found when the address is saved.
-- Every ADD is guarded so a run that died midway can be replayed from the start.
--
-- BEGIN: group_grp address and coordinates
SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'group_grp' AND COLUMN_NAME = 'grp_Address1') > 0,
    'DO 0',
    'ALTER TABLE `group_grp` ADD COLUMN `grp_Address1` varchar(255) DEFAULT NULL AFTER `grp_Description`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'group_grp' AND COLUMN_NAME = 'grp_City') > 0,
    'DO 0',
    'ALTER TABLE `group_grp` ADD COLUMN `grp_City` varchar(50) DEFAULT NULL AFTER `grp_Address1`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'group_grp' AND COLUMN_NAME = 'grp_Latitude') > 0,
    'DO 0',
    'ALTER TABLE `group_grp` ADD COLUMN `grp_Latitude` double DEFAULT NULL AFTER `grp_City`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'group_grp' AND COLUMN_NAME = 'grp_Longitude') > 0,
    'DO 0',
    'ALTER TABLE `group_grp` ADD COLUMN `grp_Longitude` double DEFAULT NULL AFTER `grp_Latitude`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;

SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'group_grp' AND COLUMN_NAME = 'grp_GeocodeTriedAt') > 0,
    'DO 0',
    'ALTER TABLE `group_grp` ADD COLUMN `grp_GeocodeTriedAt` timestamp NULL DEFAULT NULL AFTER `grp_Longitude`'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;
-- END: group_grp address and coordinates
