<?php

namespace App\Services;

use App\Models\LibraryEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recording and reporting for the product KPIs in PRODUCT.md: save success
 * per platform, the link_only ratio, and retrieval (items reopened after 7+
 * days). No external analytics service; the events are ordinary rows.
 */
class LibraryTelemetry
{
    public const SAVE = 'save';
    public const READY = 'ready';
    public const LINK_ONLY = 'link_only';
    public const FAILED = 'failed';
    public const OPEN = 'open';

    public function record(
        int $userId,
        string $event,
        ?int $savedItemId = null,
        ?string $platform = null,
        ?string $reasonCode = null,
    ): void {
        LibraryEvent::create([
            'user_id' => $userId,
            'saved_item_id' => $savedItemId,
            'event' => $event,
            'platform' => $platform,
            'reason_code' => $reasonCode,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function captureHealth(int $days = 30): array
    {
        $rows = LibraryEvent::whereIn('event', [
            LibraryEvent::SAVE,
            LibraryEvent::READY,
            LibraryEvent::LINK_ONLY,
            LibraryEvent::FAILED,
        ])
            ->where('created_at', '>=', now()->subDays($days))
            ->select('platform', 'event', DB::raw('count(*) as total'))
            ->groupBy('platform', 'event')
            ->get();

        $byPlatform = [];
        foreach ($rows as $row) {
            $platform = $row->platform ?? 'unknown';
            $byPlatform[$platform][$row->event] = (int) $row->total;
        }

        $platforms = [];
        foreach ($byPlatform as $platform => $counts) {
            $saves = $counts[LibraryEvent::SAVE] ?? 0;
            $ready = $counts[LibraryEvent::READY] ?? 0;
            $linkOnly = $counts[LibraryEvent::LINK_ONLY] ?? 0;
            $failed = $counts[LibraryEvent::FAILED] ?? 0;
            $platforms[] = [
                'platform' => $platform,
                'saves' => $saves,
                'ready' => $ready,
                'linkOnly' => $linkOnly,
                'failed' => $failed,
                'successRate' => $saves > 0 ? round($ready / $saves, 3) : 0,
                'linkOnlyRatio' => $saves > 0 ? round($linkOnly / $saves, 3) : 0,
            ];
        }

        usort($platforms, fn (array $a, array $b) => $b['saves'] <=> $a['saves']);

        return ['days' => $days, 'platforms' => $platforms];
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieval(int $days = 30): array
    {
        $opens = LibraryEvent::where('event', LibraryEvent::OPEN)
            ->where('created_at', '>=', now()->subDays($days))
            ->whereNotNull('saved_item_id')
            ->select('saved_item_id', DB::raw('count(*) as total'), DB::raw('min(created_at) as first_open'))
            ->groupBy('saved_item_id')
            ->get();

        $reopened = $opens->filter(function ($row) {
            $item = $row->savedItem;

            return $item !== null && $item->created_at !== null
                && Carbon::parse($row->first_open)->diffInDays($item->created_at) >= 7;
        })->count();

        $saved = LibraryEvent::where('event', LibraryEvent::SAVE)
            ->where('created_at', '>=', now()->subDays($days + 7))
            ->distinct('saved_item_id')
            ->count('saved_item_id');

        return [
            'days' => $days,
            'savedItems' => $saved,
            'reopenedAfter7Days' => $reopened,
            'retrievalRate' => $saved > 0 ? round($reopened / $saved, 3) : 0,
        ];
    }
}
