<?php

namespace App\Livewire\Concerns;

use App\Couriers\Connector;
use App\Couriers\Courier;
use App\Enums\ConnectionKind;
use App\Jobs\CheckCourier;
use App\Models\Connection;

/** Read the access details of a delivery company once, save them encrypted, and have the company check them. */
trait SavesCourierAccess
{
    /** @var array<string, string> what the seller types, emptied as soon as it is read */
    public array $access = [];

    /** Every field gets an empty text: the browser keeps what was typed in a field that merely disappears from the list. */
    private function emptyAccess(): void
    {
        $this->access = array_fill_keys(Connector::FIELDS, '');
    }

    /** A field left empty keeps its saved value. */
    private function saveAccess(string $company, Courier $courier): Connection
    {
        $saved = Connection::courier($company)->credentials ?? [];
        $typed = array_map(fn ($value) => is_string($value) ? trim($value) : '', $this->access);
        $this->access = $typed;
        $this->validate(collect($courier->fields())->mapWithKeys(fn ($field) => [
            "access.$field" => [isset($saved[$field]) ? 'nullable' : 'required', 'string', 'max:255'],
        ])->all());
        // Emptied now, so the page never receives it back.
        $this->emptyAccess();

        $connection = Connection::updateOrCreate(['kind' => ConnectionKind::Courier, 'company' => $company], [
            'credentials' => collect($courier->fields())->mapWithKeys(fn ($field) => [$field => ($typed[$field] ?? '') ?: $saved[$field]])->all(),
            'verified_at' => null, 'problem' => null, 'check_started_at' => now(),
        ]);
        CheckCourier::dispatch($connection->seller_id, $connection->id, true);

        return $connection;
    }

    private function giveUpSlowCheck(?Connection $connection): void
    {
        if ($connection?->check_started_at?->lt(now()->subMinute())) {
            $connection->failed('unavailable');
        }
    }
}
