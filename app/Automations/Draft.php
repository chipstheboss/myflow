<?php

namespace App\Automations;

use App\Enums\OrderEventType;
use App\Models\Automation;
use Illuminate\Support\Str;

/**
 * An automation being written. Same shape as a definition, but it may be incomplete,
 * and each condition and step has an "id" so the screen can follow it when it moves.
 */
class Draft
{
    public const EMPTY = ['start' => ['event' => null], 'conditions' => [], 'steps' => []];

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function from(array $definition): array
    {
        $withIds = fn (array $parts) => array_map(fn (array $part) => ['id' => Str::lower(Str::random(8))] + $part, $parts);

        return ['start' => $definition['start'], 'conditions' => $withIds($definition['conditions']), 'steps' => $withIds($definition['steps'])] + array_intersect_key($definition, ['stores' => 1]);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    public static function definition(array $draft): array
    {
        $withoutIds = fn (array $parts) => array_map(fn (array $part) => array_diff_key($part, ['id' => 1]), array_values($parts));

        return ['start' => $draft['start'], 'conditions' => $withoutIds($draft['conditions']), 'steps' => $withoutIds($draft['steps'])] + array_intersect_key($draft, ['stores' => 1]);
    }

    /**
     * A new step with sensible values.
     *
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    public static function step(string $do, array $draft): array
    {
        $used = array_column($draft['steps'], 'text');
        $event = OrderEventType::tryFrom((string) $draft['start']['event']);
        $text = fn (string ...$keys) => collect($keys)->map(fn ($key) => __("messages.$key"))->first(fn ($text) => ! in_array($text, $used, true), '');

        return ['id' => Str::lower(Str::random(8)), 'do' => $do] + match ($do) {
            'send_message' => ['text' => $text(...Starters::keys($do, $event))],
            'ask' => ['text' => $text(...Starters::keys($do, $event)), 'yes' => __('messages.yes'), 'no' => __('messages.no'), 'change' => __('messages.change'), 'wait_for_answer' => true],
            'wait' => ['minutes' => 120],
            'change_status' => ['to' => $event === OrderEventType::CustomerConfirmed ? 'cancelled' : 'to_call'],
            'create_parcel' => [],
            'alert_seller' => ['text' => $text(match ($event) {
                OrderEventType::NoAnswer => 'alert_no_answer',
                OrderEventType::DeliveryFailed => 'alert_delivery_failed',
                default => 'alert_order',
            })],
        };
    }

    /** @return array<string, mixed> */
    public static function condition(string $field, string $shopCity): array
    {
        return ['id' => Str::lower(Str::random(8)), 'field' => $field] + match ($field) {
            'total' => ['is' => 'at_least', 'value' => 300],
            'city' => ['is' => 'one_of', 'value' => array_values(array_filter([$shopCity]))],
            'product' => ['is' => 'contains', 'value' => ''],
            'status' => ['is' => 'one_of', 'value' => []],
        };
    }

    /**
     * Save a new automation, off, that the seller will finish in the editor.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function create(string $name, array $definition): Automation
    {
        $taken = Automation::all()->map->title()->all();
        $free = Str::limit($name, 70, '');
        for ($i = 2; in_array($free, $taken, true); $i++) {
            $free = Str::limit($name, 70, '')." ($i)";
        }

        return Automation::create(['name' => $free, 'draft' => self::from($definition)]);
    }
}
