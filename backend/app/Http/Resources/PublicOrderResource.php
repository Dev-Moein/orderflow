<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use IntlDateFormatter;

class PublicOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'shop_name' => $this->shop?->name,
            'logo_url' => $this->shop?->logoUrl(),
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'jalali_date' => $this->formatJalaliDate($this->created_at),
            'created_at' => $this->created_at?->toISOString(),
            'tracking_code' => $this->tracking_code,
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'total' => $this->total,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'product_name' => $item->product_name,
                'product_sku' => $item->product_sku,
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'line_total' => $item->line_total,
            ])->values()),
        ];
    }

    private function formatJalaliDate(mixed $createdAt): ?string
    {
        if (! $createdAt) {
            return null;
        }

        $tehranDate = CarbonImmutable::instance($createdAt)->setTimezone('Asia/Tehran');
        $formatter = new IntlDateFormatter(
            'fa_IR@calendar=persian',
            IntlDateFormatter::SHORT,
            IntlDateFormatter::NONE,
            'Asia/Tehran',
            IntlDateFormatter::TRADITIONAL,
            'yyyy/MM/dd',
        );

        $formatted = $formatter->format($tehranDate);

        return is_string($formatted) ? $formatted : $tehranDate->format('Y-m-d');
    }
}
