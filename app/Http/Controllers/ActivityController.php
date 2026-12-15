<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\ActivityFeed;
use App\Models\ActivityLog;
use App\Models\Household;
use Illuminate\View\View;

final class ActivityController extends Controller
{
    /** Number of entries per page. */
    private const int PER_PAGE = 50;

    /**
     * The household's activity, newest first, for Helpers (D25: no IP
     * addresses). Paged with "newer" and "older" links only, so no count
     * query runs over the whole log.
     */
    public function __invoke(Household $household, ActivityFeed $feed): View
    {
        $page = ActivityLog::query()
            ->where('household_id', $household->id)
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE);

        return view('activity.index', [
            'household' => $household,
            'entries' => $feed->entries($household, $page->getCollection()),
            'page' => $page,
        ]);
    }
}
