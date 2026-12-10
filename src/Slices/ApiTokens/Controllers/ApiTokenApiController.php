<?php

namespace LaraSlice\Slices\ApiTokens\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaraSlice\Slices\ApiTokens\Exceptions\ApiTokenException;
use LaraSlice\Slices\ApiTokens\Services\ApiTokenService;

/**
 * API Tokens slice — JSON surface (registered under /api/apitokens
 * while ApiTokensGate is on; every route requires a Sanctum bearer
 * token). The authenticated principal manages its own tokens; a
 * privileged actor (AT-R8) additionally gets the admin surface.
 * Errors render as C2 envelopes carrying the declared codes.
 */
class ApiTokenApiController extends Controller
{
    public function __construct(protected ApiTokenService $service) {}

    /** GET /api/apitokens — the caller's visible tokens (AT-R8). */
    public function index(Request $request): JsonResponse
    {
        $tokens = $this->service->listFor(
            $request->user(),
            $request->query('user_id') !== null ? (int) $request->query('user_id') : null,
            $request->query('label') !== null ? (string) $request->query('label') : null,
        );

        return response()->json([
            'success' => true,
            'data' => $tokens->map(static fn ($t) => ApiTokenService::present($t))->values(),
        ]);
    }

    /** POST /api/apitokens — issue; plaintext shown once (AT-R3). */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'label' => 'required|string|max:100',
                'scopes' => 'nullable|array|max:20',
                'scopes.*' => 'string|max:100',
                'expiry_minutes' => 'nullable|integer|min:0',
                'user_id' => 'nullable|integer',
            ]);

            $actor = $request->user();
            $principal = $actor;
            if (! empty($validated['user_id']) && (int) $validated['user_id'] !== (int) $actor->id) {
                // Resolve the principal through the host's auth
                // configuration (the Core pattern) — never by
                // importing the Users slice's internal model.
                $principalClass = (string) config('auth.providers.users.model', 'LaraSlice\\Slices\\Users\\Models\\User');
                $principal = $principalClass::query()->find((int) $validated['user_id']);
                if ($principal === null) {
                    throw ApiTokenException::notFound('apitokens.principal_not_found', 'That principal does not exist.');
                }
            }

            $issued = $this->service->issue(
                $principal,
                $validated['label'],
                $validated['scopes'] ?? null,
                isset($validated['expiry_minutes']) ? (int) $validated['expiry_minutes'] : null,
                $actor,
            );

            return response()->json([
                'success' => true,
                'message' => 'Token issued. Copy it now: it is shown only once.',
                'data' => ApiTokenService::present($issued['token']) + [
                    'token' => $issued['plainTextToken'],
                ],
            ], 201);
        } catch (ApiTokenException $e) {
            return $this->envelope($e);
        }
    }

    /** DELETE /api/apitokens/{id} — revoke own token (AT-R5). */
    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $token = $this->service->revoke(
                $this->service->find($id),
                $request->user(),
                $request->input('reason') !== null ? (string) $request->input('reason') : null,
            );

            return response()->json([
                'success' => true,
                'data' => ApiTokenService::present($token),
            ]);
        } catch (ApiTokenException $e) {
            return $this->envelope($e);
        }
    }

    /** GET /api/apitokens/admin — privileged list (AT-R8). */
    public function adminIndex(Request $request): JsonResponse
    {
        if (! ApiTokenService::isPrivileged($request->user())) {
            return $this->envelope(ApiTokenException::forbidden('apitokens.forbidden', 'That actor may not administer tokens.'));
        }

        return $this->index($request);
    }

    /** DELETE /api/apitokens/admin/{id} — privileged revoke. */
    public function adminDestroy(Request $request, int $id): JsonResponse
    {
        if (! ApiTokenService::isPrivileged($request->user())) {
            return $this->envelope(ApiTokenException::forbidden('apitokens.forbidden', 'That actor may not administer tokens.'));
        }

        return $this->destroy($request, $id);
    }

    private function envelope(ApiTokenException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => [
                'code' => $e->errorCode,
                'category' => $e->category,
                'message' => $e->getMessage(),
            ],
        ], $e->httpStatus());
    }
}
