#!/usr/bin/env bash
# /opt/myflow/bin/deploy <commit>: start a version, and return to the previous one if it is not healthy.
# Installed by Ansible. GitHub's key can run only this, with the commit as its only choice.
set -Eeuo pipefail
umask 077
BASE=/opt/myflow

say() { echo "$(date -u +%H:%M:%S) $*"; }
fail() { say "FAILED: $*"; exit 1; }

# The worker below receives the commit already checked.
release=${1:-${SSH_ORIGINAL_COMMAND:-}}
[[ $release =~ ^[0-9a-f]{40}$ ]] || fail "give the 40 characters of a commit, nothing else"

# GitHub may disconnect in the middle, and a broken version must not stay online because of that.
# So the work runs apart from this connection, which only shows its log.
if [ -z "${DETACHED:-}" ]; then
    login=''
    [ -t 0 ] || IFS= read -r -t 10 login || true
    mkdir -p "$BASE/logs"
    log="$BASE/logs/$(date -u +%Y%m%d-%H%M%S)-${release:0:12}-$$.log"
    DETACHED=1 setsid "$0" "$release" <<<"$login" >"$log" 2>&1 &
    worker=$!
    tail -n +1 -f --pid="$worker" "$log" || true
    code=0
    wait "$worker" || code=$?
    exit "$code"
fi

exec 9>"$BASE/deploy.lock"
flock -w 900 9 || fail "another deployment is still running"

set -a
# shellcheck source=/dev/null
. "$BASE/site.env"
set +a
# Only Docker reads the secrets: here, a "$" in a password would be changed.
for name in APP_KEY DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD; do
    grep -qE "^$name=['\"]?[^'\"[:space:]]" "$BASE/secrets.env" || fail "$name is missing in $BASE/secrets.env, see docs/deploy.md. Nothing has changed"
done

compose() {
    local version=$1
    shift
    RELEASE=$version docker compose --progress quiet -f "$BASE/releases/$version/compose.yaml" "$@"
}

images() { echo "$IMAGE_PREFIX-app:$1" "$IMAGE_PREFIX-web:$1"; }

have_images() {
    local image
    for image in $(images "$1"); do docker image inspect "$image" >/dev/null 2>&1 || return 1; done
}

pull() {
    local user='' token='' image
    DOCKER_CONFIG=$(mktemp -d)
    export DOCKER_CONFIG
    # The token is used once, and forgotten with this directory.
    read -r user token || true
    if [ -n "$token" ]; then
        docker login "${IMAGE_PREFIX%%/*}" -u "$user" --password-stdin <<<"$token" >/dev/null 2>&1 || say "the registry refused the token"
    fi
    for image in $(images "$release"); do
        timeout 600 docker pull -q "$image" || { rm -rf "$DOCKER_CONFIG"; fail "cannot download $image. Nothing has changed"; }
    done
    rm -rf "$DOCKER_CONFIG"
    unset DOCKER_CONFIG
}

# Through Caddy, HTTPS and the real domain name, and it must be this version that answers.
healthy() {
    local version=$1 deadline=$((SECONDS + $2)) service id
    until [[ $(curl -fsS --max-time 5 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/health" 2>/dev/null) == *"\"release\":\"$version\""* ]]; do
        [ "$SECONDS" -lt "$deadline" ] || { say "https://$DOMAIN/health does not answer correctly"; return 1; }
        sleep 3
    done
    # /health cannot see these two.
    sleep 5
    for service in worker scheduler; do
        id=$(compose "$version" ps -q "$service")
        if [ -z "$id" ] || [ "$(docker inspect -f '{{.State.Status}} {{.RestartCount}}' "$id")" != "running 0" ]; then
            say "$service does not stay up"
            return 1
        fi
    done
}

start() { compose "$1" up -d --wait --wait-timeout 180 --remove-orphans --quiet-pull; }

current=$(cat "$BASE/current" 2>/dev/null || true)
previous=$(cat "$BASE/previous" 2>/dev/null || true)
back_to=$current
if [ "$current" = "$release" ]; then back_to=$previous; fi
say "deploying $release (running: ${current:-nothing yet})"

have_images "$release" || pull
mkdir -p "$BASE/releases/$release"
docker run --rm --entrypoint cat "$IMAGE_PREFIX-app:$release" /srv/compose.prod.yaml > "$BASE/releases/$release/compose.yaml"

compose "$release" up -d --wait --wait-timeout 180 --quiet-pull --no-recreate redis || fail "the queue does not start. The site was not changed"

# Even the first time: the database is not on this server, so a new server can find a full one.
say "copying the database before changing it"
compose "$release" run --rm --no-deps -T database pg_dump -n public -Fc </dev/null 2>"$BASE/last-copy.log" > "$BASE/backups/.partial" \
    || fail "cannot reach or copy the database, see $BASE/last-copy.log on the server. Nothing has changed"
mv "$BASE/backups/.partial" "$BASE/backups/$(date -u +%Y%m%d-%H%M%S)-before-${release:0:12}.dump"
find "$BASE/backups" -name '*.dump' | sort -r | tail -n +8 | xargs -r rm --

say "changing the database"
# An error can quote a customer's details. It stays here, and GitHub only sees the names of the changes.
migrated=true
compose "$release" run --rm --no-deps -T app php artisan migrate --force </dev/null >"$BASE/last-migration.log" 2>&1 || migrated=false
grep -E ' (DONE|FAIL)$|Nothing to migrate' "$BASE/last-migration.log" || true
$migrated || fail "a database change failed, see $BASE/last-migration.log on the server. The version ${current:-(none)} is still running, but the changes made before the failed one stay"

# The first time, Caddy also has to obtain the certificate.
patience=60
if [ -z "$current" ]; then patience=180; fi
if start "$release" && healthy "$release" "$patience"; then
    [ "$current" = "$release" ] || echo "$current" > "$BASE/previous"
    echo "$release" > "$BASE/current"
    say "OK: $release is running"
    find "$BASE/logs" -name '*.log' | sort -r | tail -n +31 | xargs -r rm --
    # Keep this version and the one before.
    find "$BASE/releases" -mindepth 1 -maxdepth 1 -printf '%f\n' | while read -r old; do
        if [ "$old" != "$release" ] && [ "$old" != "$(cat "$BASE/previous" 2>/dev/null)" ]; then
            # shellcheck disable=SC2046 # two names
            docker image rm $(images "$old") >/dev/null 2>&1 || true
            rm -rf "${BASE:?}/releases/$old"
        fi
    done
    exit 0
fi

say "last lines of the new version:"
compose "$release" logs --no-color --tail 30 app web worker scheduler || true
[ -n "$back_to" ] || fail "there is no previous version to return to"
say "returning to $back_to. The database keeps its new structure"
if start "$back_to" && healthy "$back_to" 120; then
    echo "$back_to" > "$BASE/current"
    fail "$release was not healthy. $back_to is running again"
fi
say "URGENT: $back_to does not answer either. Connect to the server, see docs/deploy.md"
exit 2
