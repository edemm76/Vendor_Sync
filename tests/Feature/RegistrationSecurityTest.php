<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegistrationGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Production registration security (config/registration.php, App\Services\RegistrationGate).
// REGISTRATION_ENABLED controls sign-up once a manager exists; INITIAL_MANAGER_EMAIL limits
// first-time setup to one address. Every check goes through the real /register and /login routes.
class RegistrationSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'Create an account';

    private function configure(bool $enabled, ?string $initialEmail = null): void
    {
        config(['registration.enabled' => $enabled, 'registration.initial_manager_email' => $initialEmail]);
    }

    private function register(string $email, array $extra = []): \Illuminate\Testing\TestResponse
    {
        auth()->logout();

        return $this->post('/register', ['name' => 'Person '.$email, 'email' => $email,
            'password' => 'strong-password', 'password_confirmation' => 'strong-password'] + $extra);
    }

    // ---------- Local development keeps the existing behaviour ----------

    public function test_local_registration_still_creates_a_manager_then_staff(): void
    {
        $this->configure(true);
        $this->get('/login')->assertOk()->assertSee(self::LINK);
        $this->get('/register')->assertOk();

        $this->register('owner@example.test')->assertRedirect(route('dashboard'));
        $this->register('barista@example.test', ['role' => 'manager'])->assertRedirect(route('dashboard'));

        $this->assertSame('manager', User::where('email', 'owner@example.test')->value('role'));
        $this->assertSame('staff', User::where('email', 'barista@example.test')->value('role'), 'A submitted role must be ignored.');
        auth()->logout();
        $this->get('/login')->assertSee(self::LINK);
    }

    public function test_tests_and_local_development_default_to_open_registration(): void
    {
        $this->assertTrue(config('registration.enabled'));
        $this->assertNull(config('registration.initial_manager_email'));
    }

    // ---------- First-time production setup ----------

    public function test_only_the_initial_manager_email_can_register_and_it_becomes_the_manager(): void
    {
        $this->configure(false, '  Owner@Example.TEST ');
        $this->get('/login')->assertOk()->assertSee(self::LINK);
        $this->get('/register')->assertOk();

        $this->register('someone@example.test')->assertSessionHasErrors(['email' => RegistrationGate::NOT_ALLOWED]);
        $this->assertDatabaseCount('users', 0);

        // Normalized comparison: surrounding spaces and letter case do not matter.
        $this->register('  OWNER@example.test ')->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
        $manager = User::sole();
        $this->assertSame('owner@example.test', $manager->email, 'The stored email is the normalized address.');
        $this->assertSame('manager', $manager->role);
        $this->assertAuthenticatedAs($manager);
    }

    public static function lookalikeEmails(): array
    {
        return [
            'different user' => ['other@example.test'],
            'prefix' => ['xowner@example.test'],
            'longer domain' => ['owner@example.test.evil.test'],
            'subdomain' => ['owner@mail.example.test'],
            'plus alias' => ['owner+admin@example.test'],
            'embedded null byte' => ["owner\0@example.test"],
            'unicode lookalike' => ['οwner@example.test'], // Greek omicron
        ];
    }

    #[DataProvider('lookalikeEmails')]
    public function test_any_other_email_is_rejected_during_initial_setup(string $email): void
    {
        $this->configure(false, 'owner@example.test');

        $this->register($email)->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_an_array_email_cannot_bypass_the_initial_manager_check(): void
    {
        $this->configure(false, 'owner@example.test');

        $this->post('/register', ['name' => 'X', 'email' => ['owner@example.test'], 'password' => 'strong-password',
            'password_confirmation' => 'strong-password'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_closes_after_the_manager_is_created_when_disabled(): void
    {
        $this->configure(false, 'owner@example.test');
        $this->register('owner@example.test')->assertRedirect(route('dashboard'));
        auth()->logout();

        $this->get('/register')->assertNotFound();
        $this->get('/login')->assertOk()->assertDontSee(self::LINK)->assertDontSee(route('register'));
        $this->register('barista@example.test')->assertNotFound();
        $this->register('owner@example.test')->assertNotFound();
        $this->register('new-manager@example.test', ['role' => 'manager'])->assertNotFound();
        $this->assertSame(['owner@example.test' => 'manager'], User::pluck('role', 'email')->all());
    }

    public function test_initial_email_with_registration_enabled_opens_staff_sign_up_after_setup(): void
    {
        $this->configure(true, 'owner@example.test');
        $this->register('barista@example.test')->assertSessionHasErrors(['email' => RegistrationGate::NOT_ALLOWED]);
        $this->register('owner@example.test')->assertRedirect(route('dashboard'));
        $this->register('barista@example.test')->assertRedirect(route('dashboard'));

        $this->assertSame(['barista@example.test' => 'staff', 'owner@example.test' => 'manager'],
            User::orderBy('email')->pluck('role', 'email')->all());
    }

    // ---------- Closed registration cannot be bypassed ----------

    public function test_direct_requests_are_refused_when_registration_is_closed(): void
    {
        User::factory()->create(['role' => 'manager', 'email' => 'owner@example.test']);
        $this->configure(false);

        $this->get('/register')->assertNotFound();
        $this->register('intruder@example.test')->assertNotFound();
        $this->register('intruder@example.test', ['role' => 'manager'])->assertNotFound();
        $this->postJson('/register', ['name' => 'X', 'email' => 'intruder@example.test', 'password' => 'strong-password',
            'password_confirmation' => 'strong-password'])->assertNotFound();
        $this->assertSame(1, User::count());
        $this->assertGuest();
    }

    public function test_production_without_an_initial_email_does_not_open_registration(): void
    {
        $this->configure(false, '   ');

        $this->get('/register')->assertNotFound();
        $this->register('owner@example.test')->assertNotFound();
        $this->get('/login')->assertOk()->assertDontSee(self::LINK);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_initial_email_is_ignored_once_a_manager_exists(): void
    {
        User::factory()->create(['role' => 'manager', 'email' => 'owner@example.test']);
        $this->configure(false, 'second-owner@example.test');

        $this->register('second-owner@example.test')->assertNotFound();
        $this->assertSame(1, User::count());
    }

    // ---------- Existing accounts are unaffected ----------

    public function test_existing_manager_and_staff_logins_keep_working_when_registration_is_closed(): void
    {
        $this->configure(false, 'owner@example.test');
        $manager = User::factory()->create(['role' => 'manager', 'email' => 'manager@example.test', 'password' => 'manager-password']);
        $staff = User::factory()->create(['role' => 'staff', 'email' => 'staff@example.test', 'password' => 'staff-password']);
        $this->get('/register')->assertNotFound();

        $this->post('/login', ['email' => 'manager@example.test', 'password' => 'manager-password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($manager);
        $this->get(route('suppliers.create'))->assertOk();
        $this->post('/logout')->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'staff@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'staff@example.test', 'password' => 'staff-password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($staff);
        $this->get(route('stocks.index'))->assertOk();
        $this->get(route('suppliers.create'))->assertForbidden();
    }

    // ---------- How REGISTRATION_ENABLED is read (config/registration.php) ----------

    public static function enabledValues(): array
    {
        return [
            'unset in production' => ['production', null, false],
            'unset locally' => ['local', null, true],
            'false in production' => ['production', 'false', false],
            'true in production' => ['production', 'true', true],
            'zero' => ['production', '0', false],
            'one' => ['production', '1', true],
            'off' => ['local', 'off', false],
            'empty' => ['local', '', false],
            'typo fails closed' => ['local', 'flase', false],
        ];
    }

    #[DataProvider('enabledValues')]
    public function test_registration_enabled_setting_is_parsed_safely(string $appEnv, ?string $value, bool $expected): void
    {
        $restore = $this->setEnv(['APP_ENV' => $appEnv, 'REGISTRATION_ENABLED' => $value]);
        try {
            $config = require config_path('registration.php');
        } finally {
            $this->setEnv($restore);
        }
        $this->assertSame($expected, $config['enabled']);
    }

    /** Set (or unset with null) process environment variables; returns the previous values. */
    private function setEnv(array $values): array
    {
        $previous = [];
        foreach ($values as $key => $value) {
            $previous[$key] = array_key_exists($key, $_SERVER) ? $_SERVER[$key] : (getenv($key) === false ? null : getenv($key));
            if ($value === null) {
                unset($_SERVER[$key], $_ENV[$key]);
                putenv($key);
            } else {
                $_SERVER[$key] = $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }

        return $previous;
    }
}
