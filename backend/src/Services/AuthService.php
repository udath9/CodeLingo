<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Middleware\RateLimiter;
use CodeLingo\Repositories\UserRepository;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Config;
use CodeLingo\Support\Session;
use CodeLingo\Support\Validator;
use PDOException;

/** Business rules for registering, logging in and logging out. */
final class AuthService
{
    private const LOGIN_MAX_FAILURES = 5;      // spec: 5 failures ...
    private const LOGIN_WINDOW = 900;          // ... per 15 minutes, per email + IP
    private const REGISTER_WINDOW = 3600;

    // A valid bcrypt hash of a random string nobody knows. We check passwords against it when the
    // email does not exist, so "unknown email" takes as long as "wrong password".
    private const DUMMY_HASH = '$2y$10$smEJDKpnD4N6saZiADcUKOc.WzVtgJRG4YPEOLgI99idoig/cZmQm';

    public function __construct(
        private UserRepository $users = new UserRepository(),
        private RateLimiter $limiter = new RateLimiter()
    ) {
    }

    /** Creates a learner account and logs them in. Returns the public user data. */
    public function register(array $input, string $ip): array
    {
        $bucket = 'register:' . hash('sha256', $ip);
        $maxSignups = Config::isProduction() ? 10 : 500; // relaxed in development
        if ($this->limiter->tooMany($bucket, $maxSignups, self::REGISTER_WINDOW)) {
            throw new ApiException('too_many_requests', 'Too many sign-ups from this network. Please try again later.', 429);
        }

        $v = new Validator($input);
        $name = $v->text('name', 2, 100, 'Name');
        $displayName = $v->displayName('display_name');
        $email = $v->email('email');
        $password = $v->password('password');
        $v->throwIfFailed();

        // Friendly duplicate messages (the database also enforces uniqueness).
        if ($this->users->emailExists((string) $email)) {
            $v->addError('email', 'This email is already registered.');
        }
        if ($this->users->displayNameExists((string) $displayName)) {
            $v->addError('display_name', 'This display name is already taken.');
        }
        $v->throwIfFailed();

        $hash = password_hash((string) $password, PASSWORD_BCRYPT);

        try {
            $userId = $this->users->createLearner((string) $name, (string) $displayName, (string) $email, $hash);
        } catch (PDOException $e) {
            // Two people registering the same email at the same moment.
            if ($e->getCode() === '23000') {
                throw new ApiException('conflict', 'That email or display name is already in use.', 409);
            }
            throw $e;
        }

        $this->limiter->hit($bucket);
        Session::login($userId);

        return self::publicUser((array) $this->users->findById($userId));
    }

    /** Checks the credentials and logs the user in. Returns the public user data. */
    public function login(array $input, string $ip): array
    {
        $v = new Validator($input);
        $email = $v->required('email', 'Email');
        $password = $v->required('password', 'Password', false);
        $v->throwIfFailed();

        $email = strtolower((string) $email);
        $bucket = 'login:' . hash('sha256', $email . '|' . $ip);

        if ($this->limiter->tooMany($bucket, self::LOGIN_MAX_FAILURES, self::LOGIN_WINDOW)) {
            throw new ApiException('too_many_attempts', 'Too many failed attempts. Please wait 15 minutes and try again.', 429);
        }

        $user = $this->users->findForLogin($email);
        $passwordOk = password_verify((string) $password, $user['password_hash'] ?? self::DUMMY_HASH);

        // One generic message for "no such email" and "wrong password".
        if ($user === null || !$passwordOk) {
            $this->limiter->hit($bucket);
            throw new ApiException('invalid_credentials', 'Incorrect email or password.', 401);
        }

        if ($user['status'] === 'suspended') {
            throw new ApiException('account_suspended', 'This account has been suspended.', 403);
        }
        if ($user['status'] !== 'active') {
            throw new ApiException('account_inactive', 'Please verify your email before logging in.', 403);
        }

        $this->limiter->clear($bucket);
        Session::login((int) $user['id']);

        return self::publicUser($user);
    }

    public function logout(): void
    {
        Session::destroy();
    }

    /** The only user fields the browser ever receives. Never the password hash. */
    public static function publicUser(array $user): array
    {
        return [
            'id'                  => (int) $user['id'],
            'name'                => $user['name'],
            'display_name'        => $user['display_name'],
            'email'               => $user['email'],
            'role'                => $user['role'],
            'timezone'            => $user['timezone'],
            'show_on_leaderboard' => (int) ($user['show_on_leaderboard'] ?? 1) === 1,
        ];
    }
}