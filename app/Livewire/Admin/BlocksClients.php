<?php

namespace App\Livewire\Admin;

use App\Models\AdminAction;
use App\Models\Seller;
use Illuminate\Support\Facades\DB;

trait BlocksClients
{
    public function block(int $id): void
    {
        DB::transaction(function () use ($id) {
            if (Seller::whereKey($id)->whereNull('blocked_at')->update(['blocked_at' => now()])) {
                AdminAction::record('block', $id);
            }
        });
    }

    public function unblock(int $id): void
    {
        DB::transaction(function () use ($id) {
            if (Seller::whereKey($id)->whereNotNull('blocked_at')->update(['blocked_at' => null])) {
                AdminAction::record('unblock', $id);
            }
        });
    }
}
