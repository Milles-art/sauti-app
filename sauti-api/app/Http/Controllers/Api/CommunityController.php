<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Community;
use App\Models\CommunityCategory;
use App\Models\CommunityComment;
use App\Models\CommunityMembership;
use App\Models\CommunityPost;
use App\Models\Publication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Communities are curated shelves: membership is the access rule, not a
 * label. Every read path checks it. Comments are flat on purpose.
 */
class CommunityController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json([
            'categories' => CommunityCategory::withCount('communities')->orderBy('name')->get()
                ->map(fn (CommunityCategory $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'description' => $category->description,
                    'communityCount' => $category->communities_count,
                ]),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', 'unique:community_categories,name'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $category = CommunityCategory::create($validated);

        return response()->json(['category' => $category], 201);
    }

    public function index(Request $request): JsonResponse
    {
        // Public route: resolve a bearer token if one was sent, without
        // requiring authentication.
        $userId = $request->user()?->id ?? Auth::guard('sanctum')->id();

        return response()->json([
            'communities' => Community::with('category')->withCount('posts')->orderBy('name')->get()
                ->map(fn (Community $community) => $this->shapeCommunity($community, $userId)),
        ]);
    }

    /** A few active members for the community detail sidebar. Public. */
    public function members(Community $community): JsonResponse
    {
        $members = $community->memberships()
            ->where('status', 'member')
            ->with('user:id,name')
            ->limit(8)
            ->get()
            ->map(fn (CommunityMembership $membership) => [
                'name' => $membership->user?->name ?? 'Member',
            ])->values()->all();

        return response()->json(['members' => $members]);
    }

    /** Communities the signed-in user is a member of ("Your communities"). */
    public function mine(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $communities = Community::with('category')->withCount('posts')
            ->whereHas('memberships', fn ($q) => $q->where('user_id', $userId)->where('status', 'member'))
            ->orderBy('name')
            ->get();

        return response()->json([
            'communities' => $communities->map(fn (Community $community) => $this->shapeCommunity($community, $userId)),
        ]);
    }

    public function show(Request $request, Community $community): JsonResponse
    {
        $this->assertMember($community, $request->user()->id);

        return response()->json(['community' => $this->shapeCommunity($community->load('category'), $request->user()->id)]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:community_categories,id'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1000'],
            'visibility' => ['nullable', Rule::in(Community::VISIBILITIES)],
        ]);
        $community = Community::create([
            ...$validated,
            'visibility' => $validated['visibility'] ?? 'approval',
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['community' => $this->shapeCommunity($community->load('category'), $request->user()->id)], 201);
    }

    /** Request to join, or accept an invitation token. */
    public function join(Request $request, Community $community): JsonResponse
    {
        $validated = $request->validate(['invite' => ['nullable', 'string', 'max:120']]);
        $status = ! empty($validated['invite']) && hash_equals((string) $community->id, (string) $validated['invite'])
            ? 'member'
            : 'requested';

        $membership = CommunityMembership::updateOrCreate(
            ['community_id' => $community->id, 'user_id' => $request->user()->id],
            ['status' => $status],
        );

        return response()->json(['membership' => $this->shapeMembership($membership)], $membership->wasRecentlyCreated ? 201 : 200);
    }

    public function requests(Request $request, Community $community): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);

        return response()->json([
            'requests' => $community->memberships()->where('status', 'requested')->with('user:id,name,email')
                ->get()->map(fn (CommunityMembership $membership) => $this->shapeMembership($membership)),
        ]);
    }

    public function decide(Request $request, Community $community, CommunityMembership $membership): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);
        abort_unless($membership->community_id === $community->id, 404);
        $validated = $request->validate(['accept' => ['required', 'boolean']]);

        $membership->update(['status' => $validated['accept'] ? 'member' : 'removed']);
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $validated['accept'] ? 'membership.accepted' : 'membership.declined',
            'subject_type' => 'community_membership',
            'subject_id' => $membership->id,
        ]);

        return response()->json(['membership' => $this->shapeMembership($membership)]);
    }

    public function removeMember(Request $request, Community $community, CommunityMembership $membership): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);
        abort_unless($membership->community_id === $community->id, 404);

        $membership->update(['status' => 'removed']);
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'membership.removed',
            'subject_type' => 'community_membership',
            'subject_id' => $membership->id,
        ]);

        return response()->json(['removed' => true]);
    }

    /** The shared shelf: member-gated, with provenance on every item. */
    public function posts(Request $request, Community $community): JsonResponse
    {
        $this->assertMember($community, $request->user()->id);

        $posts = $community->posts()->where('hidden', false)
            ->with(['user:id,name', 'publication', 'comments.user:id,name'])
            ->latest()->get()
            ->map(function (CommunityPost $post): array {
                $publication = $post->publication;

                return [
                    'id' => $post->id,
                    'body' => $post->body,
                    'author' => $post->user?->name,
                    'createdAt' => $post->created_at?->toIso8601String(),
                    'credit' => $publication === null ? null : [
                        'id' => $publication->id,
                        'title' => $publication->title,
                        'creator' => $publication->creator,
                        'platform' => $publication->platform,
                        'sourceUrl' => $publication->source_url,
                    ],
                    'comments' => $post->comments->map(fn (CommunityComment $comment) => [
                        'id' => $comment->id,
                        'body' => $comment->body,
                        'author' => $comment->user?->name,
                        'createdAt' => $comment->created_at?->toIso8601String(),
                    ])->values()->all(),
                ];
            });

        return response()->json(['posts' => $posts]);
    }

    public function storePost(Request $request, Community $community): JsonResponse
    {
        $this->assertMember($community, $request->user()->id);
        $validated = $request->validate([
            'publication_id' => ['nullable', 'integer', 'exists:publications,id'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_if(empty($validated['body']) && empty($validated['publication_id']), 422, 'A post needs text or a credited item.');

        if (! empty($validated['publication_id'])) {
            $publication = Publication::findOrFail($validated['publication_id']);
            abort_unless(! $publication->hidden, 422, 'That publication is not available.');
        }

        $post = $community->posts()->create([
            'user_id' => $request->user()->id,
            'publication_id' => $validated['publication_id'] ?? null,
            'body' => $validated['body'] ?? null,
        ]);

        return response()->json(['post' => ['id' => $post->id]], 201);
    }

    public function comment(Request $request, Community $community, CommunityPost $post): JsonResponse
    {
        $this->assertMember($community, $request->user()->id);
        abort_unless($post->community_id === $community->id && ! $post->hidden, 404);
        $validated = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        $comment = $post->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);

        return response()->json(['comment' => [
            'id' => $comment->id,
            'body' => $comment->body,
            'author' => $request->user()->name,
        ]], 201);
    }

    public function hidePost(Request $request, Community $community, CommunityPost $post): JsonResponse
    {
        abort_unless($request->user()->is_admin, 403);
        abort_unless($post->community_id === $community->id, 404);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $post->update(['hidden' => true]);
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'community_post.hidden',
            'subject_type' => 'community_post',
            'subject_id' => $post->id,
            'reason' => $validated['reason'],
        ]);

        return response()->json(['hidden' => true]);
    }

    private function assertMember(Community $community, int $userId): void
    {
        $isMember = $community->memberships()
            ->where('user_id', $userId)
            ->where('status', 'member')
            ->exists();

        abort_unless($isMember, 403, 'Join this community to see and post on its shelf.');
    }

    /**
     * @return array<string, mixed>
     */
    private function shapeCommunity(Community $community, ?int $userId = null): array
    {
        return [
            'id' => $community->id,
            'name' => $community->name,
            'description' => $community->description,
            'category' => $community->category?->name,
            'visibility' => $community->visibility ?? 'approval',
            'memberCount' => $community->memberCount(),
            'membership' => $community->membershipFor($userId)?->status,
            'postCount' => $community->posts_count ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shapeMembership(CommunityMembership $membership): array
    {
        return [
            'id' => $membership->id,
            'communityId' => $membership->community_id,
            'status' => $membership->status,
            'user' => $membership->user === null ? null : [
                'id' => $membership->user->id,
                'name' => $membership->user->name,
                'email' => $membership->user->email,
            ],
        ];
    }
}
