<?php

namespace LaraSlice\Slices\Auth\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Mail;
use LaraSlice\Slices\Auth\Services\AuthSliceService;
use LaraSlice\Slices\Users\Models\User;

class AuthApiController extends Controller
{
    protected AuthSliceService $authService;

    public function __construct(AuthSliceService $service)
    {
        $this->authService = $service;
    }

    /**
     * POST /api/auth/login
     * Authenticate Flutter or mobile app client and return Bearer token.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
            'mfa_code' => 'nullable|string|max:20',
            // Optional scoped abilities (audit V4/B4). Omitted
            // abilities fall back to the configured scoped
            // default — never the wildcard for ordinary users.
            'abilities' => 'nullable|array|max:20',
            'abilities.*' => 'string|max:100',
        ]);

        $result = $this->authService->issueApiToken(
            $request,
            $validated['email'],
            $validated['password'],
            $validated['device_name'] ?? 'Flutter Device',
            $validated['mfa_code'] ?? null,
            $validated['abilities'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'data' => $result,
        ]);
    }

    /**
     * POST /api/auth/register
     *
     * Uniform response (audit V7/B10): the reply is byte-identical
     * whether the address is new or already registered, and no
     * token/session is ever issued here. A registration against an
     * existing address is a no-op — the existing account (including
     * its password) is never modified. A genuinely new account is
     * created pending and a verification code is sent to it.
     */
    public function register(Request $request): JsonResponse
    {
        abort_unless(config('laraslice.auth.api_registration', false), 404);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if (! User::where('email', $validated['email'])->exists()) {
            $user = $this->authService->registerUser($validated);
            $code = $this->authService->issueEmailVerificationCode($user);
            $this->sendVerificationCode($user, $code);
        }

        return response()->json([
            'success' => true,
            'message' => 'If this address can be registered, a verification step has been sent.',
            'data' => null,
        ], 202);
    }

    /**
     * POST /api/auth/verify-email
     *
     * Redeems the verification code sent at registration and
     * activates the pending account. All failures share one
     * generic validation error (see AuthSliceService::verifyEmail).
     */
    public function verifyEmail(Request $request): JsonResponse
    {
        abort_unless(config('laraslice.auth.api_registration', false), 404);

        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'code' => 'required|string|max:20',
        ]);

        $user = $this->authService->verifyEmail($validated['email'], $validated['code']);

        return response()->json([
            'success' => true,
            'message' => 'Email verified successfully. You can now sign in.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
            ],
        ]);
    }

    /**
     * Deliver a verification code by mail. Delivery failure never
     * changes the (uniform) registration response.
     */
    protected function sendVerificationCode(User $user, string $code): void
    {
        try {
            Mail::raw(
                "Hello {$user->name},\n\nYour verification code is: {$code}\n\nEnter this code to verify your email address and activate your account. The code expires shortly and can be used once.\n\nIf you did not register, you can ignore this email.",
                function ($message) use ($user) {
                    $message->to($user->email)->subject('Verify your email address');
                }
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * GET /api/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => $user,
        ]);
    }

    /**
     * POST /api/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        if ($user = $request->user()) {
            if (method_exists($user, 'currentAccessToken') && $user->currentAccessToken()) {
                $user->currentAccessToken()->delete();
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully',
        ]);
    }
}
