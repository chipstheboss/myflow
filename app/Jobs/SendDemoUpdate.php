<?php

namespace App\Jobs;

use App\Couriers\Companies\DemoA;
use App\Models\DemoParcel;
use App\Models\Parcel;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/** Plays the part of "Livreur Démo A": a real signed request, sent to the same address as a real company would use. */
class SendDemoUpdate implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [5, 30, 120];

    /** @param array{word: string, moves: int, moved_at: string} $news as it was when the parcel moved, which may since have moved again */
    public function __construct(public int $sellerId, public int $demoParcelId, public array $news) {}

    public function handle(Tenant $tenant): void
    {
        $tenant->run($this->sellerId, function () {
            $demo = DemoParcel::findOrFail($this->demoParcelId)->fill($this->news);
            $parcel = Parcel::with('connection')->where('reference', $demo->reference)->first();
            if ($demo->updates_to === null || ! $parcel?->connection?->hasAccess()) {
                return;
            }
            $update = DemoA::update($parcel->connection->credentials['key'], $demo);
            Http::withHeaders($update['headers'])->withBody($update['body'], 'application/json')->timeout(10)
                ->post(config('couriers.demo_address').parse_url($demo->updates_to, PHP_URL_PATH))->throw();
        });
    }
}
