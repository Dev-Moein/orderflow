<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderStatusHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'old_status' => $this->old_status?->value,
            'new_status' => $this->new_status->value,
            'changed_by' => $this->whenLoaded('changedBy', function () {
                if (! $this->changedBy) {
                    return null;
                }

                return [
                    'id' => $this->changedBy->id,
                    'name' => $this->changedBy->name,
                ];
            }),
            'note' => $this->note,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
