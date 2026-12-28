# Architecture

This describes the complete product. Built so far: the six services running locally, accounts, the guided setup, orders from any store (a site with a signed request, a file, written by hand or a simulated shop), and the automation engine. WhatsApp is simulated until the seller connects their own number; the real connection is written from Meta's documentation and has never been tried with a real account. Deliveries work with two simulated companies, and with Sendit and Atlas Livraison, which have never been tried with a real account. Ozon Express is not connected yet: its documentation is missing. The daily screens (orders, order page, dashboard) are built. Statuses are sent back to the seller's own site, but Ellectroma does not read them yet. It runs on Kubernetes (K3s): see [deploy.md](deploy.md).

## Services

```mermaid
flowchart LR
    seller["Seller's phone"]
    store["Seller's store<br/>(Ellectroma or another)"]
    whatsapp["WhatsApp"]
    ozon["Ozon Express"]

    subgraph cluster["Kubernetes, once for each environment"]
        traefik["Traefik<br/>HTTPS"]
        web["web<br/>Caddy: static files"]
        app["app<br/>Laravel and Livewire"]
        worker["worker<br/>background jobs"]
        scheduler["scheduler<br/>timed tasks"]
        redis[("redis<br/>queue")]
        db[("postgres")]
    end

    seller -->|HTTPS| traefik
    store -->|new orders| traefik
    whatsapp -->|customer replies| traefik
    traefik --> web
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

- **Traefik** is the only door from the internet. Network rules let each service reach only what it needs (`k8s/base/network.yaml`).
- **app** has 2 to 5 copies: Kubernetes adds some when the processor is busy. Sessions are in the database and sent files on a shared disk, so any copy can answer.
- **app**, **worker** and **scheduler** run the same image with different commands, so they always have the same version.
- **app** never calls an outside service while a seller waits. It saves the work, and `worker` does it.
- **scheduler** starts delayed steps, sends again the statuses a store did not receive, continues files left halfway, and asks for delivery statuses if a company does not send them.
- **The database** holds everything that matters: PostgreSQL in each environment of the cluster. On a PC, `compose.yaml` uses its own `db` or Supabase. **redis** holds only the queue, and losing it must not lose an order.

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

MyFlow sends its own words, listed in [webhooks.md](webhooks.md). Ellectroma already has its own statuses, read from its code, so it will have to translate them:

| MyFlow | In Ellectroma |
| --- | --- |
| `received`, `awaiting_reply`, `to_call` | nothing, it stays `new` |
| `confirmed` | `confirmed` |
| `parcel_created` | nothing, it stays `confirmed` |
| `cancelled`, `refused` | `refused` |
| `shipped`, `out_for_delivery`, `delivered`, `returned` | the same name |

Ellectroma refuses some jumps, such as `confirmed` to `delivered`. A courier may skip a step, so its side must accept that or add the missing `shipped`.

A seller can always correct an order by hand. Every change is kept in the order's history with its source: customer, seller, automation or courier.

## Connections

Three interfaces separate MyFlow from the outside:

| Interface | Real version | Simulated version |
| --- | --- | --- |
| `Store` | The seller's own site, a file, or orders written by hand | "Boutique Démo", which signs fake orders like a real site |
| `Messenger` | WhatsApp, each seller's own number | Shows the message and lets the seller choose the reply |
| `Courier` | Sendit and Atlas Livraison, written from their public documentation and never tried with a real account | "Livreur Démo A" and "Livreur Démo B", moved forward on the demo page |

The version is chosen for each order. A test order always gets the simulated ones, so test mode can never message a real person or create a real parcel.

## Stores

Every type sits behind `App\Stores\Store`. Only its class, its words and `config/stores.php` name it: see [add-a-store.md](add-a-store.md). A seller may connect several stores, even of the same type.

```mermaid
flowchart LR
    site["Site: signed request<br/>/boutique/…/commandes"] --> inbox["StoreInbox<br/>once each, in any sequence"] --> flow["OrderFlow"]
    file["File: ImportFile"] --> flow
    hand["Written by hand"] --> flow
    recent["Recent orders:<br/>ImportRecentOrders"] --> flow
    flow --> writer["OrderWriter changes the status"] --> notice["StoreOutbox saves a notice,<br/>in the same transaction"] --> send["SendStatuses<br/>queue: stores"] --> site
