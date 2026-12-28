<?php

namespace Tests\Feature;

use App\Automations\Templates;
use App\Enums\OrderStatus;
use App\Models\AutomationRun;
use App\Models\Connection;
use App\Models\Message;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\FakeOrder;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/' => 'home', '/suivi' => 'orders', '/automatisations' => 'automations', '/messages' => 'messages', '/reglages/connexions' => 'connections', '/reglages' => 'settings'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-11 10:00:00');
    }

    private function sellerWithAnOrder(): string
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Voisine', 'setup_completed_at' => now()]);

        return app(Tenant::class)->run($seller->id, function () {
            Templates::activate(Templates::for('confirm_only'));
            $store = Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x'], 'problem' => 'bad_time']);

            return app(OrderFlow::class)->receive(FakeOrder::make(), $store->id)->number;
        });
    }

    public function test_the_menu_has_every_page_and_marks_the_current_one(): void
    {
        $this->actingAs(Seller::factory()->create()->fresh());

        foreach (self::PAGES as $address => $name) {
            $html = $this->get($address)->assertOk()->getContent();
            preg_match('~<nav.*?</nav>~s', $html, $menu);
            // Six pages, and "Plus" on phones for the two that do not fit
            $this->assertSame(7, substr_count($menu[0], '<li'));
            $this->assertSame(2, substr_count($menu[0], 'max-md:hidden"><a') + preg_match_all('~<li class="[^"]*max-md:hidden~', $menu[0]));
            $this->assertMatchesRegularExpression('~aria-current="page"[^>]*>.*?'.__("ui.nav.$name").'~s', $menu[0]);
            $this->assertSame(1, substr_count($menu[0], 'aria-current'));
        }
    }

    public function test_an_empty_page_gives_one_benefit_and_one_button(): void
    {
        $this->actingAs(Seller::factory()->create()->fresh());

        foreach (['/suivi' => 'orders', '/automatisations' => 'automations', '/messages' => 'messages'] as $address => $name) {
            $html = $this->get($address)->assertSee(__("pages.$name.empty_text"))->getContent();
            preg_match('~<main.*?</main>~s', $html, $main);
            $this->assertSame(1, substr_count($main[0], 'bg-action hover:'), "$address: one main button");
        }
    }

    public function test_the_pages_show_the_sellers_data_and_never_anothers(): void
    {
        $number = $this->sellerWithAnOrder();
        $owner = Seller::sole();

        $this->actingAs($owner);
        $this->get('/')->assertSee($number)->assertSee(__('connections.problem.bad_time.1'));
        $this->get('/suivi')->assertSee($number)->assertSee(OrderStatus::AwaitingReply->label());
        $this->get('/automatisations')->assertSee(__('automations.confirm_only.name'))->assertSee(__('pages.automations.on'));
        $this->get('/messages')->assertSee($number)->assertSee('Boutique Voisine');

        $this->actingAs(Seller::factory()->create()->fresh());
        foreach (array_keys(self::PAGES) as $address) {
            $this->get($address)->assertOk()->assertDontSee($number)->assertDontSee('Boutique Voisine')
                ->assertDontSee(__('connections.problem.bad_time.0'))->assertDontSee(__('pages.automations.on').'<');
        }
        $this->get('/automatisations')->assertSee(__('pages.automations.empty_text'));
    }

    public function test_a_new_seller_finds_every_function_on_the_home_page_and_can_open_it(): void
    {
        $this->actingAs(Seller::factory()->create()->fresh());
        $functions = function (): array {
            preg_match('~<section[^>]*data-functions.*?(?=<section id="resultats")~s', $this->get('/')->assertOk()->getContent(), $part);
            preg_match_all('~href="([^"]+)"~', $part[0], $links);

            return $links[1];
        };

        $all = array_map(fn ($name) => route($name), ['orders', 'orders.new', 'settings.stores', 'automations', 'automations.new', 'messages', 'settings.whatsapp', 'settings.connect', 'settings.couriers', 'settings.cities', 'settings', 'demo']);
        $this->assertSame($all, $functions());
        foreach ($all as $address) {
            $this->get($address)->assertOk();
        }

        config(['couriers.demo_page' => false]);
        $this->assertNotContains(route('demo'), $functions());
    }

    public function test_the_home_page_invites_to_start_then_to_resume_the_setup(): void
    {
        $seller = Seller::factory()->create()->fresh();
        $this->actingAs($seller);
        $this->get('/')->assertSee(__('pages.home.start_title'))->assertDontSee(__('pages.home.resume_title'));

        $seller->update(['setup_step' => 2]);
        $this->get('/')->assertSee(__('pages.home.resume_title'))->assertDontSee(__('pages.home.start_title'));

        $seller->update(['setup_completed_at' => now()]);
        $this->get('/')->assertDontSee(__('pages.home.start_title'))->assertDontSee(__('pages.home.resume_title'));
    }

    public function test_the_shortcuts_leave_the_home_page_once_there_are_orders(): void
    {
        $this->sellerWithAnOrder();
        $this->actingAs(Seller::sole())->get('/')->assertOk()->assertDontSee('data-functions', false);
    }

    public function test_the_home_page_says_whether_messages_really_leave(): void
    {
        $seller = Seller::factory()->create()->fresh();
        $state = function () use ($seller): string {
            preg_match('~data-whatsapp="([^"]+)"~', $this->actingAs($seller)->get('/')->assertOk()->getContent(), $found);

            return $found[1];
        };
        $whatsapp = fn (array $with) => app(Tenant::class)->run($seller->id, fn () => tap(Connection::whatsapp() ?? new Connection(['kind' => 'whatsapp', 'company' => 'whatsapp', 'credentials' => ['key' => 'x']]))->fill($with)->save());

        $this->assertSame('none', $state());
        $this->get('/')->assertSee(__('pages.home.whatsapp.none.0'));
        $whatsapp(['verified_at' => now()]);
        $this->assertSame('unfinished', $state());
        $whatsapp(['listening_at' => now(), 'live_since' => now()]);
        $this->assertSame('live_none', $state());

        // One message that really left, then a problem
        app(Tenant::class)->run($seller->id, function () {
            Templates::activate(Templates::for('confirm_only'));
            $store = Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => 'x'], 'verified_at' => now()]);
            $order = app(OrderFlow::class)->receive(FakeOrder::make(), $store->id);
            // A fake order never says that real messages leave
            Message::updateOrCreate(['order_id' => $order->id], ['run_id' => AutomationRun::sole()->id, 'position' => 0, 'text_hash' => 'x', 'text' => 'Bonjour', 'status' => 'sent']);
        });
        $this->assertSame('live_none', $state());
        DB::table('orders')->update(['is_test' => false]);
        $this->assertSame('live', $state());
        $this->get('/')->assertSee(__('pages.home.whatsapp.live.0'))->assertDontSee(':time');
        $whatsapp(['problem' => 'wa_rejected']);
        $this->assertSame('problem', $state());

        // Someone else sees only their own state
        $seller = Seller::factory()->create()->fresh();
        preg_match('~data-whatsapp="([^"]+)"~', $this->actingAs($seller)->get('/')->getContent(), $found);
        $this->assertSame('none', $found[1]);
    }

    public function test_a_file_is_offered_only_to_the_seller_who_works_with_files(): void
    {
        $owner = Seller::factory()->create()->fresh();
        $store = app(Tenant::class)->run($owner->id, fn () => Connection::addStore('csv_file', 'x'));

        $this->actingAs($owner)->get('/')->assertSee(route('stores.file', $store->id));
        $this->actingAs(Seller::factory()->create()->fresh())->get('/')->assertDontSee(route('stores.file', $store->id));
    }

    public function test_visitors_cannot_open_the_pages(): void
    {
        // "/" is the public website for them: see SiteTest.
        foreach (array_diff(array_keys(self::PAGES), ['/']) as $address) {
            $this->get($address)->assertRedirect('/connexion');
        }
    }

    public function test_the_components_page_exists_only_in_development(): void
    {
        $this->get('/composants')->assertOk()->assertSee(__('gallery.title'));
        $this->app->detectEnvironment(fn () => 'production');
        $this->get('/composants')->assertNotFound();
    }

    public function test_every_status_has_its_words_color_and_icon(): void
    {
        foreach (OrderStatus::cases() as $status) {
            $this->assertTrue(Lang::has("orders.status.{$status->value}"));
            $this->blade('<x-status :status="$status" />', ['status' => $status])->assertSee($status->label())->assertSee('<svg', false);
        }
    }

    public function test_error_pages_are_in_plain_french(): void
    {
        $this->get('/nulle-part')->assertNotFound()->assertSee(__('ui.page_error.404.1'))->assertSee(__('ui.back_home'));
        foreach ([419, 429, 500, 503] as $code) {
            $this->view("errors.$code")->assertSee(__("ui.page_error.$code.1"));
        }
    }
}
