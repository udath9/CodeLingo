<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** All SQL for admin management of achievements (badges). */
final class AchievementRepository
{
    /** Every achievement with how many users have earned it so far. */
    public function listAllWithEarnedCount(): array
    {
        $stmt = Database::connection()->query(
            'SELECT a.id, a.name, a.description, a.icon, a.criteria_type, a.criteria_value, a.xp_bonus,
                    COUNT(ua.id) AS earned_count
               FROM achievements a
               LEFT JOIN user_achievements ua ON ua.achievement_id = a.id
              GROUP BY a.id
              ORDER BY a.id ASC'
        );

        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT a.id, a.name, a.description, a.icon, a.criteria_type, a.criteria_value, a.xp_bonus,
                    (SELECT COUNT(*) FROM user_achievements ua WHERE ua.achievement_id = a.id) AS earned_count
               FROM achievements a
              WHERE a.id = :id
              LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function nameExists(string $name, ?int $excludeId = null): bool
    {
        if ($excludeId === null) {
            $stmt = Database::connection()->prepare('SELECT 1 FROM achievements WHERE name = :name LIMIT 1');
            $stmt->execute(['name' => $name]);
        } else {
            $stmt = Database::connection()->prepare(
                'SELECT 1 FROM achievements WHERE name = :name AND id <> :id LIMIT 1'
            );
            $stmt->execute(['name' => $name, 'id' => $excludeId]);
        }

        return $stmt->fetchColumn() !== false;
    }

    public function create(
        string $name,
        string $description,
        ?string $icon,
        string $criteriaType,
        int $criteriaValue,
        int $xpBonus
    ): int {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO achievements (name, description, icon, criteria_type, criteria_value, xp_bonus)
             VALUES (:name, :description, :icon, :criteria_type, :criteria_value, :xp_bonus)'
        );
        $stmt->execute([
            'name'           => $name,
            'description'    => $description,
            'icon'           => $icon,
            'criteria_type'  => $criteriaType,
            'criteria_value' => $criteriaValue,
            'xp_bonus'       => $xpBonus,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function update(
        int $id,
        string $name,
        string $description,
        ?string $icon,
        string $criteriaType,
        int $criteriaValue,
        int $xpBonus
    ): void {
        $stmt = Database::connection()->prepare(
            'UPDATE achievements
                SET name = :name,
                    description = :description,
                    icon = :icon,
                    criteria_type = :criteria_type,
                    criteria_value = :criteria_value,
                    xp_bonus = :xp_bonus
              WHERE id = :id'
        );
        $stmt->execute([
            'name'           => $name,
            'description'    => $description,
            'icon'           => $icon,
            'criteria_type'  => $criteriaType,
            'criteria_value' => $criteriaValue,
            'xp_bonus'       => $xpBonus,
            'id'             => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = Database::connection()->prepare('DELETE FROM achievements WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }
}