```

- **Recognised:** an order is its store connection and the store's own identifier (`external_id`). Two stores may both have an order 1.
- **Changes from the store:** `store_deliveries` keeps each request once. A change that arrives before its order waits, encrypted. An older change is ignored. Once a parcel exists, nothing changes by itself: the seller is told in "À traiter".
- **Unclear phone or city:** kept as written, never guessed. Nothing is sent to an unclear phone, and a parcel waits for a clear city. The store or the seller can correct it until the parcel exists.
- **Imported orders** (`automated = false`) start no automation until the seller says so.
- **File:** one line is one order, and an unclear line is refused with its number. The rows are encrypted in `store_imports` and erased at the end. Run twice or cut, the job finds the orders already there.
- **Statuses:** `status_notices` keeps the same identifier for every try, so the store can ignore a repeat. A silent store is asked again for 24 hours, and the seller is told after about an hour. A refusal is told at once. Our own news coming back is recognised and changes nothing.
- **Where statuses go:** only to a public `https` address, checked again before each request, and never through a redirection.
- **Money:** an order already paid asks the customer for nothing. An order in another currency gets no parcel and no place in "Argent encore à recevoir".
- **Automations** follow all stores, or only the chosen ones.
- **Missing platforms:** `php artisan stores:requests` lists the names asked by sellers, without saying who asked.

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
- **Two questions:** only one active automation may question the new orders of a store. Turning on another replaces it.

### Test mode

"Tester" creates a fake order tied to one version in `orders.test_version_id`, then the same `OrderFlow`, `Engine`, `ParcelTracker` and jobs run it. An unpublished draft gets a version without a number, so the running version never changes.

- **Different from a real order:** only the tested automation runs, waits are skipped except where the customer could answer, and a run is kept when a condition stops it, to explain why.
- **Nothing real:** `Drivers` and `Couriers::choose` give a test order only simulated services. `is_test` can never change, and PostgreSQL refuses `test_version_id` on a real order.
- **Before the start event:** `OrderFlow::startTest` brings the fake order to the moment just before it, for example a parcel out for delivery.

Statuses go back to a store when the seller has saved an address for them, on the store's page.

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

- **Same order sent twice:** the store connection and the store's identifier are unique together, so the second one changes nothing.
- **Same job run twice:** the order is locked, and each message and parcel is recorded under a unique key before the call.
- **Worker stopped during a call:** MyFlow cannot know whether it succeeded, so it never repeats it. The seller is told to check.
- **Outside service unavailable:** if the service surely did nothing (`NotDelivered`), the job retries after 30 s, 2 min, 10 min, 30 min and 2 h. Then the seller gets an alert and the job stays in `failed_jobs`. `php artisan queue:retry all` continues it from the same step. The seller can also press "Réessayer" on the order page.
- **No clear answer after creating a parcel:** MyFlow does not retry alone, because the parcel may exist. It is added to "À traiter". When the seller presses "Réessayer", the worker first asks the company whether the parcel exists (`Find`): found, it is linked; surely absent, it is created; no answer, nothing is created. If the company cannot be asked, the seller must type the tracking number they found or confirm that there is no parcel. If the company later sends news with our reference, the parcel is found and the order continues.
- **Missed order:** a site that fails to send an order must send it again. A type that offers `Import` can give its recent orders, but only when the seller asks. Today only the simulated shop does.
- **Too many requests:** nothing more is asked from that company before the time it gave.
- **Key refused:** nothing more is asked until the seller corrects it.
- **Late or repeated delivery status:** it never moves the order backwards.
- **Errors for the admin:** each failure is also written in `incidents`, one open line per problem: a repeat adds to its number of tries. It holds a type and a reason, never a technical message. The line closes when the same thing works, or when the order is cancelled. Trials of the test mode are left out, and a company that misses one or two questions is not listed yet.
- **"Réessayer" of the admin:** it locks the order, then the connection, then the error, checks again that nothing left, and uses the same path as the seller. It refuses a message that was sent or perhaps arrived, a cancelled order, and a delivered one (except a message made for after the delivery). A refused order was not kept, so only the store can send it again.
- **Redis lost:** unfinished actions are saved in PostgreSQL, and `scheduler` queues them again.

## Security and privacy

- Two kinds of accounts, in two tables with two logins: `sellers` (the clients, who sign up) and `admins` (created only by `admin:create`). `Tenant` reads only the sellers' login, so an admin is never taken for the seller with the same number.
- The admin sees each client's account, status, connections, activity, last 20 orders and messages, and the errors of every shop. Of a customer, only the name and the city: never the phone, the address, the text of a message or a key. A blocked client is logged out at the next click. Their orders and automations continue.
- Every admin page and action checks the admin's login on the server. A seller gets a 403, a visitor the admin's login page. Each retry, resolution, block and unblock is written in `admin_actions`: admin, action, shop, date.
- On Supabase, the first migration removes every right of the public roles `anon` and `authenticated`, on present and future tables.
- Every seller-owned table has a `seller_id`. Queries are filtered by seller by default, and policies check each action. Jobs carry the seller's id because nobody is logged in there.
- Incoming orders are signed with a secret unique to each connection and carry a time, so old copies are refused. The connection decides the seller, never the content of the message.
- Connection secrets are encrypted in the database and never shown again in full.
- Logs contain order numbers, never names, phones, addresses or keys.
- The secrets of `recette` and `production` live in Azure's key vault and, encrypted, in the cluster.

## From a change to production

```mermaid
flowchart LR
    push["Push"] --> checks["GitHub Actions<br/>tests and coverage, SonarCloud,<br/>Semgrep, Gitleaks, Trivy,<br/>browser, Kubernetes"]
    checks -->|main| images["Images, tagged<br/>with the commit"]
    images --> recette["recette<br/>automatic"]
    recette --> person{{"A person<br/>approves"}}
    person --> production["production"]
    production -.->|not healthy, or by hand| before["version before"]
