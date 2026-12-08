<?php

namespace App\Jobs;

use App\Models\Export;
use App\Models\LearningPath;
use App\Models\SavedItem;
use App\Services\CloudStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Builds a portable archive: a stable manifest plus the files the user owns.
 * An archive someone cannot take with them is not really their library.
 */
class GenerateExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    public function __construct(public int $exportId) {}

    public function handle(CloudStore $cloud): void
    {
        $export = Export::find($this->exportId);
        if ($export === null) {
            return;
        }
        $export->update(['status' => 'processing']);

        $directory = Storage::disk('local')->path('exports');
        File::ensureDirectoryExists($directory);
        $filename = 'export-'.$export->id.'.zip';
        $absolute = $directory.'/'.$filename;

        $zip = new ZipArchive;
        if ($zip->open($absolute, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not open the export archive.');
        }

        $temporaries = [];
        try {
            $items = SavedItem::where('user_id', $export->user_id)
                ->with(['collection', 'tags', 'mediaObject'])
                ->orderBy('id')
                ->get();

            $manifest = [
                'format' => 'madini-library/1',
                'exported_at' => now()->toIso8601String(),
                'item_count' => $items->count(),
                'items' => $items->map(function (SavedItem $item): array {
                    return [
                        'id' => $item->id,
                        'url' => $item->url,
                        'title' => $item->title,
                        'creator' => $item->creator,
                        'platform' => $item->platform,
                        'kind' => $item->kind,
                        'status' => $item->status,
                        'license' => $item->license,
                        'attribution' => $item->attribution,
                        'collection' => $item->collection?->name,
                        'tags' => $item->tags->pluck('name')->values()->all(),
                        'note' => $item->note,
                        'excerpt' => $item->excerpt,
                        'body_text' => $item->body_text,
                        'transcript' => $item->transcript,
                        'duration_seconds' => $item->duration_seconds,
                        'saved_at' => $item->created_at?->toIso8601String(),
                        'captured_at' => $item->captured_at?->toIso8601String(),
                        'file' => $item->mediaObject !== null && $item->mediaObject->state === 'cloud'
                            ? $this->fileName($item)
                            : null,
                    ];
                })->values()->all(),
                // Shelves travel with the library: ordered links, instructions
                // and licences, never copied media.
                'shelves' => LearningPath::where('user_id', $export->user_id)
                    ->with('items.savedItem')
                    ->orderBy('id')
                    ->get()
                    ->map(fn (LearningPath $path): array => [
                        'id' => $path->id,
                        'title' => $path->title,
                        'description' => $path->description,
                        'subject' => $path->subject,
                        'level' => $path->level,
                        'visibility' => $path->visibility,
                        'license' => $path->license,
                        'lessons' => $path->items->map(fn ($lesson): array => [
                            'position' => $lesson->position,
                            'url' => $lesson->savedItem?->url,
                            'title' => $lesson->savedItem?->title,
                            'instruction' => $lesson->instruction,
                        ])->values()->all(),
                    ])->values()->all(),
            ];

            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}');

            foreach ($items as $item) {
                $media = $item->mediaObject;
                if ($media === null || $media->state !== 'cloud') {
                    continue;
                }
                $temporary = tempnam(sys_get_temp_dir(), 'madini-export-');
                if ($temporary === false || ! $cloud->readToLocal($media, $temporary)) {
                    if ($temporary !== false) {
                        @unlink($temporary);
                    }
                    continue;
                }
                $zip->addFile($temporary, $this->fileName($item));
                $temporaries[] = $temporary;
            }
        } finally {
            $zip->close();
            foreach ($temporaries as $temporary) {
                @unlink($temporary);
            }
        }

        // The archive is referenced by relative path so it survives a move to R2.
        $export->update(['status' => 'ready', 'path' => 'exports/'.$filename]);
    }

    public function failed(\Throwable $exception): void
    {
        Export::where('id', $this->exportId)->update([
            'status' => 'failed',
            'failure_reason' => 'Your export could not be prepared. Please try again.',
        ]);
    }

    private function fileName(SavedItem $item): string
    {
        $extension = pathinfo((string) $item->mediaObject?->path, PATHINFO_EXTENSION) ?: 'bin';

        return 'files/'.$item->id.'.'.$extension;
    }
}
