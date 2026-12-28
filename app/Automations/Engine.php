<?php

namespace App\Automations;

use App\Couriers\Couriers;
use App\Couriers\ParcelRequest;
use App\Couriers\TestCourier;
use App\Enums\CourierFeature;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\RunStatus;
use App\Exceptions\NotDelivered;
use App\Exceptions\ParcelRefused;
use App\Exceptions\RateLimited;
use App\Exceptions\WhatsappRefused;
use App\Exceptions\WrongAccess;
use App\Jobs\AdvanceRun;
use App\Jobs\CheckNoAnswer;
use App\Jobs\HandleOrderEvent;
use App\Messaging\WhatsappTemplates;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Parcel;
use App\Services\Drivers;
use App\Services\Incidents;
use App\Services\OrderFlow;
use App\Services\OrderWriter;
use App\Services\ParcelTracker;
use App\Support\Phone;
use App\Support\Text;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs automations, one step at a time.
 *
 * Everything needed to continue is in PostgreSQL. Jobs only say "look at this run again", so a job that is
 * late, repeated or lost is harmless. Before calling an outside service, the engine saves that it is about to:
 * if it then dies, it knows the call may have happened and never repeats it.
 *
 * Locks are always taken in the same sequence: the order, then the run.
 */
class Engine
{
    /** Longer than an outside call can last, shorter than the queue's "retry_after". */
    private const BUSY_SECONDS = 80;

    public function __construct(private Drivers $drivers, private OrderWriter $writer, private Couriers $couriers) {}

    /** Say that something happened. Call it in the transaction that saves the change itself. */
    public function emit(Order $order, OrderEventType $type): void
    {
        $event = OrderEvent::createOrFirst(['order_id' => $order->id, 'key' => $type->value], ['type' => $type]);
        if ($event->wasRecentlyCreated) {
            HandleOrderEvent::dispatch($order->seller_id, $event->id)->afterCommit();
        }
    }

    /** Start the automations that wait for this event. */
    public function handle(int $eventId): void
    {
        DB::transaction(function () use ($eventId) {
            $event = OrderEvent::findOrFail($eventId);
            $order = $this->lock($event->order_id);
            if ($event->refresh()->processed_at !== null) {
                return;
            }

            foreach ($this->automationsFor($order) as $automation) {
                if ($automation->definition()->event() === $event->type) {
                    $this->start($automation, $order, $event);
                }
            }
            $event->update(['processed_at' => now()]);
        });
    }

    /** Start one "no answer" automation, if the customer really has not answered for the chosen time. */
    public function checkNoAnswer(int $orderId, int $automationId): void
    {
        DB::transaction(function () use ($orderId, $automationId) {
            $order = $this->lock($orderId);
            $automation = $this->automationsFor($order)->find($automationId);
            if ($automation === null || ! $this->noAnswerIsDue($order, $automation)) {
                return;
            }

            $event = OrderEvent::createOrFirst(
                ['order_id' => $order->id, 'key' => OrderEventType::NoAnswer->value.":{$automation->id}"],
                ['type' => OrderEventType::NoAnswer, 'processed_at' => now()],
            );
            $this->start($automation, $order, $event);
        });
    }

    /** @throws NotDelivered so that the queue tries again later */
    public function advance(int $runId): void
    {
        $orderId = AutomationRun::findOrFail($runId)->order_id;

        // Every turn finishes at least one step, so this always ends.
        for ($turn = 0; $turn <= Definition::MAX_STEPS + 2; $turn++) {
            $next = DB::transaction(function () use ($orderId, $runId) {
                $order = $this->lock($orderId);

                return $this->next($order, AutomationRun::with('version')->lockForUpdate()->findOrFail($runId));
            });
            if ($next === false) {
                return;
            }
            if ($next instanceof Closure) {
                // Outside the transaction: a slow service must not block the order.
                $next();
            }
        }
    }

