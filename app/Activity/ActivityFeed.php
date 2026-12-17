<?php

declare(strict_types=1);

namespace App\Activity;

use App\Models\ActivityLog;
use App\Models\Household;
use App\Models\HouseholdMember;
use Illuminate\Support\Collection;
use Letterbridge\Domain\Household\HouseholdRole;

/**
 * Turns activity log rows into plain sentences for the activity page.
 *
 * Shows who did what, never the values involved: no metadata beyond a
 * role and whether it came through the API, no IP address, no letter
 * content or file names. People who are no longer in the household are
 * "someone who has left", and links appear
 * only for things that still exist in this household.
 */
final class ActivityFeed
{
    /**
     * @param  Collection<int, ActivityLog>  $rows
     * @return list<ActivityEntry>
     */
    public function entries(Household $household, Collection $rows): array
    {
        $members = $household->members()->with('user')->get();
        $names = $members->mapWithKeys(fn (HouseholdMember $member): array => [$member->user_id => $member->user->name]);
        $membersById = $members->keyBy('id');

        $documentIds = $household->documents()
            ->whereKey($this->subjectIds($rows, 'Document'))
            ->pluck('id')
            ->flip();
        $obligationDocuments = $household->obligations()
            ->whereKey($this->subjectIds($rows, 'Obligation'))
            ->pluck('document_id', 'id');

        return array_values($rows->map(function (ActivityLog $row) use ($household, $names, $membersById, $documentIds, $obligationDocuments): ActivityEntry {
            $actor = $row->actor_id === null ? 'Letterbridge' : ($names[$row->actor_id] ?? __('Someone who has left'));
            $member = $row->subject_type === 'HouseholdMember' ? $membersById->get((int) $row->subject_id) : null;

            $link = match ($row->subject_type) {
                'Document' => $documentIds->has($row->subject_id)
                    ? new ActivityLink(route('households.documents.show', [$household, $row->subject_id]), __('Open the letter'))
                    : null,
                'Obligation' => $obligationDocuments->has($row->subject_id)
                    ? new ActivityLink(route('households.documents.show', [$household, $obligationDocuments[$row->subject_id]]), __('Open the letter'))
                    : null,
                'HouseholdMember' => $member !== null
                    ? new ActivityLink(route('households.members.edit', [$household, $member]), __('Open their settings'))
                    : null,
                default => null,
            };

            return new ActivityEntry(
                at: $row->created_at->timezone($household->timezone),
                sentence: $this->sentence($row, $actor, $member),
                link: $link,
                viaApi: ($row->metadata['via'] ?? null) === 'api',
            );
        })->all());
    }

    private function sentence(ActivityLog $row, string $actor, ?HouseholdMember $member): string
    {
        $replace = ['actor' => $actor];

        return match ($row->action) {
            ActivityAction::HouseholdCreated => __(':actor created the household.', $replace),
            ActivityAction::MemberInvited => __(':actor invited someone to join as a :role.', [...$replace, 'role' => $this->role($row)]),
            ActivityAction::MemberJoined => __(':actor joined the household as a :role.', [...$replace, 'role' => $this->role($row)]),
            ActivityAction::MemberUpdated => __(':actor changed the settings of :member.', [...$replace, 'member' => $member?->user->name ?? __('someone who has left')]),
            ActivityAction::MemberRemoved => __(':actor removed someone from the household.', $replace),
            ActivityAction::DocumentUploaded => __(':actor uploaded a letter.', $replace),
            ActivityAction::DocumentDownloaded => __(':actor downloaded a letter.', $replace),
            ActivityAction::DocumentRead => __(':actor read a letter.', $replace),
            ActivityAction::DocumentReadFailed => __(':actor could not read a letter.', $replace),
            ActivityAction::DocumentReadRetried => __(':actor asked for a letter to be read again.', $replace),
            ActivityAction::DocumentExtracted => __(':actor looked for dates and amounts in a letter.', $replace),
            ActivityAction::DocumentConfirmed => __(':actor checked and confirmed a letter.', $replace),
            ActivityAction::DocumentReopened => __(':actor reopened a letter for review.', $replace),
            ActivityAction::ObligationDone => __(':actor marked a deadline done.', $replace),
            ActivityAction::ObligationDismissed => __(':actor dismissed a deadline.', $replace),
            ActivityAction::TokenCreated => __(':actor created an API token.', $replace),
            ActivityAction::TokenRevoked => __(':actor revoked an API token.', $replace),
        };
    }

    /** The role recorded with an invitation or a join, as its translated name. */
    private function role(ActivityLog $row): string
    {
        return __(HouseholdRole::from((string) ($row->metadata['role'] ?? ''))->name);
    }

    /**
     * @param  Collection<int, ActivityLog>  $rows
     * @return list<string>
     */
    private function subjectIds(Collection $rows, string $type): array
    {
        return array_values($rows->where('subject_type', $type)->map(fn (ActivityLog $row): string => $row->subject_id)->unique()->all());
    }
}
