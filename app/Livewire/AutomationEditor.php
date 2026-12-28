<?php

namespace App\Livewire;

use App\Automations\Definition;
use App\Automations\Draft;
use App\Automations\Readiness;
use App\Automations\Starters;
use App\Automations\Summary;
use App\Automations\Templates;
use App\Automations\Words;
use App\Couriers\Couriers;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Models\Automation;
use App\Models\Connection;
use App\Models\Seller;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Every change is saved at once in the draft. The browser can only fill in $form: the server
 * decides what it means for the part that is open, so nothing else can enter an automation.
 */
#[Layout('components.layout', ['nav' => true])]
class AutomationEditor extends Component
{
    #[Locked]
    public int $automationId;

    /** @var array<string, mixed> */
    #[Locked]
    public array $draft;

    /** "when", "add", "add-condition", "condition.{id}" or "step.{id}" */
    #[Locked]
    public string $panel = '';

    /** The seller asked to turn it on: problems are shown from now on. */
    #[Locked]
    public bool $checked = false;

    /** Something changed in the open panel: its own problem may be shown. */
    #[Locked]
    public bool $touched = false;

    #[Locked]
    public string $savedAt = '';

    /** Read aloud after a step has moved. */
    #[Locked]
    public string $spoken = '';

    /** @var array<string, mixed> what the seller had written before choosing a ready-made text */
    #[Locked]
    public array $before = [];

    public string $name = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(int $automation): void
    {
        $found = Automation::findOrFail($automation);
        $this->automationId = $found->id;
        $this->name = $found->title();
        $this->draft = $found->currentDraft();
        $this->checked = request()->boolean('verifier');
    }

    /** Never rewrites the field: the seller may still be typing. */
    public function updatedName(): void
    {
        $this->validate(['name' => ['required', 'string', 'max:80']]);
        $this->automation()->update(['name' => trim($this->name)]);
        $this->savedAt = $this->time();
    }

    public function open(string $panel): void
    {
        abort_unless(in_array($panel, ['when', 'stores', 'add', 'add-condition'], true) || $this->position($panel) !== null, 404);
        $this->panel = $panel;
        $this->touched = false;
        $this->before = [];
        $this->form = $this->formFor($panel);
        $this->dispatch('panel-open');
    }

    public function updatedForm(): void
    {
        $this->touched = true;
        match (true) {
            $this->panel === 'when' => $this->draft['start'] = $this->readStart(),
            $this->panel === 'stores' => $this->readStores(),
            str_starts_with($this->panel, 'condition.') => $this->change('conditions', $this->readCondition(...)),
            str_starts_with($this->panel, 'step.') => $this->change('steps', $this->readStep(...)),
            default => null,
        };
        $this->save();
    }

    public function useStarter(int $i): void
    {
        $starter = Starters::for($this->part()['do'] ?? '', $this->event())[$i] ?? abort(404);
        if ($this->before === [] && trim($this->text('text')) !== '') {
            $this->before = $this->form;
        }
        // The optional buttons stay the seller's choice: only their language follows.
        $buttons = array_filter($starter['buttons'], fn (string $button) => ! in_array($button, ['call', 'change'], true) || $this->text($button) !== '', ARRAY_FILTER_USE_KEY);
        $this->form = ['text' => Words::show($starter['text'])] + $buttons + $this->form;
        $this->updatedForm();
    }

    public function undoStarter(): void
    {
        abort_if($this->before === [] || $this->part() === null, 404);
        $this->form = $this->before;
        $this->before = [];
        $this->updatedForm();
    }

    public function addStep(string $do): void
    {
        abort_unless(in_array($do, Definition::stepNames(), true) && count($this->draft['steps']) < Definition::MAX_STEPS, 404);
        $this->draft['steps'][] = $step = Draft::step($do, $this->draft);
        $this->save();
        $this->open("step.{$step['id']}");
    }

    public function addCondition(string $field): void
    {
        abort_unless(in_array($field, Definition::FIELDS, true) && count($this->draft['conditions']) < Definition::MAX_CONDITIONS, 404);
        $this->draft['conditions'][] = $condition = Draft::condition($field, (string) $this->seller()->shop_city);
        $this->save();
        $this->open("condition.{$condition['id']}");
    }

    public function remove(): void
    {
        $i = $this->position($this->panel);
        abort_if($i === null, 404);
        $list = str_starts_with($this->panel, 'step.') ? 'steps' : 'conditions';
        array_splice($this->draft[$list], $i, 1);
        $this->panel = '';
        $this->save();
        $this->dispatch('panel-close', focus: $list === 'steps' ? 'add' : 'add-condition');
    }

