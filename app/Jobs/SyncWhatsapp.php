<?php

namespace App\Jobs;

use App\Exceptions\WhatsappRefused;
use App\Exceptions\WrongAccess;
use App\Messaging\WhatsappTemplates;
use App\Models\Connection;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Gives Meta the seller's texts and reads its decisions. If it fails, whatsapp:sync asks again five minutes later. */
class SyncWhatsapp implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $sellerId) {}

    public function handle(Tenant $tenant, WhatsappTemplates $templates): void
    {
        $tenant->run($this->sellerId, function () use ($templates) {
            $connection = Connection::whatsapp();
            if (! $connection?->usable()) {
                return;
            }
            // One at a time: two would give the same text twice. The later one misses nothing for long.
            $lock = Cache::lock("whatsapp-{$connection->id}", 70);
            if (! $lock->get()) {
                return;
            }
            try {
                $templates->sync($connection);
            } catch (Throwable $e) {
                Log::warning('WhatsApp templates not read', ['connection' => $connection->id, 'error' => $e::class]);
                $e instanceof WrongAccess && $connection->failed('wa_rejected');
                $e instanceof WhatsappRefused && $e->problem !== 'template' && $connection->failed($e->problem);
            } finally {
                $lock->release();
            }
        });
    }
}
