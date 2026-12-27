# Architecture

This describes the complete product. Built so far: the six services running locally, accounts, the guided setup, receiving signed orders, and automations up to the prepared parcel. WhatsApp and Ozon Express exist only as simulated versions. Deliveries, statuses sent back to the store, retries by the seller, catching up missed orders and production are not built.

## Services

```mermaid
flowchart LR
    seller["Seller's phone"]
    store["Ellectroma<br/>(Render)"]
    whatsapp["WhatsApp"]
    ozon["Ozon Express"]

    subgraph vps["One Linux VPS, Docker Compose"]
        web["web<br/>Caddy: HTTPS, static files"]
        app["app<br/>Laravel and Livewire"]
        worker["worker<br/>background jobs"]
        scheduler["scheduler<br/>timed tasks"]
        db[("db<br/>PostgreSQL")]
        redis[("redis<br/>queue")]
    end

    seller -->|HTTPS| web
    store -->|new orders| web
    whatsapp -->|customer replies| web
    web --> app
    app --> db
    app -->|adds jobs| redis
    scheduler -->|adds due jobs| redis
    scheduler --> db
    redis -->|gives jobs| worker
    worker --> db
    worker -->|order status| store
    worker -->|messages| whatsapp
    worker <-->|parcels and statuses| ozon
```

- **web** is the only service open to the internet. `db` and `redis` stay on the private Docker network.
- **app**, **worker** and **scheduler** run the same image with different commands, so they always have the same version.
- **app** never calls an outside service while a seller waits. It saves the work, and `worker` does it.
- **scheduler** starts delayed steps, checks for missed orders and asks for delivery statuses if Ozon Express does not send them.
- **db** holds everything that matters. **redis** holds only the queue, and losing it must not lose an order.

## Order journey

```mermaid
sequenceDiagram
    actor C as Customer
    participant E as Ellectroma
    participant M as MyFlow
    participant W as WhatsApp
    participant O as Ozon Express

    C->>E: Places an order
    E->>M: Sends the order, signed
    M->>M: Saves it once, starts the automations
    M->>W: Asks for confirmation
    W->>C: "Confirmez-vous votre commande ?"
    alt Customer confirms
        C->>W: Oui
        W->>M: Reply
        M->>E: Status: confirmed
        M->>O: Creates the parcel
        O-->>M: Tracking number
        loop Until delivered, refused or returned
            O-->>M: Delivery status
            M->>E: New status
        end
    else Customer cancels
        C->>W: Non
        W->>M: Reply
        M->>E: Status: refused
    else No reply
        M->>W: One reminder
        M->>M: Then marks the order "À appeler"
    end
```

### Statuses

```mermaid
stateDiagram-v2
    [*] --> received
    received --> awaiting_reply: message sent
    received --> confirmed: confirmed by the seller
    received --> cancelled: cancelled by the seller
    awaiting_reply --> to_call: no reply
    awaiting_reply --> confirmed: yes
    awaiting_reply --> cancelled: no
    to_call --> confirmed
    to_call --> cancelled
    confirmed --> parcel_created: accepted by the courier
    confirmed --> cancelled
    parcel_created --> shipped: collected
    shipped --> out_for_delivery
    shipped --> delivered
    shipped --> refused
    shipped --> returned
    out_for_delivery --> delivered
    out_for_delivery --> refused
    out_for_delivery --> returned
    refused --> returned
    delivered --> returned
    cancelled --> [*]
    delivered --> [*]
    returned --> [*]
```

Ellectroma already has its own statuses, read from its code:

| MyFlow | Sent to Ellectroma |
| --- | --- |
| `received`, `awaiting_reply`, `to_call` | nothing, it stays `new` |
| `confirmed` | `confirmed` |
| `parcel_created` | nothing, it stays `confirmed` |
| `cancelled`, `refused` | `refused` |
| `shipped`, `out_for_delivery`, `delivered`, `returned` | the same name |

Ellectroma refuses some jumps, such as `confirmed` to `delivered`. If the courier skips a step, MyFlow sends the missing `shipped` first.

A seller can always correct an order by hand. Every change is kept in the order's history with its source: customer, seller, automation or courier.

## Connections

Three interfaces separate MyFlow from the outside:

| Interface | Real version | Simulated version |
| --- | --- | --- |
| `Store` | Ellectroma | Creates fake orders and records the statuses it receives |
| `Messenger` | WhatsApp, one number for the whole platform | Shows the message and lets the seller choose the reply |
| `Courier` | Ozon Express | Gives a tracking number and moves the parcel forward on demand |

The version is chosen for each order. A test order always gets the simulated ones, so test mode can never message a real person or create a real parcel.

## Automations

An automation is one trigger, optional conditions and one or more actions, saved as data and never as code. When something happens to an order, MyFlow finds the seller's active automations, checks the conditions and queues each action. A delayed action checks the order again before it runs, so a confirmed order never receives a reminder.

Sending statuses back to Ellectroma is built in. The seller cannot turn it off by mistake.

## When something goes wrong

- **Same order sent twice:** the store connection and order number are unique together, so the second one changes nothing.
- **Same job run twice:** each action on an order is recorded under a unique key before it runs.
- **Outside service unavailable:** the job retries with longer and longer waits. After the last try, the seller sees a plain message and a "Réessayer" button.
- **No clear answer after creating a parcel:** MyFlow does not retry alone, because the parcel may exist. The order is marked "À vérifier".
- **Missed order:** Ellectroma has no background worker on its current hosting, so a failed sending could be lost. MyFlow regularly asks it for recent orders and adds any that are missing.
- **Late or repeated delivery status:** it is kept in the history but never moves the order backwards.
- **Redis lost:** unfinished actions are saved in PostgreSQL, and `scheduler` queues them again.

## Security and privacy

- Every seller-owned table has a `seller_id`. Queries are filtered by seller by default, and policies check each action. Jobs carry the seller's id because nobody is logged in there.
- Incoming orders are signed with a secret unique to each connection and carry a time, so old copies are refused. The connection decides the seller, never the content of the message.
- Connection secrets are encrypted in the database and never shown again in full.
- Logs contain order numbers, never names, phones, addresses or keys.
- Production secrets live only in a protected file on the VPS and in GitHub's secret storage.

## Production

GitHub Actions tests the code, builds the image and publishes it under the commit's identifier. Deployment runs the database changes and starts that image on the VPS. A rollback starts the previous image, so database changes must also work with the version before. The database is backed up daily outside the VPS, and restoring it is tested before the demo.

## How a store sends an order

This format is ours. `App\Stores\EllectromaStore` checks it.

`POST /boutique/{connection}/commandes`, with the address shown in the setup and two headers:

- `X-MyFlow-Time`: the current time in Unix seconds. More than 5 minutes of difference is refused.
- `X-MyFlow-Signature`: HMAC-SHA256 in hexadecimal of the time, a dot and the exact body, using the secret key.

```json
{
  "number": "EL-261227-ABC234",
  "customer": { "name": "Client Essai", "phone": "+212600000000" },
  "city": "Rabat",
  "address": "1 rue de l'Exemple",
  "total": "199.00",
  "items": [{ "name": "Montre", "quantity": 1, "unit_price": "199.00" }]
}
```

Answers: `201` saved, `200` already received, `401` wrong key or time, `404` unknown address, `422` incomplete order. Except for an unknown address or too many requests, each result updates the state the seller sees.

## Changes needed in Ellectroma

Its code has none of these today. They will be made on a branch of its own repository:

1. Send each new order, signed, after the customer has received their answer.
2. Let MyFlow read recent orders, to catch missed ones.
3. Accept a signed status from MyFlow. `OrderService::changeStatus` currently needs a logged-in admin.

The demo uses a separate copy with fake customers, never the live store's orders.

## Not confirmed yet

Nothing below may be coded from memory. Each line is removed once checked against official documentation or a real answer.

| Subject | To confirm | Known so far |
| --- | --- | --- |
| Ozon Express | Access, sign-in, parcel creation, cities, status names, whether it sends statuses or must be asked, how to avoid duplicate parcels | No public documentation found on 27 December 2026 |
| WhatsApp | Message template approval, reply buttons, format and signature of replies, price | Meta's test number can write to at most 5 registered phones |
| Render | Whether the hosting plan delays requests to a sleeping store | Ellectroma's settings use the free plan |
| School | Whether Kubernetes, Terraform, Ansible or SonarQube are graded | They were in the first README, not in the current brief |