    /** Up is -1, down is 1. */
    public function move(string $step, int $by): void
    {
        $i = $this->position("step.$step");
        if ($i !== null && in_array($by, [-1, 1], true)) {
            $this->sort($step, $i + $by);
            $this->dispatch('step-moved', step: $step, by: $by);
        }
    }

    public function sort(string $step, int $position): void
    {
        $from = $this->position("step.$step");
        if ($from === null || $position < 0 || $position >= count($this->draft['steps'])) {
            return;
        }
        $moved = array_splice($this->draft['steps'], $from, 1);
        array_splice($this->draft['steps'], $position, 0, $moved);
        $this->spoken = __('editor.moved', ['position' => $position + 1, 'total' => count($this->draft['steps'])]);
        $this->save();
    }

    /** Turn it on, or give an active one its changes. */
    public function apply()
    {
        $this->checked = true;
        if (Readiness::problems($this->draft) !== []) {
            $this->dispatch('focus-on', on: 'problems');

            return null;
        }
        session()->flash('success', Templates::turnOn($this->automation()));

        return $this->redirectRoute('automations');
    }

    /** Back to the version that runs. */
    public function forget(): void
    {
        $automation = $this->automation();
        abort_if($automation->version_id === null, 404);
        $automation->update(['draft' => null]);
        $this->draft = $automation->currentDraft();
        $this->reset('panel', 'checked', 'savedAt', 'form');
    }

    public function render()
    {
        $automation = $this->automation();
        $problems = Readiness::problems($this->draft);
        $connected = Connection::usableCouriers();
        $usual = $connected[(string) $this->seller()->courier] ?? null;

        return view('livewire.automation-editor', [
            'automation' => $automation,
            // From the database, never from the screen
            'sentence' => Summary::sentence($automation->currentDraft()),
            'changed' => $automation->draft !== null,
            'problems' => $problems,
            'shown' => $this->checked ? $problems : [],
            'replaced' => Templates::replaced($automation, Draft::definition($this->draft)),
            'event' => $this->event(),
            'part' => $this->part(),
            'steps' => array_filter(Definition::stepNames(), fn ($do) => ! ($do === 'create_parcel' && in_array($do, array_column($this->draft['steps'], 'do'), true)) && Readiness::fits($do, $this->event())),
            'couriers' => array_map(fn (Connection $one) => $one->name(), $connected),
            'usual' => $usual?->name(),
            'stores' => $this->stores(),
            'example' => isset($this->part()['text']) ? Words::example($this->part()['text'], $this->seller(), $this->part()['do'] === 'alert_seller') : null,
        ])->title(__('editor.title'));
    }

    private function automation(): Automation
    {
        return Automation::findOrFail($this->automationId);
    }

    private function event(): ?OrderEventType
    {
        return OrderEventType::tryFrom((string) $this->draft['start']['event']);
    }

    private function seller(): Seller
    {
        return Auth::user();
    }

    private function time(): string
    {
        return now()->timezone(config('myflow.timezone'))->format('H:i');
    }

    private function save(): void
    {
        $this->automation()->saveDraft($this->draft);
        $this->savedAt = $this->time();
    }

    private function position(string $panel): ?int
    {
        [$kind, $id] = [...explode('.', $panel), ''];
        $i = array_search($id, array_column($this->draft[$kind === 'step' ? 'steps' : 'conditions'], 'id'), true);

        return $i === false || ! in_array($kind, ['step', 'condition'], true) ? null : $i;
    }

    /** @return array<string, mixed>|null the condition or step in the panel */
    private function part(): ?array
    {
        $i = $this->position($this->panel);

        return $i === null ? null : $this->draft[str_starts_with($this->panel, 'step.') ? 'steps' : 'conditions'][$i];
    }

    private function change(string $list, callable $read): void
    {
        if (($i = $this->position($this->panel)) !== null) {
            $this->draft[$list][$i] = $read($this->draft[$list][$i]);
        }
    }

    // From the draft to the fields

