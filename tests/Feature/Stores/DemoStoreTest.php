<?php

namespace Tests\Feature\Stores;

use Tests\Stores\StoreContract;

class DemoStoreTest extends StoreContract
{
    protected function code(): string
    {
        return 'demo_store';
    }

    protected function access(): array
    {
        return ['key' => 'fausse-cle-de-boutique'];
    }

    protected function sends(string $key, int $time, bool $complete = true): array
    {
        $body = json_encode([
            'number' => '1001', 'customer' => ['name' => 'Client Essai'] + ($complete ? ['phone' => '+212600000000'] : []), 'city' => 'Rabat', 'address' => '1 rue de l’Exemple',
            'total' => '199.00', 'items' => [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']],
        ]);

        return ['headers' => ['X-MyFlow-Time' => (string) $time, 'X-MyFlow-Signature' => hash_hmac('sha256', "$time.$body", $key)], 'body' => $body];
    }

    protected function sendsIncomplete(string $key, int $time): array
    {
        return $this->sends($key, $time, false);
    }

    protected function answers(string $how): void {}

    public function test_all_its_orders_are_fake(): void
    {
        $this->assertTrue($this->store()->isSimulated());
        foreach ($this->store()->recentOrders($this->access(), now()->subDays(30)) as $order) {
            $this->assertTrue($order->isTest);
        }
    }
}
