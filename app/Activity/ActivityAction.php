<?php

declare(strict_types=1);

namespace App\Activity;

enum ActivityAction: string
{
    case HouseholdCreated = 'household.created';
    case MemberInvited = 'member.invited';
    case MemberJoined = 'member.joined';
    case MemberUpdated = 'member.updated';
    case MemberRemoved = 'member.removed';
    case DocumentUploaded = 'document.uploaded';
    case DocumentDownloaded = 'document.downloaded';
    case DocumentRead = 'document.read';
    case DocumentReadFailed = 'document.read_failed';
    case DocumentReadRetried = 'document.read_retried';
    case DocumentExtracted = 'document.extracted';
    case DocumentConfirmed = 'document.confirmed';
    case DocumentReopened = 'document.reopened';
    case ObligationDone = 'obligation.done';
    case ObligationDismissed = 'obligation.dismissed';
    case TokenCreated = 'token.created';
    case TokenRevoked = 'token.revoked';
}
