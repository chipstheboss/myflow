<?php

namespace App\Reports;

use App\Automations\Summary;
use App\Couriers\Couriers;
use App\Enums\RunStatus;
use App\Models\AutomationRun;
use App\Models\Order;
use App\Support\Text;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

/** Says in plain French what an automation did for one order. It only reads what the engine wrote down. */
final class RunStory
{
    public function __construct(private readonly Order $order, public readonly AutomationRun $run) {}

    public function title(): string
    {
        return $this->run->automation->title();
    }

    /** Whether the page should look again soon. */
    public function working(): bool
    {
        return $this->run->status === RunStatus::Running
            || ($this->run->status === RunStatus::Waiting && ! $this->run->resume_at?->isFuture());
    }

    /** @return list<array{title: string, text: string, state: string, at: CarbonImmutable}> */
    public function lines(): array
    {
        $steps = $this->run->definition()->steps();
        $lines = [];
        foreach ($this->run->log as $entry) {
            $step = $steps[$entry['step'] - 1] ?? null;
            if ($step === null) {
                continue;
            }
            $line = [
                'title' => Str::ucfirst(Summary::step($step, quotes: false)),
                'text' => $this->explain($step, $entry['result']),
                'state' => match ($entry['result']) {
                    'sent', 'done', 'found', 'waiting' => 'ok',
                    'failed', 'uncertain', 'courier_rejected', 'courier_missing', 'city_unknown', 'city_unclear', 'phone_unclear', 'limit', 'whatsapp_missing', 'whatsapp_rejected', 'template_refused' => 'problem',
                    default => 'info',
                },
                'at' => CarbonImmutable::parse($entry['at']),
            ];
            // Looked at several times without any change: the last time is enough.
            $last = end($lines);
            if ($last !== false && [$last['title'], $last['text']] === [$line['title'], $line['text']]) {
                array_pop($lines);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** Where it stands now. */
    public function now(): string
    {
        $run = $this->run;

        return match ($run->status) {
            RunStatus::Waiting => $run->resume_at?->isFuture() ? __('story.now.waiting', ['time' => $this->time($run->resume_at)]) : __('story.now.running'),
            RunStatus::Retrying => __('story.now.retrying'),
            RunStatus::Stopped => $this->word('stopped', (string) $run->reason),
            default => __("story.now.{$run->status->value}"),
        };
    }

    /** @param array<string, mixed> $step */
    private function explain(array $step, string $result): string
    {
        if ($result === 'done') {
            return __("story.done.{$step['do']}", ['status' => isset($step['to']) ? __("orders.status.{$step['to']}") : '', 'company' => $this->company()]);
        }
        if ($result === 'duplicate' && $step['do'] === 'create_parcel') {
            $result = 'duplicate_parcel';
        }
        if ($result === 'uncertain' && $step['do'] === 'create_parcel') {
            $result = 'uncertain_parcel';
        }

        return $this->word('results', $result, ['time' => Summary::time($step['minutes'] ?? 0), 'company' => $this->company()]);
    }

    private function company(): string
    {
        return app(Couriers::class)->find($this->order->parcel?->company)?->name() ?? __('story.company');
    }

    /** @param array<string, string> $with */
    private function word(string $group, string $key, array $with = []): string
    {
        return __("story.$group.".(array_key_exists($key, __("story.$group")) ? $key : 'other'), $with);
    }

    private function time(DateTimeInterface $at): string
    {
        return Text::date(CarbonImmutable::instance($at));
    }
}
