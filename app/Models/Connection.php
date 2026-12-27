<?php

namespace App\Models;

use App\Couriers\Couriers;
use App\Enums\ConnectionKind;
use App\Enums\ConnectionState;
use App\Models\Concerns\BelongsToSeller;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Connection extends Model
{
    use BelongsToSeller, HasUlids;

    protected $fillable = ['kind', 'company', 'credentials', 'cities', 'check_started_at', 'verified_at', 'simulated', 'problem', 'paused_until'];

    protected $hidden = ['credentials'];

    protected $attributes = ['check_started_at' => null, 'verified_at' => null, 'problem' => null, 'simulated' => false, 'company' => '', 'cities' => null, 'paused_until' => null];

    public $incrementing = true;

    protected $keyType = 'int';

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'kind' => ConnectionKind::class,
            'credentials' => 'encrypted:array',
            'check_started_at' => 'datetime',
            'verified_at' => 'datetime',
            'simulated' => 'boolean',
            'cities' => 'array',
            'paused_until' => 'datetime',
        ];
    }

    public static function ofKind(ConnectionKind $kind): ?self
    {
        return self::where('kind', $kind)->first();
    }

    public static function courier(string $company): ?self
    {
        return self::where(['kind' => ConnectionKind::Courier, 'company' => $company])->first();
    }

    /** @return array<string, self> the companies that can take parcels now */
    public static function usableCouriers(): array
    {
        return self::where('kind', ConnectionKind::Courier)->whereIn('company', Couriers::codes())->oldest('id')->get()
            ->filter->usable()->keyBy('company')->all();
    }

    /** @return array<string, self> the companies whose own city names are known, even while they do not answer */
    public static function couriersWithCities(): array
    {
        return self::where('kind', ConnectionKind::Courier)->whereIn('company', Couriers::codes())->whereNotNull('cities')->oldest('id')->get()->keyBy('company')->all();
    }

    /** Whether the usual delivery company can take a parcel. */
    public static function courierReady(): bool
    {
        return isset(self::usableCouriers()[(string) Seller::whereKey(app(Tenant::class)->id())->value('courier')]);
    }

    /** A company that did not answer the last check is still used: only a refused key stops everything. */
    public function usable(): bool
    {
        return $this->verified_at !== null && $this->problem !== 'rejected';
    }

    /** Too many requests: leave the company alone. */
    public function pause(int $seconds): void
    {
        $this->write(['paused_until' => now()->addSeconds($seconds)]);
    }

    public function name(): string
    {
        return $this->kind === ConnectionKind::Courier ? (app(Couriers::class)->find($this->company)?->name() ?? '') : __('connections.ellectroma');
    }

    public function state(): ConnectionState
    {
        return match (true) {
            $this->problem !== null => ConnectionState::Problem,
            $this->verified_at !== null => ConnectionState::Connected,
            default => ConnectionState::None,
        };
    }

    /**
     * @param  list<array{id: string, name: string}>|null  $cities
     * @return bool false when the access details changed meanwhile: this answer was not about the new ones
     */
    public function succeeded(bool $simulated = false, ?array $cities = null): bool
    {
        return $this->write(['verified_at' => now(), 'problem' => null, 'check_started_at' => null, 'simulated' => $simulated]
            + ($cities === null ? [] : ['cities' => json_encode($cities)]));
    }

    public function failed(string $problem): void
    {
        $this->write(['problem' => $problem, 'check_started_at' => null]);
    }

    /**
     * Writes every value, even those this copy believes unchanged: a check may have started since it was read.
     * Only while the access details are still the ones that were used: the seller may have replaced or removed them.
     *
     * @param  array<string, mixed>  $values
     */
    private function write(array $values): bool
    {
        $written = self::whereKey($this->id)->where('credentials', $this->getRawOriginal('credentials'))->update($values) > 0;
        $this->refresh();

        return $written;
    }

    /**
     * Forget the access details. The row stays, because its parcels and the address given to the company belong to it:
     * connected again, the parcels on their way are followed again.
     */
    public function disconnect(): void
    {
        DB::transaction(function () {
            self::lockForUpdate()->findOrFail($this->id)->update([
                'credentials' => [], 'verified_at' => null, 'problem' => null, 'check_started_at' => null, 'simulated' => false, 'cities' => null, 'paused_until' => null,
            ]);
            // Never replaced by another company here: the seller chooses.
            $this->kind === ConnectionKind::Courier && Seller::whereKey($this->seller_id)->where('courier', $this->company)->update(['courier' => null]);
        });
        $this->refresh();
    }

    public function hasAccess(): bool
    {
        return $this->credentials !== [];
    }

    /** Where the seller manages or repairs it. */
    public function link(): string
    {
        return $this->kind === ConnectionKind::Courier ? route('settings.connect', ['livreur' => $this->company]) : route('setup', 2);
    }

    /**
     * Wait for a test order. One conditional query, because the order can arrive
     * at the same moment and its success must not be overwritten.
     */
    public function startCheck(): void
    {
        self::whereKey($this->id)
            ->where(fn ($query) => $query->whereNull('verified_at')->orWhereNotNull('problem'))
            ->update(['check_started_at' => now(), 'verified_at' => null, 'problem' => null]);
    }

    public function giveUpCheck(): void
    {
        self::whereKey($this->id)
            ->where('check_started_at', '<', now()->subSeconds(config('myflow.store_check_seconds')))
            ->update(['check_started_at' => null, 'problem' => 'no_order']);
    }

    /** Enough to recognise a key, never enough to use it. */
    public function masked(string $field = 'key'): string
    {
        $value = (string) ($this->credentials[$field] ?? '');
        $length = mb_strlen($value);

        return '••••••••'.match (true) {
            $length >= 16 => mb_substr($value, -4),
            $length >= 8 && $field !== 'key' => mb_substr($value, -2),
            default => '',
        };
    }
}
