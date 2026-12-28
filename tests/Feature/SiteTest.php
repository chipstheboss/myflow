<?php

namespace Tests\Feature;

use App\Couriers\Couriers;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\FakeOrder;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_sees_the_website_and_no_sellers_data(): void
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Voisine']);
        $number = app(Tenant::class)->run($seller->id, fn () => app(OrderFlow::class)->receive(FakeOrder::make(), null)->number);

        $this->get('/')->assertOk()->assertViewIs('site.home')->assertSee(route('register'))->assertSee(route('login'))
            ->assertDontSee('Boutique Voisine')->assertDontSee($number)->assertDontSee($seller->email);
    }

    public function test_the_delivery_companies_are_shown_as_ready_or_not(): void
    {
        $page = $this->get('/');
        foreach (app(Couriers::class)->real() + Couriers::soon() as $code => $name) {
            $page->assertSee(Couriers::logo($code))->assertSee($name);
        }
        $page->assertSee(__('site.couriers.soon'))->assertDontSee('Livreur Démo');
    }

    public function test_a_seller_sees_the_dashboard_at_the_same_address(): void
    {
        $this->actingAs(Seller::factory()->create()->fresh())->get('/')->assertOk()->assertViewIs('pages.home');
    }

    public function test_every_link_inside_the_page_leads_somewhere_and_no_word_is_missing(): void
    {
        $home = $this->get('/')->getContent();

        foreach ([$home, $this->get('/tarifs')->assertOk()->getContent()] as $html) {
            preg_match_all('~href="('.preg_quote(route('home')).')?/?#([^"]+)"~', $html, $links, PREG_SET_ORDER);
            $this->assertNotEmpty($links);
            foreach ($links as [, $address, $id]) {
                $this->assertSame(1, substr_count($address === '' ? $html : $home, " id=\"$id\""), "#$id");
            }
            $this->assertDoesNotMatchRegularExpression('~\bsite\.[a-z_]+~', strip_tags($html));
        }
    }

    public function test_the_three_packs_differ_and_show_their_price(): void
    {
        $html = $this->get('/tarifs')->assertOk()->assertSeeInOrder(["30\u{a0}$", "65\u{a0}$", "99\u{a0}$"])->getContent();

        $this->assertSame(3, substr_count($html, 'data-pack='));
        $options = array_column(__('site.pricing.packs'), 'options');
        $this->assertSame(array_merge(...$options), array_unique(array_merge(...$options)));
    }

    public function test_the_prices_show_no_sellers_data(): void
    {
        $seller = Seller::factory()->create(['name' => 'Vendeur Voisin', 'shop_name' => 'Boutique Voisine']);

        $this->get('/tarifs')->assertDontSee('Boutique Voisine')->assertDontSee($seller->email);
        $this->actingAs(Seller::factory()->create()->fresh())->get('/tarifs')->assertOk()->assertDontSee('Boutique Voisine')->assertDontSee('Vendeur Voisin')->assertDontSee($seller->email);
    }
}
