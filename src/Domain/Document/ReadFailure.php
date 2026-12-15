<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Document;

/**
 * Why reading a document failed. Only the code is stored; the app turns it
 * into a plain-language message in the reader's language.
 */
enum ReadFailure: string
{
    /** Reading finished but found almost no text: a blank page, a blurred photo, or not a letter. */
    case Unreadable = 'unreadable';

    /** The PDF has more pages than the configured limit, so it was not read. */
    case TooManyPages = 'too_many_pages';

    /** Something went wrong on our side, even after retries. */
    case ProcessingError = 'processing_error';

    /**
     * Only our own errors are worth retrying with the same file. The others
     * need a new photo or a different file.
     */
    public function allowsRetry(): bool
    {
        return $this === self::ProcessingError;
    }
}
