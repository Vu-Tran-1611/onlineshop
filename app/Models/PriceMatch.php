<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PriceMatch extends Model
{
    public const APPROVED = 'approved';
    public const REFUSED = 'refused';

    protected $fillable = [
        'user_id',
        'product_id',
        'store_price',
        'competitor_price',
        'approved_price',
        'retailer',
        'retailer_url',
        'competitor_title',
        'competitor_description',
        'competitor_condition',
        'competitor_image_url',
        'status',
        'reason',
        'expires_at',
        'order_id',
    ];

    protected $casts = [
        'store_price' => 'float',
        'competitor_price' => 'float',
        'approved_price' => 'float',
        'expires_at' => 'datetime',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    // Keep approved matches that are not used or expired yet
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::APPROVED)->whereNull('order_id')->where('expires_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->status === self::APPROVED && $this->order_id === null && $this->expires_at?->isFuture();
    }
}
