<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * An amount in US dollars, held as whole cents so no rounding ever happens.
 * Letterbridge's letters are US letters, so amounts are written "$1,234.56",
 * also in Spanish and Vietnamese ones.
 */
final readonly class Money
{
    /** Amounts up to $999,999,999.99: far above any household letter, far below integer limits. */
    private const int MAX_WHOLE_DIGITS = 9;

    private function __construct(public int $cents) {}

    public static function fromCents(int $cents): self
    {
        if ($cents < 0 || $cents >= 10 ** (self::MAX_WHOLE_DIGITS + 2)) {
            throw InvalidValue::amount();
        }

        return new self($cents);
    }

    /**
     * Accepts "$1,234.56", "1234.56", "$45" or "45.5"; spaces after "$" are
     * allowed. Rejects negative amounts, more than two decimals, and commas
     * in the wrong places.
     *
     * @throws InvalidValue
     */
    public static function parse(string $text): self
    {
        if (preg_match('/^\$?\s*(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?$/', trim($text), $match) !== 1) {
            throw InvalidValue::amount();
        }

        $whole = str_replace(',', '', $match[1]);

        if (strlen(ltrim($whole, '0')) > self::MAX_WHOLE_DIGITS) {
            throw InvalidValue::amount();
        }

        return new self((int) $whole * 100 + (int) str_pad($match[2] ?? '0', 2, '0'));
    }

    /** "1234.56": how the value is stored and put in form fields. */
    public function toDecimal(): string
    {
        return sprintf('%d.%02d', intdiv($this->cents, 100), $this->cents % 100);
    }

    /** "$1,234.56": how the value is shown. */
    public function format(): string
    {
        return '$'.number_format(intdiv($this->cents, 100)).sprintf('.%02d', $this->cents % 100);
    }
}
