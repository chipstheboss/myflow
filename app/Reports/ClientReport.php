<?php

namespace App\Reports;

use App\Enums\ConnectionKind;
use App\Enums\ConnectionState;
use App\Enums\IncidentType;
use App\Enums\RunStatus;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Incident;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderStep;
use App\Models\Parcel;
use App\Models\StatusNotice;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/** One client, for the admin. Call it for that seller, with Tenant::run. Nothing is guessed: a missing value is null. */
final class ClientReport
{
    private const RECENT = 20;

    /** @return list<array{kind: string, name: ?string, state: string, simulated: bool, last: ?CarbonInterface, error: ?Incident}> */
    public function connections(): array
    {
        $all = Connection::whereIn('kind', [ConnectionKind::Store, ConnectionKind::Courier])->oldest('id')->get()->filter(fn (Connection $one) => $one->hasAccess() && $one->name() !== '');
        $errors = Incident::visible()->whereIn('connection_id', $all->modelKeys())->with('source')->latest('last_at')->latest('id')->get()->unique('connection_id')->keyBy('connection_id');
        $latest = fn (string $model, string $column, ?string $state = null) => $model::whereIn('connection_id', $all->modelKeys())
            ->when($state, fn ($query) => $query->where($model === Parcel::class ? 'status' : 'state', $state))
            ->groupBy('connection_id')->selectRaw("connection_id, max($column) AS last")->toBase()->pluck('last', 'connection_id');
        $dates = [$latest(Order::class, 'created_at'), $latest(StatusNotice::class, 'updated_at', 'sent'), $latest(Parcel::class, 'news_at'), $latest(Parcel::class, 'created_at', 'created')];

        $rows = ['store' => [], 'courier' => []];
        foreach ($all as $one) {
            $rows[$one->kind->value][] = [
                'kind' => $one->kind->value, 'name' => $one->name(), 'state' => $one->state()->value, 'simulated' => $one->simulated,
                'last' => collect($dates)->map(fn (Collection $of) => $of->get($one->id))->filter()->map(fn ($at) => Date::parse($at))->push($one->verified_at)->filter()->max(),
                'error' => $errors->get($one->id),
            ];
        }
        $none = fn (string $kind) => [['kind' => $kind, 'name' => null, 'state' => ConnectionState::None->value, 'simulated' => false, 'last' => null, 'error' => null]];

        return [...($rows['store'] ?: $none('store')), $this->whatsapp(), ...($rows['courier'] ?: $none('courier'))];
    }

    /** Their own number, or simulated messages until they connect it. */
    private function whatsapp(): array
    {
        $connection = Connection::whatsapp();
        $live = $connection?->live_since !== null;
        $last = Message::where('status', 'sent')->whereRelation('order', fn ($query) => $query->fromStore())->max('updated_at');

        return [
            'kind' => 'whatsapp', 'name' => null, 'state' => $live ? $connection->state()->value : 'simulated', 'simulated' => ! $live,
            'last' => $last === null ? null : Date::parse($last), 'error' => Incident::where('type', IncidentType::Message)->latest('last_at')->latest('id')->first(),
        ];
    }

    /** Fake orders are never counted. */
    public function activity(): object
    {
        $midnight = now(config('myflow.timezone'))->startOfDay()->utc();
        $real = fn () => Order::fromStore()->where('is_test', false);
        $week = (new Figures('7'))->totals();
        // Never confirmed as sent, during the same seven days.
        $failed = Message::whereRelation('order', fn ($query) => $query->fromStore()->where('is_test', false))->where('created_at', '>=', $midnight->copy()->subDays(6))
            ->where(fn ($query) => $query->whereIn('status', ['uncertain', 'dropped', 'failed'])->orWhere(fn ($query) => $query->where('status', 'retry')
                ->whereIn('run_id', AutomationRun::where('status', RunStatus::Failed)->select('id'))))
            ->selectRaw("count(*) AS total, count(*) FILTER (WHERE status = 'uncertain') AS uncertain")->toBase()->first();
        $last = $real()->max('created_at');

        return (object) [
            'today' => $real()->where('created_at', '>=', $midnight)->count(), 'week' => $week->received, 'confirmed' => $week->confirmed,
            'rate' => Figures::rate($week->confirmed, $week->received), 'failed' => $failed->total, 'uncertain' => $failed->uncertain,
            'last' => $last === null ? null : Date::parse($last),
        ];
    }

    /** Never the phone nor the address: the admin does not need them. */
    public function orders(): Collection
    {
        return Order::fromStore()->select(['id', 'number', 'is_test', 'customer_name', 'city', 'total', 'currency', 'status', 'created_at'])
            ->latest('created_at')->latest('id')->limit(self::RECENT)->get();
    }

    /** @return Collection<int, array<string, mixed>> without their texts, which name the customer */
    public function messages(): Collection
    {
        $messages = Message::whereRelation('order', fn ($query) => $query->fromStore())->with('order:id,number,is_test')->latest('id')->limit(self::RECENT)->get();
        $runs = AutomationRun::with('version')->whereIn('id', $messages->pluck('run_id'))->get()->keyBy('id');
        $errors = Incident::where('type', IncidentType::Message)->whereIn('run_id', $runs->keys())->oldest('id')->get()->keyBy('key');
        // Said by the history: the message itself does not know.
        $simulated = OrderStep::whereIn('order_id', $messages->pluck('order_id'))->where('simulated', true)->whereNotNull('text')->get(['order_id', 'text'])
            ->map(fn (OrderStep $step) => "{$step->order_id}:".hash('sha256', $step->text))->flip();

        return $messages->map(function (Message $message) use ($runs, $errors, $simulated) {
            $run = $runs->get($message->run_id);
            $error = $errors->get("message:{$message->run_id}:{$message->position}");
            $status = $message->status === 'retry' && $run?->status === RunStatus::Failed ? 'failed' : $message->status;

            return [
                'id' => $message->id, 'at' => $message->created_at, 'number' => $message->order->number, 'status' => $status,
                'type' => ($run?->definition()->steps()[$message->position]['do'] ?? null) === 'ask' ? 'ask' : 'info',
                'simulated' => $message->order->is_test || $simulated->has("{$message->order_id}:".hash('sha256', $message->text)),
                // Null once sent. False when it failed and nobody wrote down why.
                'reason' => in_array($status, ['sent', 'sending'], true) ? null : ($error === null || $error->reason === 'unknown' ? false : $error->words()[0]),
            ];
        });
    }
}
