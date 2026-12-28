<?php

namespace Tests\Feature;

use App\Automations\Templates;
use App\Enums\OrderStatus;
use App\Models\Connection;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\FakeOrder;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/' => 'home', '/suivi' => 'orders', '/automatisations' => 'automations', '/messages' => 'messages', '/reglages' => 'settings'];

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

    public function test_the_menu_has_five_pages_and_marks_the_current_one(): void
    {
        $this->actingAs(Seller::factory()->create()->fresh());

        foreach (self::PAGES as $address => $name) {
            $html = $this->get($address)->assertOk()->getContent();
            preg_match('~<nav.*?</nav>~s', $html, $menu);
            $this->assertSame(5, substr_count($menu[0], '<li'));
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
            $this->assertSame(1, substr_count($main[0], 'bg-brand hover:'), "$address: one main button");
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

    public function test_visitors_cannot_open_the_pages(): void
    {
        foreach (array_keys(self::PAGES) as $address) {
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
