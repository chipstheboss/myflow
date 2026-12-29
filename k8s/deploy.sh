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

# From outside, and it must be this version that answers. /health draws no page, so the sign-in page is asked too.
answers() {
    # shellcheck disable=SC2086 # several options
    for _ in $(seq 40); do
        if [[ $(curl -fsS --max-time 5 ${CURL_OPTIONS:-} "$url/health" 2>/dev/null) == *"\"release\":\"$1\""* ]] \
            && [[ $(curl -sS --max-time 5 -o /dev/null -w '%{http_code}' ${CURL_OPTIONS:-} "$url/connexion" 2>/dev/null) == 200 ]]; then return 0; fi
        sleep 3
    done
    say "$url/health does not answer with $1, or $url/connexion does not answer 200"
    return 1
}

# Only versions that proved healthy are remembered. Kubernetes' own history also holds the broken ones.
known() { k get configmap releases -o "jsonpath={.data.$1}" 2>/dev/null || true; }
remember() { k create configmap releases --from-literal=current="$1" --from-literal=previous="$2" --dry-run=client -o yaml | k apply -f - >/dev/null; }

# return_to <commit>: a version Kubernetes still has.
return_to() {
    local part revision
    for part in "${parts[@]}"; do
        revision=$(k get replicasets -l "app=$part" -o jsonpath='{range .items[*]}{.metadata.annotations.deployment\.kubernetes\.io/revision}{" "}{.spec.template.spec.containers[0].image}{"\n"}{end}' \
            | grep ":$1\$" | sort -n | tail -1 | cut -d' ' -f1) || fail "Kubernetes no longer has $1. Deploy it again: deploy.sh $env $1"
        k rollout undo "deployment/$part" --to-revision="$revision" 2>&1 | sed '/previously managed/d'
    done
    if ! settled || ! answers "$1"; then say "URGENT: $1 does not answer either"; exit 2; fi
    say "$1 is running again"
}

current=$(known current) previous=$(known previous)
if [ "$release" = rollback ]; then
    [ -n "$previous" ] || fail "there is no version before"
    say "leaving $(running) for $previous"
    # The database keeps its structure: a change only adds, so the previous version still works.
    return_to "$previous"
    remember "$previous" "$current"
    say "OK, in $((SECONDS - started)) seconds"
    exit
fi

[[ $release =~ ^[0-9a-f]{7,40}$ ]] || fail "give a commit, or rollback"
say "deploying $release in $env (running: ${current:-nothing yet})"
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
    || fail "the database was not changed. ${current:-Nothing} is still running"

k apply -l tier=app -f - <<<"$all" >/dev/null
if settled && answers "$release"; then
    if [ "$release" != "$current" ]; then remember "$release" "$current"; fi
    say "OK: $release is running in $env, in $((SECONDS - started)) seconds"
    exit
fi

say "the new version is not healthy:"
k get pods
if [ "$current" = "$release" ]; then current=$previous; fi
[ -n "$current" ] || fail "there is no other version to return to"
return_to "$current"
fail "$release was not healthy"
