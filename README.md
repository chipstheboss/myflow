# myflow

Order automation for the cash-on-delivery store [Ellectroma](https://ellectroma.onrender.com/en), and the individual DevOps project for EMSI (CI/CD, IaC, cloud and monitoring).

## Status

- [x] Minimal API with health checks, Prometheus metrics and tests
- [x] Docker image, not running as root
- [x] CI: lint, types, tests with coverage, secret scan, image scan, publication
- [ ] Order automation and connection to Ellectroma
- [ ] SonarQube
- [ ] Terraform, Ansible and Kubernetes (dev, staging, production)
- [ ] Automatic deployment and rollback
- [ ] Prometheus, Grafana, Loki and alerts

## Run it

With Docker Desktop started:

```powershell
docker compose up --build --wait
```

| Address | Purpose |
| --- | --- |
| <http://localhost:3000/> | Name and deployed version |
| <http://localhost:3000/health/live> | The process answers |
| <http://localhost:3000/health/ready> | It can receive traffic |
| <http://localhost:3000/metrics> | Prometheus metrics |

Stop it with `docker compose down`.

## Develop

Needs Node.js 24 or later. In `app`:

```powershell
npm ci
npm run dev
npm run lint
npm run typecheck
npm test
```

Tests fail below 80% coverage.

## Branches

`main` is always deployable. Each change gets its own branch (`feat/...`, `fix/...`, `ci/...`, `infra/...`) and a pull request, merged only when CI passes.

## Pipeline

Every push and pull request runs [ci.yml](.github/workflows/ci.yml):

1. Lint, types and tests with a coverage report.
2. Search for secrets in the whole Git history (Gitleaks).
3. Image build, then a scan (Trivy). A high or critical flaw that has a fix stops the pipeline.
4. On `main` only, publication to GitHub Container Registry, tagged with the commit.
