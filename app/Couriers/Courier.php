<?php

namespace App\Couriers;

use App\Enums\CourierFeature;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotSupported;
use App\Exceptions\ParcelRefused;
use App\Exceptions\RateLimited;
use App\Exceptions\WrongAccess;
use SensitiveParameter;

/**
 * One delivery company. Extend Connector, and see docs/add-a-courier.md.
 *
 * Every method that contacts the company throws WrongAccess, RateLimited, or NoAnswer when the result is not certain,
 * and NotSupported when the company does not offer it. An exception never contains a key or a customer's details.
 */
interface Courier
{
    /** As the seller knows it. */
    public function name(): string;

    /** @return list<string> what the seller must enter, among Connector::FIELDS */
    public function fields(): array;

    /** One sentence on where to find it. */
    public function help(string $field): string;

    public function supports(CourierFeature $feature): bool;

    public function isSimulated(): bool;

    /** Minutes between two questions about the same parcel. */
    public function askEvery(): int;

    /**
     * @param  array<string, string>  $access
     *
     * @throws WrongAccess|RateLimited|NoAnswer|NotSupported
     */
    public function check(#[SensitiveParameter] array $access): void;

    /**
     * @param  array<string, string>  $access
     *
     * @throws WrongAccess|RateLimited|ParcelRefused|NoAnswer
     */
    public function createParcel(#[SensitiveParameter] array $access, ParcelRequest $parcel): CreatedParcel;

    /**
     * @param  array<string, string>  $access
     *
     * @throws WrongAccess|RateLimited|NoAnswer|NotSupported
     */
    public function status(#[SensitiveParameter] array $access, string $trackingNumber): StatusNews;

    /**
     * Look for a parcel with the reference we gave when creating it. Null only when the company surely has none.
     *
     * @param  array<string, string>  $access
     *
     * @throws WrongAccess|RateLimited|NoAnswer|NotSupported
     */
    public function find(#[SensitiveParameter] array $access, string $reference): ?CreatedParcel;

    /**
     * Cancelling again a cancelled parcel must succeed.
     *
     * @param  array<string, string>  $access
     *
     * @throws WrongAccess|RateLimited|ParcelRefused|NoAnswer|NotSupported
     */
    public function cancel(#[SensitiveParameter] array $access, string $trackingNumber): void;

    /**
     * @param  array<string, string>  $access
     * @return list<array{id: string, name: string}>
     *
     * @throws WrongAccess|RateLimited|NoAnswer|NotSupported
     */
    public function cities(#[SensitiveParameter] array $access): array;

    /**
     * Read what the company sent to the seller's address, after proving that it comes from the company.
     *
     * @param  array<string, string>  $access
     * @param  callable(string): ?string  $header
     * @return list<StatusNews>
     *
     * @throws WrongAccess when it is not signed correctly
     * @throws \UnexpectedValueException when it is signed but unreadable
     * @throws NotSupported
     */
    public function readUpdates(#[SensitiveParameter] array $access, callable $header, string $body): array;
}
