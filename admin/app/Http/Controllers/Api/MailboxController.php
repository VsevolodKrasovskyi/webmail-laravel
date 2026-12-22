<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MailboxResource;
use App\Models\Domain;
use App\Models\Mailbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Zone `mailboxes`. The address cannot be changed after creation. */
class MailboxController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Mailbox::with('domain:id,name')->orderBy('email');

        if (filled($request->query('domain'))) {
            $query->whereHas('domain', fn ($q) => $q->where('name', Str::lower($request->query('domain'))));
        }

        if (filled($request->query('email'))) {
            $query->where('email', Str::lower($request->query('email')));
        }

        return MailboxResource::collection($query->paginate(min(max($request->integer('per_page', 25), 1), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', 'regex:'.Mailbox::EMAIL_REGEX, 'unique:mailboxes,email'],
            'password' => ['required', 'string', 'min:8'],
            'name' => ['nullable', 'string', 'max:255'],
            'quota_mb' => ['nullable', 'integer', 'min:1'],
        ], [
            'email.regex' => 'Use only letters, digits and . _ + - in the name before the @.',
        ]);

        $domainName = Str::afterLast($data['email'], '@');

        if (! Domain::where('name', $domainName)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'email' => "Domain {$domainName} was not found or is disabled. Add an active domain first.",
            ]);
        }

        $data['quota_mb'] ??= config('mail_server.default_quota_mb', 3072);

        $mailbox = Mailbox::create($data);

        return (new MailboxResource($mailbox->load('domain:id,name')))->response()->setStatusCode(201);
    }

    public function show(Mailbox $mailbox): MailboxResource
    {
        return new MailboxResource($mailbox->load('domain:id,name'));
    }

    public function update(Request $request, Mailbox $mailbox): MailboxResource
    {
        $data = $request->validate([
            'password' => ['sometimes', 'string', 'min:8'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'quota_mb' => ['sometimes', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $mailbox->update($data);

        return new MailboxResource($mailbox->load('domain:id,name'));
    }

    public function destroy(Mailbox $mailbox): JsonResponse
    {
        $mailbox->delete();

        return response()->json(null, 204);
    }
}
