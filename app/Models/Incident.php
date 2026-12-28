<?php

namespace App\Models;

use App\Enums\IncidentType;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One problem, for the admin. Written by Services\Incidents only. It never holds a key, a customer's details or a technical message. */
class Incident extends Model
{
    use BelongsToSeller;

    /** A company that misses one question is asked again soon: it is a problem from this number. */
    public const PATIENCE = 3;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['type' => IncidentType::class, 'is_test' => 'boolean', 'attempts' => 'integer', 'happened_at' => 'datetime', 'last_at' => 'datetime', 'retried_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('incidents.resolved_at');
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->where('incidents.reason', '!=', 'no_news')->orWhere('incidents.attempts', '>=', self::PATIENCE));
    }

    /** For the admin only: every seller's. */
    public static function everywhere(): Builder
    {
        return self::withoutGlobalScope('seller')->visible();
    }

    /** What happened, then what to do. */
    public function words(): array
    {
        return __("admin.errors.reasons.{$this->type->value}.{$this->reason}", ['name' => $this->source?->name() ?: __('admin.errors.its_connection')]);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Laravel keeps the name "connection" for the database. */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Connection::class, 'connection_id');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(AutomationRun::class);
    }
}