    /** Called when the customer or the seller has reacted. Reminders stop, and runs waiting for a yes continue once it is decided. */
    public function settle(Order $order, ?AutomationRun $except = null): void
    {
        $runs = AutomationRun::with('version')->where('order_id', $order->id)->whereIn('status', RunStatus::open())->lockForUpdate()->get();

        foreach ($runs as $run) {
            if ($run->is($except)) {
                continue;
            }
            if ($reason = $this->reasonToStop($order, $run)) {
                $this->stop($run, $reason);
            } elseif ($run->status === RunStatus::AwaitingAnswer && $order->answered_at !== null) {
                $run->update(['status' => RunStatus::Running]);
                $this->queue($run);
            }
        }
    }

    /** The seller connected a company, corrected a key or recognised a city: every waiting order looks again, or only this one. */
    public function resumeBlocked(?Order $only = null): void
    {
        foreach (AutomationRun::where('status', RunStatus::Blocked)->when($only, fn ($query) => $query->where('order_id', $only->id))->get() as $run) {
            if (AutomationRun::whereKey($run->id)->where('status', RunStatus::Blocked)->update(['status' => RunStatus::Running])) {
                $this->queue($run);
            }
        }
    }

    /** After the last try. The job stays in "failed_jobs", and retrying it continues the run. */
    public function gaveUp(int $runId): void
    {
        DB::transaction(function () use ($runId) {
            $run = AutomationRun::findOrFail($runId);
            $order = $this->lock($run->order_id);
            $run = AutomationRun::lockForUpdate()->findOrFail($runId);
            if ($run->status->isOpen()) {
                $run->note('failed');
                $run->fill(['status' => RunStatus::Failed, 'busy_until' => null, 'resume_at' => null])->save();
                Alerts::waiting($order, $this->isParcelStep($run) ? 'parcel_failed' : 'message_failed');
                Incidents::step($order, $run, $this->isParcelStep($run), null);
            }
        });
    }

    /** Whether the seller may ask for this step again. A message that perhaps arrived is never one of them. */
    public function canRetry(Order $order, AutomationRun $run): bool
    {
        if ($order->status === OrderStatus::Cancelled) {
            return false;
        }
        if ($run->status === RunStatus::Failed) {
            return true;
        }
        if ($run->status !== RunStatus::Stopped || ! $this->isParcelStep($run) || ParcelCheck::problem($order) !== null) {
            return false;
        }
        $parcel = Parcel::where('order_id', $order->id)->first();

        return match ($run->reason) {
            'uncertain' => $parcel?->status === 'uncertain' && $parcel->run_id === $run->id,
            'refused', 'not_confirmed', 'address_incomplete' => $parcel === null,
            default => false,
        };
    }

    /** Whether nobody but the seller can look if this order's parcel already exists. */
    public function sellerMustCheck(Order $order): bool
    {
        $parcel = Parcel::where('order_id', $order->id)->first();

        return $parcel?->status === 'uncertain' && ! $this->couriers->find($parcel->company)?->supports(CourierFeature::Find);
    }

    /**
     * Continue from the step that failed. If its parcel may exist, the company is asked first.
     *
     * @param  bool  $sellerChecked  the seller looked at the company, and the parcel is not there
     */
    public function retry(Order $order, int $runId, bool $sellerChecked = false): bool
    {
        return DB::transaction(function () use ($order, $runId, $sellerChecked) {
            $order = $this->lock($order->id);
            $run = AutomationRun::with('version')->where('order_id', $order->id)->lockForUpdate()->findOrFail($runId);
            // Pressed twice, it starts once.
            if (! $this->canRetry($order, $run)) {
                return false;
            }
            if ($run->reason === 'uncertain') {
                $mustCheck = $this->sellerMustCheck($order);
                if ($mustCheck && ! $sellerChecked) {
                    return false;
                }
                Parcel::where('order_id', $order->id)->update(['status' => $mustCheck ? 'retry' : 'checking']);
            }
            $run->note('asked_again');
            $run->fill(['status' => RunStatus::Running, 'reason' => null, 'resume_at' => null, 'busy_until' => null])->save();
            Alerts::solved($order, $this->isParcelStep($run)
                ? ['parcel_failed', 'parcel_uncertain', 'parcel_refused', 'not_confirmed', 'address_incomplete', 'step_failed'] : ['message_failed', 'step_failed']);
            $this->queue($run);

            return true;
        });
    }

