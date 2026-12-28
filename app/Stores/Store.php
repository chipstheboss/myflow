<?php

namespace App\Stores;

use App\Enums\StoreFeature;
use App\Enums\StoreMode;
use App\Exceptions\NoAnswer;
use App\Exceptions\NotSupported;
use App\Exceptions\WrongAccess;
use App\Exceptions\WrongTime;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * One type of store. Extend Connector, and see docs/add-a-store.md.
 *
 * $access always contains "key", made by MyFlow for each connection, then what the seller filled in.
 * An exception never contains a key or a customer's details.
 */
interface Store
{
    /** On the card where the seller chooses. */
    public function name(): string;

    public function about(): string;

    public function mode(): StoreMode;

    /** @return list<string> what the seller does to connect it, one action each. "address", "key", "check" and "example" come with their button. */
    public function steps(): array;

    public function step(string $step): string;

    /** @return list<string> what the seller may fill in afterwards, among Connector::FIELDS */
    public function fields(): array;

    public function supports(StoreFeature $feature): bool;

    /** Its orders are always fake. */
    public function isSimulated(): bool;

    /**
     * Read what the store sent, after proving on the untouched body that it comes from the store.
     *
     * @param  array<string, string>  $access
     * @param  callable(string): ?string  $header
     *
     * @throws WrongAccess when it is not signed correctly
     * @throws WrongTime when it was signed too long ago
     * @throws ValidationException when it is signed but incomplete
     * @throws NotSupported
     */
    public function read(#[SensitiveParameter] array $access, callable $header, string $body): StoreMessage;

    /**
     * @param  array<string, string>  $access
     * @return list<IncomingOrder>
     *
     * @throws WrongAccess|NoAnswer|NotSupported
     */
    public function recentOrders(#[SensitiveParameter] array $access, DateTimeInterface $since): array;

    /**
     * Whether everything needed to send a status is there.
     *
     * @param  array<string, string>  $access
     */
    public function canSendStatus(#[SensitiveParameter] array $access): bool;

    /**
     * It may be called again with the same notice: its id never changes, so that the store can ignore the second one.
     *
     * @param  array<string, string>  $access
     *
     * @throws WrongAccess when the store refuses it
     * @throws NoAnswer|NotSupported
     */
    public function sendStatus(#[SensitiveParameter] array $access, StatusMessage $message): void;

    /**
     * A signed test order, as this store would send it.
     *
     * @param  array<string, string>  $access
     * @return array{headers: array<string, string>, body: string}
     *
     * @throws NotSupported
     */
    public function testOrder(#[SensitiveParameter] array $access): array;
}
