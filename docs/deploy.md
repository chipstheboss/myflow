# Production

One Ubuntu server (22.04 or later, x86_64, 2 GB of memory), one domain and one Supabase project, which holds the database. Choose a server near the project's region: every page asks the database several times. Ansible prepares the server once. Then every push to `main` that passes all the checks is deployed by GitHub.

Commands are for PowerShell, in the project folder. Replace `IP` and `root` (some providers give `ubuntu`).

**Never share:** a file of `.ssh` without `.pub`, or `/opt/myflow/secrets.env`.

## 1. Your keys

```powershell
ssh-keygen -t ed25519 -f $HOME\.ssh\myflow_admin     # yours: choose a passphrase
ssh-keygen -t ed25519 -f $HOME\.ssh\myflow_github    # GitHub's: press Enter twice, no passphrase
```

Put yours on the server. Compare the fingerprint it shows with your provider's page if there is one, answer `yes`, then type the server's password in this window:

```powershell
Get-Content $HOME\.ssh\myflow_admin.pub | ssh root@IP "mkdir -p ~/.ssh && tr -d '\r' >> ~/.ssh/authorized_keys"
```

Keep a copy of `myflow_admin` in your password manager: it becomes the only way in, with your provider's console.

## 2. The domain

At your domain's provider: one **A** record to the server's IP address, and no **AAAA** record. HTTPS needs it before the first deployment.

## 3. Look, preview, then apply

Copy `infra/inventory.example.yml` to `infra/inventory.yml` (ignored by Git) and fill it in.

```powershell
docker build -t myflow-infra infra
function infra { docker run --rm -it -v "${PWD}\infra:/infra:ro" -v "$HOME\.ssh:/keys:ro" myflow-infra @args }

infra preflight.yml               # looks, changes nothing
infra setup.yml --check --diff    # shows every change, makes none
infra setup.yml                   # applies. Safe to run again
```

Add `-K` if the first user needs a password for `sudo`.

**You cannot lock yourself out:** SSH is closed to passwords and root only after your key has really connected as `deploy`. Before that change, the server starts a 10-minute timer that gives back the previous settings. Only a second successful connection stops it.

## 4. The database

Use a Supabase project **only for production**, never the one of this PC: both would handle the same orders, and starting the code of this PC would change the live tables. In that project: Connect, Session pooler. Then, on the server:

```bash
nano /opt/myflow/secrets.env
```

Fill `DB_HOST`, `DB_USERNAME` and `DB_PASSWORD` between their single quotes, and check `DB_PORT` (5432) and `DB_DATABASE`. The password itself must not contain a single quote. Leave `APP_KEY` as it is. Until this is done, a deployment stops before changing anything.

## 5. GitHub

In the repository: Settings, Secrets and variables, Actions.

| Kind | Name | Value |
|---|---|---|
| Secret | `DEPLOY_SSH_KEY` | the whole file `.ssh\myflow_github` (`Get-Content -Raw $HOME\.ssh\myflow_github \| Set-Clipboard`) |
| Variable | `DEPLOY_KNOWN_HOSTS` | the lines given by `ssh-keygen -F IP`, without the ones starting with `#` |
| Variable | `DEPLOY_DOMAIN` | the domain |
| Variable | `DEPLOY_PORT` | only if SSH is not on 22 |
| Variable | `DEPLOY_HOST` | the IP address. **Last: it turns the deployment on** |

That key can only run `/opt/myflow/bin/deploy` with a commit. It cannot open a session.

## What a deployment does

1. Downloads the two images of the commit, exactly those that were tested.
2. Copies the database from Supabase to `/opt/myflow/backups` on the server (the last 7 are kept). If Supabase does not answer, it stops there.
3. Runs the migrations, while the old version still serves the site.
4. Starts the new version. The site is away for a few seconds.
5. Waits until `https://domain/health` gives this commit, with the database and the queue working, and until `worker` and `scheduler` stay up.
6. If not, starts the previous version again. GitHub shows the deployment as failed in both cases.

It goes on if GitHub disconnects. If the server restarts in the middle, run the deployment again.

## What the return to the previous version cannot undo

- **The database keeps its new structure.** Only the program goes back. A removed or renamed column would break the previous version too.
- **Changed or deleted data is not brought back.**
- **If the third migration of five fails**, the first two stay.
- **What the new version did before it was stopped stays:** orders received, messages sent, parcels created.

So a migration only adds. To remove or rename a column: add the new one and deploy, stop using the old one and deploy, then remove it in a later deployment.

Bringing back a copy **loses everything received since that copy**: orders, answers, parcels. Do it only if the data itself is damaged:

```bash
ls /opt/myflow/backups
cd /opt/myflow; set -a; . ./site.env; set +a; export RELEASE=$(cat current)
database() { docker compose -f releases/$RELEASE/compose.yaml run --rm --no-deps -T database "$@"; }

docker stop myflow-web-1 myflow-worker-1 myflow-scheduler-1 myflow-app-1
database psql -v ON_ERROR_STOP=1 -c 'drop schema public cascade' </dev/null
database sh -c 'pg_restore -d "$PGDATABASE" --no-owner --no-acl --single-transaction --exit-on-error' < backups/NAME.dump
docker start myflow-app-1 myflow-worker-1 myflow-scheduler-1 myflow-web-1
```

## Every day

```bash
ssh -i ~/.ssh/myflow_admin deploy@IP
/opt/myflow/bin/deploy $(cat /opt/myflow/previous)    # return to the previous version by hand
ls -t /opt/myflow/logs | head                         # one file per deployment
cat /opt/myflow/last-copy.log                         # why the database could not be copied
cat /opt/myflow/last-migration.log                    # why a migration failed. Can contain customer details
docker logs --tail 100 myflow-app-1
```

- **`/opt/myflow/secrets.env`** is made on the server, and you add the database. Copy `APP_KEY` to your password manager: without it, the saved access details of the stores and delivery companies cannot be read, even from a backup.
- **Updates:** Ubuntu installs its security updates every day, and restarts at 04:30 UTC only when needed. Docker and Redis are not updated by themselves. When Supabase moves to a new major version of PostgreSQL, change the `database` image of `compose.prod.yaml` too.
- **Not done yet:** a daily copy of the database: the ones above are made only by a deployment. The connection to Supabase is encrypted, but its certificate is not checked (`DB_SSLMODE: require`).

## Rehearse on this PC

`infra/rehearsal/run.sh` does all of this on a throwaway Ubuntu, with fake keys and a PostgreSQL that stands in for Supabase. In Git Bash, after `docker compose build`:

```bash
for step in server checks images deploys after interrupted rescue down; do bash infra/rehearsal/run.sh $step || break; done
```
