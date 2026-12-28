# MyFlow

Web app where online sellers in Morocco automate cash-on-delivery orders and follow each one from the store to delivery. The main user is a seller with no technical knowledge, on a phone.

Read `docs/architecture.md` before changing services, jobs or connections, and `docs/screens.md` before changing a screen.

## Stack

Latest stable Laravel, Livewire, Tailwind CSS, PostgreSQL, Redis queue, Docker Compose (`web`, `app`, `worker`, `scheduler`, `redis`, and a local `db`). On a PC the database is Supabase or the local `db`. `recette` and `production` run on Kubernetes (K3s) on one Azure server, each with its own PostgreSQL. Run PHP and Composer in Docker, not on the PC.

## Scope

- In: seller accounts, any type of store (own site, file, by hand, simulated shop), Ellectroma, Sendit, Atlas Livraison, Ozon Express, two simulated couriers, ready-made automations, simple editor, test mode, order tracking, dashboard.
- Out: payments, subscriptions, AI, teams, a drag-and-drop canvas.

## Rules

- Stores, couriers and WhatsApp each sit behind an interface with a simulated version. Automated tests never call a real service.
- Never guess how an outside service works. Use its documentation or a recorded answer, and update "Not confirmed yet" in `docs/architecture.md`.
- Never say that something works without testing it. State what was tested and what was simulated.
- Every seller-owned row has a `seller_id`. Every new page, action, job and incoming message needs a test proving that another seller's data stays out of reach.
- Test orders always use the simulated services, whatever the seller has connected.
- Any job may run twice: it must not send a second message or create a second parcel.
- The interface is in simple French, with all text in `lang/fr`. No technical words (API, webhook, token, log, JSON) outside the "Avancé" page.
- Original design. Fake customers only, in code, tests, screenshots and demos.
- No secrets in Git. Never write customer details or keys to the logs.
- Ellectroma is a separate repository, and its `main` deploys to the live store. Change it only on a branch.

## Conventions

- `App\Support\Tenant` gives the current seller. Without one, seller-owned models find nothing. Jobs and store requests use `Tenant::run`.
- Only `OrderFlow` and `Automations\Engine` change an order's status, through `OrderWriter`. Only `OrderFlow` creates orders. `Drivers` (messages) and `Couriers::choose` (parcels) keep test orders away from real services.
- Change a connection's state with its own methods, which write directly to the database: an order and a check can arrive together.
- Clients are `Seller` (guard `web`), admins are `Admin` (guard `admin`, made only by `admin:create`). Never add a role to the sign-up. Only `Livewire\Admin` reads several sellers. It shows a customer's name and city on the client's page, never their phone, address or messages. A seller gets a 403 there (`RefuseSellers`).
- In the engine, lock the order, then the run. Never call an outside service inside a transaction. A service throws `NotDelivered` only when it surely did nothing: any other error is never retried.
- A delivery company is one class and one line in `config/couriers.php`: follow `docs/add-a-courier.md`. Nothing else may name a company, except its help in `lang/fr/couriers.php`. A company without documentation stays in `soon` of `config/couriers.php`: its logo is shown and no key is asked for. Only `ParcelTracker` changes where a parcel is. Never move an order to another company.
- A type of store is one class, one line in `config/stores.php` and its words in `lang/fr/stores`: follow `docs/add-a-store.md`. What a store sends goes through `StoreInbox`, and what it is told through `StoreOutbox`. An order is its connection and `external_id`, never its number. An unclear phone or city is never guessed.
- Show an amount with `Order::price()`, and ask the customer for `toCollect()` only.
- Change an automation only with `publish()`, or `saveDraft()` while the seller writes it. A new kind of step or condition needs its words in `Summary`, its default in `Draft` and its impossible cases in `Readiness`. Test waiting times with `travelTo` and a daytime hour: nothing is sent at night.
- Test mode: `OrderFlow::startTest` ties a fake order to one version (`orders.test_version_id`), then the normal engine runs it. Never copy the engine's logic: `TestReport` only reads what it wrote. A new step result or reason to stop needs its words in `lang/fr/test.php`.
- Dates and figures: `OrderWriter` writes the date of each stop. `Reports\Journey` draws every journey from the status and these dates only, never from a company's words. `Reports\Figures` counts, always without test orders, and shows nothing under 5. A new figure is recounted in plain PHP in `DashboardTest`.
- Trying again goes through `Engine::retry` only. A parcel that may exist is looked for first (`CourierFeature::Find`), or the seller confirms it is not there. A message that may have arrived is never sent again.
- A new alert goes in a group of `Reports\ToDo`. A new step result or reason to stop also needs its words in `lang/fr/story.php`.
- What the admin sees in "Erreurs" is written by `Services\Incidents` where the failure happens, and closed there when it is solved. It holds a type and a reason, never details. A new failure needs its words in `lang/fr/admin.php` (`errors.reasons`). The admin tries again through `IncidentRetry` only, and each action is kept in `AdminAction`.
- A new word for messages needs its replacement in `messages.missing`, `messages.missing_for_seller` and `darija.missing`. Darija texts stay marked "À relire" until a native speaker has corrected them.
- Secrets go in `Connection::credentials` (encrypted). Empty the form field right after reading it, and show a saved value only with `masked()`. Never delete a connection: `disconnect()` keeps the history of its parcels. Before using a key, check `usable()` or `hasAccess()`.
- The setup's shortest path is 10 presses, counted by `setup.mjs`. Do not add one without a reason.

