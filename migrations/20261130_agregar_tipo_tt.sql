SET @tipo_tt_existe = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'TT'
      AND COLUMN_NAME = 'TipoTT'
);

SET @migration_sql = IF(
    @tipo_tt_existe = 0,
    'ALTER TABLE TT ADD COLUMN TipoTT ENUM(''TT1'', ''TT2'', ''TT-R'') NOT NULL DEFAULT ''TT1'' AFTER NumeroTT',
    'DO 0'
);
PREPARE migration_stmt FROM @migration_sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;
