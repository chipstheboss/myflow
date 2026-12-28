# Add a delivery company

A company is one class and one line. Automations, orders and screens never name a company, so they must not change. If you need to change them, the interface is missing something: fix it there, for every company.

## Before writing code

Get the company's documentation, or real answers recorded with a test account. Never guess. You need to know:

1. What the seller enters: a key, a customer number or something else.
2. What each optional thing looks like, if it exists: checking the access details, asking for a status, sending news, cancelling, listing cities, finding a parcel by our reference.
3. Every status word and what it means.
4. **What each error proves.** This decides whether MyFlow may try again.
5. The limits: how many requests, and for how long a request can last.

Write what is still unknown in "Not confirmed yet" in [architecture.md](architecture.md).

## Steps

1. **Write the class** in `app/Couriers/Companies`, extending `OnlineConnector`, which already turns a silence, an error of the server and too many requests into the right exception. Fill in `name()`, `fields()` and `createParcel()`.
2. **Add what it offers:** list it in `FEATURES` and write the method. Leave out the rest: MyFlow adapts.

   | Feature | Method | Without it |
   | --- | --- | --- |
   | `Check` | `check` | A wrong key is discovered with the first parcel |
   | `Status` | `status`, `askEvery` | MyFlow only knows what the company sends |
   | `Updates` | `readUpdates` | MyFlow asks on a schedule |
   | `Cancel` | `cancel` | The seller is told to cancel at the company |
   | `Cities` | `cities` | The city is sent as the customer wrote it |
   | `Find` | `find` | After a creation without an answer, the seller must look at the company before trying again |

   `find` returns null only when the company surely has no parcel with this reference: MyFlow then creates one. When in doubt, throw `NoAnswer`.

   Write in `help()` where the seller finds each field in this company's account, with the text in `lang/fr/couriers.php`. Without it, a general sentence is shown.

3. **Translate its words** into `ParcelStatus`. An unlisted word becomes `Unknown`: never guess the closest one. Always return the original word too.
4. **Choose the right error:**

   | What happened | Throw | MyFlow then |
   | --- | --- | --- |
   | Key refused | `WrongAccess` | Stops asking until the seller corrects it, then continues |
   | Too many requests | `RateLimited(seconds)` | Leaves the company alone for that time |
   | This parcel is refused | `ParcelRefused` | Tells the seller |
   | Surely not received, such as a refused connection | `NotDelivered` | Tries again, with longer and longer waits |
   | Timeout, server error, unreadable answer | `NoAnswer` | Never creates again: the first parcel may exist |

   When in doubt, use `NoAnswer`. Keep requests under 60 seconds, and never put a key or a customer's details in an exception.
5. **Add the line** in `config/couriers.php`. The code on the left is saved with each parcel, so never change it. Remove it from `soon`, and put its logo in `public/couriers`, as a WebP file with the same word as name.
6. **A new kind of field?** Add it to `Connector::FIELDS` and its words to `lang/fr/couriers.php`.
7. **Test it:** extend `Tests\Couriers\CourierContract` in `tests/Feature/Couriers`, with `Http::fake` and the recorded answers. All the shared tests must pass. A skipped one must be a feature the company does not offer.

   ```powershell
   docker compose -f compose.test.yaml build
   docker compose -f compose.test.yaml run --rm test php artisan test tests/Feature/Couriers
   ```

8. **Try the real one** with a parcel you are allowed to create and cancel. Fake answers prove nothing about the real company. Say what was tested.

`DemoA` (sends its news) and `DemoB` (must be asked) are two short examples. Both are simulated. `Sendit` and `Atlas` are real.
