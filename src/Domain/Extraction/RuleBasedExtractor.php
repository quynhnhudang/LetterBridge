<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * Proposes the facts of a letter with plain rules: labels ("Amount due:",
 * "Fecha de vencimiento:", "Hạn thanh toán:") followed by a value in a known
 * form. No AI: every proposal can be explained by pointing at its source.
 *
 * It knows English, Spanish and Vietnamese labels. Numeric dates are read as
 * month/day/year, except after a Vietnamese label, where day/month/year is
 * the custom. A proposal is only a proposal: a Helper confirms every field.
 */
final class RuleBasedExtractor
{
    private const array MONTHS = [
        'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6,
        'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8,
        'sep' => 9, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6,
        'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10,
        'noviembre' => 11, 'diciembre' => 12,
    ];

    private const string AMOUNT_LABELS = 'total amount due|amount due|total due|balance due|minimum payment due|premium due|payment due|amount to pay'
        .'|total a pagar|monto a pagar|monto adeudado|cantidad a pagar|saldo pendiente'
        .'|số tiền phải trả|số tiền cần thanh toán|số tiền thanh toán|tổng số tiền|tổng cộng';

    /** Labels that name a deadline directly, so a full date after them is a confident proposal. */
    private const string DATE_LABELS = 'payment due date|due date|due by|due on|please pay by|pay by|payment due|appointment date|your appointment is on|appointment is on|due'
        .'|fecha de vencimiento|fecha límite|pagar antes del|pague antes del|vence el|su cita es el'
        .'|hạn thanh toán|hạn chót|ngày đến hạn|lịch hẹn vào ngày|trước ngày';

    /** A weaker clue: "return the form by March 3". */
    private const string WEAK_DATE_LABELS = 'by|antes del|antes de';

    private const string VIETNAMESE_DATE_LABELS = 'hạn thanh toán|hạn chót|ngày đến hạn|lịch hẹn vào ngày|trước ngày';

    private const string ACCOUNT_LABELS = 'account number|account no\.?|account #|account|policy number|policy no\.?|policy|member id|customer number|reference number|case number'
        .'|número de cuenta|número de póliza|cuenta|póliza'
        .'|số tài khoản|mã khách hàng|số hợp đồng';

    private const string ORGANIZATION_WORDS = 'co\.|company|inc\.?|llc|corp|clinic|hospital|school|district|insurance|bank|office|department|utility|power|water|gas|electric'
        .'|compañía|seguro|clínica|escuela|oficina|công ty|trường|bệnh viện|ngân hàng|phòng khám';

    private const array ACTION_TRIGGERS = ['please', 'you must', 'you need to', 'por favor', 'favor de', 'debe', 'vui lòng'];

    /** @var array<string, list<string>> */
    private const array TYPE_KEYWORDS = [
        'bill' => ['amount due', 'bill', 'invoice', 'statement', 'factura', 'total a pagar', 'hóa đơn', 'số tiền phải trả'],
        'insurance' => ['insurance', 'policy', 'premium', 'coverage', 'seguro', 'póliza', 'bảo hiểm'],
        'school' => ['school', 'student', 'teacher', 'permission form', 'escuela', 'estudiante', 'trường', 'học sinh', 'phụ huynh'],
        'appointment' => ['appointment', 'clinic', 'doctor', 'cita', 'clínica', 'lịch hẹn', 'phòng khám'],
        'government' => ['tax', 'county', 'irs', 'social security', 'department of', 'city of', 'impuesto', 'condado', 'thuế', 'ủy ban'],
    ];

    /**
     * @param  string  $referenceDate  "2026-12-01": the day the letter arrived, used for dates written without a year
     * @param  string  $timezone  the household's time zone
     */
    public function extract(LetterText $letter, string $referenceDate, string $timezone): ExtractionResult
    {
        return new ExtractionResult(array_values(array_filter([
            $this->documentType($letter),
            $this->counterparty($letter),
            $this->amount($letter),
            $this->dueDate($letter, $referenceDate, $timezone),
            $this->accountReference($letter),
            $this->actionRequired($letter),
        ])));
    }

