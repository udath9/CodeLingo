<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;
use PDO;

/** Stores and reads the audit trail of instructor content actions. */
final class InstructorActivityRepository
{
    public function log(
        int $userId,
        string $action,
        string $entityType,
        ?int $entityId,
        string $entityTitle,
        ?string $details = null
    ): void {
        $stmt = Database::connection()->prepare(
            'INSERT INTO instructor_activity_logs (user_id, action, entity_type, entity_id, entity_title, details, created_at)
             VALUES (:user_id, :action, :entity_type, :entity_id, :entity_title, :details, :created_at)'
        );
        $stmt->execute([
            'user_id'      => $userId,
            'action'       => $action,
            'entity_type'  => $entityType,
            'entity_id'    => $entityId,
            'entity_title' => mb_substr($entityTitle, 0, 200),
            'details'      => $details === null ? null : mb_substr($details, 0, 255),
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** Recent actions by a single instructor (shown on Instructor Home). */
    public function recentByUser(int $userId, int $limit = 10): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.id, l.action, l.entity_type, l.entity_id, l.entity_title, l.details, l.created_at
               FROM instructor_activity_logs l
              WHERE l.user_id = :user_id
              ORDER BY l.created_at DESC, l.id DESC
              LIMIT :limit'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Admin: searchable, filterable, paginated history of all instructor/admin content actions.
     *
     * @return array{logs: list<array<string,mixed>>, total: int}
     */
    public function searchForAdmin(
        string $search,
        ?string $entityType,
        ?string $action,
        int $page,
        int $limit
    ): array {
        $pdo = Database::connection();
        $where = ['1 = 1'];
        $params = [];

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $where[] = '(u.display_name LIKE :s1 OR u.name LIKE :s2 OR l.entity_title LIKE :s3)';
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
        }
        if ($entityType !== null) {
            $where[] = 'l.entity_type = :entity_type';
            $params['entity_type'] = $entityType;
        }
        if ($action !== null) {
            $where[] = 'l.action = :action';
            $params['action'] = $action;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
               FROM instructor_activity_logs l
               LEFT JOIN users u ON u.id = l.user_id
              WHERE $whereSql"
        );
        foreach ($params as $key => $value) {
            $countStmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $offset = ($page - 1) * $limit;
        $listStmt = $pdo->prepare(
            "SELECT l.id, l.user_id, l.action, l.entity_type, l.entity_id,
                    l.entity_title, l.details, l.created_at,
                    COALESCE(u.display_name, 'Deleted User') AS actor_display_name,
                    COALESCE(u.role, 'instructor') AS actor_role
               FROM instructor_activity_logs l
               LEFT JOIN users u ON u.id = l.user_id
              WHERE $whereSql
              ORDER BY l.created_at DESC, l.id DESC
              LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $listStmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $listStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $listStmt->execute();

        return [
            'logs'  => $listStmt->fetchAll(),
            'total' => $total,
        ];
    }
}