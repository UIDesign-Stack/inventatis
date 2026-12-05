<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanItem extends Model
{
    public const RETURN_REQUESTED = 'requested';
    public const RETURN_RETURNED = 'returned';

    protected $fillable = [
        'loan_id',
        'item_id',
        'quantity',
        'return_status',
        'return_requested_at',
        'returned_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'return_requested_at' => 'datetime',
        'returned_at' => 'datetime',
    ];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** Belum pernah diajukan kembali (masih dipinjam) */
    public function isReturnable(): bool
    {
        return $this->return_status === null;
    }

    public function isReturnRequested(): bool
    {
        return $this->return_status === self::RETURN_REQUESTED;
    }

    public function isReturned(): bool
    {
        return $this->return_status === self::RETURN_RETURNED;
    }
}
