<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// An expected delivery of a product
class ProductRestock extends Model
{
    public const SCHEDULED = 'scheduled';
    public const RECEIVED = 'received';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'product_id',
        'expected_date',
        'quantity',
        'status',
    ];

    protected $casts = [
        'expected_date' => 'date',
        'quantity' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
