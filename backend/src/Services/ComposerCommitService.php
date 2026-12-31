<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\ComposerSessionRepository;
use CodeLingo\Repositories\InstructorActivityRepository;
use CodeLingo\Repositories\LessonRepository;
use CodeLingo\Services\Ai\ComposerCommitGuard;
use CodeLingo\Services\Ai\ComposerPatchValidator;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Database;
use CodeLingo\Support\LanguageProfileRegistry;
use PDO;
use PDOException;
use Throwable;

/**
 * Commits an AI Curriculum Composer draft bundle into live tables in a single transaction.
 * Supports both "Save as Draft" (publish=false) and "Save & Publish" (publish=true).
 * Repeat commits from the same session update committed_lesson_id in place instead of duplicating.
 */
final class ComposerCommitService
{
    public function __construct(
        private ComposerSessionRepository $sessions = new ComposerSessionRepository(),
        private LessonRepository $lessons = new LessonRepository(),
        private InstructorActivityRepository $activity = new InstructorActivityRepository()
    ) {
    }

    public function commitSession(int $sessionId, array $actor, array $input = []): array
    {
        $session = $this->sessions->findWithContext($sessionId);
        if ($session === null) {
            throw new ApiException('not_found', 'Composer session not found.', 404);
        }

        $actorId = (int) $actor['id'];
        $isAdmin = $actor['role'] === 'admin';
        if (!$isAdmin && $actorId !== (int) $session['created_by']) {
            throw new ApiException('forbidden', 'You can only commit your own composer sessions.', 403);
        }

        $publish = self::parsePublishFlag($input);

        $pathId = (int) $session['path_id'];
        $targetLessonId = $session['target_lesson_id'] !== null
            ? (int) $session['target_lesson_id']
            : ($session['committed_lesson_id'] !== null ? (int) $session['committed_lesson_id'] : null);

        if ($targetLessonId !== null) {
            $existingLesson = $this->lessons->findByIdForInstructor($targetLessonId);
            if ($existingLesson === null) {
                throw new ApiException('not_found', 'The target lesson for this session no longer exists.', 404);
            }
            if ((int) $existingLesson['path_id'] !== $pathId) {
                throw new ApiException('validation_failed', 'Target lesson does not belong to the session path.', 422);
            }
            if (!$isAdmin && $actorId !== (int) $existingLesson['created_by']) {
                throw new ApiException('forbidden', 'You can only update lessons that you created.', 403);
            }
        } elseif (!$isAdmin && $actorId !== (int) $session['path_owner_id']) {
            throw new ApiException('forbidden', 'You can only create lessons inside paths that you created.', 403);
        }

        $languageProfile = LanguageProfileRegistry::forSlug(
            (string) $session['language_slug'],
            (string) $session['language_name']
        );
        $draft = is_array($session['draft']) ? $session['draft'] : ComposerPatchValidator::emptyDraft();
        $lastVerification = is_array($session['last_verification'] ?? null) ? $session['last_verification'] : null;

        $bundle = ComposerCommitGuard::validate(
            $draft,
            $lastVerification,
            $languageProfile,
            (int) $session['judge0_language_id'],
            $publish
        );

        $pdo = Database::connection();
        $pdo->beginTransaction();

        $quizId = null;
        $questionCount = 0;
        $exerciseId = null;
        $testCount = 0;
        $approvedTestCount = 0;
        $lessonAction = $targetLessonId === null ? 'created' : 'updated';

        try {
            // 1. Lesson
            $lessonId = $this->upsertLesson($pdo, $pathId, $targetLessonId, $bundle['lesson'], $publish, $actorId);

            // 2. Quiz & questions
            $quizResult = $this->syncQuiz($pdo, $lessonId, $bundle['quiz'], $targetLessonId !== null);
            $quizId = $quizResult['quiz_id'];
            $questionCount = $quizResult['question_count'];

            // 3. Coding exercise & test cases
            $exResult = $this->syncExercise(
                $pdo,$lessonId,
                (int) $session['language_id'],$bundle['exercise'],
                $bundle['test_cases'],$publish,
                $actorId,$targetLessonId !== null
            );
            $exerciseId =$exResult['exercise_id'];
            $testCount =$exResult['test_count'];
            $approvedTestCount =$exResult['approved_test_count'];

            // 4. Mark session committed and keep draft_json aligned with saved statuses
            $updatedDraft = [
                'lesson'     => $bundle['lesson'],
                'quiz'       => $bundle['quiz'] === null ? null : [
                    'title'        => $bundle['quiz']['title'],
                    'pass_percent' => $bundle['quiz']['pass_percent'],
                    'questions'    => $bundle['quiz']['questions'],
                ],
                'exercise'   => $bundle['exercise'],
                'test_cases' => $bundle['test_cases'],
            ];

            $markStmt =$pdo->prepare(
                "UPDATE composer_sessions
                    SET status = 'committed',
                        committed_lesson_id = :lesson_id,
                        target_lesson_id = COALESCE(target_lesson_id, :target_lesson_id),
                        title = :title,
                        draft_json = :draft_json
                  WHERE id = :id"
            );
            $markStmt->execute([
                'lesson_id'        => $lessonId,
                'target_lesson_id' => $lessonId,
                'title'            => $bundle['lesson']['title'],
                'draft_json'       => json_encode($updatedDraft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'id'               => $sessionId,
            ]);

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {$pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                throw new ApiException(
                    'has_learner_attempts',
                    'Cannot replace quiz questions or test cases that already have learner attempts. Start a new lesson draft instead.',
                    409
                );
            }
            throw $e;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {$pdo->rollBack();
            }
            throw $e;
        }

        // Log after commit so rolled-back attempts never pollute instructor history.
        $parts = [];
        if ($quizId !== null) {$parts[] = "quiz: {$questionCount} Q" . ($questionCount === 1 ? '' : 's');
        }
        if ($exerciseId !== null) {
            $parts[] =$publish
                ? "exercise: {$approvedTestCount} approved test" . ($approvedTestCount === 1 ? '' : 's')
                : "exercise: {$testCount} draft test" . ($testCount === 1 ? '' : 's');
        }
        $detailSuffix =$parts === [] ? '' : ' (' . implode(', ', $parts) . ')';$action = $publish ? 'published' : $lessonAction;
        $summary = ($publish ? 'AI Composer published bundle' : "AI Composer {$lessonAction} draft bundle") . $detailSuffix;

        $this->activity->log(
            $actorId,$action,
            'lesson',
            $lessonId,
            $bundle['lesson']['title'],$summary
        );

        $fresh = (array) $this->sessions->findWithContext($sessionId);

        return [
            'published' => $publish,
            'action'    => $lessonAction,
            'committed' => [
                'lesson_id'           => $lessonId,
                'path_id'             => $pathId,
                'quiz_id'             => $quizId,
                'quiz_questions'      => $questionCount,
                'exercise_id'         => $exerciseId,
                'test_count'          => $testCount,
                'approved_test_count' => $approvedTestCount,
            ],
            'session' => [
                'id'                  => (int) $fresh['id'],
                'path_id'             => (int) $fresh['path_id'],
                'path_title'          => $fresh['path_title'],
                'course_title'        => $fresh['course_title'],
                'target_lesson_id'    => $fresh['target_lesson_id'] === null ? null : (int) $fresh['target_lesson_id'],
                'committed_lesson_id' => $fresh['committed_lesson_id'] === null ? null : (int) $fresh['committed_lesson_id'],
                'language_id'         => (int) $fresh['language_id'],
                'language_name'       => $fresh['language_name'],
                'language_slug'       => $fresh['language_slug'],
                'code_fence'          => $languageProfile['code_fence'],
                'difficulty_level'    => $fresh['difficulty_level'],
                'title'               => $fresh['title'],
                'status'              => $fresh['status'],
                'author_name'         => $fresh['author_name'],
                'updated_at'          => $fresh['updated_at'],
                'draft'               => is_array($fresh['draft']) ?$fresh['draft'] : ComposerPatchValidator::emptyDraft(),
                'messages'            => is_array($fresh['messages']) ?$fresh['messages'] : [],
                'last_verification'   => $fresh['last_verification'] ?? null,
            ],
        ];
    }

    /** @param array{title: string, content_md: string, xp_reward: int} $lesson */
    private function upsertLesson(
        PDO $pdo,
        int $pathId,
        ?int $targetLessonId,
        array $lesson,
        bool $publish,
        int $actorId
    ): int {
        if ($targetLessonId !== null) {$stmt = $pdo->prepare(
                'UPDATE lessons
                    SET title = :title,
                        content_md = :content_md,
                        xp_reward = :xp_reward,
                        is_published = :is_published
                  WHERE id = :id'
            );$stmt->execute([
                'title'        => $lesson['title'],
                'content_md'   => $lesson['content_md'],
                'xp_reward'    => $lesson['xp_reward'],
                'is_published' => $publish ? 1 : 0,
                'id'           => $targetLessonId,
            ]);

            return $targetLessonId;
        }

        $orderStmt =$pdo->prepare('SELECT COALESCE(MAX(order_no), 0) + 1 FROM lessons WHERE path_id = :path_id');
        $orderStmt->execute(['path_id' =>$pathId]);
        $nextOrder = (int)$orderStmt->fetchColumn();

        $insert = $pdo->prepare(
            'INSERT INTO lessons (path_id, title, content_md, order_no, xp_reward, is_published, created_by)
             VALUES (:path_id, :title, :content_md, :order_no, :xp_reward, :is_published, :created_by)'
        );$insert->execute([
            'path_id'      => $pathId,
            'title'        => $lesson['title'],
            'content_md'   => $lesson['content_md'],
            'order_no'     => $nextOrder,
            'xp_reward'    => $lesson['xp_reward'],
            'is_published' => $publish ? 1 : 0,
            'created_by'   => $actorId,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @param array<string,mixed>|null $quiz
     * @return array{quiz_id: ?int, question_count: int}
     */
    private function syncQuiz(PDO $pdo, int $lessonId, ?array $quiz, bool $isRevision): array
    {
        $find = $pdo->prepare('SELECT id FROM quizzes WHERE lesson_id = :lesson_id LIMIT 1');
        $find->execute(['lesson_id' => $lessonId]);
        $existingId = $find->fetchColumn();

        if ($quiz === null) {
            if ($isRevision && $existingId !== false) {
                $this->clearQuizQuestions($pdo, (int) $existingId);
                $delQuiz = $pdo->prepare('DELETE FROM quizzes WHERE id = :id');
                $delQuiz->execute(['id' => (int) $existingId]);
            }
            return ['quiz_id' => null, 'question_count' => 0];
        }

        if ($existingId !== false) {
            $quizId = (int) $existingId;
            $update = $pdo->prepare(
                'UPDATE quizzes SET title = :title, pass_percent = :pass_percent, total_marks = :total_marks WHERE id = :id'
            );
            $update->execute([
                'title'        => $quiz['title'],
                'pass_percent' => $quiz['pass_percent'],
                'total_marks'  => $quiz['total_marks'],
                'id'           => $quizId,
            ]);
            $this->clearQuizQuestions($pdo, $quizId);
        } else {
            $insert = $pdo->prepare(
                'INSERT INTO quizzes (lesson_id, title, pass_percent, total_marks)
                 VALUES (:lesson_id, :title, :pass_percent, :total_marks)'
            );
            $insert->execute([
                'lesson_id'    => $lessonId,
                'title'        => $quiz['title'],
                'pass_percent' => $quiz['pass_percent'],
                'total_marks'  => $quiz['total_marks'],
            ]);
            $quizId = (int) $pdo->lastInsertId();
        }

        $qStmt = $pdo->prepare(
            'INSERT INTO questions
                (quiz_id, type, prompt_md, code_snippet, accepted_answers, case_sensitive, explanation_md, points, order_no)
             VALUES
                (:quiz_id, :type, :prompt_md, :code_snippet, :accepted_answers, :case_sensitive, :explanation_md, :points, :order_no)'
        );
        $optStmt = $pdo->prepare(
            'INSERT INTO question_options (question_id, option_text, is_correct, order_no)
             VALUES (:question_id, :option_text, :is_correct, :order_no)'
        );

        foreach ($quiz['questions'] as $index => $q) {
            $qStmt->execute([
                'quiz_id'          => $quizId,
                'type'             => $q['type'],
                'prompt_md'        => $q['prompt_md'],
                'code_snippet'     => $q['code_snippet'],
                'accepted_answers' => $q['accepted_answers'] === []
                    ? null
                    : json_encode($q['accepted_answers'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'case_sensitive'   => $q['case_sensitive'] ? 1 : 0,
                'explanation_md'   => $q['explanation_md'],
                'points'           => $q['points'],
                'order_no'         => $index + 1,
            ]);
            $questionId = (int) $pdo->lastInsertId();

            foreach ($q['options'] as $optIndex => $opt) {
                $optStmt->execute([
                    'question_id' => $questionId,
                    'option_text' => $opt['text'],
                    'is_correct'  => $opt['is_correct'] ? 1 : 0,
                    'order_no'    => $optIndex + 1,
                ]);
            }
        }

        return ['quiz_id' => $quizId, 'question_count' => count($quiz['questions'])];
    }

    private function clearQuizQuestions(PDO $pdo, int $quizId): void
    {
        $delOpts = $pdo->prepare(
            'DELETE o FROM question_options o
               JOIN questions q ON q.id = o.question_id
              WHERE q.quiz_id = :quiz_id'
        );
        $delOpts->execute(['quiz_id' => $quizId]);

        $delQ = $pdo->prepare('DELETE FROM questions WHERE quiz_id = :quiz_id');
        $delQ->execute(['quiz_id' => $quizId]);
    }

    /**
     * @param array<string,mixed>|null  $exercise
     * @param list<array<string,mixed>> $testCases
     * @return array{exercise_id: ?int, test_count: int, approved_test_count: int}
     */
    private function syncExercise(
        PDO $pdo,
        int $lessonId,
        int $languageId,
        ?array $exercise,
        array $testCases,
        bool $publish,
        int $actorId,
        bool $isRevision
    ): array {
        $find = $pdo->prepare(
            'SELECT id FROM coding_exercises WHERE lesson_id = :lesson_id ORDER BY id ASC LIMIT 1'
        );
        $find->execute(['lesson_id' => $lessonId]);
        $existingId = $find->fetchColumn();

        if ($exercise === null) {
            if ($isRevision && $existingId !== false) {
                $delTests = $pdo->prepare('DELETE FROM exercise_test_cases WHERE exercise_id = :exercise_id');
                $delTests->execute(['exercise_id' => (int) $existingId]);
                $delEx = $pdo->prepare('DELETE FROM coding_exercises WHERE id = :id');
                $delEx->execute(['id' => (int) $existingId]);
            }
            return ['exercise_id' => null, 'test_count' => 0, 'approved_test_count' => 0];
        }

        if ($existingId !== false) {
            $exerciseId = (int) $existingId;
            $update = $pdo->prepare(
                'UPDATE coding_exercises
                    SET title = :title,
                        instructions_md = :instructions_md,
                        starter_code = :starter_code,
                        language_id = :language_id,
                        reference_solution = :reference_solution,
                        difficulty = :difficulty,
                        xp_reward = :xp_reward,
                        time_limit_ms = :time_limit_ms,
                        memory_limit_kb = :memory_limit_kb,
                        is_published = :is_published
                  WHERE id = :id'
            );
            $update->execute([
                'title'              => $exercise['title'],
                'instructions_md'    => $exercise['instructions_md'],
                'starter_code'       => $exercise['starter_code'],
                'language_id'        => $languageId,
                'reference_solution' => $exercise['reference_solution'],
                'difficulty'         => $exercise['difficulty'],
                'xp_reward'          => $exercise['xp_reward'],
                'time_limit_ms'      => $exercise['time_limit_ms'],
                'memory_limit_kb'    => $exercise['memory_limit_kb'],
                'is_published'       => $publish ? 1 : 0,
                'id'                 => $exerciseId,
            ]);

            $delTests = $pdo->prepare('DELETE FROM exercise_test_cases WHERE exercise_id = :exercise_id');
            $delTests->execute(['exercise_id' => $exerciseId]);
        } else {
            $insert = $pdo->prepare(
                "INSERT INTO coding_exercises
                    (lesson_id, title, instructions_md, starter_code, language_id, io_mode,
                     reference_solution, difficulty, xp_reward, time_limit_ms, memory_limit_kb,
                     is_published, created_by)
                 VALUES
                    (:lesson_id, :title, :instructions_md, :starter_code, :language_id, 'stdio',
                     :reference_solution, :difficulty, :xp_reward, :time_limit_ms, :memory_limit_kb,
                     :is_published, :created_by)"
            );
            $insert->execute([
                'lesson_id'          => $lessonId,
                'title'              => $exercise['title'],
                'instructions_md'    => $exercise['instructions_md'],
                'starter_code'       => $exercise['starter_code'],
                'language_id'        => $languageId,
                'reference_solution' => $exercise['reference_solution'],
                'difficulty'         => $exercise['difficulty'],
                'xp_reward'          => $exercise['xp_reward'],
                'time_limit_ms'      => $exercise['time_limit_ms'],
                'memory_limit_kb'    => $exercise['memory_limit_kb'],
                'is_published'       => $publish ? 1 : 0,
                'created_by'         => $actorId,
            ]);
            $exerciseId = (int) $pdo->lastInsertId();
        }

        $tStmt = $pdo->prepare(
            'INSERT INTO exercise_test_cases
                (exercise_id, stdin, expected_stdout, is_hidden, weight, compare_mode, source, status, category, order_no)
             VALUES
                (:exercise_id, :stdin, :expected_stdout, :is_hidden, :weight, :compare_mode, :source, :status, :category, :order_no)'
        );

        $approvedCount = 0;
        foreach ($testCases as $index => $t) {
            if ($t['status'] === 'approved') {
                $approvedCount++;
            }
            $tStmt->execute([
                'exercise_id'     => $exerciseId,
                'stdin'           => $t['stdin'],
                'expected_stdout' => $t['expected_stdout'],
                'is_hidden'       => $t['is_hidden'] ? 1 : 0,
                'weight'          => $t['weight'],
                'compare_mode'    => $t['compare_mode'],
                'source'          => $t['source'],
                'status'          => $t['status'],
                'category'        => $t['category'],
                'order_no'        => $index + 1,
            ]);
        }

        return [
            'exercise_id'         => $exerciseId,
            'test_count'          => count($testCases),
            'approved_test_count' => $approvedCount,
        ];
    }

    private static function parsePublishFlag(array $input): bool
    {
        if (!array_key_exists('publish', $input) || $input['publish'] === null) {
            return false;
        }
        if (is_bool($input['publish'])) {
            return $input['publish'];
        }
        if ($input['publish'] === 1 || $input['publish'] === 0) {
            return $input['publish'] === 1;
        }

        throw new ApiException(
            'validation_failed',
            'Please fix the highlighted fields.',
            422,
            ['publish' => 'Publish flag must be true or false.']
        );
    }
}