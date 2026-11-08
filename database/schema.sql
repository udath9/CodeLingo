-- =====================================================================
-- CodeLingo database schema
-- Runs on MySQL 8 and MariaDB 10.x (InnoDB, utf8mb4).
-- DEV ONLY: the DROP statements wipe all data. After go-live we change
-- the database with numbered files in database/migrations instead.
-- Extras beyond the spec: rate_limits table, exercise_test_cases.category.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS
    rate_limits, feedback, user_achievements, achievements, daily_activity,
    xp_events, ai_interactions, exercise_attempt_results, exercise_attempts,
    quiz_attempt_answers, quiz_attempts, lesson_progress, exercise_test_cases,
    coding_exercises, question_options, questions, quizzes, lessons,
    learning_paths, courses, instructor_profiles, learner_stats,
    programming_languages, users;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Identity
-- ---------------------------------------------------------------------

CREATE TABLE users (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                VARCHAR(100)  NOT NULL,
    display_name        VARCHAR(50)   NOT NULL,
    email               VARCHAR(255)  NOT NULL,
    password_hash       VARCHAR(255)  NOT NULL,
    role                ENUM('learner','instructor','admin') NOT NULL DEFAULT 'learner',
    status              ENUM('active','pending','suspended') NOT NULL DEFAULT 'active',
    timezone            VARCHAR(64)   NOT NULL DEFAULT 'Asia/Colombo',
    show_on_leaderboard TINYINT(1)    NOT NULL DEFAULT 1,
    email_verified_at   TIMESTAMP NULL DEFAULT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at          TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_display_name (display_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE learner_stats (
    user_id            BIGINT UNSIGNED NOT NULL,
    total_xp           INT UNSIGNED NOT NULL DEFAULT 0,
    level              INT UNSIGNED NOT NULL DEFAULT 1,
    current_streak     INT UNSIGNED NOT NULL DEFAULT 0,
    longest_streak     INT UNSIGNED NOT NULL DEFAULT 0,
    last_activity_date DATE NULL DEFAULT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_learner_stats_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE programming_languages (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name               VARCHAR(50) NOT NULL,
    slug               VARCHAR(50) NOT NULL,
    judge0_language_id INT UNSIGNED NOT NULL,
    is_active          TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_languages_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE instructor_profiles (
    user_id     BIGINT UNSIGNED NOT NULL,
    language_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id),
    KEY idx_instructor_language (language_id),
    CONSTRAINT fk_instructor_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_instructor_language FOREIGN KEY (language_id) REFERENCES programming_languages (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Content
-- ---------------------------------------------------------------------

CREATE TABLE courses (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    language_id  BIGINT UNSIGNED NOT NULL,
    title        VARCHAR(200) NOT NULL,
    description  TEXT NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_courses_language (language_id),
    CONSTRAINT fk_courses_language FOREIGN KEY (language_id) REFERENCES programming_languages (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE learning_paths (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    course_id        BIGINT UNSIGNED NOT NULL,
    title            VARCHAR(200) NOT NULL,
    description      TEXT NULL,
    difficulty_level ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
    order_no         INT UNSIGNED NOT NULL DEFAULT 1,
    is_published     TINYINT(1) NOT NULL DEFAULT 0,
    created_by       BIGINT UNSIGNED NOT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_paths_course (course_id, order_no),
    KEY idx_paths_created_by (created_by),
    CONSTRAINT fk_paths_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE CASCADE,
    CONSTRAINT fk_paths_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lessons (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    path_id      BIGINT UNSIGNED NOT NULL,
    title        VARCHAR(200) NOT NULL,
    content_md   MEDIUMTEXT NOT NULL,
    order_no     INT UNSIGNED NOT NULL DEFAULT 1,
    xp_reward    SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    created_by   BIGINT UNSIGNED NOT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lessons_path (path_id, order_no),
    KEY idx_lessons_created_by (created_by),
    CONSTRAINT fk_lessons_path FOREIGN KEY (path_id) REFERENCES learning_paths (id) ON DELETE CASCADE,
    CONSTRAINT fk_lessons_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quizzes (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    lesson_id    BIGINT UNSIGNED NOT NULL,
    title        VARCHAR(200) NOT NULL,
    pass_percent TINYINT UNSIGNED NOT NULL DEFAULT 70,
    total_marks  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_quizzes_lesson (lesson_id),   -- a lesson has one quiz
    CONSTRAINT fk_quizzes_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE questions (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    quiz_id          BIGINT UNSIGNED NOT NULL,
    type             ENUM('mcq_single','mcq_multi','fill_blank','output_prediction') NOT NULL,
    prompt_md        TEXT NOT NULL,
    code_snippet     TEXT NULL,
    accepted_answers JSON NULL,                 -- fill_blank / output_prediction
    case_sensitive   TINYINT(1) NOT NULL DEFAULT 0,
    explanation_md   TEXT NULL,
    points           SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    order_no         INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_questions_quiz (quiz_id, order_no),
    CONSTRAINT fk_questions_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE question_options (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    question_id BIGINT UNSIGNED NOT NULL,
    option_text VARCHAR(500) NOT NULL,
    is_correct  TINYINT(1) NOT NULL DEFAULT 0,
    order_no    INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_options_question (question_id, order_no),
    CONSTRAINT fk_options_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coding_exercises (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    lesson_id          BIGINT UNSIGNED NOT NULL,
    title              VARCHAR(200) NOT NULL,
    instructions_md    TEXT NOT NULL,
    starter_code       TEXT NULL,
    language_id        BIGINT UNSIGNED NOT NULL,
    io_mode            ENUM('stdio','function') NOT NULL DEFAULT 'stdio',
    reference_solution MEDIUMTEXT NULL,         -- NEVER sent to learners
    difficulty         ENUM('easy','medium','hard') NOT NULL DEFAULT 'easy',
    xp_reward          SMALLINT UNSIGNED NOT NULL DEFAULT 25,
    time_limit_ms      INT UNSIGNED NOT NULL DEFAULT 5000,
    memory_limit_kb    INT UNSIGNED NOT NULL DEFAULT 262144,
    constraints_json   JSON NULL,               -- {"must_use":[],"must_not_use":[]}
    ai_review_enabled  TINYINT(1) NOT NULL DEFAULT 0,
    is_published       TINYINT(1) NOT NULL DEFAULT 0,
    created_by         BIGINT UNSIGNED NOT NULL,
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_exercises_lesson (lesson_id),
    KEY idx_exercises_language (language_id),
    KEY idx_exercises_created_by (created_by),
    CONSTRAINT fk_exercises_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE,
    CONSTRAINT fk_exercises_language FOREIGN KEY (language_id) REFERENCES programming_languages (id) ON DELETE RESTRICT,
    CONSTRAINT fk_exercises_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exercise_test_cases (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    exercise_id     BIGINT UNSIGNED NOT NULL,
    stdin           TEXT NOT NULL,
    expected_stdout TEXT NOT NULL,
    is_hidden       TINYINT(1) NOT NULL DEFAULT 0,
    weight          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    compare_mode    ENUM('exact','trim','tokens','float_tol') NOT NULL DEFAULT 'trim',
    source          ENUM('manual','ai_suggested') NOT NULL DEFAULT 'manual',
    status          ENUM('draft','approved') NOT NULL DEFAULT 'approved',
    category        VARCHAR(30) NULL,           -- typical / boundary / edge / tricky (shown for hidden tests)
    order_no        INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_tests_exercise (exercise_id, order_no),
    CONSTRAINT fk_tests_exercise FOREIGN KEY (exercise_id) REFERENCES coding_exercises (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Learner activity
-- ---------------------------------------------------------------------

CREATE TABLE lesson_progress (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      BIGINT UNSIGNED NOT NULL,
    lesson_id    BIGINT UNSIGNED NOT NULL,
    status       ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress',
    completed_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_progress_user_lesson (user_id, lesson_id),
    KEY idx_progress_lesson (lesson_id),
    CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_progress_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      BIGINT UNSIGNED NOT NULL,
    quiz_id      BIGINT UNSIGNED NOT NULL,
    score        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    total        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    percent      DECIMAL(5,2) NOT NULL DEFAULT 0,
    passed       TINYINT(1) NOT NULL DEFAULT 0,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_quiz_attempts_user_quiz (user_id, quiz_id),
    KEY idx_quiz_attempts_quiz (quiz_id),
    CONSTRAINT fk_quiz_attempts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_quiz_attempts_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_attempt_answers (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attempt_id     BIGINT UNSIGNED NOT NULL,
    question_id    BIGINT UNSIGNED NOT NULL,
    answer_json    JSON NULL,
    is_correct     TINYINT(1) NOT NULL DEFAULT 0,
    points_awarded SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_attempt_answers_attempt (attempt_id),
    KEY idx_attempt_answers_question (question_id),
    CONSTRAINT fk_attempt_answers_attempt FOREIGN KEY (attempt_id) REFERENCES quiz_attempts (id) ON DELETE CASCADE,
    CONSTRAINT fk_attempt_answers_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exercise_attempts (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        BIGINT UNSIGNED NOT NULL,
    exercise_id    BIGINT UNSIGNED NOT NULL,
    submitted_code TEXT NOT NULL,
    status         ENUM('queued','running','passed','failed','error') NOT NULL DEFAULT 'queued',
    tests_passed   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    tests_total    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    hints_used     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    xp_awarded     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    submitted_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at    TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_ex_attempts_user_ex (user_id, exercise_id),
    KEY idx_ex_attempts_exercise (exercise_id),
    CONSTRAINT fk_ex_attempts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ex_attempts_exercise FOREIGN KEY (exercise_id) REFERENCES coding_exercises (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exercise_attempt_results (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attempt_id    BIGINT UNSIGNED NOT NULL,
    test_case_id  BIGINT UNSIGNED NOT NULL,
    status        ENUM('passed','wrong_answer','runtime_error','compile_error','timeout','memory_limit') NOT NULL,
    actual_stdout TEXT NULL,                    -- truncated to 2 KB by the app
    stderr        TEXT NULL,                    -- truncated by the app
    time_ms       INT UNSIGNED NULL,
    memory_kb     INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_results_attempt (attempt_id),
    KEY idx_results_test (test_case_id),
    CONSTRAINT fk_results_attempt FOREIGN KEY (attempt_id) REFERENCES exercise_attempts (id) ON DELETE CASCADE,
    CONSTRAINT fk_results_test FOREIGN KEY (test_case_id) REFERENCES exercise_test_cases (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ai_interactions (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        BIGINT UNSIGNED NOT NULL,
    attempt_id     BIGINT UNSIGNED NULL,
    exercise_id    BIGINT UNSIGNED NOT NULL,
    kind           ENUM('testgen','hint','rubric','suite_check') NOT NULL,
    model          VARCHAR(64) NOT NULL,
    prompt_version VARCHAR(20) NOT NULL,
    input_tokens   INT UNSIGNED NOT NULL DEFAULT 0,
    output_tokens  INT UNSIGNED NOT NULL DEFAULT 0,
    status         VARCHAR(20) NOT NULL DEFAULT 'ok',
    response_json  JSON NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ai_user_time (user_id, created_at),
    KEY idx_ai_attempt (attempt_id),
    KEY idx_ai_exercise (exercise_id),
    CONSTRAINT fk_ai_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_attempt FOREIGN KEY (attempt_id) REFERENCES exercise_attempts (id) ON DELETE SET NULL,
    CONSTRAINT fk_ai_exercise FOREIGN KEY (exercise_id) REFERENCES coding_exercises (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Gamification and social
-- ---------------------------------------------------------------------

CREATE TABLE xp_events (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    source_type ENUM('lesson','quiz','exercise','badge','streak') NOT NULL,
    source_id   BIGINT UNSIGNED NULL,
    xp          INT NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_xp_user_time (user_id, created_at),
    CONSTRAINT fk_xp_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE daily_activity (
    user_id          BIGINT UNSIGNED NOT NULL,
    activity_date    DATE NOT NULL,
    xp_earned        INT UNSIGNED NOT NULL DEFAULT 0,
    activities_count INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, activity_date),
    CONSTRAINT fk_daily_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE achievements (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name           VARCHAR(100) NOT NULL,
    description    VARCHAR(255) NOT NULL,
    icon           VARCHAR(50) NULL,
    criteria_type  VARCHAR(40) NOT NULL,
    criteria_value INT UNSIGNED NOT NULL DEFAULT 1,
    xp_bonus       SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    PRIMARY KEY (id),
    UNIQUE KEY uq_achievements_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_achievements (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        BIGINT UNSIGNED NOT NULL,
    achievement_id BIGINT UNSIGNED NOT NULL,
    earned_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_achievement (user_id, achievement_id),
    KEY idx_user_ach_achievement (achievement_id),
    CONSTRAINT fk_user_ach_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_ach_achievement FOREIGN KEY (achievement_id) REFERENCES achievements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE feedback (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    BIGINT UNSIGNED NOT NULL,
    lesson_id  BIGINT UNSIGNED NOT NULL,
    message    VARCHAR(1000) NOT NULL,
    rating     TINYINT UNSIGNED NULL,           -- 1 to 5, checked by the app
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_feedback_lesson (lesson_id, created_at),
    KEY idx_feedback_user (user_id),
    CONSTRAINT fk_feedback_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_feedback_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Support: used by the RateLimiter (login, run, submit, hint limits)
-- ---------------------------------------------------------------------

CREATE TABLE rate_limits (
    id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bucket VARCHAR(190) NOT NULL,               -- e.g. "login:email|ip"
    hit_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rate_bucket_time (bucket, hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;