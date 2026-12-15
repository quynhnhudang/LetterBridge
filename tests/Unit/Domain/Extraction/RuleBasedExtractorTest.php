<?php

declare(strict_types=1);

use Letterbridge\Domain\Extraction\Confidence;
use Letterbridge\Domain\Extraction\ExtractionResult;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\LetterText;
use Letterbridge\Domain\Extraction\ProposedField;
use Letterbridge\Domain\Extraction\RuleBasedExtractor;

/**
 * @param  string|array<int, string>  $pages
 */
function extractFrom(string|array $pages, string $reference = '2026-12-01'): ExtractionResult
{
    $pages = is_string($pages) ? [1 => $pages] : $pages;

    return (new RuleBasedExtractor)->extract(new LetterText($pages), $reference, 'America/Los_Angeles');
}

function proposal(ExtractionResult $result, FieldName $field): ProposedField
{
    return $result->get($field) ?? throw new RuntimeException("No proposal for {$field->value}.");
}

/** The exact text a proposal's source span points at. */
function sourceText(ProposedField $field, string|array $pages): string
{
    $pages = is_string($pages) ? [1 => $pages] : $pages;
    $span = $field->source ?? throw new RuntimeException('No source span.');

    return substr($pages[$span->page], $span->start, $span->end - $span->start);
}

const SAMPLE_BILL = "Sample Utility Co. - FICTIONAL TEST LETTER\nAccount TEST-0000-0000. Amount due: \$123.45. Due December 22.\n";

describe('the sample bill', function (): void {
    beforeEach(fn () => $this->result = extractFrom(SAMPLE_BILL));

    it('proposes the sender from the letterhead, without the tagline', function (): void {
        $field = proposal($this->result, FieldName::Counterparty);

        expect($field->value)->toBe('Sample Utility Co.')
            ->and($field->confidence)->toBe(Confidence::Medium)
            ->and(sourceText($field, SAMPLE_BILL))->toBe('Sample Utility Co.');
    });

    it('proposes the labelled amount in cents-safe form, pointing at its source', function (): void {
        $field = proposal($this->result, FieldName::Amount);

        expect($field->value)->toBe('123.45')
            ->and($field->confidence)->toBe(Confidence::High)
            ->and(sourceText($field, SAMPLE_BILL))->toBe('$123.45');
    });

    it('places a due date with no year after the reference day, with low confidence', function (): void {
        $field = proposal($this->result, FieldName::DueDate);

        expect($field->value)->toBe('2026-12-22')
            ->and($field->confidence)->toBe(Confidence::Low)
            ->and(sourceText($field, SAMPLE_BILL))->toBe('December 22');
        expect(proposal(extractFrom(SAMPLE_BILL, '2026-12-23'), FieldName::DueDate)->value)->toBe('2027-12-22');
    });

    it('proposes the account reference and the type', function (): void {
        expect(proposal($this->result, FieldName::AccountReference)->value)->toBe('TEST-0000-0000')
            ->and(proposal($this->result, FieldName::DocumentType)->value)->toBe('bill');
    });
});

describe('amounts', function (): void {
    it('reads labelled amounts in all three languages', function (string $text, string $expected): void {
        expect(proposal(extractFrom($text), FieldName::Amount)->value)->toBe($expected);
    })->with([
        'English' => ["Total amount due: \$1,250.00\n", '1250.00'],
        'Spanish' => ["Total a pagar: \$63.40\n", '63.40'],
        'Vietnamese' => ["Số tiền phải trả: \$95.30\n", '95.30'],
        'premium' => ["Premium due \$412.00 by the date below.\n", '412.00'],
    ]);

    it('falls back to the first dollar amount, with low confidence', function (): void {
        $field = proposal(extractFrom("Thank you for your payment of \$20.00 last month.\n"), FieldName::Amount);

        expect($field->value)->toBe('20.00')->and($field->confidence)->toBe(Confidence::Low);
    });

    it('proposes no amount when there is none', function (): void {
        expect(extractFrom("Please return the signed form.\n")->get(FieldName::Amount))->toBeNull();
    });
});

