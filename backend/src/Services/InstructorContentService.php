<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\InstructorActivityRepository;
use CodeLingo\Repositories\LessonRepository;
use CodeLingo\Repositories\PathRepository;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Validator;

/**
 * Business rules for instructors (and admins) managing learning paths and lessons.
 *
 * Ownership rule (spec section 3):
 * - Instructors can view all paths and lessons, and create new ones.
 * - Instructors can edit, publish or delete only content they created.
 * - Admins can edit, publish or delete any content.
 */
final class InstructorContentService
{
    public const DIFFICULTIES = ['beginner', 'intermediate', 'advanced'];

    public function __construct(
        private PathRepository $paths = new PathRepository(),
        private LessonRepository $lessons = new LessonRepository(),
        private InstructorActivityRepository $activity = new InstructorActivityRepository()
    ) {
    }

    /** Dashboard stats and recent activity for the logged-in instructor. */
    public function overview(array $actor): array
    {
        $userId = (int) $actor['id'];

        return [
            'summary'         => $this->paths->instructorSummary($userId),
            'recent_activity' => array_map([self::class, 'formatActivityRow'], $this->activity->recentByUser($userId, 10)),
        ];
    }

    /** All learning paths plus available courses for the create form. */
    public function listPaths(array $actor): array
    {
        $paths = array_map(
            fn (array $row): array => $this->formatPath($row, $actor),
            $this->paths->listAllForInstructor()
        );

        $courses = array_map(
            static fn (array $c): array => [
                'id'            => (int) $c['id'],
                'title'         => $c['title'],
                'language_name' => $c['language_name'],
            ],
            $this->paths->listCourses()
        );

        return ['paths' => $paths, 'courses' => $courses];
    }

    public function createPath(array $actor, array $input): array
    {
        $courses = $this->paths->listCourses();
        if ($courses === []) {
            throw new ApiException('no_course', 'No courses exist yet. Load database/seed.sql first.', 409);
        }

        $v = new Validator($input);
        $courseId = array_key_exists('course_id', $input)
            ? $v->intRange('course_id', 1, 1000000, 'Course')
            : (int) $courses[0]['id'];
        $title = $v->text('title', 3, 200, 'Title');
        $description = $v->optionalText('description', 1000, 'Description');
        $difficulty = $v->inList('difficulty_level', self::DIFFICULTIES, 'Difficulty');
        $orderNo = array_key_exists('order_no', $input) && $input['order_no'] !== '' && $input['order_no'] !== null
            ? $v->intRange('order_no', 1, 9999, 'Order number')
            : null;
        $isPublished = array_key_exists('is_published', $input)
            ? $v->bool('is_published', 'Published')
            : false;
        $v->throwIfFailed();

        if (!$this->paths->courseExists((int) $courseId)) {
            $v->addError('course_id', 'Selected course does not exist.');
            $v->throwIfFailed();
        }

        $finalOrder = $orderNo ?? $this->paths->nextOrderNo((int) $courseId);
        $userId = (int) $actor['id'];

        $id = $this->paths->create(
            (int) $courseId,
            (string) $title,
            $description,
            (string) $difficulty,
            $finalOrder,
            (bool) $isPublished,
            $userId
        );

        $this->activity->log(
            $userId,
            'created',
            'path',
            $id,
            (string) $title,
            $isPublished ? 'Created and published' : 'Created as draft'
        );

        return $this->formatPath((array) $this->paths->findByIdForInstructor($id), $actor);
    }

