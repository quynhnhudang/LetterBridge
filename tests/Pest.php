<?php

declare(strict_types=1);

use App\Jobs\ExtractFields;
use App\Models\Document;
use App\Models\DocumentText;
use App\Models\Household;
use App\Models\User;
use App\Reading\ReadMethod;
use App\Vault\DocumentVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Household\HouseholdRole;
use Tests\TestCase;

/*
 * Feature tests boot Laravel and get a fresh database for every test.
 * Unit tests under tests/Unit run as plain PHP, which is how we prove
 * that the domain core does not depend on the framework.
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Creates a household with one person in it and returns both.
 *
 * @return array{0: Household, 1: User}
 */
function householdWith(HouseholdRole $role = HouseholdRole::Helper): array
{
    $user = User::factory()->create();
    $household = Household::factory()->withMember($user, $role)->create();

    return [$household, $user];
}

function addToHousehold(Household $household, HouseholdRole $role = HouseholdRole::Member): User
{
    $user = User::factory()->create();
    $household->members()->create([
        'user_id' => $user->id,
        'role' => $role,
        'language' => $user->locale,
        'timezone' => $household->timezone,
    ]);

    return $user;
}

/**
 * Fakes the four reading tools. Each value is the output for that tool, a
 * fake result, or a closure that gets the PendingProcess. Any other command
 * fails the test.
 *
 * @param  array<string, string|FakeProcessResult|Closure>  $outputs
 */
function fakeTools(array $outputs): void
{
    $fakes = [];

    foreach ($outputs as $tool => $output) {
        $fakes["'{$tool}' *"] = is_string($output) ? Process::result($output) : $output;
    }

    Process::fake($fakes)->preventStrayProcesses();
}

function ran(string $tool): Closure
{
    return fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === $tool;
}

const BILL_TEXT = "Sample Power Co. - FICTIONAL TEST LETTER\nAccount number: SPC-4821-0093\nAmount due: \$87.12\nDue date: January 15, 2027\nPlease pay by the due date.\n";

/**
 * A document that has been read and is waiting for extraction.
 */
function documentReadAs(string $text, ?Household $household = null, ?string $createdAt = null): Document
{
    $document = Document::factory()->for($household ?? Household::factory()->create(['timezone' => 'America/Los_Angeles']))
        ->create(['status' => DocumentStatus::Extracting]);

    if ($createdAt !== null) {
        $document->forceFill(['created_at' => $createdAt])->save();
    }

    $document->texts()->create([
        'page' => 1,
        'method' => ReadMethod::PdfText,
        'encrypted_text' => app(DocumentVault::class)->encryptText($document->vaultEntry(), $document->id, DocumentText::purpose(1), $text),
        'word_count' => 20,
    ]);

    return $document;
}

/**
 * A document of the given household that has been read and had its fields
 * proposed, so it waits for a Helper's review.
 */
function documentAwaitingReview(Household $household, string $text = BILL_TEXT): Document
{
    $document = documentReadAs($text, $household);
    ExtractFields::dispatchSync($document);

    return $document->refresh();
}
