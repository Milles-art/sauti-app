<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityCategory;
use App\Models\CommunityMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    use RefreshDatabase;

    public function test_communities_are_publicly_visible(): void
    {
        $category = CommunityCategory::create(['name' => 'Science']);
        Community::create([
            'category_id' => $category->id,
            'name' => 'Physics Learners',
            'visibility' => 'approval',
            'created_by' => User::factory()->create()->id,
        ]);

        $this->getJson('/api/communities')
            ->assertOk()
            ->assertJsonStructure(['communities' => []])
            ->assertJsonCount(1, 'communities')
            ->assertJsonPath('communities.0.name', 'Physics Learners');
    }

    public function test_community_show_includes_membership_status(): void
    {
        $user = User::factory()->create();
        $category = CommunityCategory::create(['name' => 'Science']);
        $community = Community::create([
            'category_id' => $category->id,
            'name' => 'Physics Learners',
            'visibility' => 'approval',
            'created_by' => $user->id,
        ]);
        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'status' => 'member',
        ]);

        $this->actingAs($user, 'sanctum')->getJson("/api/communities/{$community->id}")
            ->assertOk()
            ->assertJsonStructure([
                'community' => ['id', 'name', 'description', 'category', 'visibility', 'memberCount', 'membership'],
            ]);
    }

    public function test_communities_require_auth_for_signed_in_only_endpoints(): void
    {
        $this->getJson('/api/communities/mine')->assertUnauthorized();
        $this->postJson('/api/communities', [
            'category_id' => 1,
            'name' => 'Test Community',
        ])->assertUnauthorized();
    }

    public function test_create_community_requires_authentication(): void
    {
        $this->postJson('/api/communities', [
            'category_id' => 1,
            'name' => 'Test Community',
        ])->assertUnauthorized();
    }

    public function test_create_community_requires_admin(): void
    {
        $user = User::factory()->create();
        $category = CommunityCategory::create(['name' => 'Science']);

        $this->actingAs($user, 'sanctum')->postJson('/api/communities', [
            'category_id' => $category->id,
            'name' => 'Test Community',
        ])->assertForbidden();
    }

    public function test_can_join_community(): void
    {
        $user = User::factory()->create();
        $category = CommunityCategory::create(['name' => 'Science']);
        $community = Community::create([
            'category_id' => $category->id,
            'name' => 'Physics Learners',
            'visibility' => 'approval',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user, 'sanctum')->postJson("/api/communities/{$community->id}/join")
            ->assertCreated()
            ->assertJsonStructure(['membership' => ['id', 'communityId', 'status', 'user']])
            ->assertJsonPath('membership.status', 'requested');
    }

    public function test_community_members_endpoint_returns_members(): void
    {
        $user = User::factory()->create();
        $category = CommunityCategory::create(['name' => 'Science']);
        $community = Community::create([
            'category_id' => $category->id,
            'name' => 'Physics Learners',
            'visibility' => 'approval',
            'created_by' => $user->id,
        ]);

        // Directly create a membership (simulating a join)
        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'status' => 'member',
        ]);

        $this->getJson("/api/communities/{$community->id}/members")
            ->assertOk()
            ->assertJsonStructure(['members' => []])
            ->assertJsonCount(1, 'members');
    }
}
