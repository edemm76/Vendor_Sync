<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegistrationGate;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

// Registration security: concurrent sign-ups can never create more than one initial manager.
// Two real POST /register requests run in separate PHP processes, each with its own database
// connection. The test first holds the registration lock itself, then proves through
// information_schema.PROCESSLIST that both requests are waiting for that lock at the same time
// before releasing it. Which request wins is decided by the database; the assertions hold for both.
class RegistrationConcurrencyTest extends TestCase
{
    use DatabaseMigrations; // committed data is visible to the worker processes

    public static function races(): array
    {
        return [
            // [REGISTRATION_ENABLED, INITIAL_MANAGER_EMAIL, first email, second email, expected roles, expected loser status]
            'local: two different people sign up at once' => ['true', null, 'first@example.test', 'second@example.test', ['manager', 'staff'], null],
            'production setup: initial email submitted twice' => ['false', 'owner@example.test', 'owner@example.test', 'OWNER@example.test', ['manager'], 404],
            'setup with staff sign-up on: initial email twice' => ['true', 'owner@example.test', 'owner@example.test', ' owner@example.test', ['manager'], 302],
        ];
    }

    #[DataProvider('races')]
    public function test_concurrent_registrations_create_at_most_one_initial_manager(
        string $enabled, ?string $initialEmail, string $first, string $second, array $roles, ?int $loserStatus
    ): void {
        $lock = app(RegistrationGate::class)->lockName();
        $this->assertSame(1, (int) DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired, 'The test must hold the registration lock.');
        try {
            $workers = [$this->startWorker($first, $enabled, $initialEmail), $this->startWorker($second, $enabled, $initialEmail)];
            $connections = array_map(fn (Process $worker) => $this->assertWaitsForRegistrationLock($worker), $workers);
            $this->assertCount(2, array_unique($connections), 'Each request must use its own database connection.');
            $this->assertSame(2, $this->waitingForLock($connections), 'Both requests must wait for the registration lock at the same time.');
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }

        $results = array_map(fn (Process $worker) => $this->finish($worker), $workers);
        $this->assertSame(1, User::where('role', 'manager')->count(), 'Exactly one manager may exist: '.json_encode($results));
        $this->assertSame($roles, User::orderByRaw("role = 'manager' desc")->pluck('role')->all());
        $outcomes = array_column($results, 'outcome');
        if ($loserStatus === null) {
            $this->assertSame(['SUCCESS', 'SUCCESS'], $outcomes, 'Both people are registered; only one becomes manager.');

            return;
        }
        sort($outcomes);
        $this->assertSame(['REJECTED', 'SUCCESS'], $outcomes, json_encode($results));
        $loser = collect($results)->firstWhere('outcome', 'REJECTED');
        $this->assertSame($loserStatus, $loser['status']);
        if ($loserStatus === 302) {
            $this->assertSame('email', $loser['errors'], 'A duplicate email must be reported as a validation error, not a server error.');
        }
        $this->assertSame('owner@example.test', User::sole()->email);
    }

    private function startWorker(string $email, string $enabled, ?string $initialEmail): Process
    {
        $c = config('database.connections.mysql');
        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'vendorsync_testing', 'DB_URL' => '',
            'DB_HOST' => $c['host'], 'DB_PORT' => (string) $c['port'], 'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'],
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'REGISTRATION_ENABLED' => $enabled, 'INITIAL_MANAGER_EMAIL' => $initialEmail ?? false]; // false unsets the variable
        $worker = new Process([PHP_BINARY, base_path('tests/Support/registration-worker.php'), $email], base_path(), $env);
        $worker->setTimeout(30);
        $worker->start();

        return $worker;
    }

    private function assertWaitsForRegistrationLock(Process $worker): int
    {
        $deadline = microtime(true) + 12;
        $id = null;
        $waiting = 0;
        do {
            if (!$id && preg_match('/CONNECTION:(\d+)/', $worker->getOutput(), $m)) {
                $id = (int) $m[1];
            }
            if ($id && ($waiting = $this->waitingForLock([$id])) > 0) {
                break;
            }
            usleep(100000);
        } while (microtime(true) < $deadline && $worker->isRunning());
        $this->assertNotNull($id, 'Worker did not report its database connection. '.$worker->getErrorOutput());
        $this->assertNotSame((int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id, $id, 'Worker must use a separate database connection.');
        $this->assertSame(1, $waiting, 'Worker must be waiting for the registration lock. Output: '.$worker->getOutput().$worker->getErrorOutput());

        return $id;
    }

    private function waitingForLock(array $connectionIds): int
    {
        $marks = implode(',', array_fill(0, count($connectionIds), '?'));

        return (int) DB::selectOne("SELECT COUNT(*) AS total FROM information_schema.PROCESSLIST
            WHERE ID IN ($marks) AND INFO LIKE '%GET_LOCK%' AND STATE LIKE '%lock%'", $connectionIds)->total;
    }

    private function finish(Process $worker): array
    {
        $worker->wait();
        $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());
        $out = $worker->getOutput();
        preg_match('/STATUS:(\d+)/', $out, $status);
        preg_match('/ERRORS:(.*)/', $out, $errors);

        return [
            'status' => (int) ($status[1] ?? 0),
            'errors' => trim($errors[1] ?? ''),
            'outcome' => str_contains($out, 'SUCCESS') ? 'SUCCESS' : (str_contains($out, 'REJECTED') ? 'REJECTED' : 'UNKNOWN'),
        ];
    }
}
