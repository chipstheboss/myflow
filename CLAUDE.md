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

## Checks

No application code exists yet. Add the exact test, format and build commands here with the first Laravel commit.
