<?php

namespace Tests\Feature;

use App\Automations\Definition;
use App\Automations\Draft;
use App\Automations\Engine;
use App\Automations\Templates;
use App\Automations\TestReport;
use App\Couriers\TestCourier;
use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\ParcelStatus;
use App\Livewire\Automations;
use App\Livewire\TestAutomation;
use App\Messaging\SimulatedMessenger;
use App\Models\Alert;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\AutomationVersion;
use App\Models\CityRule;
use App\Models\Connection;
use App\Models\Message;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\FakeOrder;
use App\Stores\IncomingOrder;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Couriers\SpyCourier;
use Tests\TestCase;

class TestModeTest extends TestCase
{
    use RefreshDatabase;

    /** Everything a test could damage. */
    private const TABLES = ['connections', 'orders', 'order_steps', 'order_events', 'automations', 'automation_versions', 'automation_runs', 'messages', 'parcels',
        'parcel_updates', 'alerts', 'courier_cities', 'city_rules', 'demo_parcels', 'sellers'];

    private Seller $seller;

    private Connection $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        Http::preventStrayRequests();
        $this->seller = Seller::factory()->create(['shop_name' => 'Boutique Essai', 'shop_city' => 'Rabat'])->fresh();
        $this->actingAs($this->seller);
        $this->store = Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x']]);
    }

    private function testing(array $definition, array $order = []): Testable
    {
        $page = Livewire::test(TestAutomation::class, ['automation' => Draft::create('Mon essai', $definition + ['conditions' => []])->id]);
        foreach ($order as $field => $value) {
            $page->set("form.$field", $value);
        }

        return $page->call('start')->assertHasNoErrors();
    }

    private function realOrder(string $number, array $with = []): Order
    {
        return app(OrderFlow::class)->receive(new IncomingOrder(...[
            'number' => $number, 'customerName' => 'Client Essai', 'customerPhone' => '+212600000000', 'city' => 'Rabat', 'address' => '1 rue de l’Exemple',
            'total' => '199.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']], 'isTest' => false, ...$with,
        ]), $this->store->id);
    }

    private function trial(): Order
    {
        return Order::whereNotNull('test_version_id')->latest('id')->firstOrFail();
    }

    private static function ask(bool $wait, array $more = []): array
    {
        return ['do' => 'ask', 'text' => 'Bonjour {client}, vous confirmez ?', 'yes' => 'Oui', 'no' => 'Non', 'wait_for_answer' => $wait] + $more;
    }

    private static function on(string $event, array ...$steps): array
    {
        return ['start' => ['event' => $event] + ($event === 'no_answer' ? ['after_minutes' => 180] : []), 'steps' => $steps];
    }

    /** Presses everything until nothing is left. */
    private function playToTheEnd(Testable $page, string $answer): void
    {
        for ($i = 0; $i < 20; $i++) {
            $report = new TestReport($this->trial());
            match (true) {
                $answer === 'silent' && $report->canStaySilent => $page->call('silent'),
                isset($report->answers[$answer]) => $page->call('reply', $answer),
                $report->answers !== [] => $page->call('reply', 'yes'),
                $report->moves !== [] => $page->call('move', collect($report->moves)->last()->value),
                default => $i = 20,
            };
        }
    }

    // Nobody real is ever contacted

    /** A real company is connected, usual, chosen by city and fixed in the automation, and real messages are on. */
    public function test_a_test_never_contacts_a_customer_or_a_company_and_changes_nothing_real(): void
    {
        $spy = SpyCourier::register();
        $spy->simulated = false;
        Connection::create(['kind' => 'courier', 'company' => 'spy', 'credentials' => ['key' => 'x'], 'cities' => $spy->cities([])])->succeeded();
        $this->seller->update(['courier' => 'spy']);
        CityRule::create(['city_key' => 'casablanca', 'city' => 'Casablanca', 'company' => 'spy']);
        $fixed = Draft::create('Livreur imposé', self::on('order_received', self::ask(true), ['do' => 'create_parcel', 'courier' => 'spy']) + ['conditions' => []]);
        Templates::turnOn($fixed);

        // The proof that both are really there: a real order does reach them.
        $real = $this->realOrder('EL-1');
        app(OrderFlow::class)->customerReplied($real, true);
        $this->assertSame(["MF-{$real->id}"], $spy->made);
        config(['myflow.messenger' => 'real']);
        $this->assertThrows(fn () => $this->realOrder('EL-2'), InvalidArgumentException::class);
        $this->assertSame(['sent'], Message::pluck('status')->all());

        $before = $this->snapshot();
        $known = Message::pluck('id');
        $definitions = [self::on('order_received', self::ask(true, ['call' => 'Appelez-moi']), ['do' => 'create_parcel', 'courier' => 'spy'], ['do' => 'wait', 'minutes' => 5], ['do' => 'send_message', 'text' => '{suivi} {livreur}']),
            self::on('no_answer', self::ask(true), ['do' => 'create_parcel', 'courier' => 'spy']),
            ...array_map(Templates::definition(...), array_unique([...Templates::LIBRARY, ...Templates::SETUP])),
            ...array_map(fn ($event) => self::on($event->value, ['do' => 'send_message', 'text' => 'Bonjour {client} {livreur}'], ['do' => 'alert_seller', 'text' => '{client}']), OrderEventType::cases())];
        foreach ($definitions as $definition) {
            foreach (['yes', 'no', 'change', 'call', 'silent'] as $answer) {
                $this->playToTheEnd($this->testing($definition), $answer);
            }
        }

        $this->assertGreaterThan(30, Message::count() - $known->count());
        $this->assertSame(['sent'], Message::whereNotIn('id', $known)->distinct()->pluck('status')->all());
        $this->assertSame([[$spy->made[0]], [], 0], [$spy->made, $spy->cancelled, $spy->asked]);
        $this->assertGreaterThan(10, Parcel::where('company', TestCourier::CODE)->count());
        $this->assertSame(0, Parcel::where('order_id', '!=', $real->id)->where(fn ($query) => $query->where('company', '!=', TestCourier::CODE)->orWhereNotNull('connection_id'))->count());
        $this->assertSame(['+212600000000'], Order::distinct()->pluck('customer_phone')->all());
        Http::assertNothingSent();

        $this->assertSame($before, $this->snapshot());
        $this->get('/')->assertDontSee('ESSAI-');
        Livewire::test(Automations::class)->assertSee('2 commandes traitées');
    }

    public function test_the_page_opens_while_the_parcel_is_still_being_created(): void
    {
        $page = $this->testing(Templates::definition('confirm_ship'))->call('reply', 'yes');
        $this->trial()->parcel->update(['status' => 'creating', 'delivery_status' => null, 'tracking_number' => null]);
        $page->call('$refresh')->assertOk()->assertSee(__('test.safe'));
    }

    /** @return array<string, string> every row that existed before the first test, exactly as stored */
    private function snapshot(): array
    {
        static $known = [];
        $rows = [];
        foreach (self::TABLES as $table) {
            $known[$table] ??= DB::table($table)->pluck('id')->all();
            $rows[$table] = DB::table($table)->whereIn('id', $known[$table])->orderBy('id')->get()->toJson();
        }

        return $rows;
    }

    public function test_a_fake_order_can_never_become_real_nor_a_real_one_enter_the_test_mode(): void
    {
        $this->testing(Templates::definition('confirm_only'));
        try {
            $this->trial()->update(['is_test' => false]);
            $this->fail('became real');
        } catch (LogicException) {
        }
        $real = $this->realOrder('EL-1');
        foreach (['createTestParcel' => [], 'moveTestParcel' => [ParcelStatus::Delivered]] as $method => $more) {
            try {
                app(OrderFlow::class)->$method($real, ...$more);
                $this->fail("$method accepted a real order");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        try {
            app(Engine::class)->customerSilent($real);
            $this->fail('waits of a real order skipped');
        } catch (HttpException) {
        }
        $this->assertSame('received', $real->fresh()->status->value);

        // PostgreSQL refuses it too, whatever the code does
        $this->expectException(QueryException::class);
        DB::table('orders')->where('id', $real->id)->update(['test_version_id' => AutomationVersion::sole()->id]);
    }

    // The same engine

    public function test_a_test_and_a_real_order_do_exactly_the_same(): void
    {
        $spy = SpyCourier::register();
        Connection::create(['kind' => 'courier', 'company' => 'spy', 'credentials' => ['key' => 'x'], 'cities' => $spy->cities([])])->succeeded(true);
        $this->seller->update(['courier' => 'spy']);
        $messenger = new class extends SimulatedMessenger
        {
            public array $sent = [];

            public function send(Order $order, string $text, ?array $buttons, string $key, string $source = ''): ?string
            {
                $this->sent[$order->is_test ? 'test' : 'real'][] = [str_replace($order->number, 'N', $text), $buttons];

                return null;
            }
        };
        $this->app->instance(SimulatedMessenger::class, $messenger);

        $definition = self::on('order_received', self::ask(true, ['call' => 'Appelez-moi']), ['do' => 'create_parcel'], ['do' => 'send_message', 'text' => 'Commande {commande} : {produit}, {total}, {ville}'], ['do' => 'alert_seller', 'text' => 'Regardez {produit}']);
        $page = $this->testing($definition, ['client' => 'Client Essai', 'produit' => 'Montre', 'total' => '199', 'ville' => 'Rabat'])->call('reply', 'call')->call('reply', 'yes');
        Templates::turnOn(Automation::sole());
        $real = $this->realOrder('EL-1');
        app(OrderFlow::class)->customerAskedForCall($real);
        app(OrderFlow::class)->customerReplied($real, true);

        $this->assertCount(2, $messenger->sent['real']);
        $this->assertSame($messenger->sent['real'], $messenger->sent['test']);
        $this->assertSame(['yes' => 'Oui', 'no' => 'Non', 'call' => 'Appelez-moi'], $messenger->sent['real'][0][1]);
        [$test, $live] = AutomationRun::oldest('id')->get()->map(fn ($run) => [$run->status, $run->position, array_column($run->log, 'result')])->all();
        $this->assertSame($live, $test);
        $this->assertSame($real->fresh()->status, $this->trial()->status);
        $page->assertSee(__('test.finished'));

        // Only the engine sends messages and asks companies for parcels
        $callers = fn (string $call) => collect(File::allFiles(app_path()))->filter(fn ($file) => str_contains($file->getContents(), $call))->map->getFilename()->values()->all();
        $this->assertSame(['Engine.php'], $callers('->createParcel('));
        $this->assertSame(['Engine.php'], $callers('->messenger('));
    }

    // What the seller sees

    public function test_the_seller_answers_for_the_customer_and_moves_the_parcel(): void
    {
        $page = $this->testing(Templates::definition('confirm_ship'))
            ->assertSee(__('test.safe'))->assertSee('Cliente Essai')->assertSee('Confirmez-vous votre commande')->assertSee(__('test.awaiting.ask'))->assertDontSee(__('test.parcel.title'));
        $page->call('reply', 'yes')->assertSee(__('test.answer', ['answer' => __('messages.yes')]))->assertSee('Faux colis préparé')->assertSee(__('test.finished'))->assertSee(__('test.parcel.picked_up'));
        // Not possible yet: nothing moves
        $page->call('move', 'delivered');
        $this->assertSame(OrderStatus::ParcelCreated, $this->trial()->status);
        foreach (['picked_up' => 'shipped', 'out_for_delivery' => 'out_for_delivery', 'delivery_failed' => 'refused', 'returned' => 'returned'] as $move => $status) {
            $page->call('move', $move)->call('move', $move);
            $this->assertSame($status, $this->trial()->status->value);
        }
        $page->assertDontSee(__('test.parcel.title'))->call('move', 'teleported')->assertNotFound();

        $page = $this->testing(Templates::definition('confirm_ship'))->call('reply', 'no')->assertSee(__('test.stopped.cancelled'));
        $this->assertNull($this->trial()->parcel);
        $page->call('start')->assertSee(__('test.awaiting.ask'))->call('change')->assertSee(__('test.form.title'))->assertSet('form.client', 'Cliente Essai');
    }

    public function test_waits_are_skipped_and_the_customer_can_answer_after_each_reminder(): void
    {
        $page = $this->testing(Templates::definition('confirm_remind'))->assertSee(__('test.awaiting.wait'));
        $this->assertSame(1, Message::count());
        $page->call('silent')->assertSee('Attente sautée pour le test : 3 heures.')->assertSee(__('test.awaiting.wait'));
        $this->assertSame([2, 'awaiting_reply'], [Message::count(), $this->trial()->status->value]);
        $page->call('silent')->assertSee('ne répond pas pour la commande')->assertSee(__('test.finished'));
        $this->assertSame('to_call', $this->trial()->status->value);

        $this->testing(Templates::definition('confirm_remind'))->call('silent')->call('reply', 'yes')->assertSee(__('test.stopped.answered'))->assertSee(__('test.finished'));

        // Nothing to answer: the wait does not stop the test
        $this->testing(Templates::definition('thanks'))->assertSee(__('test.waiting_event'))->call('move', 'delivered')
            ->assertSee('Attente sautée pour le test : 2 heures.')->assertSee('Merci Cliente Essai');
        $this->assertSame(0, AutomationRun::where('status', 'waiting')->count());
    }

    /** The other tests run jobs at once. In real life, the page must keep refreshing until the worker is done. */
    public function test_the_page_refreshes_until_the_worker_has_continued(): void
    {
        $page = $this->testing(Templates::definition('confirm_remind'))->assertDontSeeHtml('wire:poll')->assertDontSee(__('test.stopped.other'));
        Queue::fake();
        $page->call('silent')->assertSeeHtml('wire:poll')->assertDontSee(__('test.client.silent'));
        $page->call('start')->assertSeeHtml('wire:poll')->assertSee(__('test.working'));
    }

    public function test_every_event_can_be_reached_and_a_missed_one_is_explained(): void
    {
        $press = ['customer_confirmed' => ['reply', 'yes'], 'customer_cancelled' => ['reply', 'no'], 'no_answer' => ['silent'], 'parcel_created' => ['move', 'created'],
            'out_for_delivery' => ['move', 'out_for_delivery'], 'delivered' => ['move', 'delivered'], 'delivery_failed' => ['move', 'delivery_failed'], 'parcel_returned' => ['move', 'returned']];
        foreach (OrderEventType::cases() as $event) {
            $page = $this->testing(self::on($event->value, ['do' => 'send_message', 'text' => "Voici {$event->value}"]));
            if ($event !== OrderEventType::Received) {
                $page->assertSee(__('test.waiting_event'))->call(...$press[$event->value]);
            }
            $page->assertSee(__('test.finished'));
            $this->assertSame("Voici {$event->value}", Message::latest('id')->first()->text);
        }
        $this->testing(self::on('customer_confirmed', ['do' => 'send_message', 'text' => 'Merci']))->call('reply', 'no')->assertSee(__('test.missed'))->assertSee(__('test.finished'));
    }

    public function test_it_says_which_condition_stopped_the_automation_and_why(): void
    {
        $conditions = [
            ['field' => 'total', 'is' => 'at_least', 'value' => 300], ['field' => 'city', 'is' => 'one_of', 'value' => ['Rabat']],
            ['field' => 'product', 'is' => 'contains', 'value' => 'montre'], ['field' => 'status', 'is' => 'one_of', 'value' => ['confirmed']],
        ];
        $definition = self::on('order_received', ['do' => 'send_message', 'text' => 'Bonjour']) + ['conditions' => $conditions];
        $page = $this->testing($definition, ['total' => '249,50', 'ville' => 'Rabat', 'produit' => '']);
        $page->assertSee('cette commande est à 249,50 DH')->assertSee(__('test.met'))->assertSee('cette commande n’a pas de produit')
            ->assertSee('à ce moment-là, la commande est « Reçue »')->assertSee(__('test.unmet_end'))->assertSee(__('test.finished'))->assertDontSee(__('test.client.title'));
        $this->assertSame([0, 'stopped', 'conditions'], [Message::count(), AutomationRun::sole()->status->value, AutomationRun::sole()->reason]);

        // A real order refused by its conditions still leaves no trace
        Templates::turnOn(Automation::sole());
        $this->realOrder('EL-1');
        $this->assertSame(1, AutomationRun::count());
    }

    public function test_missing_information_never_leaves_a_gap(): void
    {
        $this->testing(self::on('order_received', ['do' => 'send_message', 'text' => 'Bonjour {client} : {produit}, {ville}, {livreur}, {suivi}.'], ['do' => 'alert_seller', 'text' => 'Regardez {client}'],
            ['do' => 'change_status', 'to' => 'confirmed'], ['do' => 'create_parcel']), ['client' => ' ', 'produit' => '', 'ville' => '-'])
            ->assertSee('Bonjour cher client : votre article, votre ville, notre livreur, bientôt disponible.')->assertSee('Regardez un client sans nom')->assertSee(__('test.stopped.address_incomplete'));
        foreach (['', 'abc', '-5', '1e5', '12345678'] as $total) {
            Livewire::test(TestAutomation::class, ['automation' => Automation::sole()->id])->set('form.total', $total)->call('start')->assertHasErrors('form.total')->assertSet('orderId', null);
        }
    }

    public function test_the_draft_is_tested_without_touching_the_version_that_runs(): void
    {
        $automation = Templates::for('thanks');
        Templates::activate($automation);
        $draft = $automation->fresh()->currentDraft();
        $draft['steps'][1]['text'] = 'Mon nouveau texte';
        $automation->saveDraft($draft);
        $page = Livewire::test(TestAutomation::class, ['automation' => $automation->id])->assertSee(__('test.pending'))->call('start')->call('move', 'delivered')->assertSee('Mon nouveau texte');
        $page->call('start');
        $this->assertSame([$automation->version_id, true], [$automation->fresh()->version_id, $automation->fresh()->active]);
        $this->assertNotNull($automation->fresh()->draft);
        // One version for both tests, and publishing still counts from 1 to 2
        $this->assertSame([1, null], AutomationVersion::oldest('id')->pluck('number')->all());
        Templates::turnOn($automation->fresh());
        $this->assertSame(2, AutomationVersion::max('number'));

        // Nothing to run
        $empty = Draft::create('Vide', Draft::EMPTY);
        Livewire::test(TestAutomation::class, ['automation' => $empty->id])->assertRedirect(route('automations.edit', ['automation' => $empty->id, 'verifier' => 1]));
    }

    public function test_every_automation_has_its_button(): void
    {
        foreach ([Templates::for('thanks'), Draft::create('Vide', Draft::EMPTY)] as $automation) {
            $this->get('/automatisations')->assertSee(route('automations.test', $automation->id));
            $this->get(route('automations.edit', $automation->id))->assertSee(route('automations.test', $automation->id));
        }
    }

    // The third button

    public function test_a_customer_who_wants_a_call_is_no_longer_reminded_and_can_still_decide(): void
    {
        Templates::turnOn(Draft::create('Rappels', self::on('order_received', self::ask(false, ['call' => 'Appelez-moi']), ['do' => 'wait', 'minutes' => 60], ['do' => 'send_message', 'text' => 'Rappel']) + ['conditions' => []]));
        $flow = app(OrderFlow::class);
        $order = $this->realOrder('EL-1');
        $this->assertTrue($flow->customerAskedForCall($order));
        $this->assertFalse($flow->customerAskedForCall($order));
        $this->assertSame(['to_call', null], [$order->fresh()->status->value, $order->fresh()->answered_at]);
        $this->assertStringContainsString('EL-1', Alert::sole()->text);
        $this->assertSame(['stopped', 'answered'], [AutomationRun::sole()->status->value, AutomationRun::sole()->reason]);

        // A question that waits for a yes keeps waiting: a call is not a yes
        $page = $this->testing(self::on('order_received', self::ask(true, ['call' => 'Appelez-moi']), ['do' => 'create_parcel']))->call('reply', 'call')->assertSee(__('test.awaiting_after_call'));
        $this->assertNull($this->trial()->parcel);
        $page->call('reply', 'yes');
        $this->assertNotNull($this->trial()->parcel);
    }

    public function test_the_third_button_follows_the_same_rules(): void
    {
        $with = fn (array $more) => array_keys(Definition::problems(self::on('order_received', self::ask(true, $more))));
        $this->assertSame([], $with(['call' => 'Appelez-moi']));
        foreach (['', 'Oui', 'Non', str_repeat('a', 21), 5] as $bad) {
            $this->assertSame(['steps.0.call'], $with(['call' => $bad]));
        }
        $this->assertSame(['steps.0'], $with(['fourth' => 'Encore']));
    }

    // Other sellers

    public function test_another_sellers_automations_and_tests_stay_out_of_reach(): void
    {
        $page = $this->testing(Templates::definition('confirm_ship'));
        $order = $this->trial();
        $automation = Automation::sole();
        $other = Seller::factory()->create()->fresh();
        $this->actingAs($other);
        app(Tenant::class)->run($other->id, function () use ($page, $automation) {
            $this->get(route('automations.test', $automation->id))->assertNotFound();
            // A page opened before changing account
            foreach ([['reply', 'yes'], ['silent'], ['move', 'picked_up'], ['start']] as $action) {
                try {
                    $page->call(...$action)->assertNotFound();
                } catch (ModelNotFoundException) {
                }
            }
            $this->assertSame(0, Order::count());
        });
        $this->assertSame('awaiting_reply', DB::table('orders')->where('id', $order->id)->value('status'));
        auth()->logout();
        $this->get(route('automations.test', $automation->id))->assertRedirect('/connexion');
    }

    public function test_the_order_cannot_be_chosen_from_the_browser(): void
    {
        $page = $this->testing(Templates::definition('confirm_ship'));
        $this->expectExceptionMessage('Cannot update locked property');
        $page->set('orderId', $this->realOrder('EL-1')->id);
    }

    public function test_only_a_fake_order_can_start_a_test(): void
    {
        $this->expectException(HttpException::class);
        $fake = FakeOrder::make();
        app(OrderFlow::class)->startTest(new IncomingOrder($fake->number, 'a', 'b', 'c', 'd', '1', [], false), Templates::for('thanks')->version);
    }
}
