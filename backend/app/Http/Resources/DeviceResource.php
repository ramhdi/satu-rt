<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/** @mixin PersonalAccessToken */
class DeviceResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, user: array{id: int, name: string}|null, last_used_at: string|null, expires_at: string|null, created_at: string|null, is_current: bool}
     */
    public function toArray(Request $request): array
    {
        $owner = $this->tokenable;
        $current = $request->user()?->currentAccessToken();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'user' => $owner instanceof User ? ['id' => $owner->id, 'name' => $owner->name] : null,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'is_current' => $current instanceof PersonalAccessToken && $current->is($this->resource),
        ];
    }
}
