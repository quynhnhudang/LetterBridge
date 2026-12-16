<?php

declare(strict_types=1);

namespace App\Translation;

use App\Models\HouseholdMember;
use App\Models\Obligation;
use Letterbridge\Domain\Extraction\DocumentType;
use Letterbridge\Domain\Extraction\Money;
use Letterbridge\Domain\Language;
use Letterbridge\Domain\Obligation\ObligationStatus;

/**
 * A plain-language summary of a confirmed letter, in the reader's own
 * language (D27). It is built only from what a Helper confirmed and from
 * fixed, translated sentences: no letter text and no AI. The confirmed
 * "what needs to be done" is left out, because it is in the letter's
 * language, not the reader's.
 */
final readonly class LetterSummary
{
    /**
     * @param  list<string>  $sentences
     */
    private function __construct(
        public Language $language,
        public array $sentences,
    ) {}

    public static function for(Obligation $obligation, HouseholdMember $reader): self
    {
        $locale = $reader->language->value;
        $sender = $obligation->counterparty?->name;
        $amount = $obligation->amount_cents === null ? null : Money::fromCents($obligation->amount_cents)->format();
        $date = $obligation->due_at?->setTimezone($obligation->household->timezone)->settings(['locale' => $locale])->isoFormat('LL');

        $sentences = array_values(array_filter([
            self::whoSentIt($obligation->document_type, $sender, $locale),
            ...self::whatAndWhen($obligation->document_type, $amount, $date, $locale),
            self::status($obligation, $reader, $locale),
        ]));

        return new self($reader->language, $sentences);
    }

    private static function whoSentIt(DocumentType $type, ?string $sender, string $locale): ?string
    {
        if ($sender === null && $type === DocumentType::Other) {
            return null;
        }

        if ($sender === null) {
            return match ($type) {
                DocumentType::Bill => __('This letter is a bill.', [], $locale),
                DocumentType::Insurance => __('This letter is about insurance.', [], $locale),
                DocumentType::School => __('This letter is from a school.', [], $locale),
                DocumentType::Appointment => __('This letter is about an appointment.', [], $locale),
                DocumentType::Government => __('This letter is from a government office.', [], $locale),
            };
        }

        $replace = ['sender' => $sender];

        return match ($type) {
            DocumentType::Bill => __(':sender sent a bill.', $replace, $locale),
            DocumentType::Insurance => __(':sender sent a letter about insurance.', $replace, $locale),
            DocumentType::School => __(':sender sent a letter from school.', $replace, $locale),
            DocumentType::Appointment => __(':sender sent a letter about an appointment.', $replace, $locale),
            DocumentType::Government => __(':sender sent a letter from a government office.', $replace, $locale),
            DocumentType::Other => __(':sender sent a letter.', $replace, $locale),
        };
    }

    /**
     * @return list<string>
     */
    private static function whatAndWhen(DocumentType $type, ?string $amount, ?string $date, string $locale): array
    {
        if ($type === DocumentType::Appointment) {
            $sentences = [];

            if ($date !== null) {
                $sentences[] = __('The appointment is on :date.', ['date' => $date], $locale);
            }

            if ($amount !== null) {
                $sentences[] = __('The amount is :amount.', ['amount' => $amount], $locale);
            }

            return $sentences;
        }

        if ($amount === null && $date === null) {
            return [];
        }

        $replace = ['amount' => $amount, 'date' => $date];

        if ($type === DocumentType::Bill) {
            return [match (true) {
                $date === null => __('Pay :amount.', $replace, $locale),
                $amount === null => __('Pay by :date.', $replace, $locale),
                default => __('Pay :amount by :date.', $replace, $locale),
            }];
        }

        return [match (true) {
            $date === null => __('The amount is :amount.', $replace, $locale),
            $amount === null => __('It is due by :date.', $replace, $locale),
            default => __('The amount is :amount, due by :date.', $replace, $locale),
        }];
    }

    private static function status(Obligation $obligation, HouseholdMember $reader, string $locale): string
    {
        return match ($obligation->status) {
            ObligationStatus::Done => __('Someone in your household marked it done.', [], $locale),
            ObligationStatus::Dismissed => __('A Helper dismissed it, so no one gets reminders about it.', [], $locale),
            ObligationStatus::Open => $reader->reminders_enabled && $obligation->due_at?->isFuture()
                ? __('It is still to do. Email reminders are on for you.', [], $locale)
                : __('It is still to do.', [], $locale),
        };
    }
}