- Build screens from `resources/views/components` and check them on `/composants`. Use only the theme values of `resources/css/app.css`: other Tailwind colors, text sizes and corners are switched off, so they silently do nothing.
- The public website (`views/site`, `components/site`, `lang/fr/site.php`) shares the app's colors and font, with larger sizes in `resources/css/site.css`: change a color in both files. It promises only what MyFlow really does. What the owner has not supplied is an `x-site.todo`, never an invented figure, price, client or logo.
- One `x-button` of the main variant per screen. Confirm anything that cannot be undone with `x-confirm`. An error says what happened, then what to do.

## Checks

Copy-paste commands are in `README.md`. All of them must pass before a change is finished:

- `compose.test.yaml` for `php artisan test` (PostgreSQL and Redis) and `vendor/bin/pint --test`
- In `tests/browser`: `node setup.mjs` (complete setup on a phone), `node delivery.mjs` (a delivery with each simulated company), `node automations.mjs` (create and edit automations, on a phone and with the keyboard only), `node testmode.mjs` (message editor and test mode), `node tracking.mjs` (Suivi, order page and Accueil with 1,000 fake orders, and a parcel found again), `node stores.mjs` (every way to bring orders, a correction, one store's automation), `node admin.mjs` (the admin's pages, the errors, a refused and a blocked client), `node site.mjs` (the public website) and `node design.mjs` (components and menu pages at 375, 768 and 1280 px, accessibility, keyboard). Look at the screenshots after a visual change.

The images contain the code, so rebuild them after every change.

Kubernetes and Azure (`docs/deploy.md`): a migration only adds, because the previous version must work after it. Nothing is created, changed or destroyed at Azure without the user's approval. After changing `infra/`, run every step of `infra/rehearsal/run.sh`. After changing `k8s/`, use `k8s/local.sh`: deploy, deploy again, a broken version (`k8s/broken.Dockerfile`), rollback.

Only `k8s/deploy.sh` starts or rolls back a version. A new connection between services needs its rule in `k8s/base/network.yaml`, and a new alert must be triggered once for real. A secret goes in the key vault through `infra/cloud.sh`, never in Git or in Terraform.

In CI, pin actions by commit SHA, give a job only the permissions it needs, and fix a failure instead of disabling its check.
