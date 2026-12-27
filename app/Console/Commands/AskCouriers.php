<?php

namespace App\Console\Commands;

use App\Couriers\Couriers;
use App\Jobs\AskParcel;
use App\Jobs\CheckCourier;
use App\Models\Connection;
use App\Models\Parcel;
use App\Services\ParcelTracker;
use App\Support\Tenant;
use Illuminate\Console\Command;

class AskCouriers extends Command
{
    protected $signature = 'couriers:ask {--check : Check the access details and read the cities again}';

    protected $description = 'Ask the companies that do not send their news where the parcels are';

    public function handle(Tenant $tenant, ParcelTracker $tracker): void
    {
        $connections = Connection::withoutGlobalScope('seller')->whereIn('company', Couriers::codes())->whereNotNull('verified_at')
            ->where(fn ($query) => $query->whereNull('problem')->orWhere('problem', '!=', 'rejected'));

        if ($this->option('check')) {
            $connections->eachById(fn (Connection $connection) => CheckCourier::dispatch($connection->seller_id, $connection->id, false));

            return;
        }

        $connections->where(fn ($query) => $query->whereNull('paused_until')->orWhere('paused_until', '<=', now()));
        // At most 100 for each run, so that one minute never brings thousands of questions.
        Parcel::withoutGlobalScope('seller')->where('status', 'created')->where('ask_at', '<=', now())
            ->whereIn('connection_id', $connections->select('id'))->orderBy('ask_at')->limit(100)->get()
            ->each(fn (Parcel $parcel) => $tenant->run($parcel->seller_id, function () use ($parcel, $tracker) {
                $parcel->update(['ask_at' => $tracker->nextQuestion($parcel)]);
                AskParcel::dispatch($parcel->seller_id, $parcel->id);
            }));
    }
}
