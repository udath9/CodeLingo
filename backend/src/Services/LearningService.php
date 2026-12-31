<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\ExerciseRepository;
use CodeLingo\Repositories\LessonRepository;
use CodeLingo\Repositories\PathRepository;
use CodeLingo\Repositories\ProgressRepository;
use CodeLingo\Support\ApiException;

/** Business rules for browsing paths and lessons and completing lessons. */
final class LearningService
{
    /** @var array<int,bool> */
    private array $staffCache = [];

    public function __construct(
        private PathRepository $paths = new PathRepository(),
        private LessonRepository $lessons = new LessonRepository(),
        private ProgressRepository $progress = new ProgressRepository(),
        private GamificationService $gamification = new GamificationService(),
        private ExerciseRepository $exercises = new ExerciseRepository()
    ) {
    }

    /** All published paths with course/language metadata and this user's progress counts. */
    public function listPaths(int $userId): array
    {
        $result = [];

        foreach ($this->paths->listPublishedWithProgress($userId) as $row) {
            $result[] = [
                'id'               => (int) $row['id'],
                'course_id'        => (int) $row['course_id'],
                'course_title'     => $row['course_title'],
                'language_id'      => (int) $row['language_id'],
                'language_name'    => $row['language_name'],
                'language_slug'    => $row['language_slug'],
                'title'            => $row['title'],
                'description'      => $row['description'],
                'difficulty_level' => $row['difficulty_level'],
                'lesson_count'     => (int) $row['lesson_count'],
                'completed_count'  => (int) $row['completed_count'],
            ];
        }

        return $result;
    }

    /** One path with its lessons (and their locked/available/completed status). */
    public function getPath(int $pathId, int $userId): array
    {
        $path = $this->paths->findPublishedById($pathId);
        if ($path === null) {
            throw new ApiException('not_found', 'Learning path not found.', 404);
        }

        $isStaff = $this->isStaff($userId);
        $lessons = $this->lessonsWithStatus($pathId, $userId);

        // The "Continue learning" target: the first lesson that is open but not finished.
        $nextLessonId = null;
        foreach ($lessons as $lesson) {
            if ($lesson['status'] === 'available') {
                $nextLessonId = $lesson['id'];
                break;
            }
        }

        return [
            'path' => [
                'id'               => (int) $path['id'],
                'course_id'        => (int) $path['course_id'],
                'course_title'     => $path['course_title'],
                'language_id'      => (int) $path['language_id'],
                'language_name'    => $path['language_name'],
                'language_slug'    => $path['language_slug'],
                'title'            => $path['title'],
                'description'      => $path['description'],
                'difficulty_level' => $path['difficulty_level'],
            ],
            'lessons'          => $lessons,
            'next_lesson_id'   => $nextLessonId,
            'preview_unlocked' => $isStaff,
        ];
    }

    /** A lesson's content. Locked lessons are refused for learners (always unlocked for staff). */
    public function getLesson(int $lessonId, int $userId): array
    {
        $lesson = $this->lessons->findPublishedById($lessonId);
        if ($lesson === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }

        $context = $this->locate((int) $lesson['path_id'], $lessonId, $userId);
        $entry = $context['entry'];

        return [
            'lesson' => [
                'id'         => $lessonId,
                'path_id'    => (int) $lesson['path_id'],
                'title'      => $lesson['title'],
                'content_md' => $lesson['content_md'],
                'xp_reward'  => $entry['xp_reward'],
                'status'     => $entry['status'],
            ],
            'has_quiz'       => $entry['has_quiz'],
            'quiz_id'        => $entry['quiz_id'],
            'exercise_count' => $entry['exercise_count'],
            'exercises'      => $this->exercises->listForLesson($lessonId, $userId),
            'prev_lesson_id' => $context['prev_lesson_id'],
            'next_lesson_id' => $context['next_lesson_id'],
        ];
    }

    /**
     * Checks that a lesson exists and is unlocked for this user (throws 404 or 403 otherwise).
     * Returns the lesson's list entry plus the ids of the previous and next lessons.
     *
     * @return array{entry: array<string,mixed>, prev_lesson_id: ?int, next_lesson_id: ?int}
     */
    public function lessonContext(int $lessonId, int $userId): array
    {
        $pathId = $this->lessons->findPathId($lessonId);
        if ($pathId === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }

        return $this->locate($pathId, $lessonId, $userId);
    }

