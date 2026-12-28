<?php

namespace App\Automations;

use App\Enums\OrderEventType;
use App\Messaging\WhatsappTemplates;
use App\Models\Connection;
use App\Models\Seller;
use App\Support\Tenant;

/** What the seller must settle before turning an automation on: what is not allowed, and what could never work. */
class Readiness
{
    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, string> one problem for each part: "when", "stores", "add", "condition.{id}" or "step.{id}"
     */
    public static function problems(array $draft): array
    {
        $found = [];
        foreach (Definition::problems(Draft::definition($draft)) as $at => $text) {
            [$list, $i] = [...explode('.', $at), null];
            $found[match (true) {
                $list === 'steps' && isset($draft['steps'][$i]) => 'step.'.$draft['steps'][$i]['id'],
                $list === 'conditions' && isset($draft['conditions'][$i]) => 'condition.'.$draft['conditions'][$i]['id'],
                $list === 'steps' => 'add',
                $list === 'stores' => 'stores',
                default => 'when',
            }] ??= $text;
        }
        if (($draft['stores'] ?? []) !== [] && ! Connection::stores()->contains(fn (Connection $store) => $store->hasAccess() && in_array($store->id, $draft['stores'], true))) {
            $found['stores'] ??= __('editor.problems.no_store');
        }
        foreach (self::uselessSteps($draft) as $id => $problem) {
            $found["step.$id"] ??= __("editor.problems.$problem");
        }

        // In the order of the screen.
        $parts = ['when', 'stores', ...array_map(fn ($one) => "condition.{$one['id']}", $draft['conditions']), ...array_map(fn ($one) => "step.{$one['id']}", $draft['steps']), 'add'];

        return array_replace(array_intersect_key(array_fill_keys($parts, ''), $found), $found);
    }

    /** Whether this step can do something after this event. */
    public static function fits(string $do, ?OrderEventType $event): bool
    {
        return match (true) {
            $event === null => true,
            $do === 'ask' => in_array($event, [OrderEventType::Received, OrderEventType::NoAnswer], true),
            $do === 'create_parcel' => ! $event->isAfterParcel() && $event !== OrderEventType::CustomerCancelled,
            $do === 'change_status' => ! $event->isAfterParcel() && $event !== OrderEventType::CustomerCancelled,
            default => true,
        };
    }

    /** @return array<string, string> */
    private static function uselessSteps(array $draft): array
    {
        $event = OrderEventType::tryFrom((string) $draft['start']['event']);
        $confirmed = $event === OrderEventType::CustomerConfirmed;
        $parcel = $event?->isAfterParcel() ?? false;
        $whatsapp = Connection::whatsapp()?->live_since !== null;
        $found = [];

        foreach ($draft['steps'] as $step) {
            $text = $step['text'] ?? '';
            $problem = match (true) {
                Words::unknown($text) => 'unknown_word',
                str_contains($text, '{suivi}') && ! $parcel => 'no_tracking',
                $whatsapp && in_array($step['do'], ['ask', 'send_message'], true) && WhatsappTemplates::badEdges($text) => 'whatsapp_edges',
                $step['do'] === 'change_status' && $event !== null
                    && (! self::fits('change_status', $event) || ($event === OrderEventType::CustomerConfirmed && $step['to'] !== 'cancelled')) => 'status_too_late',
                $step['do'] === 'create_parcel' && $event === OrderEventType::CustomerCancelled => 'cancelled',
                $step['do'] === 'create_parcel' && $event !== null && ! $confirmed && ! $parcel => 'not_confirmed',
                $step['do'] === 'create_parcel' => self::courierProblem($step['courier'] ?? null),
                default => null,
            };
            if ($problem !== null) {
                $found[$step['id']] = $problem;
            }

            $confirmed = match ($step['do']) {
                'ask' => $confirmed || $step['wait_for_answer'],
                'change_status' => $step['to'] === 'confirmed' || ($confirmed && $step['to'] !== 'cancelled'),
                default => $confirmed,
            };
            $parcel = $parcel || $step['do'] === 'create_parcel';
        }

        return $found;
    }

    private static function courierProblem(?string $fixed): ?string
    {
        $connected = Connection::usableCouriers();

        return match (true) {
            $connected === [] => 'no_courier',
            $fixed !== null => isset($connected[$fixed]) ? null : 'courier_off',
            default => isset($connected[(string) Seller::whereKey(app(Tenant::class)->id())->value('courier')]) ? null : 'usual_courier_off',
        };
    }
}
