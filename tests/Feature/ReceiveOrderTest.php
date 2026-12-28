<?php

namespace Tests\Feature;

use App\Automations\Templates;
use App\Models\Connection;
use App\Models\Seller;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReceiveOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Daytime: customers receive nothing at night.
        $this->travelTo('2027-01-11 10:00:00');
    }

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
            $automation = Templates::for($template);
            if ($active) {
                Templates::activate($automation);
            }

            return [$seller->id, Connection::create(['kind' => 'store', 'company' => 'custom_site', 'credentials' => ['key' => self::KEY]])->public_id];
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
}
