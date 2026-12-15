<?php

declare(strict_types=1);

use Letterbridge\Domain\Document\ReadFailure;

it('stores failure reasons as short codes', function (): void {
    expect(array_map(fn (ReadFailure $reason): string => $reason->value, ReadFailure::cases()))
        ->toBe(['unreadable', 'too_many_pages', 'processing_error']);
});
