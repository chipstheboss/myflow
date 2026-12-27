<?php

namespace Tests\Couriers;

use App\Couriers\Connector;
use App\Couriers\CreatedParcel;
use App\Couriers\ParcelRequest;
use App\Couriers\StatusNews;
use App\Enums\CourierFeature;
use App\Enums\ParcelStatus;
use Closure;

/** A company the application has never heard of. It writes down what it is asked, and answers what the test decides. */
class SpyCourier extends Connector
{
    /** @var list<CourierFeature> */
    public array $features = [CourierFeature::Status, CourierFeature::Cancel, CourierFeature::Cities];

    /** @var list<string> */
    public array $made = [];

    /** @var list<ParcelRequest> */
    public array $requests = [];

    /** @var list<string> */
    public array $cancelled = [];

    public int $asked = 0;

    public ?Closure $before = null;

    public ?Closure $answer = null;

    public bool $simulated = true;

    /** @var list<string> the references it was asked to look for */
    public array $looked = [];

    /** What it answers when asked whether it has a parcel. */
    public ?Closure $has = null;

    public function __construct(private string $label = 'Livreur Espion') {}

    /** @return self registered under this code, as config/couriers.php would */
    public static function register(string $code = 'spy', string $label = 'Livreur Espion'): self
    {
        $spy = new self($label);
        app()->instance("spy.$code", $spy);
        config(["couriers.companies.$code" => "spy.$code"]);

        return $spy;
    }

    public function name(): string
    {
        return $this->label;
    }

    public function supports(CourierFeature $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    public function isSimulated(): bool
    {
        return $this->simulated;
    }

    public function createParcel(array $access, ParcelRequest $parcel): CreatedParcel
    {
        $this->before && ($this->before)();
        $this->made[] = $parcel->reference;
        $this->requests[] = $parcel;

        return new CreatedParcel('SPY-'.$parcel->reference, 'neuf');
    }

    public function status(array $access, string $trackingNumber): StatusNews
    {
        $this->asked++;

        return $this->answer ? ($this->answer)($trackingNumber) : new StatusNews($trackingNumber, ParcelStatus::Created, 'neuf');
    }

    public function find(array $access, string $reference): ?CreatedParcel
    {
        $this->looked[] = $reference;

        return $this->has ? ($this->has)($reference) : null;
    }

    public function cancel(array $access, string $trackingNumber): void
    {
        $this->before && ($this->before)();
        $this->cancelled[] = $trackingNumber;
    }

    public function cities(array $access): array
    {
        return [['id' => 'r', 'name' => 'Rabat'], ['id' => 'f', 'name' => 'Fès'], ['id' => 'c', 'name' => 'Grand Casa']];
    }
}
