<?php

namespace App\Http\Resources\Ai;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;


class ProductAvailabilityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isOnSale = checkSale($this->resource);
        $quantity = $request->integer('quantity') ?: null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'qty' => (int) $this->qty,
            'in_stock' => $this->qty > 0,
            'price' => (float) $this->price,
            'offer_price' => $this->offer_price !== null ? (float) $this->offer_price : null,
            'is_on_sale' => $isOnSale,
            'current_price' => (float) ($isOnSale ? $this->offer_price : $this->price),
            'url' => productUrl($this->slug),
            // Only when the caller asked about a quantity
            $this->mergeWhen($quantity !== null, fn () => [
                'requested_quantity' => $quantity,
                'enough_in_stock' => $this->qty >= $quantity,
            ]),
        ];
    }
}
