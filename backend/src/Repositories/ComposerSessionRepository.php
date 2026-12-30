<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;
use PDO;

/** All SQL for persisting AI Curriculum Composer sessions, drafts and chat history. */
final class ComposerSessionRepository
{
    /** Resolves a learning path together with its parent course and programming language. */
    public function findPathContext(int $pathId): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT lp.id AS path_id, lp.title AS path_title, lp.difficulty_level,
                    lp.created_by AS path_owner_id, lp.course_id,
                    c.title AS course_title,
                    pl.id AS language_id, pl.name AS language_name,
                    pl.slug AS language_slug, pl.judge0_language_id
               FROM learning_paths lp
               JOIN courses c ON c.id = lp.course_id
               JOIN programming_languages pl ON pl.id = c.language_id
              WHERE lp.id = :path_id
              LIMIT 1"
        );
        $stmt->execute(['path_id' => $pathId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Lists recent sessions for an instructor (or all sessions for an admin). */
    public function listForActor(int $actorId, bool $isAdmin, int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        $sql = "SELECT s.id, s.path_id, s.target_lesson_id, s.committed_lesson_id,
                       s.language_id, s.difficulty_level, s.title, s.status,
                       s.created_by, s.created_at, s.updated_at,
                       lp.title AS path_title,
                       c.title AS course_title,
                       pl.name AS language_name, pl.slug AS language_slug,
                       COALESCE(u.display_name, 'System') AS author_name
                  FROM composer_sessions s
                  JOIN learning_paths lp ON lp.id = s.path_id
                  JOIN courses c ON c.id = lp.course_id
                  JOIN programming_languages pl ON pl.id = s.language_id
                  LEFT JOIN users u ON u.id = s.created_by";

        if (!$isAdmin) {
            $sql .= ' WHERE s.created_by = :actor_id';
        }
        $sql .= ' ORDER BY s.updated_at DESC, s.id DESC LIMIT :lim';

        $stmt = Database::connection()->prepare($sql);
        if (!$isAdmin) {
            $stmt->bindValue('actor_id', $actorId, PDO::PARAM_INT);
        }
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** Loads one composer session with decoded JSON fields plus path/course/language metadata. */
    public function findWithContext(int $sessionId): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT s.id, s.path_id, s.target_lesson_id, s.committed_lesson_id,
                    s.language_id, s.difficulty_level, s.title, s.draft_json,
                    s.messages_json, s.last_verification_json, s.status,
                    s.created_by, s.created_at, s.updated_at,
                    lp.title AS path_title, lp.created_by AS path_owner_id,
                    c.title AS course_title,
                    pl.name AS language_name, pl.slug AS language_slug,
                    pl.judge0_language_id,
                    COALESCE(u.display_name, 'System') AS author_name
               FROM composer_sessions s
               JOIN learning_paths lp ON lp.id = s.path_id
               JOIN courses c ON c.id = lp.course_id
               JOIN programming_languages pl ON pl.id = s.language_id
               LEFT JOIN users u ON u.id = s.created_by
              WHERE s.id = :id
              LIMIT 1"
        );
        $stmt->execute(['id' => $sessionId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $row['draft'] = self::decodeJson($row['draft_json'], []);
        $row['messages'] = self::decodeJson($row['messages_json'], []);
        $row['last_verification'] = $row['last_verification_json'] === null
            ? null
            : self::decodeJson($row['last_verification_json'], null);

        return $row;
    }

    public function create(
        int $pathId,
        ?int $targetLessonId,
        int $languageId,
        string $difficultyLevel,
        string $title,
        array $draft,
        array $messages,
        int $createdBy
    ): int {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "INSERT INTO composer_sessions
                (path_id, target_lesson_id, language_id, difficulty_level, title,
                 draft_json, messages_json, status, created_by)
             VALUES
                (:path_id, :target_lesson_id, :language_id, :difficulty_level, :title,
                 :draft_json, :messages_json, 'drafting', :created_by)"
        );
        $stmt->execute([
            'path_id'          => $pathId,
            'target_lesson_id' => $targetLessonId,
            'language_id'      => $languageId,
            'difficulty_level' => $difficultyLevel,
            'title'            => $title,
            'draft_json'       => self::encodeJson($draft),
            'messages_json'    => self::encodeJson($messages),
            'created_by'       => $createdBy,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function updateDraftAndMessages(
        int $sessionId,
        string $title,
        array $draft,
        array $messages,
        ?array $lastVerification = null
    ): void {
        $stmt = Database::connection()->prepare(
            'UPDATE composer_sessions
                SET title = :title,
                    draft_json = :draft_json,
                    messages_json = :messages_json,
                    last_verification_json = :last_verification_json
              WHERE id = :id'
        );
        $stmt->execute([
            'title'                  => $title,
            'draft_json'             => self::encodeJson($draft),
            'messages_json'          => self::encodeJson($messages),
            'last_verification_json' => $lastVerification === null ? null : self::encodeJson($lastVerification),
            'id'                     => $sessionId,
        ]);
    }

    public function updateVerification(int $sessionId, array $verification): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE composer_sessions
                SET last_verification_json = :last_verification_json
              WHERE id = :id'
        );
        $stmt->execute([
            'last_verification_json' => self::encodeJson($verification),
            'id'                     => $sessionId,
        ]);
    }

    public function markCommitted(int $sessionId, int $lessonId, array $draft): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE composer_sessions
                SET status = 'committed',
                    committed_lesson_id = :lesson_id,
                    target_lesson_id = COALESCE(target_lesson_id, :target_lesson_id),
                    draft_json = :draft_json
              WHERE id = :id"
        );
        $stmt->execute([
            'lesson_id'        => $lessonId,
            'target_lesson_id' => $lessonId,
            'draft_json'       => self::encodeJson($draft),
            'id'               => $sessionId,
        ]);
    }

    public function delete(int $sessionId): bool
    {
        $stmt = Database::connection()->prepare('DELETE FROM composer_sessions WHERE id = :id');
        $stmt->execute(['id' => $sessionId]);

        return $stmt->rowCount() > 0;
    }

    private static function encodeJson(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private static function decodeJson(?string $json, mixed $fallback): mixed
    {
        if ($json === null || $json === '') {
            return $fallback;
        }
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : $fallback;
    }
}