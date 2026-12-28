<?php

namespace Tests\Stores;

use App\Enums\StoreFeature;
use App\Stores\Connector;
use App\Stores\IncomingOrder;
use App\Stores\StatusMessage;
use Closure;
use DateTimeInterface;

/** A real store the application has never heard of. It writes down what it is told, and answers what the test decides. */
class SpyStore extends Connector
{
    /** @var list<StoreFeature> */
    public array $features = [StoreFeature::Receive, StoreFeature::Import, StoreFeature::SendStatus, StoreFeature::SendTracking];

    /** @var list<StatusMessage> */
    public array $told = [];

    /** @var list<IncomingOrder> */
    public array $orders = [];

    public ?Closure $before = null;

    public static function register(): self
    {
        $spy = new self;
        app()->instance('spy.store', $spy);
        config(['stores.types.spy_store' => 'spy.store']);

        return $spy;
    }

    public function name(): string
    {
        return 'Boutique Espionne';
    }

    public function about(): string
    {
        return 'Pour les tests';
    }

    public function step(string $step): string
    {
        return $step;
    }

    public function supports(StoreFeature $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    public function recentOrders(array $access, DateTimeInterface $since): array
    {
        $this->before && ($this->before)();

        return $this->orders;
    }

    public function sendStatus(array $access, StatusMessage $message): void
    {
        $this->told[] = $message;
        $this->before && ($this->before)();
    }
}
