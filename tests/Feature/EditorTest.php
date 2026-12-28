<?php

namespace Tests\Feature;

use App\Automations\Definition;
use App\Automations\Draft;
use App\Automations\Readiness;
use App\Automations\Summary;
use App\Automations\Templates;
use App\Enums\OrderEventType;
use App\Livewire\AutomationEditor;
use App\Livewire\Automations;
use App\Livewire\NewAutomation;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\AutomationVersion;
use App\Models\Connection;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\FakeOrder;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class EditorTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        $this->seller = Seller::factory()->create(['shop_name' => 'Boutique Essai', 'shop_city' => 'Rabat'])->fresh();
        $this->actingAs($this->seller);
    }

    private function connect(string $company): void
    {
        Connection::create(['kind' => 'courier', 'company' => $company, 'credentials' => ['key' => 'x', 'customer_number' => '4210'], 'simulated' => true])
            ->succeeded(true);
        $this->seller->update(['courier' => $this->seller->courier ?? $company]);
    }

    private function edit(array $definition = Draft::EMPTY): Testable
    {
        return Livewire::test(AutomationEditor::class, ['automation' => Draft::create('Mon essai', $definition)->id]);
    }

    private function stepAt(Testable $editor, int $i): string
    {
        return 'step.'.$editor->get('draft')['steps'][$i]['id'];
    }

    public function test_every_ready_made_automation_opens_complete_with_a_french_sentence(): void
    {
        $this->connect('demo_a');
        foreach (Templates::LIBRARY as $template) {
            Livewire::test(NewAutomation::class)->assertSee(__("automations.$template.text"))->call('choose', $template)->assertRedirect();
            $automation = Automation::latest('id')->first();
            $this->assertFalse($automation->active);
            $this->assertSame([], Readiness::problems($automation->currentDraft()), $template);
            foreach ([true, false] as $quotes) {
                $this->assertDoesNotMatchRegularExpression('/editor\.|[{}_]/', Summary::sentence($automation->currentDraft(), $quotes));
            }
        }
        Livewire::test(NewAutomation::class)->call('choose', '../secret')->assertNotFound();
    }

    public function test_the_sentence_says_exactly_what_is_saved(): void
    {
        // Without the French hard spaces
        $say = fn (array $definition, bool $quotes = true) => str_replace("\u{a0}", ' ', Summary::sentence($definition, $quotes));
        $this->assertSame('Quand une commande arrive, demander au client de répondre oui ou non, s’il dit oui, expédier la commande avec votre livreur habituel.',
            $say(Templates::definition('confirm_ship'), quotes: false));
        $this->assertSame('Quand le client n’a pas répondu après 3 heures, demander au client de répondre oui ou non, puis attendre 3 heures, sans réponse, marquer la commande « À appeler », puis vous alerter.',
            $say(Templates::definition('remind'), quotes: false));
        $this->assertSame('Quand le colis est livré, seulement si la ville est Rabat, Salé ou Fès et si le montant est d’au moins 1 250,5 DH, attendre 1 jour, puis envoyer au client : « Merci [nom du client] ».',
            $say(['start' => ['event' => 'delivered'], 'conditions' => [['field' => 'city', 'is' => 'one_of', 'value' => ['Rabat', 'Salé', 'Fès']], ['field' => 'total', 'is' => 'at_least', 'value' => 1250.5]],
                'steps' => [['do' => 'wait', 'minutes' => 1440], ['do' => 'send_message', 'text' => 'Merci {client}']]]));
        $this->assertSame('Quand (moment à choisir), rien ne se passe pour le moment.', $say(Draft::EMPTY));
    }

    public function test_from_zero_each_choice_is_saved_and_the_problems_are_shown_beside_their_part(): void
    {
        Livewire::test(NewAutomation::class)->call('fromZero')->assertRedirect();
        $automation = Automation::sole();
        $editor = Livewire::test(AutomationEditor::class, ['automation' => $automation->id])
            ->assertDontSee(__('automations.errors.no_event'))
            ->call('apply')->assertNoRedirect()->assertSee(__('automations.errors.no_event'))->assertSee(__('automations.errors.no_step'));
        $this->assertFalse($automation->fresh()->active);

        $editor->call('open', 'when')->set('form.event', 'delivered')
            ->call('open', 'add-condition')->call('addCondition', 'city')->assertSet('form.value', 'Rabat')
            ->set('form.value', ' Rabat, Salé ,, Rabat')
            ->call('open', 'add')->call('addStep', 'wait')->assertSet('form', ['amount' => '2', 'unit' => 'hours'])
            ->set('form.unit', 'days')
            ->call('open', 'add')->call('addStep', 'send_message')->assertSet('form.text', 'Merci [nom du client] pour votre commande chez [ma boutique]. À bientôt !')
            ->assertSee('Merci Client Essai pour votre commande chez Boutique Essai.')
            ->set('form.text', 'Merci [nom du client] !');

        $this->assertSame(['start' => ['event' => 'delivered'], 'conditions' => [['value' => ['Rabat', 'Salé'], 'field' => 'city', 'is' => 'one_of']],
            'steps' => [['minutes' => 2880, 'do' => 'wait'], ['text' => 'Merci {client} !', 'do' => 'send_message']]], Draft::definition($automation->fresh()->draft));

        // Left and opened again
        Livewire::test(AutomationEditor::class, ['automation' => $automation->id])->assertSee('attendre 2 jours')->set('name', 'Mes mercis')->call('apply')->assertRedirect(route('automations'));
        $automation->refresh();
        $this->assertTrue($automation->active);
        $this->assertNull($automation->draft);
        $this->assertSame('Mes mercis', $automation->title());
    }

    public function test_an_active_one_keeps_working_until_the_changes_are_applied(): void
    {
        $automation = Templates::for('thanks');
        Templates::activate($automation);
        $before = $automation->fresh()->version_id;

        $editor = Livewire::test(AutomationEditor::class, ['automation' => $automation->id])->assertDontSee(__('editor.pending_title'))->assertDontSee(__('editor.apply'));
        $editor->call('open', $this->stepAt($editor, 0))->set('form.amount', '5')->assertSee(__('editor.pending_title'))->assertSee('attendre 5 heures');
        $this->assertSame([$before, true], [$automation->fresh()->version_id, $automation->fresh()->active]);
        Livewire::test(Automations::class)->assertSee(__('automations.list.pending'))->assertSee('attendre 2 heures');

        // Typed back, there is nothing left to apply
        $editor->set('form.amount', '2')->assertDontSee(__('editor.pending_title'));
        $this->assertNull($automation->fresh()->draft);

        $editor->set('form.amount', '5')->call('forget')->assertSee('attendre 2 heures');
        $editor->call('open', $this->stepAt($editor, 0))->set('form.amount', '5')->call('apply')->assertRedirect(route('automations'));
        $this->assertSame(300, $automation->fresh()->definition()->steps()[0]['minutes']);
        $this->assertSame(2, AutomationVersion::count());
        $this->assertTrue($automation->fresh()->active);
        // The guided setup would otherwise believe it is still the ready-made one
        $this->assertNull($automation->fresh()->template);
    }

    public function test_steps_move_and_never_leave_the_list(): void
    {
        $editor = $this->edit(Templates::definition('confirm_remind'));
        $order = fn () => array_column($editor->get('draft')['steps'], 'do');
        $first = $editor->get('draft')['steps'][0]['id'];
        $editor->call('move', $first, 1);
        $this->assertSame(['wait', 'ask', 'ask', 'wait', 'change_status', 'alert_seller'], $order());
        $editor->assertSee(__('editor.moved', ['position' => 2, 'total' => 6]));
        $editor->call('sort', $first, 5);
        $this->assertSame('ask', $order()[5]);
        $editor->call('move', $first, 1)->call('sort', $first, 99)->call('sort', $first, -1)->call('move', $first, -5)->call('sort', 'unknown', 0);
        $this->assertSame('ask', $order()[5]);
        $this->assertSame($order(), array_column(Automation::sole()->draft['steps'], 'do'));

        $editor->call('open', "step.$first")->call('remove');
        $this->assertCount(5, $order());
    }

    public function test_shipping_uses_the_usual_company_or_another_connected_one(): void
    {
        $editor = $this->edit(Templates::definition('confirm_ship'));
        $step = $this->stepAt($editor, 1);
        $editor->call('open', $step)->assertSee(__('editor.courier.none'))->assertSee(route('settings.connect'))
            ->call('apply')->assertSee(__('editor.problems.no_courier'));

        $this->connect('demo_a');
        $this->connect('demo_b');
        $editor = $this->edit(Templates::definition('confirm_ship'));
        $step = $this->stepAt($editor, 1);
        $editor->call('open', $step)->assertSee(__('editor.courier.usual', ['company' => 'Livreur Démo A']))
            ->set('form.courier', 'demo_b')->assertSee('expédier la commande avec Livreur Démo B');
        $this->assertSame('demo_b', $editor->get('draft')['steps'][1]['courier']);
        $editor->set('form.courier', 'inconnu');
        $this->assertArrayNotHasKey('courier', $editor->get('draft')['steps'][1]);

        $editor->set('form.courier', 'demo_b');
        Connection::where('company', 'demo_b')->delete();
        $editor->call('apply')->assertNoRedirect()->assertSee(__('editor.problems.courier_off'));
    }

    public function test_what_could_never_work_is_said_before_turning_on(): void
    {
        $this->connect('demo_a');
        $says = function (string $event, array ...$steps) {
            $draft = Draft::from(['start' => ['event' => $event] + ($event === 'no_answer' ? ['after_minutes' => 60] : []), 'conditions' => [], 'steps' => $steps]);

            return array_values(Readiness::problems($draft));
        };
        $ship = ['do' => 'create_parcel'];
        $text = fn ($text) => ['do' => 'send_message', 'text' => $text];
        $ask = fn ($wait) => ['do' => 'ask', 'text' => 'Oui ?', 'yes' => 'Oui', 'no' => 'Non', 'wait_for_answer' => $wait];
        $problem = fn (string $key) => [__("editor.problems.$key")];

        $this->assertSame([], $says('customer_confirmed', $ship));
        $this->assertSame([], $says('order_received', ['do' => 'change_status', 'to' => 'confirmed'], $ship, $text('{suivi}')));
        $this->assertSame($problem('not_confirmed'), $says('order_received', $ship));
        $this->assertSame($problem('not_confirmed'), $says('order_received', $ask(false), $ship));
        $this->assertSame($problem('cancelled'), $says('customer_cancelled', $ship));
        $this->assertSame($problem('no_tracking'), $says('order_received', $text('{suivi}')));
        $this->assertSame($problem('unknown_word'), $says('delivered', $text('Merci [nom du clien]')));
        $this->assertSame($problem('status_too_late'), $says('delivered', ['do' => 'change_status', 'to' => 'cancelled']));
        $this->assertSame([__('automations.errors.no_text'), __('automations.errors.wait_last')], $says('delivered', $text(''), ['do' => 'wait', 'minutes' => 60]));
        $this->assertSame([__('automations.errors.time')], $says('delivered', ['do' => 'wait', 'minutes' => null], $text('Merci')));
    }

    public function test_every_choice_offered_makes_a_working_automation(): void
    {
        $this->connect('demo_a');
        foreach (OrderEventType::cases() as $event) {
            $editor = $this->edit()->call('open', 'when')->set('form.event', $event->value);
            foreach (Definition::FIELDS as $field) {
                $editor->call('open', 'add-condition')->call('addCondition', $field)->set('form.value', match ($field) {
                    'total' => '1 250,50', 'status' => ['received'], default => 'Rabat'
                });
            }
            $asks = Readiness::fits('ask', $event);
            foreach ([...($asks ? ['ask'] : []), 'send_message', ...($event === OrderEventType::CustomerConfirmed || $asks ? ['create_parcel'] : []), 'wait', 'alert_seller'] as $do) {
                $editor->call('open', 'add')->assertSee(__("editor.help.$do"))->call('addStep', $do);
            }
            $editor->call('apply');
            $this->assertTrue(Automation::latest('id')->first()->active, $event->value.' '.implode(' ', Readiness::problems($editor->get('draft'))));
        }
    }

    public function test_the_list_turns_on_duplicates_and_deletes(): void
    {
        $this->connect('demo_a');
        $first = Templates::for('confirm_only');
        $second = Templates::for('confirm_ship');
        $list = Livewire::test(Automations::class)->call('toggle', $first->id)->assertSee(__('automations.list.turned_on', ['name' => $first->title()]));
        $this->order();
        $list->call('toggle', $second->id)->assertSee(__('automations.list.replaced', ['name' => $first->title()]));
        $this->assertSame([$second->id], Automation::where('active', true)->pluck('id')->all());
        $list->assertSee('1 commande traitée')->assertSee('Aucune commande traitée')->call('toggle', $second->id);
        $this->assertSame(0, Automation::where('active', true)->count());

        $list->call('duplicate', $first->id)->call('duplicate', $first->id)->assertSee('Copie de Confirmer seulement (2)');
        $this->assertSame([false, null], [Automation::latest('id')->first()->active, Automation::latest('id')->first()->template]);

        $list->call('toggle', $first->id)->call('delete', $first->id)->assertSee(__('automations.list.deleted', ['name' => 'Confirmer seulement']));
        $this->assertNull(Automation::find($first->id));
        $this->assertSame(1, AutomationRun::count());
        // The guided setup can offer it again
        $this->assertNotSame($first->id, Templates::for('confirm_only')->id);
    }

    public function test_an_unfinished_one_opens_instead_of_turning_on(): void
    {
        $draft = Draft::create('Vide', Draft::EMPTY);
        Livewire::test(Automations::class)->call('toggle', $draft->id)->assertRedirect(route('automations.edit', ['automation' => $draft->id, 'verifier' => 1]));
        $this->get(route('automations.edit', ['automation' => $draft->id, 'verifier' => 1]))->assertOk()->assertSee(__('automations.errors.no_event'));
    }

    public function test_the_browser_cannot_put_anything_else_in_an_automation(): void
    {
        $editor = $this->edit(Templates::definition('thanks'));
        $step = $this->stepAt($editor, 0);
        $editor->call('open', $step)->set('form', ['amount' => ['x'], 'unit' => 'years', 'do' => 'delete_all', 'id' => 'hacked']);
        $this->assertSame(['minutes' => null, 'id' => substr($step, 5), 'do' => 'wait'], $editor->get('draft')['steps'][0]);
        $editor->call('addStep', 'delete_all')->assertNotFound();
        $this->edit()->call('open', 'step.other')->assertNotFound();
        $this->edit()->call('open', 'when')->set('form.event', 'unknown')->assertSet('draft.start', ['event' => null]);
    }

    public function test_another_sellers_automations_stay_out_of_reach(): void
    {
        $mine = Draft::create('Secret de Boutique Essai', Templates::definition('thanks'));
        $editor = Livewire::test(AutomationEditor::class, ['automation' => $mine->id]);
        $this->get(route('automations.edit', $mine->id))->assertOk();
        $this->get('/automatisations')->assertSee('Secret de Boutique Essai');

        $other = Seller::factory()->create()->fresh();
        $this->actingAs($other);
        app(Tenant::class)->run($other->id, function () use ($mine, $editor) {
            $this->get(route('automations.edit', $mine->id))->assertNotFound();
            $this->get('/automatisations')->assertDontSee('Secret de Boutique Essai');
            foreach (['toggle', 'duplicate', 'delete'] as $action) {
                Livewire::test(Automations::class)->call($action, $mine->id)->assertNotFound();
            }
            // A page opened before changing account
            try {
                $editor->set('name', 'Volée')->assertNotFound();
            } catch (ModelNotFoundException) {
            }
            $this->assertSame(0, Automation::count());
        });
        $this->actingAs($this->seller);
        $this->assertSame('Secret de Boutique Essai', $mine->fresh()->name);
    }

    public function test_visitors_must_log_in(): void
    {
        auth()->logout();
        foreach (['/automatisations', '/automatisations/nouvelle', '/automatisations/1'] as $address) {
            $this->get($address)->assertRedirect('/connexion');
        }
    }

    private function order(): void
    {
        $store = Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x']]);
        app(OrderFlow::class)->receive(FakeOrder::make(), $store->id);
    }
}
