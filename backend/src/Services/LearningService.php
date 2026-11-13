<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\LessonRepository;
use CodeLingo\Repositories\PathRepository;
use CodeLingo\Repositories\ProgressRepository;
use CodeLingo\Support\ApiException;

/** Business rules for browsing paths and lessons and completing lessons. */
final class LearningService
{
    public function __construct(
        private PathRepository $paths = new PathRepository(),
        private LessonRepository $lessons = new LessonRepository(),
        private ProgressRepository $progress = new ProgressRepository()
    ) {
    }

    /** All published paths with this learner's progress counts. */
    public function listPaths(int $userId): array
    {
        $result = [];

        foreach ($this->paths->listPublishedWithProgress($userId) as $row) {
            $result[] = [
                'id'               => (int) $row['id'],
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
                'title'            => $path['title'],
                'description'      => $path['description'],
                'difficulty_level' => $path['difficulty_level'],
            ],
            'lessons'        => $lessons,
            'next_lesson_id' => $nextLessonId,
        ];
    }

    /** A lesson's content. Locked lessons are refused. */
    public function getLesson(int $lessonId, int $userId): array
    {
        $lesson = $this->lessons->findPublishedById($lessonId);
        if ($lesson === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }

        $list = $this->lessonsWithStatus((int) $lesson['path_id'], $userId);

        $index = null;
        foreach ($list as $i => $entry) {
            if ($entry['id'] === $lessonId) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }

        $entry = $list[$index];
        if ($entry['status'] === 'locked') {
            throw new ApiException('lesson_locked', 'Finish the previous lesson first.', 403);
        }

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
            'exercise_count' => $entry['exercise_count'],
            'prev_lesson_id' => $list[$index - 1]['id'] ?? null,
            'next_lesson_id' => $list[$index + 1]['id'] ?? null,
        ];
    }

    /** Marks a lesson completed if the learner has finished everything the lesson requires. */
    public function completeLesson(int $lessonId, int $userId): array
    {
        $data = $this->getLesson($lessonId, $userId); // also checks that the lesson exists and is unlocked

        if ($data['lesson']['status'] !== 'completed') {
            if ($data['has_quiz'] && !$this->progress->hasPassedQuiz($userId, $lessonId)) {
                throw new ApiException('quiz_not_passed', 'Pass the quiz for this lesson first.', 409);
            }
            if ($data['exercise_count'] > 0 && $this->progress->countUnpassedExercises($userId, $lessonId) > 0) {
                throw new ApiException('exercises_not_passed', 'Pass all coding exercises for this lesson first.', 409);
            }

            $this->progress->markCompleted($userId, $lessonId);
            // Phase 4: award lesson XP, update streak and badges here (one transaction).
        }

        return [
            'lesson_id'      => $lessonId,
            'status'         => 'completed',
            'next_lesson_id' => $data['next_lesson_id'],
        ];
    }

    /** Lessons of a path in the shape the API returns. */
    private function lessonsWithStatus(int $pathId, int $userId): array
    {
        $rows = LessonStatusCalculator::annotate($this->lessons->listForPath($pathId, $userId));

        return array_map(static fn (array $row): array => [
            'id'             => (int) $row['id'],
            'title'          => $row['title'],
            'order_no'       => (int) $row['order_no'],
            'xp_reward'      => (int) $row['xp_reward'],
            'status'         => $row['status'],
            'has_quiz'       => (int) $row['has_quiz'] > 0,
            'exercise_count' => (int) $row['exercise_count'],
        ], $rows);
    }
}