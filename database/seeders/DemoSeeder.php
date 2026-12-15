<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Jobs\ReadDocument;
use App\Models\Document;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Obligation;
use App\Models\User;
use App\Obligations\ChangeObligationStatus;
use App\Review\ConfirmReview;
use App\Review\LoadReview;
use App\Review\ReviewField;
use App\Uploads\StoreDocument;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;
use Letterbridge\Domain\Obligation\ObligationStatus;
use LogicException;
use RuntimeException;

/**
 * A demo household with letters at every status, for trying Letterbridge and
 * for screenshots: `sail artisan db:seed --class=DemoSeeder`.
 *
 * Everything is synthetic: the people, the household and the letters (the
 * sample letters in tests/Fixtures/letters). It goes through the real code:
 * uploads are encrypted by StoreDocument, read with the real tools by
 * ReadDocument and ExtractFields, confirmed by ConfirmReview, and marked done
 * or dismissed by ChangeObligationStatus, so the activity log fills itself.
 */
final class DemoSeeder extends Seeder
{
    public const string HELPER_EMAIL = 'demo-helper@example.test';

    public const string MEMBER_EMAIL = 'demo-member@example.test';

    public const string PASSWORD = 'letterbridge-demo';

    private const string LETTERS = 'tests/Fixtures/letters';

    /** A queue connection that drops jobs, so one letter can stay "waiting to be read". */
    private const string HOLD_QUEUE = 'demo-hold';

