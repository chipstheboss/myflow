<?php

namespace Tests\Feature;

use App\Livewire\ConnectKeys;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Seller;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Couriers\SpyCourier;
use Tests\TestCase;

/** Connexions: paste a key and save. Jobs run at once. */
class ConnectKeysTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'fausse-cle-du-site-1234';

    private const COURIER = 'fausse-cle-du-livreur-WXYZ';

    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        Http::preventStrayRequests();
        $this->seller = $this->login();
    }

    private function login(): Seller
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Essai', 'setup_step' => 5, 'setup_completed_at' => now()])->fresh();
        $this->actingAs($seller);

        return $seller;
    }

    private function order(Connection $site, string $key, string $number = 'EL-1')
    {
        $body = json_encode(['number' => $number, 'customer' => ['name' => 'Client Essai', 'phone' => '+212600000000'], 'city' => 'Rabat', 'address' => '1 rue de l’Exemple', 'total' => '199.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']]]);
        $time = (string) now()->timestamp;

        return $this->call('POST', route('store.orders', $site->public_id), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_MYFLOW_TIME' => $time, 'HTTP_X_MYFLOW_SIGNATURE' => hash_hmac('sha256', "$time.$body", $key)], content: $body);
    }

    public function test_the_sites_key_is_pasted_then_its_first_order_connects_it(): void
    {
        $page = Livewire::test(ConnectKeys::class)->set('siteKey', '  '.self::SITE." \n")->call('saveSite')->assertHasNoErrors()->assertSet('siteKey', '');
        $site = Connection::sole();
        $page->assertSee(__('connections.quick.site.saved'))->assertSee(route('store.orders', $site->public_id))->assertSee('••••1234')->assertDontSee(self::SITE);
        $this->assertStringNotContainsString(self::SITE, $page->html().json_encode($page->snapshot).$site->getRawOriginal('credentials').$this->get('/reglages/connexions')->getContent());

        $this->order($site, 'une-autre-cle-du-site')->assertUnauthorized();
        $this->order($site, self::SITE)->assertCreated();
        $page->call('look')->assertDontSee(__('connections.quick.site.last'))->assertSee(__('connections.state.connected'));
        app(Tenant::class)->run($this->seller->id, fn () => $this->assertSame('EL-1', Order::sole()->number));
    }

    public function test_changing_the_sites_key_keeps_its_address_and_stops_the_old_one(): void
    {
        $page = Livewire::test(ConnectKeys::class)->set('siteKey', self::SITE)->call('saveSite');
        $site = Connection::sole();
        $page->call('change', $site->id)->call('cancel')->assertSet('changing', null);
        $page->call('change', $site->id)->set('siteKey', 'nouvelle-cle-du-site-5678')->call('saveSite')->assertHasNoErrors()->assertSee('••••5678');

        $this->assertSame($site->public_id, Connection::sole()->public_id);
        $this->order($site, self::SITE)->assertUnauthorized();
        $this->order($site, 'nouvelle-cle-du-site-5678', 'EL-2')->assertCreated();
        // Sent again from an old tab, it never replaces a key by surprise.
        $page->set('siteKey', 'encore-une-autre-cle-9999')->call('saveSite')->assertNotFound();
    }

    public function test_a_wrong_site_key_says_what_to_do_and_saves_nothing(): void
    {
        foreach (['' => 'required', 'trop-courte' => 'min', 'une cle avec des espaces' => 'regex', str_repeat('a', 256) => 'max'] as $key => $rule) {
            Livewire::test(ConnectKeys::class)->set('siteKey', $key)->call('saveSite')->assertHasErrors(['siteKey' => $rule])->assertDontSee('validation.');
        }
        $this->assertSame(0, Connection::count());
    }

    public function test_a_delivery_company_is_chosen_its_key_pasted_and_checked(): void
    {
        $page = Livewire::test(ConnectKeys::class)->call('saveCourier')->assertHasErrors('company')->assertDontSee('Numéro client')
            ->set('company', 'demo_b')->assertSee('Numéro client')->call('saveCourier')->assertHasErrors(['access.key', 'access.customer_number'])
            ->set('access', ['key' => self::COURIER, 'customer_number' => '98765432'])->call('saveCourier')->assertHasNoErrors()
            ->assertSee(__('connections.state_courier.connected'))->assertSee('••••WXYZ')->assertDontSee(self::COURIER)->assertDontSee('98765432');
        $this->assertSame('demo_b', $this->seller->fresh()->courier);
        $this->assertStringNotContainsString(self::COURIER, $page->html().json_encode($page->snapshot));

        // Only the key changes: the number keeps its value
        $page->call('change', Connection::sole()->id)->set('access.key', 'REFUS')->call('saveCourier')->assertSee(__('connections.problem.rejected.1'));
        $this->assertSame(['key' => 'REFUS', 'customer_number' => '98765432'], Connection::sole()->credentials);
        $page->set('company', 'inconnue')->call('saveCourier')->assertHasErrors('company');
    }

    public function test_the_key_field_is_there_from_the_start_and_a_pasted_key_waits_for_its_company(): void
    {
        $page = Livewire::test(ConnectKeys::class)->assertSee(__('connections.quick.courier.label'))->set('access.key', self::COURIER)
            ->call('saveCourier')->assertHasErrors('company');
        $this->assertSame(0, Connection::count());
        $page->set('company', 'demo_a')->assertSet('access.key', self::COURIER)
            // Another company never receives the key typed for the first one
            ->set('company', 'demo_b')->assertSet('access.key', '')
            ->set('company', 'demo_a')->set('access.key', self::COURIER)->call('saveCourier')->assertHasNoErrors()->assertSee('••••WXYZ')->assertSet('access.key', '');
    }

    public function test_a_company_that_never_answers_stops_the_waiting(): void
    {
        SpyCourier::register();
        $connection = Connection::create(['kind' => 'courier', 'company' => 'spy', 'credentials' => ['key' => 'x'], 'check_started_at' => now()]);
        $page = Livewire::test(ConnectKeys::class)->assertSee(__('setup.courier.checking'));
        $this->travel(2)->minutes();
        $page->call('look')->assertSee(__('connections.problem.unavailable.1', ['name' => $connection->name()]));
    }

    public function test_another_sellers_keys_stay_out_of_reach(): void
    {
        Livewire::test(ConnectKeys::class)->set('siteKey', self::SITE)->call('saveSite')->set('company', 'demo_a')->set('access.key', self::COURIER)->call('saveCourier');
        $theirs = Connection::pluck('id');
        $before = Connection::all()->map->getRawOriginal('credentials');

        $this->login();
        Livewire::test(ConnectKeys::class)->assertDontSee('••••1234')->assertDontSee('••••WXYZ')->assertDontSee('data-connection>', false);
        foreach ($theirs as $id) {
            Livewire::test(ConnectKeys::class)->call('change', $id)->assertNotFound();
        }
        app(Tenant::class)->run($this->seller->id, fn () => $this->assertEquals($before, Connection::all()->map->getRawOriginal('credentials')));
    }
}
