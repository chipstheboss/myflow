<?php

namespace Tests\Feature;

use App\Jobs\RunAutomations;
use App\Models\Automation;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReceiveOrderTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'cle-boutique-fausse';

    private const ORDER = [
        'number' => 'EL-ESSAI-1', 'customer' => ['name' => 'Client Essai', 'phone' => '+212600000000'],
        'city' => 'Rabat', 'address' => '1 rue de l’Exemple', 'total' => '199.00',
        'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']],
    ];

    /** @return array{int, string} */
    private function connection(string $template = 'confirm_only', bool $active = true): array
    {
        $seller = Seller::factory()->create(['shop_name' => 'Boutique Essai']);

        return app(Tenant::class)->run($seller->id, function () use ($seller, $template, $active) {
            Automation::create(['template' => $template, 'rules' => config("myflow.automations.$template"), 'active' => $active]);

            return [$seller->id, Connection::create(['kind' => 'ellectroma', 'credentials' => ['key' => self::KEY]])->public_id];
        });
    }

    private function send(string $publicId, array $order = self::ORDER, string $key = self::KEY, ?int $time = null)
    {
        $body = json_encode($order);
        $time ??= now()->timestamp;

        return $this->call('POST', "/boutique/$publicId/commandes", server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_MYFLOW_TIME' => $time,
            'HTTP_X_MYFLOW_SIGNATURE' => hash_hmac('sha256', "$time.$body", $key),
        ], content: $body);
    }

    private function row(): object
    {
        return DB::table('connections')->orderBy('id')->first();
    }

    public function test_a_signed_order_is_saved_once_for_the_right_seller_and_starts_the_automation(): void
    {
        [$sellerId, $id] = $this->connection();
        $this->connection();

        $this->send($id)->assertCreated();
        $this->send($id)->assertOk();

        $order = DB::table('orders')->sole();
        $this->assertSame([$sellerId, 'awaiting_reply'], [$order->seller_id, $order->status]);
        $this->assertSame(2, DB::table('order_steps')->count());
        $this->assertNotNull($this->row()->verified_at);
    }

    public function test_bad_requests_are_refused_and_explained_to_the_seller(): void
    {
        [, $id] = $this->connection();

        $this->send($id, key: 'autre')->assertUnauthorized();
        $this->assertSame('bad_key', $this->row()->problem);
        $this->post("/boutique/$id/commandes", self::ORDER)->assertUnauthorized();
        $this->send($id, time: now()->subMinutes(6)->timestamp)->assertUnauthorized();
        $this->assertSame('bad_time', $this->row()->problem);
        $this->send($id, array_diff_key(self::ORDER, ['customer' => 1]))->assertUnprocessable()->assertDontSee('+212');
        $this->assertSame('bad_order', $this->row()->problem);
        $this->send('inconnu')->assertNotFound();
        $this->assertSame(0, DB::table('orders')->count());

        $this->send($id)->assertCreated();
        $this->assertNull($this->row()->problem);
    }

    public function test_nothing_runs_while_the_automation_is_off(): void
    {
        [, $id] = $this->connection(active: false);
        $this->send($id)->assertCreated();
        $this->assertSame('received', DB::table('orders')->value('status'));
    }

    public function test_jobs_that_run_twice_or_for_another_seller_change_nothing(): void
    {
        [$sellerId, $id] = $this->connection('confirm_ship');
        [$otherId] = $this->connection('confirm_ship');
        $this->send($id);
        $flow = app(OrderFlow::class);
        $tenant = app(Tenant::class);
        $tenant->run($sellerId, fn () => $flow->customerReplied(Order::sole(), true));
        $before = DB::table('order_steps')->count();
        $orderId = DB::table('orders')->value('id');

        foreach (['received', 'confirmed'] as $event) {
            RunAutomations::dispatchSync($sellerId, $orderId, $event);
            RunAutomations::dispatchSync($otherId, $orderId, $event);
        }

        $this->assertSame('parcel_created', DB::table('orders')->value('status'));
        $this->assertSame(4, $before);
        $this->assertSame($before, DB::table('order_steps')->count());
    }

    public function test_customers_who_do_not_reply_are_reminded_after_three_hours(): void
    {
        [, $id] = $this->connection('confirm_remind');
        $this->send($id);
        $this->travel(2)->hours();
        $this->artisan('orders:no-reply');
        $this->assertSame('awaiting_reply', DB::table('orders')->value('status'));

        $this->travel(61)->minutes();
        $this->artisan('orders:no-reply');
        $this->assertSame('to_call', DB::table('orders')->value('status'));
    }
}
