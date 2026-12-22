<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Zone `users`: panel users with access to chosen mailboxes (and nothing else).
 * Administrators are out of reach of the API: it cannot read their password, change or delete them.
 */
class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::with('mailboxes:id,email')->orderBy('email');

        if (filled($request->query('email'))) {
            $query->where('email', Str::lower($request->query('email')));
        }

        return UserResource::collection($query->paginate(min(max($request->integer('per_page', 25), 1), 100)));
    }

    /**
     * `verified: true` marks the address as confirmed, otherwise the user confirms it by e-mail before the first sign-in.
     * The user is never an administrator and gets no access to whole domains.
     */
    public function store(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(10)],
            'verified' => ['sometimes', 'boolean'],
            'mailbox_ids' => ['sometimes', 'array'],
            'mailbox_ids.*' => ['integer', 'exists:mailboxes,id'],
        ]);

        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        if ($request->boolean('verified')) {
            $user->email_verified_at = now();
        }
        $user->save();

        $user->mailboxes()->sync($data['mailbox_ids'] ?? []);

        return (new UserResource($user->load('mailboxes:id,email')))->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user->load('mailboxes:id,email'));
    }

    public function update(Request $request, User $user): UserResource|JsonResponse
    {
        if ($user->isAdmin()) {
            return $this->adminForbidden();
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'password' => ['sometimes', 'string', Password::min(10)],
        ]);

        $user->update($data);

        return new UserResource($user->load('mailboxes:id,email'));
    }

    public function destroy(User $user): JsonResponse
    {
        if ($user->isAdmin()) {
            return $this->adminForbidden();
        }

        $user->delete();

        return response()->json(null, 204);
    }

    /** Gives the user access to one more mailbox. Repeating the call changes nothing. */
    public function attachMailbox(Request $request, User $user): UserResource
    {
        $data = $request->validate(['mailbox_id' => ['required', 'integer', 'exists:mailboxes,id']]);

        $user->mailboxes()->syncWithoutDetaching([$data['mailbox_id']]);

        return new UserResource($user->load('mailboxes:id,email'));
    }

    public function detachMailbox(User $user, Mailbox $mailbox): UserResource
    {
        $user->mailboxes()->detach($mailbox->id);

        return new UserResource($user->load('mailboxes:id,email'));
    }

    private function adminForbidden(): JsonResponse
    {
        return response()->json(['message' => 'Administrators cannot be changed through the API.'], 403);
    }
}
