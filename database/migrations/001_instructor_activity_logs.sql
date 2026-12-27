-- Migration 001: audit log of instructor actions (shown on Admin -> Instructor History).
-- Safe to run on an existing database without wiping any data.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS instructor_activity_logs (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      BIGINT UNSIGNED NOT NULL,
    action       VARCHAR(40)  NOT NULL,          -- created, updated, published, unpublished, deleted
    entity_type  VARCHAR(40)  NOT NULL,          -- path, lesson, quiz, question, exercise, test_case
    entity_id    BIGINT UNSIGNED NULL,
    entity_title VARCHAR(200) NOT NULL,
    details      VARCHAR(255) NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activity_user_time (user_id, created_at),
    KEY idx_activity_entity (entity_type, entity_id),
    KEY idx_activity_time (created_at),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;