<?php

namespace App\Support;

use App\Couriers\Couriers;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class Text
{
    /** To compare what people typed: "Fès", "FES" and "fes " are the same. */
    public static function plain(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($text)));
    }

    /** In Morocco's time: "27 déc. à 14:02", with the year when it is another one. */
    public static function date(?CarbonInterface $at, bool $time = true): string
    {
        if ($at === null) {
            return '';
        }
        $zone = config('myflow.timezone');
        $local = $at->toImmutable()->setTimezone($zone);
        $year = $local->year === now($zone)->year ? '' : ' YYYY';

        return $local->locale(app()->getLocale())->isoFormat("D MMM$year".($time ? ' [à] HH:mm' : ''));
    }

    /** How long ago: "il y a 3 j". */
    public static function ago(?CarbonInterface $at): string
    {
        return match (true) {
            $at === null => '',
            $at->diffInSeconds(now()) < 60 => __('tracking.now'),
            default => $at->toImmutable()->locale(app()->getLocale())->diffForHumans(short: true),
        };
    }

    /** A city written only in Arabic or symbols still gives something to compare. */
    public static function cityKey(string $city): string
    {
        return self::plain($city) ?: Str::lower(trim($city));
    }

    /**
     * Replaces known words once. A customer named "{total}" stays "{total}".
     * Something missing is replaced by words that still make a sentence, in the language of the text.
     */
    public static function fill(string $text, Order $order, bool $forSeller = false): string
    {
        return strtr($text, self::words($text, $order, $forSeller));
    }

    /** @return array<string, string> what replaces each word in this text */
    public static function words(string $text, Order $order, bool $forSeller = false): array
    {
        $arabic = preg_match('/\p{Arabic}/u', $text) === 1;
        $missing = __($arabic ? 'darija.missing' : ($forSeller ? 'messages.missing_for_seller' : 'messages.missing'));
        // Asked only when needed: this one reads the database.
        $company = str_contains($text, '{livreur}') ? app(Couriers::class)->find($order->parcel?->company)?->name() : null;

        $values = [
            '{client}' => $order->customer_name,
            '{boutique}' => (string) $order->seller->shop_name,
            '{commande}' => $order->number,
            '{produit}' => self::products($order->items ?? []),
            '{total}' => $order->total === null ? '' : ($arabic && $order->currency === 'MAD' ? __('darija.amount', ['total' => $order->amount()]) : $order->price()),
            '{ville}' => $order->city,
            '{livreur}' => (string) $company,
            '{suivi}' => (string) $order->tracking_number,
        ];

        return collect($values)->map(function (?string $value, string $word) use ($missing) {
            // A store may also send "-" or only spaces.
            return preg_match('/[\pL\pN]/u', (string) $value) === 1 ? trim($value) : $missing[trim($word, '{}')];
        })->all();
    }

    /** @param list<array<string, mixed>> $items */
    public static function products(array $items): string
    {
        $names = collect($items)->filter(fn ($item) => trim((string) ($item['name'] ?? '')) !== '')
            ->map(fn ($item) => trim($item['name']).(($item['quantity'] ?? 1) > 1 ? " x{$item['quantity']}" : ''));

        return $names->take(3)->implode(', ').($names->count() > 3 ? ' +'.($names->count() - 3) : '');
    }
}
