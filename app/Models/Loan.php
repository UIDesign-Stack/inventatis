<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Loan extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_HANDED_OVER = 'handed_over';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_RETURN_REQUESTED = 'return_requested';

    protected $fillable = [
        'item_id',
        'quantity',
        'loan_date',
        'created_by',   
        'status',
        'status_note',
        'decided_by',
        'decided_at',
        'sarpras_id',
        'handover_letter_number',
        'handed_over_at',
        'returned_at',
        'returned_by',
        'return_note',
        'return_requested_at',
        'return_decision_note',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'loan_date' => 'date',
        'decided_at' => 'datetime',
        'handed_over_at' => 'datetime',
        'returned_at' => 'datetime',
        'return_requested_at' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** Akun yang mengajukan peminjaman (tendik) */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Nama peminjam: akun yang mengajukan */
    public function getBorrowerNameAttribute(): string
    {
        return $this->creator?->name ?? '-';
    }

    /** Sarpras yang memutuskan ACC / tolak / pending */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Sarpras yang menyerahkan barang */
    public function sarpras(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sarpras_id');
    }

    /** Sarpras yang menyetujui pengembalian barang */
    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /** Semua peminjaman yang pernah diserahkan (masih dipinjam maupun sudah dikembalikan) */
    public function scopeHandedOver(Builder $query): Builder
    {
        return $query->whereNotNull('handed_over_at');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** Barang sedang dipinjam (sudah diserahkan, belum kembali) */
    public function isHandedOver(): bool
    {
        return $this->status === self::STATUS_HANDED_OVER;
    }

    /** Peminjam sudah mengajukan pengembalian, menunggu keputusan sarpras */
    public function isReturnRequested(): bool
    {
        return $this->status === self::STATUS_RETURN_REQUESTED;
    }

    public function isReturned(): bool
    {
        return $this->status === self::STATUS_RETURNED;
    }

    public function items(): HasMany
    {
        return $this->hasMany(LoanItem::class);
    }

    public function getTotalQuantityAttribute(): int
    {
        return (int) $this->items->sum('quantity');
    }
}
