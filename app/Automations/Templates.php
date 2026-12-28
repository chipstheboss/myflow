<?php

namespace App\Automations;

use App\Jobs\SyncWhatsapp;
use App\Models\Automation;
use App\Models\Connection;
use Illuminate\Support\Facades\DB;

/** Ready-made automations. Their texts are copied when chosen, so changing them here never changes a seller's own. */
class Templates
{
    /** The three cards of the guided setup. */
    public const SETUP = ['confirm_ship', 'confirm_remind', 'confirm_only'];

    public const LIBRARY = ['confirm_ship', 'remind', 'out_for_delivery', 'delivery_failed', 'thanks'];

    /** @return array<string, mixed> */
    public static function definition(string $template): array
    {
        $text = fn (string $key) => __("messages.$key");
        $ask = fn (string $key, bool $wait) => ['do' => 'ask', 'text' => $text($key), 'yes' => $text('yes'), 'no' => $text('no'), 'change' => $text('change'), 'wait_for_answer' => $wait];
        $callThem = [['do' => 'change_status', 'to' => 'to_call'], ['do' => 'alert_seller', 'text' => $text('alert_no_answer')]];

        [$start, $steps] = match ($template) {
            'confirm_ship' => [['event' => 'order_received'], [$ask('confirm', true), ['do' => 'create_parcel']]],
            'confirm_only' => [['event' => 'order_received'], [$ask('confirm', true)]],
            'confirm_remind' => [['event' => 'order_received'], [
                $ask('confirm', false), ['do' => 'wait', 'minutes' => 180], $ask('reminder', false), ['do' => 'wait', 'minutes' => 180], ...$callThem,
            ]],
            'remind' => [['event' => 'no_answer', 'after_minutes' => 180], [$ask('reminder', false), ['do' => 'wait', 'minutes' => 180], ...$callThem]],
            'out_for_delivery' => [['event' => 'out_for_delivery'], [['do' => 'send_message', 'text' => $text('out_for_delivery')]]],
            'delivery_failed' => [['event' => 'delivery_failed'], [['do' => 'alert_seller', 'text' => $text('alert_delivery_failed')]]],
            'thanks' => [['event' => 'delivered'], [['do' => 'wait', 'minutes' => 120], ['do' => 'send_message', 'text' => $text('thanks')]]],
        };

        return ['start' => $start, 'conditions' => [], 'steps' => $steps];
    }

    /** The seller's automation made from this template, created off if it does not exist. */
    public static function for(string $template): Automation
    {
        return DB::transaction(function () use ($template) {
            $automation = Automation::firstOrCreate(['template' => $template]);
            if ($automation->version_id === null) {
                $automation->publish(self::definition($template));
            }

            return $automation;
        });
    }

    /**
     * Apply the draft and turn it on. Check Readiness first.
     *
     * @return string what happened, for the seller
     */
    public static function turnOn(Automation $automation): string
    {
        return DB::transaction(function () use ($automation) {
            $wasActive = $automation->active;
            $replaced = self::replaced($automation, Draft::definition($automation->currentDraft()));
            if ($automation->draft !== null) {
                $before = $automation->version?->definition['start'];
                $automation->publish(Draft::definition($automation->draft));
                $automation->fill(['name' => $automation->title(), 'template' => null, 'draft' => null]);
                if ($before !== null && $before != $automation->version->definition['start']) {
                    // It waits for something else now: orders from before must not start it.
                    $automation->activated_at = now();
                }
                $automation->save();
            }
            self::activate($automation);

            return __($wasActive ? 'automations.list.changed' : 'automations.list.turned_on', ['name' => $automation->title()])
                .($replaced === [] ? '' : ' '.__('automations.list.replaced', ['name' => implode(', ', $replaced)]));
        });
    }

    /**
     * The active automations that this one would turn off: a customer is asked to confirm only once.
     *
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    public static function replaced(Automation $automation, array $definition): array
    {
        if ($definition['start']['event'] !== 'order_received' || ! in_array('ask', array_column($definition['steps'], 'do'), true)) {
            return [];
        }

        return Automation::with('version')->where('active', true)->whereKeyNot($automation->id)->get()
            ->filter(fn (Automation $other) => $other->definition()->asksNewOrders() && $other->definition()->meetsStoresOf(new Definition($definition)))->map->title()->values()->all();
    }

    public static function activate(Automation $automation): void
    {
        DB::transaction(function () use ($automation) {
            if ($automation->definition()->asksNewOrders()) {
                // The new one replaces the old one. Its started runs still finish.
                Automation::with('version')->where('active', true)->whereKeyNot($automation->id)->get()
                    ->filter(fn (Automation $other) => $other->definition()->asksNewOrders() && $other->definition()->meetsStoresOf($automation->definition()))
                    ->each(fn (Automation $other) => $other->update(['active' => false]));
            }
            $automation->update(['active' => true, 'activated_at' => $automation->active ? $automation->activated_at : now()]);
            // Meta reads the texts now, not when the first customer waits.
            Connection::whatsapp()?->usable() && SyncWhatsapp::dispatch($automation->seller_id)->afterCommit();
        });
    }
}
