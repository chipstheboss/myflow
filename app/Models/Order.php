<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use BelongsToSeller;

    protected $fillable = [
        'connection_id', 'number', 'is_test', 'customer_name', 'customer_phone', 'city', 'address', 'total', 'items',
        'status', 'status_changed_at', 'tracking_number',
    ];

    protected function casts(): array
    {
        return [
            'is_test' => 'boolean',
            'items' => 'array',
            'total' => 'decimal:2',
            'status' => OrderStatus::class,
            'status_changed_at' => 'datetime',
        ];
    }

    /** As written in French: 1 249,00 */
    public function amount(): string
    {
        return number_format((float) $this->total, 2, ',', "\u{a0}");
    }

    public function steps(): HasMany
    {
        return $this->hasMany(OrderStep::class)->orderBy('id');
    }
}
