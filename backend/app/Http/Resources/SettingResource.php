<?php

namespace App\Http\Resources;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Setting */
class SettingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'rt_number' => $this->rt_number,
            'rw_number' => $this->rw_number,
            'village' => $this->village,
            'district' => $this->district,
            'city' => $this->city,
            'province' => $this->province,
            'postal_code' => $this->postal_code,
            'rt_head_name' => $this->rt_head_name,
            'rw_head_name' => $this->rw_head_name,
            'go_live_date' => $this->go_live_date?->toDateString(),
            'timezone' => $this->timezone,
        ];
    }
}
