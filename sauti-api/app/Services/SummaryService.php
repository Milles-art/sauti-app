<?php

namespace App\Services;

use App\Models\SavedItem;

/**
 * A deliberately local, opt-in summary over the caller's own item. No source
 * text is sent anywhere and no shared model is trained on it. The extractive
 * approach is honest about what it is: a short digest of the saved material.
 */
class SummaryService
{
    public function summarise(SavedItem $item): ?string
    {
        $text = $item->body_text ?: $item->transcript;
        if ($text === null || trim($text) === '') {
            return null;
        }

        preg_match_all('/[^.!?]+[.!?]+/', $text, $matches);
        $sentences = array_map(
            fn (string $sentence) => trim(preg_replace('/\s+/u', ' ', $sentence) ?? ''),
            $matches[0] ?? [],
        );
        $sentences = array_values(array_filter($sentences, fn (string $sentence) => mb_strlen($sentence) > 20));

        $count = max(1, (int) config('services.summaries.sentences', 4));

        return mb_substr(implode(' ', array_slice($sentences, 0, $count)), 0, 1200);
    }
}
