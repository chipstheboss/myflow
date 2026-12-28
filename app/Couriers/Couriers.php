<?php

namespace App\Couriers;

use App\Models\CityRule;
use App\Models\Connection;
use App\Models\CourierCity;
use App\Models\Order;
use App\Support\Text;

/** The list of companies, and which one takes an order. */
class Couriers
{
    /** @return array<string, Courier> */
    public function all(): array
    {
        return array_map(app(...), config('couriers.companies'));
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(config('couriers.companies'));
    }

    /** @return array<string, string> the real ones, by name */
    public function real(): array
    {
        return array_map(fn (Courier $one) => $one->name(), array_filter($this->all(), fn (Courier $one) => ! $one->isSimulated()));
    }

    /** @return array<string, string> the ones sellers will not be able to connect yet */
    public static function soon(): array
    {
        return config('couriers.soon');
    }

    public static function logo(string $company): ?string
    {
        return preg_match('/^[a-z_]+$/D', $company) && is_file(public_path("couriers/$company.webp")) ? "/couriers/$company.webp" : null;
    }

    public function find(?string $company): ?Courier
    {
        return match (true) {
            $company === TestCourier::CODE => app(TestCourier::class),
            isset(config('couriers.companies')[$company]) => app(config("couriers.companies.$company")),
            default => null,
        };
    }

    /**
     * Fixed in the automation, else by city, else the seller's usual one. If that company cannot take the parcel,
     * the order waits: another company is never chosen instead.
     */
    public function choose(Order $order, ?string $fixed): ?string
    {
        $company = $fixed
            ?? CityRule::where('city_key', Text::cityKey($order->city))->value('company')
            ?? $order->seller->courier;

        // The guided setup's test runs before a company is connected, and no test ever reaches a real one.
        return $order->is_test && ($order->connection_id === null || $this->find($company)?->isSimulated() === false) ? TestCourier::CODE : $company;
    }

    /** The company's own identifier for the order's city, or null after adding the city to the ones to recognise. */
    public function city(Order $order, Courier $courier, Connection $connection): ?string
    {
        if ($connection->cities === null) {
            return $order->city;
        }

        $known = array_column($connection->cities, 'name', 'id');
        $same = ['company' => $connection->company, 'city_key' => Text::cityKey($order->city)];
        $chosen = CourierCity::where($same)->first();
        if ($chosen?->courier_city_id !== null && isset($known[$chosen->courier_city_id])) {
            return $chosen->courier_city_id;
        }

        $matches = array_keys(array_filter($known, fn ($name) => Text::cityKey($name) === $same['city_key']));
        if (count($matches) === 1) {
            return (string) $matches[0];
        }

        CourierCity::updateOrCreate($same, ['city' => $order->city, 'courier_city_id' => null]);

        return null;
    }
}
