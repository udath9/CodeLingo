<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;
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
            'SELECT id, name, display_name, email, password_hash, role, status, timezone
               FROM users
              WHERE email = :email AND deleted_at IS NULL
              LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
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
}