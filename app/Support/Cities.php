<?php

namespace App\Support;

use App\Models\Connection;
use App\Models\CourierCity;

class Cities
{
    /**
     * The usual name of a city written in a known way, or the written name if a connected delivery company has it.
     * Null when it is not surely a city: a similar name is never chosen instead.
     */
    public static function recognise(string $city): ?string
    {
        $city = trim($city);
        $key = Text::cityKey($city);
        if ($key === '') {
            return null;
        }
        foreach (config('cities') as $name => $others) {
            foreach ([$name, ...$others] as $one) {
                if (Text::cityKey($one) === $key) {
                    return $name;
                }
            }
        }
        foreach (Connection::couriersWithCities() as $connection) {
            foreach ($connection->cities as $one) {
                if (Text::cityKey($one['name']) === $key) {
                    return $city;
                }
            }
        }

        return CourierCity::where('city_key', $key)->whereNotNull('courier_city_id')->exists() ? $city : null;
    }
}
