<?php

namespace App\Stores;

use Illuminate\Support\Facades\Validator;

/** The format is ours, described in docs/architecture.md. */
class EllectromaStore implements Store
{
    public function readOrder(array $content): IncomingOrder
    {
        $data = Validator::validate($content, [
            'number' => ['required', 'string', 'max:64'],
            'test' => ['sometimes', 'boolean'],
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'max:100'],
            'customer.phone' => ['required', 'string', 'max:20'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:500'],
            'total' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'items' => ['required', 'array', 'list', 'max:50'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);

        return new IncomingOrder(
            $data['number'], $data['customer']['name'], $data['customer']['phone'], $data['city'],
            $data['address'], (string) $data['total'], $data['items'], (bool) ($data['test'] ?? false),
        );
    }
}
