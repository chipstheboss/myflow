#!/usr/bin/env bash
# Starts a version in one environment, or returns to the previous one. Used by GitHub, and by hand.
#   deploy.sh recette <commit>      starts this version, and returns to the previous one by itself if it is not healthy
#   deploy.sh recette rollback      returns to the version before
# Needs kubectl, already connected to the cluster. The address comes from the ConfigMap "site" of the environment.
set -euo pipefail
cd "$(dirname "$0")"
env=${1:?environment} release=${2:?commit, or rollback}
parts=(app web worker scheduler)
started=$SECONDS

say() { echo "$(date -u +%H:%M:%S) $*"; }
k() { kubectl -n "$env" "$@"; }
fail() { say "FAILED: $*"; exit 1; }
running() { k get deployment web -o jsonpath='{.spec.template.spec.containers[0].image}' 2>/dev/null | sed 's/.*://' || true; }
settled() { for part in "${parts[@]}"; do k rollout status "deployment/$part" --timeout=100s || return 1; done; }

[[ -d overlays/$env ]] || fail "unknown environment: $env"
host=$(k get configmap site -o jsonpath='{.data.host}') || fail "the environment $env is not ready: see docs/deploy.md"
url=${CHECK_URL:-https://$host}

# From outside, and it must be this version that answers.
answers() {
    # shellcheck disable=SC2086 # several options
    for _ in $(seq 40); do
        if [[ $(curl -fsS --max-time 5 ${CURL_OPTIONS:-} "$url/health" 2>/dev/null) == *"\"release\":\"$1\""* ]]; then return 0; fi
        sleep 3
    done
    say "$url/health does not answer with $1"
    return 1
}

back() {
    for part in "${parts[@]}"; do k rollout undo "deployment/$part" 2>&1 | sed '/previously managed/d'; done
    if ! settled || ! answers "$(running)"; then say "URGENT: the previous version does not answer either"; exit 2; fi
    say "$(running) is running again"
}

if [ "$release" = rollback ]; then
    say "leaving $(running)"
    # The database keeps its structure: a change only adds, so the previous version still works.
    back
    say "OK, in $((SECONDS - started)) seconds"
    exit
fi

[[ $release =~ ^[0-9a-f]{7,40}$ ]] || fail "give a commit, or rollback"
before=$(running)
say "deploying $release in $env (running: ${before:-nothing yet})"
all=$(kubectl kustomize "overlays/$env" | sed -e "s/__RELEASE__/$release/g" -e "s/__HOST__/$host/g")

# First what the new version needs: settings, network, database and queue.
k apply -l 'tier!=app' -f - <<<"$all" >/dev/null
k rollout status statefulset/postgres --timeout=180s
k rollout status statefulset/redis --timeout=180s

say "copying, then changing the database"
k delete job migrate --ignore-not-found --wait >/dev/null
config=$(grep -oE 'myflow-[a-z0-9]{10}$' <<<"$all" | head -1)
sed -e "s/__RELEASE__/$release/g" -e "s/__CONFIG__/$config/" migrate.yaml | k apply -f - >/dev/null
until [ -n "$(k get job migrate -o jsonpath='{.status.conditions[?(@.status=="True")].type}')" ]; do sleep 2; done
# An error can quote a customer's details: only the names of the changes are shown.
k logs job/migrate --tail=-1 2>/dev/null | grep -E ' (DONE|FAIL)$|Nothing to migrate' || true
[[ $(k get job migrate -o jsonpath='{.status.conditions[?(@.status=="True")].type}') == *Complete* ]] \
    || fail "the database was not changed. ${before:-Nothing} is still running"

k apply -l tier=app -f - <<<"$all" >/dev/null
if settled && answers "$release"; then
    say "OK: $release is running in $env, in $((SECONDS - started)) seconds"
    exit
fi

say "the new version is not healthy:"
k get pods
if [ -z "$before" ] || [ "$before" = "$release" ]; then fail "there is no other version to return to"; fi
back
fail "$release was not healthy"
