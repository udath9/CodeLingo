-- Phase 10A: AI Curriculum Composer sessions + allow composer logs in ai_interactions.

CREATE TABLE IF NOT EXISTS composer_sessions (
    id                     BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    path_id                BIGINT UNSIGNED NOT NULL,
    target_lesson_id       BIGINT UNSIGNED NULL,
    language_id            BIGINT UNSIGNED NOT NULL,
    difficulty_level       ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
    title                  VARCHAR(200) NOT NULL,
    draft_json             LONGTEXT NOT NULL,
    messages_json          LONGTEXT NOT NULL,
    last_verification_json LONGTEXT NULL,
    status                 ENUM('drafting','committed') NOT NULL DEFAULT 'drafting',
    committed_lesson_id    BIGINT UNSIGNED NULL,
    created_by             BIGINT UNSIGNED NOT NULL,
    created_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_composer_actor_updated (created_by, updated_at),
    KEY idx_composer_path (path_id),

    CONSTRAINT fk_composer_path
        FOREIGN KEY (path_id) REFERENCES learning_paths(id) ON DELETE CASCADE,
    CONSTRAINT fk_composer_target_lesson
        FOREIGN KEY (target_lesson_id) REFERENCES lessons(id) ON DELETE SET NULL,
    CONSTRAINT fk_composer_committed_lesson
        FOREIGN KEY (committed_lesson_id) REFERENCES lessons(id) ON DELETE SET NULL,
    CONSTRAINT fk_composer_language
        FOREIGN KEY (language_id) REFERENCES programming_languages(id),
    CONSTRAINT fk_composer_creator
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Allow ai_interactions to log composer calls (before a coding_exercises row exists).
ALTER TABLE ai_interactions
    MODIFY COLUMN exercise_id BIGINT UNSIGNED NULL,
    MODIFY COLUMN kind ENUM('testgen','hint','rubric','suite_check','composer') NOT NULL;