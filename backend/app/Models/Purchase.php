<?php

namespace App\Models;

use App\Enums\PurchasePaymentStatus;
use App\Enums\PurchaseStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['number', 'supplier_id', 'status', 'payment_status', 'total', 'paid_amount', 'returned_total', 'received_at', 'received_by', 'created_by'])]
class Purchase extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PurchaseStatus::class,
            'payment_status' => PurchasePaymentStatus::class,
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'returned_total' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    /**
     * What the purchase is worth after returns.
     */
    public function netTotal(): string
    {
        return bcsub($this->total, $this->returned_total ?? '0', 2);
    }

    /**
     * Stores the paid and returned amounts with the payment status they lead to.
     */
    public function settle(string $paid, string $returned): void
    {
        $this->returned_total = $returned;
        $this->paid_amount = $paid;
        $this->payment_status = match (true) {
            bccomp($paid, $this->netTotal(), 2) >= 0 => PurchasePaymentStatus::Paid,
            bccomp($paid, '0', 2) === 0 => PurchasePaymentStatus::Unpaid,
            default => PurchasePaymentStatus::Partial,
        };
        $this->save();
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