    private function isParcelStep(AutomationRun $run): bool
    {
        return ($run->definition()->steps()[$run->position]['do'] ?? null) === 'create_parcel';
    }

    /** In the test mode, the customer lets the time pass without answering. */
    public function customerSilent(Order $order): void
    {
        $this->skipWaits($order);
        foreach ($this->automationsFor($order) as $automation) {
            $this->checkNoAnswer($order->id, $automation->id);
        }
    }

    /** @param bool $all the next waits too, for the guided setup, where the customer never answers */
    public function skipWaits(Order $order, bool $all = false): void
    {
        abort_unless($order->isTrial(), 403);
        DB::transaction(function () use ($order, $all) {
            $this->lock($order->id);
            foreach (AutomationRun::where('order_id', $order->id)->where('status', RunStatus::Waiting)->lockForUpdate()->get() as $run) {
                // The wait is already behind: the run stands at the step after it.
                $run->note($all ? 'waits_skipped' : 'wait_skipped', $run->position);
                $run->fill(['resume_at' => now()])->save();
                $this->queue($run);
            }
        });
    }

    public function noAnswerIsDue(Order $order, Automation $automation): bool
    {
        return $automation->definition()->event() === OrderEventType::NoAnswer
            && $order->status === OrderStatus::AwaitingReply
            && $order->asked_at !== null
            // The seller who tests has just said that the time has passed.
            && ($order->isTrial() || $this->enoughTimePassed($order, $automation));
    }

    private function enoughTimePassed(Order $order, Automation $automation): bool
    {
        return
            // Turning it on never writes to customers asked long before.
            ($automation->activated_at === null || $order->asked_at->gte($automation->activated_at))
            && $order->asked_at->addMinutes($automation->definition()->noAnswerAfter())->lte(now());
    }

    /**
     * One step.
     *
     * @return Closure|bool false: nothing more now. true: look at the next step. Closure: an outside call to make first.
     */
    private function next(Order $order, AutomationRun $run): Closure|bool
    {
        if (! $run->status->isOpen() || $run->busy_until?->isFuture()) {
            return false;
        }
        if ($reason = $this->reasonToStop($order, $run)) {
            return $this->stop($run, $reason);
        }
        if ($run->status === RunStatus::Waiting && $run->resume_at->isFuture()) {
            return false;
        }
        if ($run->status === RunStatus::AwaitingAnswer && $order->answered_at === null) {
            return false;
        }
        $run->fill(['status' => RunStatus::Running, 'resume_at' => null, 'busy_until' => null]);

        $step = $run->definition()->steps()[$run->position] ?? null;

        return match ($step['do'] ?? null) {
            null => $this->finish($run),
            'wait' => $this->wait($order, $run, $step['minutes']),
            'change_status' => $this->changeStatus($order, $run, OrderStatus::from($step['to'])),
            'alert_seller' => $this->alert($order, $run, $step['text']),
            'send_message', 'ask' => $this->message($order, $run, $step),
            'create_parcel' => $this->parcel($order, $run, $step),
        };
    }

    private function wait(Order $order, AutomationRun $run, int $minutes): bool
    {
        // A test only stops where the customer could answer.
        $couldAnswer = $run->isReminder() && $order->answered_at === null && $order->callback_at === null;
        if ($order->isTrial() && (! $couldAnswer || collect($run->log)->contains('result', 'waits_skipped'))) {
            return $this->stepDone($run, 'wait_skipped');
        }
        $run->note('waiting');
        $run->position++;

        return $this->pause($run, now()->addMinutes($minutes));
    }

    private function changeStatus(Order $order, AutomationRun $run, OrderStatus $status): bool
    {
        $changed = $this->writer->change($order, $status);
        if ($changed) {
            $this->writer->record($order, $status === OrderStatus::ToCall ? 'to_call' : $status->value.'_by_automation', 'automation');
            if ($status !== OrderStatus::ToCall) {
                $this->settle($order, $run);
            }
            // It emits no event: automations never start one another by changing a status.
        }

        return $this->stepDone($run, $changed ? 'done' : 'not_possible');
    }