    private function documentType(LetterText $letter): ProposedField
    {
        $text = mb_strtolower(implode("\n", $letter->pages));
        $scores = [];

        foreach (self::TYPE_KEYWORDS as $type => $keywords) {
            $scores[$type] = 0;

            foreach ($keywords as $keyword) {
                $scores[$type] += (int) preg_match_all('/(?<!\p{L})'.preg_quote($keyword, '/').'(?!\p{L})/u', $text);
            }
        }

        arsort($scores);
        [$best, $second] = array_values($scores);
        $type = (string) array_key_first($scores);

        if ($best === 0) {
            return new ProposedField(FieldName::DocumentType, DocumentType::Other->value, Confidence::Low);
        }

        $confidence = $best >= 2 && $best > $second ? Confidence::Medium : Confidence::Low;

        return new ProposedField(FieldName::DocumentType, $type, $confidence);
    }

    /**
     * The sender is usually the letterhead: the first line of the first page,
     * without a tagline after a dash or a bar.
     */
    private function counterparty(LetterText $letter): ?ProposedField
    {
        $page = $letter->pages[1] ?? '';

        if (preg_match('/^[ \t]*(?<value>\S[^\n]*?)[ \t]*(?:\s[-–|]\s[^\n]*)?$/mu', $page, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        [$name, $start] = $match['value'];
        $name = mb_substr($name, 0, 120);

        if (preg_match('/\p{L}/u', $name) !== 1) {
            return null;
        }

        $confidence = preg_match('/(?<!\p{L})(?:'.self::ORGANIZATION_WORDS.')(?!\p{L})/iu', $name) === 1
            ? Confidence::Medium
            : Confidence::Low;

        return new ProposedField(FieldName::Counterparty, $name, $confidence, new SourceSpan(1, $start, $start + strlen($name)));
    }

    private function amount(LetterText $letter): ?ProposedField
    {
        $labelled = '/(?<!\p{L})(?:'.self::AMOUNT_LABELS.')\s*[:\-]?\s*(?<value>\$\s?\d[\d,]*(?:\.\d{1,2})?|\d[\d,]*\.\d{2})/iu';
        $anyDollar = '/(?<value>\$\s?\d[\d,]*(?:\.\d{2})?)/u';

        foreach ([[$labelled, Confidence::High], [$anyDollar, Confidence::Low]] as [$pattern, $confidence]) {
            foreach ($letter->pages as $number => $text) {
                preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

                foreach ($matches as $match) {
                    [$value, $start] = $match['value'];

                    try {
                        $money = Money::parse($value);
                    } catch (InvalidValue) {
                        continue;
                    }

                    return new ProposedField(FieldName::Amount, $money->toDecimal(), $confidence, new SourceSpan($number, $start, $start + strlen($value)));
                }
            }
        }

        return null;
    }

    private function dueDate(LetterText $letter, string $referenceDate, string $timezone): ?ProposedField
    {
        foreach ([self::DATE_LABELS => false, self::WEAK_DATE_LABELS => true] as $labels => $weak) {
            foreach ($letter->pages as $number => $text) {
                preg_match_all('/(?<!\p{L})(?<label>'.$labels.')(?!\p{L})\s*[:\-]?\s*(?:on\s+|el\s+|ngày\s+)?/iu', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

                foreach ($matches as $match) {
                    $offset = $match[0][1] + strlen($match[0][0]);
                    $dayFirst = preg_match('/^(?:'.self::VIETNAMESE_DATE_LABELS.')$/iu', $match['label'][0]) === 1;
                    $found = $this->dateAt($text, $offset, $dayFirst);

                    if ($found === null) {
                        continue;
                    }

                    [$month, $day, $year, $length, $confidence] = $found;

                    try {
                        $dueDate = $year === null
                            ? DueDate::nextOccurrence($month, $day, $referenceDate, $timezone)
                            : DueDate::fromString(sprintf('%04d-%02d-%02d', $year, $month, $day), $timezone);
                    } catch (InvalidValue) {
                        continue;
                    }

                    if ($weak && $confidence === Confidence::High) {
                        $confidence = Confidence::Medium;
                    }

                    return new ProposedField(FieldName::DueDate, $dueDate->date, $confidence, new SourceSpan($number, $offset, $offset + $length));
                }
            }
        }

        return null;
    }

    /**
     * Reads a date that starts exactly at $offset.
     *
     * @return array{int, int, int|null, int, Confidence}|null month, day, year, length in bytes, confidence
     */
    private function dateAt(string $text, int $offset, bool $dayFirst): ?array
    {
        // Longest names first, so "febrero" is not read as "feb" followed by "rero".
        $names = array_keys(self::MONTHS);
        usort($names, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $months = '(?:'.implode('|', $names).')(?!\p{L})';
        $forms = [
            // December 22, 2026 · Dec. 22 · December 22nd
            'named' => '/\G(?<month>'.$months.')\.?\s+(?<day>\d{1,2})(?:st|nd|rd|th)?(?:,?\s+(?<year>\d{4}))?(?!\d)/iu',
            // 22 de diciembre de 2026
            'spanish' => '/\G(?<day>\d{1,2})\s+de\s+(?<month>'.$months.')(?:\s+(?:de|del)\s+(?<year>\d{4}))?/iu',
            // 22 tháng 12 năm 2026
            'vietnamese' => '/\G(?<day>\d{1,2})\s+tháng\s+(?<month>\d{1,2})(?:\s+năm\s+(?<year>\d{4}))?/iu',
            // 2026-12-22
            'iso' => '/\G(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})(?!\d)/u',
            // 12/22/2026, or 22/12/2026 after a Vietnamese label
            'numeric' => '/\G(?<first>\d{1,2})\/(?<second>\d{1,2})\/(?<year>\d{4})(?!\d)/u',
        ];

        foreach ($forms as $form => $pattern) {
            if (preg_match($pattern, $text, $match, 0, $offset) !== 1) {
                continue;
            }

            if ($form === 'numeric') {
                [$month, $day] = $dayFirst ? [$match['second'], $match['first']] : [$match['first'], $match['second']];
            } else {
                $month = $match['month'];
                $day = $match['day'];
            }

            $month = ctype_digit($month) ? (int) $month : (self::MONTHS[mb_strtolower($month)] ?? 0);
            $year = isset($match['year']) && $match['year'] !== '' ? (int) $match['year'] : null;

            $confidence = match (true) {
                $year === null => Confidence::Low,
                $form === 'numeric' => Confidence::Medium,
                default => Confidence::High,
            };

            return [$month, (int) $day, $year, strlen($match[0]), $confidence];
        }

        return null;
    }

    private function accountReference(LetterText $letter): ?ProposedField
    {
        $pattern = '/(?<!\p{L})(?i:'.self::ACCOUNT_LABELS.')\s*[:#]?\s*(?<value>(?=[A-Z0-9-]*\d)[A-Z0-9][A-Z0-9-]{2,30}[A-Z0-9])(?![A-Za-z0-9])/u';

        foreach ($letter->pages as $number => $text) {
            if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) === 1) {
                [$value, $start] = $match['value'];

                return new ProposedField(FieldName::AccountReference, $value, Confidence::High, new SourceSpan($number, $start, $start + strlen($value)));
            }
        }

        return null;
    }

    /**
     * The first sentence that asks the reader to do something.
     */
    private function actionRequired(LetterText $letter): ?ProposedField
    {
        $triggers = implode('|', array_map(fn (string $trigger): string => preg_quote($trigger, '/'), self::ACTION_TRIGGERS));
        $pattern = '/(?<value>[^.!?\n]*(?<!\p{L})(?:'.$triggers.')(?!\p{L})[^.!?\n]*[.!?]?)/iu';

        foreach ($letter->pages as $number => $text) {
            if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            [$raw, $start] = $match['value'];
            $trimmed = ltrim($raw);
            $start += strlen($raw) - strlen($trimmed);
            $sentence = mb_substr(rtrim($trimmed), 0, 300);

            return new ProposedField(FieldName::ActionRequired, $sentence, Confidence::Medium, new SourceSpan($number, $start, $start + strlen($sentence)));
        }

        return null;
    }
}