    /** @return array<string, mixed> */
    private function formFor(string $panel): array
    {
        $part = $panel === 'when' ? $this->draft['start'] : $this->part();
        $time = function (?int $minutes) {
            [$amount, $unit] = $minutes === null ? ['', 'hours'] : Summary::unit($minutes);

            return ['amount' => (string) $amount, 'unit' => $unit];
        };

        return match (true) {
            $panel === 'stores' => ['all' => isset($this->draft['stores']) ? '0' : '1', 'ids' => array_map(strval(...), $this->draft['stores'] ?? [])],
            $part === null => [],
            $panel === 'when' => ['event' => (string) $part['event']] + $time($part['after_minutes'] ?? 120),
            isset($part['field']) => ['is' => $part['is'], 'value' => match ($part['field']) {
                'city' => implode(', ', $part['value']),
                'status' => $part['value'],
                'total' => str_replace('.', ',', (string) $part['value']),
                default => (string) $part['value'],
            }],
            $part['do'] === 'wait' => $time($part['minutes']),
            $part['do'] === 'create_parcel' => ['courier' => $part['courier'] ?? ''],
            $part['do'] === 'change_status' => ['to' => $part['to']],
            $part['do'] === 'ask' => ['text' => Words::show($part['text']), 'yes' => $part['yes'], 'no' => $part['no'], 'change' => $part['change'] ?? '', 'call' => $part['call'] ?? '', 'wait' => $part['wait_for_answer'] ? '1' : '0'],
            default => ['text' => Words::show($part['text'])],
        };
    }

    // From the fields to the draft. Anything unreadable becomes empty, and the seller is told.

    private function text(string $field, int $max = 1500): string
    {
        $value = $this->form[$field] ?? '';

        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    private function minutes(): ?int
    {
        $amount = $this->text('amount');
        $size = ['minutes' => 1, 'hours' => 60, 'days' => 1440][$this->text('unit')] ?? 60;

        return ctype_digit($amount) && strlen($amount) <= 6 && (int) $amount > 0 ? (int) $amount * $size : null;
    }

    /** All of them, even those connected later, or only the ones ticked. */
    private function readStores(): void
    {
        if ($this->text('all') !== '0') {
            unset($this->draft['stores']);

            return;
        }
        $ticked = is_array($this->form['ids'] ?? null) ? $this->form['ids'] : [];
        $this->draft['stores'] = array_values(array_filter(array_keys($this->stores()), fn (int $id) => in_array((string) $id, array_map(fn ($one) => is_scalar($one) ? (string) $one : '', $ticked), true)));
    }

    /** @return array<int, string> the seller's stores, and those already chosen even if disconnected since */
    private function stores(): array
    {
        return Connection::stores()->filter(fn (Connection $store) => $store->hasAccess() || in_array($store->id, $this->draft['stores'] ?? [], true))
            ->mapWithKeys(fn (Connection $store) => [$store->id => $store->name()])->all();
    }

    /** @return array<string, mixed> */
    private function readStart(): array
    {
        $event = OrderEventType::tryFrom($this->text('event'));

        return ['event' => $event?->value] + ($event === OrderEventType::NoAnswer ? ['after_minutes' => $this->minutes()] : []);
    }

    /**
     * @param  array<string, mixed>  $condition
     * @return array<string, mixed>
     */
    private function readCondition(array $condition): array
    {
        $number = str_replace([' ', "\u{a0}", ','], ['', '', '.'], $this->text('value'));
        $statuses = is_array($this->form['value'] ?? null) ? array_filter($this->form['value'], is_string(...)) : [];

        return match ($condition['field']) {
            'total' => ['is' => $this->text('is') === 'at_most' ? 'at_most' : 'at_least', 'value' => is_numeric($number) ? $number + 0 : null],
            'city' => ['value' => array_values(array_unique(array_filter(array_map(trim(...), preg_split('/[,;\n]/', $this->text('value'))))))],
            'product' => ['value' => $this->text('value')],
            'status' => ['value' => array_values(array_intersect(array_column(OrderStatus::cases(), 'value'), $statuses))],
        } + $condition;
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private function readStep(array $step): array
    {
        $new = match ($step['do']) {
            'wait' => ['minutes' => $this->minutes()],
            'change_status' => in_array($this->text('to'), ['to_call', 'confirmed', 'cancelled'], true) ? ['to' => $this->text('to')] : [],
            'create_parcel' => in_array($this->text('courier'), Couriers::codes(), true) ? ['courier' => $this->text('courier')] : [],
            'ask' => ['text' => Words::read($this->text('text')), 'yes' => $this->text('yes', 100), 'no' => $this->text('no', 100), 'wait_for_answer' => $this->text('wait') !== '0']
                + array_filter(['change' => $this->text('change', 100), 'call' => $this->text('call', 100)], fn (string $text) => $text !== ''),
            default => ['text' => Words::read($this->text('text'))],
        };

        // What is optional disappears when it is emptied.
        return $new + array_diff_key($step, ['courier' => 1, 'call' => 1, 'change' => 1]);
    }
}
