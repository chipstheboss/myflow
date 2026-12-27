#!/usr/bin/env bash
# Rehearses the server setup and the deployments on this computer, in a throwaway Ubuntu. No real server is contacted.
# Usage: run.sh server|checks|images|deploys|after|interrupted|rescue|down, in this order. Needs the images myflow-app and myflow-web.
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
here=$(pwd -W 2>/dev/null || pwd)
A=$(printf 'a%.0s' {1..40}) B=$(printf 'b%.0s' {1..40}) C=$(printf 'c%.0s' {1..40}) D=$(printf 'd%.0s' {1..40})
site=myflow.internal # Caddy signs ".internal" names itself, without Let's Encrypt

ok() { echo "ok $*"; }
die() { echo "FAIL $*"; exit 1; }
# must "what it proves" command: stops everything if the command fails. mustnt: if it succeeds.
must() { local proves=$1; shift; if "$@"; then ok "$proves"; else die "$proves"; fi; }
mustnt() { local proves=$1; shift; if "$@"; then die "$proves"; else ok "$proves"; fi; }
vps() { docker exec -i vps "$@"; }
# Everything that comes "from outside" runs here, with the fake keys.
outside() { docker run --rm -i --network rehearsal -v rehearsal-keys:/keys --entrypoint sh myflow-infra -c "mkdir -p -m 700 /root/.ssh; cp /keys/* /root/.ssh/; chmod 600 /root/.ssh/*; $1"; }
play() { docker run --rm --network rehearsal -v rehearsal-keys:/keys:ro -v "$here:/infra:ro" -v rehearsal-inventory:/inventory:ro myflow-infra -i /inventory/inventory.yml "$@"; }
github() { printf 'someone fake-token\n' | outside "ssh -i /root/.ssh/myflow_github -o IdentitiesOnly=yes -o BatchMode=yes deploy@vps '$1'"; }
running() { vps curl -s --resolve "$site:443:127.0.0.1" "https://$site/health"; }
runs() { [[ $(running 2>/dev/null) == *"$1"* ]]; }
as() { outside "ssh -i /root/.ssh/myflow_admin -o BatchMode=yes -o ConnectTimeout=5 $1@vps sudo -n true"; }
no_password() { [[ $(outside "ssh -o PubkeyAuthentication=no -o BatchMode=yes deploy@vps true 2>&1" || true) == *"(publickey)"* ]]; }
fails_back_to_b() { if github "$1"; then return 1; fi; runs "$B"; }
sql() { vps docker exec myflow-db-1 psql -h 127.0.0.1 -U myflow -tAc "$1"; }

down() {
    docker rm -fv vps rehearsal-registry >/dev/null 2>&1 || true
    docker volume rm rehearsal-keys rehearsal-inventory >/dev/null 2>&1 || true
    docker network rm rehearsal >/dev/null 2>&1 || true
}

server() {
    down
    docker build -q -t myflow-infra . >/dev/null & docker build -q -t myflow-rehearsal rehearsal >/dev/null & wait
    docker network create rehearsal >/dev/null
    docker run -d --name vps --hostname vps --network rehearsal --privileged --cgroupns=private --tmpfs /run --tmpfs /tmp myflow-rehearsal >/dev/null
    until [[ $(vps systemctl is-system-running 2>/dev/null) =~ running|degraded ]]; do sleep 1; done
    vps ssh-keygen -A >/dev/null; vps systemctl reset-failed; vps systemctl restart ssh
    docker run --rm -i --network rehearsal -v rehearsal-keys:/keys -v rehearsal-inventory:/inventory --entrypoint sh myflow-infra -c "
        ssh-keygen -q -t ed25519 -N '' -f /keys/myflow_admin; ssh-keygen -q -t ed25519 -N '' -f /keys/myflow_github
        ssh-keyscan vps > /keys/known_hosts 2>/dev/null
        sed -e 's/203.0.113.10/vps/' -e 's/myflow.example.com/$site/' /dev/stdin > /inventory/inventory.yml; cat /keys/myflow_admin.pub" < inventory.example.yml > /dev/null
    outside "cat /root/.ssh/myflow_admin.pub" | vps sh -c 'cat > /root/.ssh/authorized_keys'

    play preflight.yml && ok "looked, changed nothing"
    play setup.yml --check >/tmp/preview.log 2>&1 || { tail -30 /tmp/preview.log; die preview; }
    must "the preview changed nothing" vps sh -c '! test -e /opt/myflow && ! id deploy 2>/dev/null && ! command -v docker'
    play setup.yml -e image_prefix=localhost:5000/myflow || die "first run"
}

