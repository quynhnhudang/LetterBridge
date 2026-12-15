<?php

declare(strict_types=1);

namespace App\Review;

use Illuminate\Support\HtmlString;

/**
 * Turns a page of letter text into HTML with the proposals' sources marked.
 *
 * The letter's text is untrusted: it could contain "<script>". Every piece
 * of it is escaped with e(), and only the <mark> elements built here are
 * HTML. Overlapping or out-of-range spans are skipped rather than trusted.
 */
final class HighlightedText
{
    /**
     * @param  list<array{start: int, end: int, id: string, label: string}>  $marks  byte offsets in $text
     */
    public static function render(string $text, array $marks): HtmlString
    {
        usort($marks, fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        $html = '';
        $position = 0;

        foreach ($marks as $mark) {
            if ($mark['start'] < $position || $mark['end'] > strlen($text) || $mark['end'] <= $mark['start']) {
                continue;
            }

            $html .= e(substr($text, $position, $mark['start'] - $position))
                .'<mark id="'.e($mark['id']).'"><span class="visually-hidden">'.e($mark['label']).': </span>'
                .e(substr($text, $mark['start'], $mark['end'] - $mark['start']))
                .'</mark>';
            $position = $mark['end'];
        }

        return new HtmlString($html.e(substr($text, $position)));
    }
}
