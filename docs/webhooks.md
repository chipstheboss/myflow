# Connect your own site

For the developer of a seller's site. You and the seller share a secret key, and MyFlow gives an address. Either your site creates the key and the seller pastes it in "Connexions" (16 to 255 characters, random, without spaces), or MyFlow creates it under "Mon propre site". The address is shown right after. Keep the key on your server, never in the pages of the site.

## Sign every request

Send `POST` requests with a JSON body (`Content-Type: application/json`) and two headers:

- `X-MyFlow-Time`: the current time in Unix seconds. More than 5 minutes of difference is refused.
- `X-MyFlow-Signature`: HMAC-SHA256, in hexadecimal, of the time, a dot and the exact body, using the secret key.

```php
$body = json_encode($order);
$time = (string) time();
$signature = hash_hmac('sha256', "$time.$body", $key);
```

## Send a new order

```json
{
  "event": "order.created",
  "delivery_id": "a-unique-id-for-this-request",
  "id": "8123",
  "number": "EL-1001",
  "date": "2026-12-28T10:00:00+01:00",
  "customer": { "name": "Client Essai", "phone": "+212600000000" },
  "city": "Rabat",
  "address": "1 rue de l'Exemple",
  "total": "199.00",
  "currency": "MAD",
  "payment": "cash_on_delivery",
  "items": [{ "name": "Montre", "quantity": 1, "unit_price": "199.00" }],
  "test": false
}
```

Required: `number`, `customer`, `city`, `address`, `total` and `items` (1 to 50). The rest is optional.

- `id` identifies the order in your site. Without it, `number` is used.
- `payment` is `cash_on_delivery` (the usual value) or `paid`.
- `test: true` makes a fake order: no real message or parcel.

## Send a change

Only what changed. `delivery_id` is required, with `id`, or `number` if you never send an `id`.

```json
{ "event": "order.updated", "delivery_id": "another-id", "id": "8123", "address": "2 rue de l'Exemple", "updated_at": "2026-12-28T10:05:00+01:00" }
```

`order.updated` accepts `customer.name`, `customer.phone`, `city` and `address`. `order.cancelled` cancels the order. If its parcel already exists, nothing changes and the seller is told. If your site is only repeating a status received from MyFlow, put its `delivery_id` in `cause`.

A change may arrive before its order, and an older change never replaces a newer one.

## Answers

| Code | Meaning | What to do |
| --- | --- | --- |
| `201` | Order saved | Nothing |
| `200` | Already received, or change done | Nothing |
| `202` | Change kept until its order arrives | Nothing |
| `401` | Wrong key (`bad_key`) or time (`bad_time`) | Check the key and the server's clock |
| `404` | Unknown or disconnected address | Ask the seller |
| `413` | More than 256 KB | Send less |
| `422` | Incomplete, with the names of the `fields` | Correct the request |
| `429`, `5xx` or no answer | Not saved for sure | Send the same request again later, with the same `delivery_id` and a new time and signature |

Sending the same request twice is safe.

## Receive the statuses

The seller can save a public `https` address of your site, on the usual port. MyFlow then sends, signed the same way and with the same key:

```json
{
  "event": "order.status",
  "delivery_id": "01JGEXAMPLE",
  "id": "8123",
  "number": "EL-1001",
  "status": "shipped",
  "tracking_number": "ABC123",
  "delivery_company": "Livreur Démo A",
  "date": "2026-12-28T10:30:00Z"
}
```

- **Statuses:** `confirmed`, `cancelled`, `parcel_created`, `shipped`, `out_for_delivery`, `delivered`, `refused` (failed delivery) and `returned`. A company may skip some of them.
- **Check** the signature and the time, and ignore a `delivery_id` you already have.
- **Answer** with a `2xx` code within 60 seconds. A redirection is not followed. After a `408`, `425`, `429`, `5xx` or no answer, the same status is sent again for about 24 hours. Any other `4xx` tells the seller that your site refuses it, and the status is tried again too.
