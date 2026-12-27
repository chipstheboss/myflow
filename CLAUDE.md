# MyFlow

Web app where online sellers in Morocco automate cash-on-delivery orders and follow each one from the store to delivery. The main user is a seller with no technical knowledge, on a phone.

Read `docs/architecture.md` before changing services, jobs or connections, and `docs/screens.md` before changing a screen.

## Stack

Latest stable Laravel, Livewire, Tailwind CSS, PostgreSQL, Redis queue, Docker Compose (`web`, `app`, `worker`, `scheduler`, `db`, `redis`). Production is one Linux VPS. Run PHP and Composer in Docker, not on the PC.

## Scope

- In: seller accounts, Ellectroma, Ozon Express, ready-made automations, simple editor, test mode, order tracking, dashboard.
- Out: payments, subscriptions, other stores or couriers, AI, teams, a drag-and-drop canvas.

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
- Only `OrderFlow` creates orders or changes their status. Only `Drivers` chooses between a real and a simulated service.
- Change a connection's state with its own methods, which write directly to the database: an order and a check can arrive together.
- Secrets go in `Connection::credentials` (encrypted). Empty the form field right after reading it.

## Checks

Copy-paste commands are in `README.md`. All of them must pass before a change is finished:

- `compose.test.yaml` for `php artisan test` (PostgreSQL and Redis) and `vendor/bin/pint --test`
- `node setup.mjs` in `tests/browser`: the complete setup in Chrome on a phone-sized screen. Look at its screenshots after a visual change.

The images contain the code, so rebuild them after every change.

In CI, pin actions by commit SHA, give a job only the permissions it needs, and fix a failure instead of disabling its check.
