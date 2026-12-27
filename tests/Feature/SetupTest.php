<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Livewire\Setup;
use App\Models\Automation;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Seller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class SetupTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'fausse-cle-pour-les-tests-WXYZ';

    private function seller(int $step = 5): Seller
    {
        $seller = Seller::factory()->create(['setup_step' => $step, 'shop_name' => 'Boutique Essai'])->fresh();
        $this->actingAs($seller);

        return $seller;
    }

    private function at(int $step)
    {
        return Livewire::test(Setup::class, ['step' => $step]);
    }

    public function test_the_shop_is_saved_and_the_seller_comes_back_to_the_next_step(): void
    {
        $seller = $this->seller(1);

        $this->at(1)->set(['shopName' => 'Ma boutique', 'shopCity' => 'Rabat', 'shopPhone' => '06 00-00.00 00'])
            ->call('saveShop')->assertHasNoErrors()->assertRedirect(route('setup', 2));

        $this->assertSame('+212600000000', $seller->fresh()->shop_phone);
        $this->get('/configuration')->assertOk()->assertSee(__('setup.store.heading'));
        $this->get('/configuration/1')->assertSee('Ma boutique');
    }

    public function test_wrong_phone_numbers_are_refused(): void
    {
        $this->seller(1);
        foreach (['0123', '+33612345678', '061234567', '06123456789'] as $phone) {
            $this->at(1)->set(['shopName' => 'A', 'shopCity' => 'B', 'shopPhone' => $phone])
                ->call('saveShop')->assertHasErrors('shopPhone');
        }
    }

    public function test_a_later_step_cannot_be_opened_early(): void
    {
        $this->seller(2);
        $this->get('/configuration/5')->assertRedirect(route('setup', 2));
        $this->get('/configuration/0')->assertRedirect(route('setup', 2));
    }

    public function test_the_store_key_is_shown_once_and_stored_encrypted(): void
    {
        $this->seller();
        $page = $this->at(2)->call('createStoreKey');
        $key = $page->get('newKey');

        $this->assertSame(40, strlen($key));
        $page->assertSee($key);
        $this->get('/configuration/2')->assertDontSee($key)->assertSee(substr($key, -4));
        $this->assertStringNotContainsString($key, DB::table('connections')->value('credentials'));
        $this->assertSame($key, Connection::sole()->credentials['key']);
    }

    public function test_waiting_too_long_explains_what_to_check(): void
    {
        $this->seller();
        $page = $this->at(2)->call('createStoreKey')->call('checkStore')->assertSee(__('setup.store.waiting'));
        $page->call('waitForStore')->assertSee(__('setup.store.waiting'));
        $this->travel(3)->minutes();
        $page->call('waitForStore')->assertSee(__('connections.problem.no_order.1'));
    }

    public function test_an_order_arriving_during_the_check_is_not_overwritten(): void
    {
        $this->seller();
        $this->at(2)->call('createStoreKey');
        $readBefore = Connection::sole();
        Connection::sole()->succeeded();

        $readBefore->startCheck();
        $readBefore->giveUpCheck();

        $this->assertSame('connected', Connection::sole()->state()->value);
        $this->assertNull(Connection::sole()->check_started_at);

        // The other way round: the check starts after the order's request read the connection.
        Connection::sole()->failed('bad_key');
        $readBefore = Connection::sole();
        Connection::sole()->startCheck();
        $readBefore->succeeded();

        $this->assertSame('connected', Connection::sole()->state()->value);
        $this->assertNull(Connection::sole()->check_started_at);
    }

    public function test_the_courier_key_is_encrypted_and_never_sent_back_or_logged(): void
    {
        $this->seller();
        $logs = [];
        Event::listen(MessageLogged::class, function ($event) use (&$logs) {
            $logs[] = $event->message.json_encode($event->context);
        });

        $page = $this->at(3)->set(['courierKey' => self::KEY, 'courierId' => 'client-42'])->call('checkCourier');

        $page->assertSet('courierKey', '')->assertDontSee(self::KEY)->assertDontSee('client-42')->assertSee('WXYZ')
            ->assertSee(__('connections.state_courier.connected'))->assertSee(__('setup.courier.simulated'));
        $this->get('/configuration/3')->assertDontSee(self::KEY);
        $this->get('/')->assertDontSee(self::KEY);
        $this->assertStringNotContainsString(self::KEY, DB::table('connections')->value('credentials'));
        $this->assertStringNotContainsString(self::KEY, implode($logs));
        $this->assertArrayNotHasKey('credentials', Connection::sole()->toArray());
    }

    public function test_courier_problems_say_how_to_fix_them_and_an_empty_key_keeps_the_old_one(): void
    {
        $this->seller();
        $page = $this->at(3)->call('checkCourier')->assertHasErrors('courierKey');
        $page->set('courierKey', 'REFUS')->call('checkCourier')->assertSee(__('connections.problem.rejected.1'));
        $page->set('courierKey', 'PANNE')->call('checkCourier')->assertSee(__('connections.problem.unavailable.1'));
        $page->call('checkCourier')->assertSee(__('connections.problem.unavailable.1'));
        $this->assertSame('PANNE', Connection::sole()->credentials['key']);
    }

    public function test_a_database_error_does_not_log_the_saved_values(): void
    {
        $logs = [];
        Event::listen(MessageLogged::class, function ($event) use (&$logs) {
            $logs[] = $event->message.json_encode($event->context);
        });
        try {
            DB::insert('insert into missing_table (phone) values (?)', ['+212600000000']);
        } catch (\Throwable $e) {
            report($e);
        }

        $this->assertStringContainsString('missing_table', implode($logs));
        $this->assertStringNotContainsString('+212600000000', implode($logs));
    }

    public function test_the_advised_automation_is_preselected_tested_and_turned_on(): void
    {
        $seller = $this->seller(4);
        $this->at(3)->set('courierKey', self::KEY)->call('checkCourier');
        $this->at(4)->assertSet('template', 'confirm_ship')->call('saveAutomation')->assertRedirect(route('setup', 5));

        $page = $this->at(5)->call('activate')->assertNoRedirect();
        $page->call('startTest')->assertSee(OrderStatus::AwaitingReply->label());
        $page->call('activate')->assertNoRedirect();
        $page->call('reply', true)->assertSee('TEST-')->assertSee(__('setup.test.done'));
        $this->assertFalse(Automation::sole()->active);

        $page->call('activate')->assertRedirect(route('home'));
        $this->assertTrue(Automation::sole()->active);
        $this->assertNotNull($seller->fresh()->setup_completed_at);
        $this->assertTrue(Order::sole()->is_test);
    }

    public function test_shipping_cannot_be_turned_on_without_the_courier(): void
    {
        $this->seller();
        $this->at(4)->call('saveAutomation');
        $this->at(5)->call('startTest')->call('reply', true)->assertSee(__('setup.test.courier_missing'))
            ->call('activate')->assertNoRedirect();
        $this->assertFalse(Automation::sole()->active);
    }

    public function test_the_other_cards_follow_their_own_rules(): void
    {
        $this->seller();
        $this->at(4)->set('template', 'confirm_remind')->call('saveAutomation');
        $this->at(5)->call('startTest')->call('noReply')->assertSee(__('orders.step.reminder_sent'))
            ->assertSee(OrderStatus::ToCall->label())->call('activate')->assertRedirect(route('home'));

        // Another card replaces the first one and must be tested again.
        $this->at(4)->set('template', 'confirm_only')->call('saveAutomation');
        $this->assertFalse(Automation::sole()->active);
        $this->at(5)->call('startTest')->assertDontSee(__('setup.test.silent'))->call('reply', false)
            ->assertSee(OrderStatus::Cancelled->label())->call('activate')->assertRedirect(route('home'));
        $this->at(4)->set('template', 'autre')->call('saveAutomation')->assertHasErrors('template');
    }

    public function test_another_sellers_data_stays_out_of_reach(): void
    {
        $this->seller();
        $first = $this->at(2)->call('createStoreKey')->get('newKey');
        $address = route('store.orders', Connection::sole()->public_id);
        $this->at(4)->set('template', 'confirm_only')->call('saveAutomation');
        $this->at(5)->call('startTest');
        $order = Order::sole();

        $this->seller();
        $this->assertSame([0, 0, 0], [Connection::count(), Order::count(), Automation::count()]);
        $this->assertNull(Order::find($order->id));
        $this->get('/configuration/2')->assertDontSee($address)->assertDontSee(substr($first, -4));
        $this->get('/')->assertDontSee($order->number);
        $this->at(4)->call('saveAutomation');
        $this->at(5)->call('reply', true);
        $this->assertSame('awaiting_reply', DB::table('orders')->where('id', $order->id)->value('status'));
        $this->at(3)->set('courierKey', self::KEY)->call('checkCourier');
        $this->assertSame(1, DB::table('connections')->where('seller_id', $order->seller_id)->count());
    }

    public function test_the_step_cannot_be_changed_from_the_browser(): void
    {
        $this->seller(1);
        $this->expectExceptionMessage('Cannot update locked property');
        $this->at(1)->set('step', 5);
    }
}
