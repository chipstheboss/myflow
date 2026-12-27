<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Automation;
use App\Models\Order;
use App\Services\OrderFlow;
use App\Support\Tenant;
use Illuminate\Console\Command;

class FindUnansweredOrders extends Command
{
    protected $signature = 'orders:no-reply';

    protected $description = 'Continue the automations of orders whose customer has not replied';

    public function handle(OrderFlow $flow, Tenant $tenant): void
    {
        $automations = Automation::withoutGlobalScope('seller')->where('active', true)->get()
            ->filter(fn (Automation $automation) => $automation->actionsFor('no_reply') !== []);

        foreach ($automations as $automation) {
            $tenant->run($automation->seller_id, fn () => Order::whereNotNull('connection_id')
                ->where('status', OrderStatus::AwaitingReply)
                ->where('status_changed_at', '<=', now()->subHours(config('myflow.no_reply_hours')))
                ->each(fn (Order $order) => $flow->announce($order, 'no_reply')));
        }
    }
}
