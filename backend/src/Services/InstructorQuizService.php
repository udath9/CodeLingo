<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\InstructorActivityRepository;
use CodeLingo\Repositories\InstructorQuizRepository;
use CodeLingo\Repositories\LessonRepository;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\QuizQuestionValidator;
use CodeLingo\Support\Validator;
use PDOException;

/**
 * Business rules for instructors (and admins) creating and editing quizzes and questions.
 * Ownership follows the parent lesson: instructors edit only lessons they created; admins edit all.
 */
final class InstructorQuizService
{
    public function __construct(
        private LessonRepository $lessons = new LessonRepository(),
        private InstructorQuizRepository $quizzes = new InstructorQuizRepository(),
        private InstructorActivityRepository $activity = new InstructorActivityRepository()
    ) {
    }

    /** Returns the lesson summary, its quiz (or null) and all questions with answers. */
    public function getLessonQuiz(int $lessonId, array $actor): array
    {
        $lesson = $this->lessons->findByIdForInstructor($lessonId);
        if ($lesson === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }

        $canEdit = $this->canEdit($actor, (int) $lesson['created_by']);
        $quizRow = $this->quizzes->findByLessonId($lessonId);

        $quiz = $quizRow === null ? null : self::formatQuiz($quizRow);
        $questions = $quizRow === null
            ? []
            : $this->quizzes->listQuestionsWithOptions((int) $quizRow['id']);

        return [
            'lesson' => [
                'id'          => (int) $lesson['id'],
                'path_id'     => (int) $lesson['path_id'],
                'title'       => $lesson['title'],
                'author_name' => $lesson['author_name'],
                'can_edit'    => $canEdit,
            ],
            'quiz'      => $quiz,
            'questions' => $questions,
        ];
    }

    public function createQuiz(array $actor, array $input): array
    {
        $v = new Validator($input);
        $lessonId = $v->intRange('lesson_id', 1, 1000000, 'Lesson');
        $title = $v->text('title', 3, 200, 'Quiz title');
        $passPercent = array_key_exists('pass_percent', $input) && $input['pass_percent'] !== '' && $input['pass_percent'] !== null
            ? $v->intRange('pass_percent', 1, 100, 'Pass mark')
            : 70;
        $v->throwIfFailed();

        $lesson = $this->lessons->findByIdForInstructor((int) $lessonId);
        if ($lesson === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $lesson['created_by']);

        if ($this->quizzes->findByLessonId((int) $lessonId) !== null) {
            throw new ApiException('conflict', 'This lesson already has a quiz.', 409);
        }

        try {
            $quizId = $this->quizzes->createQuiz((int) $lessonId, (string) $title, (int) $passPercent);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ApiException('conflict', 'This lesson already has a quiz.', 409);
            }
            throw $e;
        }

        $this->activity->log(
            (int) $actor['id'],
            'created',
            'quiz',
            $quizId,
            (string) $title,
            'Pass mark: ' . (int) $passPercent . '%'
        );

