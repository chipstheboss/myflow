# Architecture

This describes the complete product. Built so far: the six services running locally, accounts, the guided setup, receiving signed orders, and the automation engine. WhatsApp is simulated. Deliveries work with two simulated companies, and Ozon Express is not connected yet: its documentation is missing. The daily screens (orders, order page, dashboard) are built. Statuses sent back to the store, catching up missed orders and production are not built.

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
    refused --> out_for_delivery: second visit
    refused --> delivered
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
| `Courier` | None yet, Ozon Express first | "Livreur Démo A" and "Livreur Démo B", moved forward on the demo page |

The version is chosen for each order. A test order always gets the simulated ones, so test mode can never message a real person or create a real parcel.

## Delivery companies

Every company sits behind `App\Couriers\Courier`. Only its class and `config/couriers.php` name it: see [add-a-courier.md](add-a-courier.md).

```mermaid
flowchart LR
    engine["Automation:<br/>create the parcel"] --> choose{"Which company?<br/>1. fixed in the automation<br/>2. by city<br/>3. the usual one"}
    choose --> city{"City<br/>recognised?"}
    city -->|no| wait["The order waits.<br/>The seller chooses once"] --> city
    city -->|yes| create["createParcel"]
    sends["Company sends its news<br/>/livreur/…/statuts"] --> tracker["ParcelTracker"]
    asks["couriers:ask, every minute<br/>for parcels that are due"] --> tracker
    tracker --> order["Order status, history,<br/>automations"]
```

| Company's news | Order |
| --- | --- |
| `created` | `parcel_created` |
| `picked_up`, `in_transit` | `shipped` |
| `out_for_delivery`, `delivered`, `returned` | the same name |
| `delivery_failed` | `refused`, and the company may try again |
| `unknown` | does not change |

- **Original word:** kept on the parcel, in `parcel_updates` and in the order's history.
- **Repeated news** is recognised by its identifier or time. **Late news** is recognised by its time, or by a step already passed. Both change nothing. Late news stays in `parcel_updates`.
- **One company per parcel:** chosen once and saved with it. No problem ever moves an order to another company.
- **Waiting orders:** with an unknown city, a missing company or a refused key, the run is `blocked` and nothing is asked. It continues when the seller has solved the problem.
- **Order cancelled during the creation:** the parcel is cancelled at the company. If that is impossible, the seller is told.
- **Disconnected:** `Connection::disconnect()` erases the access details and keeps the row, because the parcels and the address given to the company belong to it. News is then refused, since nobody can sign it. Connected again, the parcels on their way are followed again.
- **Late answers:** the result of a check is saved only if the access details are still the ones that were checked.
- **Missing companies:** `courier_requests` keeps the names asked by sellers. `php artisan couriers:requests` lists the most wanted, without saying who asked.
- **Demo page:** `/demonstration` plays the customer and the company for fake orders. It needs a login, and is off when `APP_ENV=production` unless `DEMO_PAGE=true`.

## Automations

An automation is one start event, optional conditions (all must be true) and 1 to 8 ordered steps, saved as data. `App\Automations\Definition` lists every allowed word and refuses the rest, so nothing written by a seller is ever executed.

```mermaid
flowchart LR
    change["OrderFlow changes the order<br/>and saves an event"] --> handle["HandleOrderEvent<br/>starts matching automations"]
    handle --> advance["AdvanceRun<br/>does the next steps"]
    advance -->|"wait, night, retry:<br/>delayed job"| advance
    advance --> call["Outside call, saved<br/>before and after"]
    recover["automations:recover<br/>every minute"] -.->|"only if a job was lost"| advance
```

- **State:** `order_events`, `automation_runs`, `messages`, `parcels` and `alerts` hold everything. Jobs carry only identifiers, so one that is late, repeated or lost is harmless.
- **Drafts:** the editor saves every change in `automations.draft`, which may be incomplete. The running version does not see it. `Templates::turnOn()` publishes it after `Readiness` finds no problem.
- **Summary:** `Summary` writes the French sentence from the saved data, for the list, the editor's lines and its summary.
- **Deleting:** the automation is hidden, not erased: started orders finish, and messages already sent are never sent again.
- **Versions:** publishing adds an `automation_versions` row, which never changes. A run keeps the version it started with.
- **No loops:** each event happens once per order, and a status changed by an automation starts no other automation.
- **Messages:** at most 5 per order, never the same text twice for one order, none from 21:00 to 09:00 in Morocco. PHP's own time zone data is used, because Morocco changed its time on 20 September 2026. Test orders ignore the night, since nobody receives them.
- **Reminders** stop when the customer answers or the order is cancelled, even one already waiting for the morning.
- **Parcels** need a confirmed order, a real address, name and phone, and a city recognised by the company.
- **Three answers:** yes, no and an optional "call me". The last one decides nothing: the order becomes `to_call`, the seller is alerted and reminders stop. The customer can still say yes or no.
- **Missing information** in a text is replaced by plain words, in French or Darija, never by a gap.
- **Two questions:** only one active automation may question new orders. Turning on another replaces it.

### Test mode

