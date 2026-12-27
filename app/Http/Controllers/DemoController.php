<?php

namespace App\Http\Controllers;

use App\Couriers\Couriers;
use App\Couriers\Demo\DemoCompany;
use App\Enums\ConnectionKind;
use App\Enums\CourierFeature;
use App\Enums\OrderStatus;
use App\Jobs\SendDemoUpdate;
use App\Models\Connection;
use App\Models\DemoParcel;
use App\Models\Order;
use App\Models\Parcel;
use App\Services\OrderFlow;
use App\Stores\SimulatedStore;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Plays the customer and the delivery company for fake orders. The routes answer 404 when the page is off. */
class DemoController
{
    public function show(Couriers $couriers): View
    {
        $demo = DemoParcel::latest('id')->limit(20)->get();
        $parcels = Parcel::with(['order', 'updates'])->whereIn('tracking_number', $demo->pluck('tracking_number'))->get()->keyBy('tracking_number');

        return view('pages.demo', [
            'store' => Connection::ofKind(ConnectionKind::Ellectroma),
            'orders' => Order::where('is_test', true)->whereNotNull('connection_id')->whereNotIn('id', $parcels->pluck('order_id'))
                ->whereIn('status', [OrderStatus::Received, OrderStatus::AwaitingReply, OrderStatus::ToCall, OrderStatus::Confirmed])->latest('id')->limit(5)->get(),
            // A parcel whose creation got no answer is not linked to its order yet.
            'parcels' => $demo->map(fn (DemoParcel $parcel) => [
                'demo' => $parcel, 'parcel' => $parcels->get($parcel->tracking_number), 'next' => $this->company($couriers, $parcel)?->next($parcel->word) ?? [],
                'asked' => ! $this->company($couriers, $parcel)?->supports(CourierFeature::Updates),
            ]),
        ]);
    }

    public function order(OrderFlow $flow, SimulatedStore $store): RedirectResponse
    {
        $connection = Connection::ofKind(ConnectionKind::Ellectroma) ?? abort(404);
        $order = $flow->receive($store->readOrder(), $connection->id);

        return redirect()->route('demo')->with('success', __('demo.ordered', ['number' => $order->number]));
    }

    public function confirm(int $order, OrderFlow $flow): RedirectResponse
    {
        // Never answers in the place of a real customer.
        $flow->customerReplied(Order::where('is_test', true)->findOrFail($order), true);

        return redirect()->route('demo');
    }

    public function move(Request $request, int $parcel, Couriers $couriers): RedirectResponse
    {
        $parcel = DemoParcel::findOrFail($parcel);
        $company = $this->company($couriers, $parcel);
        $word = (string) $request->input('word');
        abort_unless(in_array($word, $company?->next($parcel->word) ?? [], true), 422);

        // Pressed twice, it moves once.
        $news = ['word' => $word, 'moves' => $parcel->moves + 1, 'moved_at' => now()->toDateTimeString()];
        $moved = DemoParcel::whereKey($parcel->id)->where('word', $parcel->word)->update($news);
        if ($moved && $company->supports(CourierFeature::Updates)) {
            SendDemoUpdate::dispatch($parcel->seller_id, $parcel->id, $news);
        }

        return redirect()->route('demo')->with('success', __($company->supports(CourierFeature::Updates) ? 'demo.sent' : 'demo.asked', ['company' => $parcel->company, 'word' => $word]));
    }

    private function company(Couriers $couriers, DemoParcel $parcel): ?DemoCompany
    {
        return collect($couriers->all())->first(fn ($company) => $company instanceof DemoCompany && $company->name() === $parcel->company);
    }
}
