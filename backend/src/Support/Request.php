<?php

declare(strict_types=1);

namespace CodeLingo\Support;

/** Everything a controller needs to know about the incoming request. */
final class Request
{
    private const MAX_BODY_BYTES = 65536;

    private ?array $body = null;
    private ?array $user = null;

    public function __construct(
        public readonly string $method,
        public readonly string $path
    ) {
    }

    /** Read a request header, e.g. header('X-Requested-With'). */
    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }

    /** A query-string value, e.g. query('scope') for /leaderboard?scope=weekly. */
    public function query(string $key): ?string
    {
        $value = $_GET[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function contentType(): string
    {
        return strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /** The JSON body as an array ([] when empty). Throws 400 if it is not valid JSON. */
    public function body(): array
    {
        if ($this->body !== null) {
            return $this->body;
        }

        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return $this->body = [];
        }
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            throw new ApiException('payload_too_large', 'Request is too large.', 413);
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new ApiException('bad_request', 'Request body must be a JSON object.', 400);
        }

        return $this->body = $decoded;
    }

    /** The logged-in user (set by AuthMiddleware), or null. */
    public function user(): ?array
    {
        return $this->user;
    }

    public function setUser(array $user): void
    {
        $this->user = $user;
    }
}