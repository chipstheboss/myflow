<?php

namespace App\Livewire\Admin;

use App\Models\Connection;
use App\Models\Order;
use App\Models\Seller;
use App\Reports\ClientStatus;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Every client. It counts their orders and never reads a customer's details. */
#[Layout('components.layout', ['nav' => 'admin', 'wide' => true])]
class Clients extends Component
{
    use BlocksClients, WithPagination;

    #[Url(except: '')]
    public string $q = '';

    public function boot(): void
    {
        abort_unless(Auth::guard('admin')->check(), 403);
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $words = '%'.addcslashes(trim($this->q), '%_\\').'%';
        $clients = Seller::query()
            ->select(['id', 'name', 'email', 'shop_name', 'shop_city', 'setup_step', 'setup_completed_at', 'blocked_at', 'created_at'])
            ->selectSub(Order::withoutGlobalScope('seller')->selectRaw('count(*)')->whereColumn('seller_id', 'sellers.id')->where('is_test', false)->toBase(), 'orders_count')
            ->selectSub(Connection::withoutGlobalScope('seller')->selectRaw('count(*)')->whereColumn('seller_id', 'sellers.id')->where(fn ($query) => $query->whereNotNull('problem')->orWhereNotNull('send_problem'))->toBase(), 'problems_count')
            ->tap(ClientStatus::select(...))
            ->when(trim($this->q) !== '', fn ($query) => $query->whereAny(['name', 'email', 'shop_name'], 'ilike', $words))
            ->latest('id')
            ->paginate(20);

        return view('livewire.admin.clients', ['clients' => $clients])->title(__('admin.clients.title'));
    }
}
