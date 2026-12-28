<?php

namespace App\Couriers\Companies;

use App\Couriers\CreatedParcel;
use App\Couriers\OnlineConnector;
use App\Couriers\ParcelRequest;
use App\Couriers\StatusNews;
use App\Enums\CourierFeature;
use App\Enums\ParcelStatus;
use App\Exceptions\NoAnswer;
use App\Exceptions\ParcelRefused;
use App\Exceptions\WrongAccess;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * Written from https://atlaslivraison.com/api-docs, read on 28 December 2026. Never tried with a real account.
 *
 * One key. It recognises a repeated request, and finds a parcel with our reference. Its complete list of statuses, how to
 * cancel and what it sends by itself are only explained to its clients: until we have read them, an unknown word is shown as it is.
 */
class Atlas extends OnlineConnector
{
    protected const FEATURES = [CourierFeature::Check, CourierFeature::Status, CourierFeature::Cities, CourierFeature::Find];

    private const URL = 'https://api.atlaslivraison.com/api/external';

    /** Only the words found in its public pages, including https://www.atlaslivraison.ma/api.php. */
    private const WORDS = [
        'Nouveau' => ParcelStatus::Created, 'À préparer' => ParcelStatus::Created,
        'Collecté par agence principale' => ParcelStatus::PickedUp,
        'Prèt pour expédition' => ParcelStatus::InTransit, 'Expédié' => ParcelStatus::InTransit,
        'Livré' => ParcelStatus::Delivered,
    ];

    public function name(): string
    {
        return 'Atlas Livraison';
    }

    public function help(string $field): string
    {
        return __("couriers.where.atlas.$field");
    }

    public function check(#[SensitiveParameter] array $access): void
    {
        $this->cities($access);
    }

    public function createParcel(#[SensitiveParameter] array $access, ParcelRequest $parcel): CreatedParcel
    {
        // It takes whole dirhams only. Rounding would ask the customer for another amount.
        if (! preg_match('/^\d+(\.0+)?$/D', $parcel->total)) {
            throw new ParcelRefused;
        }
        $answer = $this->call($access, 'post', '/colis', [
            'fullname' => $parcel->name, 'phone' => $this->localPhone($parcel->phone), 'address' => $parcel->address, 'cityId' => $parcel->city,
            'price' => (int) $parcel->total, 'product' => $parcel->contents, 'importRef' => $parcel->reference,
        ], ['Idempotency-Key' => $parcel->reference]);
        if (in_array($answer->status(), [400, 422], true)) {
            throw new ParcelRefused;
        }

        return new CreatedParcel($this->text($this->data($answer)['code'] ?? null));
    }

    public function status(#[SensitiveParameter] array $access, string $trackingNumber): StatusNews
    {
        $word = $this->text($this->data($this->call($access, 'get', '/colis/'.rawurlencode($trackingNumber)))['stateName'] ?? null);

        return new StatusNews($trackingNumber, self::WORDS[$word] ?? ParcelStatus::Unknown, $word);
    }

    public function find(#[SensitiveParameter] array $access, string $reference): ?CreatedParcel
    {
        $found = $this->data($this->call($access, 'get', '/colis', ['importRef' => $reference, 'limit' => 2]));
        if ($found === []) {
            return null;
        }
        // Several, or one with another reference: the filter did not work, and nobody knows.
        if (count($found) !== 1 || ($found[0]['importRef'] ?? $reference) !== $reference) {
            throw new NoAnswer;
        }

        return new CreatedParcel($this->text($found[0]['code'] ?? null));
    }

    public function cities(#[SensitiveParameter] array $access): array
    {
        $cities = [];
        foreach ($this->data($this->call($access, 'get', '/cities')) as $city) {
            if (is_string($city['id'] ?? null) && is_string($city['name'] ?? null) && trim($city['name']) !== '') {
                $cities[$city['id']] = ['id' => $city['id'], 'name' => trim($city['name'])];
            }
        }

        return array_values($cities);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    private function call(#[SensitiveParameter] array $access, string $method, string $path, array $data = [], array $headers = []): Response
    {
        $answer = $this->send(Http::baseUrl(self::URL)->withHeaders(['x-api-key' => $access['key'] ?? ''] + $headers), $method, $path, $data);
        if (in_array($answer->status(), [401, 403], true)) {
            throw new WrongAccess;
        }

        return $answer;
    }
}