    public function updatePath(int $pathId, array $actor, array $input): array
    {
        $existing = $this->paths->findByIdForInstructor($pathId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Learning path not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $v = new Validator($input);
        $title = array_key_exists('title', $input)
            ? $v->text('title', 3, 200, 'Title')
            : (string) $existing['title'];
        $description = array_key_exists('description', $input)
            ? $v->optionalText('description', 1000, 'Description')
            : ($existing['description'] === null ? null : (string) $existing['description']);
        $difficulty = array_key_exists('difficulty_level', $input)
            ? $v->inList('difficulty_level', self::DIFFICULTIES, 'Difficulty')
            : (string) $existing['difficulty_level'];
        $orderNo = array_key_exists('order_no', $input)
            ? $v->intRange('order_no', 1, 9999, 'Order number')
            : (int) $existing['order_no'];
        $isPublished = array_key_exists('is_published', $input)
            ? $v->bool('is_published', 'Published')
            : ((int) $existing['is_published'] === 1);
        $v->throwIfFailed();

        $wasPublished = (int) $existing['is_published'] === 1;
        $this->paths->update($pathId, (string) $title, $description, (string) $difficulty, (int) $orderNo, (bool) $isPublished);

        $action = $this->resolveUpdateAction($wasPublished, (bool) $isPublished);
        $this->activity->log((int) $actor['id'], $action, 'path', $pathId, (string) $title);

        return $this->formatPath((array) $this->paths->findByIdForInstructor($pathId), $actor);
    }

    public function deletePath(int $pathId, array $actor): void
    {
        $existing = $this->paths->findByIdForInstructor($pathId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Learning path not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $this->paths->delete($pathId);
        $this->activity->log(
            (int) $actor['id'],
            'deleted',
            'path',
            $pathId,
            (string) $existing['title'],
            'Removed path and its child lessons'
        );
    }

    /** All lessons in a path (including drafts) for the instructor UI. */
    public function listLessonsForPath(int $pathId, array $actor): array
    {
        $path = $this->paths->findByIdForInstructor($pathId);
        if ($path === null) {
            throw new ApiException('not_found', 'Learning path not found.', 404);
        }

        $lessons = array_map(
            fn (array $row): array => $this->formatLessonSummary($row, $actor),
            $this->lessons->listAllForInstructorPath($pathId)
        );

        return [
            'path'    => $this->formatPath($path, $actor),
            'lessons' => $lessons,
        ];
    }

    /** Full lesson (including Markdown body) for viewing or editing. */
    public function getLesson(int $lessonId, array $actor): array
    {
        $row = $this->lessons->findByIdForInstructor($lessonId);
        if ($row === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }

        return $this->formatLessonFull($row, $actor);
    }

    /**
     * Any instructor can add a lesson into an existing path (for example the seeded Java Beginner path).
     * The new lesson belongs to that instructor (created_by = actor id).
     */
    public function createLesson(array $actor, array $input): array
    {
        $v = new Validator($input);
        $pathId = $v->intRange('path_id', 1, 1000000, 'Learning path');
        $title = $v->text('title', 3, 200, 'Title');
        $contentMd = $v->text('content_md', 10, 50000, 'Lesson content');
        $orderNo = array_key_exists('order_no', $input) && $input['order_no'] !== '' && $input['order_no'] !== null
            ? $v->intRange('order_no', 1, 9999, 'Order number')
            : null;
        $xpReward = array_key_exists('xp_reward', $input) && $input['xp_reward'] !== '' && $input['xp_reward'] !== null
            ? $v->intRange('xp_reward', 0, 500, 'XP reward')
            : 10;
        $isPublished = array_key_exists('is_published', $input)
            ? $v->bool('is_published', 'Published')
            : false;
        $v->throwIfFailed();

        $path = $this->paths->findByIdForInstructor((int) $pathId);
        if ($path === null) {
            $v->addError('path_id', 'Selected learning path does not exist.');
            $v->throwIfFailed();
        }

        $finalOrder = $orderNo ?? $this->lessons->nextOrderNo((int) $pathId);
        $userId = (int) $actor['id'];

        $id = $this->lessons->create(
            (int) $pathId,
            (string) $title,
            (string) $contentMd,
            $finalOrder,
            (int) $xpReward,
            (bool) $isPublished,
            $userId
        );

        $this->activity->log(
            $userId,
            'created',
            'lesson',
            $id,
            (string) $title,
            'In path: ' . $path['title'] . ($isPublished ? ' (published)' : ' (draft)')
        );

        return $this->formatLessonFull((array) $this->lessons->findByIdForInstructor($id), $actor);
    }

    public function updateLesson(int $lessonId, array $actor, array $input): array
    {
        $existing = $this->lessons->findByIdForInstructor($lessonId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $v = new Validator($input);
        $title = array_key_exists('title', $input)
            ? $v->text('title', 3, 200, 'Title')
            : (string) $existing['title'];
        $contentMd = array_key_exists('content_md', $input)
            ? $v->text('content_md', 10, 50000, 'Lesson content')
            : (string) $existing['content_md'];
        $orderNo = array_key_exists('order_no', $input)
            ? $v->intRange('order_no', 1, 9999, 'Order number')
            : (int) $existing['order_no'];
        $xpReward = array_key_exists('xp_reward', $input)
            ? $v->intRange('xp_reward', 0, 500, 'XP reward')
            : (int) $existing['xp_reward'];
        $isPublished = array_key_exists('is_published', $input)
            ? $v->bool('is_published', 'Published')
            : ((int) $existing['is_published'] === 1);
        $v->throwIfFailed();

        $wasPublished = (int) $existing['is_published'] === 1;
        $this->lessons->update($lessonId, (string) $title, (string) $contentMd, (int) $orderNo, (int) $xpReward, (bool) $isPublished);

        $action = $this->resolveUpdateAction($wasPublished, (bool) $isPublished);
        $this->activity->log((int) $actor['id'], $action, 'lesson', $lessonId, (string) $title);

        return $this->formatLessonFull((array) $this->lessons->findByIdForInstructor($lessonId), $actor);
    }

    public function deleteLesson(int $lessonId, array $actor): void
    {
        $existing = $this->lessons->findByIdForInstructor($lessonId);
        if ($existing === null) {
            throw new ApiException('not_found', 'Lesson not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $existing['created_by']);

        $this->lessons->delete($lessonId);
        $this->activity->log((int) $actor['id'], 'deleted', 'lesson', $lessonId, (string) $existing['title']);
    }

    private function canEdit(array $actor, int $ownerId): bool
    {
        return $actor['role'] === 'admin' || (int) $actor['id'] === $ownerId;
    }

    private function requireCanEdit(array $actor, int $ownerId): void
    {
        if (!$this->canEdit($actor, $ownerId)) {
            throw new ApiException('forbidden', 'You can only edit content that you created.', 403);
        }
    }

    private function resolveUpdateAction(bool $wasPublished, bool $isPublished): string
    {
        if (!$wasPublished && $isPublished) {
            return 'published';
        }
        if ($wasPublished && !$isPublished) {
            return 'unpublished';
        }
        return 'updated';
    }

    private function formatPath(array $row, array $actor): array
    {
        $ownerId = (int) $row['created_by'];

        return [
            'id'                     => (int) $row['id'],
            'course_id'              => (int) $row['course_id'],
            'course_title'           => $row['course_title'],
            'title'                  => $row['title'],
            'description'            => $row['description'],
            'difficulty_level'       => $row['difficulty_level'],
            'order_no'               => (int) $row['order_no'],
            'is_published'           => (int) $row['is_published'] === 1,
            'created_by'             => $ownerId,
            'author_name'            => $row['author_name'],
            'can_edit'               => $this->canEdit($actor, $ownerId),
            'lesson_count'           => (int) ($row['lesson_count'] ?? 0),
            'published_lesson_count' => (int) ($row['published_lesson_count'] ?? 0),
            'updated_at'             => $row['updated_at'],
        ];
    }

    private function formatLessonSummary(array $row, array $actor): array
    {
        $ownerId = (int) $row['created_by'];

        return [
            'id'             => (int) $row['id'],
            'path_id'        => (int) $row['path_id'],
            'title'          => $row['title'],
            'order_no'       => (int) $row['order_no'],
            'xp_reward'      => (int) $row['xp_reward'],
            'is_published'   => (int) $row['is_published'] === 1,
            'created_by'     => $ownerId,
            'author_name'    => $row['author_name'],
            'can_edit'       => $this->canEdit($actor, $ownerId),
            'question_count' => (int) ($row['question_count'] ?? 0),
            'exercise_count' => (int) ($row['exercise_count'] ?? 0),
            'updated_at'     => $row['updated_at'],
        ];
    }

    private function formatLessonFull(array $row, array $actor): array
    {
        $ownerId = (int) $row['created_by'];

        return [
            'id'           => (int) $row['id'],
            'path_id'      => (int) $row['path_id'],
            'title'        => $row['title'],
            'content_md'   => $row['content_md'],
            'order_no'     => (int) $row['order_no'],
            'xp_reward'    => (int) $row['xp_reward'],
            'is_published' => (int) $row['is_published'] === 1,
            'created_by'   => $ownerId,
            'author_name'  => $row['author_name'],
            'can_edit'     => $this->canEdit($actor, $ownerId),
            'updated_at'   => $row['updated_at'],
        ];
    }

    private static function formatActivityRow(array $row): array
    {
        return [
            'id'           => (int) $row['id'],
            'action'       => $row['action'],
            'entity_type'  => $row['entity_type'],
            'entity_id'    => $row['entity_id'] === null ? null : (int) $row['entity_id'],
            'entity_title' => $row['entity_title'],
            'details'      => $row['details'],
            'created_at'   => $row['created_at'],
        ];
    }
}