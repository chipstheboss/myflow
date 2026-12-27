# MyFlow

MyFlow helps online sellers in Morocco handle cash-on-delivery orders. It confirms each order with the customer on WhatsApp, runs the seller's automations, passes confirmed orders to the delivery company and shows the whole journey on one screen.

This is a school DevOps project. The demo uses [Ellectroma](https://ellectroma.onrender.com), a Laravel and React store, and Ozon Express, a Moroccan delivery company. All customers in the demo are fake.

## Status

Only the documents exist. There is no application to run yet.

- [x] Architecture and screens described
- [ ] Laravel in Docker Compose, seller accounts, CI
- [ ] Orders and their journey, with simulated store, WhatsApp and courier
- [ ] Ready-made automations, simple editor, test mode, dashboard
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

The commands will be added with the first Laravel version. Only Docker Desktop will be needed.

## Branches and CI

`main` stays deployable. Each change gets its own branch and pull request. For now, [CI](.github/workflows/ci.yml) only searches the Git history for secrets. Tests and the image build will be added with the application.

The first commit holds an earlier Node.js version, replaced by the Laravel plan.
