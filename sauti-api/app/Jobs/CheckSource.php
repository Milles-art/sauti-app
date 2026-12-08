<?php

namespace App\Jobs;

use App\Services\EgressProxy;
use App\Services\UrlGuard;
use App\Models\SavedItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

/** Re-checks old sources. If the original is gone, our copy stays and is flagged. */
class CheckSource implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public function handle(): void
    {
        $cutoff = now()->subDays(30);
        $own = rtrim((string) config('app.public_url'), '/');

        SavedItem::where('status', 'ready')
            ->where(function ($query) use ($cutoff) {
                $query->whereNull('last_checked_at')->orWhere('last_checked_at', '<', $cutoff);
            })
            ->orderBy('last_checked_at')
            ->limit(200)
            ->each(function (SavedItem $item) use ($own): void {
                if ($own !== '' && str_starts_with($item->url, $own)) {
                    $item->update(['last_checked_at' => now()]);

                    return;
                }

                $missing = false;
                try {
                    EgressProxy::run(function (string $proxy) use ($item, &$missing): void {
                        $target = UrlGuard::resolveFinal($item->url, $proxy);
                        $request = Http::timeout(15)->withOptions(['allow_redirects' => false]);
                        if ($proxy) {
                            $request = $request->withOptions(['proxy' => $proxy]);
                        }
                        $response = $request->head($target);
                        $missing = in_array($response->status(), [404, 410], true);
                    });
                } catch (\Throwable) {
                    // An unreachable source is not proof it was removed. Leave the flag alone.
                }

                $item->update([
                    'last_checked_at' => now(),
                    'source_missing_at' => $missing ? now() : null,
                ]);
            });
    }
}
