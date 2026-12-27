<?php

namespace Tests\Feature;

use App\Models\Automation;
use App\Models\Order;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\SimulatedStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** The other tests run jobs immediately. This one goes through Redis and a worker, like production. */
class RedisQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_order_waits_in_redis_until_the_worker_handles_it(): void
    {
        config(['queue.default' => 'redis']);
        Queue::connection('redis')->clear('default');
        $this->actingAs(Seller::factory()->create(['shop_name' => 'Boutique Essai'])->fresh());
        $automation = Automation::create(['template' => 'confirm_only', 'rules' => config('myflow.automations.confirm_only')]);

        $order = app(OrderFlow::class)->receive((new SimulatedStore)->readOrder(), null);
        $automation->update(['test_order_id' => $order->id]);

        $this->assertSame(1, Queue::connection('redis')->size());
        $this->assertSame('received', Order::sole()->status->value);

        // The worker has no logged-in seller.
        auth()->logout();
        $this->artisan('queue:work', ['connection' => 'redis', '--stop-when-empty' => true])->assertSuccessful();

        $this->assertSame(0, Queue::connection('redis')->size());
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'awaiting_reply']);
    }
}
