<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_can_register_and_receives_a_working_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Amani Tester',
            'email' => 'amani@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']])
            ->assertJsonPath('user.name', 'Amani Tester')
            ->assertJsonPath('user.email', 'amani@example.com');

        $this->assertDatabaseHas('users', ['email' => 'amani@example.com']);
        $this->assertNotSame('secret-password', User::first()->password, 'Passwords must be hashed.');

        $this->withToken($response->json('token'))
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.email', 'amani@example.com');
    }

    public function test_registration_requires_valid_and_unique_fields(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [
            'name' => '',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_a_user_can_log_in_with_correct_credentials_only(): void
    {
        User::factory()->create(['email' => 'member@example.com', 'password' => 'correct-horse']);

        $this->postJson('/api/login', [
            'email' => 'member@example.com',
            'password' => 'correct-horse',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']])
            ->assertJsonPath('user.email', 'member@example.com');

        $this->postJson('/api/login', [
            'email' => 'member@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('sauti')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertSame(0, PersonalAccessToken::count());

        // Guards are cached per application instance, and HTTP tests reuse the
        // application across requests — flush so the revoked token is re-read.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_protected_routes_reject_requests_without_a_token(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();
    }

    public function test_oauth_providers_endpoint_returns_available_providers(): void
    {
        $response = $this->getJson('/api/auth/providers');

        $response->assertOk()
            ->assertJsonStructure(['providers' => ['google', 'apple', 'microsoft']]);
    }
}