        return self::formatQuiz((array) $this->quizzes->findByLessonId((int) $lessonId));
    }

    public function updateQuiz(int $quizId, array $actor, array $input): array
    {
        $existing = $this->quizzes->findQuizWithOwner($quizId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Quiz not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $v = new Validator($input);
        $title = array_key_exists('title', $input)
            ? $v->text('title', 3, 200, 'Quiz title')
            : (string) $existing['title'];
        $passPercent = array_key_exists('pass_percent', $input)
            ? $v->intRange('pass_percent', 1, 100, 'Pass mark')
            : (int) $existing['pass_percent'];
        $v->throwIfFailed();

        $this->quizzes->updateQuiz($quizId, (string) $title, (int) $passPercent);
        $this->activity->log(
            (int) $actor['id'],
            'updated',
            'quiz',
            $quizId,
            (string) $title,
            'Pass mark: ' . (int) $passPercent . '%'
        );

        return self::formatQuiz((array) $this->quizzes->findQuizWithOwner($quizId));
    }

    public function deleteQuiz(int $quizId, array $actor): void
    {
        $existing = $this->quizzes->findQuizWithOwner($quizId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Quiz not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $this->quizzes->deleteQuiz($quizId);
        $this->activity->log((int) $actor['id'], 'deleted', 'quiz', $quizId, (string) $existing['title']);
    }

    public function createQuestion(int $quizId, array $actor, array $input): array
    {
        $quiz = $this->quizzes->findQuizWithOwner($quizId);
        if ($quiz === null) {
            throw new ApiException('not_found', 'Quiz not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $quiz['created_by']);

        $data = QuizQuestionValidator::validate($input, true);
        $orderNo = $data['order_no'] ?? $this->quizzes->nextQuestionOrderNo($quizId);

        $questionId = $this->quizzes->createQuestion($quizId, $data, $orderNo);
        $this->activity->log(
            (int) $actor['id'],
            'created',
            'question',
            $questionId,
            self::shortTitle($data['prompt_md']),
            'In quiz: ' . $quiz['title'] . ' (' . $data['type'] . ')'
        );

        return [
            'question' => (array) $this->quizzes->findQuestionFull($questionId),
            'quiz'     => self::formatQuiz((array) $this->quizzes->findQuizWithOwner($quizId)),
        ];
    }

    public function updateQuestion(int $questionId, array $actor, array $input): array
    {
        $existing = $this->quizzes->findQuestionWithOwner($questionId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Question not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $data = QuizQuestionValidator::validate($input, true);
        $orderNo = $data['order_no'] ?? (int) $existing['order_no'];
        $quizId = (int) $existing['quiz_id'];

        $this->quizzes->updateQuestion($questionId, $quizId, $data, $orderNo);
        $this->activity->log(
            (int) $actor['id'],
            'updated',
            'question',
            $questionId,
            self::shortTitle($data['prompt_md']),
            'In quiz: ' . $existing['quiz_title']
        );

        return [
            'question' => (array) $this->quizzes->findQuestionFull($questionId),
            'quiz'     => self::formatQuiz((array) $this->quizzes->findQuizWithOwner($quizId)),
        ];
    }

    public function deleteQuestion(int $questionId, array $actor): array
    {
        $existing = $this->quizzes->findQuestionWithOwner($questionId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Question not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $quizId = (int) $existing['quiz_id'];
        $this->quizzes->deleteQuestion($questionId, $quizId);
        $this->activity->log(
            (int) $actor['id'],
            'deleted',
            'question',
            $questionId,
            self::shortTitle((string) $existing['prompt_md']),
            'From quiz: ' . $existing['quiz_title']
        );

        return [
            'deleted' => true,
            'id'      => $questionId,
            'quiz'    => self::formatQuiz((array) $this->quizzes->findQuizWithOwner($quizId)),
        ];
    }

    private function canEdit(array $actor, int $ownerId): bool
    {
        return $actor['role'] === 'admin' || (int) $actor['id'] === $ownerId;
    }

    private function requireCanEdit(array $actor, int $ownerId): void
    {
        if (!$this->canEdit($actor, $ownerId)) {
            throw new ApiException('forbidden', 'You can only edit quizzes for lessons that you created.', 403);
        }
    }

    private static function formatQuiz(array $row): array
    {
        return [
            'id'           => (int) $row['id'],
            'lesson_id'    => (int) $row['lesson_id'],
            'title'        => $row['title'],
            'pass_percent' => (int) $row['pass_percent'],
            'total_marks'  => (int) $row['total_marks'],
        ];
    }

    private static function shortTitle(string $prompt): string
    {
        $singleLine = trim((string) preg_replace('/\s+/', ' ', $prompt));

        return mb_strlen($singleLine) > 80 ? mb_substr($singleLine, 0, 77) . '...' : $singleLine;
    }
}