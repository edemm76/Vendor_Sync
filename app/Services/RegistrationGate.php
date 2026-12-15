<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Decides who may use public registration (config/registration.php).
 *
 * - Before any manager exists: if INITIAL_MANAGER_EMAIL is set, only that address may register;
 *   otherwise registration follows REGISTRATION_ENABLED.
 * - The first account registered while no manager exists becomes the manager; later ones are staff.
 * - Once a manager exists: registration is open only when REGISTRATION_ENABLED is true.
 *
 * The final decision and the account creation run under a database-wide named lock, so
 * simultaneous requests are handled one at a time and only one can become the first manager.
 */
class RegistrationGate
{
    public const NOT_ALLOWED = 'This email address cannot be used to register. Ask the cafe manager for an account.';

    /** Trim and lowercase an email address; anything that is not a string is left for validation to reject. */
    public static function normalizeEmail(mixed $email): mixed
    {
        return is_string($email) ? Str::lower(trim($email)) : $email;
    }

    public function enabled(): bool
    {
        return config('registration.enabled') === true;
    }

    public function initialManagerEmail(): ?string
    {
        $email = config('registration.initial_manager_email');
        $email = is_string($email) ? self::normalizeEmail($email) : '';

        return $email === '' ? null : $email;
    }

    public function managerExists(): bool
    {
        return User::where('role', 'manager')->exists();
    }

    /** Whether the registration form may be shown or submitted at all. */
    public function isOpen(): bool
    {
        return $this->managerExists()
            ? $this->enabled()
            : $this->initialManagerEmail() !== null || $this->enabled();
    }

    /** Whether this (normalized) email may register right now. */
    public function allows(string $email): bool
    {
        if ($this->managerExists()) {
            return $this->enabled();
        }
        $initial = $this->initialManagerEmail();

        return $initial === null ? $this->enabled() : hash_equals($initial, $email);
    }

    /**
     * Re-check the rules and create the account while holding the registration lock.
     *
     * @param  callable(string $role): User  $create
     */
    public function register(string $email, callable $create): User
    {
        return $this->locked(function () use ($email, $create) {
            abort_unless($this->isOpen(), 404);
            if (!$this->allows($email)) {
                throw ValidationException::withMessages(['email' => self::NOT_ALLOWED]);
            }

            // The first account runs the cafe; later sign-ups are staff until a manager says otherwise.
            return $create($this->managerExists() ? 'staff' : 'manager');
        });
    }

    /** Named locks are server-wide, so the name includes the database it protects. */
    public function lockName(): string
    {
        return 'vendorsync-registration:'.DB::connection()->getDatabaseName();
    }

    private function locked(callable $callback): mixed
    {
        $name = $this->lockName();
        $acquired = (int) DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$name])->acquired;
        if ($acquired !== 1) {
            throw ValidationException::withMessages(['email' => 'Registration is busy. Please try again.']);
        }
        try {
            // The transaction commits before the lock is released, so the next request sees the new account.
            return DB::transaction($callback);
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }
}