    private function alert(Order $order, AutomationRun $run, string $text): bool
    {
        $text = Text::fill($text, $order, forSeller: true);
        Alerts::raise($order, 'text:'.hash('sha256', $text), $text);

        return $this->stepDone($run, 'done');
    }

    /** @param array<string, mixed> $step */
    private function message(Order $order, AutomationRun $run, array $step): Closure|bool
    {
        $message = Message::where('run_id', $run->id)->where('position', $run->position)->first();

        if ($message?->status === 'sending') {
            // The worker stopped during the call. The customer may have it, so it is never sent again.
            return $this->messageSent($order, $run, $message, $step, 'uncertain');
        }
        if ($message !== null && $message->status !== 'retry') {
            return $this->stepDone($run, 'already_sent');
        }

        if ($step['do'] === 'ask' && ($order->answered_at !== null || $order->callback_at !== null)) {
            return $this->stepDone($run, 'already_answered', $this->mustWait($step));
        }

        if ($message === null) {
            $text = Text::fill($step['text'], $order);
            $same = ['order_id' => $order->id, 'text_hash' => hash('sha256', $text)];
            if (Message::where($same)->exists()) {
                return $this->stepDone($run, 'duplicate', $this->mustWait($step));
            }
            if (Message::where('order_id', $order->id)->where('status', '!=', 'dropped')->count() >= config('myflow.max_messages_per_order')) {
                Alerts::problem($order, 'message_limit');

                // Without the question there is no answer to wait for.
                return $this->mustWait($step) ? $this->stop($run, 'limit') : $this->stepDone($run, 'limit');
            }
        }

        if (! $order->isTrial() && Phone::clean($order->customer_phone) === null) {
            return $this->block($order, $run, 'phone_unclear', '');
        }

        $messenger = $this->drivers->messenger($order);
        $buttons = $step['do'] === 'ask' ? Definition::buttons($step) : null;
        if ($problem = $messenger->problem($step['text'], $buttons)) {
            return $this->block($order, $run, $problem, '');
        }
        Alerts::solved($order, Alerts::MESSAGE);
        if ($until = $messenger->pausedUntil()) {
            return $this->pause($run, $until);
        }

        // A test order writes to nobody, so the seller can try it in the evening.
        if (! $order->is_test && $morning = QuietHours::until(now())) {
            $run->note('quiet_hours');

            return $this->pause($run, $morning);
        }

        $message === null
            ? $message = Message::create([...$same, 'run_id' => $run->id, 'position' => $run->position, 'text' => $text, 'status' => 'sending'])
            : $message->update(['status' => 'sending']);
        $run->fill(['busy_until' => now()->addSeconds(self::BUSY_SECONDS)])->save();

        $id = null;

        return fn () => $this->call(
            $order, $run,
            function () use ($messenger, $order, $message, $buttons, $step, &$id) {
                $id = $messenger->send($order, $message->text, $buttons, "message-{$message->id}", $step['text']);
            },
            function (Order $order, AutomationRun $run) use ($message, $step, &$id) {
                $message->fill(['external_id' => $id]);

                return $this->messageSent($order, $run, $message, $step, 'sent');
            },
            fn (Order $order, AutomationRun $run) => $this->messageSent($order, $run, $message, $step, 'uncertain'),
            fn (Order $order, AutomationRun $run, NotDelivered $e) => $this->messageNotSent($order, $run, $message, $step, $messenger->isSimulated(), $e),
        );
    }

    /**
     * @param  array<string, mixed>  $step
     * @return bool false to let the queue try again later
     */
    private function messageNotSent(Order $order, AutomationRun $run, Message $message, array $step, bool $simulated, NotDelivered $e): bool
    {
        $message->update(['status' => 'retry']);
        $connection = $simulated || ! $run->status->isOpen() ? null : Connection::whatsapp();
        if ($connection === null) {
            return false;
        }
        if ($e instanceof RateLimited) {
            $connection->pause($e->seconds);
            $this->pause($run->fill(['busy_until' => null]), now()->addSeconds($e->seconds));
        } elseif ($e instanceof WhatsappRefused && $e->problem === 'template') {
            app(WhatsappTemplates::class)->doubt($connection, $step['text'], $step['do'] === 'ask' ? Definition::buttons($step) : []);
            $this->block($order, $run, 'template_waiting', '');
        } elseif ($e instanceof WrongAccess || $e instanceof WhatsappRefused) {
            $connection->failed($e instanceof WhatsappRefused ? $e->problem : 'wa_rejected');
            $this->block($order, $run, 'whatsapp_rejected', '');
        } else {
            return false;
        }

        return true;
    }

