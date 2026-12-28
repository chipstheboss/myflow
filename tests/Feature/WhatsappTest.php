<?php

namespace Tests\Feature;

use App\Automations\Definition;
use App\Automations\Templates;
use App\Enums\ConnectionKind;
use App\Enums\OrderStatus;
use App\Enums\RunStatus;
use App\Jobs\CheckWhatsapp;
use App\Jobs\SyncWhatsapp;
use App\Livewire\ConnectWhatsapp;
use App\Livewire\OrderPage;
use App\Messaging\WhatsappTemplates;
use App\Models\Alert;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Incident;
use App\Models\Message;
use App\Models\Order;
use App\Models\Seller;
use App\Models\WhatsappTemplate;
use App\Services\OrderFlow;
use App\Stores\IncomingOrder;
use App\Support\Tenant;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Meta is never called: its answers are the ones of its documentation, read on 28 December 2026. */
class WhatsappTest extends TestCase
{
    use RefreshDatabase;

    private const ACCESS = ['number_id' => '106540352242922', 'account_id' => '102290129340398', 'secret' => 'secret-atlas', 'key' => 'cle-atlas', 'pin' => ''];

    private Seller $seller;

    /** @var array<string, string> what the fake Meta knows: name => status */
    private array $theirs = [];

    private string $decision = 'PENDING';

    private string $numberStatus = 'CONNECTED';

