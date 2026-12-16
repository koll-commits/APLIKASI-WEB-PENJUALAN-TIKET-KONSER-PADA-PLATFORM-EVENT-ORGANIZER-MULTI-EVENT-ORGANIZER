<?php

namespace App\Modules\Admin\Http\Resources;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Tenant */
class TenantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'code' => $this->code,
            'slug' => $this->slug,
            'display_name' => $this->display_name,
            'status' => $this->status,
            'events' => $this->whenLoaded('concerts', fn () => $this->concerts->map(fn ($concert): array => [
                'id' => $concert->id,
                'name' => $concert->name,
                'slug' => $concert->slug,
                'status' => $concert->status,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
