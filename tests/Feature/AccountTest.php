<?php

namespace Tests\Feature;

use App\Livewire\Login;
use App\Livewire\Register;
use App\Models\Seller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_up_opens_the_setup(): void
    {
        Livewire::test(Register::class)
            ->set(['name' => 'Vendeur Essai', 'email' => 'vendeur@example.com', 'password' => 'mot-de-passe'])
            ->call('save')->assertRedirect(route('setup'));

        $this->assertAuthenticated();
        $this->assertNotSame('mot-de-passe', Seller::sole()->password);
    }

    public function test_an_address_is_used_once(): void
    {
        Seller::factory()->create(['email' => 'vendeur@example.com']);

        Livewire::test(Register::class)
            ->set(['name' => 'Autre', 'email' => 'vendeur@example.com', 'password' => 'mot-de-passe'])
            ->call('save')->assertHasErrors(['email' => 'unique']);
    }

    public function test_login_returns_to_an_unfinished_setup_then_to_the_home_page(): void
    {
        $seller = Seller::factory()->create(['password' => 'mot-de-passe']);
        $login = fn () => Livewire::test(Login::class)->set(['email' => $seller->email, 'password' => 'mot-de-passe'])->call('save');

        $login()->assertRedirect(route('setup'));
        auth()->logout();
        $seller->update(['setup_completed_at' => now()]);
        $login()->assertRedirect(route('home'));
    }

    public function test_login_is_blocked_after_five_failures(): void
    {
        $seller = Seller::factory()->create(['password' => 'mot-de-passe']);
        $page = Livewire::test(Login::class)->set('email', $seller->email);
        foreach (range(1, 5) as $_) {
            $page->set('password', 'faux')->call('save')->assertSee(__('auth.failed'));
        }

        $page->set('password', 'mot-de-passe')->call('save')->assertSee(__('auth.throttle'));
        $this->assertGuest();
    }

    public function test_visitors_must_log_in(): void
    {
        $this->get('/')->assertRedirect('/connexion');
        $this->get('/configuration')->assertRedirect('/connexion');
    }
}
