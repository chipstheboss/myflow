<?php

namespace Tests\Feature;

use App\Livewire\Admin\Clients;
use App\Livewire\Admin\Login as AdminLogin;
use App\Livewire\Login;
use App\Livewire\Register;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Seller;
use App\Support\Tenant;
use Database\Seeders\FakeOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create(['email' => 'admin@example.com', 'password' => 'mot-de-passe-admin']);
    }

    public function test_the_command_creates_an_admin_then_changes_the_password(): void
    {
        $this->artisan('admin:create', ['email' => 'Admin@example.com'])->expectsQuestion('Password', 'mot-de-passe-admin')->assertSuccessful();
        $first = Admin::sole();
        $this->assertSame('admin@example.com', $first->email);
        $this->assertNotSame('mot-de-passe-admin', $first->password);

        $this->artisan('admin:create', ['email' => 'admin@example.com'])->expectsQuestion('Password', 'un-autre-mot-de-passe')->assertSuccessful();
        $this->assertNotSame($first->password, Admin::sole()->password);

        $this->artisan('admin:create', ['email' => 'autre@example.com'])->expectsQuestion('Password', 'court')->assertFailed();
        $this->assertSame(1, Admin::count());
    }

    public function test_sign_up_only_ever_creates_a_client(): void
    {
        $this->get('/inscription')->assertOk()->assertDontSee('admin')->assertDontSee('role"', false);
        Livewire::test(Register::class)
            ->set(['name' => 'Vendeur Essai', 'email' => 'vendeur@example.com', 'password' => 'mot-de-passe'])
            ->call('save')->assertRedirect(route('home'));

        $this->assertSame(1, Seller::count());
        $this->assertSame(0, Admin::count());
        $this->get('/administration')->assertForbidden();
    }

    public function test_each_login_accepts_only_its_own_accounts(): void
    {
        $this->admin();
        Seller::factory()->create(['email' => 'vendeur@example.com', 'password' => 'mot-de-passe']);

        Livewire::test(Login::class)->set(['email' => 'admin@example.com', 'password' => 'mot-de-passe-admin'])->call('save')->assertSee(__('auth.failed'));
        Livewire::test(AdminLogin::class)->set(['email' => 'vendeur@example.com', 'password' => 'mot-de-passe'])->call('save')->assertSee(__('auth.failed'));
        $this->assertGuest('web');
        $this->assertGuest('admin');

        Livewire::test(AdminLogin::class)->set(['email' => 'admin@example.com', 'password' => 'mot-de-passe-admin'])->call('save')->assertRedirect(route('admin.clients'));
        $this->assertAuthenticated('admin');
        $this->assertGuest('web');
    }

    public function test_the_admin_login_is_blocked_after_five_failures(): void
    {
        $this->admin();
        $page = Livewire::test(AdminLogin::class)->set('email', 'admin@example.com');
        foreach (range(1, 5) as $_) {
            $page->set('password', 'faux')->call('save')->assertSee(__('auth.failed'));
        }

        $page->set('password', 'mot-de-passe-admin')->call('save')->assertSee(__('auth.throttle'));
        $this->assertGuest('admin');
    }

    public function test_visitors_and_clients_never_reach_the_admin_pages(): void
    {
        $this->get('/administration')->assertRedirect('/administration/connexion');
        $this->actingAs(Seller::factory()->create()->fresh());
        foreach (['/administration', '/administration/erreurs', '/administration/clients/'.Seller::sole()->id] as $address) {
            $this->get($address)->assertForbidden()->assertSee(__('ui.page_error.403.0'));
        }
        $this->post('/administration/deconnexion')->assertForbidden();
        Livewire::test(Clients::class)->assertForbidden();
    }

    public function test_an_admin_is_never_taken_for_the_seller_with_the_same_number(): void
    {
        $seller = Seller::factory()->create();
        FakeOrders::create($seller, 1);
        $admin = $this->admin();
        DB::table('admins')->update(['id' => $seller->id]);

        $this->actingAs($admin->newQuery()->sole(), 'admin');

        $this->assertNull(app(Tenant::class)->id());
        $this->assertSame(0, Order::count());
        $this->get('/')->assertViewIs('site.home');
        $this->get('/suivi')->assertRedirect('/connexion');
    }

    public function test_the_admin_sees_the_clients_but_no_customer(): void
    {
        $busy = Seller::factory()->create(['shop_name' => 'Boutique Atlas', 'setup_completed_at' => now()]);
        FakeOrders::create($busy, 3);
        Seller::factory()->create(['shop_name' => 'Boutique Rif', 'setup_step' => 2]);
        $customer = app(Tenant::class)->run($busy->id, fn () => Order::first());

        $html = $this->actingAs($this->admin(), 'admin')->get('/administration')->assertOk()
            ->assertSee('Boutique Atlas')->assertSee('Boutique Rif')->assertSee('3 commandes')->assertSee('Aucune commande')->assertSee(__('admin.status.active'))->assertSee(__('admin.status.setup'))
            ->getContent();
        foreach ([$customer->customer_name, $customer->customer_phone, $customer->address, $customer->number] as $private) {
            $this->assertNotEmpty($private);
            $this->assertStringNotContainsString(e($private), $html);
        }

        Livewire::test(Clients::class)->set('q', 'atlas')->assertSee('Boutique Atlas')->assertDontSee('Boutique Rif')
            ->set('q', '%')->assertDontSee('Boutique Atlas');
    }

    public function test_a_blocked_client_leaves_at_once_and_returns_when_unblocked(): void
    {
        $seller = Seller::factory()->create(['password' => 'mot-de-passe', 'setup_completed_at' => now()])->fresh();
        $other = Seller::factory()->create();
        $login = fn (string $password = 'mot-de-passe') => Livewire::test(Login::class)->set(['email' => $seller->email, 'password' => $password])->call('save');
        $this->actingAs($this->admin(), 'admin');

        Livewire::test(Clients::class)->call('block', $seller->id)->assertSee(__('admin.status.blocked'));
        $this->assertNotNull($seller->fresh()->blocked_at);
        $this->assertNull($other->fresh()->blocked_at);

        $this->actingAs($seller->fresh(), 'web')->get('/')->assertRedirect('/connexion');
        $this->assertGuest('web');
        $this->get('/connexion')->assertSee(__('auth.blocked'));
        $login()->assertSee(__('auth.blocked'));
        $login('faux')->assertSee(__('auth.failed'))->assertDontSee(__('auth.blocked'));
        $this->assertGuest('web');

        Livewire::test(Clients::class)->call('unblock', $seller->id);
        $login()->assertRedirect(route('home'));
        $this->assertAuthenticated('web');
    }

    public function test_the_public_roles_of_supabase_read_nothing(): void
    {
        // Roles belong to the whole server, but everything here is undone at the end of the test.
        DB::statement('create role anon');
        DB::statement('grant all on all tables in schema public to anon');
        DB::statement('alter default privileges in schema public grant all on tables to anon');
        $can = fn (string $table) => DB::scalar("select has_table_privilege('anon', ?, 'select')", [$table]);
        $this->assertTrue($can('sellers'));

        (require database_path('migrations/0000_01_01_000000_close_public_data_access.php'))->up();
        DB::statement('create table created_later (id int)');

        $this->assertFalse($can('sellers'));
        $this->assertFalse($can('created_later'));
    }
}
