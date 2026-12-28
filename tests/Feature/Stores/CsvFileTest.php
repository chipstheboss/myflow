<?php

namespace Tests\Feature\Stores;

use LogicException;
use Tests\Stores\StoreContract;

/** The seller brings these orders: this type never receives a request. */
class CsvFileTest extends StoreContract
{
    protected function code(): string
    {
        return 'csv_file';
    }

    protected function access(): array
    {
        return ['key' => 'inutile'];
    }

    protected function sends(string $key, int $time): array
    {
        throw new LogicException('It sends nothing.');
    }

    protected function sendsIncomplete(string $key, int $time): array
    {
        throw new LogicException('It sends nothing.');
    }
}
