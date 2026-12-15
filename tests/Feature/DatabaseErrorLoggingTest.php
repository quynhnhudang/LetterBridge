<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/*
 * A failed query must be logged with names and codes only: never the SQL
 * statement, its values or MySQL's own message, which repeats values such as
 * a duplicated email address.
 */

/**
 * Runs a query that must fail against the real database and returns its exception.
 */
function failingQuery(Closure $query): QueryException
{
    try {
        DB::transaction($query);
    } catch (QueryException $exception) {
        return $exception;
    }

    throw new LogicException('The query was expected to fail.');
}

/**
 * @param  array<string, mixed>  $expectedContext
 */
function expectLoggedSafely(QueryException $exception, array $expectedContext): void
{
    Log::spy();

    report($exception);

    // Exactly one entry, with exactly these details: Laravel's default report did not run.
    Log::shouldHaveReceived('error')->once();
    Log::shouldHaveReceived('error')->with('A database query failed.', $expectedContext);
}

it('logs a duplicate entry without the duplicated value', function (): void {
    User::factory()->create(['email' => 'duplicate@example.test']);

    $exception = failingQuery(fn () => DB::table('users')->insert([
        'name' => 'Copy', 'email' => 'duplicate@example.test', 'password' => 'not-a-real-hash',
    ]));

    expectLoggedSafely($exception, [
        'exception' => UniqueConstraintViolationException::class,
        'sqlstate' => '23000',
        'driver_code' => 1062,
        'table' => 'users',
        'constraint' => 'users.users_email_unique',
    ]);
});

it('logs a foreign key failure with the constraint name', function (): void {
    // A real user, so the household is the only reference that can fail:
    // MySQL does not promise which foreign key it checks first.
    $user = User::factory()->create();

    $exception = failingQuery(fn () => DB::table('household_members')->insert([
        'household_id' => 'no-such-household', 'user_id' => $user->id, 'role' => 'member', 'language' => 'en', 'timezone' => 'UTC',
    ]));

    expectLoggedSafely($exception, [
        'exception' => QueryException::class,
        'sqlstate' => '23000',
        'driver_code' => 1452,
        'table' => 'household_members',
        'constraint' => 'household_members_household_id_foreign',
    ]);
});

it('logs a missing required value with the table name', function (): void {
    $exception = failingQuery(fn () => DB::table('households')->insert([
        'id' => 'some-id', 'name' => null, 'timezone' => 'UTC',
    ]));

    expectLoggedSafely($exception, [
        'exception' => QueryException::class,
        'sqlstate' => '23000',
        'driver_code' => 1048,
        'table' => 'households',
        'constraint' => null,
    ]);
});

it('keeps query values out of exception messages', function (): void {
    $exception = failingQuery(fn () => DB::table('households')->insert([
        'id' => 'some-id', 'name' => null, 'timezone' => 'Secret/Value',
    ]));

    expect($exception->getMessage())->toContain('values (?, ?, ?)')
        ->and($exception->getMessage())->not->toContain('Secret/Value');
});
