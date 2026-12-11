<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourierHandoverItem extends Model
{
    /** is_manual: ditandai lewat tombol "Tandai" di halaman serah terima, bukan scan resi */
    protected $fillable = ['courier_handover_id', 'order_id', 'is_manual'];

    protected $casts = ['is_manual' => 'boolean'];

    public function handover()
    {
        return $this->belongsTo(CourierHandover::class, 'courier_handover_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
