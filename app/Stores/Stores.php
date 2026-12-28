<?php

namespace App\Stores;

use App\Enums\StoreMode;

/** The list of store types. */
class Stores
{
    /** @return array<string, Store> */
    public function all(): array
    {
        return array_map(app(...), config('stores.types'));
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(config('stores.types'));
    }

    public function find(?string $type): ?Store
    {
        return isset(config('stores.types')[$type]) ? app(config("stores.types.$type")) : null;
    }

    /** @return list<string> the types whose orders arrive this way */
    public function working(StoreMode $mode): array
    {
        return array_keys(array_filter($this->all(), fn (Store $store) => $store->mode() === $mode));
    }
}
