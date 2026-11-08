-- Starting data: language, three DEV test accounts, the Java course and path, and the badges.
-- DEV ONLY: all three test accounts use the password  CodeLingo-dev-1
-- Before go-live, delete or change these accounts (checklist in spec section 17.7).

SET NAMES utf8mb4;

INSERT INTO programming_languages (id, name, slug, judge0_language_id, is_active) VALUES
(1, 'Java', 'java', 62, 1);   -- 62 = Java in Judge0 CE; we confirm this in the sandbox phase

INSERT INTO users (id, name, display_name, email, password_hash, role, status) VALUES
(1, 'Site Admin',      'admin',       'admin@codelingo.local',      '$2y$10$I21PMJBXqkCtAawLMYKYUel/5vf7KwN0jS8eoJwj..I.1wBnsB9hG', 'admin',      'active'),
(2, 'Test Instructor', 'instructor1', 'instructor@codelingo.local', '$2y$10$m4UnYVbQL0xtrTsC20Sq9eW2zd03WYceA99PWdOtwDhRAgJCx6k9W', 'instructor', 'active'),
(3, 'Test Learner',    'learner1',    'learner@codelingo.local',    '$2y$10$VJfL8NttGJ3VhPcy3FLQler99ivn4S4bHYeP2YEIw7CSU7dB5G/7a', 'learner',    'active');

-- Everyone gets a stats row (admins and instructors can learn too).
INSERT INTO learner_stats (user_id) VALUES (1), (2), (3);

INSERT INTO instructor_profiles (user_id, language_id) VALUES (2, 1);

INSERT INTO courses (id, language_id, title, description, is_published) VALUES
(1, 1, 'Java Programming', 'Learn Java from zero with short lessons, quizzes and coding exercises.', 1);

INSERT INTO learning_paths (id, course_id, title, description, difficulty_level, order_no, is_published, created_by) VALUES
(1, 1, 'Java Beginner', 'Your first steps in Java: variables, decisions, loops, methods and arrays.', 'beginner', 1, 1, 1);

INSERT INTO achievements (name, description, icon, criteria_type, criteria_value, xp_bonus) VALUES
('First Steps',        'Complete your first lesson',                    '👣', 'lessons_completed',        1, 10),
('Quiz Starter',       'Pass your first quiz',                          '📝', 'quizzes_passed',           1, 10),
('Perfect Score',      'Score 100% on a quiz',                          '💯', 'perfect_quiz',             1, 20),
('First Bug Squashed', 'Pass your first coding exercise',               '🐛', 'exercises_passed',         1, 20),
('Debugger',           'Pass 10 coding exercises',                      '🔧', 'exercises_passed',        10, 40),
('Persistent',         'Pass an exercise after 3 or more failed tries', '💪', 'exercise_after_failures',  3, 30),
('On Fire',            'Keep a 3-day streak',                           '🔥', 'streak_days',              3, 20),
('Week Warrior',       'Keep a 7-day streak',                           '⚔️', 'streak_days',              7, 30),
('Monthly Master',     'Keep a 30-day streak',                          '👑', 'streak_days',             30, 50),
('Level 5',            'Reach level 5',                                 '⭐', 'level',                    5, 30),
('Path Finisher',      'Complete a whole learning path',                '🏆', 'paths_completed',          1, 50);