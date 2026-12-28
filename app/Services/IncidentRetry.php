<?php

namespace App\Services;

use App\Automations\Engine;
use App\Enums\ConnectionKind;
use App\Enums\IncidentType;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\RunStatus;
use App\Jobs\AskParcel;
use App\Jobs\CheckCourier;
use App\Models\AdminAction;
use App\Models\Connection;
use App\Models\Incident;
use App\Models\Message;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\StatusNotice;
use App\Support\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** What the admin may do about a problem. Messages and parcels go through Engine::retry, which never sends one twice. */
class IncidentRetry
{
    /** After this, a check that never answered may be asked again. */
    private const BUSY_MINUTES = 2;

    public function __construct(private Engine $engine, private Tenant $tenant, private StoreOutbox $outbox) {}

    /** @return string what the page says: a key of admin.errors.news */
    public function retry(int $incidentId): string
    {
        $found = Incident::everywhere()->findOrFail($incidentId);

        return $this->tenant->run($found->seller_id, fn () => DB::transaction(function () use ($found) {
            // Always the order first, like the engine. Pressed twice, the second one waits here, then sees the first.
            $order = $found->order_id === null ? null : Order::whereKey($found->order_id)->lockForUpdate()->first();
            $connection = $found->connection_id === null ? null : Connection::lockForUpdate()->find($found->connection_id);
            $incident = Incident::lockForUpdate()->findOrFail($found->id);

            if ($refusal = $this->refusal($incident, $order, $connection)) {
                return $refusal;
            }
            if (! $this->start($incident, $order, $connection)) {
                return 'moved';
            }
            $incident->forceFill(['retried_at' => now()])->save();
            AdminAction::record('retry', $incident->seller_id, $incident->id);

            return 'retried';
        }));
    }

    public function resolve(int $incidentId): string
    {
        $found = Incident::everywhere()->findOrFail($incidentId);

        return DB::transaction(function () use ($found) {
            $resolved = Incident::everywhere()->whereKey($found->id)->open()->update(['resolved_at' => now(), 'resolved_by' => Auth::guard('admin')->id()]);
            $resolved && AdminAction::record('resolve', $found->seller_id, $found->id);

            return $resolved ? 'resolved' : 'already_resolved';
        });
    }

    /** A new try is already on its way, whoever asked for it. */
    public function busy(Incident $incident): bool
    {
        if ($incident->resolved_at !== null || $incident->reason === 'uncertain' && $incident->type === IncidentType::Message) {
            return false;
        }
        if ($incident->run !== null) {
            return in_array($incident->run->status, [RunStatus::Running, RunStatus::Waiting, RunStatus::Retrying], true);
        }

        return $incident->retried_at !== null && $incident->retried_at->gt(now()->subMinutes(self::BUSY_MINUTES));
    }

    /** Whether to show the button. Give it an incident with its order, source, run and version. */
    public function offers(Incident $incident): bool
    {
        return $this->busy($incident) || $this->tenant->run($incident->seller_id, fn () => $this->refusal($incident, $incident->order, $incident->source)) === null;
    }

    private function refusal(Incident $incident, ?Order $order, ?Connection $connection): ?string
    {
        if ($incident->resolved_at !== null) {
            return 'already_resolved';
        }
        if ($order?->status === OrderStatus::Cancelled) {
            return 'cancelled';
        }
        if ($this->busy($incident)) {
            return 'busy';
        }

        return match ($incident->type) {
            IncidentType::Message => $this->messageRefusal($incident, $order),
            IncidentType::Parcel => $incident->run !== null && $this->engine->canRetry($order, $incident->run)
                && ! ($incident->run->reason === 'uncertain' && $this->engine->sellerMustCheck($order)) ? null : 'impossible',
            IncidentType::Connection => $connection?->kind === ConnectionKind::Courier && $connection->hasAccess() ? null : 'impossible',
            IncidentType::DeliveryStatus => in_array($incident->reason, ['no_news', 'status_silent', 'status_refused'], true) && $connection?->hasAccess() ? null : 'impossible',
            // It was refused, so nothing of it was kept.
            IncidentType::Order => 'impossible',
        };
    }

    private function messageRefusal(Incident $incident, ?Order $order): ?string
    {
        $run = $incident->run;
        if ($run === null || $order === null) {
            return 'impossible';
        }
        // A "thank you" is only sent once delivered: that one still makes sense.
        if (in_array($order->status, [OrderStatus::Delivered, OrderStatus::Returned], true) && ! in_array($run->startedBy(), [OrderEventType::Delivered, OrderEventType::ParcelReturned], true)) {
            return 'delivered';
        }
        if ($incident->reason === 'uncertain') {
            return 'maybe_sent';
        }
        if ($run->status !== RunStatus::Failed || ! $this->engine->canRetry($order, $run)) {
            return 'impossible';
        }

        return Message::where(['run_id' => $run->id, 'position' => $run->position])->whereIn('status', ['sent', 'sending', 'uncertain'])->exists() ? 'maybe_sent' : null;
    }

    private function start(Incident $incident, ?Order $order, ?Connection $connection): bool
    {
        switch (true) {
            case $incident->run_id !== null:
                return $this->engine->retry($order, $incident->run_id);
            case $incident->type === IncidentType::Connection:
                CheckCourier::dispatch($incident->seller_id, $connection->id, true)->afterCommit();

                return true;
            case $incident->reason === 'no_news':
                $parcel = Parcel::find($incident->parcel_id);
                if ($parcel?->status !== 'created' || ! $connection->usable() || $connection->paused_until?->isFuture()) {
                    return false;
                }
                AskParcel::dispatch($incident->seller_id, $parcel->id)->afterCommit();

                return true;
            default:
                if (! StatusNotice::where('connection_id', $connection->id)->where(fn ($query) => $query->where('state', 'waiting')
                    ->orWhere(fn ($query) => $query->where('state', 'failed')->where('created_at', '>', now()->subWeek())))->exists()) {
                    return false;
                }
                $connection->resume();
                DB::afterCommit(fn () => $this->tenant->run($incident->seller_id, fn () => $this->outbox->sendAgain($connection)));

                return true;
        }
    }
}
