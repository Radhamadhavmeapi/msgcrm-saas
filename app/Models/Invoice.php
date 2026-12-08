<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'reseller_id', 'payment_id', 'number', 'type', 'credits_invoice_id', 'cancelled_at', 'seller', 'buyer', 'lines', 'subtotal', 'discount', 'cgst', 'sgst', 'igst', 'total', 'currency', 'issued_at'];

    protected function casts(): array
    {
        return ['seller' => 'array', 'buyer' => 'array', 'lines' => 'array', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'cgst' => 'decimal:2', 'sgst' => 'decimal:2', 'igst' => 'decimal:2', 'total' => 'decimal:2', 'issued_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
