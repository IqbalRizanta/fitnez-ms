<?php

namespace App\Http\Middleware;

use App\Features\Auth\Services\Auth\AuthCookie;
use App\Features\Auth\Services\Auth\JwtService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthenticate
{
    public function __construct(private readonly JwtService $jwtService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->bearerToken($request) ?: $request->cookie(AuthCookie::NAME) ?: $request->query('token');

        if (! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Missing JWT bearer token or HttpOnly cookie.',
                'data' => null,
            ], 401);
        }

        try {
            if (Cache::has('jwt_revoked_'.hash('sha256', $token))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated. Token has been revoked.',
                    'data' => null,
                ], 401);
            }

            $payload = $this->jwtService->payloadFromToken($token);
            $user = $this->jwtService->userFromToken($token);

            if (! $user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated. This account is inactive.',
                    'data' => null,
                ], 403);
            }

            if ($user->isPastMembershipRenewalGracePeriod()) {
                $user->delete();

                return response()->json([
                    'success' => false,
                    'message' => 'This membership account has passed the renewal deadline and has been removed.',
                    'data' => null,
                ], 410);
            }

            if ($user->renewal_package_id !== null) {
                $user->activateDueMembershipRenewal();
                $user->refresh()->loadMissing('role');
            }

            Auth::setUser($user);
            $request->setUserResolver(fn () => $user);
            $request->attributes->set('jwt_payload', $payload);
            $request->attributes->set('jwt_token', $token);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. '.$e->getMessage(),
                'data' => null,
            ], 401);
        }

        return $next($request);
    }

    private function bearerToken(Request $request): ?string
    {
        $header = $request->header('Authorization', '');

        if (preg_match('/Bearer\s+(.+)/i', $header, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }
}
