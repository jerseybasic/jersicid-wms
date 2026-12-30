<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourierAlias extends Model
{
    protected $fillable = ['name', 'courier'];

    protected static function booted(): void
    {
        $forget = fn() => app()->forgetInstance('courier.aliases');
        static::saved($forget);
        static::deleted($forget);
    }

    public static function map(): array
    {
        if (!app()->bound('courier.aliases')) {
            app()->instance('courier.aliases', static::pluck('courier', 'name')->all());
        }

        return app('courier.aliases');
    }
}