    /** @param array<string, mixed> $step */
    private function messageSent(Order $order, AutomationRun $run, Message $message, array $step, string $status): bool
    {
        $message->update(['status' => $status]);
        $first = $order->asked_at === null;
        if ($status === 'uncertain') {
            Alerts::problem($order, 'message_uncertain');
            Incidents::step($order, $run, false, 'uncertain', tried: true);
        } else {
            $type = $step['do'] !== 'ask' ? 'info_sent' : ($first ? 'message_sent' : 'reminder_sent');
            $this->writer->record($order, $type, 'automation', $this->drivers->messenger($order)->isSimulated(), $message->text);
        }

        if ($step['do'] === 'ask') {
            $order->asked_at ??= now();
            $order->save();
            $this->writer->change($order, OrderStatus::AwaitingReply);
            if ($first) {
                $this->planNoAnswer($order);
            }
        }

        // It may have been stopped during the call: the message counts, but nothing follows.
        return $run->status->isOpen() ? $this->stepDone($run, $status, $this->mustWait($step)) : false;
    }

    /** @param array<string, mixed> $step */
    private function parcel(Order $order, AutomationRun $run, array $step): Closure|bool
    {
        $parcel = Parcel::where('order_id', $order->id)->first();

        if ($parcel !== null && ($parcel->run_id !== $run->id || ! in_array($parcel->status, ['creating', 'retry', 'checking'], true))) {
            return $this->stepDone($run, 'duplicate');
        }
        if ($parcel?->status === 'creating') {
            // The worker stopped during the call. A second parcel would cost money, so the seller checks first.
            return $this->parcelUncertain($order, $run, $parcel);
        }
        if ($parcel?->status === 'checking') {
            return $this->lookForParcel($order, $run, $parcel);
        }
        if ($problem = ParcelCheck::problem($order)) {
            $parcel?->delete();
            Alerts::waiting($order, $problem);
            $this->stop($run, $problem);
            Incidents::step($order, $run, true, $problem);

            return false;
        }

        // Chosen once. A new try goes to the same company, even if the seller has changed the rules since.
        $company = $parcel->company ?? $this->couriers->choose($order, $step['courier'] ?? null);
        $courier = $this->couriers->find($company);
        $connection = $courier === null ? null : Connection::courier($company);
        $isTest = $company === TestCourier::CODE;
        if ($courier === null || (! $isTest && ! $connection?->usable())) {
            $rejected = $connection?->verified_at !== null && $connection->problem === 'rejected';

            return $this->block($order, $run, $rejected ? 'courier_rejected' : 'courier_missing', $courier?->name() ?? __('couriers.none'));
        }
        if ($connection?->paused_until?->isFuture()) {
            return $this->pause($run, $connection->paused_until);
        }
        $city = $isTest ? $order->city : $this->couriers->city($order, $courier, $connection);
        if ($city === null) {
            return $this->block($order, $run, 'city_unknown', $courier->name());
        }
        // A company with its own list has just recognised it. Without a list, nobody has.
        if ($order->city_unclear && ! $isTest && $connection->cities === null) {
            return $this->block($order, $run, 'city_unclear', $courier->name());
        }
        Alerts::solved($order, ['courier_rejected', 'courier_missing', 'city_unknown', 'city_unclear']);

        $parcel ??= new Parcel(['order_id' => $order->id, 'run_id' => $run->id, 'company' => $company, 'connection_id' => $connection?->id, 'reference' => "MF-{$order->id}"]);
        $parcel->fill(['status' => 'creating'])->save();
        $run->fill(['busy_until' => now()->addSeconds(self::BUSY_SECONDS), 'reason' => null])->save();

        $request = new ParcelRequest(
            $parcel->reference, $order->customer_name, $order->customer_phone, $order->address, $city, $order->toCollect(),
            collect($order->items)->map(fn ($item) => "{$item['quantity']} x {$item['name']}")->implode(', '),
            $courier->supports(CourierFeature::Updates) ? route('courier.news', $connection->public_id) : null,
        );
        $created = null;

        return fn () => $this->call(
            $order, $run,
            function () use ($courier, $connection, $request, &$created) {
                $created = $courier->createParcel($connection->credentials ?? [], $request);
            },
            function (Order $order, AutomationRun $run) use ($parcel, $courier, &$created) {
                app(ParcelTracker::class)->created($parcel, $created->trackingNumber, $created->original);
                app(OrderFlow::class)->parcelCreated($order, $parcel, $courier->name(), $courier->isSimulated());

                return $run->status->isOpen() ? $this->stepDone($run, 'done') : false;
            },
            fn (Order $order, AutomationRun $run) => $this->parcelUncertain($order, $run, $parcel),
            fn (Order $order, AutomationRun $run, NotDelivered $e) => $this->parcelNotCreated($order, $run, $parcel, $courier->name(), $connection, $e),
        );
    }

