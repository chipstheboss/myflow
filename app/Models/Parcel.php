<?php

namespace App\Models;

use App\Enums\ParcelStatus;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** "status" says whether the parcel exists (see the first engine migration), "delivery_status" where it is. */
class Parcel extends Model
{
    use BelongsToSeller;

    protected $fillable = [
        'order_id', 'run_id', 'status', 'tracking_number', 'company', 'connection_id', 'reference',
        'delivery_status', 'original_status', 'news_at', 'ask_at',
    ];

    protected function casts(): array
    {
        return ['delivery_status' => ParcelStatus::class, 'news_at' => 'datetime', 'ask_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ParcelUpdate::class)->orderBy('id');
    }
}