    /**
     * The "Complete lesson" button. Only lessons without a quiz or exercises can be completed this way.
     * Pays the lesson XP (once) and returns what was earned.
     */
    public function completeLesson(int $lessonId, int $userId): array
    {
        $context = $this->lessonContext($lessonId, $userId);
        $entry = $context['entry'];

        if ($entry['status'] !== 'completed') {
            if ($entry['has_quiz'] && !$this->progress->hasPassedQuiz($userId, $lessonId)) {
                throw new ApiException('quiz_not_passed', 'Pass the quiz for this lesson first.', 409);
            }
            if ($entry['exercise_count'] > 0 && $this->progress->countUnpassedExercises($userId, $lessonId) > 0) {
                throw new ApiException('exercises_not_passed', 'Pass all coding exercises for this lesson first.', 409);
            }

            $this->progress->markCompleted($userId, $lessonId);
        }

        // The ledger makes this safe to repeat: XP is only ever paid once per lesson.
        $rewards = $this->gamification->award($userId, [
            GamificationService::lessonEvent($lessonId, $entry['xp_reward']),
        ]);

        return [
            'lesson_id'      => $lessonId,
            'status'         => 'completed',
            'next_lesson_id' => $context['next_lesson_id'],
            'rewards'        => $rewards,
        ];
    }

    /**
     * Called after a quiz or exercise is passed. A lesson is complete when its quiz is passed and
     * all its coding exercises are passed. Any $extraEvents (for example the quiz XP) are paid in the
     * same award as the lesson XP, so the learner gets one combined summary.
     *
     * @param list<array<string,mixed>> $extraEvents
     * @return array{completed: bool, next_lesson_id: ?int, rewards: ?array<string,mixed>}
     */
    public function completeIfRequirementsMet(int $lessonId, int $userId, array $extraEvents = []): array
    {
        $context = $this->lessonContext($lessonId, $userId);
        $entry = $context['entry'];
        $completed = $entry['status'] === 'completed';

        if (!$completed) {
            $quizOk = $entry['quiz_id'] === null || $this->progress->hasPassedQuiz($userId, $lessonId);
            $exercisesOk = $entry['exercise_count'] === 0
                || $this->progress->countUnpassedExercises($userId, $lessonId) === 0;

            if ($quizOk && $exercisesOk) {
                $this->progress->markCompleted($userId, $lessonId);
                $completed = true;
            }
        }

        $events = $extraEvents;
        if ($completed) {
            $events[] = GamificationService::lessonEvent($lessonId, $entry['xp_reward']);
        }

        return [
            'completed'      => $completed,
            'next_lesson_id' => $context['next_lesson_id'],
            'rewards'        => $events === [] ? null : $this->gamification->award($userId, $events),
        ];
    }

    /**
     * Finds a lesson inside its path's list and refuses locked or unknown lessons.
     *
     * @return array{entry: array<string,mixed>, prev_lesson_id: ?int, next_lesson_id: ?int}
     */
    private function locate(int $pathId, int $lessonId, int $userId): array
    {
        $list = $this->lessonsWithStatus($pathId, $userId);

        foreach ($list as $index => $entry) {
            if ($entry['id'] !== $lessonId) {
                continue;
            }
            if ($entry['status'] === 'locked') {
                throw new ApiException('lesson_locked', 'Finish the previous lesson first.', 403);
            }

            return [
                'entry'          => $entry,
                'prev_lesson_id' => $list[$index - 1]['id'] ?? null,
                'next_lesson_id' => $list[$index + 1]['id'] ?? null,
            ];
        }

        throw new ApiException('not_found', 'Lesson not found.', 404);
    }

    /** Lessons of a path in the shape the API returns. Staff users see all published lessons unlocked. */
    private function lessonsWithStatus(int $pathId, int $userId): array
    {
        $isStaff = $this->isStaff($userId);
        $rows = LessonStatusCalculator::annotate($this->lessons->listForPath($pathId, $userId));

        return array_map(static fn (array $row): array => [
            'id'             => (int) $row['id'],
            'title'          => $row['title'],
            'order_no'       => (int) $row['order_no'],
            'xp_reward'      => (int) $row['xp_reward'],
            'status'         => ($isStaff && $row['status'] === 'locked') ? 'available' : $row['status'],
            'quiz_id'        => $row['quiz_id'] === null ? null : (int) $row['quiz_id'],
            'has_quiz'       => $row['quiz_id'] !== null,
            'exercise_count' => (int) $row['exercise_count'],
        ], $rows);
    }

    private function isStaff(int $userId): bool
    {
        if (!array_key_exists($userId, $this->staffCache)) {
            $this->staffCache[$userId] = $this->paths->isStaffUser($userId);
        }

        return $this->staffCache[$userId];
    }
}