<?php

namespace App\Livewire\Admin;

use App\Models\Seller;
use App\Reports\ClientReport;
use App\Reports\ClientStatus;
use App\Support\Tenant;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One client. The only admin page with a customer's name and city, never their phone, address or messages. */
#[Layout('components.layout', ['nav' => 'admin', 'wide' => true])]
class Client extends Component
{
    use BlocksClients, HandlesErrors;

    private const ERRORS = 10;

    #[Locked]
    public int $clientId;

    public function boot(): void
    {
        abort_unless(Auth::guard('admin')->check(), 403);
    }

    public function mount(int $client): void
    {
        $this->clientId = Seller::findOrFail($client)->id;
    }

    public function render(Tenant $tenant, ClientReport $report)
    {
        $client = Seller::query()->select('sellers.*')->tap(ClientStatus::select(...))->findOrFail($this->clientId);
        $errors = $this->errors()->where('seller_id', $client->id)->open();
        $total = (clone $errors)->count();
        $errors = $errors->limit(self::ERRORS)->get();

        return view('livewire.admin.client', [
            'client' => $client, 'status' => ClientStatus::of($client), 'incidents' => $errors, 'total' => $total, 'choices' => $this->choices($errors),
            ...$tenant->run($client->id, fn () => [
                'connections' => $report->connections(), 'activity' => $report->activity(), 'orders' => $report->orders(), 'messages' => $report->messages(),
            ]),
        ])->title($client->shop_name ?: __('admin.clients.no_shop'));
    }
}