    public function __construct(
        private readonly StoreDocument $store,
        private readonly LoadReview $loadReview,
        private readonly ConfirmReview $confirm,
        private readonly ChangeObligationStatus $changeStatus,
        private readonly ActivityLogger $activity,
    ) {}

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('The demo seeder never runs in production: it creates accounts with a published password.');
        }

        if (User::query()->where('email', self::HELPER_EMAIL)->exists()) {
            $this->command?->warn('The demo data is already there. To start again: sail artisan migrate:fresh, then run this seeder.');

            return;
        }

        $queue = config()->string('queue.default');
        config(['queue.connections.'.self::HOLD_QUEUE => ['driver' => 'null']]);

        // On the console, the request has no user resolver (Laravel adds it when
        // a request comes in), so the activity log would name no one. Use the
        // same resolver as a web request.
        $request = request();
        $resolver = $request->getUserResolver();
        $request->setUserResolver(fn (?string $guard = null) => Auth::guard($guard)->user());

        try {
            $this->seed();
        } finally {
            config(['queue.default' => $queue]);
            Auth::forgetUser();
            $request->setUserResolver($resolver);
        }

        $this->command?->info('Demo household ready. Log in as the Helper ('.self::HELPER_EMAIL.') or the Member ('.self::MEMBER_EMAIL.'), password "'.self::PASSWORD.'".');
    }

    private function seed(): void
    {
        $helper = $this->person('Linh Tran', self::HELPER_EMAIL, Language::English);
        $member = $this->person('Hoa Tran', self::MEMBER_EMAIL, Language::Vietnamese);
        $household = $this->household($helper, $member);

        // Confirmed, with an open deadline: a Vietnamese bill the Member photographed.
        $this->confirmAs($helper, $this->uploadAndRead($household, $member, $this->letter('vi-hoa-don-dien.png'), 'hoa-don-dien.png'), 12);

        // Waiting for a Helper to check what was found.
        $this->uploadAndRead($household, $helper, $this->letter('en-electric-bill.pdf'), 'electric-bill.pdf');

        // Confirmed, then paid: the Member marked it done.
        $paid = $this->confirmAs($helper, $this->uploadAndRead($household, $helper, $this->letter('en-water-bill-no-year.pdf'), 'water-bill.pdf'), 5);
        $this->as($member, fn (): bool => $this->changeStatus->handle($paid, ObligationStatus::Done, $member));

        // Confirmed, then dismissed by the Helper.
        $dismissed = $this->confirmAs($helper, $this->uploadAndRead($household, $helper, $this->letter('en-school-form.pdf'), 'school-form.pdf'), 20);
        $this->as($helper, fn (): bool => $this->changeStatus->handle($dismissed, ObligationStatus::Dismissed, $helper));

        // Failed on our side: reading started, then the job gave up, as when a tool crashes.
        $crashed = $this->upload($household, $member, $this->letter('en-county-tax.png'), 'county-tax.png');
        $crashed->transitionTo(DocumentStatus::Reading);
        (new ReadDocument($crashed))->failed(new RuntimeException('Demo: reading stopped.'));

        // Unreadable: a photo of a blank page has no words to read.
        $blank = $this->blankPage();

        try {
            $this->uploadAndRead($household, $member, $blank, 'photo.png');
        } finally {
            unlink($blank);
        }

        // Still waiting to be read: its reading job is dropped, so it stays in this state.
        $this->upload($household, $helper, $this->letter('es-seguro-medico.pdf'), 'seguro-medico.pdf');
    }

    private function person(string $name, string $email, Language $locale): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'locale' => $locale, 'password' => self::PASSWORD]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** The household as the app builds it: created by the Helper, then the Member joins by invitation. */
    private function household(User $helper, User $member): Household
    {
        return DB::transaction(function () use ($helper, $member): Household {
            $household = Household::create(['name' => 'Tran family (demo)', 'timezone' => 'America/Los_Angeles']);

            $this->as($helper, function () use ($household, $helper, $member): void {
                $household->members()->create([
                    'user_id' => $helper->id,
                    'role' => HouseholdRole::Helper,
                    'language' => Language::English,
                    'timezone' => $household->timezone,
                ]);
                $this->activity->record(ActivityAction::HouseholdCreated, $household->id, $household);

                $invitation = $household->invitations()->create([
                    'email' => $member->email,
                    'role' => HouseholdRole::Member,
                    'language' => Language::Vietnamese,
                    'timezone' => $household->timezone,
                    'invited_by' => $helper->id,
                    'expires_at' => now()->addDays(7),
                ]);
                $this->activity->record(ActivityAction::MemberInvited, $household->id, $invitation, ['role' => HouseholdRole::Member->value]);

                $this->as($member, function () use ($household, $member, $invitation): void {
                    $membership = HouseholdMember::create([
                        'household_id' => $household->id,
                        'user_id' => $member->id,
                        'role' => HouseholdRole::Member,
                        'language' => Language::Vietnamese,
                        'timezone' => $household->timezone,
                    ]);
                    $invitation->forceFill(['accepted_at' => now()])->save();
                    $this->activity->record(ActivityAction::MemberJoined, $household->id, $membership, [
                        'role' => HouseholdRole::Member->value,
                        'invitation_id' => $invitation->id,
                    ]);
                });
            });

            return $household;
        });
    }

    /** Uploads through StoreDocument, with its reading job held back. */
    private function upload(Household $household, User $uploader, string $path, string $name): Document
    {
        config(['queue.default' => self::HOLD_QUEUE]);

        return $this->as($uploader, fn (): Document => $this->store->handle($household, $uploader, new UploadedFile($path, $name, null, null, true)));
    }

    /**
     * Uploads, then reads and extracts with the real tools, as the queue
     * worker would: with no one signed in, so the log says Letterbridge did it.
     */
    private function uploadAndRead(Household $household, User $uploader, string $path, string $name): Document
    {
        $document = $this->upload($household, $uploader, $path, $name);

        config(['queue.default' => 'sync']);
        Auth::forgetUser();
        ReadDocument::dispatchSync($document);

        return $document->refresh();
    }

    /**
     * Confirms what the software found, except the due date: the sample
     * letters' dates are fixed, so the Helper corrects it to $dueInDays days
     * from today in the household's time zone, and the demo never looks out
     * of date. The review records that as a correction.
     */
    private function confirmAs(User $helper, Document $document, int $dueInDays): Obligation
    {
        $answers = array_map(fn (ReviewField $field): ?string => $field->value, $this->loadReview->for($document)['fields']);
        $answers[FieldName::DueDate->value] = now($document->household->timezone)->addDays($dueInDays)->toDateString();

        return $this->as($helper, fn () => $this->confirm->handle($document, $helper, $answers))
            ?? throw new LogicException("Demo letter {$document->id} was not ready for review.");
    }

    /**
     * Runs $action signed in as $user, so the activity log names them.
     *
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function as(User $user, callable $action): mixed
    {
        $previous = Auth::user();
        Auth::setUser($user);

        try {
            return $action();
        } finally {
            $previous instanceof User ? Auth::setUser($previous) : Auth::forgetUser();
        }
    }

    private function letter(string $file): string
    {
        return base_path(self::LETTERS.'/'.$file);
    }

    /** A blank white page as a PNG file; the caller deletes it. */
    private function blankPage(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'letterbridge-demo-');
        $image = imagecreatetruecolor(1275, 1650);
        imagefill($image, 0, 0, 0xFFFFFF);
        imagepng($image, $path);

        return $path;
    }
}
