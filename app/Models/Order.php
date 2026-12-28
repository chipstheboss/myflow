<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToSeller;
use App\Stores\IncomingOrder;
use App\Support\Text;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use LogicException;

class Order extends Model
{
    use BelongsToSeller;

    protected $attributes = ['currency' => 'MAD', 'payment_method' => IncomingOrder::CASH, 'city_unclear' => false, 'automated' => true];

    protected $fillable = [
        'connection_id', 'number', 'is_test', 'customer_name', 'customer_phone', 'city', 'address', 'total', 'items',
        'external_id', 'currency', 'payment_method', 'ordered_at', 'store_changed_at', 'city_unclear', 'automated', 'created_at',
        'status', 'status_changed_at', 'tracking_number', 'asked_at', 'answered_at', 'callback_at', 'test_version_id',
    ];

    protected static function booted(): void
    {
        // Its messages would start reaching someone.
        static::updating(function (Order $order): void {
            if ($order->isDirty('is_test')) {
                throw new LogicException('A fake order stays fake, and a real one stays real.');
            }
        });
        static::saving(function (Order $order): void {
            $order->search = self::searchable($order->number, $order->customer_name, $order->customer_phone, $order->tracking_number);
            $order->city_key = Text::cityKey((string) $order->city);
        });
    }

    protected function casts(): array
    {
        return [
            'is_test' => 'boolean',
            'city_unclear' => 'boolean',
            'automated' => 'boolean',
            'ordered_at' => 'datetime',
            'store_changed_at' => 'datetime',
            'items' => 'array',
            'total' => 'decimal:2',
            'status' => OrderStatus::class,
            'status_changed_at' => 'datetime',
            'asked_at' => 'datetime',
            'answered_at' => 'datetime',
            'callback_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'out_for_delivery_at' => 'datetime',
            'delivered_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** What the search looks into: letters and digits only, and the phone as written inside the country. */
    public static function searchable(string $number, ?string $name, ?string $phone, ?string $tracking): string
    {
        return implode(' ', array_filter([self::words($number), self::words((string) $name), self::localPhone((string) $phone), self::words((string) $tracking)]));
    }

    /** Orders of the store. The ones of the test mode and of the guided setup have their own pages. */
    public function scopeFromStore(Builder $query): void
    {
        $query->whereNotNull('orders.connection_id');
    }

    /** By name, phone, order number or tracking number. */
    public function scopeMatching(Builder $query, string $text): void
    {
        $words = array_filter(explode(' ', self::words($text)), fn ($word) => $word !== '');
        if ($words === []) {
            // Only symbols: nothing can look like it.
            $query->whereRaw('1 = 0');

            return;
        }
        // Only letters and digits are left, so nothing in them is special for LIKE.
        $query->where(function (Builder $query) use ($text, $words) {
            $query->where(fn (Builder $query) => array_map(fn ($word) => $query->where('orders.search', 'like', "%$word%"), $words));
            if (preg_match('/^[\d\s+().\-]+$/D', $text) && ($phone = self::localPhone($text)) !== '') {
                $query->orWhere('orders.search', 'like', "%$phone%");
            }
        });
    }

    private static function words(string $text): string
    {
        return Str::squish((string) preg_replace('/[^a-z0-9\s]/', '', Str::lower(Str::ascii($text))));
    }

    /** +212 6 00…, 00212 600… and 06 00… are the same phone. */
    private static function localPhone(string $phone): string
    {
        return (string) preg_replace('/^(?:00212|212|0)0?/', '', (string) preg_replace('/\D/', '', $phone));
    }

    /** An order of the test mode: only the version being tested runs, nothing is real, and waits are skipped. */
    public function isTrial(): bool
    {
        return $this->test_version_id !== null;
    }

    /** The last thing written in its history. Lists load it with withLastAction(). */
    public function lastActionAt(): CarbonInterface
    {
        $last = $this->getAttributes()['last_action_at'] ?? null;

        return $last !== null && ($last = Date::parse($last))->gt($this->status_changed_at) ? $last : $this->status_changed_at;
    }

    public function scopeWithLastAction(Builder $query): void
    {
        $query->withMax('steps as last_action_at', 'created_at');
    }

    /** Where it comes from, even if this store has been disconnected since. */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    /** Orders whose money the delivery company collects. */
    public function scopeCash(Builder $query): void
    {
        $query->where('orders.payment_method', IncomingOrder::CASH)->where('orders.currency', 'MAD');
    }

    public function isCash(): bool
    {
        return $this->payment_method === IncomingOrder::CASH;
    }

    /** What the delivery company asks the customer for: nothing when the store was already paid. */
    public function toCollect(): string
    {
        return $this->isCash() ? (string) $this->total : '0.00';
    }

    public function testVersion(): BelongsTo
    {
        return $this->belongsTo(AutomationVersion::class, 'test_version_id');
    }

    public function parcel(): HasOne
    {
        return $this->hasOne(Parcel::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    /** As written in French: 1 249,00 */
    public function amount(): string
    {
        return number_format((float) $this->total, 2, ',', "\u{a0}");
    }

    /** With its currency: 1 249,00 DH */
    public function price(?float $amount = null): string
    {
        $amount = $amount === null ? $this->amount() : number_format($amount, 2, ',', "\u{a0}");

        return $this->currency === 'MAD' ? __('orders.amount', ['total' => $amount]) : "$amount\u{a0}{$this->currency}";
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class)->orderBy('id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(OrderStep::class)->orderBy('id');
    }
}
