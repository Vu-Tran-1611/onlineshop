<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class CartTokenController extends Controller
{
    private const TOKEN_NAME = 'ai-cart';
    private const TOKEN_HOURS = 24;

    // Trade a shopper's email and password for a cart-only token that expires in 24 hours
    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return $this->error('invalid_credentials', 'The email or password is wrong.', 401);
        }
        if ($user->role !== 'user' || $user->status !== 'active') {
            return $this->error('not_allowed', 'Only active shopper accounts can use the cart API.', 403);
        }

        // Keep one cart token per user
        $user->tokens()->where('name', self::TOKEN_NAME)->delete();
        $expiresAt = now()->addHours(self::TOKEN_HOURS);
        $token = $user->createToken(self::TOKEN_NAME, ['cart'], $expiresAt);

        return response()->json([
            'success' => true,
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => ['id' => $user->id, 'name' => $user->name],
        ]);
    }

    private function error(string $error, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $error, 'message' => $message], $status);
    }
}
