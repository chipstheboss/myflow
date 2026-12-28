<?php

namespace App\Jobs;

use App\Automations\Engine;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotDelivered;
use App\Exceptions\RateLimited;
use App\Exceptions\WhatsappRefused;
use App\Exceptions\WrongAccess;
use App\Messaging\WhatsappApi;
use App\Models\Connection;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Checks what the seller copied from Meta, and prepares their number. Runs only when they ask. */
class CheckWhatsapp implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Longer than the four requests together.
    public int $timeout = 85;

    public function __construct(public int $sellerId, public int $connectionId) {}

    public function handle(Tenant $tenant, Engine $engine): void
    {
        $tenant->run($this->sellerId, function () use ($engine) {
            $connection = Connection::whatsapp();
            if ($connection?->id !== $this->connectionId || ! $connection->hasAccess()) {
                return;
            }
            try {
                $problem = $this->prepare(new WhatsappApi($connection->credentials), $connection->credentials['pin'] ?? '');
            } catch (Throwable $e) {
                Log::warning('WhatsApp check failed', ['connection' => $connection->id, 'error' => $e::class]);
                $problem = match (true) {
                    $e instanceof WrongAccess => 'wa_rejected',
                    $e instanceof RateLimited => 'busy',
                    $e instanceof WhatsappRefused && $e->problem !== 'template' => $e->problem,
                    $e instanceof NotDelivered => 'wa_number',
                    $e instanceof NoAnswer => 'unavailable',
                    default => 'unavailable',
                };
            }
            if ($problem !== null) {
                $connection->failed($problem);

                return;
            }
            if ($connection->succeeded()) {
                $connection->goLive();
                SyncWhatsapp::dispatch($this->sellerId);
                $engine->resumeBlocked();
            }
        });
    }

    private function prepare(WhatsappApi $api, string $pin): ?string
    {
        if (! $api->ownsNumber()) {
            return 'wa_number';
        }
        if (! $api->number()['connected']) {
            if ($pin === '') {
                return 'wa_pin';
            }
            try {
                $api->register($pin);
            } catch (WrongAccess|RateLimited|WhatsappRefused $e) {
                throw $e;
            } catch (NotDelivered) {
                return 'wa_pin';
            }
        }
        $api->subscribe();

        return null;
    }
}
