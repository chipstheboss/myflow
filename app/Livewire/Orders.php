<?php

namespace App\Livewire;

use App\Couriers\Couriers;
use App\Enums\OrderStatus;
use App\Enums\StoreMode;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Parcel;
use App\Services\OrderFlow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The main screen: every order and where it is. The filters are in the address, so other pages can link to them. */
#[Layout('components.layout', ['nav' => true, 'wide' => true])]
class Orders extends Component
{
    use WithPagination;

    public const PER_PAGE = 20;

    private const FILTERS = ['du', 'au', 'statut', 'boutique', 'ville', 'livreur', 'argent'];

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $du = '';

    #[Url(except: '')]
    public string $au = '';

    #[Url(except: '')]
    public string $statut = '';

    #[Url(except: '')]
    public string $ville = '';

    #[Url(except: '')]
    public string $livreur = '';

    #[Url(except: '')]
    public string $boutique = '';

    /** "a-recevoir" or "recu" */
    #[Url(except: '')]
    public string $argent = '';

    public string $news = '';

    public function updated(): void
    {
        $this->news = '';
        $this->resetPage();
    }

    public function clear(): void
    {
        $this->reset('q', 'news', ...self::FILTERS);
        $this->resetPage();
    }

    public function paid(int $id, OrderFlow $flow): void
    {
        $order = Order::fromStore()->findOrFail($id);
        if ($flow->markPaid($order, true)) {
            $this->news = __('tracking.paid', ['number' => $order->number]);
        }
    }

    public function render()
    {
        $orders = $this->filtered()->with('parcel')->latest('created_at')->latest('id')->paginate(self::PER_PAGE);
        // The last order of the last page has just left the list.
        if ($orders->isEmpty() && $orders->currentPage() > 1) {
            $this->setPage($orders->lastPage());
            $orders = $this->filtered()->with('parcel')->latest('created_at')->latest('id')->paginate(self::PER_PAGE);
        }
        $couriers = app(Couriers::class);
        $active = count(array_filter(self::FILTERS, fn ($filter) => $this->$filter !== ''));

        return view('livewire.orders', [
            'orders' => $orders,
            'active' => $active,
            'empty' => $orders->isEmpty() && $active === 0 && trim($this->q) === '',
            'store' => Connection::mainStore(),
            'file' => Connection::stores()->first(fn (Connection $store) => $store->hasAccess() && $store->store()->mode() === StoreMode::File),
            'stores' => Connection::stores()->mapWithKeys(fn (Connection $store) => [$store->id => $store->name()])->all(),
            'companies' => Parcel::whereRelation('order', fn ($query) => $query->fromStore())->distinct()->orderBy('company')->pluck('company')
                ->mapWithKeys(fn ($code) => [$code => $couriers->find($code)?->name() ?? $code])->all(),
            'cities' => Order::fromStore()->where('city_key', '!=', '')->groupBy('city_key')->selectRaw('city_key, mode() WITHIN GROUP (ORDER BY city) AS name')
                ->orderBy('name')->toBase()->pluck('name', 'city_key')->all(),
            'statuses' => collect(OrderStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all(),
        ])->title(__('pages.orders.title'));
    }

    private function filtered(): Builder
    {
        return Order::fromStore()
            ->when(trim($this->q) !== '', fn ($query) => $query->matching(trim($this->q)))
            ->when($this->day($this->du), fn ($query, $day) => $query->where('created_at', '>=', $day->utc()))
            ->when($this->day($this->au), fn ($query, $day) => $query->where('created_at', '<', $day->addDay()->utc()))
            ->when($this->statut !== '', fn ($query) => $query->where('status', OrderStatus::tryFrom($this->statut)?->value ?? ''))
            ->when($this->boutique !== '', fn ($query) => $query->where('connection_id', ctype_digit($this->boutique) ? substr($this->boutique, 0, 18) : 0))
            ->when($this->ville !== '', fn ($query) => $query->where('city_key', $this->ville))
            ->when($this->livreur !== '', fn ($query) => $query->whereRelation('parcel', 'company', $this->livreur))
            // Money is only due for a delivered order.
            ->when($this->argent !== '', fn ($query) => $query->cash()->where('status', OrderStatus::Delivered)->whereNull('paid_at', not: $this->argent === 'recu'));
    }

    /** Midnight in Morocco. Something unreadable in the address is ignored. */
    private function day(string $day): ?CarbonImmutable
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $day, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? CarbonImmutable::parse($day, config('myflow.timezone')) : null;
    }
}
