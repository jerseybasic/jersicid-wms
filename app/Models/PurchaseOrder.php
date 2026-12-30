<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class PurchaseOrder extends Model
{
    use SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'po_number',
        'supplier_id',
        'supplier_name',
        'supplier_type',
        'expected_date',
        'status',
        'created_by',
        'notes',
        'production_notes',
        'defect_count',
        'defect_notes',
        'ready_at',
        'approved_by',
        'approved_at',
    ];

    public const STATUS_LABELS = [
        'DRAFT' => 'Draft',
        'PENDING' => 'Menunggu Approval',
        'APPROVED' => 'Disetujui',
        'IN_PRODUCTION' => 'Sedang Diproduksi',
        'READY_FOR_PICKUP' => 'Siap Diambil',
        'READY' => 'Siap Diambil',
        'PARTIALLY_RECEIVED' => 'Diterima Sebagian',
        'RECEIVED' => 'Sudah Diterima',
        'CANCELLED' => 'Dibatalkan',
    ];

    public const EDITABLE_STATUSES = ['DRAFT', 'PENDING', 'APPROVED', 'IN_PRODUCTION', 'READY_FOR_PICKUP', 'READY', 'PARTIALLY_RECEIVED'];

    public const RECEIVABLE_STATUSES = ['APPROVED', 'IN_PRODUCTION', 'READY_FOR_PICKUP', 'READY', 'PARTIALLY_RECEIVED'];

    public const CORRECTABLE_STATUSES = ['DRAFT', 'PENDING', 'APPROVED', 'IN_PRODUCTION', 'READY_FOR_PICKUP'];

    protected $casts = [
        'expected_date' => 'date',
        'ready_at' => 'datetime',
        'approved_at' => 'datetime',
        'defect_count' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
        });
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id');
    }

    public function receipts()
    {
        return $this->hasMany(PurchaseOrderReceipt::class, 'purchase_order_id')->latest('received_date')->latest();
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, self::RECEIVABLE_STATUSES, true);
    }

    public function getQtyOrderedTotalAttribute(): int
    {
        return (int) $this->items->sum('qty_ordered');
    }

    public function getQtyReceivedTotalAttribute(): int
    {
        return (int) $this->items->sum('qty_received');
    }

    public function getQtyRemainingTotalAttribute(): int
    {
        return (int) $this->items->sum(fn($item) => $item->qty_remaining);
    }

    public function isOverdue(): bool
    {
        return $this->isReceivable()
            && $this->expected_date
            && $this->expected_date->lt(today())
            && $this->qty_remaining_total > 0;
    }

    public function receivingStatus(): string
    {
        $this->load('items');
        if (!$this->isReceivable() && $this->status !== 'RECEIVED') {
            return $this->status;
        }
        if ($this->items->isNotEmpty() && $this->items->every(fn($item) => $item->qty_received >= $item->qty_ordered)) {
            return 'RECEIVED';
        }

        return $this->qty_received_total > 0 ? 'PARTIALLY_RECEIVED' : $this->status;
    }

    public function getTotalAmountAttribute(): int
    {
        return (int) $this->items->sum(fn($item) => $item->qty_ordered * $item->price);
    }

    public function canTransitionTo($newStatus)
    {
        $allowedTransitions = [
            'DRAFT' => ['PENDING', 'CANCELLED'],
            'PENDING' => ['APPROVED', 'DRAFT', 'CANCELLED'],
            'APPROVED' => ['IN_PRODUCTION', 'CANCELLED'],
            'IN_PRODUCTION' => ['READY_FOR_PICKUP', 'CANCELLED'],
            'READY_FOR_PICKUP' => ['CANCELLED'],
            'READY' => ['CANCELLED'],
            'PARTIALLY_RECEIVED' => ['CANCELLED'],
        ];

        return isset($allowedTransitions[$this->status])
            && in_array($newStatus, $allowedTransitions[$this->status]);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    public function canCorrectTo(string $newStatus): bool
    {
        return $this->status !== 'RECEIVED'
            && $this->status !== $newStatus
            && in_array($newStatus, self::CORRECTABLE_STATUSES, true);
    }

    public function getStatusColorAttribute()
    {
        return match ($this->status) {
            'DRAFT' => 'bg-slate-500/20 text-slate-400',
            'PENDING' => 'bg-amber-500/20 text-amber-400',
            'APPROVED' => 'bg-blue-500/20 text-blue-400',
            'IN_PRODUCTION' => 'bg-purple-500/20 text-purple-400',
            'READY_FOR_PICKUP' => 'bg-emerald-500/20 text-emerald-400',
            'READY' => 'bg-emerald-500/20 text-emerald-400',
            'PARTIALLY_RECEIVED' => 'bg-orange-500/20 text-orange-400',
            'RECEIVED' => 'bg-cyan-500/20 text-cyan-400',
            'CANCELLED' => 'bg-red-500/20 text-red-400',
            default => 'bg-slate-500/20 text-slate-400',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
