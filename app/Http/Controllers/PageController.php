<?php

namespace App\Http\Controllers;

use App\Enums\ConnectionState;
use App\Models\Alert;
use App\Models\Connection;
use App\Models\CourierCity;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderStep;
use App\Reports\Figures;
use App\Reports\ToDo;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

/** The simple pages of the menu. Every model used here only finds the logged-in seller's data. */
class PageController
{
    public function home(Request $request): View
    {
        $orders = Order::fromStore()->withLastAction()->latest('created_at')->latest('id')->limit(5)->get();

        return view('pages.home', [
            ...$this->figures($request),
            'now' => Figures::now(),
            'seller' => $request->user(),
            'whatsapp' => $this->whatsapp(),
            'problems' => ToDo::connections(),
            'todo' => ToDo::groups(),
            'orders' => $orders,
            // The menu leads to all of them: they are spelled out only for someone who is starting.
            'functions' => $orders->isEmpty() ? $this->functions() : [],
        ]);
    }

    public function results(Request $request): View
    {
        $figures = $this->figures($request);

        return view('pages.results', [...$figures, 'results' => $figures['figures'] === null ? [] : $this->byKind($figures['figures'])]);
    }

    /** @return array<string, mixed> what both pages of figures show */
    private function figures(Request $request): array
    {
        $period = $request->query('periode');
        $period = is_string($period) && array_key_exists($period, Figures::PERIODS) ? $period : '30';
        $figures = Figures::none() ? null : new Figures($period);
        $cash = $figures === null ? null : Figures::cash();

        return [
            'period' => $period,
            'figures' => $figures,
            'totals' => $figures?->totals(),
            'cash' => $cash,
            'cashTotal' => __('orders.amount', ['total' => number_format((float) $cash?->total, 2, ',', "\u{a0}")]),
            'percent' => $this->percent(...),
        ];
    }

    /**
     * Do messages really leave? Simulated ones do not count.
     *
     * @return array{state: string, last: ?CarbonInterface}
     */
    private function whatsapp(): array
    {
        $connection = Connection::whatsapp();
        $last = $connection?->live_since === null ? null : Message::where('status', 'sent')->where('updated_at', '>=', $connection->live_since)
            ->whereRelation('order', fn ($query) => $query->fromStore()->where('is_test', false))->max('updated_at');

        return ['last' => $last === null ? null : Date::parse($last), 'state' => match (true) {
            ! $connection?->hasAccess() => 'none',
            $connection->state() === ConnectionState::Problem => 'problem',
            $connection->live_since === null => 'unfinished',
            $last === null => 'live_none',
            default => 'live',
        }];
    }

    /**
     * Everything a seller can do, even before the setup. The words are in pages.home.functions.
     *
     * @return array<string, array<string, array{string, string}>> for each group, an icon and an address
     */
    private function functions(): array
    {
        $file = Connection::fileStore();

        return [
            'orders' => [
                'follow' => ['route', route('orders')],
                'add' => ['box', route('orders.new')],
                ...($file ? ['file' => ['inbox', route('stores.file', $file->id)]] : []),
                'store' => ['home', route('settings.stores')],
            ],
            'customers' => [
                'automations' => ['automation', route('automations')],
                'new_automation' => ['check', route('automations.new')],
                'messages' => ['message', route('messages')],
                'whatsapp' => ['phone', route('settings.whatsapp')],
            ],
            'delivery' => [
                'courier' => ['truck', route('settings.connect')],
                'choice' => ['return', route('settings.couriers')],
                'cities' => ['pin', route('settings.cities')],
            ],
            'account' => [
                'settings' => ['settings', route('settings')],
                ...(config('couriers.demo_page') ? ['demo' => ['clock', route('demo')]] : []),
            ],
        ];
    }

    private function percent(int $part, int $total): ?string
    {
        $rate = Figures::rate($part, $total);

        return $rate === null ? null : __('figures.percent', ['value' => $rate]);
    }

    /** @return array<string, list<array{string, array<string, ?string>}>> */
    private function byKind(Figures $figures): array
    {
        $words = __('figures.columns');
        $ends = fn (object $row) => [$words['delivery'] => $this->percent($row->delivered, $row->finished), $words['return'] => $this->percent($row->returned, $row->finished)];
        $sales = fn (object $row) => [$row->name, [$words['orders'] => $row->received, $words['confirmation'] => $this->percent($row->confirmed, $row->received), ...$ends($row)]];

        return [
            'company' => $figures->byCompany()->map(fn ($row) => [$row->name, [$words['parcels'] => $row->parcels, ...$ends($row), $words['time'] => $row->time]])->all(),
            'city' => $figures->byCity()->map($sales)->all(),
            'product' => $figures->byProduct()->map($sales)->all(),
            'automation' => $figures->byAutomation()->map(fn ($row) => [$row['name'], [
                $words['handled'] => $row['orders'], $words['confirmed'] => $row['confirmed'], $words['failed'] => $row['failed'],
            ]])->all(),
        ];
    }

    public function alertDone(int $alert): RedirectResponse
    {
        Alert::findOrFail($alert)->update(['done_at' => now()]);

        return redirect()->route('home');
    }

    public function messages(): View
    {
        return view('pages.messages', ['messages' => OrderStep::with('order')->whereNotNull('text')->latest('id')->limit(50)->get()]);
    }

    public function settings(Request $request): View
    {
        return view('pages.settings', ['seller' => $request->user()]);
    }

    public function connections(): View
    {
        // The website and the delivery companies are in Livewire\ConnectKeys.
        return view('pages.connections', [
            'whatsapp' => Connection::whatsapp(),
            'unknownCities' => CourierCity::whereIn('company', array_keys(Connection::couriersWithCities()))->whereNull('courier_city_id')->count(),
        ]);
    }
}
