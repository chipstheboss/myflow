<?php

namespace App\Console\Commands;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\RunStatus;
use App\Jobs\AdvanceRun;
use App\Jobs\CheckNoAnswer;
use App\Jobs\HandleOrderEvent;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Jobs normally do everything. This queues again what a lost Redis or a stopped worker left behind. */
class RecoverAutomations extends Command
{
    protected $signature = 'automations:recover';

    protected $description = 'Queue again the automation work that should already have happened';

    public function handle(Tenant $tenant): void
    {
        // Touching each one leaves it alone for five minutes, so a stopped worker does not find a pile of copies.
        $late = now()->subMinutes(5);

        OrderEvent::withoutGlobalScope('seller')->whereNull('processed_at')->where('updated_at', '<', $late)
            ->eachById(function (OrderEvent $event) {
                $event->touch();
                HandleOrderEvent::dispatch($event->seller_id, $event->id);
            });

        AutomationRun::withoutGlobalScope('seller')->where('updated_at', '<', $late)
            ->where(fn ($query) => $query->where('status', RunStatus::Running)
                ->orWhere(fn ($query) => $query->whereIn('status', [RunStatus::Waiting, RunStatus::Retrying])->where('resume_at', '<', now()->subMinute())))
            ->eachById(function (AutomationRun $run) {
                $run->touch();
                AdvanceRun::dispatch($run->seller_id, $run->id);
            });

        foreach (Automation::withoutGlobalScope('seller')->where('active', true)->get() as $automation) {
            $tenant->run($automation->seller_id, function () use ($automation) {
                $definition = $automation->load('version')->definition();
                if ($definition->event() !== OrderEventType::NoAnswer) {
                    return;
                }
                Order::whereNotNull('connection_id')->where('status', OrderStatus::AwaitingReply)
                    ->whereBetween('asked_at', [$automation->activated_at, now()->subMinutes($definition->noAnswerAfter() + 2)])
                    ->whereNotExists(fn ($query) => $query->from('order_events')->whereColumn('order_events.order_id', 'orders.id')
                        ->where('key', OrderEventType::NoAnswer->value.":{$automation->id}"))
                    ->each(fn (Order $order) => CheckNoAnswer::dispatch($order->seller_id, $order->id, $automation->id));
            });
        }
    }
}
