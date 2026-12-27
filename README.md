# MyFlow

MyFlow helps online sellers in Morocco handle cash-on-delivery orders. It confirms each order with the customer on WhatsApp, runs the seller's automations, passes confirmed orders to the delivery company and shows the whole journey on one screen.

This is a school DevOps project. The demo uses [Ellectroma](https://ellectroma.onrender.com), a Laravel and React store, and Ozon Express, a Moroccan delivery company. All customers in the demo are fake.

## Status

A seller can create an account, follow the guided setup, test an automation with a fake order and turn it on. WhatsApp and Ozon Express are **simulated**: no message is sent and no parcel is created. Ellectroma cannot send its orders yet, so the tests send signed orders in its place.

- [x] Architecture and screens described
- [x] Laravel in Docker Compose, seller accounts
- [x] Guided setup, first automations and their test
- [ ] CI passing on GitHub (written, never run there)
- [ ] Orders and their journey, with simulated store, WhatsApp and courier
- [ ] Remaining automations, simple editor, full test mode, dashboard
- [ ] Ellectroma connection
- [ ] Production on a VPS: HTTPS, deployment, backup, rollback, monitoring
- [ ] Real WhatsApp messages
- [ ] Real Ozon Express parcels

A box is ticked only after the part has been tested. Anything still simulated will be labelled here.

## Documents

- [Architecture](docs/architecture.md): services, order journey, security, and what is still unconfirmed
- [Screens](docs/screens.md): each screen, its French text and its empty and error states
- [CLAUDE.md](CLAUDE.md): rules for working on the code

## Run it

With Docker Desktop started, in PowerShell:

```powershell
docker run --rm -v "${PWD}:/work" -w /work php:8.4-fpm-alpine php docker/make-env.php
docker compose up --build --wait
```

The first command creates `.env` with random secrets, only if it is missing. Open <http://localhost:8080/inscription>, and stop with `docker compose down`.

In the Ozon Express step, any key is accepted without contacting Ozon Express. Type `REFUS` or `PANNE` to see the two problems.

## Test it

```powershell
docker compose -f compose.test.yaml build
docker compose -f compose.test.yaml run --rm test
docker run --rm myflow-test vendor/bin/pint --test
docker compose -f compose.test.yaml down
```

The tests use their own temporary PostgreSQL and Redis, never your local data.

The browser test needs Node.js, Chrome and the running services. It saves its screenshots in `tests/browser/results`:

```powershell
cd tests/browser
npm ci
node setup.mjs
```

## Branches and CI

`main` stays deployable. Each change gets its own branch and pull request. [CI](.github/workflows/ci.yml) runs on every push and pull request:

```mermaid
flowchart LR
    test["Code style and tests<br/>PostgreSQL, Redis"] --> publish
    secrets["Secret scan<br/>Gitleaks"] --> publish
    build["Build the images"] --> scan["Vulnerability scan<br/>Trivy"] --> publish
    build --> browser["Setup in a<br/>phone-sized browser"] --> publish
    publish["Publish to GitHub<br/>Container Registry<br/>main only"]
```

A critical flaw that has a fix stops the pipeline, and high ones are listed. The published images are the exact ones that were scanned, tagged with the full commit SHA: `ghcr.io/chipstheboss/myflow-app` and `ghcr.io/chipstheboss/myflow-web`.

The first commit holds an earlier Node.js version, replaced by the Laravel plan.
