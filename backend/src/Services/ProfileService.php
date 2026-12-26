<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\UserRepository;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Session;
use CodeLingo\Support\Validator;
use PDOException;

/** Business rules for a logged-in user managing their own profile. */
final class ProfileService
{
    public function __construct(private UserRepository $users = new UserRepository())
    {
    }

    /** Updates name, display name, timezone and leaderboard visibility. */
    public function updateProfile(array $currentUser, array $input): array
    {
        $userId = (int) $currentUser['id'];

        $v = new Validator($input);
        $name = $v->text('name', 2, 100, 'Name');
        $displayName = $v->displayName('display_name');
        $timezone = array_key_exists('timezone', $input)
            ? $v->timezone('timezone')
            : (string) $currentUser['timezone'];
        $showOnLeaderboard = array_key_exists('show_on_leaderboard', $input)
            ? $v->bool('show_on_leaderboard', 'Show on leaderboard')
            : ((int) ($currentUser['show_on_leaderboard'] ?? 1) === 1);
        $v->throwIfFailed();

        if ($this->users->displayNameExistsExcept((string) $displayName, $userId)) {
            $v->addError('display_name', 'This display name is already taken.');
            $v->throwIfFailed();
        }

        try {
            $this->users->updateProfile(
                $userId,
                (string) $name,
                (string) $displayName,
                (string) $timezone,
                (bool) $showOnLeaderboard
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ApiException('conflict', 'That display name is already in use.', 409);
            }
            throw $e;
        }

        return AuthService::publicUser((array) $this->users->findById($userId));
    }

    /** Changes the user's password after checking their current password. */
    public function changePassword(int $userId, array $input): void
    {
        $v = new Validator($input);
        $currentPassword = $v->required('current_password', 'Current password', false);
        $newPassword = $v->password('new_password', 'New password');
        $v->throwIfFailed();

        $storedHash = $this->users->findPasswordHash($userId);
        if ($storedHash === null || !password_verify((string) $currentPassword, $storedHash)) {
            $v->addError('current_password', 'Current password is incorrect.');
            $v->throwIfFailed();
        }

        if ($newPassword === $currentPassword) {
            $v->addError('new_password', 'New password must be different from your current password.');
            $v->throwIfFailed();
        }

        $this->users->updatePasswordHash($userId, password_hash((string) $newPassword, PASSWORD_BCRYPT));
        Session::login($userId); // rotate the session id after a password change
    }

    /** Soft-deletes and anonymises the user's own account, then logs them out. */
    public function deleteAccount(array $currentUser, array $input): void
    {
        $userId = (int) $currentUser['id'];

        $v = new Validator($input);
        $password = $v->required('password', 'Password', false);
        $v->throwIfFailed();

        $storedHash = $this->users->findPasswordHash($userId);
        if ($storedHash === null || !password_verify((string) $password, $storedHash)) {
            $v->addError('password', 'Password is incorrect.');
            $v->throwIfFailed();
        }

        if ($currentUser['role'] === 'admin' && $this->users->countActiveAdmins() <= 1) {
            throw new ApiException(
                'last_admin',
                'You are the last active admin. Promote another admin before deleting your account.',
                409
            );
        }

        $this->users->softDeleteAndAnonymize($userId);
        Session::destroy();
    }
}