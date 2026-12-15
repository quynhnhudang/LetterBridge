<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * What kind of letter it is.
 */
enum DocumentType: string
{
    case Bill = 'bill';
    case Insurance = 'insurance';
    case School = 'school';
    case Appointment = 'appointment';
    case Government = 'government';
    case Other = 'other';
}
