<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\Export;
use App\Models\MediaObject;
use App\Models\User;
use App\Services\CloudStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Create an account and return a bearer token.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create($request->validated());

        return response()->json($this->session($user), 201);
    }

    /**
     * Exchange credentials for a bearer token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email'))->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        return response()->json($this->session($user));
    }

    /**
     * Revoke the token used for the current request.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    /**
     * Return the profile belonging to the authenticated user.
     */
    public function user(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->profile($request->user())]);
    }

    /** Delete the account, then any cloud objects no other member references. */
    public function destroy(Request $request, CloudStore $cloud): JsonResponse
    {
        $user = $request->user();
        $userId = $user->id;
        $mediaIds = $user->savedItems()->whereNotNull('media_object_id')
            ->pluck('media_object_id')->unique()->all();
        $exports = Export::where('user_id', $userId)->pluck('path')->filter()->all();

        $user->tokens()->delete();
        $user->delete();

        foreach ($exports as $path) {
            if (\Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
            }
        }
        foreach ($mediaIds as $mediaId) {
            $object = MediaObject::find($mediaId);
            if ($object !== null) {
                $cloud->prune($object);
            }
        }

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array{token: string, user: array{id: int, name: string, email: string, is_admin: bool}}
     */
    private function session(User $user): array
    {
        return [
            'token' => $user->createToken('sauti')->plainTextToken,
            'user' => $this->profile($user),
        ];
    }

    /**
     * @return array{id: int, name: string, email: string, is_admin: bool}
     */
    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => (bool) $user->is_admin,
        ];
    }
}
