<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\SavedItemController;
use App\Jobs\IngestSavedItem;
use App\Models\AuditLog;
use App\Models\LearningPath;
use App\Models\Publication;
use App\Models\SavedItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Credit is structure, not a courtesy. Every public record gets its source,
 * platform and creator from the saved item on the server; no client payload
 * can rewrite them.
 */
class PublishController extends Controller
{
    /** Licences that permit publishing the full file rather than a credited link. */
    private const FULL_MEDIA_LICENSES = ['own-work', 'CC0', 'CC BY'];

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'saved_item_id' => ['required_without_all:collection_id,learning_path_id', 'integer', 'exists:saved_items,id'],
            'collection_id' => ['required_without_all:saved_item_id,learning_path_id', 'integer', 'exists:collections,id'],
            'learning_path_id' => ['required_without_all:saved_item_id,collection_id', 'integer', 'exists:learning_paths,id'],
            'note' => ['nullable', 'string', 'max:2000'],
            'share_policy' => ['nullable', Rule::in(Publication::SHARE_POLICIES)],
        ]);

        $userId = $request->user()->id;

        // Sharing a whole shelf carries its curator and canonical URL from the
        // server, exactly like sharing a saved item. The client cannot relabel it.
        if (isset($validated['learning_path_id'])) {
            $path = LearningPath::findOrFail($validated['learning_path_id']);
            abort_unless($path->visibility === 'public', 403, 'Publish this shelf before sharing it, so people can actually open it.');

            $publication = Publication::create([
                'user_id' => $userId,
                'title' => $path->title,
                'note' => $validated['note'] ?? null,
                'source_url' => rtrim((string) config('app.public_url'), '/').'/learn/'.$path->id,
                'platform' => 'Madini',
                'creator' => $path->user?->name ?? 'Unknown curator',
                'license' => $path->license,
                'share_policy' => 'credit',
            ]);

            return response()->json(['publication' => $this->shape($publication)], 201);
        }

        $item = isset($validated['saved_item_id'])
            ? SavedItem::where('id', $validated['saved_item_id'])->where('user_id', $userId)->firstOrFail()
            : null;

        if ($item === null) {
            $collection = \App\Models\Collection::where('id', $validated['collection_id'])
                ->where('user_id', $userId)->firstOrFail();
            $first = $collection->items()->where('user_id', $userId)->firstOrFail();
            $item = $first;
        }

        $policy = $validated['share_policy'] ?? 'credit';
        abort_unless($item->status === 'ready', 422, 'Only a captured item can be published.');
        if ($policy === 'full' && ! $this->permitsFullMedia($item)) {
            throw ValidationException::withMessages([
                'share_policy' => 'Full media can only be published for your own work or a licence that permits it. Share a credited link instead.',
            ]);
        }

        $publication = Publication::create([
            'user_id' => $userId,
            'saved_item_id' => $item->id,
            'collection_id' => $validated['collection_id'] ?? null,
            'title' => $item->title,
            'note' => $validated['note'] ?? null,
            // Locked provenance: sourced from the record, never from the client.
            'source_url' => $item->url,
            'platform' => $item->platform ?? 'Web',
            'creator' => $item->creator ?? 'Unknown creator',
            'license' => $item->license,
            'share_policy' => $policy,
        ]);

        return response()->json(['publication' => $this->shape($publication)], 201);
    }

    /**
     * Save a shared item into the caller's own library. Provenance comes from
     * the publication's locked fields, never from the current client payload.
     */
    public function save(Request $request, Publication $publication): JsonResponse
    {
        abort_if($publication->hidden, 404);
        $userId = $request->user()->id;

        $existing = SavedItem::where('user_id', $userId)
            ->where('url', $publication->source_url)->first();
        if ($existing !== null) {
            return response()->json(['item' => app(SavedItemController::class)->shape($existing->load('tags')), 'duplicate' => true]);
        }

        $original = $publication->savedItem;
        $item = SavedItem::create([
            'user_id' => $userId,
            'url' => $publication->source_url,
            'title' => $publication->title,
            'creator' => $publication->creator,
            'platform' => $publication->platform,
            'kind' => $original?->kind ?? 'article',
            'source_type' => $publication->saved_item_id !== null ? 'captured' : 'provided',
            'license' => $publication->license,
            'attribution' => $publication->creator.' · '.$publication->platform.' · '.$publication->source_url,
            'provenance_verified' => true,
            'thumbnail' => $original?->thumbnail,
            'excerpt' => $original?->excerpt,
            'body_text' => $original?->body_text,
            'transcript' => $original?->transcript,
            'duration_seconds' => $original?->duration_seconds,
            // A shelf share points at our own /learn URL: keeping it as a
            // credited link is honest. A shared media item is re-read by the server.
            'status' => $original === null ? 'link_only' : 'queued',
            'failure_reason' => $original === null
                ? 'Saved as a credited link from a shared shelf. The original file was not copied.'
                : null,
        ]);
        if ($original !== null) {
            IngestSavedItem::dispatch($item);
        }

        return response()->json(['item' => app(SavedItemController::class)->shape($item->load('tags')), 'duplicate' => false], 201);
    }

    /** The credited share feed: newest publications first, calm and chronological. */
    public function index(): JsonResponse
    {
        $publications = Publication::where('hidden', false)
            ->with('user:id,name')
            ->latest()
            ->limit(60)
            ->get()
            ->map(fn (Publication $publication) => $this->shape($publication))
            ->values();

        return response()->json(['publications' => $publications]);
    }

    public function show(Publication $publication): JsonResponse
    {
        abort_if($publication->hidden, 404);

        return response()->json(['publication' => $this->shape($publication)]);
    }

    /** A re-share keeps the first publication's credit and points back to it. */
    public function reshare(Request $request, Publication $publication): JsonResponse
    {
        abort_if($publication->hidden, 404);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $original = $publication->original ?? $publication;

        $reshare = Publication::create([
            'user_id' => $request->user()->id,
            'saved_item_id' => $publication->saved_item_id,
            'title' => $original->title,
            'note' => $validated['note'] ?? null,
            'source_url' => $original->source_url,
            'platform' => $original->platform,
            'creator' => $original->creator,
            'license' => $original->license,
            'share_policy' => 'credit',
            'original_publication_id' => $original->id,
        ]);

        return response()->json(['publication' => $this->shape($reshare)], 201);
    }

    /** Report a publication; the audit row remains even after a takedown. */
    public function report(Request $request, Publication $publication): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'publication.reported',
            'subject_type' => 'publication',
            'subject_id' => $publication->id,
            'reason' => $validated['reason'],
        ]);

        return response()->json(['reported' => true]);
    }

    /** Moderation: hide a publication with a reason; credit is never stripped. */
    public function hide(Request $request, Publication $publication): JsonResponse
    {
        abort_unless($request->user()->is_admin ?? false, 403);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $publication->update(['hidden' => true, 'hidden_reason' => $validated['reason']]);
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'publication.hidden',
            'subject_type' => 'publication',
            'subject_id' => $publication->id,
            'reason' => $validated['reason'],
        ]);

        return response()->json(['hidden' => true]);
    }

    private function permitsFullMedia(SavedItem $item): bool
    {
        return $item->license !== null
            && in_array($item->license, self::FULL_MEDIA_LICENSES, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(Publication $publication): array
    {
        // A shelf share derives its material type from its first lesson, so a
        // PDF shelf is not mislabelled as a video in the feed.
        $kind = 'article';
        if (preg_match('/\/learn\/(\d+)$/', $publication->source_url, $match) === 1) {
            $shelf = LearningPath::with('items.savedItem')->find((int) $match[1]);
            $kind = $shelf?->items->first()?->savedItem?->kind ?? 'article';
        }

        return [
            'id' => $publication->id,
            'kind' => $kind,
            'title' => $publication->title,
            'note' => $publication->note,
            'sourceUrl' => $publication->source_url,
            'platform' => $publication->platform,
            'creator' => $publication->creator,
            'license' => $publication->license,
            'sharePolicy' => $publication->share_policy,
            'thumbnail' => $publication->thumbnail ?? $publication->savedItem?->thumbnail,
            'originalPublicationId' => $publication->original_publication_id,
            'owner' => $publication->user?->name,
            'createdAt' => $publication->created_at?->toIso8601String(),
        ];
    }
}