    /** Before creating again. Asking is harmless, so if the worker stops here, the next one simply asks again. */
    private function lookForParcel(Order $order, AutomationRun $run, Parcel $parcel): Closure|bool
    {
        $courier = $this->couriers->find($parcel->company);
        $connection = Connection::courier($parcel->company);
        if ($courier === null || ! $connection?->usable()) {
            $rejected = $connection?->verified_at !== null && $connection->problem === 'rejected';

            return $this->block($order, $run, $rejected ? 'courier_rejected' : 'courier_missing', $courier?->name() ?? __('couriers.none'));
        }
        if ($connection->paused_until?->isFuture()) {
            return $this->pause($run, $connection->paused_until);
        }
        Alerts::solved($order, ['courier_rejected', 'courier_missing']);
        $run->fill(['busy_until' => now()->addSeconds(self::BUSY_SECONDS)])->save();
        $found = null;

        return fn () => $this->call(
            $order, $run,
            function () use ($courier, $connection, $parcel, &$found) {
                $found = $courier->find($connection->credentials, $parcel->reference);
            },
            function (Order $order, AutomationRun $run) use ($parcel, $courier, &$found) {
                // The company may have spoken about it meanwhile: then it is already saved.
                if ($parcel->refresh()->status === 'checking') {
                    if ($found === null) {
                        $parcel->update(['status' => 'retry']);
                        $run->note('not_found');
                    } else {
                        app(ParcelTracker::class)->created($parcel, $found->trackingNumber, null);
                        app(OrderFlow::class)->parcelCreated($order, $parcel, $courier->name(), $courier->isSimulated());
                    }
                }
                if (! $run->status->isOpen()) {
                    return false;
                }
                if ($parcel->status === 'created') {
                    return $this->stepDone($run, 'found');
                }

                return $run->fill(['busy_until' => null])->save();
            },
            // Unless the company has spoken about it meanwhile.
            fn (Order $order, AutomationRun $run) => $parcel->refresh()->status === 'checking'
                ? $this->parcelUncertain($order, $run, $parcel) : $run->fill(['busy_until' => null])->save(),
            fn (Order $order, AutomationRun $run, NotDelivered $e) => $this->companyRefused($order, $run, $courier->name(), $connection, $e),
        );
    }

    /** @return bool false to let the queue try again later */
    private function parcelNotCreated(Order $order, AutomationRun $run, Parcel $parcel, string $company, ?Connection $connection, NotDelivered $e): bool
    {
        $parcel->update(['status' => 'retry']);
        if ($e instanceof ParcelRefused && $run->status->isOpen()) {
            $parcel->delete();
            Alerts::waiting($order, 'parcel_refused', ['company' => $company]);
            $this->stop($run, 'refused');
            Incidents::step($order, $run, true, 'refused', tried: true);

            return true;
        }

        return $this->companyRefused($order, $run, $company, $connection, $e);
    }

