<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * The facts Letterbridge looks for in a letter.
 */
enum FieldName: string
{
    case DocumentType = 'document_type';
    case Counterparty = 'counterparty';
    case Amount = 'amount';
    case DueDate = 'due_date';
    case AccountReference = 'account_reference';
    case ActionRequired = 'action_required';
}
