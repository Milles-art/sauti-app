<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\EmailCodeMail;
use App\Models\EmailCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Passwordless sign-in. A short code is emailed and verified server-side;
 * the code itself is never stored, only its hash. Works for new and existing
 * accounts alike — there is no separate "register with code" step.
 */
class EmailCodeController extends Controller
{
    private const TTL_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = Str::lower($validated['email']);

        // One live code per address.
        EmailCode::where('email', $email)->delete();

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        EmailCode::create([
            'email' => $email,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        Mail::to($email)->send(new EmailCodeMail($code, self::TTL_MINUTES));

        // Always the same response, whether or not an account exists.
        return response()->json([
            'sent' => true,
            'expiresInMinutes' => self::TTL_MINUTES,
            // Exposed only for local development (MAIL_MAILER=log), so the
            // demo can be completed without an inbox. Never sent in production.
            'devCode' => config('mail.default') === 'log' && ! app()->isProduction() ? $code : null,
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        $email = Str::lower($validated['email']);
        $record = EmailCode::where('email', $email)
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if ($record === null || $record->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'That code has expired. Ask for a new one.']);
        }

        $record->increment('attempts');

        if (! Hash::check($validated['code'], $record->code_hash)) {
            throw ValidationException::withMessages(['code' => 'That code is not right.']);
        }

        EmailCode::where('email', $email)->delete();

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => Str::title(Str::before($email, '@')),
                'password' => Hash::make(Str::random(40)),
            ],
        );

        return response()->json([
            'token' => $user->createToken('sauti')->plainTextToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => (bool) $user->is_admin,
            ],
        ]);
    }
}
