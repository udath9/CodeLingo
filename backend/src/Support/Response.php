<?php

declare(strict_types=1);

namespace CodeLingo\Support;

/**
 * Every API response uses the same envelope:
 *   { "ok": true,  "data": ..., "error": null }
 *   { "ok": false, "data": null, "error": { "code", "message", "fields"? } }
 */
final class Response
{
    public static function ok(mixed $data = null, int $status = 200): never
    {
        self::json(['ok' => true, 'data' => $data, 'error' => null], $status);
    }

    /** @param array<string,string> $fields per-field validation messages */
    public static function error(string $code, string $message, int $status, array $fields = []): never
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }
        self::json(['ok' => false, 'data' => null, 'error' => $error], $status);
    }

    private static function json(array $body, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }
}