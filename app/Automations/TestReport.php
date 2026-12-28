<?php

namespace App\Automations;

use App\Couriers\TestCourier;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\ParcelStatus;
use App\Enums\RunStatus;
use App\Models\Alert;
use App\Models\AutomationRun;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Support\Text;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Tells a test in French. It only reads what the engine wrote down, and decides nothing itself. */
class TestReport
{
    /** Something is still being done by the worker. */
    public readonly bool $working;

    public readonly bool $finished;

    /** The automation can no longer start. */
    public readonly bool $missed;

    /** @var array<string, string> what the customer can answer now */
    public readonly array $answers;

    public readonly bool $canStaySilent;

    /** @var list<ParcelStatus> where the fake parcel can go now */
    public readonly array $moves;

    private readonly Definition $definition;

    private readonly ?AutomationRun $run;

    public function __construct(private readonly Order $order)
    {
        $this->definition = new Definition($order->testVersion->definition);
        // One order, one automation, and each event happens once.
        $this->run = AutomationRun::with('version')->where('order_id', $order->id)->first();
        $this->working = in_array($this->run?->status, [RunStatus::Running, RunStatus::Retrying], true)
            // The wait was just skipped: the worker continues in a moment.
            || ($this->run?->status === RunStatus::Waiting && ! $this->run->resume_at->isFuture())
            || OrderEvent::where('order_id', $order->id)->whereNull('processed_at')->exists();

        $open = $this->run?->status->isOpen() ?? false;
        $this->answers = ($order->status === OrderStatus::AwaitingReply && $this->run?->status !== RunStatus::Stopped) || ($order->status === OrderStatus::ToCall && $order->asked_at !== null && $open)
            ? $this->buttons() : [];
        $this->canStaySilent = $this->run === null
            ? $this->definition->event() === OrderEventType::NoAnswer && $order->status === OrderStatus::AwaitingReply
            : $this->run->status === RunStatus::Waiting && ! $this->working;
        $this->moves = match (true) {
            $order->parcel !== null => TestCourier::next($order->parcel->delivery_status),
            $this->definition->event() === OrderEventType::ParcelCreated && $order->status === OrderStatus::Confirmed => [ParcelStatus::Created],
            default => [],
        };
        $this->missed = ! $this->working && $this->run === null && $this->answers === [] && $this->moves === [];
        $this->finished = ! $this->working && ($this->missed || ($this->run !== null && ! $open));
    }

    /** @return list<array{state: string, title: string, text: ?string, message: ?string, buttons: list<string>, answer: ?string}> */
    public function stops(): array
    {
        return [$this->start(), ...$this->conditions(), ...$this->steps()];
    }

    /** @return array<string, mixed> */
    private function stop(string $state, string $title, ?string $text = null, ?string $message = null, array $buttons = [], ?string $answer = null): array
    {
        return ['state' => $state, 'title' => Str::ucfirst($title), 'text' => $text, 'message' => $message, 'buttons' => $buttons, 'answer' => $answer];
    }

    private function start(): array
    {
        $title = __('test.when', ['event' => Summary::event($this->definition->data()['start'])]);

        return match (true) {
            $this->run !== null => $this->stop('done', $title),
            $this->working => $this->stop('current', $title, __('test.working')),
            $this->missed => $this->stop('problem', $title, __('test.missed')),
            default => $this->stop('current', $title, __('test.waiting_event')),
        };
    }

    private function conditions(): array
    {
        $unmet = collect($this->run?->log)->firstWhere('result', 'conditions')['unmet'] ?? [];
        $was = array_column($unmet, 'was', 'condition');

        return array_map(function (array $condition, int $i) use ($was) {
            $title = __($i === 0 ? 'editor.if' : 'editor.and').' '.Summary::condition($condition);
            if ($this->run === null) {
                return $this->stop('next', $title);
            }
            if (! array_key_exists($i, $was)) {
                return $this->stop('done', $title, __('test.met'));
            }
            $found = $condition['field'] === 'status' ? __("orders.status.{$was[$i]}") : $was[$i];

            return $this->stop('problem', $title, __('test.unmet.'.$condition['field'].($found === '' ? '_missing' : ''), ['was' => $found]).' '.__('test.unmet_end'));
        }, $this->definition->data()['conditions'], array_keys($this->definition->data()['conditions']));
    }