    /** @var (Closure(Request): mixed)|null replaces the answer to a message */
    private ?Closure $onSend = null;

    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        $this->seller = $this->shop('Boutique Atlas');
        $this->actingAs($this->seller);
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => fn (Request $request) => $this->meta($request)]);
    }

    private function shop(string $name): Seller
    {
        $seller = Seller::factory()->create(['shop_name' => $name, 'setup_completed_at' => now()]);
        app(Tenant::class)->run($seller->id, fn () => Connection::create(['kind' => 'store', 'company' => 'custom_site', 'name' => $name, 'credentials' => ['key' => 'cle'], 'verified_at' => now()]));

        return $seller->fresh();
    }

    private function meta(Request $request): mixed
    {
        $path = Str::after(strtok($request->url(), '?'), 'v27.0/');
        $error = fn (int $code, int $status = 400) => Http::response(['error' => ['message' => 'x', 'code' => $code]], $status);
        if ($request->header('Authorization') !== ['Bearer cle-atlas']) {
            return $error(190, 401);
        }

        return match ("{$request->method()} $path") {
            'GET 102290129340398/phone_numbers' => Http::response(['data' => [['id' => '106540352242922']]]),
            'GET 106540352242922' => Http::response(['id' => '106540352242922', 'display_phone_number' => '+212 600 000 000', 'status' => $this->numberStatus]),
            'POST 106540352242922/register' => $request['pin'] === '123456' ? Http::response(['success' => true]) : $error(133005),
            'POST 102290129340398/subscribed_apps' => Http::response(['success' => true]),
            'GET 102290129340398/message_templates' => Http::response(['data' => array_map(fn ($key, $status) => ['id' => '1', 'name' => explode('.', $key)[0], 'language' => explode('.', $key)[1], 'status' => $status], array_keys($this->theirs), $this->theirs)]),
            'POST 102290129340398/message_templates' => $this->create($request),
            'POST 106540352242922/messages' => $this->onSend ? ($this->onSend)($request) : Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.'.++$this->sent, 'message_status' => 'accepted']]]),
        };
    }

    private function create(Request $request): mixed
    {
        $this->theirs["{$request['name']}.{$request['language']}"] = $this->decision;

        return Http::response(['id' => '572279198452421', 'status' => $this->decision, 'category' => 'UTILITY']);
    }

    private function connect(string $decision = 'APPROVED'): Connection
    {
        $this->decision = $decision;
        Livewire::test(ConnectWhatsapp::class)->set('access', self::ACCESS)->call('check')->assertHasNoErrors();
        $connection = Connection::whatsapp();
        $this->metaVisits($connection)->assertOk();

        return $connection->refresh();
    }

    private function metaVisits(Connection $connection, ?string $code = null)
    {
        return $this->get(route('whatsapp.news', $connection->public_id).'?'.http_build_query(['hub.mode' => 'subscribe', 'hub.challenge' => '1158201444', 'hub.verify_token' => $code ?? $connection->credentials['check']]));
    }

    private function order(string $number = 'AT-1', string $phone = '+212600000001'): Order
    {
        return app(OrderFlow::class)->receive(new IncomingOrder($number, 'Client Essai', $phone, 'Rabat', '1 rue Essai', '249.00', [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '249.00']], false), Connection::stores()->first()->id);
    }

    /** @param array<string, mixed> $value */
    private function news(array $value, ?string $secret = null, ?Connection $connection = null, string $number = '106540352242922')
    {
        $connection ??= Connection::whatsapp();
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $number]] + $value]]]]]);

        return $this->call('POST', route('whatsapp.news', $connection->public_id), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret ?? 'secret-atlas')], content: $body);
    }

    /** @return array<string, mixed> */
    private static function press(string $label, ?string $about = 'wamid.1', string $from = '212600000001', string $id = 'wamid.in'): array
    {
        return ['messages' => [array_filter(['from' => $from, 'id' => $id, 'timestamp' => '1', 'type' => 'button', 'button' => ['payload' => $label, 'text' => $label], 'context' => $about ? ['id' => $about] : null])]];
    }

    private function sentRequests(): int
    {
        return Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/messages'))->count();
    }

    public function test_the_page_guides_then_connects_and_never_shows_a_secret_again(): void
    {
        $page = Livewire::test(ConnectWhatsapp::class)->assertSee(__('whatsapp.guide.title'))->assertSee(__('whatsapp.guide.steps.3.title'))
            ->call('check')->assertHasErrors(['access.number_id', 'access.account_id', 'access.secret', 'access.key'])
            ->set('access', ['number_id' => '1065 4035 2242 922'] + self::ACCESS)->call('check')->assertHasNoErrors()
            ->assertSet('access.key', '')->assertSee(__('whatsapp.almost'))->assertDontSee('cle-atlas')->assertDontSee('secret-atlas');
        $connection = Connection::whatsapp();
        $page->assertSee(route('whatsapp.news', $connection->public_id))->assertSee($connection->credentials['check']);
        $this->assertFalse($connection->usable());
        $this->assertStringNotContainsString('cle-atlas', $connection->getRawOriginal('credentials'));

        $this->metaVisits($connection, 'autre')->assertForbidden();
        $this->assertNull($connection->refresh()->listening_at);
        $this->assertSame('1158201444', $this->metaVisits($connection)->assertOk()->getContent());
        $this->assertTrue($connection->refresh()->usable());
        $page->call('look')->assertSee(__('whatsapp.texts.none'));
        $this->get(route('settings.connections'))->assertOk()->assertSee(__('pages.settings.manage', ['name' => 'WhatsApp']));
    }

    public function test_each_refusal_says_what_to_do(): void
    {
        $try = fn (array $change) => Livewire::test(ConnectWhatsapp::class)->set('access', $change + self::ACCESS)->call('check');
        $try(['key' => 'fausse'])->assertSee(__('connections.problem.wa_rejected.0'));
        // Never connected yet: only a step of the guide, not a failure for the admin.
        $this->assertSame(0, Incident::count());
        $this->numberStatus = 'PENDING';
        $try([])->assertSee(__('connections.problem.wa_pin.0'));
        $try(['pin' => '000000'])->assertSee(__('connections.problem.wa_pin.0'));
        $try(['pin' => '123456'])->assertSee(__('whatsapp.almost'));
        $this->assertNotNull(Connection::whatsapp()->verified_at);
        $this->assertSame(1, Connection::where('kind', ConnectionKind::Whatsapp)->count());

        Connection::whatsapp()->disconnect();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['data' => []])]);
        $try([])->assertSee(__('connections.problem.wa_number.0'));
    }

    public function test_a_real_order_waits_for_meta_then_leaves_once(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->connect('PENDING');
        $order = $this->order();
        $this->assertSame(0, $this->sentRequests());
        $this->assertSame(RunStatus::Blocked, AutomationRun::sole()->status);
        $this->assertSame(['problem:template_waiting'], Alert::whereNull('done_at')->pluck('key')->all());
        // Waiting for Meta is normal.
        $this->assertSame(0, Incident::count());
        Livewire::test(ConnectWhatsapp::class)->assertSee(__('whatsapp.texts.waiting'));
        $this->get('/')->assertOk()->assertSee(__('alerts.template_waiting', ['number' => $order->number]));

        $this->theirs = array_map(fn () => 'APPROVED', $this->theirs);
        $this->artisan('whatsapp:sync')->assertSuccessful();
        $this->artisan('whatsapp:sync --all')->assertSuccessful();
        $this->assertSame(1, $this->sentRequests());
        $this->assertSame('wamid.1', Message::sole()->external_id);
        $this->assertSame(0, Alert::whereNull('done_at')->count());
        $this->assertSame(OrderStatus::AwaitingReply, $order->refresh()->status);
        $this->assertFalse($order->steps()->where('type', 'message_sent')->sole()->simulated);

        Http::assertSent(function (Request $request) use ($order) {
            if (! str_ends_with($request->url(), '/messages')) {
                return false;
            }
            $values = array_column($request['template']['components'][0]['parameters'], 'text');

            return $request['to'] === '+212600000001' && $request['type'] === 'template' && $request['template']['language'] === ['code' => 'fr'] && in_array($order->number, $values, true);
        });
        $created = Http::recorded(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/message_templates'));
        $this->assertCount(WhatsappTemplate::count(), $created);
        $data = $created->first()[0]->data();
        $this->assertSame('UTILITY', $data['category']);
        $this->assertSame(preg_match_all('/{{\d}}/', $data['components'][0]['text']), count($data['components'][0]['example']['body_text'][0]));
        $this->assertSame([__('messages.yes'), __('messages.no'), __('messages.change')], array_column($data['components'][1]['buttons'], 'text'));
    }

    public function test_a_refused_text_tells_the_seller_to_choose_another(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->connect('REJECTED');
        $this->order();
        $this->assertSame(0, $this->sentRequests());
        $this->assertSame('template_refused', AutomationRun::sole()->reason);
        Livewire::test(ConnectWhatsapp::class)->assertSee(__('whatsapp.texts.rejected_help'));
    }

    public function test_the_three_answers_of_the_customer(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->connect();
        [$yes, $no, $change] = [$this->order('AT-1', '+212600000001'), $this->order('AT-2', '+212600000002'), $this->order('AT-3', '+212600000003')];

        $this->news(self::press(__('messages.yes')))->assertOk();
        $this->news(self::press(__('messages.no'), 'wamid.2', '212600000002'))->assertOk();
        $this->news(self::press(__('messages.change'), 'wamid.3', '212600000003'))->assertOk();
        // Meta may repeat everything.
        $this->news(self::press(__('messages.yes')))->assertOk();
        $this->news(self::press(__('messages.change'), 'wamid.3', '212600000003'))->assertOk();

        $this->assertNotNull($yes->refresh()->confirmed_at);
        $this->assertSame(OrderStatus::Cancelled, $no->refresh()->status);
        $this->assertSame(OrderStatus::ToCall, $change->refresh()->status);
        $this->assertSame(['problem:change_asked'], Alert::whereNull('done_at')->pluck('key')->all());
        $this->get('/')->assertSee(__('todo.text.change'));

        // The seller agrees with the customer on something else.
        Livewire::test(OrderPage::class, ['order' => $change->id])->call('openChange')->set('product', 'Sac')->set('quantity', '2')->set('total', '300,50')->call('changeProduct')->assertHasNoErrors()->assertSee(__('order.news.product_changed'));
        $this->assertSame([['name' => 'Sac', 'quantity' => 2, 'unit_price' => '150.25']], $change->refresh()->items);
        $this->assertSame('300.50', $change->total);
        // The customer pressing yes afterwards still confirms.
        $this->news(self::press(__('messages.yes'), 'wamid.3', '212600000003'))->assertOk();
        $this->assertNotNull($change->refresh()->confirmed_at);
        // A late, different answer is told to the seller and changes nothing.
        $this->news(self::press(__('messages.no'), 'wamid.3', '212600000003', 'wamid.late'))->assertOk();
        $this->assertNotSame(OrderStatus::Cancelled, $change->refresh()->status);
        $this->assertSame(1, Alert::whereNull('done_at')->where('key', 'like', 'wrote:%')->where('order_id', $change->id)->count());
    }

    public function test_a_written_answer_is_shown_and_never_guessed(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->connect();
        $order = $this->order();
        $text = ['messages' => [['from' => '212600000001', 'id' => 'wamid.t', 'type' => 'text', 'text' => ['body' => 'oui mais demain']]]];
        $this->news($text)->assertOk();
        $this->news($text)->assertOk();
        $this->assertSame(OrderStatus::AwaitingReply, $order->refresh()->status);
        $this->assertStringContainsString('oui mais demain', Alert::whereNull('done_at')->sole()->text);
    }

    public function test_an_undelivered_message_asks_the_seller_to_call(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->connect();
        $order = $this->order();
        $failed = ['statuses' => [['id' => 'wamid.1', 'status' => 'failed', 'recipient_id' => '212600000001', 'errors' => [['code' => 131026]]]]];
        $this->news(['statuses' => [['id' => 'wamid.1', 'status' => 'delivered']]])->assertOk();
        $this->news($failed)->assertOk();
        $this->news($failed)->assertOk();
        $this->assertSame('failed', Message::sole()->status);
        $this->assertSame(OrderStatus::ToCall, $order->refresh()->status);
        $this->assertSame(['problem:message_undelivered'], Alert::whereNull('done_at')->pluck('key')->all());
        Livewire::test(OrderPage::class, ['order' => $order->id])->assertOk()->assertSee(__('order.message.failed'));
    }

    public function test_when_whatsapp_refuses_to_send(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->connect();
        $answer = fn (int $code, int $status = 400) => fn () => Http::response(['error' => ['code' => $code]], $status);

        $this->onSend = $answer(131042);
        $this->order();
        $this->assertSame('whatsapp_rejected', AutomationRun::sole()->reason);
        $this->assertSame('wa_payment', Connection::whatsapp()->problem);
        foreach (Incident::with('source')->get() as $incident) {
            $this->assertStringContainsString('WhatsApp', $incident->words()[0]);
        }
        $this->assertSame(2, Incident::whereNull('resolved_at')->count());
        // Fixed at Meta: one press, and the message leaves.
        $this->onSend = null;
        Livewire::test(ConnectWhatsapp::class)->assertDontSee(__('whatsapp.guide.title'))->assertSee(__('connections.problem.wa_payment.0'))->call('checkAgain');
        $this->assertSame(0, Incident::whereNull('resolved_at')->count());
        $this->assertSame(['sent'], Message::pluck('status')->all());

        // Paused at Meta after it was accepted: it leaves later, not in a loop.
        $this->onSend = $answer(132015);
        $this->order('AT-2');
        $this->assertSame('template_waiting', AutomationRun::latest('id')->first()->reason);
        $this->assertSame(3, $this->sentRequests());
        $this->onSend = null;
        $this->artisan('whatsapp:sync');
        $this->assertSame(['sent', 'sent'], Message::orderBy('id')->pluck('status')->all());

        // Nobody knows whether it left: never sent again.
        $this->onSend = $answer(131000, 500);
        $this->order('AT-3');
        $this->assertSame('uncertain', Message::latest('id')->first()->status);
        $this->artisan('whatsapp:sync --all');
        $this->assertSame(5, $this->sentRequests());
        // Its answer still finds the order, by the phone.
        $this->news(self::press(__('messages.yes'), 'wamid.unknown'))->assertOk();
        $this->assertSame(0, Order::whereNotNull('confirmed_at')->count(), 'three orders wait for this phone: nobody guesses');
    }

    public function test_an_unknown_message_finds_the_only_order_that_waits(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->connect();
        $this->onSend = fn () => Http::response('', 502);
        $order = $this->order();
        $this->news(self::press(__('messages.yes'), 'wamid.unknown'))->assertOk();
        $this->assertNotNull($order->refresh()->confirmed_at);
    }

    public function test_only_meta_can_write_and_only_for_this_shop(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $connection = $this->connect();
        $order = $this->order();

        $this->news(self::press(__('messages.yes')), 'autre-secret')->assertUnauthorized();
        $this->assertSame('wa_secret', $connection->refresh()->problem);
        // The guide it speaks about is there.
        Livewire::test(ConnectWhatsapp::class)->assertSee(__('whatsapp.guide.steps.2.title'));
        $this->assertTrue($connection->usable());
        $this->news(self::press(__('messages.yes')), number: '999')->assertOk();
        $this->assertNull($order->refresh()->confirmed_at);
        $this->assertNull($connection->refresh()->problem);
        $this->post('/whatsapp/inconnu')->assertNotFound();
        $this->post(route('whatsapp.news', Connection::stores()->first()->public_id))->assertNotFound();

        // Another shop, with its own valid secret, names this shop's message and customer.
        $other = $this->shop('Boutique Rif');
        $theirs = app(Tenant::class)->run($other->id, fn () => Connection::create(['kind' => 'whatsapp', 'company' => 'whatsapp', 'credentials' => ['secret' => 'secret-rif', 'check' => 'x'] + self::ACCESS, 'verified_at' => now(), 'listening_at' => now(), 'live_since' => now()]));
        $this->news(self::press(__('messages.yes')), 'secret-rif', $theirs)->assertOk();
        $this->news(['statuses' => [['id' => 'wamid.1', 'status' => 'failed']]], 'secret-rif', $theirs)->assertOk();
        $this->assertNull($order->refresh()->confirmed_at);
        $this->assertSame('sent', Message::sole()->status);
        $this->assertSame(0, Alert::withoutGlobalScope('seller')->where('seller_id', $other->id)->count());

        $this->actingAs($other);
        app('auth')->forgetGuards();
        $this->actingAs($other);
        Livewire::test(ConnectWhatsapp::class)->assertDontSee($connection->public_id)->assertDontSee($connection->credentials['check']);
        $this->assertSame(0, WhatsappTemplate::count());
        $this->assertSame($theirs->id, Connection::whatsapp()->id);
        $this->expectException(QueryException::class);
        Connection::create(['kind' => 'whatsapp', 'company' => 'whatsapp', 'credentials' => ['key' => 'x']]);
    }

    public function test_jobs_read_only_their_own_shop(): void
    {
        $mine = $this->connect();
        $other = $this->shop('Boutique Rif');
        Http::fake();
        $before = Http::recorded()->count();
        // This shop's connection, named by another shop's job.
        app()->call([new CheckWhatsapp($other->id, $mine->id), 'handle']);
        app()->call([new SyncWhatsapp($other->id), 'handle']);
        $this->assertSame($before, Http::recorded()->count());
        $this->assertNull($mine->refresh()->problem);
    }

    public function test_test_orders_and_shops_without_whatsapp_stay_simulated(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $this->order();
        $this->assertSame(['sent'], Message::pluck('status')->all());

        $this->connect();
        $automation = Automation::sole();
        app(OrderFlow::class)->startTest(new IncomingOrder('ESSAI-1', 'Client Essai', '+212600000009', 'Rabat', '1 rue Essai', '100.00', [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '100.00']], true), $automation->versionToTest());
        $this->assertTrue(Order::where('is_test', true)->whereHas('messages')->exists());
        $this->assertSame(0, $this->sentRequests());

        // Disconnected: a real order waits instead of pretending.
        Livewire::test(ConnectWhatsapp::class)->call('disconnect')->assertRedirect(route('settings.connections'));
        $this->order('AT-9');
        $this->assertSame('whatsapp_missing', AutomationRun::latest('id')->first()->reason);
        $this->assertSame(0, $this->sentRequests());
    }

    public function test_ready_made_texts_follow_metas_rules(): void
    {
        $texts = [];
        foreach (['fr/messages', 'fr/darija'] as $file) {
            $words = require lang_path("$file.php");
            array_walk_recursive($words, function ($text, $key) use (&$texts) {
                // What the seller reads never goes through WhatsApp.
                ! str_starts_with((string) $key, 'alert') && str_contains($text, '{') && $texts[] = $text;
            });
        }
        $this->assertNotEmpty($texts);
        foreach ($texts as $text) {
            $this->assertFalse(WhatsappTemplates::badEdges($text), $text);
        }
        $this->assertTrue(WhatsappTemplates::badEdges('{client}, bonjour'));
        $this->assertTrue(WhatsappTemplates::badEdges('Suivi : {suivi}.'));
        $this->assertSame('Bonjour {{1}}, {{2}} et {{3}} !', WhatsappTemplates::body('Bonjour {client}, {total} et {client} !'));
        $this->assertSame(['yes' => 'Oui', 'no' => 'Non', 'change' => 'Changer'], Definition::buttons(['do' => 'ask', 'change' => 'Changer', 'no' => 'Non', 'yes' => 'Oui']));
    }
}
