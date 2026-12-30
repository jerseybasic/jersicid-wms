<?php

namespace App\Policies;

use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class StockOpnamePolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }
    public function view(User $user, StockOpname $stockOpname): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }
    public function update(User $user, StockOpname $stockOpname): bool
    {
        return false;
    }
    public function delete(User $user, StockOpname $stockOpname): bool
    {
        return false;
    }
    public function restore(User $user, StockOpname $stockOpname): bool
    {
        return false;
    }

    public function forceDelete(User $user, StockOpname $stockOpname): bool
    {
        return false;
    }
}