checks() {
    play setup.yml -e image_prefix=localhost:5000/myflow | tee /tmp/second.log | tail -3
    must "the second run changes nothing" grep -q 'changed=0 .*failed=0' /tmp/second.log

    must "your key connects as deploy" as deploy
    mustnt "root is refused" as root
    must "passwords are refused" no_password
    mustnt "the way back is stopped" vps systemctl is-active -q myflow-ssh-rescue.timer
    vps ufw status | grep -E 'Status|ALLOW'
    vps apt-config dump | grep -E 'Periodic::Unattended|Automatic-Reboot'
    must "security updates run" vps unattended-upgrade --dry-run
    mustnt "GitHub's key cannot run anything else" github "bash -c id"
}

images() {
    docker rm -f rehearsal-registry >/dev/null 2>&1 || true
    docker run -d --name rehearsal-registry --network container:vps registry:3 >/dev/null
    vps sh -c "rm -rf /tmp/i; mkdir /tmp/i"
    docker save myflow-app myflow-web | vps docker load -q
    # A and B work. C has a new table and never becomes healthy. D has one good database change, then one that fails.
    vps bash -s <<END
set -e
cd /tmp/i
migration() { printf '<?php return new class extends Illuminate\\\\Database\\\\Migrations\\\\Migration { public function up(): void { %s } };' "\$1"; }
migration 'Schema::create("kept_by_c", fn (\$t) => \$t->id());' | sed 's/Schema::/Illuminate\\\\Support\\\\Facades\\\\Schema::/' > c.php
migration 'Schema::create("kept_by_d", fn (\$t) => \$t->id());' | sed 's/Schema::/Illuminate\\\\Support\\\\Facades\\\\Schema::/' > d1.php
migration 'throw new Exception("this change fails");' > d2.php
sed 's/{\$/{/; s/public function __invoke(): JsonResponse/public function __invoke(): JsonResponse { abort(500); } public function old(): JsonResponse/' <(docker run --rm myflow-app cat app/Http/Controllers/HealthController.php) > broken.php
printf 'FROM myflow-app\n' | docker build -q -t localhost:5000/myflow-app:$A -
printf 'FROM myflow-app\nENV B=1\n' | docker build -q -t localhost:5000/myflow-app:$B -
printf 'FROM myflow-app\nCOPY c.php /srv/database/migrations/2099_01_01_000001_c.php\nCOPY broken.php /srv/app/Http/Controllers/HealthController.php\n' > C; docker build -q -f C -t localhost:5000/myflow-app:$C .
printf 'FROM myflow-app\nCOPY d1.php /srv/database/migrations/2099_01_02_000001_d.php\nCOPY d2.php /srv/database/migrations/2099_01_02_000002_d.php\n' > D; docker build -q -f D -t localhost:5000/myflow-app:$D .
for v in $A $B $C $D; do docker tag myflow-web localhost:5000/myflow-web:\$v; for n in app web; do docker push -q localhost:5000/myflow-\$n:\$v; docker image rm localhost:5000/myflow-\$n:\$v >/dev/null; done; done
END
}

