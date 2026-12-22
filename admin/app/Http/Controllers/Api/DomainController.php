<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DomainResource;
use App\Models\Domain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

/** Zone `domains`. */
class DomainController extends Controller
{
    private const NAME_REGEX = '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/';

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Domain::withCount(['mailboxes', 'aliases'])->orderBy('name');

        if (filled($request->query('name'))) {
            $query->where('name', Str::lower($request->query('name')));
        }

        return DomainResource::collection($query->paginate(min(max($request->integer('per_page', 25), 1), 100)));
    }

    /** A DKIM key pair is generated for the new domain. DNS records are still set by hand or from the panel. */
    public function store(Request $request): JsonResponse
    {
        $request->merge(['name' => Str::lower(trim((string) $request->input('name')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'regex:'.self::NAME_REGEX, 'unique:domains,name'],
        ]);

        $domain = Domain::create($data);

        return (new DomainResource($domain->loadCount(['mailboxes', 'aliases'])))->response()->setStatusCode(201);
    }

    public function show(Domain $domain): DomainResource
    {
        return new DomainResource($domain->loadCount(['mailboxes', 'aliases']));
    }

    public function update(Request $request, Domain $domain): DomainResource
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        $domain->update($data);

        return new DomainResource($domain->loadCount(['mailboxes', 'aliases']));
    }

    /** A domain that still has mailboxes or aliases is not deleted: that would remove them with it. */
    public function destroy(Domain $domain): JsonResponse
    {
        if ($domain->mailboxes()->exists() || $domain->aliases()->exists()) {
            return response()->json(['message' => 'The domain still has mailboxes or aliases. Delete them first.'], 409);
        }

        $domain->delete();

        return response()->json(null, 204);
    }
}
