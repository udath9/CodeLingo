<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;
use PDO;
use Throwable;

/** All SQL about users lives here. Always prepared statements. */
final class UserRepository
{
    /** A user by id (no password hash), or null if missing or deleted. */
    public function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name, display_name, email, role, status, timezone, show_on_leaderboard, created_at
               FROM users
              WHERE id = :id AND deleted_at IS NULL
              LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** A user by email INCLUDING the password hash. Only the login flow may use this. */
    public function findForLogin(string $email): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name, display_name, email, password_hash, role, status, timezone, show_on_leaderboard
               FROM users
              WHERE email = :email AND deleted_at IS NULL
              LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Only for password verification (change password / delete own account). */
    public function findPasswordHash(int $id): ?string
    {
        $stmt = Database::connection()->prepare(
            'SELECT password_hash FROM users WHERE id = :id AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();

        return is_string($hash) ? $hash : null;
    }

    public function emailExists(string $email): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);

        return $stmt->fetchColumn() !== false;
    }

    public function displayNameExists(string $displayName): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM users WHERE display_name = :display_name LIMIT 1');
        $stmt->execute(['display_name' => $displayName]);

        return $stmt->fetchColumn() !== false;
    }

    /** Checks if another user already uses this display name. */
    public function displayNameExistsExcept(string $displayName, int $excludeUserId): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM users WHERE display_name = :display_name AND id <> :id LIMIT 1'
        );
        $stmt->execute(['display_name' => $displayName, 'id' => $excludeUserId]);

        return $stmt->fetchColumn() !== false;
    }

    /** Creates a learner and their stats row together (all or nothing). Returns the new id. */
    public function createLearner(string $name, string $displayName, string $email, string $passwordHash): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users (name, display_name, email, password_hash, role, status)
                 VALUES (:name, :display_name, :email, :password_hash, 'learner', 'active')"
            );
            $stmt->execute([
                'name'          => $name,
                'display_name'  => $displayName,
                'email'         => $email,
                'password_hash' => $passwordHash,
            ]);
            $userId = (int) $pdo->lastInsertId();

            $stats = $pdo->prepare('INSERT INTO learner_stats (user_id) VALUES (:user_id)');
            $stats->execute(['user_id' => $userId]);

            $pdo->commit();

            return $userId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Updates a user's own profile settings. */
    public function updateProfile(
        int $id,
        string $name,
        string $displayName,
        string $timezone,
        bool $showOnLeaderboard
    ): void {
        $stmt = Database::connection()->prepare(
            'UPDATE users
                SET name = :name,
                    display_name = :display_name,
                    timezone = :timezone,
                    show_on_leaderboard = :show_on_leaderboard
              WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([
            'name'                => $name,
            'display_name'        => $displayName,
            'timezone'            => $timezone,
            'show_on_leaderboard' => $showOnLeaderboard ? 1 : 0,
            'id'                  => $id,
        ]);
    }

    /** Replaces the user's password hash. */
    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET password_hash = :hash WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['hash' => $passwordHash, 'id' => $id]);
    }

    /**
     * Soft-deletes and anonymises a user row so foreign keys on authored content stay intact,
     * while freeing up the user's original email and display name.
     */
    public function softDeleteAndAnonymize(int $id): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE users
                SET name = 'Deleted User',
                    display_name = :anon_display,
                    email = :anon_email,
                    password_hash = '',
                    status = 'suspended',
                    show_on_leaderboard = 0,
                    deleted_at = :deleted_at
              WHERE id = :id AND deleted_at IS NULL"
        );
        $stmt->execute([
            'anon_display' => 'deleted_' . $id,
            'anon_email'   => 'deleted_' . $id . '@deleted.local',
            'deleted_at'   => gmdate('Y-m-d H:i:s'),
            'id'           => $id,
        ]);
    }

    /** How many active, non-deleted admin accounts exist (used to prevent locking out the last admin). */
    public function countActiveAdmins(): int
    {
        $stmt = Database::connection()->query(
            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active' AND deleted_at IS NULL"
        );

        return (int) $stmt->fetchColumn();
    }

    /** Admin: update a user's role and status. */
    public function updateRoleAndStatus(int $id, string $role, string $status): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE users SET role = :role, status = :status WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['role' => $role, 'status' => $status, 'id' => $id]);
    }

    /** When an admin promotes someone to instructor, make sure they have an instructor_profiles row. */
    public function ensureInstructorProfile(int $userId): void
    {
        $pdo = Database::connection();

        $langId = $pdo->query('SELECT id FROM programming_languages WHERE is_active = 1 ORDER BY id ASC LIMIT 1')
            ->fetchColumn();
        if ($langId === false) {
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO instructor_profiles (user_id, language_id) VALUES (:user_id, :language_id)'
        );
        $stmt->execute(['user_id' => $userId, 'language_id' => (int) $langId]);
    }

    /**
     * Admin: searchable, filterable, paginated user list (never includes password hashes).
     *
     * @return array{users: list<array<string,mixed>>, total: int}
     */
    public function searchForAdmin(
        string $search,
        ?string $role,
        ?string $status,
        int $page,
        int $limit
    ): array {
        $pdo = Database::connection();
        $where = ['u.deleted_at IS NULL'];
        $params = [];

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            // Separate parameter names because native prepared statements do not allow reusing one name.
            $where[] = '(u.name LIKE :s1 OR u.display_name LIKE :s2 OR u.email LIKE :s3)';
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
        }
        if ($role !== null) {
            $where[] = 'u.role = :role';
            $params['role'] = $role;
        }
        if ($status !== null) {
            $where[] = 'u.status = :status';
            $params['status'] = $status;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $whereSql");
        foreach ($params as $key => $value) {
            $countStmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $offset = ($page - 1) * $limit;
        $listStmt = $pdo->prepare(
            "SELECT u.id, u.name, u.display_name, u.email, u.role, u.status,
                    u.timezone, u.show_on_leaderboard, u.created_at,
                    COALESCE(ls.total_xp, 0) AS total_xp,
                    COALESCE(ls.level, 1) AS level
               FROM users u
               LEFT JOIN learner_stats ls ON ls.user_id = u.id
              WHERE $whereSql
              ORDER BY u.created_at DESC, u.id DESC
              LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $listStmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $listStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $listStmt->execute();

        return [
            'users' => $listStmt->fetchAll(),
            'total' => $total,
        ];
    }
}