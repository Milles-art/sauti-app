<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Enrollment;
use App\Models\LearningPath;
use App\Models\LearningPathItem;
use App\Models\LessonNote;
use App\Models\LessonProgress;
use App\Models\LibraryEvent;
use App\Models\SavedItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * A Shelf is an ordered set of saved items — the smallest structure that turns
 * a library into something a person can follow. It references library items;
 * it never copies media and never touches their provenance.
 */
class LearningPathController extends Controller
{
    /** My learning + shelves worth discovering. */
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        $learning = Enrollment::where('user_id', $user->id)
            ->where('status', '!=', 'paused')
            ->with(['path', 'progress'])
            ->get()
            ->map(fn (Enrollment $enrollment) => $this->shapeEnrollment($enrollment))
            ->values();

        $owned = LearningPath::where('user_id', $user->id)
            ->with('user:id,name')
            ->withCount(['items', 'enrollments'])
            ->latest()
            ->get()
            ->map(fn (LearningPath $path) => $this->shapePath($path));

        return response()->json([
            'learning' => $learning,
            'owned' => $owned,
            'discover' => $this->discover($request)->getData()->discover,
        ]);
    }

    /**
     * Gentle retrieval nudge: saved a while ago and not opened recently.
     * No ranking, no pressure — just "you might want this again".
     *
     * @return JsonResponse
     */
    public function revisit(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $opened = LibraryEvent::where('event', LibraryEvent::OPEN)
            ->where('created_at', '>=', now()->subDays(14))
            ->pluck('saved_item_id');

        $items = SavedItem::where('user_id', $userId)
            ->where('created_at', '<=', now()->subDays(7))
            ->whereNotIn('id', $opened)
            ->latest()
            ->limit(8)
            ->get()
            ->map(function (SavedItem $item): array {
                return [
                    ...$this->shapeItem($item),
                    'daysSaved' => $item->created_at?->diffInDays(now()) ?? 0,
                ];
            })->values()->all();

        return response()->json(['items' => $items]);
    }

    /** Copy a shared shelf into your own account, with credited link-only items. */
    public function fork(Request $request, LearningPath $path): JsonResponse
    {
        $user = $request->user();
        $this->assertCanView($path, $user->id);
        abort_if($path->user_id === $user->id, 422, 'You already own this shelf.');

        $copy = DB::transaction(function () use ($path, $user): LearningPath {
            $copy = LearningPath::create([
                'user_id' => $user->id,
                'title' => 'Copy of '.$path->title,
                'description' => $path->description,
                'subject' => $path->subject,
                'level' => $path->level,
                'license' => $path->license,
                'estimated_minutes' => $path->estimated_minutes,
                'visibility' => 'private',
            ]);

            foreach ($path->items as $index => $lesson) {
                $original = $lesson->savedItem;
                if ($original === null) {
                    continue;
                }
                $mine = SavedItem::where('user_id', $user->id)->where('url', $original->url)->first();
                if ($mine === null) {
                    $mine = SavedItem::create([
                        'user_id' => $user->id,
                        'url' => $original->url,
                        'title' => $original->title,
                        'creator' => $original->creator,
                        'platform' => $original->platform,
                        'kind' => $original->kind,
                        'license' => $original->license,
                        'attribution' => $original->attribution,
                        'source_type' => $original->source_type === 'link' ? 'link' : 'captured',
                        'status' => 'link_only',
                        'failure_reason' => 'Saved as a credited link from a shared shelf. The original file was not copied.',
                        'thumbnail' => $original->thumbnail,
                        'excerpt' => $original->excerpt,
                        'body_text' => $original->body_text,
                        'transcript' => $original->transcript,
                        'duration_seconds' => $original->duration_seconds,
                        'provenance_verified' => true,
                    ]);
                }
                LearningPathItem::create([
                    'learning_path_id' => $copy->id,
                    'saved_item_id' => $mine->id,
                    'position' => $index + 1,
                    'instruction' => $lesson->instruction,
                ]);
            }

            $this->enrol($copy, $user->id);

            return $copy;
        });

        return response()->json(['path' => $this->shapePath($copy->load('user'))], 201);
    }

    public function communityShelves(Request $request, Community $community): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->memberships()
            ->where('community_id', $community->id)
            ->where('status', 'member')
            ->exists(), 403);

        $shelves = LearningPath::where('community_id', $community->id)
            ->where('visibility', 'community')
            ->with('user:id,name')
            ->withCount(['items', 'enrollments'])
            ->latest()
            ->get()
            ->map(fn (LearningPath $path) => $this->shapePath($path));

        return response()->json(['shelves' => $shelves]);
    }

    public function discover(Request $request): JsonResponse
    {
        $user = $request->user();
        $communityIds = $user->memberships()->where('status', 'member')->pluck('community_id');

        $paths = LearningPath::query()
            ->where(function ($query) use ($communityIds) {
                $query->where('visibility', 'public')
                    ->orWhere(function ($inner) use ($communityIds) {
                        $inner->where('visibility', 'community')
                            ->whereIn('community_id', $communityIds);
                    });
            })
            ->where('user_id', '!=', $user->id)
            ->with('user:id,name')
            ->withCount('items')
            ->withCount('enrollments')
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (LearningPath $path) => $this->shapePath($path))
            ->values();

        return response()->json(['discover' => $paths]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'subject' => ['nullable', 'string', 'max:60'],
            'level' => ['nullable', Rule::in(LearningPath::LEVELS)],
            'license' => ['nullable', 'string', 'max:40'],
            'estimated_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $path = LearningPath::create([...$validated, 'user_id' => $request->user()->id]);
        $this->enrol($path, $request->user()->id);

        return response()->json(['path' => $this->shapePath($path->load('user'))], 201);
    }

    public function show(Request $request, LearningPath $path): JsonResponse
    {
        $user = $request->user();
        $this->assertCanView($path, $user->id);
        $path->load(['user:id,name', 'items.savedItem']);

        $enrollment = $this->enrollmentFor($path, $user->id);
        $progress = $enrollment === null
            ? collect()
            : $enrollment->progress->keyBy('learning_path_item_id');
        $notes = LessonNote::where('user_id', $user->id)
            ->whereIn('learning_path_item_id', $path->items->pluck('id'))
            ->get()->keyBy('learning_path_item_id');

        $lessons = $path->items->map(function (LearningPathItem $lesson) use ($progress, $notes): array {
            $state = $progress->get($lesson->id);

            return [
                'id' => $lesson->id,
                'position' => $lesson->position,
                'instruction' => $lesson->instruction,
                'item' => $this->shapeItem($lesson->savedItem),
                'progress' => $state?->status ?? 'not_started',
                'note' => $notes->get($lesson->id)?->body,
            ];
        })->values()->all();

        return response()->json([
            'path' => [
                ...$this->shapePath($path),
                'owner' => $path->user?->name,
                'isOwner' => $path->user_id === $user->id,
                'enrolled' => $enrollment !== null,
                'lessons' => $lessons,
            ],
        ]);
    }

    public function update(Request $request, LearningPath $path): JsonResponse
    {
        $this->assertOwner($path, $request->user()->id);
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'subject' => ['nullable', 'string', 'max:60'],
            'level' => ['nullable', Rule::in(LearningPath::LEVELS)],
            'license' => ['nullable', 'string', 'max:40'],
            'estimated_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $path->update($validated);

        return response()->json(['path' => $this->shapePath($path->load('user'))]);
    }

    public function destroy(Request $request, LearningPath $path): JsonResponse
    {
        $this->assertOwner($path, $request->user()->id);
        $path->delete();

        return response()->json(['deleted' => true]);
    }

    public function addItem(Request $request, LearningPath $path): JsonResponse
    {
        $this->assertOwner($path, $request->user()->id);
        $validated = $request->validate([
            'saved_item_id' => ['required', 'integer', 'exists:saved_items,id'],
            'instruction' => ['nullable', 'string', 'max:500'],
        ]);
        $savedItem = SavedItem::where('id', $validated['saved_item_id'])
            ->where('user_id', $request->user()->id)->firstOrFail();

        $position = $path->items()->max('position') + 1;
        $lesson = $path->items()->create([
            'saved_item_id' => $savedItem->id,
            'position' => $position,
            'instruction' => $validated['instruction'] ?? null,
        ]);
        $this->recalculateProgress($path);

        return response()->json(['lesson' => [
            'id' => $lesson->id,
            'position' => $lesson->position,
            'item' => $this->shapeItem($savedItem),
        ]], 201);
    }

    public function updateItem(Request $request, LearningPath $path, LearningPathItem $item): JsonResponse
    {
        $this->assertOwner($path, $request->user()->id);
        abort_unless($item->learning_path_id === $path->id, 404);
        $validated = $request->validate([
            'position' => ['sometimes', 'integer', 'min:1'],
            'instruction' => ['nullable', 'string', 'max:500'],
        ]);

        if (isset($validated['position']) && $validated['position'] !== $item->position) {
            $this->moveItem($path, $item, (int) $validated['position']);
        }
        if (array_key_exists('instruction', $validated)) {
            $item->update(['instruction' => $validated['instruction']]);
        }

        return response()->json(['lesson' => [
            'id' => $item->id,
            'position' => $item->position,
            'instruction' => $item->instruction,
            'item' => $this->shapeItem($item->savedItem),
        ]]);
    }

    public function removeItem(Request $request, LearningPath $path, LearningPathItem $item): JsonResponse
    {
        $this->assertOwner($path, $request->user()->id);
        abort_unless($item->learning_path_id === $path->id, 404);
        $position = $item->position;
        $following = $path->items()->where('position', '>', $position)->orderBy('position')->pluck('id')->all();
        $item->delete();
        LearningPathItem::whereIn('id', $following)->update(['position' => DB::raw('-position')]);
        foreach ($following as $index => $id) {
            LearningPathItem::where('id', $id)->update(['position' => $position + $index]);
        }
        $this->recalculateProgress($path);

        return response()->json(['removed' => true]);
    }

    public function publish(Request $request, LearningPath $path): JsonResponse
    {
        $this->assertOwner($path, $request->user()->id);
        $validated = $request->validate([
            'visibility' => ['required', Rule::in(LearningPath::VISIBILITIES)],
            'community_id' => ['required_if:visibility,community', 'nullable', 'integer', 'exists:communities,id'],
        ]);

        if (! empty($validated['community_id'])) {
            $membership = Community::findOrFail($validated['community_id'])
                ->memberships()->where('user_id', $request->user()->id)->where('status', 'member')->exists();
            abort_unless($membership, 403, 'You must be a member to publish to that community.');
        }

        $path->update([
            'visibility' => $validated['visibility'],
            'community_id' => $validated['visibility'] === 'community' ? $validated['community_id'] : null,
        ]);

        return response()->json(['path' => $this->shapePath($path->load('user'))]);
    }

    public function enroll(Request $request, LearningPath $path): JsonResponse
    {
        $this->assertCanView($path, $request->user()->id);
        $enrollment = $this->enrol($path, $request->user()->id);

        return response()->json(['enrollment' => $this->shapeEnrollment($enrollment->load(['path', 'progress']))], 201);
    }

    public function progress(Request $request, LearningPath $path, LearningPathItem $item): JsonResponse
    {
        abort_unless($item->learning_path_id === $path->id, 404);
        $enrollment = $this->enrollmentFor($path, $request->user()->id);
        abort_if($enrollment === null, 403, 'Enroll in this shelf first.');

        $validated = $request->validate([
            'status' => ['required', Rule::in(LessonProgress::STATUSES)],
        ]);

        $state = LessonProgress::firstOrNew([
            'enrollment_id' => $enrollment->id,
            'learning_path_item_id' => $item->id,
        ]);
        $state->status = $validated['status'];
        if ($validated['status'] !== 'not_started' && $state->started_at === null) {
            $state->started_at = now();
        }
        $state->completed_at = $validated['status'] === 'completed' ? now() : null;
        $state->save();

        $this->refreshEnrollmentStatus($enrollment);

        return response()->json(['progress' => $state->status]);
    }

    public function next(Request $request, LearningPath $path): JsonResponse
    {
        $this->assertCanView($path, $request->user()->id);
        $enrollment = $this->enrollmentFor($path, $request->user()->id);
        $completed = $enrollment === null
            ? collect()
            : $enrollment->progress->where('status', 'completed')->pluck('learning_path_item_id');

        $next = $path->items()->with('savedItem')->get()
            ->first(fn (LearningPathItem $item) => ! $completed->contains($item->id));

        return response()->json(['lesson' => $next === null ? null : [
            'id' => $next->id,
            'position' => $next->position,
            'instruction' => $next->instruction,
            'item' => $this->shapeItem($next->savedItem),
        ]]);
    }

    public function notes(Request $request, LearningPath $path, LearningPathItem $item): JsonResponse
    {
        abort_unless($item->learning_path_id === $path->id, 404);
        $this->assertCanView($path, $request->user()->id);
        $note = LessonNote::where('user_id', $request->user()->id)
            ->where('learning_path_item_id', $item->id)->first();

        return response()->json(['note' => $note?->body]);
    }

    public function saveNote(Request $request, LearningPath $path, LearningPathItem $item): JsonResponse
    {
        abort_unless($item->learning_path_id === $path->id, 404);
        $this->assertCanView($path, $request->user()->id);
        $validated = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        LessonNote::updateOrCreate(
            ['user_id' => $request->user()->id, 'learning_path_item_id' => $item->id],
            ['body' => $validated['body']],
        );

        return response()->json(['note' => $validated['body']]);
    }

    /** Owner-only aggregate counts; calm analytics, no ranking of learners. */
    public function stats(Request $request, LearningPath $path): JsonResponse
    {
        $this->assertOwner($path, $request->user()->id);

        return response()->json([
            'stats' => [
                'enrollments' => $path->enrollments()->count(),
                'completed' => $path->enrollments()->where('status', 'completed')->count(),
                'lessons' => $path->items()->count(),
            ],
        ]);
    }

    private function enrol(LearningPath $path, int $userId): Enrollment
    {
        $enrollment = Enrollment::firstOrCreate(
            ['learning_path_id' => $path->id, 'user_id' => $userId],
            ['status' => 'active', 'enrolled_at' => now()],
        );
        $this->recalculateProgress($path);

        return $enrollment;
    }

    private function recalculateProgress(LearningPath $path): void
    {
        foreach ($path->enrollments as $enrollment) {
            $this->refreshEnrollmentStatus($enrollment);
        }
    }

    private function refreshEnrollmentStatus(Enrollment $enrollment): void
    {
        $total = $enrollment->path->items()->count();
        $completed = LessonProgress::where('enrollment_id', $enrollment->id)
            ->where('status', 'completed')->count();

        if ($total > 0 && $completed >= $total) {
            $enrollment->update(['status' => 'completed', 'completed_at' => now()]);
        } elseif ($enrollment->status === 'completed') {
            $enrollment->update(['status' => 'active', 'completed_at' => null]);
        }
    }

    private function enrollmentFor(LearningPath $path, int $userId): ?Enrollment
    {
        return Enrollment::where('learning_path_id', $path->id)->where('user_id', $userId)->first();
    }

    private function assertOwner(LearningPath $path, int $userId): void
    {
        abort_unless($path->user_id === $userId, 404);
    }

    private function assertCanView(LearningPath $path, int $userId): void
    {
        if ($path->user_id === $userId || $path->visibility === 'public') {
            return;
        }
        if ($path->visibility === 'community' && $path->community_id !== null) {
            $isMember = $path->community->memberships()
                ->where('user_id', $userId)->where('status', 'member')->exists();
            abort_unless($isMember, 403, 'Join this community to use this shelf.');

            return;
        }
        abort(403, 'This shelf is private.');
    }

    private function moveItem(LearningPath $path, LearningPathItem $item, int $target): void
    {
        $ordered = $path->items()->pluck('id')->all();
        $current = array_search($item->id, $ordered, true);
        $target = max(0, min($target - 1, count($ordered) - 1));
        array_splice($ordered, (int) $current, 1);
        array_splice($ordered, $target, 0, [$item->id]);

        // The (path, position) pair is unique: move everything out of the way
        // first so no two rows collide mid-reorder.
        LearningPathItem::whereIn('id', $ordered)->update(['position' => DB::raw('-position')]);
        foreach ($ordered as $index => $id) {
            LearningPathItem::where('id', $id)->update(['position' => $index + 1]);
        }
        $item->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function shapePath(LearningPath $path): array
    {
        return [
            'id' => $path->id,
            'title' => $path->title,
            'description' => $path->description,
            'subject' => $path->subject,
            'level' => $path->level,
            'cover' => $path->cover,
            'visibility' => $path->visibility,
            'license' => $path->license,
            'estimatedMinutes' => $path->estimated_minutes,
            'owner' => $path->user?->name,
            'ownerId' => $path->user_id,
            'communityId' => $path->community_id,
            'lessonCount' => $path->items_count ?? $path->items()->count(),
            'enrollmentCount' => $path->enrollments_count ?? $path->enrollments()->count(),
            'createdAt' => $path->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shapeEnrollment(Enrollment $enrollment): array
    {
        $path = $enrollment->path;
        $total = $path->items()->count();
        $completed = $enrollment->progress->where('status', 'completed')->count();
        $done = $enrollment->progress->keyBy('learning_path_item_id');
        $next = $path->items()->with('savedItem')->get()
            ->first(fn (LearningPathItem $item) => ! $done->has($item->id) || $done->get($item->id)->status !== 'completed');

        return [
            'id' => $enrollment->id,
            'status' => $enrollment->status,
            'path' => $this->shapePath($path),
            'totalLessons' => $total,
            'completedLessons' => $completed,
            'percent' => $total > 0 ? (int) round($completed / $total * 100) : 0,
            'nextLesson' => $next === null ? null : [
                'id' => $next->id,
                'position' => $next->position,
                'item' => $this->shapeItem($next->savedItem),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function shapeItem(?SavedItem $item): ?array
    {
        if ($item === null) {
            return null;
        }

        return [
            'id' => $item->id,
            'title' => $item->title,
            'url' => $item->url,
            'kind' => $item->kind,
            'creator' => $item->creator,
            'platform' => $item->platform,
            'thumbnail' => $item->thumbnail,
            'durationSeconds' => $item->duration_seconds,
            'status' => $item->status,
        ];
    }
}
