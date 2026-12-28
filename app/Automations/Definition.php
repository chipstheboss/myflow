<?php

namespace App\Automations;

use App\Couriers\Couriers;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\Text;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What an automation does, as plain data. Only the words listed here exist, and nothing in it is ever executed.
 */
final readonly class Definition
{
    public const MAX_STEPS = 8;

    public const MAX_CONDITIONS = 10;

    /** @var list<string> what a condition can look at */
    public const FIELDS = ['total', 'city', 'product', 'status'];

    public const MAX_WAIT = 14 * 24 * 60;

    /** The words a seller can put in a message, and nothing else. */
    public const PLACEHOLDERS = ['{client}', '{boutique}', '{commande}', '{produit}', '{total}', '{ville}', '{livreur}', '{suivi}'];

    public const MAX_TEXT = 1000;

    /** Answer buttons of a question. */
    public const MAX_BUTTON = 20;

    private const STEPS = [
        'send_message' => ['text'],
        'ask' => ['text', 'yes', 'no', 'wait_for_answer'],
        'wait' => ['minutes'],
        'change_status' => ['to'],
        'create_parcel' => [],
        'alert_seller' => ['text'],
    ];

    /** Every answer a question can offer, as the customer sees them from top to bottom. */
    private const ANSWERS = ['yes', 'no', 'change', 'call'];

    private const OPTIONAL = ['ask' => ['change', 'call'], 'create_parcel' => ['courier']];

    /** @param array{start: array<string, mixed>, conditions: list<array<string, mixed>>, steps: list<array<string, mixed>>} $data already validated */
    public function __construct(private array $data) {}

    public function event(): OrderEventType
    {
        return OrderEventType::from($this->data['start']['event']);
    }

    /** @return list<int>|null the chosen stores, or null for all of them */
    public function stores(): ?array
    {
        return $this->data['stores'] ?? null;
    }

    public function covers(int $store): bool
    {
        return $this->stores() === null || in_array($store, $this->stores(), true);
    }

    /** Whether both would handle the same order. */
    public function meetsStoresOf(self $other): bool
    {
        return $this->stores() === null || $other->stores() === null || array_intersect($this->stores(), $other->stores()) !== [];
    }

    public function noAnswerAfter(): int
    {
        return $this->data['start']['after_minutes'];
    }

    /** @return list<array<string, mixed>> */
    public function steps(): array
    {
        return $this->data['steps'];
    }

    public function has(string $step): bool
    {
        return in_array($step, array_column($this->data['steps'], 'do'), true);
    }

    /** The question sent for each new order. Two of them would ask the customer twice. */
    public function asksNewOrders(): bool
    {
        return $this->event() === OrderEventType::Received && $this->has('ask');
    }

    /** @return array{start: array<string, mixed>, conditions: list<array<string, mixed>>, steps: list<array<string, mixed>>} */
    public function data(): array
    {
        return $this->data;
    }

    /**
     * The conditions that this order does not meet, with what it has instead.
     *
     * @return list<array{condition: int, was: string}>
     */
    public function unmet(Order $order): array
    {
        return collect($this->data['conditions'])->reject(fn (array $condition) => $this->meets($order, $condition))
            ->map(fn (array $condition, int $i) => ['condition' => $i, 'was' => match ($condition['field']) {
                'total' => $order->amount(),
                'city' => trim($order->city),
                'product' => Text::products($order->items),
                'status' => $order->status->value,
            }])->values()->all();
    }

    /** @param array<string, mixed> $condition */
    private function meets(Order $order, array $condition): bool
    {
        return match ($condition['field'].'.'.$condition['is']) {
            'total.at_least' => (float) $order->total >= $condition['value'],
            'total.at_most' => (float) $order->total <= $condition['value'],
            'city.one_of' => in_array(Text::plain($order->city), array_map(Text::plain(...), $condition['value']), true),
            'product.contains' => collect($order->items)->contains(fn ($item) => str_contains(Text::plain($item['name']), Text::plain($condition['value']))),
            'status.one_of' => in_array($order->status->value, $condition['value'], true),
        };
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array<string, string> yes, no, then the optional ones
     */
    public static function buttons(array $step): array
    {
        return array_replace(array_intersect_key(array_flip(self::ANSWERS), $step), array_intersect_key($step, array_flip(self::ANSWERS)));
    }

    /** @return list<string> */
    public static function stepNames(): array
    {
        return array_keys(self::STEPS);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{start: array<string, mixed>, conditions: list<array<string, mixed>>, steps: list<array<string, mixed>>}
     *
     * @throws ValidationException
     */
    public static function validate(array $data): array
    {
        $data += ['conditions' => []];
        if ($problems = self::problems($data)) {
            throw ValidationException::withMessages($problems);
        }

        return ['start' => $data['start'], 'conditions' => $data['conditions'], 'steps' => $data['steps']] + (isset($data['stores']) ? ['stores' => $data['stores']] : []);
    }

    /**
     * Everything that is wrong, each with its place, such as "steps.2.text".
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function problems(array $data): array
    {
        $data += ['conditions' => []];
        $found = self::unknownKeys($data, ['start', 'conditions', 'steps', 'stores'], 'start') + self::check($data, [
            // Missing: every store, even the ones connected later.
            'stores' => ['sometimes', 'array', 'list', 'min:1', 'max:50'],
            'stores.*' => ['integer:strict', 'min:1', 'distinct'],
            'start' => ['required', 'array:event,after_minutes'],
            'start.event' => ['required', 'string', Rule::enum(OrderEventType::class)],
            'conditions' => ['array', 'list', 'max:'.self::MAX_CONDITIONS],
            'conditions.*' => ['array:field,is,value', 'required_array_keys:field,is'],
            'conditions.*.field' => ['string', Rule::in(self::FIELDS)],
            'steps' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_STEPS],
            'steps.*' => ['array', 'required_array_keys:do'],
            'steps.*.do' => ['string', Rule::in(self::stepNames())],
        ]);
        // Without a readable shape, the details mean nothing. A missing event or step is only a gap to fill.
        if (array_diff(array_keys($found), ['start.event', 'steps', 'stores']) !== [] || ! is_array($data['steps'] ?? null) || ! array_is_list($data['steps'])) {
            return $found;
        }

        $event = is_string($data['start']['event'] ?? null) ? OrderEventType::tryFrom($data['start']['event']) : null;
        $minutes = ['required', 'integer:strict', 'min:1', 'max:'.self::MAX_WAIT];
        $text = ['required', 'string'];
        $button = 'max:'.self::MAX_BUTTON;
        $rules = $event === null ? [] : ['start.after_minutes' => $event === OrderEventType::NoAnswer ? $minutes : ['missing']];

        foreach ($data['conditions'] as $i => $condition) {
            $rules["conditions.$i.is"] = ['required', 'string', Rule::in(['total' => ['at_least', 'at_most'], 'product' => ['contains']][$condition['field']] ?? ['one_of'])];
            $rules += match ($condition['field']) {
                'total' => ["conditions.$i.value" => ['required', 'numeric:strict', 'min:0', 'max:9999999']],
                'product' => ["conditions.$i.value" => ['required', 'string', 'max:100']],
                'city' => ["conditions.$i.value" => ['required', 'array', 'list', 'max:50'], "conditions.$i.value.*" => ['required', 'string', 'max:100']],
                'status' => ["conditions.$i.value" => ['required', 'array', 'list'], "conditions.$i.value.*" => ['string', Rule::enum(OrderStatus::class)]],
            };
        }

        foreach ($data['steps'] as $i => $step) {
            $found += self::unknownKeys($step, ['do', ...self::STEPS[$step['do']], ...(self::OPTIONAL[$step['do']] ?? [])], "steps.$i");
            $rules += match ($step['do']) {
                'send_message', 'alert_seller' => ["steps.$i.text" => $text],
                'ask' => [
                    "steps.$i.text" => $text, "steps.$i.yes" => ['required', 'string', $button],
                    "steps.$i.no" => ['required', 'string', $button, "different:steps.$i.yes"],
                    "steps.$i.change" => ['sometimes', 'required', 'string', $button, "different:steps.$i.yes", "different:steps.$i.no"],
                    "steps.$i.call" => ['sometimes', 'required', 'string', $button, "different:steps.$i.yes", "different:steps.$i.no", ...(isset($step['change']) ? ["different:steps.$i.change"] : [])],
                    "steps.$i.wait_for_answer" => ['required', 'boolean:strict'],
                ],
                'wait' => ["steps.$i.minutes" => $minutes],
                // Only what a seller could also do by hand: the rest is said by the courier.
                'change_status' => ["steps.$i.to" => ['required', Rule::in([OrderStatus::ToCall->value, OrderStatus::Confirmed->value, OrderStatus::Cancelled->value])]],
                // Without a company, the seller's rules decide.
                'create_parcel' => ["steps.$i.courier" => ['sometimes', 'string', Rule::in(Couriers::codes())]],
            };
        }
        $found += self::check($data, $rules, $data['conditions']);
        $found += self::texts($data['steps']);
        $found += self::order($event, array_column($data['steps'], 'do'));

        $texts = collect($data['steps'])->whereIn('do', ['send_message', 'ask'])->pluck('text')->filter();
        foreach ($texts->duplicates() as $i => $_) {
            $found += ["steps.$i" => __('automations.errors.same_text')];
        }

        return $found;
    }

    /**
     * @param  list<string>  $steps
     * @return array<string, string>
     */
    private static function order(?OrderEventType $event, array $steps): array
    {
        $found = [];
        foreach ($steps as $i => $step) {
            $message = match (true) {
                $step === 'create_parcel' && $event?->isAfterParcel() => 'parcel_exists',
                $step === 'create_parcel' && in_array('create_parcel', array_slice($steps, 0, $i), true) => 'one_parcel',
                $step === 'ask' && $event !== null && ! in_array($event, [OrderEventType::Received, OrderEventType::NoAnswer], true) => 'ask_too_late',
                $step === 'wait' && $i === count($steps) - 1 => 'wait_last',
                default => null,
            };
            if ($message !== null) {
                $found["steps.$i"] = __("automations.errors.$message");
            }
        }

        return $found;
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return array<string, string>
     */
    private static function texts(array $steps): array
    {
        $found = [];
        foreach ($steps as $i => $step) {
            if (! is_string($step['text'] ?? null)) {
                continue;
            }
            preg_match_all('/\{[^{}]*\}?/u', $step['text'], $words);
            $problem = match (true) {
                // Counted as the seller reads it, so that the counter on the screen says the same thing.
                mb_strlen(Words::show($step['text'])) > self::MAX_TEXT => 'long_text',
                array_diff($words[0], self::PLACEHOLDERS) !== [] => 'placeholder',
                default => null,
            };
            if ($problem !== null) {
                $found["steps.$i.text"] = __("automations.errors.$problem");
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $allowed
     * @return array<string, string>
     */
    private static function unknownKeys(array $data, array $allowed, string $at): array
    {
        return array_diff(array_keys($data), $allowed) === [] ? [] : [$at => __('automations.errors.unknown')];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  list<array<string, mixed>>  $conditions
     * @return array<string, string>
     */
    private static function check(array $data, array $rules, array $conditions = []): array
    {
        $say = fn (string $key, array $words = []) => __("automations.errors.$key", $words);
        $messages = [
            'steps.max' => $say('too_many_steps', ['max' => self::MAX_STEPS]), 'steps.required' => $say('no_step'), 'start.event.required' => $say('no_event'),
            'steps.*.text.required' => $say('no_text'), 'steps.*.no.different' => $say('same_buttons'), 'steps.*.call.different' => $say('same_buttons'), 'steps.*.change.different' => $say('same_buttons'),
            'stores.min' => $say('no_store'), 'steps.*.courier.in' => $say('no_company'), '*' => $say('unknown'),
        ];
        foreach (['required', 'integer', 'min', 'max'] as $rule) {
            $messages += ["steps.*.minutes.$rule" => $say('time'), "start.after_minutes.$rule" => $say('time'), "steps.*.yes.$rule" => $say('buttons'), "steps.*.no.$rule" => $say('buttons'), "steps.*.call.$rule" => $say('buttons'), "steps.*.change.$rule" => $say('buttons')];
        }
        foreach ($conditions as $i => $condition) {
            foreach (['required', 'numeric', 'min', 'max'] as $rule) {
                $messages += ["conditions.$i.value.$rule" => $say("no_{$condition['field']}"), "conditions.$i.value.*.$rule" => $say("no_{$condition['field']}")];
            }
        }

        return array_map(fn (array $all) => $all[0], Validator::make($data, $rules, $messages)->errors()->toArray());
    }
}
