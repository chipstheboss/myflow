<?php

namespace App\Automations;

use App\Couriers\Couriers;
use App\Enums\OrderEventType;
use App\Models\Connection;
use Illuminate\Support\Str;

/** Says in plain French what is really saved, even when it is incomplete. The editor's lines use the same words. */
class Summary
{
    /**
     * @param  array<string, mixed>  $definition  a definition or a draft
     * @param  bool  $quotes  with the beginning of each text
     */
    public static function sentence(array $definition, bool $quotes = true): string
    {
        $text = __('editor.sentence.when', ['event' => self::event($definition['start'])]);
        if (isset($definition['stores'])) {
            $text .= __('editor.sentence.stores', ['stores' => self::stores($definition['stores'])]);
        }
        if ($definition['conditions'] !== []) {
            $text .= __('editor.sentence.if', ['conditions' => implode(__('editor.sentence.and'), array_map(self::condition(...), $definition['conditions']))]);
        }
        if ($definition['steps'] === []) {
            return $text.__('editor.sentence.nothing').'.';
        }
        foreach ($definition['steps'] as $i => $step) {
            $link = self::link($definition, $i);
            $text .= ($i === 0 ? '' : ', '.__("editor.link.$link")).' '.self::step($step, $quotes);
        }

        // Not squish(): it would break the French hard spaces.
        return trim((string) preg_replace('/ {2,}/', ' ', $text)).'.';
    }

    /** @param list<int>|null $ids */
    public static function stores(?array $ids): string
    {
        $names = $ids === null ? null : Connection::stores()->whereIn('id', $ids)->map->name()->values()->all();

        return match ($names) {
            null => __('editor.all_stores'),
            [] => __('editor.missing.stores'),
            default => self::either($names),
        };
    }

    /**
     * What ties a step to the ones before it: a question that waits is followed by what to do with the "yes",
     * and one that does not wait by what to do without an answer.
     */
    public static function link(array $definition, int $i): string
    {
        $question = collect($definition['steps'])->take($i)->where('do', 'ask')->last();

        return match (true) {
            $i === 0 => 'first',
            $question === null => 'then',
            // Said once: the steps after it follow with "then".
            $question['wait_for_answer'] => $definition['steps'][$i - 1]['do'] === 'ask' ? 'yes' : 'then',
            $definition['steps'][$i]['do'] === 'wait' => 'then',
            default => in_array($definition['steps'][$i - 1]['do'], ['wait', 'ask'], true) ? 'silent' : 'then',
        };
    }

    /** @param array<string, mixed> $start */
    public static function event(array $start): string
    {
        $event = OrderEventType::tryFrom((string) $start['event']);

        return $event === null ? __('editor.missing.event') : __("editor.events.{$event->value}", ['time' => self::time($start['after_minutes'] ?? null)]);
    }

    /** @param array<string, mixed> $condition */
    public static function condition(array $condition): string
    {
        ['field' => $field, 'is' => $is, 'value' => $value] = $condition;
        if ($value === null || $value === '' || $value === []) {
            return __("editor.missing.$field");
        }

        return __("editor.conditions.$field.$is", ['value' => match ($field) {
            'total' => rtrim(rtrim(number_format((float) $value, 2, ',', "\u{a0}"), '0'), ','),
            'status' => self::either(array_map(fn ($status) => '« '.__("orders.status.$status").' »', $value)),
            'city' => self::either($value),
            default => $value,
        }]);
    }

    /** @param array<string, mixed> $step */
    public static function step(array $step, bool $quotes = true): string
    {
        $text = Str::limit(Str::squish(Words::show($step['text'] ?? '')), 70, '…', preserveWords: true);

        if (! $quotes && $text !== '') {
            return __('editor.short.'.$step['do'].($step['do'] === 'ask' ? ($step['wait_for_answer'] ? '.wait' : '.go_on') : ''));
        }

        return match ($step['do']) {
            'wait' => __('editor.steps.wait', ['time' => self::time($step['minutes'])]),
            'change_status' => __("editor.steps.change_status.{$step['to']}"),
            'create_parcel' => isset($step['courier'])
                ? __('editor.steps.create_parcel.fixed', ['company' => app(Couriers::class)->find($step['courier'])?->name() ?? __('editor.missing.company')])
                : __('editor.steps.create_parcel.usual'),
            'ask' => $text === '' ? __('editor.missing.ask') : __('editor.steps.ask.'.($step['wait_for_answer'] ? 'wait' : 'go_on'), ['text' => $text]),
            default => $text === '' ? __("editor.missing.{$step['do']}") : __("editor.steps.{$step['do']}", ['text' => $text]),
        };
    }

    public static function time(?int $minutes): string
    {
        if ($minutes === null) {
            return __('editor.missing.time');
        }
        [$amount, $unit] = self::unit($minutes);

        return trans_choice("editor.time.$unit", $amount, ['count' => $amount]);
    }

    /** @return array{int, string} 120 minutes are 2 hours */
    public static function unit(int $minutes): array
    {
        return match (true) {
            $minutes >= 1440 && $minutes % 1440 === 0 => [intdiv($minutes, 1440), 'days'],
            $minutes >= 60 && $minutes % 60 === 0 => [intdiv($minutes, 60), 'hours'],
            default => [$minutes, 'minutes'],
        };
    }

    /** @param list<string> $values */
    private static function either(array $values): string
    {
        $last = array_pop($values);

        return $values === [] ? $last : implode(', ', $values).__('editor.sentence.or').$last;
    }
}
