<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line item on a deal: qty × unit price, less discount %, plus GST %. */
class DealItem extends Model
{
    protected $fillable = ['deal_id', 'product_id', 'name', 'quantity', 'unit_price', 'discount_pct', 'tax_rate', 'sort'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'unit_price' => 'float', 'discount_pct' => 'float', 'tax_rate' => 'float'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function net(): float
    {
        return round($this->quantity * $this->unit_price * (1 - $this->discount_pct / 100), 2);
    }

    public function tax(): float
    {
        return round($this->net() * $this->tax_rate / 100, 2);
    }

    public function total(): float
    {
        return round($this->net() + $this->tax(), 2);
    }
}
