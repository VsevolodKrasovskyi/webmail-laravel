<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'verified' => $this->hasVerifiedEmail(),
            'is_admin' => $this->isAdmin(),
            'mailboxes' => $this->whenLoaded('mailboxes', fn () => $this->mailboxes->map(fn ($m) => ['id' => $m->id, 'email' => $m->email])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