    /** @return bool false to let the queue try again later */
    private function companyRefused(Order $order, AutomationRun $run, string $company, ?Connection $connection, NotDelivered $e): bool
    {
        $e instanceof WrongAccess && $connection?->failed('rejected');
        $e instanceof RateLimited && $connection?->pause($e->seconds);
        if (! $run->status->isOpen()) {
            return true;
        }

        switch (true) {
            case $e instanceof WrongAccess:
                $this->block($order, $run, 'courier_rejected', $company);

                return true;
            case $e instanceof RateLimited:
                $this->pause($run->fill(['busy_until' => null]), now()->addSeconds($e->seconds));

                return true;
            default:
                return false;
        }
    }

    private function parcelUncertain(Order $order, AutomationRun $run, Parcel $parcel): bool
    {
        $parcel->update(['status' => 'uncertain']);
        Alerts::waiting($order, 'parcel_uncertain', ['company' => $this->couriers->find($parcel->company)?->name() ?? '']);
        $run->status->isOpen() && $this->stop($run, 'uncertain');
        Incidents::step($order, $run, true, 'uncertain', tried: true);

        return false;
    }

    /** Make an outside call, then save its result with fresh locks. */
    private function call(Order $order, AutomationRun $run, Closure $call, Closure $done, Closure $uncertain, Closure $retry): void
    {
        $save = fn (Closure $result) => DB::transaction(function () use ($order, $run, $result) {
            $order = $this->lock($order->id);
            $fresh = AutomationRun::with('version')->lockForUpdate()->findOrFail($run->id);
            // The answer came so late that another worker already moved on.
            if ($fresh->position === $run->position) {
                $result($order, $fresh);
            }
        });

        try {
            $call();
        } catch (NotDelivered $e) {
            $handled = false;
            $save(function (Order $order, AutomationRun $run) use ($retry, $e, &$handled) {
                $handled = $retry($order, $run, $e) === true;
                if ($handled) {
                    return;
                }
                if ($run->status->isOpen()) {
                    $run->fill(['status' => RunStatus::Retrying, 'busy_until' => null, 'resume_at' => now()->addSeconds(max(AdvanceRun::BACKOFF))])->save();
                    Incidents::step($order, $run, $this->isParcelStep($run), $e instanceof RateLimited ? 'busy' : ($e instanceof WrongAccess ? 'rejected' : 'unavailable'), tried: true);
                } else {
                    $this->drop($run);
                }
            });
            if ($handled) {
                return;
            }

            throw $e;
        } catch (Throwable $e) {
            // Only the kind of error: its text could contain the customer's details.
            Log::warning('Outside call without a clear answer', ['run' => $run->id, 'error' => $e::class]);
            $save($uncertain);

            return;
        }

        $save($done);
    }

    private function reasonToStop(Order $order, AutomationRun $run): ?string
    {
        $event = $run->startedBy();
        $next = $run->definition()->steps()[$run->position]['do'] ?? null;

        return match (true) {
            $order->status === OrderStatus::Cancelled && $event !== OrderEventType::CustomerCancelled && ! $this->decidedByItself($run) => 'cancelled',
            ($order->answered_at !== null || $order->callback_at !== null) && $run->isReminder() && ! $this->decidedByItself($run) => 'answered',
            in_array($next, ['send_message', 'ask'], true) && $event->outdatedBy($order->status) => 'outdated',
            default => null,
        };
    }

    /** The run itself confirmed or cancelled the order, so its last steps still make sense. */
    private function decidedByItself(AutomationRun $run): bool
    {
        return collect($run->definition()->steps())->take($run->position)
            ->contains(fn ($step) => $step['do'] === 'change_status' && $step['to'] !== OrderStatus::ToCall->value);
    }

