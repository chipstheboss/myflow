# Add a type of store

A type is one class, one line and its words. Automations, orders and screens never name a store, so they must not change. If you need to change them, the interface is missing something: fix it there, for every type.

A seller's site that can send a signed request needs no new type: [webhooks.md](webhooks.md) is enough.

## Before writing code

Get the platform's documentation, or real answers recorded with a test shop. Never guess. You need to know:

1. What the seller does to connect it, and what they must copy.
2. How a request proves that it comes from the platform, and what identifies an order and a repeated request.
3. Whether it gives recent orders, accepts a status or a tracking number, and how it limits requests.

Write what is still unknown in "Not confirmed yet" in [architecture.md](architecture.md). `php artisan stores:requests` shows the platforms sellers ask for.

## Steps

1. **Write the class** in `app/Stores/Types`, extending `Connector`. Choose `mode()`: `Sends` (the store sends its orders), `File` or `ByHand`.
2. **Add what it offers:** list it in `FEATURES` and write the method. Leave out the rest: MyFlow adapts.

   | Feature | Method | Without it |
   | --- | --- | --- |
   | `Receive` | `read` | Its address answers 404 |
   | `Import` | `recentOrders` | The seller cannot take back older orders |
   | `SendStatus` | `sendStatus`, `canSendStatus` | The store is told nothing |
   | `SendTracking` | the same | `parcel_created` is not sent, and there is no tracking number |
   | `TestOrder` | `testOrder` | The seller places the test order in their store |

3. **Check the signature first**, on the untouched body and with `hash_equals`. Then translate into `IncomingOrder` or `OrderChange`. Something unclear is refused or kept as written, never guessed.
4. **Choose the right error:**

   | What happened | Throw | MyFlow then |
   | --- | --- | --- |
   | Wrong signature, or the store refuses our status | `WrongAccess` | Tells the seller at once |
   | Signed too long ago | `WrongTime` | Refuses it and explains the clock |
   | Incomplete order | `ValidationException` | Refuses it and names the fields, never their content |
   | Timeout, server error, too many requests | `NoAnswer` | Tries the same status again for 24 hours |

   Never put a key or a customer's details in an exception. A status may be sent twice with the same identifier. Send only to an address accepted by `PublicAddress`.
5. **Add the line** in `config/stores.php`. The word on the left is saved with each connection, so never change it.
6. **Write its words** in `lang/fr/stores/{word}.php`: `name`, `about` and one for each of its `STEPS`.
7. **A new kind of field?** Add it to `Connector::FIELDS` and its words to `lang/fr/stores.php`.
8. **Test it:** extend `Tests\Stores\StoreContract` in `tests/Feature/Stores`, with `Http::fake` and the recorded answers. A skipped test must be a feature the store does not offer.

   ```powershell
   docker compose -f compose.test.yaml build
   docker compose -f compose.test.yaml run --rm test php artisan test tests/Feature/Stores
   ```

9. **Try the real one** with a test shop. Fake answers prove nothing about the real platform. Say what was tested.

`CustomSite` receives and tells. `CsvFile` and `ByHand` are only words, because the seller brings the orders. `DemoStore` is simulated: all its orders are tests.
