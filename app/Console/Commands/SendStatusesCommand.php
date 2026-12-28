<?php

namespace App\Console\Commands;

use App\Jobs\ImportFile;
use App\Jobs\SendStatuses;
use App\Models\StatusNotice;
use App\Models\StoreDelivery;
use App\Models\StoreImport;
use Illuminate\Console\Command;

class SendStatusesCommand extends Command
{
    protected $signature = 'stores:send {--clean : Forget the requests received more than 30 days ago}';

    protected $description = 'Send the statuses that should already have reached the stores, and continue the files left halfway';

    public function handle(): void
    {
        if ($this->option('clean')) {
            // Far older than a request can be to be accepted again, and the order itself is still recognised.
            StoreDelivery::withoutGlobalScope('seller')->where('created_at', '<', now()->subDays(30))->delete();

            return;
        }
        // One minute late: the normal job has had its chance.
        StatusNotice::withoutGlobalScope('seller')->where('state', 'waiting')->where('next_at', '<', now()->subMinute())
            ->select(['seller_id', 'order_id'])->distinct()->limit(100)->toBase()->get()
            ->each(fn (object $one) => SendStatuses::dispatch($one->seller_id, $one->order_id));
        // Nothing has moved for longer than one turn: its job was lost.
        StoreImport::withoutGlobalScope('seller')->whereNull('finished_at')->where('updated_at', '<', now()->subMinutes(3))->get(['id', 'seller_id'])
            ->each(function (StoreImport $import) {
                StoreImport::withoutGlobalScope('seller')->whereKey($import->id)->update(['updated_at' => now()]);
                ImportFile::dispatch($import->seller_id, $import->id);
            });
    }
}