"Tester" creates a fake order tied to one version in `orders.test_version_id`, then the same `OrderFlow`, `Engine`, `ParcelTracker` and jobs run it. An unpublished draft gets a version without a number, so the running version never changes.

- **Different from a real order:** only the tested automation runs, waits are skipped except where the customer could answer, and a run is kept when a condition stops it, to explain why.
- **Nothing real:** `Drivers` and `Couriers::choose` give a test order only simulated services. `is_test` can never change, and PostgreSQL refuses `test_version_id` on a real order.
- **Before the start event:** `OrderFlow::startTest` brings the fake order to the moment just before it, for example a parcel out for delivery.

Sending statuses back to Ellectroma is built in. The seller cannot turn it off by mistake.

## Daily screens

- **Journey:** `Reports\Journey` uses only the order's status and the dates of its stops (`confirmed_at`, `shipped_at`, `out_for_delivery_at`, `delivered_at`), written by `OrderWriter`. It is therefore the same for every company. A stop that the company did not report is shown as passed, without a date.
- **Search:** `orders.search` holds the name, phone, order number and tracking number without accents or spaces. `city_key` groups the spellings of a city.
- **À traiter:** `Reports\ToDo` reads orders to call, failed deliveries, open alerts and connections with a problem.
- **Figures:** `Reports\Figures` counts the real orders received in the chosen period, never test orders, directly in PostgreSQL.

| Figure | Formula |
| --- | --- |
| Confirmation rate | confirmed ÷ received |
| Delivery rate | delivered ÷ finished (delivered, failed or returned) |
| Return rate | returned ÷ finished |
| Average delivery time | from the parcel's creation to its delivery |
| Cash to receive | total of delivered orders not marked as paid, whatever the period |
| Automation, failed | orders where a step failed, was refused or could not be done |

A rate or a time needs at least 5 orders, otherwise "Pas encore de données".

**Speed:** with 1,000 fake orders on the development PC, the server answered Suivi in about 100 ms and Accueil in 100 to 160 ms (`tracking.mjs`, 27 December 2026). `DashboardTest` checks that the number of queries does not grow with the orders. The production server has not been measured.

## When something goes wrong

- **Same order sent twice:** the store connection and order number are unique together, so the second one changes nothing.
- **Same job run twice:** the order is locked, and each message and parcel is recorded under a unique key before the call.
- **Worker stopped during a call:** MyFlow cannot know whether it succeeded, so it never repeats it. The seller is told to check.
- **Outside service unavailable:** if the service surely did nothing (`NotDelivered`), the job retries after 30 s, 2 min, 10 min, 30 min and 2 h. Then the seller gets an alert and the job stays in `failed_jobs`. `php artisan queue:retry all` continues it from the same step. The seller can also press "Réessayer" on the order page.
- **No clear answer after creating a parcel:** MyFlow does not retry alone, because the parcel may exist. It is added to "À traiter". When the seller presses "Réessayer", the worker first asks the company whether the parcel exists (`Find`): found, it is linked; surely absent, it is created; no answer, nothing is created. If the company cannot be asked, the seller must type the tracking number they found or confirm that there is no parcel. If the company later sends news with our reference, the parcel is found and the order continues.
- **Missed order:** Ellectroma has no background worker on its current hosting, so a failed sending could be lost. MyFlow regularly asks it for recent orders and adds any that are missing.
- **Too many requests:** nothing more is asked from that company before the time it gave.
- **Key refused:** nothing more is asked until the seller corrects it.
- **Late or repeated delivery status:** it never moves the order backwards.
- **Redis lost:** unfinished actions are saved in PostgreSQL, and `scheduler` queues them again.

## Security and privacy

- Every seller-owned table has a `seller_id`. Queries are filtered by seller by default, and policies check each action. Jobs carry the seller's id because nobody is logged in there.
- Incoming orders are signed with a secret unique to each connection and carry a time, so old copies are refused. The connection decides the seller, never the content of the message.
- Connection secrets are encrypted in the database and never shown again in full.
- Logs contain order numbers, never names, phones, addresses or keys.
- Production secrets live only in a protected file on the VPS and in GitHub's secret storage.

## Production

GitHub Actions tests the code, builds the image and publishes it under the commit's identifier. Deployment copies the database, runs its changes and starts that image on the VPS, then reads `/health`. If it is not healthy, the previous image starts again but the database keeps its changes, so they must also work with the version before. The steps are in `docs/deploy.md`, the server is described in `infra/` and `compose.prod.yaml`.

Still to do: a daily copy of the database outside the VPS, and a test of restoring it there.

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
| WhatsApp | Message template approval, reply buttons (we allow 3, of 20 characters), text length, format and signature of replies, price | Meta's test number can write to at most 5 registered phones |
| Darija texts | Review of `lang/fr/darija.php` by a native speaker | Written without one. Marked "À relire" in the editor |
| Render | Whether the hosting plan delays requests to a sleeping store | Ellectroma's settings use the free plan |
| School | Whether Kubernetes, Terraform, Ansible or SonarQube are graded | They were in the first README, not in the current brief |
