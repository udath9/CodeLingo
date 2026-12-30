<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;

/** SQL for the AI log (ai_interactions): costs, limits and the 24-hour hint cache. */
final class AiInteractionRepository
{
    /** @param array<string,mixed>|null $response what to keep (for hints: cache_key, level, hint, ...) */
    public function log(
        int $userId,
        ?int $attemptId,
        ?int $exerciseId,
        string $kind,
        string $model,
        string $promptVersion,
        int $inputTokens,
        int $outputTokens,
        string $status,
        ?array $response
    ): void {
        $stmt = Database::connection()->prepare(
            'INSERT INTO ai_interactions
                (user_id, attempt_id, exercise_id, kind, model, prompt_version, input_tokens, output_tokens, status, response_json, created_at)
             VALUES
                (:user_id, :attempt_id, :exercise_id, :kind, :model, :prompt_version, :input_tokens, :output_tokens, :status, :response_json, :created_at)'
        );
        $stmt->execute([
            'user_id'        => $userId,
            'attempt_id'     => $attemptId,
            'exercise_id'    => $exerciseId,
            'kind'           => $kind,
            'model'          => $model,
            'prompt_version' => $promptVersion,
            'input_tokens'   => $inputTokens,
            'output_tokens'  => $outputTokens,
            'status'         => $status,
            'response_json'  => $response === null ? null : json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at'     => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** Hints this learner was given for the exercise since $sinceUtc (cached ones count too). */
    public function countHintsSince(int $userId, int $exerciseId, string $sinceUtc): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM ai_interactions
              WHERE user_id = :user_id AND exercise_id = :exercise_id AND kind = 'hint'
                AND status IN ('ok', 'cached') AND created_at >= :since"
        );
        $stmt->execute(['user_id' => $userId, 'exercise_id' => $exerciseId, 'since' => $sinceUtc]);

        return (int) $stmt->fetchColumn();
    }

    /** Real AI calls by this learner since $sinceUtc. Answers served from the cache are not calls. */
    public function countCallsSince(int $userId, string $sinceUtc): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM ai_interactions
              WHERE user_id = :user_id AND status IN ('ok', 'error', 'invalid') AND created_at >= :since"
        );
        $stmt->execute(['user_id' => $userId, 'since' => $sinceUtc]);

        return (int) $stmt->fetchColumn();
    }

    /** Real AI calls of one kind (e.g. 'testgen', 'composer') by this user since $sinceUtc. */
    public function countKindCallsSince(int $userId, string $kind, string $sinceUtc): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM ai_interactions
              WHERE user_id = :user_id AND kind = :kind
                AND status IN ('ok', 'error', 'invalid') AND created_at >= :since"
        );
        $stmt->execute(['user_id' => $userId, 'kind' => $kind, 'since' => $sinceUtc]);

        return (int) $stmt->fetchColumn();
    }

    /** Real AI calls by everyone since $sinceUtc (for the monthly cap). */
    public function countAllCallsSince(string $sinceUtc): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM ai_interactions WHERE status IN ('ok', 'error', 'invalid') AND created_at >= :since"
        );
        $stmt->execute(['since' => $sinceUtc]);

        return (int) $stmt->fetchColumn();
    }

    /** The exact hint this learner already received (same exercise, level, code and failing tests). */
    public function findOwnHint(int $userId, string $cacheKey, string $sinceUtc): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT response_json FROM ai_interactions
              WHERE user_id = :user_id AND kind = 'hint' AND status IN ('ok', 'cached') AND created_at >= :since
                AND JSON_UNQUOTE(JSON_EXTRACT(response_json, '$.cache_key')) = :cache_key
              ORDER BY id DESC
              LIMIT 1"
        );
        $stmt->execute(['user_id' => $userId, 'since' => $sinceUtc, 'cache_key' => $cacheKey]);

        return self::decode($stmt->fetchColumn());
    }

    /** A hint ANY learner got for the same exercise, level, code and failing tests (the shared cache). */
    public function findAnyHint(string $cacheKey, string $sinceUtc): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT response_json FROM ai_interactions
              WHERE kind = 'hint' AND status IN ('ok', 'cached') AND created_at >= :since
                AND JSON_UNQUOTE(JSON_EXTRACT(response_json, '$.cache_key')) = :cache_key
              ORDER BY id DESC
              LIMIT 1"
        );
        $stmt->execute(['since' => $sinceUtc, 'cache_key' => $cacheKey]);

        return self::decode($stmt->fetchColumn());
    }

    /**
     * Every hint the learner was given for the exercise, oldest first.
     *
     * @return list<array<string,mixed>>
     */
    public function hintsFor(int $userId, int $exerciseId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT response_json FROM ai_interactions
              WHERE user_id = :user_id AND exercise_id = :exercise_id AND kind = 'hint' AND status IN ('ok', 'cached')
              ORDER BY id ASC"
        );
        $stmt->execute(['user_id' => $userId, 'exercise_id' => $exerciseId]);

        $hints = [];
        foreach ($stmt->fetchAll() as $row) {
            $payload = self::decode($row['response_json']);
            if ($payload !== null) {
                $hints[] = $payload;
            }
        }

        return $hints;
    }

    private static function decode(mixed $json): ?array
    {
        if (!is_string($json) || $json === '') {
            return null;
        }
        $payload = json_decode($json, true);

        return is_array($payload) ? $payload : null;
    }
}