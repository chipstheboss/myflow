<?php

namespace Tests\Feature;

use App\Automations\Templates;
use App\Enums\OrderStage;
use App\Enums\OrderStatus;
use App\Livewire\Orders;
use App\Models\Alert;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Parcel;
use App\Models\Seller;
use App\Reports\Figures;
use App\Reports\ToDo;
use App\Services\OrderFlow;
use App\Services\OrderWriter;
use App\Stores\IncomingOrder;
use App\Support\Tenant;
use App\Support\Text;
use Database\Seeders\FakeOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** What the home page asks the seller to do, and what it counts. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;

    private Connection $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
        [$this->seller, $this->store] = $this->shop();
    }

    /** @return array{Seller, Connection} */
    private function shop(): array
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Essai', 'setup_completed_at' => now()])->fresh();
        $this->actingAs($seller);

        return [$seller, Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x'], 'verified_at' => now()])];
    }

    private function order(string $number, array $path = [], array $with = []): Order
    {
        $order = app(OrderFlow::class)->receive(new IncomingOrder(...[
            'number' => $number, 'customerName' => 'Client Essai', 'customerPhone' => '+212600000000', 'city' => 'Rabat', 'address' => '1 rue de l’Exemple',
            'total' => '100.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '100.00']], 'isTest' => false, ...$with,
        ]), Connection::where('kind', 'store')->sole()->id)->fresh();
        foreach ($path as $status) {
            $this->assertTrue(app(OrderWriter::class)->change($order, OrderStatus::from($status)));
        }

        return $order->fresh();
    }

    // À traiter

    public function test_each_kind_of_problem_has_its_group_and_leaves_when_solved(): void
    {
        $this->get('/')->assertSee(__('todo.nothing'));
        $call = $this->order('EL-1', ['awaiting_reply', 'to_call']);
        Alert::create(['order_id' => $call->id, 'key' => 'text:x', 'text' => 'Mon rappel à moi']);
        $failed = $this->order('EL-2', ['confirmed', 'parcel_created', 'refused']);
        foreach (['city_unknown' => 'EL-3', 'message_uncertain' => 'EL-4', 'parcel_uncertain' => 'EL-5', 'courier_missing' => 'EL-6'] as $problem => $number) {
            Alert::create(['order_id' => $this->order($number)->id, 'key' => "problem:$problem", 'text' => "Texte $problem"]);
        }
        Alert::create(['order_id' => $this->order('EL-7')->id, 'key' => 'text:y', 'text' => 'Alerte seule']);
        Connection::create(['kind' => 'courier', 'company' => 'demo_a', 'credentials' => ['key' => 'x'], 'verified_at' => now()])->failed('rejected');

        $groups = array_map(fn ($group) => array_map(fn ($item) => $item['order']->number, $group['items']), ToDo::groups());
        $this->assertSame(['no_answer' => ['EL-1'], 'city' => ['EL-3'], 'message' => ['EL-4'], 'delivery' => ['EL-2'], 'parcel' => ['EL-5'], 'company' => ['EL-6'], 'own' => ['EL-7']], $groups);
        $page = $this->get('/')->assertDontSee(__('todo.nothing'))->assertSee('Mon rappel à moi')->assertSee(__('alerts.links.city_unknown'))
            ->assertSee(__('connections.problem.rejected.0', ['name' => 'Livreur Démo A']));
        foreach (array_keys($groups) as $group) {
            $page->assertSee(__("todo.groups.$group"));
        }

        app(OrderFlow::class)->confirm($call);
        app(OrderWriter::class)->change($failed, OrderStatus::Returned);
        $this->assertSame(['city', 'message', 'parcel', 'company', 'own'], array_keys(ToDo::groups()));
        $this->post(route('alerts.done', Alert::where('text', 'Alerte seule')->sole()->id))->assertRedirect(route('home'));
        $this->assertArrayNotHasKey('own', ToDo::groups());
    }

    public function test_a_long_list_is_cut_and_says_how_many_are_left(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            $this->order("EL-$i", ['awaiting_reply', 'to_call']);
            Alert::create(['order_id' => $this->order("AL-$i")->id, 'key' => 'text:x', 'text' => 'Rappel']);
        }
        $this->get('/')->assertSee(__('todo.more', ['count' => 7]))->assertSee('statut=to_call')->assertSee(trans_choice('todo.others', 4));
    }

    // Figures

    public function test_nothing_is_shown_before_there_is_enough(): void
    {
        $this->get('/')->assertSee(__('figures.nothing'))->assertDontSee('data-rate', false);
        // Test orders change nothing
        $this->order('EL-T', ['confirmed', 'parcel_created', 'delivered'], ['isTest' => true]);
        $this->get('/')->assertSee(__('figures.nothing_text'))->assertDontSee('data-rate', false);

        for ($i = 1; $i <= 4; $i++) {
            $this->order("EL-$i", ['confirmed', 'parcel_created', 'delivered']);
        }
        $rate = fn (string $name) => preg_match('~data-rate="'.$name.'".*?<p class="[^"]*(?:text-display|text-lead)[^"]*">(.*?)</p>~s', $this->get('/resultats')->getContent(), $m) ? trim($m[1]) : 'missing';
        $this->assertSame([__('figures.nothing'), __('figures.nothing')], [$rate('confirmation'), $rate('delivery')]);
        $this->order('EL-5');
        $this->assertSame([__('figures.percent', ['value' => 80]), __('figures.nothing')], [$rate('confirmation'), $rate('delivery')]);
        $this->order('EL-6', ['confirmed', 'parcel_created', 'returned']);
        $this->assertSame([__('figures.percent', ['value' => 80]), __('figures.percent', ['value' => 20])], [$rate('delivery'), $rate('return')]);
        $this->get('/resultats')->assertSee('4 livrés sur 5 terminés')->assertSee('5 confirmées sur 6 reçues');
        $this->get('/')->assertSee('5 confirmées sur 6 reçues');
    }

    public function test_cash_counts_only_delivered_orders_not_yet_paid(): void
    {
        $delivered = ['confirmed', 'parcel_created', 'delivered'];
        $first = $this->order('EL-1', $delivered, ['total' => '1249.50']);
        $this->order('EL-2', $delivered, ['total' => '100.25']);
        $this->order('EL-3', ['confirmed', 'parcel_created', 'out_for_delivery'], ['total' => '5000']);
        $this->order('EL-4', [...$delivered, 'returned'], ['total' => '7000']);
        $this->order('EL-5', $delivered, ['total' => '9000', 'isTest' => true]);
        $this->assertSame([2, '1349.75'], [Figures::cash()->orders, Figures::cash()->total]);
        $this->get('/')->assertSee("1\u{a0}349,75\u{a0}DH");
        app(OrderFlow::class)->markPaid($first, true);
        $this->assertSame([1, '100.25'], [Figures::cash()->orders, Figures::cash()->total]);
        // Money stays due whatever the chosen period
        Order::query()->update(['created_at' => now()->subYear()]);
        $this->get('/?periode=7')->assertSee("100,25\u{a0}DH");
    }

    public function test_the_period_starts_at_midnight_in_morocco(): void
    {
        $midnight = now('Africa/Casablanca')->startOfDay()->subDays(6);
        foreach (['EL-1' => $midnight->copy()->subSecond(), 'EL-2' => $midnight] as $number => $at) {
            Order::whereKey($this->order($number)->id)->update(['created_at' => $at->copy()->utc()]);
        }
        $this->assertSame([1, 2, 2], array_map(fn ($period) => (new Figures((string) $period))->totals()->received, [7, 30, 'tout']));
        foreach (['x', '8', ''] as $unknown) {
            $this->get("/?periode=$unknown")->assertOk();
        }
        $this->get('/?periode[]=7')->assertOk();
        $this->get('/resultats?periode[]=7')->assertOk();
    }

    public function test_the_numbers_of_the_moment_are_counted_again_in_php(): void
    {
        FakeOrders::create($this->seller, 200);
        $midnight = now('Africa/Casablanca')->startOfDay();
        foreach (['EL-1' => $midnight->copy()->subSecond(), 'EL-2' => $midnight, 'EL-3' => now()] as $number => $at) {
            Order::whereKey($this->order($number)->id)->update(['created_at' => $at->copy()->utc()]);
        }
        $this->order('EL-T', ['confirmed', 'parcel_created', 'out_for_delivery'], ['isTest' => true]);
        $real = Order::all()->where('is_test', false);
        $now = Figures::now();
        $this->assertSame(2, $now->today);
        $this->assertSame([$real->filter(fn ($order) => $order->created_at->gte($midnight))->count(), $real->whereIn('status', OrderStage::Delivery->statuses())->count(), $real->where('status', OrderStatus::Refused)->count()],
            [$now->today, $now->delivering, $now->failed]);
        $this->get('/')->assertSee(trans_choice('pages.home.delivering.2', $now->failed));
    }

    public function test_a_customer_silent_for_a_day_is_shown_and_the_order_does_not_change(): void
    {
        $order = $this->order('EL-1', ['awaiting_reply']);
        $this->travel(ToDo::WAITING_HOURS * 60 - 1)->minutes();
        $this->assertArrayNotHasKey('waiting', ToDo::groups());
        $this->travel(1)->minutes();
        $this->assertSame('EL-1', ToDo::groups()['waiting']['items'][0]['order']->number);
        $this->get('/')->assertSee(__('todo.groups.waiting'))->assertSee('Aucune réponse depuis plus de 24 heures.');
        $this->assertSame(OrderStatus::AwaitingReply, $order->fresh()->status);
        [$other] = $this->shop();
        $this->actingAs($other)->get('/')->assertDontSee('EL-1');
        $this->assertSame([], ToDo::groups());
    }

    /** The same figures counted a second time, one order after the other, without the database's help. */
    #[DataProvider('periods')]
    public function test_every_figure_is_right(string $period): void
    {
        Templates::activate(Templates::for('confirm_ship'));
        FakeOrders::create($this->seller, 300);
        $this->order('EL-T', ['confirmed', 'parcel_created', 'delivered'], ['isTest' => true]);
        $since = $period === 'tout' ? null : now('Africa/Casablanca')->startOfDay()->subDays((int) $period - 1);
        $all = Order::with(['parcel', 'runs'])->get()->where('is_test', false);
        $orders = $since === null ? $all : $all->filter(fn ($order) => $order->created_at->gte($since));
        $this->assertGreaterThan(12, $orders->count());
        $figures = new Figures($period);

        $count = fn ($orders) => [
            'received' => $orders->count(), 'confirmed' => $orders->whereNotNull('confirmed_at')->count(),
            'delivered' => $orders->where('status', OrderStatus::Delivered)->count(), 'returned' => $orders->where('status', OrderStatus::Returned)->count(),
            'finished' => $orders->whereIn('status', [OrderStatus::Delivered, OrderStatus::Returned, OrderStatus::Refused])->count(),
        ];
        $this->assertEquals($count($orders), (array) $figures->totals());

        $byCity = $orders->groupBy(fn ($order) => Text::plain($order->city))->map($count);
        $this->assertCount(10, $figures->byCity(10));
        foreach ($figures->byCity(10) as $row) {
            $this->assertEquals($byCity[Text::plain($row->name)], array_diff_key((array) $row, ['name' => 1]), $row->name);
        }
        $this->assertSame($byCity->max('received'), $figures->byCity(10)->first()->received);

        $this->assertCount(6, $figures->byProduct(10));
        foreach ($figures->byProduct(10) as $row) {
            $with = $orders->filter(fn ($order) => in_array($row->name, array_column($order->items, 'name'), true));
            $this->assertEquals($count($with), array_diff_key((array) $row, ['name' => 1]), $row->name);
        }

        foreach ($figures->byCompany() as $row) {
            $sent = $orders->filter(fn ($order) => $order->parcel?->company === $row->company);
            $times = $sent->where('status', OrderStatus::Delivered)->map(fn ($order) => $order->parcel->created_at->diffInSeconds($order->delivered_at));
            $this->assertEquals([$sent->count(), ...array_values(array_slice($count($sent), 2)), $times->count()], [$row->parcels, $row->delivered, $row->returned, $row->finished, $row->timed]);
            $this->assertEqualsWithDelta($times->avg(), (float) $row->seconds, 1);
        }

        $row = $figures->byAutomation()->sole();
        $this->assertSame([$orders->count(), $orders->whereNotNull('confirmed_at')->count(), $orders->filter(fn ($order) => $order->runs->contains(fn ($run) => $run->status->value === 'failed'))->count()],
            [$row['orders'], $row['confirmed'], $row['failed']]);
        $due = $all->where('status', OrderStatus::Delivered)->whereNull('paid_at');
        $this->assertSame([$due->count(), number_format($due->sum(fn ($order) => (float) $order->total), 2, '.', '')], [Figures::cash()->orders, Figures::cash()->total]);
    }

    public static function periods(): array
    {
        return [['7'], ['30'], ['tout']];
    }

    public function test_an_uncertain_parcel_found_later_is_not_a_failure(): void
    {
        $automation = Templates::for('confirm_ship');
        Templates::activate($automation);
        $order = $this->order('EL-1');
        AutomationRun::sole()->update(['status' => 'stopped', 'reason' => 'uncertain']);
        $parcel = Parcel::create(['order_id' => $order->id, 'company' => 'demo_a', 'status' => 'uncertain', 'reference' => 'x']);
        $this->assertSame(1, (new Figures('30'))->byAutomation()->sole()['failed']);
        $parcel->update(['status' => 'created']);
        $this->assertSame(0, (new Figures('30'))->byAutomation()->sole()['failed']);
    }

    // 1,000 orders

    public function test_a_thousand_orders_stay_fast_and_need_few_questions_to_the_database(): void
    {
        FakeOrders::create($this->seller, 1000);
        $order = Order::where('status', 'delivered')->first();
        $this->get('/');
        $slow = [];
        foreach (['/', '/?periode=tout', '/resultats?periode=tout', '/suivi?vue=etapes', '/suivi', '/suivi?page=40', '/suivi?q=amina', '/suivi?ville=casablanca&statut=delivered', "/suivi/{$order->id}"] as $address) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            $this->get($address)->assertOk();
            $time = (hrtime(true) - $start) / 1e6;
            $log = DB::getQueryLog();
            fwrite(STDERR, sprintf("  1000 orders %-42s %4.0f ms, %2d queries, %3.0f ms in PostgreSQL\n", $address, $time, count($log), array_sum(array_column($log, 'time'))));
            $this->assertLessThan(30, count($log), "$address asks once for each order");
            // Generous, for a busy computer. The usual times are in docs/architecture.md.
            if ($time > 1500) {
                $slow[] = $address;
            }
        }
        $this->assertSame([], $slow);
    }

    public function test_fake_orders_exist_only_in_development(): void
    {
        $this->artisan('demo:orders', ['email' => $this->seller->email, 'count' => 3])->assertSuccessful();
        $this->assertSame(3, Order::count());
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('demo:orders', ['email' => $this->seller->email])->assertFailed();
        $this->expectException(RuntimeException::class);
        FakeOrders::create($this->seller, 1);
    }

    // Other sellers

    public function test_sellers_never_see_each_others_orders_or_figures(): void
    {
        [$other] = $this->shop();
        FakeOrders::create($other, 60);
        $this->order('SECRET-1', ['awaiting_reply', 'to_call'], ['customerName' => 'Voisin Secret', 'city' => 'Ville Secrète', 'items' => [['name' => 'Produit Secret', 'quantity' => 1, 'unit_price' => '1']]]);
        Alert::create(['order_id' => Order::where('number', 'SECRET-1')->sole()->id, 'key' => 'problem:city_unknown', 'text' => 'Alerte secrète']);
        $theirs = [(array) (new Figures('tout'))->totals(), (array) Figures::cash()];

        // A seller with nothing
        $this->actingAs($this->seller);
        $this->assertSame([], ToDo::groups());
        $this->assertTrue(Figures::none());
        $this->assertSame([0, '0'], [Figures::cash()->orders, Figures::cash()->total]);
        $this->assertSame([0, 0, 0], array_values((array) Figures::now()));
        $this->get('/resultats')->assertSee(__('figures.nothing_text'))->assertDontSee('Secret');
        $this->get('/?periode=tout')->assertSee(__('figures.nothing_text'))->assertDontSee('Secret')->assertDontSee('FAUX-');

        // A seller with their own orders, in the same cities and with the same products
        FakeOrders::create($this->seller, 40);
        $figures = new Figures('tout');
        $this->assertSame(40, $figures->totals()->received);
        $this->assertSame(Order::whereNotNull('confirmed_at')->count(), $figures->byCompany()->sum('parcels'));
        $this->assertLessThanOrEqual(40, $figures->byCity(10)->sum('received'));
        $this->assertSame([40], $figures->byAutomation()->pluck('orders')->all());
        $this->assertSame(1, Automation::count());
        $mine = Order::pluck('number');
        $this->get('/?periode=tout')->assertDontSee('Secr');
        $this->get('/resultats?periode=tout')->assertDontSee('Secr');
        $this->get('/suivi?vue=etapes')->assertSee('FAUX-')->assertDontSee('Secr');
        $list = Livewire::test(Orders::class);
        for ($page = 1; $page <= 2; $page++) {
            $list->viewData('orders')->each(fn ($order) => $this->assertTrue($mine->contains($order->number)));
            $list->call('nextPage');
        }
        $this->assertSame(40, $list->viewData('orders')->total());

        // Nobody known: nothing at all
        auth()->logout();
        $this->assertSame(0, app(Tenant::class)->id() ?? 0);
        $this->assertSame([0, 0], [Figures::cash()->orders, (new Figures('tout'))->byProduct()->count()]);
        $this->actingAs($other);
        $this->assertSame($theirs, [(array) (new Figures('tout'))->totals(), (array) Figures::cash()]);
    }
}
