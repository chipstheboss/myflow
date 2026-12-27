<?php

namespace App\Jobs;

use App\Automations\Engine;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Waits in the queue for the time chosen by the seller, then looks whether the customer has answered. */
class CheckNoAnswer implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = AdvanceRun::BACKOFF;

    public function __construct(public int $sellerId, public int $orderId, public int $automationId) {}

    public function handle(Engine $engine, Tenant $tenant): void
    {
        $tenant->run($this->sellerId, fn () => $engine->checkNoAnswer($this->orderId, $this->automationId));
    }
}
