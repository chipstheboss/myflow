<?php

namespace App\Jobs;

use App\Automations\Engine;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Continue a run from where it is. Safe to run late, twice, or after a restart. */
class AdvanceRun implements ShouldQueue
{
    use Queueable;

    /** Seconds before each new try: about 2 hours 45 minutes in all. */
    public const BACKOFF = [30, 120, 600, 1800, 7200];

    public int $tries = 6;

    // Shorter than the time the engine keeps a run reserved.
    public int $timeout = 60;

    public function __construct(public int $sellerId, public int $runId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return self::BACKOFF;
    }

    public function handle(Engine $engine, Tenant $tenant): void
    {
        $tenant->run($this->sellerId, fn () => $engine->advance($this->runId));
    }

    public function failed(): void
    {
        app(Tenant::class)->run($this->sellerId, fn () => app(Engine::class)->gaveUp($this->runId));
    }
}