describe('due dates', function (): void {
    it('reads dates in each language and form', function (string $text, string $expected, Confidence $confidence): void {
        $field = proposal(extractFrom($text), FieldName::DueDate);

        expect($field->value)->toBe($expected)->and($field->confidence)->toBe($confidence);
    })->with([
        'English, full' => ["Due date: January 15, 2027\n", '2027-01-15', Confidence::High],
        'English, abbreviated' => ["Pay by Feb. 5, 2027\n", '2027-02-05', Confidence::High],
        'US numeric is month first' => ["Pay by 02/01/2027\n", '2027-02-01', Confidence::Medium],
        'ISO' => ["Due on 2027-03-04\n", '2027-03-04', Confidence::High],
        'appointment' => ["Your appointment is on January 20, 2027 at 9:30 AM.\n", '2027-01-20', Confidence::High],
        'Spanish' => ["Fecha de vencimiento: 18 de enero de 2027\n", '2027-01-18', Confidence::High],
        'Spanish, before' => ["Pagar antes del 5 de febrero de 2027.\n", '2027-02-05', Confidence::High],
        'Vietnamese numeric is day first' => ["Hạn thanh toán: 20/01/2027\n", '2027-01-20', Confidence::Medium],
        'Vietnamese words' => ["Hạn chót: ngày 10 tháng 2 năm 2027\n", '2027-02-10', Confidence::High],
        'a weaker "by"' => ["Please return the signed form by March 3, 2027.\n", '2027-03-03', Confidence::Medium],
    ]);

    it('skips a date that does not exist', function (): void {
        expect(extractFrom("Due date: February 30, 2027\n")->get(FieldName::DueDate))->toBeNull();
    });

    it('does not guess a due date without a label', function (): void {
        expect(extractFrom("We wrote to you on January 4, 2027.\n")->get(FieldName::DueDate))->toBeNull();
    });
});

describe('other fields', function (): void {
    it('reads account and policy references, which must contain a digit', function (string $text, ?string $expected): void {
        expect(extractFrom($text)->get(FieldName::AccountReference)?->value)->toBe($expected);
    })->with([
        'account number' => ["Account number: SPC-4821-0093\n", 'SPC-4821-0093'],
        'policy' => ["Policy number: RM-77120\n", 'RM-77120'],
        'Spanish' => ["Número de cuenta: GAS-5512-0071\n", 'GAS-5512-0071'],
        'Vietnamese' => ["Số tài khoản: DIEN-3301-4410\n", 'DIEN-3301-4410'],
        'a word, not a reference' => ["Your policy will renew soon.\n", null],
    ]);

    it('proposes the first sentence that asks for something as the action', function (): void {
        $text = "Lincoln Elementary School\nDear parent,\nThe trip is next month. Please return the signed form by March 3, 2027. Thank you.\n";
        $field = proposal(extractFrom($text), FieldName::ActionRequired);

        expect($field->value)->toBe('Please return the signed form by March 3, 2027.')
            ->and(sourceText($field, $text))->toBe($field->value);
    });

    it('recognises the kind of letter', function (string $text, string $type): void {
        expect(proposal(extractFrom($text), FieldName::DocumentType)->value)->toBe($type);
    })->with([
        'insurance' => ["Riverside Mutual Insurance\nYour policy premium is due.\n", 'insurance'],
        'school' => ["Lincoln Elementary School\nDear parent of a student,\n", 'school'],
        'appointment' => ["Riverside Family Clinic\nYour appointment with the doctor\n", 'appointment'],
        'government' => ["County Tax Office\nProperty tax for the county\n", 'government'],
        'nothing to go on' => ["Hello.\n", 'other'],
    ]);

    it('finds facts on later pages, with the right page in the source', function (): void {
        $pages = [1 => "Sample Power Co.\nPage one has no amount.\n", 2 => "Amount due: \$87.12\n"];
        $field = proposal(extractFrom($pages), FieldName::Amount);

        expect($field->source?->page)->toBe(2)->and(sourceText($field, $pages))->toBe('$87.12');
    });

    it('proposes nothing but an "other" type for an empty letter', function (): void {
        expect(array_map(fn (ProposedField $field): string => $field->field->value, extractFrom('')->fields()))->toBe(['document_type']);
    });
});

it('does not mistake a long month name for a short one', function (string $text, string $expected): void {
    expect(proposal(extractFrom($text), FieldName::DueDate)->value)->toBe($expected);
})->with([
    'febrero is not feb' => ["Fecha límite: 5 de febrero de 2027\n", '2027-02-05'],
    'mayo is not may' => ["Fecha límite: 3 de mayo de 2027\n", '2027-05-03'],
    'English May still works' => ["Due date: May 3, 2027\n", '2027-05-03'],
]);
