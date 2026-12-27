<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\OrderFlow;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunAutomations implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $sellerId, public int $orderId, public string $event) {}

    public function handle(OrderFlow $flow, Tenant $tenant): void
    {
        $tenant->run($this->sellerId, function () use ($flow) {
            if ($order = Order::find($this->orderId)) {
                $flow->runAutomations($order, $this->event);
            }
        });
    }
}