    private function steps(): array
    {
        $steps = $this->definition->steps();
        $messages = $this->run === null ? collect() : Message::where('run_id', $this->run->id)->pluck('text', 'position');
        $alerts = Alert::where('order_id', $this->order->id)->where('key', 'like', 'text:%')->oldest('id')->pluck('text');
        $lastQuestion = collect($steps)->take($this->run?->position ?? 0)->where('do', 'ask')->keys()->last();

        return array_map(function (array $step, int $i) use ($messages, $alerts, $lastQuestion) {
            $title = Summary::step($step, quotes: false);
            $result = collect($this->run?->log)->where('step', $i + 1)->last()['result'] ?? null;

            if ($this->run === null || $i > $this->run->position || $this->run->reason === 'conditions') {
                return $this->stop('next', $title);
            }
            if ($i === $this->run->position) {
                return match ($this->run->status) {
                    RunStatus::Stopped => $this->stop(in_array($this->run->reason, ['answered', 'cancelled'], true) ? 'skipped' : 'problem', $title, $this->say('stopped', $this->run->reason)),
                    RunStatus::Running, RunStatus::Retrying => $this->stop('current', $title, __('test.working')),
                    RunStatus::Waiting, RunStatus::AwaitingAnswer => $this->stop('next', $title),
                    default => $this->stop('problem', $title, $this->say('stopped', $result)),
                };
            }

            $isWaiting = $i === $this->run->position - 1 && in_array($this->run->status, [RunStatus::Waiting, RunStatus::AwaitingAnswer], true);
            $answer = $i === $lastQuestion ? $this->answer($step) : null;
            $text = match (true) {
                $isWaiting => __($this->order->callback_at !== null ? 'test.awaiting_after_call' : "test.awaiting.{$step['do']}"),
                $result === 'done' => __("test.done.{$step['do']}", [
                    'status' => isset($step['to']) ? __("orders.status.{$step['to']}") : '', 'number' => (string) $this->order->tracking_number,
                    'company' => $step['do'] === 'create_parcel' ? app(TestCourier::class)->name() : '',
                ]),
                $step['do'] === 'wait' => __('test.wait_skipped', ['time' => Summary::time($step['minutes'])]),
                default => $this->say('results', $step['do'] === 'create_parcel' && $result === 'duplicate' ? 'duplicate_parcel' : $result),
            };

            return $this->stop(
                match (true) {
                    $isWaiting => 'current',
                    in_array($result, ['sent', 'done', 'waiting', 'wait_skipped', 'waits_skipped'], true) => 'done',
                    default => 'skipped',
                },
                $title, $text,
                $step['do'] === 'alert_seller' ? $this->alertText($step, $alerts) : $messages[$i] ?? null,
                isset($messages[$i]) && $step['do'] === 'ask' ? array_values(Definition::buttons($step)) : [],
                $answer,
            );
        }, $steps, array_keys($steps));
    }

    /** What the seller would read in "À faire". */
    private function alertText(array $step, Collection $alerts): string
    {
        $text = Text::fill($step['text'], $this->order, forSeller: true);

        // The one written at that moment, unless the order has changed since.
        return $alerts->contains($text) ? $text : ($alerts->last() ?? $text);
    }

    private function answer(array $step): ?string
    {
        $type = $this->order->steps->where('source', 'customer')->last()?->type;
        $button = ['confirmed' => $step['yes'], 'cancelled' => $step['no'], 'call_asked' => $step['call'] ?? null, 'change_asked' => $step['change'] ?? null][$type] ?? null;

        return $button === null ? null : __('test.answer', ['answer' => $button]).(in_array($type, ['call_asked', 'change_asked'], true) ? ' '.__('test.answer_call') : '');
    }

    /** @return array<string, string> as written in the last question, or our own words when the automation asks nothing */
    private function buttons(): array
    {
        $asked = collect($this->definition->steps())->take($this->run?->position ?? 0)->where('do', 'ask')->last()
            ?? ['yes' => __('messages.yes'), 'no' => __('messages.no')];
        $buttons = Definition::buttons($asked);

        return $this->order->callback_at === null ? $buttons : array_diff_key($buttons, ['call' => 1, 'change' => 1]);
    }

    private function say(string $group, ?string $key): string
    {
        $words = __("test.$group");

        return $words[(string) $key] ?? $words['other'];
    }
}