deploys() {
    # Trust Caddy's own certificate, as a browser trusts Let's Encrypt.
    vps sh -c 'until docker exec myflow-web-1 cat /data/caddy/pki/authorities/local/root.crt > /tmp/root.crt 2>/dev/null; do sleep 1; done; cp /tmp/root.crt /usr/local/share/ca-certificates/caddy.crt; update-ca-certificates >/dev/null 2>&1' &
    github "$A" || die "first deployment"
    must "first version runs" runs "$A"
    github "$B" || die "second deployment"
    must "second version runs" runs "$B"
    sql "insert into cache values ('rehearsal','x',1) on conflict do nothing" >/dev/null

    must "an unhealthy version is replaced by the previous one" fails_back_to_b "$C"
    must "the unhealthy version's database change stays" [ "$(sql "select to_regclass('kept_by_c')")" = kept_by_c ]
    must "a failed database change does not touch the site" fails_back_to_b "$D"
    must "the change before the failed one stays" [ "$(sql "select to_regclass('kept_by_d')")" = kept_by_d ]
    must "an unknown version changes nothing" fails_back_to_b "$(printf 'e%.0s' {1..40})"
    must "the data is still there" [ "$(sql "select count(*) from cache where key='rehearsal'")" = 1 ]

}

after() {
    must "only SSH and the website are reachable" outside "python3 - <<'END'
import socket
for port, wanted in ((22,1),(80,1),(443,1),(5432,0),(6379,0),(9000,0),(5000,0)):
    s=socket.socket(); s.settimeout(3); opened=int(s.connect_ex(('vps',port))==0); print(port, 'open' if opened else 'closed'); assert opened==wanted
END"
    vps docker run -d --rm --name leak -p 7777:80 myflow-web >/dev/null; must "a port opened by mistake stays private" [ "$(vps docker port leak)" = "80/tcp -> 127.0.0.1:7777" ]; vps docker rm -f leak >/dev/null
    vps sh -c "stat -c '%U %a %n' /opt/myflow/*.env /opt/myflow/last-migration.log /opt/myflow/backups/*.dump"
    vps docker exec -i myflow-db-1 pg_restore -l < <(vps sh -c 'cat $(ls -1 /opt/myflow/backups/*.dump | tail -1)') | grep -c 'TABLE DATA' | sed 's/^/ok the copy can be read, tables: /'
    mustnt "no secret in the deployment log" vps sh -c 'cut -d= -f2- /opt/myflow/secrets.env > /tmp/s; grep -rqFf /tmp/s /opt/myflow/logs'

    docker restart -t 60 vps >/dev/null
    for _ in $(seq 40); do if runs "$B"; then ok "the site returns after a restart of the server"; return; fi; sleep 2; done
    die "nothing after a restart"
}

interrupted() {
    docker restart rehearsal-registry >/dev/null # it shares the network of the server
    # GitHub disappears in the middle of a deployment that cannot work.
    printf 'someone fake-token\n' | outside "timeout -s KILL 15 ssh -i /root/.ssh/myflow_github -o IdentitiesOnly=yes -o BatchMode=yes deploy@vps $C" | tail -n 2 || true
    # shellcheck disable=SC2016 # read by the server
    must "the unfinished deployment ends by itself" vps timeout 170 sh -c 'until tail -n 1 "$(ls -1 /opt/myflow/logs/*.log | tail -n 1)" | grep "was not healthy"; do sleep 2; done'
    must "and the previous version is back" runs "$B"
}

rescue() {
    # Settings that would lock you out, in a copy of the files.
    docker run --rm --network rehearsal -v rehearsal-keys:/keys:ro -v "$here:/original:ro" -v rehearsal-inventory:/inventory:ro --entrypoint sh myflow-infra -c "
        cp -r /original/. /infra/ && echo 'AllowUsers nobody' >> /infra/templates/sshd.conf.j2
        /entrypoint.sh -i /inventory/inventory.yml setup.yml -e rescue_minutes=1 -e image_prefix=localhost:5000/myflow" | tail -8 && die "the playbook should have failed"
    mustnt "locked out, as wanted" as deploy
    for _ in $(seq 45); do
        sleep 2
        if as deploy 2>/dev/null; then break; fi
    done
    must "the way back opened by itself" as deploy
    play setup.yml -e image_prefix=localhost:5000/myflow | tail -2 && ok "and the good settings are applied again"
}

"${1:?server, checks, images, deploys, after, interrupted, rescue or down}"
