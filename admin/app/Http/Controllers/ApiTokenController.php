<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Tokens of the REST API (`/api/v1`) for other applications. Administrators only. The plain token is shown once, right after it is made. */
class ApiTokenController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('ApiTokens/Index', [
            'tokens' => ApiToken::orderBy('name')->get()->map(fn (ApiToken $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'token_hint' => $t->token_hint,
                'scopes' => $t->scopes,
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'created_at' => $t->created_at->toIso8601String(),
            ]),
            'scopes' => ApiToken::SCOPES,
            'baseUrl' => url('/api/v1'),
            // Flashed by store(): present for this one page load only.
            'newToken' => session('new_token'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(ApiToken::SCOPES)],
        ]);

        [$token, $plain] = ApiToken::issue($data['name'], $data['scopes'], $request->user()->id);

        return back()->with('new_token', ['name' => $token->name, 'value' => $plain]);
    }

    public function destroy(ApiToken $apiToken): RedirectResponse
    {
        $apiToken->delete();

        return back()->with('success', 'Token revoked. Applications using it get 401 from now on.');
    }
}