```

```mermaid
flowchart TB
    subgraph azure["Azure, made by Terraform"]
        vault["Key vault"]
        state["Storage<br/>Terraform's state"]
        subgraph server["Network, server and data disk"]
            subgraph k3s["K3s, installed by Ansible"]
                r["recette"]
                p["production"]
                m["monitoring<br/>Prometheus, Grafana,<br/>Loki, Alertmanager"]
            end
        end
    end
    github["GitHub Actions"] -->|short-lived identity| vault
    github -->|deploys| k3s
    m -->|alerts| slack["Slack"]
```

- **Terraform** has two parts. `foundation` stays: key vault and identities. `environment` is destroyed and created again by one command: network, server, disk, addresses. The state is in Azure and locked during a change.
- **Ansible** prepares the server, installs K3s, the rights, the secrets and the monitoring.
- **Kustomize** (`k8s/`) describes the app once, and only the differences of each environment.
- One server with K3s rather than Azure's own Kubernetes (AKS): it fits the student credit, and shows how the cluster is built.

The steps and the limits are in [deploy.md](deploy.md).

## How a store sends an order

This format is ours, described in [webhooks.md](webhooks.md). `App\Stores\Types\CustomSite` checks it.

Each result updates the state the seller sees, except for an unknown address or too many requests.

## Changes needed in Ellectroma

Its code has none of these today. They will be made on a branch of its own repository:

1. Send each new order in the format of [webhooks.md](webhooks.md), after the customer has received their answer. It has no background worker on its current hosting, so a failed sending must be kept and tried again.
2. Accept a signed status from MyFlow. `OrderService::changeStatus` currently needs a logged-in admin.

The demo uses a separate copy with fake customers, never the live store's orders.

## WhatsApp

Read in Meta's documentation on 28 December 2026 (Cloud API, v27.0). `WhatsappApi` is the only class that calls it.

- **Connection:** one row per seller (`kind` whatsapp), with the number and account identifiers, the app secret, the key and the code that proves Meta's visit. `CheckWhatsapp` checks that the number belongs to the account, registers it with its 6 digits if needed, and subscribes the app. It is usable once Meta has also checked `/whatsapp/{publicId}` (`listening_at`): without answers, a question would wait for ever.
- **Which messenger:** test orders are always simulated. From `live_since`, a real order never gets a simulated message again: if the connection breaks, the run is blocked and resumes when it is repaired.
- **Texts:** Meta must accept a text before it is sent. `WhatsappTemplates` gives it each text of the automations that are on, under a name made from its content, so a changed text is another template. It looks at Meta's list before creating. `whatsapp:sync` asks every five minutes while something is waiting, and once a night for all. An order whose text is not accepted yet waits (`template_waiting`).
- **Edges:** Meta refuses a text that starts or ends with a word that changes. `Readiness` warns about it.
- **Answers:** `X-Hub-Signature-256` is checked with the seller's own secret, then the number. A button is matched to our message by `context.id`, or to the only order waiting for that phone. A written answer is shown to the seller and never interpreted. Meta may repeat anything.
- **Sending:** Meta has no key against repeats, so a message without a clear answer is "uncertain" and never sent again.

## Not confirmed yet

Nothing below may be coded from memory. Each line is removed once checked against official documentation or a real answer.

| Subject | To confirm | Known so far |
| --- | --- | --- |
| Sendit | Everything with a real account: the first parcel, whether the names of the cities of collection are recognised, whether an account must be verified first, how UNREACHABLE continues | [Official documentation](https://app.sendit.ma/docs), read on 28 December 2026. No protection against a repeated request, and no search by our reference |
| Atlas Livraison | Everything with a real account. The complete list of status names (failed delivery, return, on its way to the customer), cancelling, what it sends by itself: explained only to its clients, in "Paramètres API". The codes it answers for a refused key (401 or 403 assumed) | [Public documentation](https://atlaslivraison.com/api-docs), read on 28 December 2026. Whole dirhams only |
| Forcelog, Cathedis, Nexship | Everything | No public documentation found on 28 December 2026. Shown as "Pas encore disponibles" |
| Ozon Express | Access, sign-in, parcel creation, cities, status names, whether it sends statuses or must be asked, how to avoid duplicate parcels | No public documentation found on 27 and 28 December 2026 |
| WhatsApp | Everything with a real account: approval delay and refusals of our texts, the name of a button as its `payload`, how a pause shows in the list, whether "Never" is offered for the key, price | Meta's test number can write to at most 5 registered phones |
| Darija texts | Review of `lang/fr/darija.php` by a native speaker | Written without one. Marked "À relire" in the editor |
| Shopify, WooCommerce, YouCan and others | Everything: access, format, signature, test shop | Not started. `stores:requests` will show which one sellers want first |
| Render | Whether the hosting plan delays requests to a sleeping store | Ellectroma's settings use the free plan |
