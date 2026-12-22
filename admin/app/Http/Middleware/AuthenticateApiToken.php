<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `api.token:domains` – the request needs a valid bearer token that has the given zone. */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $plain = $request->bearerToken();
        $token = filled($plain) ? ApiToken::findByPlain($plain) : null;

        if (! $token) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $token->allows($scope)) {
            return response()->json(['message' => "This token has no access to the '{$scope}' zone."], 403);
        }

        $token->markUsed();

        return $next($request);
    }
}
