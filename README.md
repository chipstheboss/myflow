# MyFlow

MyFlow helps online sellers in Morocco handle cash-on-delivery orders. It confirms each order with the customer on WhatsApp, runs the seller's automations, passes confirmed orders to the delivery company and shows the whole journey on one screen.

This is a school DevOps project. The demo uses [Ellectroma](https://ellectroma.onrender.com), a Laravel and React store, and Ozon Express, a Moroccan delivery company. All customers in the demo are fake.

## Status

A seller can create an account, follow the guided setup, test an automation with a fake order and turn it on. WhatsApp and the two delivery companies, "Livreur Démo A" and "Livreur Démo B", are **simulated**: no message is sent and no parcel is created. Ozon Express is not connected yet. Ellectroma cannot send its orders yet, so the tests send signed orders in its place.

- [x] Architecture and screens described
- [x] Laravel in Docker Compose, seller accounts
- [x] Guided setup, first automations and their test
- [ ] CI passing on GitHub (written, never run there)
- [x] Orders and their journey, search and filters, order page with retry, and the dashboard, tried with 1,000 fake orders
- [x] Automation engine and ready-made automations, with simulated WhatsApp and courier
- [x] Common delivery system: two simulated companies, status tracking, cities, choice of company, demo page
- [x] Simple editor: ready-made cards, drafts saved automatically, summary in French, problems shown before turning on
- [x] Message editor with a phone preview and three answer buttons, and a test mode for every automation
- [ ] Darija texts reviewed by a native speaker
- [ ] Ellectroma connection
- [ ] Production on a VPS: HTTPS, deployment, backup, rollback, monitoring
- [ ] Real WhatsApp messages
- [ ] Real Ozon Express parcels

A box is ticked only after the part has been tested. Anything still simulated will be labelled here.

## Documents

- [Architecture](docs/architecture.md): services, order journey, security, and what is still unconfirmed
- [Production](docs/deploy.md): prepare the server, deploy, and return to the previous version
- [Screens](docs/screens.md): each screen, its French text and its empty and error states
- [Add a delivery company](docs/add-a-courier.md)
- [CLAUDE.md](CLAUDE.md): rules for working on the code

## Run it

With Docker Desktop started, in PowerShell:

```powershell
docker run --rm -v "${PWD}:/work" -w /work php:8.4-fpm-alpine php docker/make-env.php
docker compose up --build --wait
```

The first command creates `.env` with random secrets, only if it is missing. Open <http://localhost:8080/inscription>, and stop with `docker compose down`.

In the delivery company step, any key is accepted, and "Livreur Démo B" also needs a customer number of at least 4 digits. The keys `REFUS`, `PANNE` and `LIMITE` show a refused key, a timeout and too many requests.

To see a whole delivery, open the Ellectroma step once, create "Confirmer puis expédier" from its card and turn it on, then open <http://localhost:8080/demonstration>. This page is off in production, unless `DEMO_PAGE=true`.

## Test it

```powershell
docker compose -f compose.test.yaml build
docker compose -f compose.test.yaml run --rm test
docker run --rm myflow-test vendor/bin/pint --test
docker compose -f compose.test.yaml down
```

The tests use their own temporary PostgreSQL and Redis, never your local data.

The browser tests need Node.js, Chrome and the running services. They save their screenshots in `tests/browser/results`:

```powershell
cd tests/browser
npm ci
node setup.mjs
node design.mjs
node automations.mjs
node testmode.mjs
node delivery.mjs
node tracking.mjs
```

To see the screens with many orders, add fake ones to your local account:

```powershell
docker compose exec app php artisan demo:orders your@email 1000
```

All the visual components are on <http://localhost:8080/composants>, in development only.

## Branches and CI

`main` stays deployable. Each change gets its own branch and pull request. [CI](.github/workflows/ci.yml) runs on every push and pull request:

```mermaid
flowchart LR
    test["Code style and tests<br/>PostgreSQL, Redis"] --> publish
    secrets["Secret scan<br/>Gitleaks"] --> publish
    build["Build the images"] --> scan["Vulnerability scan<br/>Trivy"] --> publish
    build --> browser["Browser tests"] --> publish
    publish["Publish to GitHub<br/>Container Registry<br/>main only"]
```

A critical flaw that has a fix stops the pipeline, and high ones are listed. The published images are the exact ones that were scanned, tagged with the full commit SHA: `ghcr.io/chipstheboss/myflow-app` and `ghcr.io/chipstheboss/myflow-web`.

The first commit holds an earlier Node.js version, replaced by the Laravel plan.
