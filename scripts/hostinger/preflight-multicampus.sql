-- Read-only preflight for an existing production installation.
-- Run in phpMyAdmin after selecting the application database. Do not proceed if
-- the database name, server version, schema or migration state is unexpected.

SELECT DATABASE() AS selected_database, VERSION() AS server_version,
       @@character_set_database AS database_charset,
       @@collation_database AS database_collation,
       @@sql_mode AS sql_mode;

SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'users', 'students', 'academic_periods', 'courses', 'course_prerequisites',
      'academic_histories', 'pre_enrollment_requests', 'pre_enrollment_details',
      'pre_enrollment_windows', 'pre_enrollment_revisions',
      'pre_enrollment_validations', 'academic_history_imports', 'migrations', 'campuses'
  )
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME IN ('students', 'academic_periods', 'academic_history_imports') AND COLUMN_NAME = 'campus_id')
       OR (TABLE_NAME = 'academic_periods' AND COLUMN_NAME = 'codigo'))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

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
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
ORDER BY TRIGGER_NAME;

SELECT migration, batch
FROM migrations
WHERE migration IN (
    '2026_12_08_000001_create_campuses_table',
    '2026_12_08_000002_add_campus_to_students_and_periods',
    '2026_12_08_000003_add_campus_to_academic_history_imports'
)
ORDER BY migration;

SELECT 'users' AS table_name, COUNT(*) AS row_count FROM users
UNION ALL SELECT 'students', COUNT(*) FROM students
UNION ALL SELECT 'academic_periods', COUNT(*) FROM academic_periods
UNION ALL SELECT 'courses', COUNT(*) FROM courses
UNION ALL SELECT 'course_prerequisites', COUNT(*) FROM course_prerequisites
UNION ALL SELECT 'academic_histories', COUNT(*) FROM academic_histories
UNION ALL SELECT 'pre_enrollment_requests', COUNT(*) FROM pre_enrollment_requests
UNION ALL SELECT 'pre_enrollment_details', COUNT(*) FROM pre_enrollment_details
UNION ALL SELECT 'pre_enrollment_windows', COUNT(*) FROM pre_enrollment_windows
UNION ALL SELECT 'pre_enrollment_revisions', COUNT(*) FROM pre_enrollment_revisions
UNION ALL SELECT 'pre_enrollment_validations', COUNT(*) FROM pre_enrollment_validations
UNION ALL SELECT 'academic_history_imports', COUNT(*) FROM academic_history_imports;

-- Partial-state indicators. Any mix of existing/missing columns, rows, indexes
-- or migration records requires a manual review before an upgrade is attempted.
SELECT
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'campus_id') AS students_campus_column,
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'academic_periods' AND COLUMN_NAME = 'campus_id') AS periods_campus_column,
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'academic_history_imports' AND COLUMN_NAME = 'campus_id') AS imports_campus_column,
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'campuses') AS campuses_table,
    (SELECT COUNT(*) FROM migrations WHERE migration IN (
        '2026_12_08_000001_create_campuses_table',
        '2026_12_08_000002_add_campus_to_students_and_periods',
        '2026_12_08_000003_add_campus_to_academic_history_imports'
    )) AS campus_migration_rows;
