<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alokasi pembayaran ke tagihan (tabel `payment_allocations`) - Phase 1A.5c.
 *
 * - Baseline tidak memiliki `created_at`/`updated_at`; `$timestamps = false`.
 *   `allocated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP diisi database
 *   (bukan `$fillable`), sedangkan `reversed_at` nullable diisi saat reversal.
 * - Cast: amount/allocation_order -> integer; allocated_at/reversed_at ->
 *   datetime. Tidak ada SoftDeletes.
 * - `$fillable` eksplisit: id dan allocated_at tidak termasuk.
 * - Relasi belongsTo: Payment, Due, User (creator via `created_by`).
 * - Relasi balik aditif: `Payment::paymentAllocations()`,
 *   `Due::paymentAllocations()`, `User::paymentAllocationsCreated()`.
 */
class PaymentAllocation extends Model
{
    /**
     * Tabel baseline tidak memiliki created_at/updated_at.
     */
    public $timestamps = false;

    protected $table = 'payment_allocations';

    protected $fillable = [
        'payment_id',
        'due_id',
        'amount',
        'allocation_order',
        'reversed_at',
        'reversal_reason',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'allocation_order' => 'integer',
            'allocated_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function due(): BelongsTo
    {
        return $this->belongsTo(Due::class, 'due_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
