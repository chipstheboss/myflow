<?php

namespace App\Jobs;

use App\Models\Connection;
use App\Models\StoreImport;
use App\Services\Incidents;
use App\Services\OrderFlow;
use App\Stores\IncomingOrder;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Saves the orders of a file, in several turns if there are many. Run twice, it finds the orders already there. */
class ImportFile implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    private const SECONDS = 40;

    public function __construct(public int $sellerId, public int $importId)
    {
        $this->onQueue('stores');
    }

    public function handle(Tenant $tenant, OrderFlow $flow): void
    {
        $tenant->run($this->sellerId, function () use ($flow) {
            $import = StoreImport::findOrFail($this->importId);
            if ($import->finished_at !== null) {
                return;
            }
            $started = microtime(true);
            foreach (array_slice($import->rows, $import->done) as $row) {
                if (microtime(true) - $started > self::SECONDS) {
                    self::dispatch($this->sellerId, $this->importId);

                    return;
                }
                $count = 'failed';
                try {
                    $order = $flow->receive(IncomingOrder::fromArray($row), $import->connection_id, imported: true, start: $import->start);
                    $count = $order->wasRecentlyCreated ? 'added' : null;
                } catch (Throwable $e) {
                    // One bad line must not stop the others.
                    Log::warning('Order not imported', ['import' => $import->id, 'error' => $e::class]);
                    Incidents::file(Connection::findOrFail($import->connection_id), $import->id);
                }
                StoreImport::whereKey($import->id)->update(['done' => DB::raw('done + 1')] + ($count === null ? [] : [$count => DB::raw("$count + 1")]));
            }
            StoreImport::whereKey($import->id)->update(['finished_at' => now(), 'rows' => null]);
        });
    }
}
