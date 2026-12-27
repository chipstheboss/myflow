<?php

namespace App\Jobs;

use App\Automations\Engine;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class HandleOrderEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = AdvanceRun::BACKOFF;

    public function __construct(public int $sellerId, public int $eventId) {}

    public function handle(Engine $engine, Tenant $tenant): void
    {
        $tenant->run($this->sellerId, fn () => $engine->handle($this->eventId));
    }
}
