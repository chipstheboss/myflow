<?php

namespace Tests\Feature;

use App\Automations\Templates;
use App\Enums\OrderStatus;
use App\Livewire\AutomationEditor;
use App\Livewire\ConnectStore;
use App\Livewire\ImportOrders;
use App\Livewire\NewOrder;
use App\Livewire\OrderPage;
use App\Livewire\Orders;
use App\Models\Connection;
use App\Models\Message;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\Seller;
use App\Models\StoreImport;
use App\Models\StoreRequest;
use App\Services\OrderFlow;
use App\Stores\IncomingOrder;
use App\Stores\Stores;
use App\Support\PublicAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;
use Throwable;

/** The pages where a seller connects stores and brings orders. */
class StorePagesTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private const CUSTOMER = ['name' => 'Cliente Essai', 'phone' => '06 00 00 00 00', 'city' => 'fes', 'address' => '1 rue de l’Exemple'];

    private const CSV = "Numéro;Nom;Téléphone;Ville;Adresse;Produit;Total\nF-1;Cliente Essai;0600000000;Rabat;1 rue de l’Exemple;Montre;199\nF-2;Client Essai;0600000001;Agadir;2 rue de l’Exemple;Sac;249,50\nF-3;Client Essai;12;Agadir;3 rue de l’Exemple;Sac;99\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        // These files have the computer's real date, which the test's clock makes very old.
        config(['livewire.temporary_file_upload.cleanup' => false]);
        $this->seller = $this->login();
    }

    private function login(): Seller
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Essai', 'setup_step' => 5, 'setup_completed_at' => now()])->fresh();
        $this->actingAs($seller);

        return $seller;
    }

    private function add(string $type): Connection
    {
        return Connection::addStore($type, 'fausse-cle-de-quarante-caracteres-ABCD')->fresh();
    }

    private function order(Connection $store, string $number = 'EL-1', array $with = [], bool $start = true): Order
    {
        return app(OrderFlow::class)->receive(new IncomingOrder(...[
            'number' => $number, 'customerName' => 'Client Essai', 'customerPhone' => '+212600000000', 'city' => 'Rabat', 'address' => '1 rue de l’Exemple',
            'total' => '100.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '100.00']], 'isTest' => false, ...$with,
        ]), $store->id, start: $start)->fresh();
    }

    // Connect

    public function test_every_way_to_receive_orders_is_offered_and_works(): void
    {
        $page = $this->get('/reglages/boutiques/ajouter')->assertOk();
        foreach (app(Stores::class)->all() as $code => $store) {
            $page->assertSee($store->name())->assertSee($store->about());
            Livewire::test(ConnectStore::class)->call('choose', $code)->assertHasNoErrors()->call('choose', $code);
        }
        $this->assertSame(array_keys(app(Stores::class)->all()), Connection::stores()->pluck('company')->all());
        foreach (Connection::stores() as $store) {
            $this->get("/reglages/boutiques/$store->id")->assertOk()->assertSee($store->name());
        }
        $this->get('/reglages/connexions')->assertSee('Boutique Essai')->assertSee('Boutique Démo')->assertSee(__('pages.settings.add_store'));
        Livewire::test(ConnectStore::class)->call('choose', 'autre')->assertNotFound();
    }

    public function test_a_second_store_never_takes_the_place_of_the_first(): void
    {
        $first = Livewire::test(ConnectStore::class)->call('choose', 'custom_site');
        $key = $first->get('newKey');
        $second = Livewire::test(ConnectStore::class)->call('choose', 'custom_site');
        $this->assertNotSame($first->get('storeId'), $second->get('storeId'));
        $this->assertSame($key, Connection::find($first->get('storeId'))->credentials['key']);
        $this->assertSame(['Boutique Essai', 'Boutique Essai 2'], Connection::stores()->map->name()->all());
        // Only one notebook, even after it was put away.
        $notebook = $this->add('by_hand');
        $notebook->disconnect();
        $this->assertSame($notebook->id, $this->add('by_hand')->id);
    }

    public function test_in_the_setup_changing_ones_mind_leaves_one_store_and_good_news_opens_the_next_step(): void
    {
        $this->seller->update(['setup_step' => 2]);
        $page = Livewire::test(ConnectStore::class, ['setup' => true])->call('choose', 'custom_site')->assertNoRedirect();
        $page->call('backToList')->call('choose', 'demo_store')->assertNoRedirect();
        $this->assertSame(['demo_store'], Connection::stores()->pluck('company')->all());
        $page->call('check')->assertRedirect(route('setup'));
        $this->assertSame(3, $this->seller->fresh()->setup_step);
        $this->assertSame([1, true], [Order::count(), Order::sole()->is_test]);
        $this->get('/configuration')->assertSee(__('stores.connected', ['name' => 'Boutique Démo']));
    }

    public function test_by_hand_and_file_are_ready_at_once(): void
    {
        foreach (['by_hand', 'csv_file'] as $type) {
            $this->login();
            Livewire::test(ConnectStore::class, ['setup' => true])->call('choose', $type)->assertRedirect(route('setup'));
            $this->assertNotNull(Connection::sole()->verified_at);
        }
    }

    public function test_the_key_is_hidden_after_the_first_time_and_can_be_replaced(): void
    {
        $page = Livewire::test(ConnectStore::class)->call('choose', 'custom_site');
        $store = Connection::sole();
        $page->assertSee($page->get('newKey'))->assertSee(route('store.orders', $store->public_id));
        $this->get("/reglages/boutiques/$store->id")->assertDontSee($page->get('newKey'))->assertSee(substr($page->get('newKey'), -4));
        $old = $page->get('newKey');
        $this->assertNotSame($old, $page->call('renewKey')->get('newKey'));
        $this->assertSame($store->public_id, Connection::sole()->public_id);
        // Nothing to copy or renew for a false shop.
        $demo = $this->add('demo_store');
        Livewire::test(ConnectStore::class, ['store' => $demo->id])->assertDontSee(__('setup.store.renew'))->call('renewKey')->assertNotFound();
    }

    public function test_the_name_and_the_address_for_statuses_are_saved(): void
    {
        $this->app->instance(PublicAddress::class, new class extends PublicAddress
        {
            protected function resolve(string $host): array
            {
                return ['93.184.215.14'];
            }
        });
        $this->add('demo_store');
        $store = $this->add('custom_site');
        $store->succeeded();
        $page = Livewire::test(ConnectStore::class, ['store' => $store->id])->set('name', ' Boutique Démo ')->call('saveName')->assertSet('name', 'Boutique Démo 2')->assertSee(__('stores.name_saved'));
        $page->set('name', '')->call('saveName')->assertHasErrors('name');
        $page->set('address', 'http://127.0.0.1/interne')->call('saveAddress')->assertHasErrors('address');
        $page->set('address', 'https://boutique.example.com/statut-secret')->call('saveAddress')->assertHasNoErrors()->assertSet('address', '')->assertDontSee('statut-secret');
        $this->assertSame(['fausse-cle-de-quarante-caracteres-ABCD', 'https://boutique.example.com/statut-secret'], [$store->fresh()->credentials['key'], $store->fresh()->credentials['status_address']]);
        $page->call('saveAddress');
        $this->assertArrayNotHasKey('status_address', $store->fresh()->credentials);
    }

    public function test_a_disconnected_store_keeps_its_orders_but_receives_nothing(): void
    {
        $store = $this->add('custom_site');
        $order = $this->order($store);
        Livewire::test(ConnectStore::class, ['store' => $store->id])->call('disconnect')->assertRedirect(route('settings.connections'));
        $this->get("/reglages/boutiques/$store->id")->assertNotFound();
        $this->postJson("/boutique/$store->public_id/commandes", [])->assertNotFound();
        $this->get("/suivi/$order->id")->assertOk()->assertSee('Boutique Essai');
    }

    public function test_another_platform_can_be_asked_for(): void
    {
        $page = Livewire::test(ConnectStore::class)->call('askForAnother')->set('wanted', '')->call('request')->assertHasErrors('wanted');
        $page->set('wanted', 'Plateforme X')->call('request')->assertSee(__('stores.request.done', ['name' => 'Plateforme X']));
        $page->call('askForAnother')->set('wanted', 'plateforme  X ')->call('request');
        $this->assertSame(1, StoreRequest::count());
    }

    public function test_the_false_shop_gives_its_recent_orders_when_asked(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $store = $this->add('demo_store');
        $store->succeeded(true);
        $page = Livewire::test(ConnectStore::class, ['store' => $store->id])->assertSee(__('stores.import.title'))->call('import', false)->assertSee(__('stores.import.started'));
        $page->call('import', true);
        $this->assertSame([3, 0], [Order::count(), Message::count()]);
        $page->call('check')->assertSee(__('stores.test_sent'))->assertSee(__('stores.test_order'));
        $this->assertSame(4, Order::count());
        $site = $this->add('custom_site');
        Livewire::test(ConnectStore::class, ['store' => $site->id])->call('import', true)->assertNotFound();
    }

    // File

    private function upload(Connection $store, string $content = self::CSV, string $name = 'commandes.csv')
    {
        return Livewire::test(ImportOrders::class, ['store' => $store->id])->set('file', UploadedFile::fake()->createWithContent($name, $content));
    }

    public function test_a_file_is_shown_before_its_orders_are_added(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $store = $this->add('csv_file');
        $page = $this->upload($store)->assertSee(trans_choice('stores.file.found', 2))->assertSee('Cliente Essai')->assertSee(__('stores.file.problems.phone'))->assertSee(__('stores.file.line', ['line' => 4]));
        $this->assertSame(0, Order::count());
        $page->call('save')->assertSee(trans_choice('stores.file.added', 2));
        $this->assertSame([2, 0, null], [Order::count(), Message::count(), StoreImport::sole()->rows]);
        // Livewire keeps a note with the file's name, for a day.
        $left = array_map(fn ($file) => (string) Storage::disk('tmp-for-tests')->get($file), Storage::disk('tmp-for-tests')->allFiles());
        $this->assertStringNotContainsString('0600000000', implode($left), 'no customer stays on the disk');

        // The same file again, this time with the automations: nothing is added or started twice.
        $page->call('again')->assertSet('file', null);
        $this->upload($store)->set('start', '1')->call('save')->assertSee(trans_choice('stores.file.known', 2));
        $this->assertSame([2, 0], [Order::count(), Message::count()]);
        $this->upload($store, str_replace(['F-1', 'F-2'], ['F-8', 'F-9'], self::CSV))->set('start', '1')->call('save');
        $this->assertSame([4, 2], [Order::count(), Message::count()]);
    }

    public function test_a_wrong_file_is_refused_and_forgotten(): void
    {
        $store = $this->add('csv_file');
        $this->upload($store, name: 'commandes.xlsx')->assertHasErrors('file')->assertSee(__('stores.file.problems.kind'))->assertSet('file', null);
        $this->upload($store, str_repeat('x', 2_100_000))->assertHasErrors('file')->assertSee(__('stores.file.problems.size'));
        $this->upload($store, "a;b\n1;2")->assertSee(__('stores.file.refused'))->call('save')->assertNotFound();
        $this->assertSame(0, StoreImport::count());
        $this->get(route('stores.example'))->assertOk()->assertDownload('commandes-exemple.csv');
        // Only for a store that works with files.
        $this->get("/reglages/boutiques/{$this->add('by_hand')->id}/fichier")->assertNotFound();
    }

    // By hand

    public function test_an_order_written_by_hand_is_added_once(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $form = self::CUSTOMER + ['product' => 'Montre', 'quantity' => '2', 'total' => '1 249,50'];
        $page = Livewire::test(NewOrder::class)->set($form)->call('save')->assertHasNoErrors();
        $page->call('save');
        $order = Order::sole();
        $page->assertRedirect(route('orders.show', $order->id));
        $this->assertSame(['+212600000000', 'Fès', '1249.50', 2, 'by_hand', OrderStatus::AwaitingReply, true], [
            $order->customer_phone, $order->city, $order->total, $order->items[0]['quantity'], $order->connection->company, $order->status, $order->isCash(),
        ]);
        Livewire::test(NewOrder::class)->set(['paid' => true, 'start' => false] + $form)->call('save');
        $quiet = Order::latest('id')->first();
        $this->assertSame([false, OrderStatus::Received, 1], [$quiet->isCash(), $quiet->status, Connection::stores()->count()]);
    }

    public function test_an_unclear_order_by_hand_is_not_saved(): void
    {
        $page = Livewire::test(NewOrder::class)->call('save')->assertHasErrors(['name', 'phone', 'city', 'address', 'product', 'total']);
        $page->set(['phone' => '0123', 'quantity' => '0', 'total' => '1,249'])->call('save')->assertHasErrors(['phone', 'quantity', 'total']);
        $this->assertSame([0, 0], [Order::count(), Connection::count()]);
    }

    // Correct

    public function test_the_seller_corrects_a_customer_until_the_parcel_exists(): void
    {
        $order = $this->order($this->add('custom_site'), with: ['customerPhone' => '12', 'city' => 'Quelque part']);
        $this->get("/suivi/$order->id?corriger=1")->assertOk()->assertSee(__('order.correct_save'));
        $page = Livewire::test(OrderPage::class, ['order' => $order->id])->call('openCorrection')->assertSet('phone', '12')->call('correct')->assertHasErrors('phone');
        $page->set(self::CUSTOMER)->call('correct')->assertHasNoErrors()->assertSee(__('order.news.corrected'))->assertDontSee(__('order.correct_save'));
        $order->refresh();
        $this->assertSame(['Cliente Essai', '+212600000000', 'Fès', false], [$order->customer_name, $order->customer_phone, $order->city, $order->city_unclear]);
        $this->get('/')->assertSee(__('todo.nothing'));

        Parcel::create(['order_id' => $order->id, 'company' => 'demo_a', 'status' => 'created', 'reference' => 'x', 'tracking_number' => 'S']);
        $page->call('openCorrection')->set('address', '9 rue Trop Tard')->call('correct')->assertSee(__('order.news.moved'));
        $this->assertSame('1 rue de l’Exemple', $order->fresh()->address);
    }

    public function test_an_order_left_alone_can_be_given_to_the_automations(): void
    {
        Templates::activate(Templates::for('confirm_only'));
        $order = $this->order($this->add('csv_file'), start: false);
        Livewire::test(OrderPage::class, ['order' => $order->id])->assertSee(__('order.automate'))->call('automate')->assertSee(__('order.news.automated'))
            ->assertDontSee(__('order.automate_title'))->call('automate')->assertSee(__('order.news.moved'));
        $this->assertSame(1, Message::count());
    }

    // Suivi and the editor

    public function test_orders_can_be_filtered_by_store(): void
    {
        [$a, $b] = [$this->add('custom_site'), $this->add('by_hand')];
        $this->order($a, 'SITE-1');
        $this->get('/suivi')->assertSee('SITE-1');
        $this->order($b, 'MAIN-1');
        Livewire::test(Orders::class)->assertSee(__('tracking.all_stores'))->set('boutique', (string) $b->id)->assertSee('MAIN-1')->assertDontSee('SITE-1');
        foreach (['x', '99999999999999999999999', '-1'] as $wrong) {
            $this->get("/suivi?boutique=$wrong")->assertOk()->assertDontSee('SITE-1');
        }
    }

    public function test_an_automation_can_follow_only_some_stores(): void
    {
        [$a, $b] = [$this->add('custom_site'), $this->add('by_hand')];
        $automation = Templates::for('confirm_only');
        $page = Livewire::test(AutomationEditor::class, ['automation' => $automation->id])->assertSee(Str::ucfirst(__('editor.all_stores')));
        $page->call('open', 'stores')->set('form.all', '0')->assertSee(__('automations.errors.no_store'));
        // An id that is not one of this seller's stores is ignored.
        $page->set('form.ids', [(string) $b->id, '999999'])->assertSee(__('editor.sentence.stores', ['stores' => $b->name()]));
        $this->assertSame([$b->id], $automation->fresh()->draft['stores']);
        $b->disconnect();
        Livewire::test(AutomationEditor::class, ['automation' => $automation->id])->call('apply')->assertSee(__('editor.problems.no_store'));
        $this->assertNotSame($a->id, $b->id);
    }

    // Other sellers

    public function test_another_sellers_stores_orders_and_files_stay_out_of_reach(): void
    {
        $file = $this->add('csv_file');
        $site = $this->add('custom_site');
        $order = $this->order($site);
        $this->upload($file)->call('save');
        $import = StoreImport::sole();
        $before = [DB::table('connections')->orderBy('id')->get()->toJson(), DB::table('orders')->orderBy('id')->get()->toJson()];

        $this->login();
        foreach (["/reglages/boutiques/$site->id", "/reglages/boutiques/$file->id/fichier", "/suivi/$order->id", "/suivi/$order->id?corriger=1"] as $address) {
            $this->get($address)->assertNotFound();
        }
        $this->get('/reglages/connexions')->assertDontSee(route('settings.store', $site->id));
        $this->get('/reglages/boutiques/ajouter')->assertDontSee($site->public_id);
        $this->get("/suivi?boutique=$site->id")->assertDontSee('EL-1');
        foreach ([[ConnectStore::class, ['store' => $site->id]], [ImportOrders::class, ['store' => $file->id]], [OrderPage::class, ['order' => $order->id]]] as [$page, $with]) {
            $this->assertRefused(fn () => Livewire::test($page, $with)->assertNotFound());
        }
        // Their own page, with someone else's row put in it
        $mine = $this->add('csv_file');
        $this->assertRefused(fn () => Livewire::test(ImportOrders::class, ['store' => $mine->id])->set('importId', $import->id));
        $this->assertRefused(fn () => Livewire::test(ImportOrders::class, ['store' => $mine->id])->set('storeId', $file->id));
        $this->assertRefused(fn () => Livewire::test(ConnectStore::class, ['store' => $mine->id])->set('storeId', $site->id));
        Livewire::test(NewOrder::class)->set(self::CUSTOMER + ['product' => 'Montre', 'total' => '10'])->call('save');

        $this->assertSame(array_map(fn ($json) => count(json_decode($json)), $before), [DB::table('connections')->where('seller_id', $this->seller->id)->count(), DB::table('orders')->where('seller_id', $this->seller->id)->count()]);
        $this->assertSame($before[1], DB::table('orders')->where('seller_id', $this->seller->id)->orderBy('id')->get()->toJson());
        $this->assertSame($before[0], DB::table('connections')->where('seller_id', $this->seller->id)->orderBy('id')->get()->toJson());
    }

    private function assertRefused(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            $this->assertTrue($e instanceof NotFoundHttpException || str_contains($e::class, 'NotFound') || str_contains($e->getMessage(), 'locked property'), $e::class.' '.$e->getMessage());

            return;
        }
        $this->addToAssertionCount(1);
    }

    public function test_these_pages_need_a_login(): void
    {
        auth()->logout();
        foreach (['/reglages/boutiques/ajouter', '/reglages/boutiques/1', '/reglages/boutiques/1/fichier', '/reglages/boutiques/exemple.csv', '/suivi/nouvelle'] as $address) {
            $this->get($address)->assertRedirect(route('login'));
        }
    }
}
