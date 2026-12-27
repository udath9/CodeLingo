<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\AchievementRepository;
use CodeLingo\Repositories\AdminStatsRepository;
use CodeLingo\Repositories\InstructorActivityRepository;
use CodeLingo\Repositories\UserRepository;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Validator;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;

/** Business rules for the admin dashboard: users, achievements, platform stats and instructor history. */
final class AdminService
{
    public const ROLES = ['learner', 'instructor', 'admin'];
    public const STATUSES = ['active', 'pending', 'suspended'];
    public const ACTIVITY_ENTITIES = ['path', 'lesson', 'quiz', 'question', 'exercise', 'test_case'];
    public const ACTIVITY_ACTIONS = ['created', 'updated', 'published', 'unpublished', 'deleted'];

    /** Criteria types supported by GamificationRules. */
    public const CRITERIA_TYPES = [
        'lessons_completed'       => 'Lessons completed',
        'quizzes_passed'          => 'Quizzes passed',
        'perfect_quiz'            => 'Perfect quiz (100%)',
        'exercises_passed'        => 'Coding exercises passed',
        'exercise_after_failures' => 'Pass exercise after N failures',
        'streak_days'             => 'Daily streak (days)',
        'level'                   => 'Reach level',
        'paths_completed'         => 'Learning paths completed',
    ];

    public function __construct(
        private UserRepository $users = new UserRepository(),
        private AchievementRepository $achievements = new AchievementRepository(),
        private AdminStatsRepository $stats = new AdminStatsRepository(),
        private InstructorActivityRepository $activity = new InstructorActivityRepository()
    ) {
    }

    /** Paginated, searchable user list for the admin table. */
    public function listUsers(string $search, string $role, string $status, int $page, int $limit): array
    {
        $search = trim($search);
        $roleFilter = in_array($role, self::ROLES, true) ? $role : null;
        $statusFilter = in_array($status, self::STATUSES, true) ? $status : null;
        $page = max(1, $page);
        $limit = max(1, min(100, $limit));

        $result = $this->users->searchForAdmin($search, $roleFilter, $statusFilter, $page, $limit);
        $total = $result['total'];

        return [
            'users' => array_map([self::class, 'formatAdminUser'], $result['users']),
            'pagination' => [
                'page'        => $page,
                'limit'       => $limit,
                'total'       => $total,
                'total_pages' => max(1, (int) ceil($total / $limit)),
            ],
        ];
    }

    /** Changes a user's role and/or status with guardrails against locking out admins. */
    public function updateUser(int $targetId, int $adminId, array $input): array
    {
        $target = $this->users->findById($targetId);
        if ($target === null) {
            throw new ApiException('not_found', 'User not found.', 404);
        }

        $v = new Validator($input);
        $newRole = array_key_exists('role', $input)
            ? $v->inList('role', self::ROLES, 'Role')
            : (string) $target['role'];
        $newStatus = array_key_exists('status', $input)
            ? $v->inList('status', self::STATUSES, 'Status')
            : (string) $target['status'];
        $v->throwIfFailed();

        if ($targetId === $adminId) {
            if ($newRole !== 'admin') {
                throw new ApiException('cannot_demote_self', 'You cannot remove your own admin role.', 409);
            }
            if ($newStatus !== 'active') {
                throw new ApiException('cannot_suspend_self', 'You cannot suspend your own account.', 409);
            }
        }

        $wasActiveAdmin = $target['role'] === 'admin' && $target['status'] === 'active';
        $staysActiveAdmin = $newRole === 'admin' && $newStatus === 'active';
        if ($wasActiveAdmin && !$staysActiveAdmin && $this->users->countActiveAdmins() <= 1) {
            throw new ApiException('last_admin', 'At least one active admin must remain.', 409);
        }

        $this->users->updateRoleAndStatus($targetId, (string) $newRole, (string) $newStatus);

        if ($newRole === 'instructor') {
            $this->users->ensureInstructorProfile($targetId);
        }

        $updated = (array) $this->users->findById($targetId);

        return self::formatAdminUser($updated);
    }

    /** Soft-deletes and anonymises another user. */
    public function deleteUser(int $targetId, int $adminId): void
    {
        if ($targetId === $adminId) {
            throw new ApiException(
                'cannot_delete_self',
                'You cannot delete your own account from the admin panel.',
                409
            );
        }

        $target = $this->users->findById($targetId);
        if ($target === null) {
            throw new ApiException('not_found', 'User not found.', 404);
        }

        if ($target['role'] === 'admin' && $target['status'] === 'active' && $this->users->countActiveAdmins() <= 1) {
            throw new ApiException('last_admin', 'Cannot delete the last active admin.', 409);
        }

        $this->users->softDeleteAndAnonymize($targetId);
    }

    /** All achievements plus the list of supported criteria types for dropdowns. */
    public function listAchievements(): array
    {
        $rows = $this->achievements->listAllWithEarnedCount();

        $criteriaTypes = [];
        foreach (self::CRITERIA_TYPES as $key => $label) {
            $criteriaTypes[] = ['value' => $key, 'label' => $label];
        }

        return [
            'achievements'   => array_map([self::class, 'formatAchievement'], $rows),
            'criteria_types' => $criteriaTypes,
        ];
    }

