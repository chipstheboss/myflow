<?php

namespace App\Couriers\Companies;

use App\Couriers\CreatedParcel;
use App\Couriers\OnlineConnector;
use App\Couriers\ParcelRequest;
use App\Couriers\StatusNews;
use App\Enums\CourierFeature;
use App\Enums\ParcelStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotDelivered;
use App\Exceptions\ParcelRefused;
use App\Exceptions\WrongAccess;
use App\Support\Text;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use UnexpectedValueException;

/**
 * Written from https://app.sendit.ma/docs, read on 28 December 2026. Never tried with a real account.
 *
 * Two keys are exchanged for a pass valid 7 days. It does not recognise a repeated request, and cannot search by our
 * reference: after a timeout, the seller looks in their account.
 */
class Sendit extends OnlineConnector
{
    protected const FEATURES = [CourierFeature::Check, CourierFeature::Status, CourierFeature::Updates, CourierFeature::Cancel, CourierFeature::Cities];

    private const URL = 'https://app.sendit.ma/api/v1';

    /** The delivery, then the way back. POSTPONED, SCHEDULED and NEW_DESTINATION have no equal here: only their word is shown. */
    private const WORDS = [
        'PENDING' => ParcelStatus::Created, 'TO_PREPARE' => ParcelStatus::Created, 'TOPICKUP' => ParcelStatus::Created,
        'PICKEDUP' => ParcelStatus::PickedUp, 'WAREHOUSE' => ParcelStatus::InTransit, 'TRANSIT' => ParcelStatus::InTransit,
        'DISTRIBUTED' => ParcelStatus::InTransit, 'DELIVERING' => ParcelStatus::OutForDelivery, 'DELIVERED' => ParcelStatus::Delivered,
        'UNREACHABLE' => ParcelStatus::DeliveryFailed, 'CANCELED' => ParcelStatus::DeliveryFailed, 'REJECTED' => ParcelStatus::DeliveryFailed,
        'RETOUR_PENDING' => ParcelStatus::DeliveryFailed, 'TORETURN' => ParcelStatus::DeliveryFailed,
        'RETURN_WAREHOUSE' => ParcelStatus::DeliveryFailed, 'RETURN_TOCHECK' => ParcelStatus::DeliveryFailed,
        'RETURN_STOCK' => ParcelStatus::Returned, 'RETURN_SELLER' => ParcelStatus::Returned,
    ];

    public function name(): string
    {
        return 'Sendit';
    }

    public function fields(): array
    {
        return ['public_key', 'key', 'pickup_city'];
    }

    public function help(string $field): string
    {
        return __("couriers.where.sendit.$field");
    }

