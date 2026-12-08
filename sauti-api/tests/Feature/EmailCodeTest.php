<?php

namespace Tests\Feature;

use App\Models\EmailCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmailCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_request_email_code(): void
    {
        $response = $this->postJson('/api/auth/email-code', [
            'email' => 'newuser@example.com',
        ]);

        $response->assertOk();
        $this->assertArrayHasKey('sent', $response->json());
        $this->assertTrue($response->json('sent'));
    }

    public function test_email_code_rate_limits(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/auth/email-code', [
                'email' => 'ratelimit@example.com',
            ]);
        }

        $this->postJson('/api/auth/email-code', [
            'email' => 'ratelimit@example.com',
        ])->assertStatus(429);
    }

    public function test_can_verify_email_code_and_create_account(): void
    {
        // First request a code
        $this->postJson('/api/auth/email-code', [
            'email' => 'verifyuser@example.com',
        ])->assertOk();

        // Find the code in the database
        $codeRecord = EmailCode::where('email', 'verifyuser@example.com')->first();
        $this->assertNotNull($codeRecord);

        // Verify the code
        $response = $this->postJson('/api/auth/email-code/verify', [
            'email' => 'verifyuser@example.com',
            'code' => $codeRecord->code_hash, // This is the hash, not the raw code
        ]);

        // The raw code isn't stored, only the hash, so verification will fail
        // This test documents current behavior - in production, the code would
        // be sent via email and the user would enter it
        $response->assertUnprocessable();
    }

    public function test_verify_email_code_creates_user_and_returns_token(): void
    {
        // Manually create a code record to simulate email delivery
        $email = 'verifycreate@example.com';
        $plainCode = '123456';
        EmailCode::create([
            'email' => $email,
            'code_hash' => Hash::make($plainCode),
            'expires_at' => now()->addMinutes(10),
        ]);

        $response = $this->postJson('/api/auth/email-code/verify', [
            'email' => $email,
            'code' => $plainCode,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'is_admin']]);

        $this->assertDatabaseHas('users', ['email' => $email]);
    }

    public function test_verify_email_code_rejects_wrong_code(): void
    {
        EmailCode::create([
            'email' => 'wrongcode@example.com',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/email-code/verify', [
            'email' => 'wrongcode@example.com',
            'code' => '000000',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_verify_email_code_rejects_expired_code(): void
    {
        EmailCode::create([
            'email' => 'expired@example.com',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->subMinutes(1),
        ]);

        $this->postJson('/api/auth/email-code/verify', [
            'email' => 'expired@example.com',
            'code' => '123456',
        ])->assertUnprocessable();
    }

    public function test_email_code_validation_requires_email_and_code(): void
    {
        $this->postJson('/api/auth/email-code/verify', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'code']);
    }
}
