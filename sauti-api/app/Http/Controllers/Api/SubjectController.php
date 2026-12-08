<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\LearningPath;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;

/** The public subject → shelf catalog. Free, credited, and browseable without an account. */
class SubjectController extends Controller
{
    public function index(): JsonResponse
    {
        $genres = Subject::whereNull('parent_id')
            ->with(['children' => fn ($query) => $query->withCount(['paths', 'catalogItems'])])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Subject $genre) => [
                'id' => $genre->id,
                'name' => $genre->name,
                'slug' => $genre->slug,
                'description' => $genre->description,
                'icon' => $genre->icon,
                'subjects' => $genre->children->map(fn (Subject $subject) => [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'slug' => $subject->slug,
                    'description' => $subject->description,
                    'icon' => $subject->icon,
                    'shelfCount' => $subject->paths_count,
                    'itemCount' => $subject->catalog_items_count,
                ])->values()->all(),
            ])->values()->all();

        return response()->json(['subjects' => $genres]);
    }

    public function show(Subject $subject): JsonResponse
    {
        $subject->load('parent');

        $paths = LearningPath::where('subject_id', $subject->id)
            ->where('visibility', 'public')
            ->with('user:id,name')
            ->withCount('items')
            ->orderBy('id')
            ->get()
            ->map(fn (LearningPath $path) => [
                'id' => $path->id,
                'title' => $path->title,
                'description' => $path->description,
                'level' => $path->level,
                'license' => $path->license,
                'estimatedMinutes' => $path->estimated_minutes,
                'lessonCount' => $path->items_count,
                'curator' => $path->user?->name,
            ])->values()->all();

        $items = CatalogItem::where('subject_id', $subject->id)
            ->with('savedItem')
            ->get()
            ->map(function (CatalogItem $catalog): array {
                $item = $catalog->savedItem;

                return [
                    'id' => $item?->id,
                    'title' => $item?->title,
                    'creator' => $item?->creator,
                    'platform' => $item?->platform,
                    'kind' => $item?->kind,
                    'sourceUrl' => $item?->url,
                    'thumbnail' => $item?->thumbnail,
                    'license' => $item?->license,
                    'readingMode' => $catalog->reading_mode,
                    'readerUrl' => $catalog->reader_url,
                    'excerpt' => $item?->excerpt,
                ];
            })->values()->all();

        return response()->json([
            'subject' => [
                'id' => $subject->id,
                'name' => $subject->name,
                'slug' => $subject->slug,
                'description' => $subject->description,
                'icon' => $subject->icon,
                'genre' => $subject->parent?->name,
                'shelfCount' => count($paths),
            ],
            'paths' => $paths,
            'items' => $items,
        ]);
    }
}
