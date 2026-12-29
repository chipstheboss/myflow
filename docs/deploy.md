# Installation and daily use

MyFlow runs on Kubernetes, in three separate environments:

| Environment | Where | Started by | Address |
|---|---|---|---|
| `dev` | a small cluster in Docker, on a PC or in CI | `k8s/local.sh` | <https://myflow.localhost:8443> |
| `recette` | the server at Azure | GitHub, after each merge into `main` | `myflow-recette-….polandcentral.cloudapp.azure.com` |
| `production` | the same server, isolated from `recette` | GitHub, **after a person approves** | `myflow-….polandcentral.cloudapp.azure.com` |

Commands are for Git Bash, in the project folder.

## On this PC

Needs Docker Desktop, `kubectl` and [k3d](https://k3d.io). Leave 4 GB of memory for Docker, 6 with the monitoring.

```bash
docker build --target app -t myflow-app . && docker build --target web -t myflow-web .
k8s/local.sh up                 # the cluster, once
k8s/local.sh deploy aaaaaaa     # any name of 7 characters among 0-9 and a-f
k8s/local.sh rollback           # the version before
k8s/local.sh monitoring         # Prometheus, Grafana, Loki, Alertmanager
k8s/local.sh down
```

## At Azure, the first time

Needs `az`, Terraform 1.17, Docker and `openssl`. **The server costs money while it runs** (about 2 to 3 dollars a day, disks and addresses included: check on Azure's Cost analysis page). Switch it off with `infra/cloud.sh stop`.

1. Sign in, then create what stays: the storage of Terraform's state, the key vault, the identities of GitHub.

   ```bash
   az login
   infra/cloud.sh first
   ```

2. It ends with a list of values. In GitHub, Settings:
   - **Environments**: create `recette`, then `production`. In `production`, tick **Required reviewers** and choose yourself. In both, limit the branches to `main`. Add to each its variable `AZURE_CLIENT_ID`.
   - **Secrets and variables, Actions, Variables**: `AZURE_TENANT_ID`, `AZURE_SUBSCRIPTION_ID` and `KEY_VAULT`. The last one turns the deployments on.
   - **Secrets**: `SONAR_TOKEN`, from SonarCloud. The only secret GitHub holds.
3. Create everything else, with one command:

   ```bash
   infra/cloud.sh up
   ```

4. Merge into `main`, or start CI by hand on `main`. After the first publication, make the packages `myflow-app` and `myflow-web` public (your GitHub profile, Packages): the server downloads them without a password, and they hold no secret.
5. To receive the alerts in Slack (or Discord, whose address must end with `/slack`), create an "incoming webhook", then:

   ```bash
   az keyvault secret set --vault-name KEY_VAULT --name alert-webhook --file webhook.txt --encoding utf-8   # then delete the file
   infra/cloud.sh up
   ```

## Destroy and create again

```bash
infra/cloud.sh down     # shows what disappears and waits for "yes". The databases and their copies too
infra/cloud.sh up
```

Then GitHub, Actions, CI, **Run workflow** on `main`. The addresses and passwords stay the same. Let's Encrypt gives at most 5 certificates a week for the same address: do not do it more often.

`infra/cloud.sh plan` shows what would change, without changing anything. A second `up` changes nothing.

## What a deployment does

`k8s/deploy.sh` is the same everywhere: on a PC, in CI and at Azure.

1. Applies the settings, the network rules, the database and the queue.
2. Copies the database, then runs the migrations, while the old version still serves the site. If one fails, it stops there.
3. Starts the new copies beside the old ones. A new copy receives visitors only once it answers `/health` correctly, with the database and the queue. So the site never stops.
4. Reads `/health` from outside, and checks that this version answers. The sign-in page, `/connexion`, must open too.
5. If something is wrong, returns to the version before, and GitHub shows the deployment as failed.

## Return to the version before

GitHub, Actions, **Deploy or roll back**, Run workflow, choose the environment and leave `rollback`. Or from a PC connected to the cluster: `k8s/deploy.sh production rollback`.

**It cannot undo everything.** The database keeps its new structure, so a migration only adds: to remove a column, stop using it in one deployment and remove it in a later one. Orders received, messages sent and parcels created stay.

## Bring back a copy of the database

Everything received since that copy is lost: do it only if the data itself is damaged. Copies are made every night and before each migration, and the last 7 of each are kept on the server's data disk. **They disappear with `infra/cloud.sh down`**, and nothing copies them elsewhere yet.

## Look at the site

Prometheus, Grafana and Alertmanager are not open to the internet. Open a tunnel, then <http://localhost:3000>, user `admin`, table "MyFlow":

```bash
infra/cloud.sh grafana
```

| Alert | When | Target of the project |
|---|---|---|
| `SiteArrete` | `/health` fails for 1 minute | 99.5 % available, known in under 5 minutes |
| `TropDErreurs` | more than 5 % of the pages in error for 1 minute | |
| `SiteLent` | 5 % of the pages take over 300 ms for 3 minutes | under 300 ms |
| `ServiceArrete` | a service has no running copy for 2 minutes | |
| `ConteneurQuiRedemarre` | more than 2 restarts in 10 minutes | |
| `ProcesseurSature`, `MemoirePresquePleine`, `DisquePresquePlein` | over 85 %, 90 %, 85 % | |
| `CertificatBientotExpire` | HTTPS ends in under 14 days | |

To test them in `recette`:

```bash
infra/cloud.sh kubectl -n recette scale deployment web --replicas=0     # SiteArrete, then ServiceArrete
infra/cloud.sh kubectl -n recette scale deployment web --replicas=2
docker run --rm httpd:2-alpine ab -c 40 -t 300 -n 1000000 https://ADDRESS/tarifs     # SiteLent, and more copies of the app
```

## Security

- **Passwords** are invented by `cloud.sh` and kept in the key vault, then given to Kubernetes, which encrypts them on its disk. None is in Git, in an image or in Terraform's state.
- **GitHub holds no key to Azure.** It proves which environment it deploys and receives an identity for a few minutes, which can read one thing: how to reach that environment.
- **In the cluster**, GitHub can change its environment only. It cannot read the secrets or open a terminal in a container.
- **Containers** run without root, on a read-only disk. The cluster refuses the others.
- **Network**: everything is refused except what `k8s/base/network.yaml` lists. An environment cannot reach the other one.
- **HTTPS** everywhere from outside, with certificates renewed automatically. The server accepts SSH only from your internet provider's network, with a key.
- **`APP_KEY`** in the key vault encrypts the access details of the stores and companies: without it, a copy of the database cannot be fully read.

## Limits

- One server: if it stops, both environments stop. Kubernetes restarts what falls, not the server itself.
- `recette` and `production` share its processor and memory.

## Rehearse on this PC

The server's preparation, on a throwaway Ubuntu with fake passwords. Azure is not contacted:

```bash
for step in up again check down; do bash infra/rehearsal/run.sh $step || break; done
```