    private function start(Automation $automation, Order $order, OrderEvent $event): void
    {
        $unmet = $automation->definition()->unmet($order);
        if ($unmet !== [] && ! $order->isTrial()) {
            return;
        }

        $run = AutomationRun::createOrFirst(
            ['automation_id' => $automation->id, 'event_id' => $event->id],
            ['version_id' => $automation->version->id, 'order_id' => $order->id] + ($unmet === [] ? ['status' => RunStatus::Running] : [
                // Kept only to explain it to the seller who tests.
                'status' => RunStatus::Stopped, 'reason' => 'conditions', 'log' => [['step' => 0, 'result' => 'conditions', 'unmet' => $unmet, 'at' => now()->toIso8601String()]],
            ]),
        );
        if ($run->wasRecentlyCreated && $unmet === []) {
            $this->queue($run);
        }
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Automation> */
    private function automationsFor(Order $order): Collection
    {
        if ($order->isTrial()) {
            // Only the automation being tested, as the seller sees it, even if it is still off or changed since.
            return Automation::whereKey($order->testVersion->automation_id)->get()->each->setRelation('version', $order->testVersion);
        }

        return Automation::with('version')->whereNotNull('version_id')->where('active', true)->oldest('id')
            // Without its store, or imported and left alone by the seller, an order starts nothing.
            ->when($order->connection_id === null || ! $order->automated, fn ($query) => $query->whereRaw('1 = 0'))->get()
            ->filter(fn (Automation $automation) => $automation->definition()->covers($order->connection_id));
    }

    private function planNoAnswer(Order $order): void
    {
        foreach ($this->automationsFor($order) as $automation) {
            if ($automation->definition()->event() === OrderEventType::NoAnswer) {
                CheckNoAnswer::dispatch($order->seller_id, $order->id, $automation->id)
                    ->delay($order->asked_at->addMinutes($automation->definition()->noAnswerAfter()))->afterCommit();
            }
        }
    }

    /** @param array<string, mixed> $step */
    private function mustWait(array $step): bool
    {
        return $step['do'] === 'ask' && $step['wait_for_answer'];
    }

    private function stepDone(AutomationRun $run, string $result, bool $awaitAnswer = false): bool
    {
        // The parcel says itself when it exists. What may have arrived stays to be looked at.
        $this->isParcelStep($run) || Incidents::stepSettled($run);
        $run->note($result);
        $run->position++;
        $run->fill(['status' => $awaitAnswer ? RunStatus::AwaitingAnswer : RunStatus::Running, 'busy_until' => null, 'resume_at' => null])->save();

        return true;
    }

    private function pause(AutomationRun $run, CarbonInterface $until): bool
    {
        $run->fill(['status' => RunStatus::Waiting, 'resume_at' => $until])->save();
        $this->queue($run, $until);

        return false;
    }

    /** Wait for the seller, without a time limit. Nothing is asked from the company meanwhile. */
    private function block(Order $order, AutomationRun $run, string $problem, string $company): bool
    {
        $run->note($problem);
        if ($problem === 'city_unknown') {
            // Choosing the company's city also says what the city is: one thing to do, not two.
            Alerts::solved($order, ['city_unclear']);
        }
        $run->fill(['status' => RunStatus::Blocked, 'reason' => $problem, 'resume_at' => null, 'busy_until' => null])->save();
        if (in_array($problem, Alerts::MESSAGE, true)) {
            // One reason at a time.
            Alerts::solved($order, array_diff(Alerts::MESSAGE, [$problem]));
        }
        Alerts::waiting($order, $problem, ['company' => $company]);
        // Meta reading a text is not a failure.
        $problem === 'template_waiting' || Incidents::step($order, $run, $this->isParcelStep($run), $problem);

        return false;
    }

    private function finish(AutomationRun $run): bool
    {
        $run->fill(['status' => RunStatus::Done])->save();

        return false;
    }

    private function stop(AutomationRun $run, string $reason): bool
    {
        $run->fill(['status' => RunStatus::Stopped, 'reason' => $reason, 'resume_at' => null, 'busy_until' => null])->save();
        $this->drop($run);
        Incidents::stepSettled($run);

        return false;
    }

    /** A message still waiting to be tried again will never leave. */
    private function drop(AutomationRun $run): void
    {
        Message::where('run_id', $run->id)->where('status', 'retry')->update(['status' => 'dropped']);
    }

    private function queue(AutomationRun $run, ?CarbonInterface $at = null): void
    {
        AdvanceRun::dispatch($run->seller_id, $run->id)->delay($at)->afterCommit();
    }

    private function lock(int $orderId): Order
    {
        return Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
    }
}
