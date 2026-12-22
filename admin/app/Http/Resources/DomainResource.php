<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Domain */
class DomainResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'dkim_selector' => $this->dkim_selector,
            'dkim_public_key' => $this->dkim_public_key,
            'mailboxes_count' => $this->whenCounted('mailboxes'),
            'aliases_count' => $this->whenCounted('aliases'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