    public function check(#[SensitiveParameter] array $access): void
    {
        // A pass obtained earlier proves nothing about the keys of today.
        Cache::forget($this->place($access, 'pass'));
        Cache::forget($this->place($access, 'pickup'));
        $this->pickup($access);
    }

    public function createParcel(#[SensitiveParameter] array $access, ParcelRequest $parcel): CreatedParcel
    {
        try {
            $this->pass($access);
            $pickup = $this->pickup($access);
        } catch (NoAnswer) {
            // The parcel has not been asked for yet.
            throw new NotDelivered;
        }

        $answer = $this->call($access, 'post', '/deliveries', [
            'pickup_district_id' => $pickup, 'district_id' => (int) $parcel->city, 'name' => $parcel->name, 'phone' => $this->localPhone($parcel->phone),
            'address' => $parcel->address, 'amount' => (float) $parcel->total, 'reference' => $parcel->reference, 'products' => $parcel->contents,
        ]);
        // Some refusals arrive with a code that means success.
        if ($answer->clientError() || $answer->json('success') === false) {
            throw new ParcelRefused;
        }
        $data = $this->data($answer);

        return new CreatedParcel($this->text($data['code'] ?? null), is_string($data['status'] ?? null) ? $data['status'] : null);
    }

    public function status(#[SensitiveParameter] array $access, string $trackingNumber): StatusNews
    {
        $data = $this->data($this->call($access, 'get', '/deliveries/'.rawurlencode($trackingNumber)));

        return $this->news($trackingNumber, $this->text($data['status'] ?? null), $data['status_return'] ?? null);
    }

    public function cancel(#[SensitiveParameter] array $access, string $trackingNumber): void
    {
        $answer = $this->call($access, 'delete', '/deliveries/'.rawurlencode($trackingNumber));
        // Not found: already deleted.
        if ($answer->status() === 404 || ($answer->successful() && $answer->json('success') === true)) {
            return;
        }
        throw $answer->clientError() || $answer->json('success') === false ? new ParcelRefused : new NoAnswer;
    }

    public function cities(#[SensitiveParameter] array $access): array
    {
        $cities = [];
        $page = 1;
        do {
            $answer = $this->call($access, 'get', '/districts', ['page' => $page]);
            foreach ($this->data($answer) as $city) {
                if (is_int($city['id'] ?? null) && is_string($city['name'] ?? null) && trim($city['name']) !== '') {
                    $cities[$city['id']] = ['id' => (string) $city['id'], 'name' => trim($city['name'])];
                }
            }
            $last = $answer->json('last_page');
            // A list cut in the middle would hide cities without a word.
            if (! is_int($last) || $last > 50) {
                throw new NoAnswer;
            }
        } while (++$page <= $last);

        return array_values($cities);
    }

    public function readUpdates(#[SensitiveParameter] array $access, callable $header, string $body): array
    {
        if (! hash_equals(hash_hmac('sha256', $body, $access['key']), (string) $header('X-Sendit-Signature'))) {
            throw new WrongAccess;
        }
        $news = json_decode($body, true);
        if (! is_array($news) || ! is_string($news['event'] ?? null)) {
            throw new UnexpectedValueException;
        }
        if ($news['event'] !== 'delivery.status.update') {
            return [];
        }
        $id = $header('X-Sendit-Event-Id');
        if (! is_string($news['code'] ?? null) || ! is_string($news['newStatus'] ?? null) || ! is_string($id) || $id === '') {
            throw new UnexpectedValueException;
        }

        return [$this->news($news['code'], $news['newStatus'], $news['statusReturn'] ?? null, $id)];
    }

    /** Once it is on its way back, that is what the seller wants to know. */
    private function news(string $number, string $status, mixed $return, ?string $id = null): StatusNews
    {
        $word = is_string($return) && ! in_array($return, ['', 'NA'], true) ? $return : $status;

        return new StatusNews($number, self::WORDS[$word] ?? ParcelStatus::Unknown, $word, id: $id);
    }

    /** Their number for the city where they collect the parcels, from the name the seller wrote. */
    private function pickup(#[SensitiveParameter] array $access): int
    {
        return Cache::remember($this->place($access, 'pickup'), now()->addDay(), function () use ($access) {
            foreach ($this->data($this->call($access, 'get', '/districts/pickup-cities')) as $city) {
                if (is_int($city['id'] ?? null) && is_string($city['name'] ?? null) && Text::cityKey($city['name']) === Text::cityKey($access['pickup_city'] ?? '')) {
                    return $city['id'];
                }
            }
            throw new WrongAccess;
        });
    }

    /** @param array<string, mixed> $data */
    private function call(#[SensitiveParameter] array $access, string $method, string $path, array $data = []): Response
    {
        for ($try = 1; $try <= 2; $try++) {
            $answer = $this->send(Http::baseUrl(self::URL)->withToken($this->pass($access)), $method, $path, $data);
            if ($answer->status() !== 403 || ! in_array($answer->json('message'), ['Non authentifié', 'Utilisateur inactif'], true)) {
                return $answer;
            }
            // Refused at the door, so nothing was done: safe to knock again with a new pass.
            Cache::forget($this->place($access, 'pass'));
        }
        throw new WrongAccess;
    }

    private function pass(#[SensitiveParameter] array $access): string
    {
        $place = $this->place($access, 'pass');
        if (is_string($saved = Cache::get($place))) {
            return Crypt::decryptString($saved);
        }
        $answer = $this->send(Http::baseUrl(self::URL), 'post', '/login', ['public_key' => $access['public_key'] ?? '', 'secret_key' => $access['key'] ?? '']);
        if ($answer->clientError()) {
            throw new WrongAccess;
        }
        $pass = $this->text($this->data($answer)['token'] ?? null);
        Cache::put($place, Crypt::encryptString($pass), now()->addDays(6));

        return $pass;
    }

    /** Other keys, another place: two sellers never share a pass. */
    private function place(#[SensitiveParameter] array $access, string $what): string
    {
        return "sendit:$what:".hash_hmac('sha256', (string) json_encode([$access['public_key'] ?? '', $access['key'] ?? '', $access['pickup_city'] ?? '']), (string) config('app.key'));
    }
}
