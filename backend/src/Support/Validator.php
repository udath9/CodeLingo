<?php

declare(strict_types=1);

namespace CodeLingo\Support;

/**
 * Validates input on the server (the browser's checks are only for convenience).
 * Each method returns the cleaned value, or null and records an error for that field.
 */
final class Validator
{
    /** @var array<string,string> */
    private array $errors = [];

    /** @param array<string,mixed> $input */
    public function __construct(private array $input)
    {
    }

    /** A non-empty string. Trimmed unless $trim is false (use false for passwords). */
    public function required(string $field, string $label, bool $trim = true): ?string
    {
        $value = $this->input[$field] ?? null;
        if (!is_string($value)) {
            $this->addError($field, "$label is required.");
            return null;
        }
        if ($trim) {
            $value = trim($value);
        }
        if ($value === '') {
            $this->addError($field, "$label is required.");
            return null;
        }

        return $value;
    }

    /** Free text with a length range (counted in characters). */
    public function text(string $field, int $min, int $max, string $label): ?string
    {
        $value = $this->required($field, $label);
        if ($value === null) {
            return null;
        }
        $length = mb_strlen($value);
        if ($length < $min || $length > $max) {
            $this->addError($field, "$label must be $min to $max characters.");
            return null;
        }

        return $value;
    }

    /** 3 to 30 characters: letters, numbers, dot, dash, underscore (shown on the leaderboard). */
    public function displayName(string $field): ?string
    {
        $value = $this->text($field, 3, 30, 'Display name');
        if ($value !== null && preg_match('/^[A-Za-z0-9_.-]+$/', $value) !== 1) {
            $this->addError($field, 'Display name can only use letters, numbers, dots, dashes and underscores.');
            return null;
        }

        return $value;
    }

    /** A valid email address, trimmed and lower-cased. */
    public function email(string $field): ?string
    {
        $value = $this->required($field, 'Email');
        if ($value === null) {
            return null;
        }
        $value = strtolower($value);
        if (strlen($value) > 255 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->addError($field, 'Enter a valid email address.');
            return null;
        }

        return $value;
    }

    /** At least 8 characters; at most 72 bytes because bcrypt ignores anything longer. */
    public function password(string $field): ?string
    {
        $value = $this->required($field, 'Password', false);
        if ($value === null) {
            return null;
        }
        if (strlen($value) < 8 || strlen($value) > 72) {
            $this->addError($field, 'Password must be 8 to 72 characters.');
            return null;
        }

        return $value;
    }

    /** Keeps only the first message for each field. */
    public function addError(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function throwIfFailed(): void
    {
        if ($this->fails()) {
            throw new ApiException('validation_failed', 'Please fix the highlighted fields.', 422, $this->errors);
        }
    }
}