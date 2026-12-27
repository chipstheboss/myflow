<?php

namespace App\Livewire;

use App\Enums\ConnectionKind;
use App\Models\Automation;
use App\Models\Connection;
use App\Models\Order;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Home extends Component
{
    public function render()
    {
        return view('livewire.home', [
            'seller' => Auth::user(),
            'store' => Connection::ofKind(ConnectionKind::Ellectroma),
            'courier' => Connection::ofKind(ConnectionKind::OzonExpress),
            'automation' => Automation::where('active', true)->first(),
            'orders' => Order::whereNotNull('connection_id')->latest('id')->limit(5)->get(),
        ])->title(__('home.title'));
    }
}
