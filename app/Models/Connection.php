<?php

namespace App\Models;

use App\Couriers\Couriers;
use App\Enums\ConnectionKind;
use App\Enums\ConnectionState;
use App\Enums\IncidentType;
use App\Enums\StoreMode;
use App\Models\Concerns\BelongsToSeller;
use App\Services\Incidents;
use App\Stores\Store;
use App\Stores\Stores;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

class Connection extends Model
{
    use BelongsToSeller, HasUlids;

    protected $fillable = ['kind', 'company', 'name', 'send_problem', 'credentials', 'cities', 'check_started_at', 'verified_at', 'simulated', 'problem', 'paused_until', 'listening_at', 'live_since'];

    /** WhatsApp cannot send anything until the seller has settled one of these. */
    private const WHATSAPP_STOPS = ['wa_rejected', 'wa_number', 'wa_pin', 'wa_payment', 'wa_restricted'];

    protected $hidden = ['credentials'];

    protected $attributes = ['check_started_at' => null, 'verified_at' => null, 'problem' => null, 'simulated' => false, 'company' => '', 'cities' => null, 'paused_until' => null, 'name' => null, 'send_problem' => null, 'listening_at' => null, 'live_since' => null];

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
            'listening_at' => 'datetime',
            'live_since' => 'datetime',
        ];
    }

    /** @return Collection<int, self> every store, even disconnected: their orders are still here */
    public static function stores(): Collection
    {
        return self::where('kind', ConnectionKind::Store)->whereIn('company', Stores::codes())->oldest('id')->get();
    }

    /** The one that receives the files, if the seller works with files. */
    public static function fileStore(): ?self
    {
        return self::stores()->first(fn (self $store) => $store->hasAccess() && $store->store()->mode() === StoreMode::File);
    }

    /** The one to show when there is room for only one: a store that works, else the last one chosen. */
    public static function mainStore(): ?self
    {
        $stores = self::stores()->filter->hasAccess();

        return $stores->first(fn (self $store) => $store->verified_at !== null) ?? $stores->last();
    }

    /**
     * Its key is only known here.
     *
     * @param  bool  $replace  in the guided setup, a store chosen just before and never used becomes this one.
     *                         Elsewhere it stays: its key may already be in someone's hands.
     */
    public static function addStore(string $type, #[SensitiveParameter] string $key, bool $replace = false): self
    {
        $store = app(Stores::class)->find($type) ?? abort(404);
        if ($store->mode() === StoreMode::ByHand && $same = self::where(['kind' => ConnectionKind::Store, 'company' => $type])->oldest('id')->first()) {
            // One notebook is enough.
            $same->reconnect($key);

            return $same;
        }
        $unused = ! $replace ? null : self::stores()->first(fn (self $one) => $one->hasAccess() && $one->untouched() && Order::where('connection_id', $one->id)->doesntExist());
        $shop = $store->mode() === StoreMode::Sends && ! $store->isSimulated() ? (string) Seller::whereKey(app(Tenant::class)->id())->value('shop_name') : '';
        $connection = $unused ?? new self(['kind' => ConnectionKind::Store]);
        $connection->fill(['company' => $type, 'name' => self::freeName($shop ?: $store->name(), $unused?->id)])->reconnect($key);

        return $connection;
    }

    public static function freeName(string $name, ?int $except = null): string
    {
        $taken = self::where('kind', ConnectionKind::Store)->when($except, fn ($query) => $query->whereKeyNot($except))->pluck('name')->all();
        $free = $name = Str::limit($name, 50, '');
        for ($i = 2; in_array($free, $taken, true); $i++) {
            $free = "$name $i";
        }

        return $free;
    }

    /** Chosen, but nothing ever arrived and nothing was asked. */
    private function untouched(): bool
    {
        return $this->verified_at === null && $this->problem === null && $this->check_started_at === null;
    }

    /** A new key: the old one stops working. The address and the orders stay the same. */
    public function reconnect(#[SensitiveParameter] string $key): void
    {
        $store = $this->store();
        $sends = $store->mode() === StoreMode::Sends;
        $this->fill([
            'credentials' => ['key' => $key] + ($this->credentials ?? []), 'problem' => null, 'send_problem' => null, 'check_started_at' => null, 'paused_until' => null,
            // Nothing to wait for when the seller brings the orders.
            'verified_at' => $sends ? null : now(), 'simulated' => $store->isSimulated(),
        ])->save();
        Incidents::solved("connection:{$this->id}");
    }

    /** Change one thing the seller fills in, and keep the rest. */
    public function giveAccess(string $field, #[SensitiveParameter] string $value): void
    {
        DB::transaction(function () use ($field, $value) {
            $fresh = self::lockForUpdate()->findOrFail($this->id);
            abort_unless($fresh->hasAccess(), 404);
            $fresh->update(['credentials' => array_filter([$field => $value] + $fresh->credentials, fn ($one) => $one !== ''), 'send_problem' => null, 'paused_until' => null]);
        });
        $this->refresh();
    }

    public function store(): ?Store
    {
        return app(Stores::class)->find($this->company);
    }

    public function statusSent(): void
    {
        $this->write(['send_problem' => null, 'paused_until' => null]);
        Incidents::solved("notices:{$this->id}");
    }

    /** @param int $tries how many times this status has already been sent in vain */
    public function statusNotSent(string $problem, int $tries = 1): void
    {
        if ($this->write(['send_problem' => $problem])) {
            Incidents::connection($this, IncidentType::DeliveryStatus, 'notices', $problem, $tries);
        }
    }

    /** Somebody wants to try now. */
    public function resume(): void
    {
        $this->write(['paused_until' => null]);
    }

    /** What the seller must fix first. */
    public function issue(): ?string
    {
        return $this->problem ?? $this->send_problem;
    }

    /** The seller's own number. Null when they have never given one. */
    public static function whatsapp(): ?self
    {
        return self::where('kind', ConnectionKind::Whatsapp)->first();
    }

    /** Meta has just checked the address that receives the answers. */
    public function listens(): void
    {
        self::whereKey($this->id)->update(['listening_at' => now()]);
        $this->refresh();
        $this->goLive();
    }

    /** From now on, real orders never get a simulated message again. */
    public function goLive(): void
    {
        $this->usable() && self::whereKey($this->id)->whereNull('live_since')->update(['live_since' => now()]);
        $this->refresh();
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
        if ($this->kind === ConnectionKind::Whatsapp) {
            // Without the answers, a question would wait for ever.
            return $this->verified_at !== null && $this->listening_at !== null && ! in_array($this->problem, self::WHATSAPP_STOPS, true);
        }

        return $this->verified_at !== null && $this->problem !== 'rejected';
    }

    /** Too many requests: leave the company alone. */
    public function pause(int $seconds): void
    {
        $this->write(['paused_until' => now()->addSeconds($seconds)]);
    }

    public function name(): string
    {
        return match ($this->kind) {
            ConnectionKind::Whatsapp => 'WhatsApp',
            ConnectionKind::Courier => app(Couriers::class)->find($this->company)?->name() ?? '',
            ConnectionKind::Store => $this->name ?? $this->store()?->name() ?? '',
        };
    }

    public function state(): ConnectionState
    {
        return match (true) {
            $this->issue() !== null => ConnectionState::Problem,
            $this->kind === ConnectionKind::Whatsapp && $this->listening_at === null => ConnectionState::None,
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
        $written = $this->write(['verified_at' => now(), 'problem' => null, 'check_started_at' => null, 'simulated' => $simulated]
            + ($cities === null ? [] : ['cities' => json_encode($cities)]));
        $written && Incidents::solved("connection:{$this->id}");

        return $written;
    }

    public function failed(string $problem): void
    {
        if (! $this->write(['problem' => $problem, 'check_started_at' => null])) {
            return;
        }
        if (in_array($problem, ['bad_order', 'no_import'], true)) {
            Incidents::connection($this, IncidentType::Order, $problem === 'bad_order' ? 'orders' : 'import', $problem);
        } elseif ($this->verified_at !== null) {
            // Never connected, it is only a step of the setup.
            Incidents::connection($this, IncidentType::Connection, 'connection', $problem);
        }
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
     * Forget the access details. The row stays, because its orders or parcels and its address belong to it:
     * connected again, everything continues.
     */
    public function disconnect(): void
    {
        DB::transaction(function () {
            self::lockForUpdate()->findOrFail($this->id)->update([
                'credentials' => [], 'verified_at' => null, 'problem' => null, 'send_problem' => null, 'check_started_at' => null, 'simulated' => false, 'cities' => null, 'paused_until' => null, 'listening_at' => null,
            ]);
            Incidents::solved("connection:{$this->id}", "notices:{$this->id}", "news:{$this->id}");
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
        return match ($this->kind) {
            ConnectionKind::Whatsapp => route('settings.whatsapp'),
            ConnectionKind::Courier => route('settings.connect', ['livreur' => $this->company]),
            ConnectionKind::Store => route('settings.store', $this->id),
        };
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
            ->where('check_started_at', '<', now()->subSeconds(config('stores.check_seconds')))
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
