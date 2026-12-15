<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\FieldReview;
use App\Models\Household;
use App\Models\Obligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\File;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Extraction\ReviewStatus;
use Letterbridge\Domain\Obligation\ObligationStatus;

/*
 * The demo seeder goes through the real upload, reading and review code, so
 * it runs the real reading tools, like RealToolsTest.
 */

it('creates a demo household with letters at every status', function (): void {
    $this->seed(DemoSeeder::class);

    $household = Household::query()->sole();
    $statuses = $household->documents()->get()
        ->map(fn (Document $document): string => $document->status->value.($document->failure_reason ? ':'.$document->failure_reason->value : ''))
        ->sort()->values()->all();

    expect($household->name)->toBe('Tran family (demo)')
        ->and($statuses)->toBe([
            'confirmed', 'confirmed', 'confirmed',
            'failed:processing_error', 'failed:unreadable',
            'needs_review',
            'uploaded',
        ])
        ->and(Obligation::query()->pluck('status')->map->value->sort()->values()->all())->toBe(['dismissed', 'done', 'open']);
});

it('confirms what the software found, with the due date moved to a date relative to today', function (): void {
    // Late in the evening in Los Angeles, when the UTC date is already the next day.
    $this->travelTo(CarbonImmutable::parse('2031-03-09 23:30', 'America/Los_Angeles'));
    $this->seed(DemoSeeder::class);

    $expected = json_decode(File::get(fixture('letters/vi-hoa-don-dien.json')), true)['expected'];
    $open = Obligation::query()->where('status', ObligationStatus::Open)->with(['counterparty', 'review.fields'])->sole();
    $corrected = $open->review->fields
        ->filter(fn (FieldReview $field): bool => $field->status === ReviewStatus::Corrected)
        ->map(fn (FieldReview $field): string => $field->field->value)
        ->values()->all();

    expect($open->counterparty?->name)->toBe($expected['counterparty'])
        ->and($open->amount_cents)->toBe((int) round((float) $expected['amount'] * 100))
        ->and($open->due_at?->timezone('America/Los_Angeles')->toDateString())->toBe('2031-03-21')
        ->and($corrected)->toBe(['due_date']);
});

it('gives every demo deadline a due date after today', function (): void {
    $this->seed(DemoSeeder::class);

    expect(Obligation::query()->get()->every(fn (Obligation $obligation): bool => $obligation->due_at?->isFuture() === true))->toBeTrue();
});

it('stores the letters encrypted, like any upload', function (): void {
    $this->seed(DemoSeeder::class);

    $bill = Document::query()->where('status', DocumentStatus::NeedsReview)->sole();
    $stored = File::get(config('letterbridge.vault.path').'/'.$bill->vault_path);

    expect($stored)->not->toContain('Sample Power Co.')
        ->and($bill->original_name)->toBe('electric-bill.pdf');
});

it('lets both demo people log in', function (string $email): void {
    $this->seed(DemoSeeder::class);

    $this->post('/login', ['email' => $email, 'password' => DemoSeeder::PASSWORD])
        ->assertRedirect('/dashboard');

    expect(User::query()->where('email', $email)->sole()->hasVerifiedEmail())->toBeTrue();
})->with([DemoSeeder::HELPER_EMAIL, DemoSeeder::MEMBER_EMAIL]);

it('fills the activity log with who did what', function (): void {
    $this->seed(DemoSeeder::class);

    $helper = User::query()->where('email', DemoSeeder::HELPER_EMAIL)->sole();
    $member = User::query()->where('email', DemoSeeder::MEMBER_EMAIL)->sole();
    $actor = fn (ActivityAction $action): array => ActivityLog::query()->where('action', $action)->pluck('actor_id')->unique()->values()->all();

    expect($actor(ActivityAction::HouseholdCreated))->toBe([$helper->id])
        ->and($actor(ActivityAction::MemberJoined))->toBe([$member->id])
        ->and($actor(ActivityAction::DocumentConfirmed))->toBe([$helper->id])
        ->and($actor(ActivityAction::ObligationDone))->toBe([$member->id])
        ->and($actor(ActivityAction::ObligationDismissed))->toBe([$helper->id])
        // Reading runs in the queue, where no one is signed in.
        ->and($actor(ActivityAction::DocumentRead))->toBe([null])
        ->and($actor(ActivityAction::DocumentReadFailed))->toBe([null]);
});

it('does nothing the second time', function (): void {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Household::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe(2);
});

it('refuses to run in production', function (): void {
    app()->instance('env', 'production');

    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class, 'never runs in production')
        ->and(fn () => $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])->run())->toThrow(RuntimeException::class)
        ->and(User::query()->count())->toBe(0);
});
