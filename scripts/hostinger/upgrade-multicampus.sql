-- Incremental multisite schema update for an existing MariaDB installation.
-- This file contains no application data. Review preflight-multicampus.sql first.
-- Run each numbered phase separately in phpMyAdmin. MariaDB DDL commits
-- implicitly; stop on the first error and inspect schema before resuming.
-- Do not rerun the entire file after a partial failure.

-- PHASE 1: create immutable business identifiers for both campuses.
CREATE TABLE campuses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(20) NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY campuses_codigo_unique (codigo)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT INTO campuses (codigo, nombre, created_at, updated_at)
VALUES ('CENTRAL', 'Sede Central', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
       ('VALLE', 'Sede Valle', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP);

-- PHASE 2: add nullable columns to preserve rows while backfilling.
ALTER TABLE students ADD campus_id BIGINT UNSIGNED NULL;
ALTER TABLE academic_periods ADD campus_id BIGINT UNSIGNED NULL;
ALTER TABLE academic_history_imports ADD campus_id BIGINT UNSIGNED NULL;

-- Resolve the stable business code dynamically. Never assume a numeric ID.
SET @central_campus_id := (SELECT id FROM campuses WHERE codigo = 'CENTRAL');
UPDATE students SET campus_id = @central_campus_id WHERE campus_id IS NULL;
UPDATE academic_periods SET campus_id = @central_campus_id WHERE campus_id IS NULL;
UPDATE academic_history_imports SET campus_id = @central_campus_id WHERE campus_id IS NULL;

-- PHASE 3: inspect these three values in phpMyAdmin. They must all be zero
-- before executing PHASE 4. If any is nonzero, stop and investigate.
SELECT
    (SELECT COUNT(*) FROM students WHERE campus_id IS NULL) AS students_without_campus,
    (SELECT COUNT(*) FROM academic_periods WHERE campus_id IS NULL) AS periods_without_campus,
    (SELECT COUNT(*) FROM academic_history_imports WHERE campus_id IS NULL) AS imports_without_campus;

-- PHASE 4: apply constraints. Existing period code index is the Laravel name
-- academic_periods_codigo_unique. This replaces it with the campus-scoped key.
ALTER TABLE students
    MODIFY campus_id BIGINT UNSIGNED NOT NULL,
    ADD INDEX students_campus_id_index (campus_id),
    ADD CONSTRAINT students_campus_id_foreign FOREIGN KEY (campus_id)
        REFERENCES campuses (id) ON DELETE RESTRICT;

ALTER TABLE academic_periods
    DROP INDEX academic_periods_codigo_unique,
    MODIFY campus_id BIGINT UNSIGNED NOT NULL,
    ADD UNIQUE KEY academic_periods_campus_codigo_unique (campus_id, codigo),
    ADD CONSTRAINT academic_periods_campus_id_foreign FOREIGN KEY (campus_id)
        REFERENCES campuses (id) ON DELETE RESTRICT,
    ADD INDEX academic_periods_campus_id_index (campus_id);

ALTER TABLE academic_history_imports
    MODIFY campus_id BIGINT UNSIGNED NOT NULL,
    ADD INDEX academic_history_imports_campus_id_index (campus_id),
    ADD CONSTRAINT academic_history_imports_campus_id_foreign FOREIGN KEY (campus_id)
        REFERENCES campuses (id) ON DELETE RESTRICT;

-- PHASE 5: execute only after verify-multicampus.sql has passed. Register the
-- Laravel migration records last; never record a partially completed update.
SET @migration_batch := (SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations);
INSERT INTO migrations (migration, batch) VALUES
    ('2026_12_08_000001_create_campuses_table', @migration_batch),
    ('2026_12_08_000002_add_campus_to_students_and_periods', @migration_batch),
    ('2026_12_08_000003_add_campus_to_academic_history_imports', @migration_batch);
