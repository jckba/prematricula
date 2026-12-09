-- Read-only verification after upgrade-multicampus.sql.
-- Review every result before reopening application traffic.

SELECT DATABASE() AS selected_database, VERSION() AS server_version;

SELECT id, codigo, nombre FROM campuses ORDER BY codigo;

SELECT
    (SELECT COUNT(*) FROM students) AS students_total,
    (SELECT COUNT(*) FROM students s JOIN campuses c ON c.id = s.campus_id WHERE c.codigo = 'CENTRAL') AS students_central,
    (SELECT COUNT(*) FROM students s JOIN campuses c ON c.id = s.campus_id WHERE c.codigo = 'VALLE') AS students_valle,
    (SELECT COUNT(*) FROM students WHERE campus_id IS NULL) AS students_without_campus,
    (SELECT COUNT(*) FROM academic_periods) AS periods_total,
    (SELECT COUNT(*) FROM academic_periods p JOIN campuses c ON c.id = p.campus_id WHERE c.codigo = 'CENTRAL') AS periods_central,
    (SELECT COUNT(*) FROM academic_periods p JOIN campuses c ON c.id = p.campus_id WHERE c.codigo = 'VALLE') AS periods_valle,
    (SELECT COUNT(*) FROM academic_periods WHERE campus_id IS NULL) AS periods_without_campus,
    (SELECT COUNT(*) FROM academic_history_imports) AS imports_total,
    (SELECT COUNT(*) FROM academic_history_imports i JOIN campuses c ON c.id = i.campus_id WHERE c.codigo = 'CENTRAL') AS imports_central,
    (SELECT COUNT(*) FROM academic_history_imports i JOIN campuses c ON c.id = i.campus_id WHERE c.codigo = 'VALLE') AS imports_valle,
    (SELECT COUNT(*) FROM academic_history_imports WHERE campus_id IS NULL) AS imports_without_campus;

SELECT campus_id, codigo, COUNT(*) AS duplicate_count
FROM academic_periods
GROUP BY campus_id, codigo
HAVING COUNT(*) > 1;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('students', 'academic_periods', 'academic_history_imports')
  AND COLUMN_NAME = 'campus_id'
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('students', 'academic_periods', 'academic_history_imports')
GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
ORDER BY TABLE_NAME, INDEX_NAME;

SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('students', 'academic_periods', 'academic_history_imports')
  AND REFERENCED_TABLE_NAME = 'campuses'
ORDER BY TABLE_NAME, CONSTRAINT_NAME;

SELECT migration, batch
FROM migrations
WHERE migration IN (
    '2026_12_08_000001_create_campuses_table',
    '2026_12_08_000002_add_campus_to_students_and_periods',
    '2026_12_08_000003_add_campus_to_academic_history_imports'
)
ORDER BY migration;

SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
ORDER BY TRIGGER_NAME;