    public function createAchievement(array $input): array
    {
        $data = $this->validateAchievement($input, null);

        try {
            $id = $this->achievements->create(
                $data['name'],
                $data['description'],
                $data['icon'],
                $data['criteria_type'],
                $data['criteria_value'],
                $data['xp_bonus']
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ApiException('conflict', 'An achievement with that name already exists.', 409);
            }
            throw $e;
        }

        return self::formatAchievement((array) $this->achievements->findById($id));
    }

    public function updateAchievement(int $id, array $input): array
    {
        if ($this->achievements->findById($id) === null) {
            throw new ApiException('not_found', 'Achievement not found.', 404);
        }

        $data = $this->validateAchievement($input, $id);

        try {
            $this->achievements->update(
                $id,
                $data['name'],
                $data['description'],
                $data['icon'],
                $data['criteria_type'],
                $data['criteria_value'],
                $data['xp_bonus']
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ApiException('conflict', 'An achievement with that name already exists.', 409);
            }
            throw $e;
        }

        return self::formatAchievement((array) $this->achievements->findById($id));
    }

    public function deleteAchievement(int $id): void
    {
        if (!$this->achievements->delete($id)) {
            throw new ApiException('not_found', 'Achievement not found.', 404);
        }
    }

    /** Platform overview statistics (weekly activity starts Monday in Asia/Colombo). */
    public function getStats(): array
    {
        $nowColombo = new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo'));
        $isoDay = (int) $nowColombo->format('N'); // 1 = Monday .. 7 = Sunday
        $weekStart = $nowColombo->modify('-' . ($isoDay - 1) . ' days')->format('Y-m-d');
        $monthStartUtc = gmdate('Y-m-01 00:00:00');

        return [
            'users'      => $this->stats->userCounts($weekStart),
            'learning'   => $this->stats->learningCounts(),
            'ai'         => $this->stats->aiCounts($monthStartUtc),
            'week_start' => $weekStart,
        ];
    }

    /** Paginated audit trail of instructor content actions. */
    public function listInstructorHistory(
        string $search,
        string $entityType,
        string $action,
        int $page,
        int $limit
    ): array {
        $search = trim($search);
        $entityFilter = in_array($entityType, self::ACTIVITY_ENTITIES, true) ? $entityType : null;
        $actionFilter = in_array($action, self::ACTIVITY_ACTIONS, true) ? $action : null;
        $page = max(1, $page);
        $limit = max(1, min(100, $limit));

        $result = $this->activity->searchForAdmin($search, $entityFilter, $actionFilter, $page, $limit);
        $total = $result['total'];

        $logs = array_map(static fn (array $row): array => [
            'id'                 => (int) $row['id'],
            'user_id'            => (int) $row['user_id'],
            'actor_display_name' => $row['actor_display_name'],
            'actor_role'         => $row['actor_role'],
            'action'             => $row['action'],
            'entity_type'        => $row['entity_type'],
            'entity_id'          => $row['entity_id'] === null ? null : (int) $row['entity_id'],
            'entity_title'       => $row['entity_title'],
            'details'            => $row['details'],
            'created_at'         => $row['created_at'],
        ], $result['logs']);

        return [
            'logs' => $logs,
            'pagination' => [
                'page'        => $page,
                'limit'       => $limit,
                'total'       => $total,
                'total_pages' => max(1, (int) ceil($total / $limit)),
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function validateAchievement(array $input, ?int $excludeId): array
    {
        $v = new Validator($input);
        $name = $v->text('name', 2, 100, 'Name');
        $description = $v->text('description', 5, 255, 'Description');
        $icon = $v->optionalText('icon', 50, 'Icon');
        $criteriaType = $v->inList('criteria_type', array_keys(self::CRITERIA_TYPES), 'Criteria type');
        $criteriaValue = $v->intRange('criteria_value', 1, 10000, 'Target value');
        $xpBonus = $v->intRange('xp_bonus', 0, 500, 'XP bonus');
        $v->throwIfFailed();

        if ($this->achievements->nameExists((string) $name, $excludeId)) {
            $v->addError('name', 'An achievement with this name already exists.');
            $v->throwIfFailed();
        }

        return [
            'name'           => (string) $name,
            'description'    => (string) $description,
            'icon'           => $icon,
            'criteria_type'  => (string) $criteriaType,
            'criteria_value' => (int) $criteriaValue,
            'xp_bonus'       => (int) $xpBonus,
        ];
    }

    private static function formatAdminUser(array $row): array
    {
        return [
            'id'                  => (int) $row['id'],
            'name'                => $row['name'],
            'display_name'        => $row['display_name'],
            'email'               => $row['email'],
            'role'                => $row['role'],
            'status'              => $row['status'],
            'timezone'            => $row['timezone'],
            'show_on_leaderboard' => (int) ($row['show_on_leaderboard'] ?? 1) === 1,
            'total_xp'            => (int) ($row['total_xp'] ?? 0),
            'level'               => (int) ($row['level'] ?? 1),
            'created_at'          => $row['created_at'],
        ];
    }

    private static function formatAchievement(array $row): array
    {
        return [
            'id'             => (int) $row['id'],
            'name'           => $row['name'],
            'description'    => $row['description'],
            'icon'           => $row['icon'],
            'criteria_type'  => $row['criteria_type'],
            'criteria_value' => (int) $row['criteria_value'],
            'xp_bonus'       => (int) $row['xp_bonus'],
            'earned_count'   => (int) ($row['earned_count'] ?? 0),
        ];
    }
}