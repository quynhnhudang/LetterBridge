<?php

declare(strict_types=1);

use Letterbridge\Domain\Document\ReadFailure;

it('stores failure reasons as short codes', function (): void {
    expect(array_map(fn (ReadFailure $reason): string => $reason->value, ReadFailure::cases()))
        ->toBe(['unreadable', 'too_many_pages', 'processing_error']);
});

it('allows a retry with the same file only for our own errors', function (): void {
    expect(ReadFailure::ProcessingError->allowsRetry())->toBeTrue()
        ->and(ReadFailure::Unreadable->allowsRetry())->toBeFalse()
        ->and(ReadFailure::TooManyPages->allowsRetry())->toBeFalse();
});
